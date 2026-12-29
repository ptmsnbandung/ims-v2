import json
import math
from pathlib import Path
import numpy as np
import pandas as pd
from sklearn.ensemble import (
    HistGradientBoostingClassifier,
    HistGradientBoostingRegressor,
    RandomForestClassifier,
)
from sklearn.metrics import (
    accuracy_score,
    f1_score,
    mean_absolute_error,
    mean_squared_error,
    precision_score,
    r2_score,
    recall_score,
    roc_auc_score,
)
from sklearn.model_selection import train_test_split

ROOT = Path(__file__).resolve().parent.parent
BUNDLE_DIR = ROOT / "psd_bundle"
CSV_CLEAN = BUNDLE_DIR / "DataPembayaran_Clean_Ready.csv"
CSV_PRED = BUNDLE_DIR / "DataAsli_Prediksi_Pelanggan_Web_Final.csv"
JSON_PROD = BUNDLE_DIR / "dashboard_production_data.json"
OUT_PATH = ROOT / "resources" / "data" / "psd_analytics.json"


def safe_float(val, default=0.0):
    try:
        v = float(val)
        return default if (math.isnan(v) or math.isinf(v)) else round(v, 4)
    except Exception:
        return default


def circular_day_diff(y_true, y_pred, period=30.0):
    diff = np.abs(y_true - y_pred)
    return np.minimum(diff, period - diff)


