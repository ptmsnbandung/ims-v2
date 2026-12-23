<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Analitik &amp; Prediksi Pembayaran — PT Media Solusi Network</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <script defer src="https://cdn.jsdelivr.net/npm/alpinejs@3.x.x/dist/cdn.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.1/dist/chart.umd.min.js"></script>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&family=JetBrains+Mono:wght@400;500;600;700&display=swap" rel="stylesheet">
    <style>
        :root {
            color-scheme: light;
        }
        body {
            font-family: 'Inter', -apple-system, BlinkMacSystemFont, sans-serif;
            background-color: #eef2f6;
            color: #0f172a;
            font-feature-settings: "cv02", "cv03", "cv04", "cv11";
        }
        .font-mono {
            font-family: 'JetBrains Mono', ui-monospace, SFMono-Regular, monospace;
            font-variant-numeric: tabular-nums;
        }
        .tabular-nums {
            font-variant-numeric: tabular-nums;
        }
        [x-cloak] { display: none !important; }
        .surface {
            background: #ffffff;
            border: 1px solid #cbd5e1;
            border-radius: 12px;
            box-shadow: 0 6px 18px -4px rgba(11, 34, 64, 0.09), 0 2px 6px -1px rgba(15, 23, 42, 0.05);
        }
        /* Clean Thin Scrollbar */
        * {
            scrollbar-width: thin;
            scrollbar-color: #cbd5e1 transparent;
        }
        ::-webkit-scrollbar {
            width: 7px;
            height: 7px;
        }
        ::-webkit-scrollbar-track {
            background: transparent;
        }
        ::-webkit-scrollbar-thumb {
            background-color: #cbd5e1;
            border-radius: 9999px;
            border: 2px solid transparent;
            background-clip: content-box;
        }
        ::-webkit-scrollbar-thumb:hover {
            background-color: #0f5bb5;
        }
        .no-scrollbar::-webkit-scrollbar { display: none; }
        .no-scrollbar { -ms-overflow-style: none; scrollbar-width: none; }
    </style>
