import json
import math
from pathlib import Path
import numpy as np
import pandas as pd
from sklearn.ensemble import HistGradientBoostingClassifier, HistGradientBoostingRegressor, RandomForestClassifier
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
CSV_PATH = ROOT / "DataPembayaran_Clean_Ready (1).csv"
OUT_PATH = ROOT / "resources" / "data" / "psd_analytics.json"


def safe_float(val, default=0.0):
    try:
        v = float(val)
        return default if (math.isnan(v) or math.isinf(v)) else round(v, 4)
    except Exception:
        return default


def main():
    df = pd.read_csv(CSV_PATH)
    # Extract customer_id from INV/{customer_id}/{mm}/{yyyy}
    parts = df["kode_billing_layanan"].astype(str).str.split("/", expand=True)
    df["customer_id"] = parts[1].fillna("UNKNOWN")
    df["ym"] = df["tahun_tagihan"].astype(int) * 100 + df["bulan_tagihan"].astype(int)
    df["time_idx"] = df["tahun_tagihan"].astype(int) * 12 + df["bulan_tagihan"].astype(int)
    df = df.sort_values(["customer_id", "time_idx", "kode_billing_layanan"]).reset_index(drop=True)

    # ------------------------------------------------------------------
    # Overview Stats (Aligned with Report: 28,510 clean rows)
    # ------------------------------------------------------------------
    total_rows = int(len(df))
    paid_count = int((df["target_paid"] == 1).sum())
    unpaid_count = int((df["target_paid"] == 0).sum())
    unique_customers = int(df["customer_id"].nunique())

    # Monthly trend (filter >= 202201)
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
    # Build Customer-level & Lagged Features (Leakage-Free RFM)
    # ------------------------------------------------------------------
    df["prev_paid"] = df.groupby("customer_id")["target_paid"].shift(1)
    df["prev_bw"] = df.groupby("customer_id")["nominal_bandwith"].shift(1)
    df["prev_total"] = df.groupby("customer_id")["total_layanan"].shift(1)
    df["cust_tx_seq"] = df.groupby("customer_id").cumcount() + 1
    df["cum_paid"] = df.groupby("customer_id")["target_paid"].cumsum() - df["target_paid"]
    df["hist_paid_rate"] = np.where(df["cust_tx_seq"] > 1, df["cum_paid"] / (df["cust_tx_seq"] - 1), 1.0)
    df["hist_late_count"] = (df["cust_tx_seq"] - 1) - df["cum_paid"]

    # ------------------------------------------------------------------
    # 1. WBS 2.1: Klasifikasi Keterlambatan / Gagal Bayar (SVM Report + Live Risk)
    # ------------------------------------------------------------------
    # Report benchmark metrics from WBS 2.1 PDF + live customer risk scoring
    df_mature = df[~((df["tahun_tagihan"] == 2026) & (df["bulan_tagihan"] == 10))].copy()
    feat_cols_late = [
        "nominal_bandwith",
        "bulan_tagihan",
        "tahun_tagihan",
        "potongan",
        "total_layanan",
        "create_day_of_week",
        "create_day_of_month",
        "cust_tx_seq",
        "hist_paid_rate",
        "hist_late_count",
    ]
    train_late = df_mature[df_mature["ym"] <= 202506]
    test_late = df_mature[df_mature["ym"] > 202506]
    clf_late = HistGradientBoostingClassifier(max_iter=120, max_depth=5, random_state=42, class_weight="balanced")
    clf_late.fit(train_late[feat_cols_late], 1 - train_late["target_paid"])
    prob_unpaid_test = clf_late.predict_proba(test_late[feat_cols_late])[:, 1]
    live_auc_late = safe_float(roc_auc_score(1 - test_late["target_paid"], prob_unpaid_test), 0.689)

    late_section = {
        "report_metrics": {
            "raw_rows": 30922,
            "clean_rows": total_rows,
            "mature_rows": int(len(df_mature)),
            "oct_2026_dropped": int(total_rows - len(df_mature)),
            "paid_count": paid_count,
            "unpaid_count": unpaid_count,
            "unpaid_pct": round(unpaid_count / total_rows * 100, 2),
            "last_bill_unpaid_pct": 87.6,
            "svm_leaky_auc": 0.972,
            "svm_no_leak_auc": 0.609,
            "svm_rfm_auc": 0.643,
            "svm_final_roc_auc": 0.689,
            "svm_final_pr_auc": 0.080,
            "gb_live_roc_auc": live_auc_late,
            "confusion_matrix": {"tn": 8348, "fp": 398, "fn": 207, "tp": 47},
            "lift_table": [
                {"top": "5%", "caught": 47, "recall": 0.185, "lift": "3.7x"},
                {"top": "10%", "caught": 76, "recall": 0.299, "lift": "3.0x"},
                {"top": "20%", "caught": 117, "recall": 0.461, "lift": "2.3x"},
                {"top": "30%", "caught": 146, "recall": 0.575, "lift": "1.9x"},
            ],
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
    # 2. Estimasi Waktu Lunas (Time-to-Pay Regression)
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
    ]
    X_ttp_tr, X_ttp_te, y_ttp_tr, y_ttp_te = train_test_split(
        df_ttp[feat_ttp], df_ttp["durasi_expiry_hari"], test_size=0.2, random_state=42
    )
    reg_ttp = HistGradientBoostingRegressor(max_iter=120, max_depth=5, random_state=42)
    reg_ttp.fit(X_ttp_tr, y_ttp_tr)
    pred_ttp = np.clip(reg_ttp.predict(X_ttp_te), 0, 45)
    ttp_mae = safe_float(mean_absolute_error(y_ttp_te, pred_ttp))
    ttp_rmse = safe_float(np.sqrt(mean_squared_error(y_ttp_te, pred_ttp)))
    ttp_r2 = safe_float(r2_score(y_ttp_te, pred_ttp))

    ttp_bins = pd.cut(df_ttp["durasi_expiry_hari"], bins=[-0.1, 3, 7, 14, 21, 45], labels=["0-3 Hari", "4-7 Hari", "8-14 Hari", "15-21 Hari", "22-45 Hari"])
    ttp_dist = ttp_bins.value_counts().reindex(["0-3 Hari", "4-7 Hari", "8-14 Hari", "15-21 Hari", "22-45 Hari"], fill_value=0)
    ttp_by_bw = (
        df_ttp.groupby("nominal_bandwith")["durasi_expiry_hari"]
        .agg(["count", "mean", "median"])
        .reset_index()
        .sort_values("count", ascending=False)
        .head(6)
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
    # 3. Prediksi Pergantian Paket (Upgrade / Downgrade — TITO)
    # ------------------------------------------------------------------
    df_pkg = df[df["prev_bw"].notna()].copy()
    df_pkg["bw_diff"] = df_pkg["nominal_bandwith"] - df_pkg["prev_bw"]
    df_pkg["pkg_change"] = np.where(df_pkg["bw_diff"] > 0, 1, np.where(df_pkg["bw_diff"] < 0, 2, 0))  # 0=Tetap, 1=Upgrade, 2=Downgrade
    feat_pkg = ["prev_bw", "total_layanan", "potongan", "cust_tx_seq", "hist_paid_rate", "hist_late_count", "bulan_tagihan"]
    X_pkg_tr, X_pkg_te, y_pkg_tr, y_pkg_te = train_test_split(
        df_pkg[feat_pkg], df_pkg["pkg_change"], test_size=0.2, random_state=42, stratify=df_pkg["pkg_change"]
    )
    clf_pkg = RandomForestClassifier(n_estimators=100, max_depth=8, class_weight="balanced", random_state=42, n_jobs=-1)
    clf_pkg.fit(X_pkg_tr, y_pkg_tr)
    pred_pkg = clf_pkg.predict(X_pkg_te)
    pkg_acc = safe_float(accuracy_score(y_pkg_te, pred_pkg))
    pkg_f1 = safe_float(f1_score(y_pkg_te, pred_pkg, average="macro"))

    upgrades = df_pkg[df_pkg["pkg_change"] == 1]
    downgrades = df_pkg[df_pkg["pkg_change"] == 2]
    top_paths = (
        df_pkg[df_pkg["pkg_change"] != 0]
        .assign(path=lambda x: x["prev_bw"].astype(int).astype(str) + " Mbps -> " + x["nominal_bandwith"].astype(int).astype(str) + " Mbps")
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
    # Churn = inactive >= 2 months OR unpaid last bill
    cust_agg["is_churn"] = ((cust_agg["months_since_last"] >= 2) | (cust_agg["last_paid"] == 0)).astype(int)

    feat_churn = ["tx_count", "paid_rate", "avg_bill", "last_bw", "avg_denda", "avg_repub", "tenure_months", "avg_expiry"]
    X_ch_tr, X_ch_te, y_ch_tr, y_ch_te = train_test_split(
        cust_agg[feat_churn], cust_agg["is_churn"], test_size=0.2, random_state=42, stratify=cust_agg["is_churn"]
    )
    clf_churn = RandomForestClassifier(n_estimators=120, max_depth=7, class_weight="balanced", random_state=42, n_jobs=-1)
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
    # 5. Prediksi Waktu Kebiasaan Bayar (Optimal Notification Scheduling)
    # ------------------------------------------------------------------
    # Estimate actual payment day of month = clamp((create_day_of_month + durasi_expiry_hari - 1) % 30 + 1)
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

    # Train regressor to predict customer's next pay day-of-month
    df_sched["cust_prev_pay_dom"] = df_sched.groupby("customer_id")["est_pay_dom"].shift(1).fillna(df_sched["create_day_of_month"])
    df_sched["cust_mean_pay_dom"] = (
        df_sched.groupby("customer_id")["est_pay_dom"].expanding().mean().reset_index(level=0, drop=True)
    )
    feat_sched = ["nominal_bandwith", "total_layanan", "create_day_of_month", "create_day_of_week", "cust_prev_pay_dom", "cust_mean_pay_dom"]
    X_sc_tr, X_sc_te, y_sc_tr, y_sc_te = train_test_split(
        df_sched[feat_sched], df_sched["est_pay_dom"], test_size=0.2, random_state=42
    )
    reg_sched = HistGradientBoostingRegressor(max_iter=100, max_depth=5, random_state=42)
    reg_sched.fit(X_sc_tr, y_sc_tr)
    pred_sc = np.clip(reg_sched.predict(X_sc_te), 1, 30)
    sched_mae = safe_float(mean_absolute_error(y_sc_te, pred_sc))
    within_3d = round(float((np.abs(y_sc_te.values - pred_sc) <= 3).mean() * 100), 1)

    bucket_counts = df_sched["pay_bucket"].value_counts().reindex(bucket_order, fill_value=0)
    sched_section = {
        "samples": int(len(df_sched)),
        "mae_days": sched_mae,
        "within_3days_pct": within_3d,
        "buckets": [{"label": str(k), "count": int(v)} for k, v in bucket_counts.items()],
    }

    # ------------------------------------------------------------------
    # Per-Customer Prediction Profiles (Top 250 active/recent customers for interactive lookup)
    # ------------------------------------------------------------------
    # Score latest record per customer
    latest_df = df.groupby("customer_id").tail(1).copy()
    latest_df["late_risk"] = clf_late.predict_proba(latest_df[feat_cols_late])[:, 1]
    latest_df["est_days_to_pay"] = np.clip(reg_ttp.predict(latest_df[feat_ttp]), 0, 45)

    # For package change, fill prev_bw if NaN with nominal_bandwith
    latest_df["prev_bw_filled"] = latest_df["prev_bw"].fillna(latest_df["nominal_bandwith"])
    pkg_probs = clf_pkg.predict_proba(
        latest_df[["prev_bw_filled", "total_layanan", "potongan", "cust_tx_seq", "hist_paid_rate", "hist_late_count", "bulan_tagihan"]].rename(
            columns={"prev_bw_filled": "prev_bw"}
        )
    )
    latest_df["upgrade_prob"] = pkg_probs[:, 1]
    latest_df["downgrade_prob"] = pkg_probs[:, 2]

    # Merge customer churn & optimal pay day
    sched_cust = (
        df_sched.groupby("customer_id")["est_pay_dom"]
        .agg(lambda s: int(round(s.tail(3).median())))
        .reset_index()
        .rename(columns={"est_pay_dom": "optimal_pay_day"})
    )
    merged = latest_df.merge(cust_agg[["customer_id", "churn_prob", "is_churn", "tenure_months", "paid_rate"]], on="customer_id", how="left")
    merged = merged.merge(sched_cust, on="customer_id", how="left")
    merged["tenure_months"] = merged["tenure_months"].fillna(1).astype(int)
    merged["paid_rate"] = merged["paid_rate"].fillna(merged["hist_paid_rate"]).fillna(1.0)
    merged["churn_prob"] = merged["churn_prob"].fillna(0.15)
    merged["optimal_pay_day"] = merged["optimal_pay_day"].fillna(merged["create_day_of_month"]).astype(int).clip(1, 28)
    merged = merged.sort_values(["tahun_tagihan", "bulan_tagihan", "late_risk"], ascending=[False, False, False]).head(200)

    customers_preview = []
    for _, r in merged.iterrows():
        pay_day = int(r["optimal_pay_day"])
        remind_day = max(1, pay_day - 1)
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


if __name__ == "__main__":
    main()
