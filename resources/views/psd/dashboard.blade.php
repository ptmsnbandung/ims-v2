<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Dashboard Proyek Sains Data — Supervised Learning Pembayaran</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <script defer src="https://cdn.jsdelivr.net/npm/alpinejs@3.x.x/dist/cdn.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.1/dist/chart.umd.min.js"></script>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&family=JetBrains+Mono:wght@500;700&display=swap" rel="stylesheet">
    <style>
        body { font-family: 'Plus Jakarta Sans', system-ui, sans-serif; background: #f3f7f6; color: #0f172a; }
        .font-mono { font-family: 'JetBrains Mono', monospace; }
        [x-cloak] { display: none !important; }
        .psd-hero { background: linear-gradient(135deg, #073b37 0%, #0b4f4a 55%, #0f766e 100%); }
        .psd-card { background: #ffffff; border: 1px solid #e2ece9; border-radius: 16px; box-shadow: 0 2px 10px rgba(7, 59, 55, 0.04); }
        .psd-tab-active { background: #0b4f4a; color: #ffffff; box-shadow: 0 4px 12px rgba(11, 79, 74, 0.25); }
        .psd-tab-idle { background: #ffffff; color: #475569; border: 1px solid #dce7e4; }
        .psd-tab-idle:hover { background: #eef6f4; color: #0b4f4a; }
        .no-scrollbar::-webkit-scrollbar { display: none; }
        .no-scrollbar { -ms-overflow-style: none; scrollbar-width: none; }
    </style>
</head>
<body class="min-h-screen antialiased" x-data="psdApp()" x-init="init()">

    <!-- Top Hero Header (Standalone, Outside IMS2 Login) -->
    <header class="psd-hero text-white shadow-lg">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-4 sm:py-6">
            <div class="flex flex-col md:flex-row md:items-center md:justify-between gap-3 sm:gap-4">
                <div>
                    <div class="inline-flex items-center gap-2 px-2.5 py-0.5 sm:px-3 sm:py-1 rounded-full bg-white/10 border border-white/15 text-[10px] sm:text-[11px] font-semibold tracking-wide text-emerald-200 mb-1.5 sm:mb-2">
                        <span class="w-1.5 h-1.5 sm:w-2 sm:h-2 rounded-full bg-amber-400 animate-pulse"></span>
                        <span>PROYEK SAINS DATA &middot; SUPERVISED LEARNING</span>
                    </div>
                    <h1 class="text-xl sm:text-3xl font-extrabold tracking-tight leading-snug">Dashboard Prediksi &amp; Analitik Pembayaran</h1>
                    <p class="text-[11px] sm:text-sm text-emerald-100/85 mt-1 leading-relaxed">
                        Dataset: <span class="font-mono font-semibold text-white" x-text="data.dataset.filename"></span>
                        &middot; <span class="font-mono" x-text="fmtNum(data.dataset.total_rows)"></span> baris bersih
                        &middot; <span class="font-mono" x-text="fmtNum(data.dataset.unique_customers)"></span> pelanggan unik
                    </p>
                </div>
                <div class="flex flex-wrap items-center gap-2.5">
                    <div class="w-full md:w-auto px-3.5 py-2 rounded-xl bg-white/10 border border-white/15 text-xs">
                        <div class="text-[10px] uppercase tracking-wider text-emerald-200">Tim Proyek</div>
                        <div class="font-semibold text-white">Azmi (Ketua), Faiz, Kaka, Rijal, Razan</div>
                    </div>
                </div>
            </div>

            <!-- Navigation Tabs (Horizontal Scroll on Mobile) -->
            <div class="flex overflow-x-auto no-scrollbar sm:flex-wrap items-center gap-1.5 sm:gap-2 mt-4 sm:mt-6 -mx-1 px-1 pb-0.5">
                <template x-for="t in tabs" :key="t.id">
                    <button type="button"
                            @click="switchTab(t.id)"
                            :class="activeTab === t.id ? 'bg-white text-[#073b37] shadow-md' : 'bg-white/10 text-emerald-100 hover:bg-white/20'"
                            class="px-3 sm:px-3.5 py-2 rounded-xl text-[11px] sm:text-xs font-bold transition cursor-pointer flex items-center gap-1.5 whitespace-nowrap shrink-0">
                        <span x-text="t.label"></span>
                    </button>
                </template>
            </div>
        </div>
    </header>

    <main class="max-w-7xl mx-auto px-3.5 sm:px-6 lg:px-8 py-5 sm:py-7 space-y-5 sm:space-y-6">

        <!-- Per-Menu Info Dropdown -->
        <div class="psd-card overflow-hidden border-l-4 border-l-[#0b4f4a]">
            <button type="button"
                    @click="infoOpen = !infoOpen"
                    class="w-full px-4 py-3 flex items-center justify-between gap-3 text-left hover:bg-emerald-50/40 transition cursor-pointer">
                <div class="flex items-center gap-2.5 min-w-0">
                    <span class="w-7 h-7 rounded-lg bg-[#0b4f4a]/10 text-[#0b4f4a] flex items-center justify-center shrink-0">
                        <svg class="w-4 h-4" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" d="m11.25 11.25.041-.02a.75.75 0 0 1 1.063.852l-.708 2.836a.75.75 0 0 0 1.063.853l.041-.021M21 12a9 9 0 1 1-18 0 9 9 0 0 1 18 0Zm-9-3.75h.008v.008H12V8.25Z" />
                        </svg>
                    </span>
                    <div class="min-w-0">
                        <div class="text-xs sm:text-sm font-bold text-slate-800 truncate">
                            Informasi Menu: <span class="text-[#0b4f4a]" x-text="currentGuide.title"></span>
                        </div>
                        <div class="text-[11px] text-slate-500 truncate" x-text="infoOpen ? 'Klik untuk menutup penjelasan menu' : 'Klik untuk melihat isi menu &amp; insight yang didapat'"></div>
                    </div>
                </div>
                <svg class="w-4 h-4 text-slate-400 shrink-0 transition-transform duration-200"
                     :class="infoOpen ? 'rotate-180 text-[#0b4f4a]' : ''"
                     xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2.2" stroke="currentColor">
                    <path stroke-linecap="round" stroke-linejoin="round" d="m19.5 8.25-7.5 7.5-7.5-7.5" />
                </svg>
            </button>

            <div x-show="infoOpen" x-transition x-cloak class="px-4 pb-4 pt-2 border-t border-slate-100 bg-slate-50/50">
                <div class="grid grid-cols-1 md:grid-cols-2 gap-4 text-xs">
                    <div class="p-3.5 rounded-xl bg-white border border-slate-200/80">
                        <div class="text-[11px] font-bold uppercase tracking-wider text-[#0b4f4a] mb-1.5">Isi &amp; Tujuan Menu</div>
                        <p class="text-slate-600 leading-relaxed" x-text="currentGuide.about"></p>
                    </div>
                    <div class="p-3.5 rounded-xl bg-white border border-slate-200/80">
                        <div class="text-[11px] font-bold uppercase tracking-wider text-amber-700 mb-1.5">Informasi / Insight yang Didapat</div>
                        <ul class="space-y-1.5 text-slate-600 list-disc list-inside">
                            <template x-for="(item, i) in currentGuide.insights" :key="i">
                                <li class="leading-relaxed" x-text="item"></li>
                            </template>
                        </ul>
                    </div>
                </div>
            </div>
        </div>

        <!-- TAB 0: OVERVIEW -->
        <section x-show="activeTab === 'overview'" x-cloak class="space-y-5 sm:space-y-6">
            <!-- Top KPI Cards -->
            <div class="grid grid-cols-2 lg:grid-cols-5 gap-3 sm:gap-4">
                <div class="psd-card p-3.5 sm:p-5">
                    <div class="text-[10px] sm:text-[11px] font-bold uppercase tracking-wider text-slate-400">Data Bersih Siap Model</div>
                    <div class="text-xl sm:text-2xl font-extrabold font-mono text-[#0b4f4a] mt-1" x-text="fmtNum(data.dataset.total_rows)"></div>
                    <div class="text-[10px] sm:text-[11px] text-slate-500 mt-1">Dari 30.922 mentah (<span class="font-mono" x-text="fmtNum(data.dataset.unique_customers)"></span> plg)</div>
                </div>
                <div class="psd-card p-3.5 sm:p-5">
                    <div class="text-[10px] sm:text-[11px] font-bold uppercase tracking-wider text-slate-400">1. Late Payment (SVM)</div>
                    <div class="text-xl sm:text-2xl font-extrabold font-mono text-amber-600 mt-1" x-text="data.late_payment.report_metrics.svm_final_roc_auc"></div>
                    <div class="text-[10px] sm:text-[11px] text-slate-500 mt-1">ROC-AUC (Lift Top 5%: <span class="font-bold text-[#0b4f4a]">3,7&times;</span>)</div>
                </div>
                <div class="psd-card p-3.5 sm:p-5">
                    <div class="text-[10px] sm:text-[11px] font-bold uppercase tracking-wider text-slate-400">2. Time-to-Pay Reg.</div>
                    <div class="text-xl sm:text-2xl font-extrabold font-mono text-emerald-700 mt-1"><span x-text="data.time_to_pay.mae_days"></span> <span class="text-xs sm:text-sm font-sans">hari</span></div>
                    <div class="text-[10px] sm:text-[11px] text-slate-500 mt-1">MAE lunas (R&sup2; <span class="font-mono" x-text="data.time_to_pay.r2"></span>)</div>
                </div>
                <div class="psd-card p-3.5 sm:p-5">
                    <div class="text-[10px] sm:text-[11px] font-bold uppercase tracking-wider text-slate-400">3. TITO &amp; 4. Churn</div>
                    <div class="text-xl sm:text-2xl font-extrabold font-mono text-cyan-700 mt-1"><span x-text="(data.package_tito.accuracy * 100).toFixed(1) + '%'"></span></div>
                    <div class="text-[10px] sm:text-[11px] text-slate-500 mt-1">TITO &middot; Churn AUC <span class="font-mono font-bold" x-text="data.churn.roc_auc"></span></div>
                </div>
                <div class="psd-card p-3.5 sm:p-5 col-span-2 lg:col-span-1">
                    <div class="text-[10px] sm:text-[11px] font-bold uppercase tracking-wider text-slate-400">5. Optimal Notif Timing</div>
                    <div class="text-xl sm:text-2xl font-extrabold font-mono text-indigo-700 mt-1"><span x-text="data.notification_schedule.within_3days_pct + '%'"></span></div>
                    <div class="text-[10px] sm:text-[11px] text-slate-500 mt-1">Tepat &plusmn;3 hari (MAE <span class="font-mono" x-text="data.notification_schedule.mae_days"></span> hr)</div>
                </div>
            </div>

            <!-- Charts Row -->
            <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
                <div class="psd-card p-5 lg:col-span-2">
                    <div class="flex items-center justify-between mb-4">
                        <div>
                            <h2 class="text-sm font-bold text-slate-800">Tren Tagihan Lunas vs Tidak Bayar (18 Bulan Terakhir)</h2>
                            <p class="text-xs text-slate-500">Lonjakan Oktober 2026 (86%) disebabkan label belum matang (dibuang saat training)</p>
                        </div>
                    </div>
                    <div class="h-72"><canvas id="chartMonthlyTrend"></canvas></div>
                </div>
                <div class="psd-card p-5 flex flex-col justify-between">
                    <div>
                        <h2 class="text-sm font-bold text-slate-800">Ringkasan 5 Model Supervised Learning</h2>
                        <p class="text-xs text-slate-500 mt-0.5">Arsitektur analitik dari 1 tabel bersih <span class="font-mono">trx_billing_layanan</span></p>
                    </div>
                    <div class="space-y-2.5 my-4 text-xs">
                        <div class="p-3 rounded-xl bg-emerald-50/70 border border-emerald-200/70">
                            <div class="font-bold text-[#0b4f4a]">1. Klasifikasi Keterlambatan (SVM RBF)</div>
                            <div class="text-slate-600 mt-0.5">Audit kebocoran fitur, split waktu, &amp; peringkat risiko penagihan.</div>
                        </div>
                        <div class="p-3 rounded-xl bg-sky-50/70 border border-sky-200/70">
                            <div class="font-bold text-sky-900">2. Estimasi Waktu Lunas (Regression)</div>
                            <div class="text-slate-600 mt-0.5">Memprediksi jumlah hari dari tagihan terbit hingga lunas.</div>
                        </div>
                        <div class="p-3 rounded-xl bg-amber-50/70 border border-amber-200/70">
                            <div class="font-bold text-amber-900">3. Prediksi Pergantian Paket (TITO)</div>
                            <div class="text-slate-600 mt-0.5">Deteksi peluang Upgrade/Downgrade bandwidth pelanggan.</div>
                        </div>
                        <div class="p-3 rounded-xl bg-rose-50/70 border border-rose-200/70">
                            <div class="font-bold text-rose-900">4. Prediksi Retensi / Churn</div>
                            <div class="text-slate-600 mt-0.5">87,6% tagihan tidak bayar adalah tagihan terakhir sebelum berhenti.</div>
                        </div>
                        <div class="p-3 rounded-xl bg-indigo-50/70 border border-indigo-200/70">
                            <div class="font-bold text-indigo-900">5. Optimal Notification Scheduling</div>
                            <div class="text-slate-600 mt-0.5">Menentukan tanggal kebiasaan bayar (pola gajian) agar bebas spam.</div>
                        </div>
                    </div>
                </div>
            </div>
        </section>

        <!-- TAB 1: KLASIFIKASI KETERLAMBATAN (SVM WBS 2.1) -->
        <section x-show="activeTab === 'late'" x-cloak class="space-y-6">
            <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
                <div class="psd-card p-5">
                    <h2 class="text-sm font-bold text-slate-800">Audit Fitur Bocoran (Single-Feature AUC)</h2>
                    <p class="text-xs text-slate-500 mb-4">Fitur yang terbentuk setelah kejadian (oranye) dibuang agar model realistis.</p>
                    <div class="h-72"><canvas id="chartLeakage"></canvas></div>
                </div>
                <div class="psd-card p-5">
                    <h2 class="text-sm font-bold text-slate-800">Perbandingan Skenario SVM (ROC-AUC Data Uji)</h2>
                    <p class="text-xs text-slate-500 mb-4">Turun dari 0,972 saat bocoran dibuang, naik lagi menjadi 0,689 dengan RFM &amp; tuning C=0,1, gamma=0,01.</p>
                    <div class="h-72"><canvas id="chartSvmScenarios"></canvas></div>
                </div>
            </div>

            <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
                <!-- Confusion Matrix -->
                <div class="psd-card p-5">
                    <h2 class="text-sm font-bold text-slate-800">Confusion Matrix Akhir pada Data Uji (9.000 Tagihan)</h2>
                    <p class="text-xs text-slate-500 mb-4">Ambang tervalidasi 0,88: Precision 0,106 &middot; Recall 0,185 &middot; F1 0,134</p>
                    <div class="grid grid-cols-2 gap-3 text-center">
                        <div class="p-5 rounded-2xl bg-[#0b4f4a] text-white">
                            <div class="text-[11px] uppercase tracking-wider text-emerald-200">True Negative (Bayar &rarr; Bayar)</div>
                            <div class="text-3xl font-extrabold font-mono mt-1" x-text="fmtNum(data.late_payment.report_metrics.confusion_matrix.tn)"></div>
                        </div>
                        <div class="p-5 rounded-2xl bg-slate-100 text-slate-800 border border-slate-200">
                            <div class="text-[11px] uppercase tracking-wider text-slate-500">False Positive (Bayar &rarr; Telat)</div>
                            <div class="text-3xl font-extrabold font-mono mt-1" x-text="fmtNum(data.late_payment.report_metrics.confusion_matrix.fp)"></div>
                        </div>
                        <div class="p-5 rounded-2xl bg-slate-100 text-slate-800 border border-slate-200">
                            <div class="text-[11px] uppercase tracking-wider text-slate-500">False Negative (Telat &rarr; Bayar)</div>
                            <div class="text-3xl font-extrabold font-mono mt-1" x-text="fmtNum(data.late_payment.report_metrics.confusion_matrix.fn)"></div>
                        </div>
                        <div class="p-5 rounded-2xl bg-amber-500 text-slate-950">
                            <div class="text-[11px] uppercase tracking-wider font-bold">True Positive (Telat &rarr; Telat)</div>
                            <div class="text-3xl font-extrabold font-mono mt-1" x-text="fmtNum(data.late_payment.report_metrics.confusion_matrix.tp)"></div>
                        </div>
                    </div>
                </div>

                <!-- Lift Table -->
                <div class="psd-card p-5">
                    <h2 class="text-sm font-bold text-slate-800">Evaluasi Peringkat Risiko (Lift Table)</h2>
                    <p class="text-xs text-slate-500 mb-4">Jika tim Finance memprioritaskan tagihan dengan skor risiko tertinggi:</p>
                    <div class="hidden md:block overflow-x-auto">
                        <table class="w-full text-left text-xs border-collapse">
                            <thead>
                                <tr class="bg-[#0b4f4a] text-white">
                                    <th class="py-2.5 px-3 rounded-tl-lg">Top Risiko</th>
                                    <th class="py-2.5 px-3">Tertangkap</th>
                                    <th class="py-2.5 px-3">Recall</th>
                                    <th class="py-2.5 px-3 rounded-tr-lg">Lift vs Acak</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-slate-200 font-mono">
                                <template x-for="row in data.late_payment.report_metrics.lift_table" :key="row.top">
                                    <tr class="hover:bg-emerald-50/40">
                                        <td class="py-2.5 px-3 font-bold text-slate-800" x-text="row.top"></td>
                                        <td class="py-2.5 px-3" x-text="row.caught + ' tagihan'"></td>
                                        <td class="py-2.5 px-3" x-text="row.recall"></td>
                                        <td class="py-2.5 px-3 font-bold text-emerald-700" x-text="row.lift"></td>
                                    </tr>
                                </template>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </section>

        <!-- TAB 2: TIME TO PAY REGRESSION -->
        <section x-show="activeTab === 'ttp'" x-cloak class="space-y-6">
            <div class="grid grid-cols-1 sm:grid-cols-4 gap-4">
                <div class="psd-card p-5">
                    <div class="text-[11px] font-bold uppercase text-slate-400">Sampel Tagihan Lunas</div>
                    <div class="text-2xl font-extrabold font-mono text-[#0b4f4a] mt-1" x-text="fmtNum(data.time_to_pay.samples)"></div>
                </div>
                <div class="psd-card p-5">
                    <div class="text-[11px] font-bold uppercase text-slate-400">Rata-rata / Median Lunas</div>
                    <div class="text-2xl font-extrabold font-mono text-slate-800 mt-1"><span x-text="data.time_to_pay.avg_days"></span> / <span x-text="data.time_to_pay.median_days"></span> hr</div>
                </div>
                <div class="psd-card p-5">
                    <div class="text-[11px] font-bold uppercase text-slate-400">MAE (Mean Absolute Error)</div>
                    <div class="text-2xl font-extrabold font-mono text-emerald-700 mt-1"><span x-text="data.time_to_pay.mae_days"></span> hari</div>
                </div>
                <div class="psd-card p-5">
                    <div class="text-[11px] font-bold uppercase text-slate-400">R&sup2; Score (Regresi)</div>
                    <div class="text-2xl font-extrabold font-mono text-amber-600 mt-1" x-text="data.time_to_pay.r2"></div>
                </div>
            </div>
            <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
                <div class="psd-card p-5">
                    <h2 class="text-sm font-bold text-slate-800">Distribusi Lama Waktu Lunas (Hari)</h2>
                    <div class="h-72 mt-3"><canvas id="chartTtpDist"></canvas></div>
                </div>
                <div class="psd-card p-5">
                    <h2 class="text-sm font-bold text-slate-800">Rata-rata Hari Lunas per Paket Bandwidth</h2>
                    <div class="h-72 mt-3"><canvas id="chartTtpBw"></canvas></div>
                </div>
            </div>
        </section>

        <!-- TAB 3: TITO (UPGRADE / DOWNGRADE) -->
        <section x-show="activeTab === 'tito'" x-cloak class="space-y-6">
            <div class="grid grid-cols-1 sm:grid-cols-4 gap-4">
                <div class="psd-card p-5">
                    <div class="text-[11px] font-bold uppercase text-slate-400">Total Transisi Bulan-ke-Bulan</div>
                    <div class="text-2xl font-extrabold font-mono text-slate-800 mt-1" x-text="fmtNum(data.package_tito.total_transitions)"></div>
                </div>
                <div class="psd-card p-5">
                    <div class="text-[11px] font-bold uppercase text-slate-400">Upgrade Paket</div>
                    <div class="text-2xl font-extrabold font-mono text-emerald-600 mt-1" x-text="fmtNum(data.package_tito.upgrade_count)"></div>
                </div>
                <div class="psd-card p-5">
                    <div class="text-[11px] font-bold uppercase text-slate-400">Downgrade Paket</div>
                    <div class="text-2xl font-extrabold font-mono text-amber-600 mt-1" x-text="fmtNum(data.package_tito.downgrade_count)"></div>
                </div>
                <div class="psd-card p-5">
                    <div class="text-[11px] font-bold uppercase text-slate-400">Akurasi Model TITO</div>
                    <div class="text-2xl font-extrabold font-mono text-[#0b4f4a] mt-1" x-text="(data.package_tito.accuracy * 100).toFixed(2) + '%'"></div>
                </div>
            </div>
            <div class="psd-card p-5">
                <h2 class="text-sm font-bold text-slate-800 mb-3">Jalur Pergantian Paket Terbanyak</h2>
                <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-3">
                    <template x-for="p in data.package_tito.top_paths" :key="p.path">
                        <div class="p-4 rounded-xl border flex items-center justify-between"
                             :class="p.type === 'Upgrade' ? 'bg-emerald-50/70 border-emerald-200' : 'bg-amber-50/70 border-amber-200'">
                            <div>
                                <div class="text-xs font-bold font-mono text-slate-800" x-text="p.path"></div>
                                <div class="text-[11px] font-semibold mt-0.5" :class="p.type === 'Upgrade' ? 'text-emerald-700' : 'text-amber-700'" x-text="p.type"></div>
                            </div>
                            <div class="text-lg font-extrabold font-mono text-slate-900" x-text="p.count + 'x'"></div>
                        </div>
                    </template>
                </div>
            </div>
        </section>

        <!-- TAB 4: CHURN & RETENSI -->
        <section x-show="activeTab === 'churn'" x-cloak class="space-y-6">
            <div class="grid grid-cols-1 sm:grid-cols-4 gap-4">
                <div class="psd-card p-5">
                    <div class="text-[11px] font-bold uppercase text-slate-400">Pelanggan Aktif (Retained)</div>
                    <div class="text-2xl font-extrabold font-mono text-emerald-700 mt-1" x-text="fmtNum(data.churn.retained_count)"></div>
                </div>
                <div class="psd-card p-5">
                    <div class="text-[11px] font-bold uppercase text-slate-400">Pelanggan Churn / Berhenti</div>
                    <div class="text-2xl font-extrabold font-mono text-rose-600 mt-1" x-text="fmtNum(data.churn.churn_count)"></div>
                </div>
                <div class="psd-card p-5">
                    <div class="text-[11px] font-bold uppercase text-slate-400">ROC-AUC Churn Classifier</div>
                    <div class="text-2xl font-extrabold font-mono text-[#0b4f4a] mt-1" x-text="data.churn.roc_auc"></div>
                </div>
                <div class="psd-card p-5">
                    <div class="text-[11px] font-bold uppercase text-slate-400">F1-Score (Precision / Recall)</div>
                    <div class="text-2xl font-extrabold font-mono text-slate-800 mt-1" x-text="data.churn.f1"></div>
                </div>
            </div>
            <div class="psd-card p-5">
                <h2 class="text-sm font-bold text-slate-800">Faktor Utama Penyebab Churn (Feature Importance)</h2>
                <p class="text-xs text-slate-500 mb-4">Sejalan dengan temuan laporan: rasio keterlambatan bayar (`paid_rate`) dan frekuensi `re_publish` tagihan paling menentukan retensi.</p>
                <div class="h-64"><canvas id="chartChurnImp"></canvas></div>
            </div>
        </section>

        <!-- TAB 5: OPTIMAL NOTIFICATION SCHEDULING -->
        <section x-show="activeTab === 'schedule'" x-cloak class="space-y-6">
            <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
                <div class="psd-card p-5">
                    <div class="text-[11px] font-bold uppercase text-slate-400">Ketepatan Prediksi (&plusmn;3 Hari)</div>
                    <div class="text-2xl font-extrabold font-mono text-emerald-700 mt-1" x-text="data.notification_schedule.within_3days_pct + '%'"></div>
                    <div class="text-[11px] text-slate-500 mt-1">Akurat memprediksi siklus tanggal bayar pelanggan</div>
                </div>
                <div class="psd-card p-5">
                    <div class="text-[11px] font-bold uppercase text-slate-400">MAE Tanggal Kebiasaan Bayar</div>
                    <div class="text-2xl font-extrabold font-mono text-[#0b4f4a] mt-1"><span x-text="data.notification_schedule.mae_days"></span> hari</div>
                </div>
                <div class="psd-card p-5">
                    <div class="text-[11px] font-bold uppercase text-slate-400">Strategi Anti-Spam WA</div>
                    <div class="text-sm font-bold text-slate-800 mt-1">Kirim Personal H-1 Sebelum Tanggal Kebiasaan</div>
                    <div class="text-[11px] text-slate-500 mt-1">Menghindari blast pengingat di tanggal yang tidak efektif</div>
                </div>
            </div>
            <div class="psd-card p-5">
                <h2 class="text-sm font-bold text-slate-800">Distribusi Siklus Tanggal Kebiasaan Bayar Pelanggan</h2>
                <p class="text-xs text-slate-500 mb-4">Mayoritas pelanggan melunasi tagihan pada klaster tanggal gajian (Tgl 1-5 &amp; Tgl 26-31).</p>
                <div class="h-72"><canvas id="chartScheduleBuckets"></canvas></div>
            </div>
        </section>

        <!-- TAB 6: CUSTOMER PREDICTOR TABLE -->
        <section x-show="activeTab === 'customers'" x-cloak class="space-y-4">
            <div class="psd-card p-5">
                <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3 mb-4">
                    <div>
                        <h2 class="text-sm font-bold text-slate-800">Hasil Prediksi 5 Model per Pelanggan (Top 200 Pelanggan Terbaru)</h2>
                        <p class="text-xs text-slate-500">Cari berdasarkan ID Pelanggan, Nomor Invoice, atau Paket Bandwidth.</p>
                    </div>
                    <input type="text"
                           x-model="custQuery"
                           placeholder="Cari ID Pelanggan / Paket..."
                           class="px-3.5 py-2 rounded-xl border border-slate-300 text-xs w-full sm:w-72 focus:outline-none focus:border-[#0b4f4a]">
                </div>

                <div class="hidden md:block overflow-x-auto">
                    <table class="w-full text-left text-xs border-collapse">
                        <thead>
                            <tr class="bg-[#0b4f4a] text-white">
                                <th class="py-2.5 px-3 rounded-tl-lg">ID Pelanggan</th>
                                <th class="py-2.5 px-3">Paket &amp; Tagihan</th>
                                <th class="py-2.5 px-3">1. Risiko Telat</th>
                                <th class="py-2.5 px-3">2. Est. Lunas</th>
                                <th class="py-2.5 px-3">3. TITO (Up/Down)</th>
                                <th class="py-2.5 px-3">4. Risiko Churn</th>
                                <th class="py-2.5 px-3 rounded-tr-lg">5. Jadwal Notif WA Optimal</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-200">
                            <template x-for="c in filteredCustomers" :key="c.customer_id">
                                <tr class="hover:bg-emerald-50/40">
                                    <td class="py-2.5 px-3 font-mono font-bold text-slate-900" x-text="c.customer_id"></td>
                                    <td class="py-2.5 px-3">
                                        <span class="font-semibold text-slate-800" x-text="c.paket"></span>
                                        <span class="text-slate-400 font-mono text-[11px] block" x-text="'Rp ' + fmtNum(c.total_layanan)"></span>
                                    </td>
                                    <td class="py-2.5 px-3 font-mono">
                                        <span class="px-2 py-0.5 rounded-full text-[11px] font-bold"
                                              :class="c.late_risk_pct >= 50 ? 'bg-rose-100 text-rose-700' : (c.late_risk_pct >= 25 ? 'bg-amber-100 text-amber-700' : 'bg-emerald-100 text-emerald-700')"
                                              x-text="c.late_risk_pct + '%'"></span>
                                    </td>
                                    <td class="py-2.5 px-3 font-mono text-slate-700" x-text="c.est_days_to_pay + ' hari'"></td>
                                    <td class="py-2.5 px-3 font-mono text-[11px]">
                                        <span class="text-emerald-700" x-text="'↑ ' + c.upgrade_prob_pct + '%'"></span>
                                        <span class="text-slate-300 mx-1">/</span>
                                        <span class="text-amber-700" x-text="'↓ ' + c.downgrade_prob_pct + '%'"></span>
                                    </td>
                                    <td class="py-2.5 px-3 font-mono">
                                        <span class="px-2 py-0.5 rounded-full text-[11px] font-bold"
                                              :class="c.churn_risk_pct >= 60 ? 'bg-rose-100 text-rose-700' : 'bg-slate-100 text-slate-700'"
                                              x-text="c.churn_risk_pct + '%'"></span>
                                    </td>
                                    <td class="py-2.5 px-3">
                                        <span class="px-2.5 py-1 rounded-lg bg-indigo-50 text-indigo-700 border border-indigo-200 font-mono font-bold text-[11px]"
                                              x-text="'Tgl ' + c.recommended_notif_day + ' (Biasa bayar tgl ' + c.optimal_pay_day + ')'"></span>
                                    </td>
                                </tr>
                            </template>
                        </tbody>
                    </table>
                </div>

                <!-- Mobile Card List for Customer Predictions -->
                <div class="md:hidden space-y-2.5">
                    <template x-for="c in filteredCustomers" :key="'mob-' + c.customer_id">
                        <div class="p-3.5 rounded-xl border border-slate-200 bg-slate-50/70 space-y-2.5">
                            <div class="flex items-start justify-between gap-2">
                                <div>
                                    <div class="font-mono font-bold text-sm text-slate-900" x-text="c.customer_id"></div>
                                    <div class="text-[11px] text-slate-500 font-mono" x-text="c.paket + ' • Rp ' + fmtNum(c.total_layanan)"></div>
                                </div>
                                <span class="px-2 py-0.5 rounded-lg bg-indigo-50 text-indigo-700 border border-indigo-200 font-mono font-bold text-[10px]"
                                      x-text="'Notif Tgl ' + c.recommended_notif_day"></span>
                            </div>
                            <div class="grid grid-cols-2 gap-2 text-[11px] pt-2 border-t border-slate-200/80">
                                <div>
                                    <span class="text-slate-400 block text-[10px]">1. Risiko Telat</span>
                                    <span class="font-mono font-bold" :class="c.late_risk_pct >= 50 ? 'text-rose-600' : 'text-emerald-700'" x-text="c.late_risk_pct + '%'"></span>
                                </div>
                                <div>
                                    <span class="text-slate-400 block text-[10px]">2. Est. Lunas</span>
                                    <span class="font-mono font-semibold text-slate-800" x-text="c.est_days_to_pay + ' hari'"></span>
                                </div>
                                <div>
                                    <span class="text-slate-400 block text-[10px]">3. TITO (Up / Down)</span>
                                    <span class="font-mono font-semibold text-slate-700" x-text="'↑' + c.upgrade_prob_pct + '% / ↓' + c.downgrade_prob_pct + '%'"></span>
                                </div>
                                <div>
                                    <span class="text-slate-400 block text-[10px]">4. Risiko Churn</span>
                                    <span class="font-mono font-bold" :class="c.churn_risk_pct >= 60 ? 'text-rose-600' : 'text-slate-700'" x-text="c.churn_risk_pct + '%'"></span>
                                </div>
                            </div>
                        </div>
                    </template>
                </div>
            </div>
        </section>

    </main>

<script>
function psdApp() {
    return {
        data: @json($analytics),
        activeTab: 'overview',
        infoOpen: false,
        custQuery: '',
        chartsInitialized: {},
        tabGuides: {
            overview: {
                title: 'Ringkasan Eksekutif & Tren Dataset',
                about: 'Menampilkan ringkasan KPI utama dari 28.510 baris data pembayaran bersih (1.465 pelanggan unik) beserta grafik tren bulanan tagihan lunas vs tidak bayar dan arsitektur 5 model Supervised Learning.',
                insights: [
                    'Mengetahui kualitas & proporsi dataset (95,3% lunas vs 4,7% tidak bayar).',
                    'Melihat lonjakan tagihan tidak bayar Oktober 2026 (86%) akibat label belum matang.',
                    'Ringkasan performa seluruh 5 model prediksi dalam satu layar.'
                ]
            },
            late: {
                title: '1. Klasifikasi Keterlambatan Bayar (SVM RBF — WBS 2.1)',
                about: 'Menampilkan proses audit kebocoran fitur (data leakage), perbandingan skenario model SVM dari awal hingga sesudah tuning (C=0,1, gamma=0,01), Confusion Matrix pada 9.000 data uji, dan Lift Table peringkat risiko.',
                insights: [
                    'Menghindari model menipu (AUC 0,972 akibat fitur pasca-kejadian seperti notif & denda) menjadi evaluasi realistis (ROC-AUC 0,689).',
                    'Memprioritaskan penagihan pada Top 5% tagihan berisiko tertinggi memberikan efektivitas 3,7x lebih baik dibanding acak.',
                    'Mengungkap bahwa 87,6% tagihan tidak bayar adalah tagihan terakhir pelanggan yang berhenti.'
                ]
            },
            ttp: {
                title: '2. Estimasi Waktu Lunas (Time-to-Pay Regression)',
                about: 'Model regresi (HistGradientBoostingRegressor) yang memprediksi berapa hari waktu yang dibutuhkan pelanggan sejak tagihan terbit hingga melunasi pembayaran, lengkap dengan distribusi durasi dan rata-rata per paket bandwidth.',
                insights: [
                    'Rata-rata waktu lunas adalah 25,4 hari (median 29 hari) dengan error prediksi MAE hanya ±1,91 hari (R² 0,685).',
                    'Membandingkan kecepatan bayar antar segmen paket (misal 10 Mbps rata-rata 23,8 hari vs 35 Mbps 29,5 hari).',
                    'Membantu tim Finance memproyeksikan arus kas (cashflow) harian/mingguan.'
                ]
            },
            tito: {
                title: '3. Prediksi Pergantian Paket (Upgrade / Downgrade — TITO)',
                about: 'Model klasifikasi (RandomForestClassifier) yang menganalisis 27.045 transisi layanan bulan-ke-bulan untuk memprediksi apakah pelanggan akan Tetap, Upgrade, atau Downgrade bandwidth.',
                insights: [
                    'Mencatat 1.018 kejadian Upgrade vs 87 Downgrade dengan akurasi model 84,73%.',
                    'Mengidentifikasi jalur upgrade paling populer (15 -> 20 Mbps sebanyak 405x dan 10 -> 15 Mbps sebanyak 282x).',
                    'Menjadi dasar penawaran promo upselling kepada pelanggan dengan probabilitas upgrade tinggi.'
                ]
            },
            churn: {
                title: '4. Prediksi Retensi & Kehilangan Pelanggan (Churn)',
                about: 'Model klasifikasi retensi pelanggan (1.445 pelanggan matang) yang mendeteksi pelanggan berisiko berhenti berlangganan beserta faktor-faktor pendorong utamanya (Feature Importance).',
                insights: [
                    'Model mencapai ROC-AUC 0,993 dan F1-Score 0,980 dalam membedakan pelanggan aktif vs churn.',
                    'Faktor paling dominan adalah rasio pelunasan (paid_rate: 45,9%) dan frekuensi re-publish tagihan (13,0%).',
                    'Memberikan peringatan dini bagi tim CS/NOC untuk melakukan retensi sebelum pelanggan memutus layanan.'
                ]
            },
            schedule: {
                title: '5. Prediksi Waktu Kebiasaan Bayar (Optimal Notification Scheduling)',
                about: 'Model prediksi siklus tanggal bayar historis pelanggan (mengikuti pola gajian atau kebiasaan tiap bulan) untuk menentukan hari paling efektif mengirim pengingat tagihan WhatsApp.',
                insights: [
                    'Memprediksi tanggal bayar pelanggan dengan ketepatan 63,2% dalam rentang ±3 hari (MAE 3,29 hari).',
                    'Mayoritas pelunasan terkumpul di klaster gajian awal bulan (Tgl 1–5: 16.417 transaksi) dan akhir bulan (Tgl 26–31: 3.816 transaksi).',
                    'Sistem cukup mengirim pengingat personal di H-1 tanggal kebiasaan pelanggan, menghindari blast spam di tanggal yang tidak efektif.'
                ]
            },
            customers: {
                title: 'Simulasi Prediksi Lengkap per Pelanggan',
                about: 'Tabel interaktif (dan kartu di mobile) yang menggabungkan output seluruh 5 model Supervised Learning untuk 200 pelanggan terbaru, lengkap dengan fitur pencarian ID Pelanggan, Nomor Invoice, atau Paket.',
                insights: [
                    'Melihat profil risiko lengkap tiap pelanggan: Risiko Telat (%), Estimasi Hari Lunas, Peluang Upgrade/Downgrade, dan Risiko Churn (%).',
                    'Mendapatkan rekomendasi tanggal kirim notifikasi WA personal (misal: Notif Tgl 25 karena biasa bayar Tgl 26).',
                    'Siap digunakan langsung sebagai acuan operasional penagihan harian Finance.'
                ]
            }
        },
        get currentGuide() {
            return this.tabGuides[this.activeTab] || this.tabGuides.overview;
        },
        tabs: [
            { id: 'overview', label: 'Ringkasan' },
            { id: 'late', label: '1. Keterlambatan (SVM)' },
            { id: 'ttp', label: '2. Waktu Lunas' },
            { id: 'tito', label: '3. Paket (TITO)' },
            { id: 'churn', label: '4. Retensi & Churn' },
            { id: 'schedule', label: '5. Jadwal Notif Optimal' },
            { id: 'customers', label: 'Simulasi Pelanggan' },
        ],

        init() {
            this.$nextTick(() => this.renderChartsFor('overview'));
        },

        switchTab(id) {
            this.activeTab = id;
            this.$nextTick(() => this.renderChartsFor(id));
        },

        fmtNum(n) {
            return Number(n || 0).toLocaleString('id-ID');
        },

        get filteredCustomers() {
            const q = this.custQuery.trim().toLowerCase();
            const list = this.data.customers || [];
            if (!q) return list.slice(0, 50);
            return list.filter(c =>
                c.customer_id.toLowerCase().includes(q) ||
                c.paket.toLowerCase().includes(q) ||
                c.kode_billing.toLowerCase().includes(q)
            ).slice(0, 60);
        },

        renderChartsFor(tab) {
            if (this.chartsInitialized[tab]) return;
            this.chartsInitialized[tab] = true;

            if (tab === 'overview') {
                const t = this.data.monthly_trend;
                new Chart(document.getElementById('chartMonthlyTrend'), {
                    type: 'bar',
                    data: {
                        labels: t.map(x => x.label),
                        datasets: [
                            { label: 'Lunas (Paid)', data: t.map(x => x.paid), backgroundColor: '#0f766e', borderRadius: 4 },
                            { label: 'Tidak Bayar', data: t.map(x => x.unpaid), backgroundColor: '#e59a38', borderRadius: 4 }
                        ]
                    },
                    options: { responsive: true, maintainAspectRatio: false, scales: { x: { stacked: true }, y: { stacked: true } } }
                });
            }

            if (tab === 'late') {
                const leak = this.data.late_payment.report_metrics.leakage_audit;
                new Chart(document.getElementById('chartLeakage'), {
                    type: 'bar',
                    data: {
                        labels: leak.map(x => x.feature),
                        datasets: [{
                            label: 'Single-Feature AUC',
                            data: leak.map(x => x.auc),
                            backgroundColor: leak.map(x => x.status.includes('Aman') ? '#94a3b8' : '#e59a38'),
                            borderRadius: 4
                        }]
                    },
                    options: { indexAxis: 'y', responsive: true, maintainAspectRatio: false, scales: { x: { min: 0.4, max: 1.0 } }, plugins: { legend: { display: false } } }
                });

                new Chart(document.getElementById('chartSvmScenarios'), {
                    type: 'bar',
                    data: {
                        labels: ['Semua Fitur (Awal)', 'Tanpa Notif/Denda', 'Tanpa Durasi & PayType', 'Fitur + RFM', 'SVM Final (Tuned)'],
                        datasets: [{
                            label: 'ROC-AUC Uji',
                            data: [0.972, 0.870, 0.609, 0.643, 0.689],
                            backgroundColor: ['#e59a38', '#e59a38', '#0f766e', '#0f766e', '#0b4f4a'],
                            borderRadius: 4
                        }]
                    },
                    options: { indexAxis: 'y', responsive: true, maintainAspectRatio: false, scales: { x: { min: 0.5, max: 1.0 } }, plugins: { legend: { display: false } } }
                });
            }

            if (tab === 'ttp') {
                const dist = this.data.time_to_pay.distribution;
                new Chart(document.getElementById('chartTtpDist'), {
                    type: 'bar',
                    data: {
                        labels: dist.map(x => x.label),
                        datasets: [{ label: 'Jumlah Tagihan', data: dist.map(x => x.count), backgroundColor: '#0f766e', borderRadius: 6 }]
                    },
                    options: { responsive: true, maintainAspectRatio: false, plugins: { legend: { display: false } } }
                });

                const bw = this.data.time_to_pay.by_bandwidth;
                new Chart(document.getElementById('chartTtpBw'), {
                    type: 'bar',
                    data: {
                        labels: bw.map(x => x.bw),
                        datasets: [{ label: 'Rata-rata Hari Lunas', data: bw.map(x => x.avg_days), backgroundColor: '#e59a38', borderRadius: 6 }]
                    },
                    options: { responsive: true, maintainAspectRatio: false, plugins: { legend: { display: false } } }
                });
            }

            if (tab === 'churn') {
                const imp = this.data.churn.feature_importance;
                new Chart(document.getElementById('chartChurnImp'), {
                    type: 'bar',
                    data: {
                        labels: imp.map(x => x.feature),
                        datasets: [{ label: 'Importance', data: imp.map(x => x.importance), backgroundColor: '#0b4f4a', borderRadius: 6 }]
                    },
                    options: { indexAxis: 'y', responsive: true, maintainAspectRatio: false, plugins: { legend: { display: false } } }
                });
            }

            if (tab === 'schedule') {
                const b = this.data.notification_schedule.buckets;
                new Chart(document.getElementById('chartScheduleBuckets'), {
                    type: 'bar',
                    data: {
                        labels: b.map(x => x.label),
                        datasets: [{ label: 'Frekuensi Pelunasan', data: b.map(x => x.count), backgroundColor: '#4f46e5', borderRadius: 6 }]
                    },
                    options: { responsive: true, maintainAspectRatio: false, plugins: { legend: { display: false } } }
                });
            }
        }
    };
}
</script>
</body>
</html>