</head>
<body class="min-h-screen antialiased selection:bg-sky-100 selection:text-[#0b2240] bg-[#eef2f6]" x-data="psdApp()" x-init="init()">

    <!-- Mobile Sidebar Backdrop -->
    <div x-show="sidebarOpen"
         x-transition.opacity
         x-cloak
         @click="sidebarOpen = false"
         class="fixed inset-0 z-40 bg-slate-950/40 backdrop-blur-[1px] lg:hidden"></div>

    <!-- Left Navigation Sidebar -->
    <aside :class="sidebarOpen ? 'translate-x-0' : '-translate-x-full lg:translate-x-0'"
           class="fixed inset-y-0 left-0 z-50 w-64 bg-gradient-to-b from-[#0b2240] via-[#0e2d54] to-[#0a1d38] text-slate-200 border-r border-[#1a3f6e]/80 shadow-[4px_0_20px_rgba(11,34,64,0.22)] flex flex-col transition-transform duration-200 ease-out">

        <!-- Sidebar Brand -->
        <div class="h-16 px-5 border-b border-white/10 flex items-center justify-between gap-2 shrink-0">
            <div class="flex items-center min-w-0">
                <img src="{{ asset('assets/images/logo-msn-white.png') }}" alt="PT Media Solusi Network" class="h-8 w-auto object-contain">
            </div>
            <button type="button"
                    @click="sidebarOpen = false"
                    class="lg:hidden p-1.5 rounded-md text-sky-200/70 hover:text-white hover:bg-white/10 cursor-pointer"
                    aria-label="Tutup Menu">
                <svg class="w-4 h-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                    <path d="M18 6 6 18M6 6l12 12"/>
                </svg>
            </button>
        </div>

        <!-- Grouped Sidebar Navigation -->
        <nav class="flex-1 overflow-y-auto px-3 py-4 space-y-5" aria-label="Menu Analitik">
            <div>
                <div class="px-2.5 mb-1.5 text-[10px] font-semibold uppercase tracking-wider text-sky-300/60">Ikhtisar</div>
                <button type="button"
                        @click="switchTab('overview')"
                        :class="activeTab === 'overview' ? 'bg-[#0f5bb5] text-white font-semibold shadow-sm ring-1 ring-[#45bfd0]/40' : 'text-sky-100/80 hover:bg-white/10 hover:text-white font-medium'"
                        class="w-full px-2.5 py-2 rounded-lg text-xs flex items-center gap-2.5 text-left transition-colors cursor-pointer">
                    <svg class="w-4 h-4 shrink-0" :class="activeTab === 'overview' ? 'text-[#45bfd0]' : 'text-sky-300/70'" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round">
                        <rect width="7" height="9" x="3" y="3" rx="1"/><rect width="7" height="5" x="14" y="3" rx="1"/><rect width="7" height="9" x="14" y="12" rx="1"/><rect width="7" height="5" x="3" y="16" rx="1"/>
                    </svg>
                    <span>Ringkasan</span>
                </button>
            </div>

            <div>
                <div class="px-2.5 mb-1.5 text-[10px] font-semibold uppercase tracking-wider text-sky-300/60">Model Supervised Learning</div>
                <div class="space-y-1">
                    <template x-for="m in modelMenus" :key="m.id">
                        <button type="button"
                                @click="switchTab(m.id)"
                                :class="activeTab === m.id ? 'bg-[#0f5bb5] text-white font-semibold shadow-sm ring-1 ring-[#45bfd0]/40' : 'text-sky-100/80 hover:bg-white/10 hover:text-white font-medium'"
                                class="w-full px-2.5 py-2 rounded-lg text-xs flex items-center gap-2.5 text-left transition-colors cursor-pointer">
                            <span class="font-mono text-[10px] px-1.5 py-0.5 rounded shrink-0"
                                  :class="activeTab === m.id ? 'bg-[#45bfd0]/25 text-[#7ee8f7]' : 'bg-white/10 text-sky-200/80'"
                                  x-text="m.num"></span>
                            <span class="truncate" x-text="m.label"></span>
                        </button>
                    </template>
                </div>
            </div>

            <div>
                <div class="px-2.5 mb-1.5 text-[10px] font-semibold uppercase tracking-wider text-sky-300/60">Operasional</div>
                <button type="button"
                        @click="switchTab('customers')"
                        :class="activeTab === 'customers' ? 'bg-[#0f5bb5] text-white font-semibold shadow-sm ring-1 ring-[#45bfd0]/40' : 'text-sky-100/80 hover:bg-white/10 hover:text-white font-medium'"
                        class="w-full px-2.5 py-2 rounded-lg text-xs flex items-center gap-2.5 text-left transition-colors cursor-pointer">
                    <svg class="w-4 h-4 shrink-0" :class="activeTab === 'customers' ? 'text-[#45bfd0]' : 'text-sky-300/70'" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round">
                        <path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M22 21v-2a4 4 0 0 0-3-3.87"/><path d="M16 3.13a4 4 0 0 1 0 7.75"/>
                    </svg>
                    <span>Simulasi Pelanggan</span>
                </button>
            </div>
        </nav>

        <!-- Sidebar Footer Metadata -->
        <div class="p-4 border-t border-white/10 bg-[#071830]/60 space-y-2.5 text-[11px] shrink-0">
            <div>
                <div class="text-[10px] font-semibold uppercase tracking-wider text-sky-300/60">Dataset</div>
                <div class="font-mono text-sky-100 truncate mt-0.5" :title="data.dataset.filename" x-text="data.dataset.filename"></div>
                <div class="text-sky-200/70 mt-0.5">
                    <span class="font-mono text-white" x-text="fmtNum(data.dataset.total_rows)"></span> baris &middot;
                    <span class="font-mono text-white" x-text="fmtNum(data.dataset.unique_customers)"></span> plg
                </div>
            </div>
            <div class="pt-2 border-t border-white/10">
                <div class="text-[10px] font-semibold uppercase tracking-wider text-sky-300/60">Tim Proyek</div>
                <div class="text-sky-100/90 font-medium mt-0.5 leading-snug">Azmi (Ketua), Faiz, Kaka, Rijal, Razan</div>
            </div>
        </div>
    </aside>

    <!-- Main Workspace Wrapper -->
    <div class="lg:pl-64 min-h-screen flex flex-col">

        <!-- Slim Sticky Context Header -->
        <header class="sticky top-0 z-30 h-16 bg-white/95 backdrop-blur border-b border-slate-300/90 shadow-[0_1px_6px_rgba(11,34,64,0.05)] px-4 sm:px-6 lg:px-8 flex items-center justify-between gap-3">
            <div class="flex items-center gap-3 min-w-0">
                <button type="button"
                        @click="sidebarOpen = true"
                        class="lg:hidden p-2 -ml-1.5 rounded-lg border border-slate-200 text-slate-700 hover:bg-slate-100 cursor-pointer shrink-0"
                        aria-label="Buka Menu">
                    <svg class="w-4 h-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round">
                        <path d="M4 6h16M4 12h16M4 18h16"/>
                    </svg>
                </button>
                <div class="min-w-0">
                    <h1 class="text-sm sm:text-base font-semibold text-slate-950 tracking-tight truncate" x-text="currentGuide.title"></h1>
                </div>
            </div>

            <div class="hidden sm:flex items-center gap-2 text-[11px] text-slate-500 shrink-0">
                <span class="px-2 py-0.5 rounded-md bg-sky-50 text-[#0f5bb5] border border-sky-200/80 font-medium">Supervised Learning</span>
                <span class="font-mono text-slate-600 bg-slate-100 border border-slate-200 px-2 py-0.5 rounded-md" x-text="fmtNum(data.dataset.total_rows) + ' rows'"></span>
            </div>
        </header>

        <main class="flex-1 max-w-[1280px] w-full mx-auto px-4 sm:px-6 lg:px-8 py-4 space-y-3.5">

        <!-- Per-Menu Guide Disclosure -->
        <div class="surface overflow-hidden">
            <button type="button"
                    @click="infoOpen = !infoOpen"
                    class="w-full px-4 sm:px-5 py-3 flex items-center justify-between gap-3 text-left hover:bg-slate-50/80 transition-colors cursor-pointer">
                <div class="flex items-center gap-3 min-w-0">
                    <span class="inline-flex items-center px-2 py-0.5 rounded text-[10px] font-semibold uppercase tracking-wider bg-slate-100 text-slate-600 border border-slate-200 shrink-0">
                        Panduan
                    </span>
                    <div class="min-w-0 flex flex-col sm:flex-row sm:items-center sm:gap-2">
                        <span class="text-xs sm:text-sm font-semibold text-slate-900 truncate" x-text="currentGuide.title"></span>
                        <span class="text-[11px] text-slate-400 hidden sm:inline">&middot;</span>
                        <span class="text-[11px] text-slate-500 truncate" x-text="infoOpen ? 'Tutup rincian menu' : 'Lihat tujuan & insight menu ini'"></span>
                    </div>
                </div>
                <svg class="w-4 h-4 text-slate-400 shrink-0 transition-transform duration-200"
                     :class="infoOpen ? 'rotate-180 text-slate-700' : ''"
                     viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                    <path d="m6 9 6 6 6-6"/>
                </svg>
            </button>

            <div x-show="infoOpen" x-transition x-cloak class="border-t border-slate-200 bg-slate-50/60">
                <div class="grid grid-cols-1 md:grid-cols-2 divide-y md:divide-y-0 md:divide-x divide-slate-200 text-xs">
                    <div class="p-4 sm:p-5">
                        <div class="text-[11px] font-semibold uppercase tracking-wider text-slate-500 mb-1.5">Ruang Lingkup Menu</div>
                        <p class="text-slate-700 leading-relaxed" x-text="currentGuide.about"></p>
                    </div>
                    <div class="p-4 sm:p-5">
                        <div class="text-[11px] font-semibold uppercase tracking-wider text-slate-500 mb-1.5">Insight Utama yang Dihasilkan</div>
                        <ul class="space-y-1.5 text-slate-700">
                            <template x-for="(item, i) in currentGuide.insights" :key="i">
                                <li class="flex items-start gap-2 leading-relaxed">
                                    <span class="text-[#0f5bb5] font-mono text-[11px] mt-0.5 shrink-0" x-text="'0' + (i + 1)"></span>
                                    <span x-text="item"></span>
                                </li>
                            </template>
                        </ul>
                    </div>
                </div>
            </div>
        </div>

        <!-- TAB 0: OVERVIEW -->
        <section x-show="activeTab === 'overview'" x-cloak class="space-y-3.5">
            <!-- Unified Executive Metric Strip -->
            <div class="surface overflow-hidden">
                <div class="grid grid-cols-2 lg:grid-cols-5 divide-y lg:divide-y-0 divide-x divide-slate-200">
                    <div class="p-4 flex flex-col justify-between gap-2">
                        <div class="flex items-center justify-between gap-2">
                            <span class="text-[11px] font-medium text-slate-500 truncate">Tagihan Bersih</span>
                            <span class="font-mono text-[10px] font-semibold text-[#0f5bb5] bg-sky-50 border border-sky-200/70 px-1.5 py-0.5 rounded whitespace-nowrap shrink-0">95,4% lunas</span>
                        </div>
                        <div class="text-2xl font-semibold font-mono text-slate-950 tracking-tight leading-none" x-text="fmtNum(data.dataset.total_rows)"></div>
                        <div class="text-[11px] text-slate-500 truncate">
                            <span class="font-mono text-slate-700" x-text="fmtNum(data.dataset.unique_customers)"></span> pelanggan unik
                        </div>
                    </div>

                    <div class="p-4 flex flex-col justify-between gap-2">
                        <div class="flex items-center justify-between gap-2">
                            <span class="text-[11px] font-medium text-slate-500 truncate">Prioritas Tagih</span>
                            <span class="font-mono text-[10px] font-medium text-slate-600 bg-slate-100 px-1.5 py-0.5 rounded whitespace-nowrap shrink-0">AUC <span x-text="data.late_payment.report_metrics.svm_final_roc_auc"></span></span>
                        </div>
                        <div class="text-2xl font-semibold font-mono text-slate-950 tracking-tight leading-none">
                            3,7&times;<span class="text-xs font-sans font-normal text-slate-500 ml-1">efektif</span>
                        </div>
                        <div class="text-[11px] text-slate-500 truncate">Top 5% risiko telat (SVM)</div>
                    </div>

                    <div class="p-4 flex flex-col justify-between gap-2">
                        <div class="flex items-center justify-between gap-2">
                            <span class="text-[11px] font-medium text-slate-500 truncate">Estimasi Lunas</span>
                            <span class="font-mono text-[10px] font-medium text-slate-600 bg-slate-100 px-1.5 py-0.5 rounded whitespace-nowrap shrink-0">R&sup2; <span x-text="(data.time_to_pay.r2 * 100).toFixed(1) + '%'"></span></span>
                        </div>
                        <div class="text-2xl font-semibold font-mono text-slate-950 tracking-tight leading-none">
                            &plusmn;<span x-text="Number(data.time_to_pay.mae_days).toFixed(1)"></span><span class="text-xs font-sans font-normal text-slate-500 ml-1">hari</span>
                        </div>
                        <div class="text-[11px] text-slate-500 truncate">Rata-rata <span class="font-mono text-slate-700" x-text="Number(data.time_to_pay.avg_days).toFixed(1)"></span> hr (MAE)</div>
                    </div>

                    <div class="p-4 flex flex-col justify-between gap-2">
                        <div class="flex items-center justify-between gap-2">
                            <span class="text-[11px] font-medium text-slate-500 truncate">Paket &amp; Churn</span>
                            <span class="font-mono text-[10px] font-medium text-slate-600 bg-slate-100 px-1.5 py-0.5 rounded whitespace-nowrap shrink-0">Churn <span x-text="(data.churn.roc_auc * 100).toFixed(1) + '%'"></span></span>
                        </div>
                        <div class="text-2xl font-semibold font-mono text-slate-950 tracking-tight leading-none" x-text="(data.package_tito.accuracy * 100).toFixed(1) + '%'"></div>
                        <div class="text-[11px] text-slate-500 truncate">Akurasi TITO &middot; AUC <span class="font-mono text-slate-700" x-text="data.churn.roc_auc"></span></div>
                    </div>

                    <div class="p-4 flex flex-col justify-between gap-2 col-span-2 lg:col-span-1">
                        <div class="flex items-center justify-between gap-2">
                            <span class="text-[11px] font-medium text-slate-500 truncate">Jadwal Notif WA</span>
                            <span class="font-mono text-[10px] font-medium text-slate-600 bg-slate-100 px-1.5 py-0.5 rounded whitespace-nowrap shrink-0">&plusmn;3 hr</span>
                        </div>
                        <div class="text-2xl font-semibold font-mono text-slate-950 tracking-tight leading-none" x-text="data.notification_schedule.within_3days_pct + '%'"></div>
                        <div class="text-[11px] text-slate-500 truncate">Selisih <span class="font-mono text-slate-700" x-text="Number(data.notification_schedule.mae_days).toFixed(1)"></span> hari (MAE)</div>
                    </div>
                </div>
            </div>

            <!-- Main Chart + Clean Interactive Model Directory -->
            <div class="grid grid-cols-1 lg:grid-cols-12 gap-3.5">
                <div class="surface p-5 sm:p-6 lg:col-span-8 flex flex-col">
                    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-2 pb-4 mb-4 border-b border-slate-100">
                        <div>
                            <h2 class="text-sm font-semibold text-slate-900">Tren Tagihan Lunas vs Tidak Bayar</h2>
                            <p class="text-xs text-slate-500 mt-0.5">18 bulan terakhir &middot; Oktober 2026 (86% belum bayar) dikecualikan saat training karena label belum matang</p>
                        </div>
                        <div class="flex items-center gap-4 text-[11px] font-medium text-slate-600 shrink-0">
                            <span class="inline-flex items-center gap-1.5">
                                <span class="w-2.5 h-2.5 rounded-xs bg-[#0f5bb5]"></span>Lunas
                            </span>
                            <span class="inline-flex items-center gap-1.5">
                                <span class="w-2.5 h-2.5 rounded-xs bg-[#45bfd0]"></span>Tidak Bayar
                            </span>
                        </div>
                    </div>
                    <div class="h-72 sm:h-80 w-full"><canvas id="chartMonthlyTrend"></canvas></div>
                </div>

                <div class="surface p-5 sm:p-6 lg:col-span-4 flex flex-col">
                    <div class="pb-4 border-b border-slate-100">
                        <h2 class="text-sm font-semibold text-slate-900">Arsitektur 5 Model</h2>
                        <p class="text-xs text-slate-500 mt-0.5">Sumber tunggal <span class="font-mono text-slate-700">trx_billing_layanan</span></p>
                    </div>
                    <div class="divide-y divide-slate-100 mt-1 flex-1 flex flex-col justify-between">
                        <button type="button" @click="switchTab('late')" class="w-full py-3 flex items-start justify-between gap-3 text-left group cursor-pointer">
                            <div class="flex items-start gap-3">
                                <span class="font-mono text-[11px] font-semibold text-slate-400 pt-0.5">01</span>
                                <div>
                                    <div class="text-xs font-semibold text-slate-900 group-hover:text-[#0f5bb5] transition-colors">Klasifikasi Keterlambatan (SVM RBF)</div>
                                    <div class="text-[11px] text-slate-500 mt-0.5 leading-relaxed">Audit kebocoran fitur, split temporal, &amp; peringkat risiko.</div>
                                </div>
                            </div>
                            <span class="text-slate-300 group-hover:text-slate-700 transition-colors text-xs mt-0.5">&rarr;</span>
                        </button>

                        <button type="button" @click="switchTab('ttp')" class="w-full py-3 flex items-start justify-between gap-3 text-left group cursor-pointer">
                            <div class="flex items-start gap-3">
                                <span class="font-mono text-[11px] font-semibold text-slate-400 pt-0.5">02</span>
                                <div>
                                    <div class="text-xs font-semibold text-slate-900 group-hover:text-[#0f5bb5] transition-colors">Estimasi Waktu Lunas (Regression)</div>
                                    <div class="text-[11px] text-slate-500 mt-0.5 leading-relaxed">Prediksi jumlah hari sejak tagihan terbit sampai dibayar.</div>
                                </div>
                            </div>
                            <span class="text-slate-300 group-hover:text-slate-700 transition-colors text-xs mt-0.5">&rarr;</span>
                        </button>

                        <button type="button" @click="switchTab('tito')" class="w-full py-3 flex items-start justify-between gap-3 text-left group cursor-pointer">
                            <div class="flex items-start gap-3">
                                <span class="font-mono text-[11px] font-semibold text-slate-400 pt-0.5">03</span>
                                <div>
                                    <div class="text-xs font-semibold text-slate-900 group-hover:text-[#0f5bb5] transition-colors">Pergantian Paket (TITO)</div>
                                    <div class="text-[11px] text-slate-500 mt-0.5 leading-relaxed">Deteksi peluang Upgrade &amp; Downgrade bandwidth.</div>
                                </div>
                            </div>
                            <span class="text-slate-300 group-hover:text-slate-700 transition-colors text-xs mt-0.5">&rarr;</span>
                        </button>

                        <button type="button" @click="switchTab('churn')" class="w-full py-3 flex items-start justify-between gap-3 text-left group cursor-pointer">
                            <div class="flex items-start gap-3">
                                <span class="font-mono text-[11px] font-semibold text-slate-400 pt-0.5">04</span>
                                <div>
                                    <div class="text-xs font-semibold text-slate-900 group-hover:text-[#0f5bb5] transition-colors">Prediksi Retensi &amp; Churn</div>
                                    <div class="text-[11px] text-slate-500 mt-0.5 leading-relaxed">87,6% tagihan tidak bayar merupakan tagihan terakhir sebelum berhenti.</div>
                                </div>
                            </div>
                            <span class="text-slate-300 group-hover:text-slate-700 transition-colors text-xs mt-0.5">&rarr;</span>
                        </button>

                        <button type="button" @click="switchTab('schedule')" class="w-full py-3 flex items-start justify-between gap-3 text-left group cursor-pointer">
                            <div class="flex items-start gap-3">
                                <span class="font-mono text-[11px] font-semibold text-slate-400 pt-0.5">05</span>
                                <div>
                                    <div class="text-xs font-semibold text-slate-900 group-hover:text-[#0f5bb5] transition-colors">Optimal Notification Scheduling</div>
                                    <div class="text-[11px] text-slate-500 mt-0.5 leading-relaxed">Prediksi tanggal kebiasaan bayar (pola gajian) tanpa spam.</div>
                                </div>
                            </div>
                            <span class="text-slate-300 group-hover:text-slate-700 transition-colors text-xs mt-0.5">&rarr;</span>
                        </button>
                    </div>
                </div>
            </div>
        </section>

        <!-- TAB 1: KLASIFIKASI KETERLAMBATAN (SVM) -->
        <section x-show="activeTab === 'late'" x-cloak class="space-y-3.5">
            <div class="grid grid-cols-1 lg:grid-cols-2 gap-3.5">
                <div class="surface p-5 sm:p-6">
                    <div class="pb-3.5 mb-4 border-b border-slate-100 flex items-start justify-between gap-3">
                        <div>
                            <h2 class="text-sm font-semibold text-slate-900">Audit Kebocoran Fitur (Single-Feature AUC)</h2>
                            <p class="text-xs text-slate-500 mt-0.5">Fitur pasca-kejadian (amber) dikeluarkan agar evaluasi realistis.</p>
                        </div>
                    </div>
                    <div class="h-72"><canvas id="chartLeakage"></canvas></div>
                </div>

                <div class="surface p-5 sm:p-6">
                    <div class="pb-3.5 mb-4 border-b border-slate-100">
                        <h2 class="text-sm font-semibold text-slate-900">Perbandingan Skenario SVM (ROC-AUC Uji)</h2>
                        <p class="text-xs text-slate-500 mt-0.5">Turun dari 0,972 pasca-audit bocoran, meningkat ke 0,689 dengan RFM &amp; tuning (C=0,1, gamma=0,01).</p>
                    </div>
                    <div class="h-72"><canvas id="chartSvmScenarios"></canvas></div>
                </div>
            </div>

            <div class="grid grid-cols-1 lg:grid-cols-2 gap-3.5">
                <!-- Scientific Confusion Matrix -->
                <div class="surface p-5 sm:p-6">
                    <div class="pb-3.5 mb-4 border-b border-slate-100">
                        <h2 class="text-sm font-semibold text-slate-900">Confusion Matrix — Data Uji (9.000 Tagihan)</h2>
                        <p class="text-xs text-slate-500 mt-0.5 font-mono">Threshold 0.88 &middot; Precision 0.106 &middot; Recall 0.185 &middot; F1 0.134</p>
                    </div>

                    <div class="grid grid-cols-2 gap-3">
                        <div class="p-4 sm:p-5 rounded-lg bg-[#0b2240] text-white border border-[#0f5bb5]/40">
                            <div class="text-[11px] font-medium text-sky-300">True Negative</div>
                            <div class="text-[11px] text-slate-300 mt-0.5">Aktual Bayar &rarr; Prediksi Bayar</div>
                            <div class="text-2xl sm:text-3xl font-semibold font-mono tracking-tight mt-3" x-text="fmtNum(data.late_payment.report_metrics.confusion_matrix.tn)"></div>
                        </div>
                        <div class="p-4 sm:p-5 rounded-lg bg-slate-50 text-slate-900 border border-slate-200">
                            <div class="text-[11px] font-medium text-slate-500">False Positive</div>
                            <div class="text-[11px] text-slate-500 mt-0.5">Aktual Bayar &rarr; Prediksi Telat</div>
                            <div class="text-2xl sm:text-3xl font-semibold font-mono tracking-tight mt-3" x-text="fmtNum(data.late_payment.report_metrics.confusion_matrix.fp)"></div>
                        </div>
                        <div class="p-4 sm:p-5 rounded-lg bg-slate-50 text-slate-900 border border-slate-200">
                            <div class="text-[11px] font-medium text-slate-500">False Negative</div>
                            <div class="text-[11px] text-slate-500 mt-0.5">Aktual Telat &rarr; Prediksi Bayar</div>
                            <div class="text-2xl sm:text-3xl font-semibold font-mono tracking-tight mt-3" x-text="fmtNum(data.late_payment.report_metrics.confusion_matrix.fn)"></div>
                        </div>
                        <div class="p-4 sm:p-5 rounded-lg bg-sky-50 text-[#0b2240] border border-sky-200">
                            <div class="text-[11px] font-semibold text-[#0f5bb5]">True Positive</div>
                            <div class="text-[11px] text-sky-700 mt-0.5">Aktual Telat &rarr; Prediksi Telat</div>
                            <div class="text-2xl sm:text-3xl font-semibold font-mono tracking-tight mt-3" x-text="fmtNum(data.late_payment.report_metrics.confusion_matrix.tp)"></div>
                        </div>
                    </div>
                </div>

                <!-- Lift Table (Responsive on Desktop & Mobile) -->
                <div class="surface p-5 sm:p-6">
                    <div class="pb-3.5 mb-4 border-b border-slate-100">
                        <h2 class="text-sm font-semibold text-slate-900">Evaluasi Peringkat Risiko (Lift Table)</h2>
                        <p class="text-xs text-slate-500 mt-0.5">Efektivitas prioritas penagihan berdasarkan skor risiko tertinggi model SVM.</p>
                    </div>
                    <div class="overflow-x-auto">
                        <table class="w-full text-left text-xs border-collapse">
                            <thead>
                                <tr class="border-b border-slate-200 bg-slate-50/80 text-[11px] uppercase tracking-wider text-slate-500">
                                    <th class="py-2.5 px-3 font-semibold">Segmen Risiko</th>
                                    <th class="py-2.5 px-3 font-semibold">Tertangkap</th>
                                    <th class="py-2.5 px-3 font-semibold">Recall</th>
                                    <th class="py-2.5 px-3 font-semibold text-right">Lift vs Acak</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-slate-100 font-mono">
                                <template x-for="row in data.late_payment.report_metrics.lift_table" :key="row.top">
                                    <tr class="hover:bg-slate-50/80 transition-colors">
                                        <td class="py-3 px-3 font-sans font-semibold text-slate-900" x-text="row.top"></td>
                                        <td class="py-3 px-3 text-slate-600" x-text="row.caught + ' tagihan'"></td>
                                        <td class="py-3 px-3 text-slate-700" x-text="row.recall"></td>
                                        <td class="py-3 px-3 text-right font-semibold text-[#0f5bb5]" x-text="row.lift"></td>
                                    </tr>
                                </template>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </section>

        <!-- TAB 2: TIME TO PAY REGRESSION -->
        <section x-show="activeTab === 'ttp'" x-cloak class="space-y-3.5">
            <div class="surface overflow-hidden">
                <div class="grid grid-cols-2 lg:grid-cols-4 divide-y lg:divide-y-0 divide-x divide-slate-200">
                    <div class="p-4 sm:p-5">
                        <div class="text-[11px] font-medium text-slate-500">Sampel Tagihan Lunas</div>
                        <div class="text-2xl font-semibold font-mono text-slate-950 mt-1.5" x-text="fmtNum(data.time_to_pay.samples)"></div>
                    </div>
                    <div class="p-4 sm:p-5">
                        <div class="text-[11px] font-medium text-slate-500">Rata-rata / Median Lunas</div>
                        <div class="text-2xl font-semibold font-mono text-slate-950 mt-1.5">
                            <span x-text="data.time_to_pay.avg_days"></span>
                            <span class="text-slate-300 font-normal">/</span>
                            <span x-text="data.time_to_pay.median_days"></span>
                            <span class="text-xs font-sans font-normal text-slate-500">hari</span>
                        </div>
                    </div>
                    <div class="p-4 sm:p-5">
                        <div class="text-[11px] font-medium text-slate-500">MAE (Mean Absolute Error)</div>
                        <div class="text-2xl font-semibold font-mono text-[#0f5bb5] mt-1.5">
                            <span x-text="data.time_to_pay.mae_days"></span>
                            <span class="text-xs font-sans font-normal text-slate-500">hari</span>
                        </div>
                    </div>
                    <div class="p-4 sm:p-5">
                        <div class="text-[11px] font-medium text-slate-500">R&sup2; Score (Regresi)</div>
                        <div class="text-2xl font-semibold font-mono text-slate-950 mt-1.5" x-text="data.time_to_pay.r2"></div>
                    </div>
                </div>
            </div>

            <div class="grid grid-cols-1 lg:grid-cols-2 gap-3.5">
                <div class="surface p-5 sm:p-6">
                    <div class="pb-3.5 mb-4 border-b border-slate-100">
                        <h2 class="text-sm font-semibold text-slate-900">Distribusi Lama Waktu Lunas</h2>
                        <p class="text-xs text-slate-500 mt-0.5">Sebaran durasi pelunasan dalam satuan hari sejak terbit tagihan.</p>
                    </div>
                    <div class="h-72"><canvas id="chartTtpDist"></canvas></div>
                </div>
                <div class="surface p-5 sm:p-6">
                    <div class="pb-3.5 mb-4 border-b border-slate-100">
                        <h2 class="text-sm font-semibold text-slate-900">Rata-rata Hari Lunas per Paket Bandwidth</h2>
                        <p class="text-xs text-slate-500 mt-0.5">Perbandingan kecepatan pelunasan berdasarkan kapasitas paket.</p>
                    </div>
                    <div class="h-72"><canvas id="chartTtpBw"></canvas></div>
                </div>
            </div>
        </section>

        <!-- TAB 3: TITO (UPGRADE / DOWNGRADE) -->
        <section x-show="activeTab === 'tito'" x-cloak class="space-y-3.5">
            <div class="surface overflow-hidden">
                <div class="grid grid-cols-2 lg:grid-cols-4 divide-y lg:divide-y-0 divide-x divide-slate-200">
                    <div class="p-4 sm:p-5">
                        <div class="text-[11px] font-medium text-slate-500">Total Transisi Bulanan</div>
                        <div class="text-2xl font-semibold font-mono text-slate-950 mt-1.5" x-text="fmtNum(data.package_tito.total_transitions)"></div>
                    </div>
                    <div class="p-4 sm:p-5">
                        <div class="text-[11px] font-medium text-slate-500">Upgrade Paket</div>
                        <div class="text-2xl font-semibold font-mono text-[#0f5bb5] mt-1.5" x-text="fmtNum(data.package_tito.upgrade_count)"></div>
                    </div>
                    <div class="p-4 sm:p-5">
                        <div class="text-[11px] font-medium text-slate-500">Downgrade Paket</div>
                        <div class="text-2xl font-semibold font-mono text-amber-700 mt-1.5" x-text="fmtNum(data.package_tito.downgrade_count)"></div>
                    </div>
                    <div class="p-4 sm:p-5">
                        <div class="text-[11px] font-medium text-slate-500">Akurasi Model TITO</div>
                        <div class="text-2xl font-semibold font-mono text-slate-950 mt-1.5" x-text="(data.package_tito.accuracy * 100).toFixed(2) + '%'"></div>
                    </div>
                </div>
            </div>

            <div class="surface p-5 sm:p-6">
                <div class="pb-3.5 mb-4 border-b border-slate-100">
                    <h2 class="text-sm font-semibold text-slate-900">Jalur Pergantian Paket Terbanyak</h2>
                    <p class="text-xs text-slate-500 mt-0.5">Pola perpindahan paket bandwidth antar bulan pada pelanggan aktif.</p>
                </div>
                <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-3">
                    <template x-for="p in data.package_tito.top_paths" :key="p.path">
                        <div class="p-4 rounded-lg border border-slate-200 bg-white hover:border-slate-300 transition-colors flex items-center justify-between gap-3">
                            <div>
                                <div class="text-xs font-semibold font-mono text-slate-900" x-text="p.path"></div>
                                <span class="inline-flex items-center mt-1.5 px-2 py-0.5 rounded text-[10px] font-semibold uppercase tracking-wide border"
                                      :class="p.type === 'Upgrade'
                                          ? 'bg-sky-50 text-[#0f5bb5] border-sky-200'
                                          : 'bg-amber-50 text-amber-800 border-amber-200'"
                                      x-text="p.type"></span>
                            </div>
                            <div class="text-lg font-semibold font-mono text-slate-950" x-text="p.count + 'x'"></div>
                        </div>
                    </template>
                </div>
            </div>
        </section>

        <!-- TAB 4: CHURN & RETENSI -->
        <section x-show="activeTab === 'churn'" x-cloak class="space-y-3.5">
            <div class="surface overflow-hidden">
                <div class="grid grid-cols-2 lg:grid-cols-4 divide-y lg:divide-y-0 divide-x divide-slate-200">
                    <div class="p-4 sm:p-5">
                        <div class="text-[11px] font-medium text-slate-500">Pelanggan Aktif (Retained)</div>
                        <div class="text-2xl font-semibold font-mono text-[#0f5bb5] mt-1.5" x-text="fmtNum(data.churn.retained_count)"></div>
                    </div>
                    <div class="p-4 sm:p-5">
                        <div class="text-[11px] font-medium text-slate-500">Pelanggan Churn / Berhenti</div>
                        <div class="text-2xl font-semibold font-mono text-rose-700 mt-1.5" x-text="fmtNum(data.churn.churn_count)"></div>
                    </div>
                    <div class="p-4 sm:p-5">
                        <div class="text-[11px] font-medium text-slate-500">ROC-AUC Churn Classifier</div>
                        <div class="text-2xl font-semibold font-mono text-slate-950 mt-1.5" x-text="data.churn.roc_auc"></div>
                    </div>
                    <div class="p-4 sm:p-5">
                        <div class="text-[11px] font-medium text-slate-500">F1-Score Retensi</div>
                        <div class="text-2xl font-semibold font-mono text-slate-950 mt-1.5" x-text="data.churn.f1"></div>
                    </div>
                </div>
            </div>

            <div class="surface p-5 sm:p-6">
                <div class="pb-3.5 mb-4 border-b border-slate-100">
                    <h2 class="text-sm font-semibold text-slate-900">Faktor Utama Penyebab Churn (Feature Importance)</h2>
                    <p class="text-xs text-slate-500 mt-0.5">Rasio pelunasan (<span class="font-mono text-slate-700">paid_rate</span>) dan frekuensi <span class="font-mono text-slate-700">re_publish</span> tagihan menjadi prediktor paling menentukan.</p>
                </div>
                <div class="h-72"><canvas id="chartChurnImp"></canvas></div>
            </div>
        </section>

        <!-- TAB 5: OPTIMAL NOTIFICATION SCHEDULING -->
        <section x-show="activeTab === 'schedule'" x-cloak class="space-y-3.5">
            <div class="surface overflow-hidden">
                <div class="grid grid-cols-1 sm:grid-cols-3 divide-y sm:divide-y-0 sm:divide-x divide-slate-200">
                    <div class="p-4 sm:p-5">
                        <div class="text-[11px] font-medium text-slate-500">Ketepatan Prediksi (&plusmn;3 Hari)</div>
                        <div class="text-2xl font-semibold font-mono text-[#0f5bb5] mt-1.5" x-text="data.notification_schedule.within_3days_pct + '%'"></div>
                        <div class="text-[11px] text-slate-500 mt-1">Akurasi memprediksi siklus tanggal bayar pelanggan</div>
                    </div>
                    <div class="p-4 sm:p-5">
                        <div class="text-[11px] font-medium text-slate-500">MAE Tanggal Kebiasaan Bayar</div>
                        <div class="text-2xl font-semibold font-mono text-slate-950 mt-1.5">
                            <span x-text="data.notification_schedule.mae_days"></span>
                            <span class="text-xs font-sans font-normal text-slate-500">hari</span>
                        </div>
                        <div class="text-[11px] text-slate-500 mt-1">Rata-rata selisih terhadap tanggal pelunasan aktual</div>
                    </div>
                    <div class="p-4 sm:p-5">
                        <div class="text-[11px] font-medium text-slate-500">Rekomendasi Operasional</div>
                        <div class="text-sm font-semibold text-slate-900 mt-1.5">Kirim Pengingat Personal di H-1</div>
                        <div class="text-[11px] text-slate-500 mt-1">Menggantikan blast massal pada tanggal tidak efektif</div>
                    </div>
                </div>
            </div>

            <div class="surface p-5 sm:p-6">
                <div class="pb-3.5 mb-4 border-b border-slate-100">
                    <h2 class="text-sm font-semibold text-slate-900">Distribusi Siklus Tanggal Kebiasaan Bayar Pelanggan</h2>
                    <p class="text-xs text-slate-500 mt-0.5">Mayoritas pelunasan terkonsentrasi pada klaster tanggal gajian (Tgl 1&ndash;5 dan Tgl 26&ndash;31).</p>
                </div>
                <div class="h-72"><canvas id="chartScheduleBuckets"></canvas></div>
            </div>
        </section>

        <!-- TAB 6: CUSTOMER PREDICTOR TABLE -->
        <section x-show="activeTab === 'customers'" x-cloak class="space-y-3.5">
            <div class="surface overflow-hidden">
                <div class="p-4 sm:p-5 border-b border-slate-200 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
                    <div>
                        <h2 class="text-sm font-semibold text-slate-900">Simulasi Prediksi 5 Model per Pelanggan</h2>
                        <p class="text-xs text-slate-500 mt-0.5">
                            Menampilkan <span class="font-mono font-medium text-slate-700" x-text="filteredCustomers.length"></span> pelanggan dari 200 sampel terbaru
                        </p>
                    </div>
                    <div class="relative w-full sm:w-72">
                        <svg class="w-4 h-4 text-slate-400 absolute left-3 top-1/2 -translate-y-1/2 pointer-events-none" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                            <circle cx="11" cy="11" r="8"/><path d="m21 21-4.3-4.3"/>
                        </svg>
                        <input type="text"
                               x-model="custQuery"
                               placeholder="Cari ID pelanggan, invoice, paket..."
                               class="pl-9 pr-3.5 py-2 rounded-lg border border-slate-300 bg-white text-xs text-slate-900 placeholder:text-slate-400 w-full focus:outline-none focus:border-[#0f5bb5] focus:ring-2 focus:ring-[#0f5bb5]/15 transition">
                    </div>
                </div>

                <!-- Desktop Table -->
                <div class="hidden md:block overflow-x-auto">
                    <table class="w-full text-left text-xs border-collapse">
                        <thead>
                            <tr class="bg-slate-50 border-b border-slate-200 text-[11px] uppercase tracking-wider text-slate-500">
                                <th class="py-3 px-4 font-semibold">ID Pelanggan</th>
                                <th class="py-3 px-4 font-semibold">Paket &amp; Tagihan</th>
                                <th class="py-3 px-4 font-semibold">Risiko Telat</th>
                                <th class="py-3 px-4 font-semibold">Est. Lunas</th>
                                <th class="py-3 px-4 font-semibold">TITO (Up / Down)</th>
                                <th class="py-3 px-4 font-semibold">Risiko Churn</th>
                                <th class="py-3 px-4 font-semibold">Jadwal Notif WA Optimal</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            <template x-for="c in filteredCustomers" :key="c.customer_id">
                                <tr class="hover:bg-slate-50/80 transition-colors">
                                    <td class="py-3 px-4 font-mono font-semibold text-slate-950" x-text="c.customer_id"></td>
                                    <td class="py-3 px-4">
                                        <span class="font-medium text-slate-900" x-text="c.paket"></span>
                                        <span class="text-slate-500 font-mono text-[11px] block mt-0.5" x-text="'Rp ' + fmtNum(c.total_layanan)"></span>
                                    </td>
                                    <td class="py-3 px-4 font-mono">
                                        <span class="inline-flex items-center px-2 py-0.5 rounded text-[11px] font-semibold border"
                                              :class="c.late_risk_pct >= 50
                                                  ? 'bg-rose-50 text-rose-800 border-rose-200'
                                                  : (c.late_risk_pct >= 25
                                                      ? 'bg-amber-50 text-amber-800 border-amber-200'
                                                      : 'bg-sky-50 text-[#0f5bb5] border-sky-200')"
                                              x-text="c.late_risk_pct + '%'"></span>
                                    </td>
                                    <td class="py-3 px-4 font-mono text-slate-700" x-text="c.est_days_to_pay + ' hari'"></td>
                                    <td class="py-3 px-4 font-mono text-[11px]">
                                        <span class="text-[#0f5bb5] font-medium" x-text="'↑ ' + c.upgrade_prob_pct + '%'"></span>
                                        <span class="text-slate-300 mx-1">/</span>
                                        <span class="text-amber-700 font-medium" x-text="'↓ ' + c.downgrade_prob_pct + '%'"></span>
                                    </td>
                                    <td class="py-3 px-4 font-mono">
                                        <span class="inline-flex items-center px-2 py-0.5 rounded text-[11px] font-semibold border"
                                              :class="c.churn_risk_pct >= 60
                                                  ? 'bg-rose-50 text-rose-800 border-rose-200'
                                                  : 'bg-slate-100 text-slate-700 border-slate-200'"
                                              x-text="c.churn_risk_pct + '%'"></span>
                                    </td>
                                    <td class="py-3 px-4">
                                        <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-md bg-[#0b2240] text-white font-mono font-medium text-[11px]">
                                            <span x-text="'Tgl ' + c.recommended_notif_day"></span>
                                            <span class="text-sky-300 font-sans font-normal" x-text="'(bayar tgl ' + c.optimal_pay_day + ')'"></span>
                                        </span>
                                    </td>
                                </tr>
                            </template>
                        </tbody>
                    </table>
                </div>

                <!-- Mobile Card List -->
                <div class="md:hidden divide-y divide-slate-200">
                    <template x-for="c in filteredCustomers" :key="'mob-' + c.customer_id">
                        <div class="p-4 space-y-3 bg-white">
                            <div class="flex items-start justify-between gap-2">
                                <div>
                                    <div class="font-mono font-semibold text-sm text-slate-950" x-text="c.customer_id"></div>
                                    <div class="text-[11px] text-slate-500 font-mono mt-0.5" x-text="c.paket + ' · Rp ' + fmtNum(c.total_layanan)"></div>
                                </div>
                                <span class="px-2 py-1 rounded bg-[#0b2240] text-white font-mono font-medium text-[10px] shrink-0"
                                      x-text="'Notif Tgl ' + c.recommended_notif_day"></span>
                            </div>
                            <div class="grid grid-cols-2 gap-3 text-[11px] pt-2.5 border-t border-slate-100">
                                <div>
                                    <span class="text-slate-400 block text-[10px]">Risiko Telat</span>
                                    <span class="font-mono font-semibold" :class="c.late_risk_pct >= 50 ? 'text-rose-700' : 'text-[#0f5bb5]'" x-text="c.late_risk_pct + '%'"></span>
                                </div>
                                <div>
                                    <span class="text-slate-400 block text-[10px]">Est. Lunas</span>
                                    <span class="font-mono font-medium text-slate-800" x-text="c.est_days_to_pay + ' hari'"></span>
                                </div>
                                <div>
                                    <span class="text-slate-400 block text-[10px]">TITO (Up / Down)</span>
                                    <span class="font-mono font-medium text-slate-700" x-text="'↑' + c.upgrade_prob_pct + '% / ↓' + c.downgrade_prob_pct + '%'"></span>
                                </div>
                                <div>
                                    <span class="text-slate-400 block text-[10px]">Risiko Churn</span>
                                    <span class="font-mono font-semibold" :class="c.churn_risk_pct >= 60 ? 'text-rose-700' : 'text-slate-700'" x-text="c.churn_risk_pct + '%'"></span>
                                </div>
                            </div>
                        </div>
                    </template>
                </div>
            </div>
        </section>

        </main>
    </div>

<script>
Chart.defaults.font.family = "'Inter', -apple-system, BlinkMacSystemFont, sans-serif";
Chart.defaults.color = '#64748b';
Chart.defaults.plugins.tooltip.backgroundColor = '#0b2240';
Chart.defaults.plugins.tooltip.titleFont = { size: 12, weight: '600' };
Chart.defaults.plugins.tooltip.bodyFont = { family: "'JetBrains Mono', monospace", size: 11 };
Chart.defaults.plugins.tooltip.padding = 10;
Chart.defaults.plugins.tooltip.cornerRadius = 8;

const GRID_COLOR = '#e2e8f0';
const TICK_FONT = { family: "'JetBrains Mono', monospace", size: 11 };

function psdApp() {
    return {
        data: @json($analytics),
        activeTab: 'overview',
        sidebarOpen: false,
        infoOpen: false,
        custQuery: '',
        chartsInitialized: {},
        modelMenus: [
            { id: 'late', num: '01', label: 'Keterlambatan (SVM)' },
            { id: 'ttp', num: '02', label: 'Waktu Lunas' },
            { id: 'tito', num: '03', label: 'Paket (TITO)' },
            { id: 'churn', num: '04', label: 'Retensi & Churn' },
            { id: 'schedule', num: '05', label: 'Jadwal Notif Optimal' },
        ],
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
                title: '1. Klasifikasi Keterlambatan Bayar (SVM RBF)',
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

        init() {
            this.$nextTick(() => this.renderChartsFor('overview'));
        },

        switchTab(id) {
            this.activeTab = id;
            this.sidebarOpen = false;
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

            const baseScales = {
                x: {
                    grid: { display: false },
                    border: { color: '#cbd5e1' },
                    ticks: { font: TICK_FONT }
                },
                y: {
                    grid: { color: GRID_COLOR, borderDash: [3, 3] },
                    border: { display: false },
                    ticks: { font: TICK_FONT }
                }
            };

            if (tab === 'overview') {
                const t = this.data.monthly_trend;
                new Chart(document.getElementById('chartMonthlyTrend'), {
                    type: 'bar',
                    data: {
                        labels: t.map(x => x.label),
                        datasets: [
                            { label: 'Lunas', data: t.map(x => x.paid), backgroundColor: '#0f5bb5', borderRadius: 3, barPercentage: 0.72 },
                            { label: 'Tidak Bayar', data: t.map(x => x.unpaid), backgroundColor: '#45bfd0', borderRadius: 3, barPercentage: 0.72 }
                        ]
                    },
                    options: {
                        responsive: true,
                        maintainAspectRatio: false,
                        plugins: { legend: { display: false } },
                        scales: {
                            x: { ...baseScales.x, stacked: true },
                            y: { ...baseScales.y, stacked: true }
                        }
                    }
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
                            backgroundColor: leak.map(x => x.status.includes('Aman') ? '#94a3b8' : '#d97706'),
                            borderRadius: 3,
                            barThickness: 18
                        }]
                    },
                    options: {
                        indexAxis: 'y',
                        responsive: true,
                        maintainAspectRatio: false,
                        plugins: { legend: { display: false } },
                        scales: {
                            x: { min: 0.4, max: 1.0, grid: { color: GRID_COLOR }, border: { display: false }, ticks: { font: TICK_FONT } },
                            y: { grid: { display: false }, border: { color: '#cbd5e1' }, ticks: { font: TICK_FONT } }
                        }
                    }
                });

                new Chart(document.getElementById('chartSvmScenarios'), {
                    type: 'bar',
                    data: {
                        labels: ['Semua Fitur (Awal)', 'Tanpa Notif/Denda', 'Tanpa Durasi & PayType', 'Fitur + RFM', 'SVM Final (Tuned)'],
                        datasets: [{
                            label: 'ROC-AUC Uji',
                            data: [0.972, 0.870, 0.609, 0.643, 0.689],
                            backgroundColor: ['#d97706', '#f59e0b', '#64748b', '#45bfd0', '#0f5bb5'],
                            borderRadius: 3,
                            barThickness: 22
                        }]
                    },
                    options: {
                        indexAxis: 'y',
                        responsive: true,
                        maintainAspectRatio: false,
                        plugins: { legend: { display: false } },
                        scales: {
                            x: { min: 0.5, max: 1.0, grid: { color: GRID_COLOR }, border: { display: false }, ticks: { font: TICK_FONT } },
                            y: { grid: { display: false }, border: { color: '#cbd5e1' }, ticks: { font: { size: 11 } } }
                        }
                    }
                });
            }

            if (tab === 'ttp') {
                const dist = this.data.time_to_pay.distribution;
                new Chart(document.getElementById('chartTtpDist'), {
                    type: 'bar',
                    data: {
                        labels: dist.map(x => x.label),
                        datasets: [{ label: 'Jumlah Tagihan', data: dist.map(x => x.count), backgroundColor: '#0f5bb5', borderRadius: 4, barPercentage: 0.65 }]
                    },
                    options: { responsive: true, maintainAspectRatio: false, plugins: { legend: { display: false } }, scales: baseScales }
                });

                const bw = this.data.time_to_pay.by_bandwidth;
                new Chart(document.getElementById('chartTtpBw'), {
                    type: 'bar',
                    data: {
                        labels: bw.map(x => x.bw),
                        datasets: [{ label: 'Rata-rata Hari Lunas', data: bw.map(x => x.avg_days), backgroundColor: '#0b2240', borderRadius: 4, barPercentage: 0.6 }]
                    },
                    options: { responsive: true, maintainAspectRatio: false, plugins: { legend: { display: false } }, scales: baseScales }
                });
            }

            if (tab === 'churn') {
                const imp = this.data.churn.feature_importance;
                new Chart(document.getElementById('chartChurnImp'), {
                    type: 'bar',
                    data: {
                        labels: imp.map(x => x.feature),
                        datasets: [{ label: 'Importance', data: imp.map(x => x.importance), backgroundColor: '#0f5bb5', borderRadius: 3, barThickness: 20 }]
                    },
                    options: {
                        indexAxis: 'y',
                        responsive: true,
                        maintainAspectRatio: false,
                        plugins: { legend: { display: false } },
                        scales: {
                            x: { grid: { color: GRID_COLOR }, border: { display: false }, ticks: { font: TICK_FONT } },
                            y: { grid: { display: false }, border: { color: '#cbd5e1' }, ticks: { font: TICK_FONT } }
                        }
                    }
                });
            }

            if (tab === 'schedule') {
                const b = this.data.notification_schedule.buckets;
                new Chart(document.getElementById('chartScheduleBuckets'), {
                    type: 'bar',
                    data: {
                        labels: b.map(x => x.label),
                        datasets: [{ label: 'Frekuensi Pelunasan', data: b.map(x => x.count), backgroundColor: '#0f5bb5', borderRadius: 4, barPercentage: 0.6 }]
                    },
                    options: { responsive: true, maintainAspectRatio: false, plugins: { legend: { display: false } }, scales: baseScales }
                });
            }
        }
    };
}
</script>
</body>
</html>