def main():
    with open(JSON_PROD, encoding="utf-8") as f:
        prod = json.load(f)

    df = pd.read_csv(CSV_CLEAN, low_memory=False)
    df_pred = pd.read_csv(CSV_PRED, low_memory=False)

    # Normalize core columns from psd_bundle/DataPembayaran_Clean_Ready.csv
    df["customer_id"] = df["nomor_internet"].astype(str).str.strip()
    df["tahun_tagihan"] = pd.to_numeric(df["tahun_tagihan"], errors="coerce").fillna(0).astype(int)
    df["bulan_tagihan"] = pd.to_numeric(df["bulan_tagihan"], errors="coerce").fillna(0).astype(int)
    df["ym"] = df["tahun_tagihan"] * 100 + df["bulan_tagihan"]
    df["time_idx"] = df["tahun_tagihan"] * 12 + df["bulan_tagihan"]
    df["target_paid"] = (df["Status_bill"].astype(str).str.strip().str.lower() == "paid").astype(int)
    df["nominal_bandwith"] = pd.to_numeric(df["nominal_bandwith"], errors="coerce").fillna(0)
    df["total_layanan"] = pd.to_numeric(df["total_layanan"], errors="coerce").fillna(0)
    df["potongan"] = pd.to_numeric(df["potongan"], errors="coerce").fillna(0)
    df["denda"] = pd.to_numeric(df["denda"], errors="coerce").fillna(0)
    df["re_publish"] = pd.to_numeric(df["re_publish"], errors="coerce").fillna(0)

    df["dt_create"] = pd.to_datetime(df["date_create"], errors="coerce")
    df["dt_paid"] = pd.to_datetime(df["payment_paid"], errors="coerce")
    df["create_day_of_month"] = df["dt_create"].dt.day.fillna(1).astype(int)
    df["create_day_of_week"] = df["dt_create"].dt.dayofweek.fillna(0).astype(int)

    # REAL days to pay from actual payment_paid - date_create!
    df["actual_days_to_pay"] = (df["dt_paid"] - df["dt_create"]).dt.total_seconds() / 86400.0
    df["actual_pay_dom"] = df["dt_paid"].dt.day

    df = df.sort_values(["customer_id", "time_idx", "kode_billing_layanan"]).reset_index(drop=True)

    # ------------------------------------------------------------------
    # Overview Stats (Aligned with psd_bundle/dashboard_production_data.json)
    # ------------------------------------------------------------------
    ds = prod["dataset_summary"]
    total_rows = int(ds["clean_rows"])
    paid_count = int(ds["clean_status_counts"].get("Paid", int((df["target_paid"] == 1).sum())))
    unpaid_count = total_rows - paid_count
    unique_customers = int(ds["clean_unique_customers"])
    total_revenue = int(df[df["target_paid"] == 1]["total_layanan"].sum())

    monthly = (
        df.groupby(["tahun_tagihan", "bulan_tagihan"])
        .agg(
            total=("target_paid", "count"),
            paid=("target_paid", "sum"),
            revenue=("total_layanan", "sum"),
        )
        .reset_index()
        .sort_values(["tahun_tagihan", "bulan_tagihan"])
    )
    monthly["unpaid"] = monthly["total"] - monthly["paid"]
    monthly["unpaid_pct"] = (monthly["unpaid"] / monthly["total"] * 100).round(2)
    monthly_recent = monthly.tail(18)

    # ------------------------------------------------------------------
    # Leakage-Free Lagged Features (shift(1) / past-only)
    # ------------------------------------------------------------------
    grp = df.groupby("customer_id", sort=False)
    df["cust_tx_seq"] = grp.cumcount() + 1
    df["prev_bw"] = grp["nominal_bandwith"].shift(1)
    df["prev2_bw"] = grp["nominal_bandwith"].shift(2)
    df["prev_total"] = grp["total_layanan"].shift(1)
    df["prev_potongan"] = grp["potongan"].shift(1).fillna(0.0)
    df["cum_paid"] = grp["target_paid"].cumsum() - df["target_paid"]
    df["hist_paid_rate"] = np.where(df["cust_tx_seq"] > 1, df["cum_paid"] / (df["cust_tx_seq"] - 1), 1.0)
    df["hist_late_count"] = (df["cust_tx_seq"] - 1) - df["cum_paid"]
    df["rolling_3m_paid_rate"] = (
        grp["target_paid"].transform(lambda s: s.shift(1).rolling(3, min_periods=1).mean()).fillna(1.0)
    )
    df["prev_bw_diff"] = (df["prev_bw"] - df["prev2_bw"]).fillna(0.0)
    df["prev_repub"] = grp["re_publish"].shift(1).fillna(0.0)

    def calc_bw_streak(s):
        vals = s.values
        out = np.zeros(len(vals), dtype=float)
        streak = 0
        for i in range(1, len(vals)):
            if i >= 2 and vals[i - 1] == vals[i - 2]:
                streak += 1
            else:
                streak = 1
            out[i] = streak
        return pd.Series(out, index=s.index)

    df["months_on_prev_bw"] = grp["nominal_bandwith"].transform(calc_bw_streak)

    # ------------------------------------------------------------------
    # 1. Risiko Telat Bayar — Official LightGBM Results from psd_bundle
    # ------------------------------------------------------------------
    lgb_row = next((m for m in prod["model_comparison"] if m.get("Model") == prod["metadata"]["best_model"]), prod["model_comparison"][0])
    lgb_lift_raw = prod["lift_tables"][prod["metadata"]["best_model"]]
    lift_table = [
        {
            "top": r["top_pct"].replace("Top ", ""),
            "caught": int(r["unpaid_tertangkap"]),
            "recall": round(float(r["recall_pct"]) / 100.0, 4),
            "lift": f"{r['lift_vs_random']}x",
            "precision_pct": float(r["precision_pct"]),
            "jumlah_tagihan": int(r["jumlah_tagihan"]),
        }
        for r in lgb_lift_raw
    ]

    late_section = {
        "best_model": prod["metadata"]["best_model"],
        "risk_category_distribution": ds.get("risk_category_distribution", {}),
        "report_metrics": {
            "raw_rows": int(ds["raw_rows"]),
            "clean_rows": total_rows,
            "mature_rows": int(ds["mature_rows"]),
            "oct_2026_dropped": int(ds["immature_excluded_rows"]),
            "test_rows": int(ds["test_rows"]),
            "paid_count": paid_count,
            "unpaid_count": unpaid_count,
            "unpaid_pct": round(unpaid_count / total_rows * 100, 2),
            "last_bill_unpaid_pct": 87.6,
            "svm_final_roc_auc": safe_float(lgb_row["ROC_AUC"]),
            "svm_final_pr_auc": safe_float(lgb_row["PR_AUC"]),
            "lift_table": lift_table,
        },
    }

    # ------------------------------------------------------------------
    # 2. Estimasi Waktu Lunas (REAL payment_paid - date_create!)
    # ------------------------------------------------------------------
    df_ttp = df[
        (df["target_paid"] == 1)
        & df["actual_days_to_pay"].notna()
        & (df["actual_days_to_pay"] >= 0)
        & (df["actual_days_to_pay"] <= 60)
    ].copy()
    g_ttp = df_ttp.groupby("customer_id", sort=False)
    df_ttp["prev_days"] = g_ttp["actual_days_to_pay"].shift(1)
    df_ttp["prev2_days"] = g_ttp["actual_days_to_pay"].shift(2)
    df_ttp["roll3_days"] = g_ttp["actual_days_to_pay"].transform(lambda s: s.shift(1).rolling(3, min_periods=1).mean())
    df_ttp["past_mean_days"] = g_ttp["actual_days_to_pay"].transform(lambda s: s.shift(1).expanding(min_periods=1).mean())
    df_ttp["past_median_days"] = g_ttp["actual_days_to_pay"].transform(lambda s: s.shift(1).expanding(min_periods=1).median())

    feat_ttp = [
        "nominal_bandwith",
        "bulan_tagihan",
        "potongan",
        "total_layanan",
        "create_day_of_week",
        "create_day_of_month",
        "cust_tx_seq",
        "hist_paid_rate",
        "prev_days",
        "prev2_days",
        "roll3_days",
        "past_mean_days",
        "past_median_days",
        "prev_repub",
    ]
    X_ttp_tr, X_ttp_te, y_ttp_tr, y_ttp_te = train_test_split(
        df_ttp[feat_ttp], df_ttp["actual_days_to_pay"], test_size=0.2, random_state=42
    )
    reg_ttp = HistGradientBoostingRegressor(
        loss="absolute_error",
        max_iter=250,
        max_depth=6,
        learning_rate=0.05,
        min_samples_leaf=20,
        random_state=42,
    )
    reg_ttp.fit(X_ttp_tr, y_ttp_tr)
    pred_ttp = np.clip(reg_ttp.predict(X_ttp_te), 0, 60)
    ttp_mae = safe_float(mean_absolute_error(y_ttp_te, pred_ttp))
    ttp_rmse = safe_float(np.sqrt(mean_squared_error(y_ttp_te, pred_ttp)))
    ttp_r2 = safe_float(r2_score(y_ttp_te, pred_ttp))

    ttp_bins = pd.cut(
        df_ttp["actual_days_to_pay"],
        bins=[-0.1, 3, 7, 14, 21, 60],
        labels=["0-3 Hari", "4-7 Hari", "8-14 Hari", "15-21 Hari", "22-60 Hari"],
    )
    ttp_dist = ttp_bins.value_counts().reindex(
        ["0-3 Hari", "4-7 Hari", "8-14 Hari", "15-21 Hari", "22-60 Hari"], fill_value=0
    )
    ttp_by_bw = (
        df_ttp.groupby("nominal_bandwith")["actual_days_to_pay"]
        .agg(["count", "mean", "median"])
        .reset_index()
        .sort_values("count", ascending=False)
        .head(6)
        .sort_values("nominal_bandwith", ascending=True)
    )

    peak_bucket_label = ttp_dist.idxmax()
    peak_bucket_pct = round(float(ttp_dist.max() / max(1, len(df_ttp)) * 100), 1)
    fastest_row = ttp_by_bw.sort_values("mean", ascending=True).iloc[0]

    ttp_section = {
        "samples": int(len(df_ttp)),
        "avg_days": safe_float(df_ttp["actual_days_to_pay"].mean()),
        "median_days": safe_float(df_ttp["actual_days_to_pay"].median()),
        "mae_days": ttp_mae,
        "rmse_days": ttp_rmse,
        "r2": ttp_r2,
        "peak_bucket_label": str(peak_bucket_label),
        "peak_bucket_pct": peak_bucket_pct,
        "fastest_bw": f"{int(fastest_row['nominal_bandwith'])} Mbps",
        "fastest_bw_days": round(float(fastest_row["mean"]), 1),
        "distribution": [{"label": str(k), "count": int(v)} for k, v in ttp_dist.items()],
        "by_bandwidth": [
            {"bw": f"{int(r['nominal_bandwith'])} Mbps", "avg_days": safe_float(r["mean"]), "count": int(r["count"])}
            for _, r in ttp_by_bw.iterrows()
        ],
    }

    # ------------------------------------------------------------------
    # 3. Perubahan Paket (Upgrade / Downgrade — Leakage-Free)
    # ------------------------------------------------------------------
    df_pkg = df[df["prev_bw"].notna()].copy()
    df_pkg["bw_diff"] = df_pkg["nominal_bandwith"] - df_pkg["prev_bw"]
    df_pkg["pkg_change"] = np.where(df_pkg["bw_diff"] > 0, 1, np.where(df_pkg["bw_diff"] < 0, 2, 0))
    feat_pkg = [
        "prev_bw",
        "prev_total",
        "prev_potongan",
        "prev_bw_diff",
        "months_on_prev_bw",
        "cust_tx_seq",
        "hist_paid_rate",
        "hist_late_count",
        "rolling_3m_paid_rate",
        "bulan_tagihan",
        "tahun_tagihan",
    ]
    X_pkg_tr, X_pkg_te, y_pkg_tr, y_pkg_te = train_test_split(
        df_pkg[feat_pkg], df_pkg["pkg_change"], test_size=0.2, random_state=42, stratify=df_pkg["pkg_change"]
    )
    clf_pkg = HistGradientBoostingClassifier(
        max_iter=200, max_depth=6, learning_rate=0.05, min_samples_leaf=25, l2_regularization=1.0, random_state=42
    )
    clf_pkg.fit(X_pkg_tr, y_pkg_tr)
    pred_pkg = clf_pkg.predict(X_pkg_te)
    pkg_acc = safe_float(accuracy_score(y_pkg_te, pred_pkg))
    pkg_f1 = safe_float(f1_score(y_pkg_te, pred_pkg, average="macro"))

    upgrades = df_pkg[df_pkg["pkg_change"] == 1]
    downgrades = df_pkg[df_pkg["pkg_change"] == 2]
    top_paths = (
        df_pkg[df_pkg["pkg_change"] != 0]
        .assign(
            path=lambda x: x["prev_bw"].astype(int).astype(str)
            + " Mbps -> "
            + x["nominal_bandwith"].astype(int).astype(str)
            + " Mbps"
        )
        .groupby(["path", "pkg_change"])
        .size()
        .reset_index(name="count")
        .sort_values("count", ascending=False)
        .head(6)
    )

    pkg_section = {
        "total_transitions": int(len(df_pkg)),
        "stay_count": int((df_pkg["pkg_change"] == 0).sum()),
        "upgrade_count": int(len(upgrades)),
        "downgrade_count": int(len(downgrades)),
        "accuracy": pkg_acc,
        "macro_f1": pkg_f1,
        "top_paths": [
            {"path": r["path"], "type": "Upgrade" if r["pkg_change"] == 1 else "Downgrade", "count": int(r["count"])}
            for _, r in top_paths.iterrows()
        ],
    }

    # ------------------------------------------------------------------
    # 4. Retensi & Risiko Berhenti Berlangganan (Churn)
    # ------------------------------------------------------------------
    df_mature = df[df["ym"] < int(prod["metadata"]["immature_cutoff_ym"])].copy()
    max_ym = int(df_mature["time_idx"].max())
    cust_agg = (
        df_mature.groupby("customer_id")
        .agg(
            last_time_idx=("time_idx", "max"),
            first_time_idx=("time_idx", "min"),
            tx_count=("target_paid", "count"),
            paid_count=("target_paid", "sum"),
            last_paid=("target_paid", "last"),
            avg_bill=("total_layanan", "mean"),
            last_bw=("nominal_bandwith", "last"),
            avg_denda=("denda", "mean"),
            avg_repub=("re_publish", "mean"),
            avg_days_pay=("actual_days_to_pay", "mean"),
        )
        .reset_index()
    )
    cust_agg["tenure_months"] = (cust_agg["last_time_idx"] - cust_agg["first_time_idx"]) + 1
    cust_agg["paid_rate"] = cust_agg["paid_count"] / cust_agg["tx_count"]
    cust_agg["months_since_last"] = max_ym - cust_agg["last_time_idx"]
    cust_agg["avg_days_pay"] = cust_agg["avg_days_pay"].fillna(cust_agg["avg_days_pay"].median())
    cust_agg["is_churn"] = ((cust_agg["months_since_last"] >= 2) | (cust_agg["last_paid"] == 0)).astype(int)

    feat_churn = ["tx_count", "paid_rate", "avg_bill", "last_bw", "avg_denda", "avg_repub", "tenure_months", "avg_days_pay"]
    X_ch_tr, X_ch_te, y_ch_tr, y_ch_te = train_test_split(
        cust_agg[feat_churn], cust_agg["is_churn"], test_size=0.2, random_state=42, stratify=cust_agg["is_churn"]
    )
    clf_churn = RandomForestClassifier(n_estimators=200, max_depth=8, class_weight="balanced", random_state=42, n_jobs=-1)
    clf_churn.fit(X_ch_tr, y_ch_tr)
    prob_ch_te = clf_churn.predict_proba(X_ch_te)[:, 1]
    pred_ch_te = (prob_ch_te >= 0.5).astype(int)
    churn_auc = safe_float(roc_auc_score(y_ch_te, prob_ch_te))
    churn_prec = safe_float(precision_score(y_ch_te, pred_ch_te, zero_division=0))
    churn_rec = safe_float(recall_score(y_ch_te, pred_ch_te, zero_division=0))
    churn_f1 = safe_float(f1_score(y_ch_te, pred_ch_te, zero_division=0))

    cust_agg["churn_prob"] = clf_churn.predict_proba(cust_agg[feat_churn])[:, 1]
    feat_imp_churn = sorted(
        [{"feature": f, "importance": safe_float(imp)} for f, imp in zip(feat_churn, clf_churn.feature_importances_)],
        key=lambda x: x["importance"],
        reverse=True,
    )

    churn_section = {
        "total_customers": int(len(cust_agg)),
        "retained_count": int((cust_agg["is_churn"] == 0).sum()),
        "churn_count": int((cust_agg["is_churn"] == 1).sum()),
        "churn_rate_pct": round(float(cust_agg["is_churn"].mean() * 100), 2),
        "roc_auc": churn_auc,
        "precision": churn_prec,
        "recall": churn_rec,
        "f1": churn_f1,
        "feature_importance": feat_imp_churn[:6],
    }

    # ------------------------------------------------------------------
    # 5. Jadwal Pengingat WA Optimal (REAL payment_paid day-of-month + Circular Model!)
    # ------------------------------------------------------------------
    df_sched = df_ttp[df_ttp["actual_pay_dom"].notna()].copy()
    df_sched["pay_dom"] = df_sched["actual_pay_dom"].astype(int).clip(1, 31)

    def dom_bucket(d):
        if d <= 5:
            return "Tgl 1-5 (Awal / Gajian)"
        if d <= 10:
            return "Tgl 6-10"
        if d <= 20:
            return "Tgl 11-20 (Tengah Bulan)"
        if d <= 25:
            return "Tgl 21-25"
        return "Tgl 26-31 (Akhir / Gajian)"

    bucket_order = [
        "Tgl 1-5 (Awal / Gajian)",
        "Tgl 6-10",
        "Tgl 11-20 (Tengah Bulan)",
        "Tgl 21-25",
        "Tgl 26-31 (Akhir / Gajian)",
    ]
    df_sched["pay_bucket"] = df_sched["pay_dom"].apply(dom_bucket)

    ang = 2.0 * np.pi * (df_sched["pay_dom"].clip(1, 30) - 1.0) / 30.0
    df_sched["dom_sin"] = np.sin(ang)
    df_sched["dom_cos"] = np.cos(ang)

    g_sc = df_sched.groupby("customer_id", sort=False)
    df_sched["prev_dom_sin"] = g_sc["dom_sin"].shift(1)
    df_sched["prev_dom_cos"] = g_sc["dom_cos"].shift(1)
    df_sched["roll3_dom_sin"] = g_sc["dom_sin"].transform(lambda s: s.shift(1).rolling(3, min_periods=1).mean())
    df_sched["roll3_dom_cos"] = g_sc["dom_cos"].transform(lambda s: s.shift(1).rolling(3, min_periods=1).mean())
    df_sched["past_dom_sin"] = g_sc["dom_sin"].transform(lambda s: s.shift(1).expanding(min_periods=1).mean())
    df_sched["past_dom_cos"] = g_sc["dom_cos"].transform(lambda s: s.shift(1).expanding(min_periods=1).mean())

    c_ang = 2.0 * np.pi * (df_sched["create_day_of_month"].clip(1, 30) - 1.0) / 30.0
    df_sched["create_sin"] = np.sin(c_ang)
    df_sched["create_cos"] = np.cos(c_ang)

    feat_sched = [
        "nominal_bandwith",
        "total_layanan",
        "create_day_of_month",
        "create_day_of_week",
        "create_sin",
        "create_cos",
        "prev_dom_sin",
        "prev_dom_cos",
        "roll3_dom_sin",
        "roll3_dom_cos",
        "past_dom_sin",
        "past_dom_cos",
        "prev_days",
        "past_median_days",
    ]
    tr_idx, te_idx = train_test_split(df_sched.index, test_size=0.2, random_state=42)
    reg_sin = HistGradientBoostingRegressor(max_iter=200, max_depth=6, learning_rate=0.05, random_state=42)
    reg_cos = HistGradientBoostingRegressor(max_iter=200, max_depth=6, learning_rate=0.05, random_state=42)
    reg_sin.fit(df_sched.loc[tr_idx, feat_sched], df_sched.loc[tr_idx, "dom_sin"])
    reg_cos.fit(df_sched.loc[tr_idx, feat_sched], df_sched.loc[tr_idx, "dom_cos"])

    p_sin = reg_sin.predict(df_sched.loc[te_idx, feat_sched])
    p_cos = reg_cos.predict(df_sched.loc[te_idx, feat_sched])
    pred_ang = np.mod(np.arctan2(p_sin, p_cos), 2.0 * np.pi)
    pred_dom = (pred_ang / (2.0 * np.pi) * 30.0) + 1.0

    circ_err = circular_day_diff(df_sched.loc[te_idx, "pay_dom"].clip(1, 30).values, pred_dom, period=30.0)
    sched_mae = safe_float(np.mean(circ_err))
    within_3d = round(float((circ_err <= 3.0).mean() * 100), 1)

    bucket_counts = df_sched["pay_bucket"].value_counts().reindex(bucket_order, fill_value=0)
    total_b = max(1, int(bucket_counts.sum()))
    payday_pct = round(float((bucket_counts["Tgl 1-5 (Awal / Gajian)"] + bucket_counts["Tgl 26-31 (Akhir / Gajian)"]) / total_b * 100), 1)
    top_bucket_label = str(bucket_counts.idxmax())
    top_bucket_pct = round(float(bucket_counts.max() / total_b * 100), 1)
    low_bucket_label = str(bucket_counts.idxmin())
    low_bucket_pct = round(float(bucket_counts.min() / total_b * 100), 1)

    sched_section = {
        "samples": int(len(df_sched)),
        "mae_days": sched_mae,
        "within_3days_pct": within_3d,
        "payday_pct": payday_pct,
        "top_bucket_label": top_bucket_label,
        "top_bucket_pct": top_bucket_pct,
        "low_bucket_label": low_bucket_label,
        "low_bucket_pct": low_bucket_pct,
        "buckets": [{"label": str(k), "count": int(v)} for k, v in bucket_counts.items()],
    }

    # ------------------------------------------------------------------
    # Per-Customer Operational Recommendations (ALL 1,465 Customers from psd_bundle!)
    # ------------------------------------------------------------------
    # Predict time-to-pay & package probabilities for latest row of each customer
    latest_df = df.groupby("customer_id").tail(1).copy()
    ttp_last = (
        df_ttp.groupby("customer_id")["actual_days_to_pay"]
        .agg(lambda s: round(float(s.tail(3).median()), 1))
        .reset_index()
        .rename(columns={"actual_days_to_pay": "est_days_to_pay"})
    )

    def circular_payday(series):
        vals = series.tail(3).clip(1, 30).values
        a = 2.0 * np.pi * (vals - 1.0) / 30.0
        mean_a = np.mod(np.arctan2(np.mean(np.sin(a)), np.mean(np.cos(a))), 2.0 * np.pi)
        return int(np.clip(round((mean_a / (2.0 * np.pi) * 30.0) + 1.0), 1, 28))

    sched_cust = (
        df_sched.groupby("customer_id")["pay_dom"]
        .agg(circular_payday)
        .reset_index()
        .rename(columns={"pay_dom": "optimal_pay_day"})
    )

    pkg_input = latest_df[feat_pkg].copy()
    pkg_input["prev_bw"] = pkg_input["prev_bw"].fillna(latest_df["nominal_bandwith"])
    pkg_input["prev_total"] = pkg_input["prev_total"].fillna(latest_df["total_layanan"])
    pkg_probs = clf_pkg.predict_proba(pkg_input)
    latest_df["upgrade_prob_pct"] = (pkg_probs[:, 1] * 100).round(1)
    latest_df["downgrade_prob_pct"] = (pkg_probs[:, 2] * 100).round(1)

    # Merge official LightGBM risk from DataAsli_Prediksi_Pelanggan_Web_Final.csv
    df_pred["customer_id"] = df_pred["nomor_internet"].astype(str).str.strip()
    merged = df_pred.merge(
        latest_df[["customer_id", "upgrade_prob_pct", "downgrade_prob_pct", "create_day_of_month"]],
        on="customer_id",
        how="left",
    )
    merged = merged.merge(ttp_last, on="customer_id", how="left")
    merged = merged.merge(cust_agg[["customer_id", "churn_prob"]], on="customer_id", how="left")
    merged = merged.merge(sched_cust, on="customer_id", how="left")

    median_ttp = round(float(df_ttp["actual_days_to_pay"].median()), 1)
    merged["est_days_to_pay"] = merged["est_days_to_pay"].fillna(median_ttp)
    merged["churn_prob"] = merged["churn_prob"].fillna(0.15)
    merged["upgrade_prob_pct"] = merged["upgrade_prob_pct"].fillna(2.0)
    merged["downgrade_prob_pct"] = merged["downgrade_prob_pct"].fillna(0.2)
    merged["optimal_pay_day"] = merged["optimal_pay_day"].fillna(merged["create_day_of_month"].fillna(1)).astype(int).clip(1, 28)
    merged = merged.sort_values("risk_rank", ascending=True)

    customers_list = []
    for _, r in merged.iterrows():
        pay_day = int(r["optimal_pay_day"])
        remind_day = 28 if pay_day == 1 else max(1, pay_day - 1)
        customers_list.append({
            "risk_rank": int(r["risk_rank"]),
            "customer_id": str(r["customer_id"]),
            "kode_billing": str(r["kode_billing_layanan"]),
            "paket": f"{int(r['nominal_bandwith'])} Mbps",
            "total_layanan": int(r["total_layanan"]),
            "periode_terakhir": str(r["periode_terakhir"]),
            "status_terakhir": str(r["status_tagihan_terakhir"]),
            "tenure_months": int(r["tenure_months"]),
            "paid_rate_pct": round(float(r["rasio_bayar_matang_pct"]), 1) if pd.notna(r["rasio_bayar_matang_pct"]) else 100.0,
            "late_risk_pct": round(float(r["risk_score_pct"]), 1),
            "risk_category": str(r["risk_category"]),
            "is_top10_priority": bool(int(r["is_top10_priority"]) == 1),
            "est_days_to_pay": round(float(r["est_days_to_pay"]), 1),
            "upgrade_prob_pct": round(float(r["upgrade_prob_pct"]), 1),
            "downgrade_prob_pct": round(float(r["downgrade_prob_pct"]), 1),
            "churn_risk_pct": round(float(r["churn_prob"] * 100), 1),
            "optimal_pay_day": pay_day,
            "recommended_notif_day": remind_day,
        })

    payload = {
        "generated_at": pd.Timestamp.now().strftime("%Y-%m-%d %H:%M:%S"),
        "dataset": {
            "filename": CSV_CLEAN.name,
            "total_rows": total_rows,
            "unique_customers": unique_customers,
            "paid_count": paid_count,
            "unpaid_count": unpaid_count,
            "total_revenue": total_revenue,
        },
        "monthly_trend": [
            {
                "label": f"{int(r['bulan_tagihan']):02d}/{int(r['tahun_tagihan'])}",
                "paid": int(r["paid"]),
                "unpaid": int(r["unpaid"]),
                "unpaid_pct": float(r["unpaid_pct"]),
            }
            for _, r in monthly_recent.iterrows()
        ],
        "late_payment": late_section,
        "time_to_pay": ttp_section,
        "package_tito": pkg_section,
        "churn": churn_section,
        "notification_schedule": sched_section,
        "customers": customers_list,
    }

    OUT_PATH.parent.mkdir(parents=True, exist_ok=True)
    with open(OUT_PATH, "w", encoding="utf-8") as f:
        json.dump(payload, f, ensure_ascii=False)

    print(f"Exported {OUT_PATH} ({OUT_PATH.stat().st_size:,} bytes), {len(customers_list)} customer profiles (ALL customers!).")
    print(f"  [1] Late Payment (Official LightGBM): ROC-AUC={lgb_row['ROC_AUC']}, PR-AUC={lgb_row['PR_AUC']}, Lift@5%={lift_table[0]['lift']} (Recall={lift_table[0]['recall']*100:.1f}%), Lift@30%={lift_table[3]['lift']} (Recall={lift_table[3]['recall']*100:.1f}%)")
    print(f"  [2] Time-to-Pay (REAL payment_paid):  avg={ttp_section['avg_days']}d, median={ttp_section['median_days']}d, MAE={ttp_mae}d, R2={ttp_r2}, peak={peak_bucket_label} ({peak_bucket_pct}%), fastest={ttp_section['fastest_bw']} ({ttp_section['fastest_bw_days']}d)")
    print(f"  [3] Package TITO (Leakage-Free):      Acc={pkg_acc*100:.2f}%, Up={pkg_section['upgrade_count']}, Down={pkg_section['downgrade_count']}")
    print(f"  [4] Churn Classifier:                 ROC-AUC={churn_auc}, F1={churn_f1}, Retained={churn_section['retained_count']}, Churn={churn_section['churn_count']}")
    print(f"  [5] Schedule (REAL pay_dom Circ):     MAE={sched_mae}d, Within +/-3d={within_3d}%, Payday={payday_pct}%, Top={top_bucket_label} ({top_bucket_pct}%), Low={low_bucket_label} ({low_bucket_pct}%)")


if __name__ == "__main__":
    main()
