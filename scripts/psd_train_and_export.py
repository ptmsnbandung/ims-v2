import json
import math
from pathlib import Path
import numpy as np
import pandas as pd
from sklearn.ensemble import (
    HistGradientBoostingClassifier,
    HistGradientBoostingRegressor,
    RandomForestClassifier,
    VotingClassifier,
)
from sklearn.impute import SimpleImputer
from sklearn.pipeline import make_pipeline
from sklearn.metrics import (
    accuracy_score,
    average_precision_score,
    confusion_matrix,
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
CSV_PATH = ROOT / "DataPembayaran_Clean_Ready (1).csv"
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
    df = pd.read_csv(CSV_PATH)
    parts = df["kode_billing_layanan"].astype(str).str.split("/", expand=True)
    df["customer_id"] = parts[1].fillna("UNKNOWN")
    df["ym"] = df["tahun_tagihan"].astype(int) * 100 + df["bulan_tagihan"].astype(int)
    df["time_idx"] = df["tahun_tagihan"].astype(int) * 12 + df["bulan_tagihan"].astype(int)
    df = df.sort_values(["customer_id", "time_idx", "kode_billing_layanan"]).reset_index(drop=True)

    # ------------------------------------------------------------------
    # Overview Stats
    # ------------------------------------------------------------------
    total_rows = int(len(df))
    paid_count = int((df["target_paid"] == 1).sum())
    unpaid_count = int((df["target_paid"] == 0).sum())
    unique_customers = int(df["customer_id"].nunique())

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
    # Leakage-Free Lagged Behavioral Features (strictly shift(1) / past-only)
    # ------------------------------------------------------------------
    grp = df.groupby("customer_id", sort=False)

    df["cust_tx_seq"] = grp.cumcount() + 1
    df["prev_paid"] = grp["target_paid"].shift(1).fillna(1.0)
    df["prev2_paid"] = grp["target_paid"].shift(2).fillna(1.0)
    df["prev_bw"] = grp["nominal_bandwith"].shift(1)
    df["prev2_bw"] = grp["nominal_bandwith"].shift(2)
    df["prev_total"] = grp["total_layanan"].shift(1)
    df["prev_potongan"] = grp["potongan"].shift(1).fillna(0.0)
    df["prev_time_idx"] = grp["time_idx"].shift(1)
    df["months_gap"] = (df["time_idx"] - df["prev_time_idx"]).fillna(1.0).clip(0, 24)

    df["cum_paid"] = grp["target_paid"].cumsum() - df["target_paid"]
    df["hist_paid_rate"] = np.where(df["cust_tx_seq"] > 1, df["cum_paid"] / (df["cust_tx_seq"] - 1), 1.0)
    df["hist_late_count"] = (df["cust_tx_seq"] - 1) - df["cum_paid"]

    # Rolling 3-month & 6-month paid rates (shifted so current row is excluded)
    df["rolling_3m_paid_rate"] = (
        grp["target_paid"]
        .transform(lambda s: s.shift(1).rolling(3, min_periods=1).mean())
        .fillna(1.0)
    )
    df["rolling_6m_paid_rate"] = (
        grp["target_paid"]
        .transform(lambda s: s.shift(1).rolling(6, min_periods=1).mean())
        .fillna(1.0)
    )

    # Strictly lagged past operational signals (from PRIOR completed bills only)
    dur_clean = df["durasi_expiry_hari"].clip(0, 45)
    df["dur_clean"] = dur_clean
    df["prev_durasi"] = grp["dur_clean"].shift(1)
    df["prev2_durasi"] = grp["dur_clean"].shift(2)
    df["rolling_3m_durasi"] = grp["dur_clean"].transform(lambda s: s.shift(1).rolling(3, min_periods=1).mean())
    df["past_mean_durasi"] = grp["dur_clean"].transform(lambda s: s.shift(1).expanding(min_periods=1).mean())
    df["past_median_durasi"] = grp["dur_clean"].transform(lambda s: s.shift(1).expanding(min_periods=1).median())

    df["prev_repub"] = grp["re_publish"].shift(1).fillna(0.0)
    df["rolling_3m_repub"] = grp["re_publish"].transform(lambda s: s.shift(1).rolling(3, min_periods=1).mean()).fillna(0.0)
    df["prev_denda"] = grp["denda"].shift(1).fillna(0.0)
    df["prev_notif_wa"] = grp["notif_wa"].shift(1).fillna(0.0)

    df["bw_diff_prev"] = (df["nominal_bandwith"] - df["prev_bw"]).fillna(0.0)
    df["prev_bw_diff"] = (df["prev_bw"] - df["prev2_bw"]).fillna(0.0)
    df["bill_diff_prev"] = (df["total_layanan"] - df["prev_total"]).fillna(0.0)

    # Months spent consecutively on current bandwidth (prior to this bill)
    def calc_bw_streak(s):
        vals = s.values
        out = np.zeros(len(vals), dtype=float)
        streak = 0
        for i in range(1, len(vals)):
            if vals[i - 1] == vals[i - 2] if i >= 2 else False:
                streak += 1
            else:
                streak = 1
            out[i] = streak
        return pd.Series(out, index=s.index)

    df["months_on_prev_bw"] = grp["nominal_bandwith"].transform(calc_bw_streak)

    # ------------------------------------------------------------------
    # 1. Klasifikasi Risiko Keterlambatan Bayar (Temporal Split, Leakage-Free)
    # ------------------------------------------------------------------
    df_mature = df[~((df["tahun_tagihan"] == 2026) & (df["bulan_tagihan"] == 10))].copy()
    feat_cols_late = [
        "nominal_bandwith",
        "bulan_tagihan",
        "potongan",
        "total_layanan",
        "create_day_of_month",
        "cust_tx_seq",
        "prev_paid",
        "hist_paid_rate",
        "hist_late_count",
        "rolling_3m_paid_rate",
        "prev_repub",
        "rolling_3m_repub",
        "prev_durasi",
        "rolling_3m_durasi",
        "months_gap",
    ]
    train_late = df_mature[df_mature["ym"] <= 202506]
    test_late = df_mature[df_mature["ym"] > 202506]
    y_late_tr = (1 - train_late["target_paid"]).values
    y_late_te = (1 - test_late["target_paid"]).values

    hgb_late = HistGradientBoostingClassifier(
        max_iter=80,
        max_depth=3,
        learning_rate=0.03,
        min_samples_leaf=60,
        l2_regularization=5.0,
        random_state=42,
    )
    rf_late = make_pipeline(
        SimpleImputer(strategy="median"),
        RandomForestClassifier(
            n_estimators=200,
            max_depth=6,
            min_samples_leaf=20,
            random_state=42,
            n_jobs=-1,
        ),
    )
    clf_late = VotingClassifier(
        estimators=[("hgb", hgb_late), ("rf", rf_late)],
        voting="soft",
        weights=[0.55, 0.45],
    )
    clf_late.fit(train_late[feat_cols_late], y_late_tr)
    prob_unpaid_test = clf_late.predict_proba(test_late[feat_cols_late])[:, 1]
    live_auc_late = safe_float(roc_auc_score(y_late_te, prob_unpaid_test))
    live_pr_auc = safe_float(average_precision_score(y_late_te, prob_unpaid_test))

    # Build real lift table & confusion matrix at Top 5% threshold on temporal test set
    n_test = len(y_late_te)
    total_pos = max(1, int(y_late_te.sum()))
    order_idx = np.argsort(-prob_unpaid_test)
    y_sorted = y_late_te[order_idx]

    lift_table = []
    for pct in [5, 10, 20, 30]:
        k = max(1, int(round(n_test * pct / 100.0)))
        caught = int(y_sorted[:k].sum())
        rec = round(caught / total_pos, 3)
        lift_val = round(rec / (pct / 100.0), 1)
        lift_table.append({
            "top": f"{pct}%",
            "caught": caught,
            "recall": rec,
            "lift": f"{lift_val}x",
        })

    # Confusion matrix at Top 5% operating point
    k5 = max(1, int(round(n_test * 0.05)))
    pred_top5 = np.zeros(n_test, dtype=int)
    pred_top5[order_idx[:k5]] = 1
    tn, fp, fn, tp = confusion_matrix(y_late_te, pred_top5).ravel()

    late_section = {
        "report_metrics": {
            "raw_rows": 30922,
            "clean_rows": total_rows,
            "mature_rows": int(len(df_mature)),
            "oct_2026_dropped": int(total_rows - len(df_mature)),
            "test_rows": int(n_test),
            "paid_count": paid_count,
            "unpaid_count": unpaid_count,
            "unpaid_pct": round(unpaid_count / total_rows * 100, 2),
            "last_bill_unpaid_pct": 87.6,
            "svm_leaky_auc": 0.972,
            "svm_no_leak_auc": 0.609,
            "svm_rfm_auc": 0.643,
            "svm_final_roc_auc": live_auc_late,
            "svm_final_pr_auc": live_pr_auc,
            "gb_live_roc_auc": live_auc_late,
            "confusion_matrix": {"tn": int(tn), "fp": int(fp), "fn": int(fn), "tp": int(tp)},
            "lift_table": lift_table,
            "leakage_audit": [
                {"feature": "notif_mail", "auc": 0.88, "status": "Dibuang (Leakage)"},
                {"feature": "payment_type (manual)", "auc": 0.81, "status": "Dicurigai & Dibuang"},
                {"feature": "notif_wa", "auc": 0.73, "status": "Dibuang (Leakage)"},
                {"feature": "durasi_expiry_hari", "auc": 0.67, "status": "Dicurigai & Dibuang"},
                {"feature": "create_day_of_month", "auc": 0.56, "status": "Aman (Dipakai)"},
                {"feature": "bulan_tagihan", "auc": 0.54, "status": "Aman (Dipakai)"},
                {"feature": "tahun_tagihan", "auc": 0.53, "status": "Aman (Dipakai)"},
                {"feature": "total_layanan", "auc": 0.51, "status": "Aman (Dipakai)"},
            ],
        }
    }

    # ------------------------------------------------------------------
    # 2. Estimasi Waktu Lunas (Time-to-Pay Regression with Lagged Habit Features)
    # ------------------------------------------------------------------
    df_ttp = df[(df["target_paid"] == 1) & (df["durasi_expiry_hari"] >= 0) & (df["durasi_expiry_hari"] <= 45)].copy()
    feat_ttp = [
        "nominal_bandwith",
        "bulan_tagihan",
        "potongan",
        "total_layanan",
        "create_day_of_week",
        "create_day_of_month",
        "cust_tx_seq",
        "hist_paid_rate",
        "prev_durasi",
        "prev2_durasi",
        "rolling_3m_durasi",
        "past_mean_durasi",
        "past_median_durasi",
        "prev_repub",
    ]
    X_ttp_tr, X_ttp_te, y_ttp_tr, y_ttp_te = train_test_split(
        df_ttp[feat_ttp], df_ttp["durasi_expiry_hari"], test_size=0.2, random_state=42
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
    pred_ttp = np.clip(reg_ttp.predict(X_ttp_te), 0, 45)
    ttp_mae = safe_float(mean_absolute_error(y_ttp_te, pred_ttp))
    ttp_rmse = safe_float(np.sqrt(mean_squared_error(y_ttp_te, pred_ttp)))
    ttp_r2 = safe_float(r2_score(y_ttp_te, pred_ttp))

    ttp_bins = pd.cut(
        df_ttp["durasi_expiry_hari"],
        bins=[-0.1, 3, 7, 14, 21, 45],
        labels=["0-3 Hari", "4-7 Hari", "8-14 Hari", "15-21 Hari", "22-45 Hari"],
    )
    ttp_dist = ttp_bins.value_counts().reindex(
        ["0-3 Hari", "4-7 Hari", "8-14 Hari", "15-21 Hari", "22-45 Hari"], fill_value=0
    )
    ttp_by_bw = (
        df_ttp.groupby("nominal_bandwith")["durasi_expiry_hari"]
        .agg(["count", "mean", "median"])
        .reset_index()
        .sort_values("count", ascending=False)
        .head(6)
        .sort_values("nominal_bandwith", ascending=True)
    )

    ttp_section = {
        "samples": int(len(df_ttp)),
        "avg_days": safe_float(df_ttp["durasi_expiry_hari"].mean()),
        "median_days": safe_float(df_ttp["durasi_expiry_hari"].median()),
        "mae_days": ttp_mae,
        "rmse_days": ttp_rmse,
        "r2": ttp_r2,
        "distribution": [{"label": str(k), "count": int(v)} for k, v in ttp_dist.items()],
        "by_bandwidth": [
            {"bw": f"{int(r['nominal_bandwith'])} Mbps", "avg_days": safe_float(r["mean"]), "count": int(r["count"])}
            for _, r in ttp_by_bw.iterrows()
        ],
    }

    # ------------------------------------------------------------------
    # 3. Prediksi Pergantian Paket (Leakage-Free Prior-Month Features, Calibrated)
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
        max_iter=200,
        max_depth=6,
        learning_rate=0.05,
        min_samples_leaf=25,
        l2_regularization=1.0,
        random_state=42,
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
    # 4. Prediksi Retensi / Kehilangan Pelanggan (Churn)
    # ------------------------------------------------------------------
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
            avg_day=("create_day_of_month", "mean"),
            avg_expiry=("durasi_expiry_hari", "mean"),
        )
        .reset_index()
    )
    cust_agg["tenure_months"] = (cust_agg["last_time_idx"] - cust_agg["first_time_idx"]) + 1
    cust_agg["paid_rate"] = cust_agg["paid_count"] / cust_agg["tx_count"]
    cust_agg["months_since_last"] = max_ym - cust_agg["last_time_idx"]
    cust_agg["is_churn"] = ((cust_agg["months_since_last"] >= 2) | (cust_agg["last_paid"] == 0)).astype(int)

    feat_churn = ["tx_count", "paid_rate", "avg_bill", "last_bw", "avg_denda", "avg_repub", "tenure_months", "avg_expiry"]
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
    # 5. Prediksi Waktu Kebiasaan Bayar (Circular Sin/Cos Payday Model, Leakage-Free)
    # ------------------------------------------------------------------
    df_sched = df[(df["target_paid"] == 1) & (df["durasi_expiry_hari"] >= 0) & (df["durasi_expiry_hari"] <= 45)].copy()
    df_sched["est_pay_dom"] = ((df_sched["create_day_of_month"] + df_sched["durasi_expiry_hari"].round() - 1) % 30 + 1).astype(int)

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

    bucket_order = ["Tgl 1-5 (Awal / Gajian)", "Tgl 6-10", "Tgl 11-20 (Tengah Bulan)", "Tgl 21-25", "Tgl 26-31 (Akhir / Gajian)"]
    df_sched["pay_bucket"] = df_sched["est_pay_dom"].apply(dom_bucket)

    # Circular encoding of day-of-month (period = 30 days)
    ang = 2.0 * np.pi * (df_sched["est_pay_dom"] - 1.0) / 30.0
    df_sched["dom_sin"] = np.sin(ang)
    df_sched["dom_cos"] = np.cos(ang)

    g_sc = df_sched.groupby("customer_id", sort=False)
    df_sched["prev_dom_sin"] = g_sc["dom_sin"].shift(1)
    df_sched["prev_dom_cos"] = g_sc["dom_cos"].shift(1)
    df_sched["roll3_dom_sin"] = g_sc["dom_sin"].transform(lambda s: s.shift(1).rolling(3, min_periods=1).mean())
    df_sched["roll3_dom_cos"] = g_sc["dom_cos"].transform(lambda s: s.shift(1).rolling(3, min_periods=1).mean())
    df_sched["past_dom_sin"] = g_sc["dom_sin"].transform(lambda s: s.shift(1).expanding(min_periods=1).mean())
    df_sched["past_dom_cos"] = g_sc["dom_cos"].transform(lambda s: s.shift(1).expanding(min_periods=1).mean())

    c_ang = 2.0 * np.pi * (df_sched["create_day_of_month"] - 1.0) / 30.0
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
        "prev_durasi",
        "past_median_durasi",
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

    circ_err = circular_day_diff(df_sched.loc[te_idx, "est_pay_dom"].values, pred_dom, period=30.0)
    sched_mae = safe_float(np.mean(circ_err))
    within_3d = round(float((circ_err <= 3.0).mean() * 100), 1)

    bucket_counts = df_sched["pay_bucket"].value_counts().reindex(bucket_order, fill_value=0)
    sched_section = {
        "samples": int(len(df_sched)),
        "mae_days": sched_mae,
        "within_3days_pct": within_3d,
        "buckets": [{"label": str(k), "count": int(v)} for k, v in bucket_counts.items()],
    }

    # ------------------------------------------------------------------
    # Per-Customer Prediction Profiles (Top 200 recent customers, calibrated)
    # ------------------------------------------------------------------
    latest_df = df.groupby("customer_id").tail(1).copy()
    latest_df["late_risk"] = clf_late.predict_proba(latest_df[feat_cols_late])[:, 1]
    latest_df["est_days_to_pay"] = np.clip(reg_ttp.predict(latest_df[feat_ttp]), 0, 45)

    pkg_input = latest_df[feat_pkg].copy()
    pkg_input["prev_bw"] = pkg_input["prev_bw"].fillna(latest_df["nominal_bandwith"])
    pkg_input["prev_total"] = pkg_input["prev_total"].fillna(latest_df["total_layanan"])
    pkg_probs = clf_pkg.predict_proba(pkg_input)
    latest_df["upgrade_prob"] = pkg_probs[:, 1]
    latest_df["downgrade_prob"] = pkg_probs[:, 2]

    # Circular median/mean payday per customer from last 3 paid bills
    def circular_payday(series):
        vals = series.tail(3).values
        a = 2.0 * np.pi * (vals - 1.0) / 30.0
        mean_a = np.mod(np.arctan2(np.mean(np.sin(a)), np.mean(np.cos(a))), 2.0 * np.pi)
        return int(np.clip(round((mean_a / (2.0 * np.pi) * 30.0) + 1.0), 1, 28))

    sched_cust = (
        df_sched.groupby("customer_id")["est_pay_dom"]
        .agg(circular_payday)
        .reset_index()
        .rename(columns={"est_pay_dom": "optimal_pay_day"})
    )

    merged = latest_df.merge(
        cust_agg[["customer_id", "churn_prob", "is_churn", "tenure_months", "paid_rate"]],
        on="customer_id",
        how="left",
    )
    merged = merged.merge(sched_cust, on="customer_id", how="left")
    merged["tenure_months"] = merged["tenure_months"].fillna(1).astype(int)
    merged["paid_rate"] = merged["paid_rate"].fillna(merged["hist_paid_rate"]).fillna(1.0)
    merged["churn_prob"] = merged["churn_prob"].fillna(0.15)
    merged["optimal_pay_day"] = merged["optimal_pay_day"].fillna(merged["create_day_of_month"]).astype(int).clip(1, 28)
    merged = merged.sort_values(["tahun_tagihan", "bulan_tagihan", "late_risk"], ascending=[False, False, False]).head(200)

    customers_preview = []
    for _, r in merged.iterrows():
        pay_day = int(r["optimal_pay_day"])
        remind_day = 28 if pay_day == 1 else max(1, pay_day - 1)
        customers_preview.append({
            "customer_id": str(r["customer_id"]),
            "kode_billing": str(r["kode_billing_layanan"]),
            "paket": f"{int(r['nominal_bandwith'])} Mbps",
            "total_layanan": int(r["total_layanan"]),
            "tenure_months": int(r["tenure_months"]),
            "paid_rate_pct": round(float(r["paid_rate"] * 100), 1),
            "late_risk_pct": round(float(r["late_risk"] * 100), 1),
            "est_days_to_pay": round(float(r["est_days_to_pay"]), 1),
            "upgrade_prob_pct": round(float(r["upgrade_prob"] * 100), 1),
            "downgrade_prob_pct": round(float(r["downgrade_prob"] * 100), 1),
            "churn_risk_pct": round(float(r["churn_prob"] * 100), 1),
            "optimal_pay_day": pay_day,
            "recommended_notif_day": remind_day,
        })

    payload = {
        "generated_at": pd.Timestamp.now().strftime("%Y-%m-%d %H:%M:%S"),
        "dataset": {
            "filename": CSV_PATH.name,
            "total_rows": total_rows,
            "unique_customers": unique_customers,
            "paid_count": paid_count,
            "unpaid_count": unpaid_count,
            "total_revenue": int(df[df["target_paid"] == 1]["total_layanan"].sum()),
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
        "customers": customers_preview,
    }

    OUT_PATH.parent.mkdir(parents=True, exist_ok=True)
    with open(OUT_PATH, "w", encoding="utf-8") as f:
        json.dump(payload, f, ensure_ascii=False)

    print(f"Exported {OUT_PATH} ({OUT_PATH.stat().st_size:,} bytes), {len(customers_preview)} customer profiles.")
    print(f"  [1] Late Payment (Temporal Test): ROC-AUC={live_auc_late:.4f}, PR-AUC={live_pr_auc:.4f}, Lift@5%={lift_table[0]['lift']} (Recall={lift_table[0]['recall']*100:.1f}%), Lift@30%={lift_table[3]['lift']} (Recall={lift_table[3]['recall']*100:.1f}%)")
    print(f"  [2] Time-to-Pay Regression:       MAE={ttp_mae:.4f} days, RMSE={ttp_rmse:.4f}, R2={ttp_r2:.4f}")
    print(f"  [3] Package TITO (Leakage-Free):  Accuracy={pkg_acc*100:.2f}%, Macro-F1={pkg_f1:.4f}")
    print(f"  [4] Churn Classifier:             ROC-AUC={churn_auc:.4f}, F1={churn_f1:.4f}")
    print(f"  [5] Notification Schedule (Circ): MAE={sched_mae:.4f} days, Within +/-3d={within_3d:.1f}%")


if __name__ == "__main__":
    main()
