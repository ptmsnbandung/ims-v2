<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Dashboard Analitik Pembayaran — PT Media Solusi Network</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <script defer src="https://cdn.jsdelivr.net/npm/alpinejs@3.x.x/dist/cdn.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.1/dist/chart.umd.min.js"></script>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&family=JetBrains+Mono:wght@400;500;600;700&display=swap" rel="stylesheet">
    <style>
        :root { color-scheme: light; }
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
        .tabular-nums { font-variant-numeric: tabular-nums; }
        [x-cloak] { display: none !important; }
        .surface {
            background: #ffffff;
            border: 1px solid #cbd5e1;
            border-radius: 12px;
            box-shadow: 0 6px 18px -4px rgba(11, 34, 64, 0.09), 0 2px 6px -1px rgba(15, 23, 42, 0.05);
        }
        * { scrollbar-width: thin; scrollbar-color: #cbd5e1 transparent; }
        ::-webkit-scrollbar { width: 7px; height: 7px; }
        ::-webkit-scrollbar-track { background: transparent; }
        ::-webkit-scrollbar-thumb {
            background-color: #cbd5e1;
            border-radius: 9999px;
            border: 2px solid transparent;
            background-clip: content-box;
        }
        ::-webkit-scrollbar-thumb:hover { background-color: #0f5bb5; }
    </style>
</head>
<body class="min-h-screen antialiased selection:bg-sky-100 selection:text-[#0b2240] bg-[#eef2f6]" x-data="psdApp()" x-init="init()">

    <!-- Mobile Sidebar Backdrop -->
    <div x-show="sidebarOpen" x-transition.opacity x-cloak @click="sidebarOpen = false"
         class="fixed inset-0 z-40 bg-slate-950/40 backdrop-blur-[1px] lg:hidden"></div>

    <!-- Left Navigation Sidebar -->
    <aside :class="sidebarOpen ? 'translate-x-0' : '-translate-x-full lg:translate-x-0'"
           class="fixed inset-y-0 left-0 z-50 w-64 bg-gradient-to-b from-[#0b2240] via-[#0e2d54] to-[#0a1d38] text-slate-200 border-r border-[#1a3f6e]/80 shadow-[4px_0_20px_rgba(11,34,64,0.22)] flex flex-col transition-transform duration-200 ease-out">

        <!-- Sidebar Brand -->
        <div class="h-16 px-5 border-b border-white/10 flex items-center justify-between gap-2 shrink-0">
            <div class="flex items-center min-w-0">
                <img src="{{ asset('assets/images/logo-msn-white.png') }}" alt="PT Media Solusi Network" class="h-8 w-auto object-contain">
            </div>
            <button type="button" @click="sidebarOpen = false"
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
                <div class="px-2.5 mb-1.5 text-[10px] font-semibold uppercase tracking-wider text-sky-300/60">Ikhtisar Bisnis</div>
                <button type="button" @click="switchTab('overview')"
                        :class="activeTab === 'overview' ? 'bg-[#0f5bb5] text-white font-semibold shadow-sm ring-1 ring-[#45bfd0]/40' : 'text-sky-100/80 hover:bg-white/10 hover:text-white font-medium'"
                        class="w-full px-2.5 py-2 rounded-lg text-xs flex items-center gap-2.5 text-left transition-colors cursor-pointer">
                    <svg class="w-4 h-4 shrink-0" :class="activeTab === 'overview' ? 'text-[#45bfd0]' : 'text-sky-300/70'" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round">
                        <rect width="7" height="9" x="3" y="3" rx="1"/><rect width="7" height="5" x="14" y="3" rx="1"/><rect width="7" height="9" x="14" y="12" rx="1"/><rect width="7" height="5" x="3" y="16" rx="1"/>
                    </svg>
                    <span>Ringkasan Eksekutif</span>
                </button>
            </div>

            <div>
                <div class="px-2.5 mb-1.5 text-[10px] font-semibold uppercase tracking-wider text-sky-300/60">Analisis Operasional</div>
                <div class="space-y-1">
                    <template x-for="m in modelMenus" :key="m.id">
                        <button type="button" @click="switchTab(m.id)"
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
                <div class="px-2.5 mb-1.5 text-[10px] font-semibold uppercase tracking-wider text-sky-300/60">Tindak Lanjut Tim</div>
                <button type="button" @click="switchTab('customers')"
                        :class="activeTab === 'customers' ? 'bg-[#0f5bb5] text-white font-semibold shadow-sm ring-1 ring-[#45bfd0]/40' : 'text-sky-100/80 hover:bg-white/10 hover:text-white font-medium'"
                        class="w-full px-2.5 py-2 rounded-lg text-xs flex items-center gap-2.5 text-left transition-colors cursor-pointer">
                    <svg class="w-4 h-4 shrink-0" :class="activeTab === 'customers' ? 'text-[#45bfd0]' : 'text-sky-300/70'" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round">
                        <path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M22 21v-2a4 4 0 0 0-3-3.87"/><path d="M16 3.13a4 4 0 0 1 0 7.75"/>
                    </svg>
                    <span>Rekomendasi Pelanggan</span>
                </button>
            </div>
        </nav>

        <!-- Clean Business Sidebar Footer -->
        <div class="p-4 border-t border-white/10 bg-[#071830]/60 space-y-2 text-[11px] shrink-0">
            <div class="text-[10px] font-semibold uppercase tracking-wider text-sky-300/60">Cakupan Laporan</div>
            <div class="text-sky-100 font-medium">Pembayaran Layanan Internet</div>
            <div class="text-sky-200/80">
                <span class="font-mono text-white" x-text="fmtNum(data.dataset.unique_customers)"></span> pelanggan &middot;
                <span class="font-mono text-white select-none" title="Disamarkan sementara">Rp &bull;,&bull;&bull; M</span>
            </div>
            <div class="text-[10px] text-sky-300/60 pt-1">Periode tren: Mei 2025 &ndash; Sep 2026</div>
        </div>
    </aside>

    <!-- Main Workspace Wrapper -->
    <div class="lg:pl-64 min-h-screen flex flex-col">

        <!-- Slim Sticky Header -->
        <header class="sticky top-0 z-30 h-16 bg-white/95 backdrop-blur border-b border-slate-300/90 shadow-[0_1px_6px_rgba(11,34,64,0.05)] px-4 sm:px-6 lg:px-8 flex items-center justify-between gap-3">
            <div class="flex items-center gap-3 min-w-0">
                <button type="button" @click="sidebarOpen = true"
                        class="lg:hidden p-2 -ml-1.5 rounded-lg border border-slate-200 text-slate-700 hover:bg-slate-100 cursor-pointer shrink-0"
                        aria-label="Buka Menu">
                    <svg class="w-4 h-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round">
                        <path d="M4 6h16M4 12h16M4 18h16"/>
                    </svg>
                </button>
                <h1 class="text-sm sm:text-base font-semibold text-slate-950 tracking-tight truncate" x-text="currentGuide.title"></h1>
            </div>

            <div class="hidden sm:flex items-center gap-2 text-[11px] text-slate-500 shrink-0">
                <span class="px-2.5 py-0.5 rounded-md bg-sky-50 text-[#0f5bb5] border border-sky-200/80 font-medium">Analitik Manajemen</span>
                <span class="font-mono text-slate-700 bg-slate-100 border border-slate-200 px-2.5 py-0.5 rounded-md" x-text="fmtNum(data.dataset.unique_customers) + ' Pelanggan'"></span>
            </div>
        </header>

        <main class="flex-1 max-w-[1280px] w-full mx-auto px-4 sm:px-6 lg:px-8 py-4 space-y-3.5">

        <!-- Per-Menu Executive Guide Disclosure -->
        <div class="surface overflow-hidden">
            <button type="button" @click="infoOpen = !infoOpen"
                    class="w-full px-4 sm:px-5 py-3 flex items-center justify-between gap-3 text-left hover:bg-slate-50/80 transition-colors cursor-pointer">
                <div class="flex items-center gap-3 min-w-0">
                    <span class="inline-flex items-center px-2 py-0.5 rounded text-[10px] font-semibold uppercase tracking-wider bg-sky-50 text-[#0f5bb5] border border-sky-200/80 shrink-0">
                        Panduan Singkat
                    </span>
                    <div class="min-w-0 flex flex-col sm:flex-row sm:items-center sm:gap-2">
                        <span class="text-xs sm:text-sm font-semibold text-slate-900 truncate" x-text="currentGuide.title"></span>
                        <span class="text-[11px] text-slate-400 hidden sm:inline">&middot;</span>
                        <span class="text-[11px] text-slate-500 truncate" x-text="infoOpen ? 'Tutup ringkasan' : 'Lihat manfaat bisnis & poin keputusan halaman ini'"></span>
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
                        <div class="text-[11px] font-semibold uppercase tracking-wider text-slate-500 mb-1.5">Manfaat untuk Manajemen</div>
                        <p class="text-slate-700 leading-relaxed" x-text="currentGuide.about"></p>
                    </div>
                    <div class="p-4 sm:p-5">
                        <div class="text-[11px] font-semibold uppercase tracking-wider text-slate-500 mb-1.5">Keputusan yang Bisa Diambil</div>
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

        <!-- =============================================================== -->
        <!-- TAB 0: RINGKASAN EKSEKUTIF                                      -->
        <!-- =============================================================== -->
        <section x-show="activeTab === 'overview'" x-cloak class="space-y-3.5">
            <div class="surface overflow-hidden">
                <div class="grid grid-cols-2 lg:grid-cols-5 divide-y lg:divide-y-0 divide-x divide-slate-200">
                    <div class="p-4 flex flex-col justify-between gap-2">
                        <div class="flex items-center justify-between gap-2">
                            <span class="text-[11px] font-medium text-slate-600 truncate">Total Omzet Lunas</span>
                            <button type="button" @click="openStatInfo('ov_total')" class="w-5 h-5 rounded-full text-slate-400 hover:text-[#0f5bb5] hover:bg-sky-50 inline-flex items-center justify-center shrink-0 cursor-pointer transition" title="Lihat penjelasan">
                                <svg class="w-4 h-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><path d="M9.09 9a3 3 0 0 1 5.83 1c0 2-3 3-3 3"/><path d="M12 17h.01"/></svg>
                            </button>
                        </div>
                        <div class="text-2xl font-semibold font-mono text-slate-950 tracking-tight leading-none select-none" title="Nominal disamarkan sementara">Rp &bull;,&bull;&bull; M</div>
                        <div class="text-[11px] text-slate-500">95,4% tagihan lunas</div>
                    </div>

                    <div class="p-4 flex flex-col justify-between gap-2">
                        <div class="flex items-center justify-between gap-2">
                            <span class="text-[11px] font-medium text-slate-600 truncate">Prioritas Tagih</span>
                            <button type="button" @click="openStatInfo('ov_late')" class="w-5 h-5 rounded-full text-slate-400 hover:text-[#0f5bb5] hover:bg-sky-50 inline-flex items-center justify-center shrink-0 cursor-pointer transition" title="Lihat penjelasan">
                                <svg class="w-4 h-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><path d="M9.09 9a3 3 0 0 1 5.83 1c0 2-3 3-3 3"/><path d="M12 17h.01"/></svg>
                            </button>
                        </div>
                        <div class="text-2xl font-semibold font-mono text-slate-950 tracking-tight leading-none">
                            <span x-text="data.late_payment.report_metrics.lift_table[0].lift"></span><span class="text-xs font-sans font-normal text-slate-500 ml-1">lebih tepat</span>
                        </div>
                        <div class="text-[11px] text-slate-500">Dibanding penagihan acak</div>
                    </div>

                    <div class="p-4 flex flex-col justify-between gap-2">
                        <div class="flex items-center justify-between gap-2">
                            <span class="text-[11px] font-medium text-slate-600 truncate">Waktu Lunas</span>
                            <button type="button" @click="openStatInfo('ov_ttp')" class="w-5 h-5 rounded-full text-slate-400 hover:text-[#0f5bb5] hover:bg-sky-50 inline-flex items-center justify-center shrink-0 cursor-pointer transition" title="Lihat penjelasan">
                                <svg class="w-4 h-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><path d="M9.09 9a3 3 0 0 1 5.83 1c0 2-3 3-3 3"/><path d="M12 17h.01"/></svg>
                            </button>
                        </div>
                        <div class="text-2xl font-semibold font-mono text-slate-950 tracking-tight leading-none">
                            <span x-text="Math.round(Number(data.time_to_pay.avg_days))"></span><span class="text-xs font-sans font-normal text-slate-500 ml-1">hari</span>
                        </div>
                        <div class="text-[11px] text-slate-500">Rata-rata dari terbit tagihan</div>
                    </div>

                    <div class="p-4 flex flex-col justify-between gap-2">
                        <div class="flex items-center justify-between gap-2">
                            <span class="text-[11px] font-medium text-slate-600 truncate">Naik Paket</span>
                            <button type="button" @click="openStatInfo('ov_tito')" class="w-5 h-5 rounded-full text-slate-400 hover:text-[#0f5bb5] hover:bg-sky-50 inline-flex items-center justify-center shrink-0 cursor-pointer transition" title="Lihat penjelasan">
                                <svg class="w-4 h-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><path d="M9.09 9a3 3 0 0 1 5.83 1c0 2-3 3-3 3"/><path d="M12 17h.01"/></svg>
                            </button>
                        </div>
                        <div class="text-2xl font-semibold font-mono text-slate-950 tracking-tight leading-none">
                            <span x-text="fmtNum(data.package_tito.upgrade_count)"></span><span class="text-xs font-sans font-normal text-slate-500 ml-1">upgrade</span>
                        </div>
                        <div class="text-[11px] text-slate-500">Hanya <span class="font-mono text-slate-700" x-text="fmtNum(data.package_tito.downgrade_count)"></span> turun paket</div>
                    </div>

                    <div class="p-4 flex flex-col justify-between gap-2 col-span-2 lg:col-span-1">
                        <div class="flex items-center justify-between gap-2">
                            <span class="text-[11px] font-medium text-slate-600 truncate">Puncak Bayar</span>
                            <button type="button" @click="openStatInfo('ov_sched')" class="w-5 h-5 rounded-full text-slate-400 hover:text-[#0f5bb5] hover:bg-sky-50 inline-flex items-center justify-center shrink-0 cursor-pointer transition" title="Lihat penjelasan">
                                <svg class="w-4 h-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><path d="M9.09 9a3 3 0 0 1 5.83 1c0 2-3 3-3 3"/><path d="M12 17h.01"/></svg>
                            </button>
                        </div>
                        <div class="text-2xl font-semibold font-mono text-slate-950 tracking-tight leading-none" x-text="data.notification_schedule.top_bucket_pct + '%'"></div>
                        <div class="text-[11px] text-slate-500">Terkumpul di <span class="font-medium text-slate-700" x-text="data.notification_schedule.top_bucket_label"></span></div>
                    </div>
                </div>
            </div>

            <!-- Main Combo Chart + Interactive Operational Focus -->
            <div class="grid grid-cols-1 lg:grid-cols-12 gap-3.5">
                <div class="surface p-5 sm:p-6 lg:col-span-8 flex flex-col">
                    <div class="flex flex-col sm:flex-row sm:items-start sm:justify-between gap-2 pb-4 mb-4 border-b border-slate-100">
                        <div>
                            <h2 class="text-sm font-semibold text-slate-900">Tren Pelunasan Bulanan &amp; Rasio Tunggakan (%)</h2>
                            <p class="text-xs text-slate-500 mt-0.5">17 bulan terakhir &middot; Batang = tagihan lunas, Garis = % belum bayar</p>
                        </div>
                        <div class="flex items-center gap-4 text-[11px] font-medium text-slate-600 shrink-0">
                            <span class="inline-flex items-center gap-1.5">
                                <span class="w-2.5 h-2.5 rounded-xs bg-[#0f5bb5]"></span>Tagihan Lunas
                            </span>
                            <span class="inline-flex items-center gap-1.5">
                                <span class="w-3 h-0.5 bg-rose-600 inline-block"></span>% Belum Bayar
                            </span>
                        </div>
                    </div>
                    <div class="h-72 sm:h-80 w-full"><canvas id="chartMonthlyTrend"></canvas></div>
                    <div class="mt-4 p-3 rounded-lg bg-slate-50 border border-slate-200/80 text-xs text-slate-700 leading-relaxed">
                        <span class="font-semibold text-slate-900">Ringkasan Bisnis:</span> Tingkat pelunasan sangat sehat di <span class="font-mono font-semibold text-[#0f5bb5]">95%&ndash;98%</span> per bulan. Namun rasio tunggakan perlahan naik dari <span class="font-mono font-semibold">1,6%</span> (Agu 2025) menjadi <span class="font-mono font-semibold text-rose-700">4,8%</span> (Agu 2026), sehingga penagihan perlu diprioritaskan ke pelanggan berisiko tinggi.
                    </div>
                </div>

                <div class="surface p-5 sm:p-6 lg:col-span-4 flex flex-col">
                    <div class="pb-4 border-b border-slate-100">
                        <h2 class="text-sm font-semibold text-slate-900">5 Fokus Keputusan Operasional</h2>
                        <p class="text-xs text-slate-500 mt-0.5">Pilih topik untuk melihat detail &amp; rekomendasi aksi</p>
                    </div>
                    <div class="divide-y divide-slate-100 mt-1 flex-1 flex flex-col justify-between">
                        <button type="button" @click="switchTab('late')" class="w-full py-3 flex items-start justify-between gap-3 text-left group cursor-pointer">
                            <div class="flex items-start gap-3">
                                <span class="font-mono text-[11px] font-semibold text-slate-400 pt-0.5">01</span>
                                <div>
                                    <div class="text-xs font-semibold text-slate-900 group-hover:text-[#0f5bb5] transition-colors">Prioritas Penagihan &amp; Risiko Telat</div>
                                    <div class="text-[11px] text-slate-500 mt-0.5 leading-relaxed">Menentukan urutan pelanggan yang perlu dihubungi duluan (<span class="font-mono font-medium text-slate-700" x-text="data.late_payment.report_metrics.lift_table[0].lift"></span> lebih efektif).</div>
                                </div>
                            </div>
                            <span class="text-slate-300 group-hover:text-slate-700 transition-colors text-xs mt-0.5">&rarr;</span>
                        </button>

                        <button type="button" @click="switchTab('ttp')" class="w-full py-3 flex items-start justify-between gap-3 text-left group cursor-pointer">
                            <div class="flex items-start gap-3">
                                <span class="font-mono text-[11px] font-semibold text-slate-400 pt-0.5">02</span>
                                <div>
                                    <div class="text-xs font-semibold text-slate-900 group-hover:text-[#0f5bb5] transition-colors">Estimasi Arus Kas &amp; Waktu Lunas</div>
                                    <div class="text-[11px] text-slate-500 mt-0.5 leading-relaxed">Memperkirakan kapan uang masuk terbesar diterima setiap minggu dan per paket.</div>
                                </div>
                            </div>
                            <span class="text-slate-300 group-hover:text-slate-700 transition-colors text-xs mt-0.5">&rarr;</span>
                        </button>

                        <button type="button" @click="switchTab('tito')" class="w-full py-3 flex items-start justify-between gap-3 text-left group cursor-pointer">
                            <div class="flex items-start gap-3">
                                <span class="font-mono text-[11px] font-semibold text-slate-400 pt-0.5">03</span>
                                <div>
                                    <div class="text-xs font-semibold text-slate-900 group-hover:text-[#0f5bb5] transition-colors">Peluang Naik / Turun Paket</div>
                                    <div class="text-[11px] text-slate-500 mt-0.5 leading-relaxed">Menemukan segmen pelanggan paling potensial untuk promo upgrade bandwidth.</div>
                                </div>
                            </div>
                            <span class="text-slate-300 group-hover:text-slate-700 transition-colors text-xs mt-0.5">&rarr;</span>
                        </button>

                        <button type="button" @click="switchTab('churn')" class="w-full py-3 flex items-start justify-between gap-3 text-left group cursor-pointer">
                            <div class="flex items-start gap-3">
                                <span class="font-mono text-[11px] font-semibold text-slate-400 pt-0.5">04</span>
                                <div>
                                    <div class="text-xs font-semibold text-slate-900 group-hover:text-[#0f5bb5] transition-colors">Pencegahan Pelanggan Berhenti</div>
                                    <div class="text-[11px] text-slate-500 mt-0.5 leading-relaxed">87,6% tagihan tidak bayar adalah sinyal terakhir sebelum pelanggan memutus layanan.</div>
                                </div>
                            </div>
                            <span class="text-slate-300 group-hover:text-slate-700 transition-colors text-xs mt-0.5">&rarr;</span>
                        </button>

                        <button type="button" @click="switchTab('schedule')" class="w-full py-3 flex items-start justify-between gap-3 text-left group cursor-pointer">
                            <div class="flex items-start gap-3">
                                <span class="font-mono text-[11px] font-semibold text-slate-400 pt-0.5">05</span>
                                <div>
                                    <div class="text-xs font-semibold text-slate-900 group-hover:text-[#0f5bb5] transition-colors">Jadwal Pengingat WA Personal</div>
                                    <div class="text-[11px] text-slate-500 mt-0.5 leading-relaxed">Kirim pengingat H-1 sesuai tanggal gajian pelanggan, hemat biaya WA API &amp; bebas spam.</div>
                                </div>
                            </div>
                            <span class="text-slate-300 group-hover:text-slate-700 transition-colors text-xs mt-0.5">&rarr;</span>
                        </button>
                    </div>
                </div>
            </div>
        </section>

        <!-- =============================================================== -->
        <!-- TAB 1: RISIKO TELAT BAYAR & PRIORITAS PENAGIHAN                 -->
        <!-- =============================================================== -->
        <section x-show="activeTab === 'late'" x-cloak class="space-y-3.5">
            <div class="surface overflow-hidden">
                <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 divide-y sm:divide-y-0 sm:divide-x divide-slate-200">
                    <div class="p-4 sm:p-5">
                        <div class="flex items-center justify-between gap-1.5">
                            <span class="text-[11px] font-medium text-slate-500">Perlu Ditagih Segera</span>
                            <button type="button" @click="openStatInfo('late_top5')" class="w-5 h-5 rounded-full text-slate-400 hover:text-[#0f5bb5] hover:bg-sky-50 inline-flex items-center justify-center shrink-0 cursor-pointer transition" title="Lihat penjelasan"><svg class="w-4 h-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><path d="M9.09 9a3 3 0 0 1 5.83 1c0 2-3 3-3 3"/><path d="M12 17h.01"/></svg></button>
                        </div>
                        <div class="text-2xl font-semibold font-mono text-rose-700 mt-1.5">
                            <span x-text="fmtNum(data.late_payment.risk_category_distribution['Sangat Tinggi'])"></span>
                            <span class="text-xs font-sans font-normal text-slate-500">pelanggan</span>
                        </div>
                        <div class="text-[11px] text-slate-500 mt-1">Risiko Sangat Tinggi (10,2%) &middot; prioritas utama</div>
                    </div>
                    <div class="p-4 sm:p-5">
                        <div class="flex items-center justify-between gap-1.5">
                            <span class="text-[11px] font-medium text-slate-500">Perlu Dipantau</span>
                            <button type="button" @click="openStatInfo('late_top30')" class="w-5 h-5 rounded-full text-slate-400 hover:text-[#0f5bb5] hover:bg-sky-50 inline-flex items-center justify-center shrink-0 cursor-pointer transition" title="Lihat penjelasan"><svg class="w-4 h-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><path d="M9.09 9a3 3 0 0 1 5.83 1c0 2-3 3-3 3"/><path d="M12 17h.01"/></svg></button>
                        </div>
                        <div class="text-2xl font-semibold font-mono text-amber-600 mt-1.5">
                            <span x-text="fmtNum(data.late_payment.risk_category_distribution['Tinggi'])"></span>
                            <span class="text-xs font-sans font-normal text-slate-500">pelanggan</span>
                        </div>
                        <div class="text-[11px] text-slate-500 mt-1">Risiko Tinggi (15,0%) &middot; ingatkan lebih awal</div>
                    </div>
                    <div class="p-4 sm:p-5">
                        <div class="flex items-center justify-between gap-1.5">
                            <span class="text-[11px] font-medium text-slate-500">Sinyal Berhenti Berlangganan</span>
                            <button type="button" @click="openStatInfo('late_churn')" class="w-5 h-5 rounded-full text-slate-400 hover:text-[#0f5bb5] hover:bg-sky-50 inline-flex items-center justify-center shrink-0 cursor-pointer transition" title="Lihat penjelasan"><svg class="w-4 h-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><path d="M9.09 9a3 3 0 0 1 5.83 1c0 2-3 3-3 3"/><path d="M12 17h.01"/></svg></button>
                        </div>
                        <div class="text-2xl font-semibold font-mono text-slate-950 mt-1.5">87,6%</div>
                        <div class="text-[11px] text-slate-500 mt-1">Tagihan tidak bayar adalah tagihan terakhir sebelum berhenti</div>
                    </div>
                    <div class="p-4 sm:p-5 bg-slate-50/60">
                        <div class="flex items-center justify-between gap-1.5">
                            <span class="text-[11px] font-medium text-slate-500">Akurasi Analisis</span>
                            <button type="button" @click="openStatInfo('late_acc')" class="w-5 h-5 rounded-full text-slate-400 hover:text-[#0f5bb5] hover:bg-sky-50 inline-flex items-center justify-center shrink-0 cursor-pointer transition" title="Lihat penjelasan"><svg class="w-4 h-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><path d="M9.09 9a3 3 0 0 1 5.83 1c0 2-3 3-3 3"/><path d="M12 17h.01"/></svg></button>
                        </div>
                        <div class="text-2xl font-semibold font-mono text-emerald-700 mt-1.5" x-text="(data.late_payment.report_metrics.svm_final_roc_auc * 100).toFixed(1).replace('.', ',') + '%'"></div>
                        <div class="text-[11px] text-slate-500 mt-1">Skor ROC-AUC LightGBM &middot; 4,3&times; lebih tepat dari acak</div>
                    </div>
                </div>
            </div>

            <div class="grid grid-cols-1 lg:grid-cols-12 gap-3.5">
                <!-- Semi-Doughnut Risk Segmentation -->
                <div class="surface p-5 sm:p-6 lg:col-span-6 flex flex-col">
                    <div class="pb-3.5 mb-4 border-b border-slate-100">
                        <h2 class="text-sm font-semibold text-slate-900">Sebaran Tingkat Risiko Telat Bayar Pelanggan</h2>
                        <p class="text-xs text-slate-500 mt-0.5">Pengelompokan 1.465 pelanggan berdasarkan riwayat ketepatan bayar agar tim Finance langsung tahu siapa yang perlu diprioritaskan.</p>
                    </div>
                    <div class="relative h-56 flex items-center justify-center">
                        <canvas id="chartLiftCurve"></canvas>
                        <div class="absolute bottom-3 inset-x-0 text-center pointer-events-none">
                            <div class="text-2xl font-bold font-mono text-[#0b2240]" x-text="fmtNum(data.late_payment.risk_category_distribution['Sangat Tinggi'] + data.late_payment.risk_category_distribution['Tinggi'])"></div>
                            <div class="text-[11px] font-medium text-slate-500">Pelanggan Perlu Perhatian (25,3%)</div>
                        </div>
                    </div>
                    <div class="grid grid-cols-2 gap-2.5 mt-4">
                        <div class="rounded-lg border border-rose-200/80 bg-rose-50/60 px-3 py-2 flex items-center justify-between">
                            <span class="inline-flex items-center gap-1.5 text-xs font-medium text-rose-900"><span class="w-2.5 h-2.5 rounded-full bg-rose-600"></span>Sangat Tinggi</span>
                            <span class="font-mono text-xs font-bold text-rose-700">150 <span class="font-normal text-rose-600/80">(10,2%)</span></span>
                        </div>
                        <div class="rounded-lg border border-amber-200/80 bg-amber-50/60 px-3 py-2 flex items-center justify-between">
                            <span class="inline-flex items-center gap-1.5 text-xs font-medium text-amber-900"><span class="w-2.5 h-2.5 rounded-full bg-amber-500"></span>Tinggi</span>
                            <span class="font-mono text-xs font-bold text-amber-700">220 <span class="font-normal text-amber-600/80">(15,0%)</span></span>
                        </div>
                        <div class="rounded-lg border border-sky-200/80 bg-sky-50/60 px-3 py-2 flex items-center justify-between">
                            <span class="inline-flex items-center gap-1.5 text-xs font-medium text-sky-900"><span class="w-2.5 h-2.5 rounded-full bg-[#0f5bb5]"></span>Sedang</span>
                            <span class="font-mono text-xs font-bold text-[#0f5bb5]">424 <span class="font-normal text-sky-700/80">(28,9%)</span></span>
                        </div>
                        <div class="rounded-lg border border-emerald-200/80 bg-emerald-50/60 px-3 py-2 flex items-center justify-between">
                            <span class="inline-flex items-center gap-1.5 text-xs font-medium text-emerald-900"><span class="w-2.5 h-2.5 rounded-full bg-emerald-600"></span>Rendah (Aman)</span>
                            <span class="font-mono text-xs font-bold text-emerald-700">671 <span class="font-normal text-emerald-600/80">(45,8%)</span></span>
                        </div>
                    </div>
                    <div class="mt-3 text-[11px] text-slate-600 bg-slate-50 border border-slate-200/80 rounded-lg p-2.5 leading-relaxed">
                        <span class="font-semibold text-slate-900">Intinya:</span> Hampir separuh pelanggan (<span class="font-mono font-semibold text-emerald-700">671 orang / 45,8%</span>) rutin bayar aman. Tim Finance cukup memusatkan tenaga ke kelompok <span class="font-semibold text-rose-700">Sangat Tinggi</span> &amp; <span class="font-semibold text-amber-700">Tinggi</span>.
                    </div>
                </div>

                <!-- Action Plan by Risk Level -->
                <div class="surface p-5 sm:p-6 lg:col-span-6 flex flex-col">
                    <div class="pb-3.5 mb-4 border-b border-slate-100">
                        <h2 class="text-sm font-semibold text-slate-900">Rencana Aksi Penagihan Tim Finance</h2>
                        <p class="text-xs text-slate-500 mt-0.5">Tindakan yang disarankan untuk setiap kelompok risiko agar tenaga tim lebih efisien.</p>
                    </div>
                    <div class="space-y-2.5 flex-1">
                        <div class="rounded-xl border border-rose-200/80 bg-rose-50/30 p-3">
                            <div class="flex items-center justify-between gap-2">
                                <span class="text-xs font-bold text-rose-800">1. Risiko Sangat Tinggi &middot; 150 pelanggan</span>
                                <span class="font-mono text-[10.5px] font-semibold px-2 py-0.5 rounded-full bg-rose-100 text-rose-700">Prioritas #1</span>
                            </div>
                            <p class="text-[11.5px] text-slate-600 mt-1 leading-snug">Hubungi langsung via WA/telepon setiap awal minggu. Fokus ke kelompok ini saja sudah mencegah <strong class="text-slate-900">~28%</strong> potensi tunggakan (<span class="font-mono">2,8&times;</span> lebih efektif dari acak).</p>
                        </div>

                        <div class="rounded-xl border border-amber-200/80 bg-amber-50/30 p-3">
                            <div class="flex items-center justify-between gap-2">
                                <span class="text-xs font-bold text-amber-800">2. Risiko Tinggi &middot; 220 pelanggan</span>
                                <span class="font-mono text-[10.5px] font-semibold px-2 py-0.5 rounded-full bg-amber-100 text-amber-800">Prioritas #2</span>
                            </div>
                            <p class="text-[11.5px] text-slate-600 mt-1 leading-snug">Kirim pengingat personal H-3 sebelum jatuh tempo &amp; pantau jelang isolir tanggal 25. Gabungan 370 pelanggan teratas mencegah <strong class="text-slate-900">&gt;50%</strong> tunggakan.</p>
                        </div>

                        <div class="rounded-xl border border-sky-200/80 bg-sky-50/30 p-3">
                            <div class="flex items-center justify-between gap-2">
                                <span class="text-xs font-bold text-[#0f5bb5]">3. Risiko Sedang &middot; 424 pelanggan</span>
                                <span class="font-mono text-[10.5px] font-semibold px-2 py-0.5 rounded-full bg-sky-100 text-[#0f5bb5]">Otomatis</span>
                            </div>
                            <p class="text-[11.5px] text-slate-600 mt-1 leading-snug">Cukup kirim pengingat WA otomatis di H-1 tanggal kebiasaan bayar masing-masing pelanggan, tanpa perlu telepon manual.</p>
                        </div>

                        <div class="rounded-xl border border-emerald-200/80 bg-emerald-50/30 p-3">
                            <div class="flex items-center justify-between gap-2">
                                <span class="text-xs font-bold text-emerald-800">4. Risiko Rendah (Aman) &middot; 671 pelanggan</span>
                                <span class="font-mono text-[10.5px] font-semibold px-2 py-0.5 rounded-full bg-emerald-100 text-emerald-800">Aman</span>
                            </div>
                            <p class="text-[11.5px] text-slate-600 mt-1 leading-snug">Tidak perlu penagihan manual &mdash; cukup kirim invoice bulanan rutin agar hemat tenaga tim dan biaya WA API.</p>
                        </div>
                    </div>
                    <div class="mt-4 pt-3 border-t border-slate-100">
                        <button type="button" @click="custFilter = 'late'; switchTab('customers')"
                                class="w-full py-2 px-3 rounded-lg bg-[#0b2240] hover:bg-[#0f5bb5] text-white text-xs font-semibold transition cursor-pointer">
                            Buka Daftar 150 Pelanggan Prioritas Tagih &rarr;
                        </button>
                    </div>
                </div>
            </div>
        </section>

        <!-- =============================================================== -->
        <!-- TAB 2: ESTIMASI WAKTU PELUNASAN                                 -->
        <!-- =============================================================== -->
        <section x-show="activeTab === 'ttp'" x-cloak class="space-y-3.5">
            <div class="surface overflow-hidden">
                <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 divide-y sm:divide-y-0 sm:divide-x divide-slate-200">
                    <div class="p-4 sm:p-5">
                        <div class="flex items-center justify-between gap-1.5">
                            <span class="text-[11px] font-medium text-slate-500">Rata-rata Lama Pelunasan</span>
                            <button type="button" @click="openStatInfo('ttp_avg')" class="w-5 h-5 rounded-full text-slate-400 hover:text-[#0f5bb5] hover:bg-sky-50 inline-flex items-center justify-center shrink-0 cursor-pointer transition" title="Lihat penjelasan"><svg class="w-4 h-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><path d="M9.09 9a3 3 0 0 1 5.83 1c0 2-3 3-3 3"/><path d="M12 17h.01"/></svg></button>
                        </div>
                        <div class="text-2xl font-semibold font-mono text-slate-950 mt-1.5">
                            <span x-text="Math.round(Number(data.time_to_pay.avg_days))"></span>
                            <span class="text-xs font-sans font-normal text-slate-500">hari</span>
                        </div>
                        <div class="text-[11px] text-slate-500 mt-1">Nilai tengah (median): <span class="font-mono text-slate-700" x-text="Math.round(Number(data.time_to_pay.median_days))"></span> hari</div>
                    </div>
                    <div class="p-4 sm:p-5">
                        <div class="flex items-center justify-between gap-1.5">
                            <span class="text-[11px] font-medium text-slate-500">Puncak Uang Masuk (<span x-text="data.time_to_pay.peak_bucket_label"></span>)</span>
                            <button type="button" @click="openStatInfo('ttp_peak')" class="w-5 h-5 rounded-full text-slate-400 hover:text-[#0f5bb5] hover:bg-sky-50 inline-flex items-center justify-center shrink-0 cursor-pointer transition" title="Lihat penjelasan"><svg class="w-4 h-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><path d="M9.09 9a3 3 0 0 1 5.83 1c0 2-3 3-3 3"/><path d="M12 17h.01"/></svg></button>
                        </div>
                        <div class="text-2xl font-semibold font-mono text-[#0f5bb5] mt-1.5" x-text="data.time_to_pay.peak_bucket_pct + '%'"></div>
                        <div class="text-[11px] text-slate-500 mt-1">Mayoritas pelunasan menjelang jatuh tempo</div>
                    </div>
                    <div class="p-4 sm:p-5">
                        <div class="flex items-center justify-between gap-1.5">
                            <span class="text-[11px] font-medium text-slate-500">Paket Tercepat Lunas</span>
                            <button type="button" @click="openStatInfo('ttp_fastest')" class="w-5 h-5 rounded-full text-slate-400 hover:text-[#0f5bb5] hover:bg-sky-50 inline-flex items-center justify-center shrink-0 cursor-pointer transition" title="Lihat penjelasan"><svg class="w-4 h-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><path d="M9.09 9a3 3 0 0 1 5.83 1c0 2-3 3-3 3"/><path d="M12 17h.01"/></svg></button>
                        </div>
                        <div class="text-2xl font-semibold font-mono text-slate-950 mt-1.5" x-text="data.time_to_pay.fastest_bw"></div>
                        <div class="text-[11px] text-slate-500 mt-1">Rata-rata <span class="font-mono text-slate-700" x-text="data.time_to_pay.fastest_bw_days"></span> hari (paling cepat bayar)</div>
                    </div>
                    <div class="p-4 sm:p-5 bg-slate-50/60">
                        <div class="flex items-center justify-between gap-1.5">
                            <span class="text-[11px] font-medium text-slate-500">Akurasi Analisis</span>
                            <button type="button" @click="openStatInfo('ttp_acc')" class="w-5 h-5 rounded-full text-slate-400 hover:text-[#0f5bb5] hover:bg-sky-50 inline-flex items-center justify-center shrink-0 cursor-pointer transition" title="Lihat penjelasan"><svg class="w-4 h-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><path d="M9.09 9a3 3 0 0 1 5.83 1c0 2-3 3-3 3"/><path d="M12 17h.01"/></svg></button>
                        </div>
                        <div class="text-2xl font-semibold font-mono text-emerald-700 mt-1.5" x-text="(data.time_to_pay.r2 * 100).toFixed(1).replace('.', ',') + '%'"></div>
                        <div class="text-[11px] text-slate-500 mt-1">Ketepatan estimasi (R&sup2;) &middot; selisih &plusmn;<span class="font-mono text-slate-700" x-text="Number(data.time_to_pay.mae_days).toFixed(1).replace('.', ',')"></span> hr</div>
                    </div>
                </div>
            </div>

            <div class="grid grid-cols-1 lg:grid-cols-2 gap-3.5">
                <div class="surface p-5 sm:p-6 flex flex-col">
                    <div class="pb-3.5 mb-4 border-b border-slate-100">
                        <h2 class="text-sm font-semibold text-slate-900">Sebaran Durasi Pelunasan Tagihan</h2>
                        <p class="text-xs text-slate-500 mt-0.5">Jumlah tagihan berdasarkan berapa hari pelanggan melunasi sejak tagihan terbit.</p>
                    </div>
                    <div class="h-72"><canvas id="chartTtpDist"></canvas></div>
                    <div class="mt-3 text-[11px] text-slate-600 bg-slate-50 border border-slate-200/80 rounded-lg p-2.5">
                        <span class="font-semibold text-slate-900">Implikasi Arus Kas:</span> Berdasarkan tanggal pelunasan aktual, <span class="font-mono font-semibold text-[#0f5bb5]">74,8%</span> pembayaran masuk mulai hari ke-15 ke atas (terbesar di rentang <span class="font-semibold" x-text="data.time_to_pay.peak_bucket_label"></span> sebesar <span class="font-mono font-semibold" x-text="data.time_to_pay.peak_bucket_pct + '%'"></span>).
                    </div>
                </div>

                <div class="surface p-5 sm:p-6 flex flex-col">
                    <div class="pb-3.5 mb-4 border-b border-slate-100 flex items-start justify-between gap-2">
                        <div>
                            <h2 class="text-sm font-semibold text-slate-900">Perbandingan Lama Pelunasan per Paket</h2>
                            <p class="text-xs text-slate-500 mt-0.5">Rata-rata hari lunas tiap paket dibandingkan garis rata-rata keseluruhan (<span class="font-mono font-medium text-slate-700" x-text="Math.round(Number(data.time_to_pay.avg_days)) + ' hr'"></span>).</p>
                        </div>
                    </div>
                    <div class="h-72"><canvas id="chartTtpBw"></canvas></div>
                    <div class="mt-3 text-[11px] text-slate-600 bg-slate-50 border border-slate-200/80 rounded-lg p-2.5">
                        <span class="font-semibold text-slate-900">Temuan Utama:</span> Paket <span class="font-semibold">10 Mbps</span> paling cepat melunasi (<span class="font-mono font-semibold text-emerald-700">17,1 hari</span>, lebih cepat 1 hari dari rata-rata), sedangkan paket <span class="font-semibold">30&ndash;35 Mbps</span> paling lambat (<span class="font-mono font-semibold text-rose-700">19,0&ndash;20,1 hari</span>).
                    </div>
                </div>
            </div>
        </section>

        <!-- =============================================================== -->
        <!-- TAB 3: PERUBAHAN PAKET (NAIK / TURUN PAKET)                     -->
        <!-- =============================================================== -->
        <section x-show="activeTab === 'tito'" x-cloak class="space-y-3.5">
            <div class="surface overflow-hidden">
                <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 divide-y sm:divide-y-0 sm:divide-x divide-slate-200">
                    <div class="p-4 sm:p-5">
                        <div class="flex items-center justify-between gap-1.5">
                            <span class="text-[11px] font-medium text-slate-500">Naik Paket (Upgrade)</span>
                            <button type="button" @click="openStatInfo('tito_up')" class="w-5 h-5 rounded-full text-slate-400 hover:text-[#0f5bb5] hover:bg-sky-50 inline-flex items-center justify-center shrink-0 cursor-pointer transition" title="Lihat penjelasan"><svg class="w-4 h-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><path d="M9.09 9a3 3 0 0 1 5.83 1c0 2-3 3-3 3"/><path d="M12 17h.01"/></svg></button>
                        </div>
                        <div class="text-2xl font-semibold font-mono text-[#0f5bb5] mt-1.5" x-text="fmtNum(data.package_tito.upgrade_count)"></div>
                        <div class="text-[11px] text-slate-500 mt-1">92,1% dari seluruh perubahan paket</div>
                    </div>
                    <div class="p-4 sm:p-5">
                        <div class="flex items-center justify-between gap-1.5">
                            <span class="text-[11px] font-medium text-slate-500">Turun Paket (Downgrade)</span>
                            <button type="button" @click="openStatInfo('tito_down')" class="w-5 h-5 rounded-full text-slate-400 hover:text-[#0f5bb5] hover:bg-sky-50 inline-flex items-center justify-center shrink-0 cursor-pointer transition" title="Lihat penjelasan"><svg class="w-4 h-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><path d="M9.09 9a3 3 0 0 1 5.83 1c0 2-3 3-3 3"/><path d="M12 17h.01"/></svg></button>
                        </div>
                        <div class="text-2xl font-semibold font-mono text-amber-700 mt-1.5" x-text="fmtNum(data.package_tito.downgrade_count)"></div>
                        <div class="text-[11px] text-slate-500 mt-1">Hanya 7,9% dari perubahan paket</div>
                    </div>
                    <div class="p-4 sm:p-5">
                        <div class="flex items-center justify-between gap-1.5">
                            <span class="text-[11px] font-medium text-slate-500">Jalur Upgrade Terlaris</span>
                            <button type="button" @click="openStatInfo('tito_top')" class="w-5 h-5 rounded-full text-slate-400 hover:text-[#0f5bb5] hover:bg-sky-50 inline-flex items-center justify-center shrink-0 cursor-pointer transition" title="Lihat penjelasan"><svg class="w-4 h-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><path d="M9.09 9a3 3 0 0 1 5.83 1c0 2-3 3-3 3"/><path d="M12 17h.01"/></svg></button>
                        </div>
                        <div class="text-2xl font-semibold font-mono text-slate-950 mt-1.5">15 &rarr; 20 Mbps</div>
                        <div class="text-[11px] text-slate-500 mt-1">405 kejadian &middot; target utama promo Sales</div>
                    </div>
                    <div class="p-4 sm:p-5 bg-slate-50/60">
                        <div class="flex items-center justify-between gap-1.5">
                            <span class="text-[11px] font-medium text-slate-500">Akurasi Analisis</span>
                            <button type="button" @click="openStatInfo('tito_acc')" class="w-5 h-5 rounded-full text-slate-400 hover:text-[#0f5bb5] hover:bg-sky-50 inline-flex items-center justify-center shrink-0 cursor-pointer transition" title="Lihat penjelasan"><svg class="w-4 h-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><path d="M9.09 9a3 3 0 0 1 5.83 1c0 2-3 3-3 3"/><path d="M12 17h.01"/></svg></button>
                        </div>
                        <div class="text-2xl font-semibold font-mono text-emerald-700 mt-1.5" x-text="(data.package_tito.accuracy * 100).toFixed(1).replace('.', ',') + '%'"></div>
                        <div class="text-[11px] text-slate-500 mt-1">Akurasi prediksi paket &middot; Macro-F1 <span class="font-mono text-slate-700" x-text="(data.package_tito.macro_f1 * 100).toFixed(1).replace('.', ',') + '%'"></span></div>
                    </div>
                </div>
            </div>

            <div class="grid grid-cols-1 lg:grid-cols-12 gap-3.5">
                <div class="surface p-5 sm:p-6 lg:col-span-5 flex flex-col">
                    <div class="pb-3.5 mb-4 border-b border-slate-100">
                        <h2 class="text-sm font-semibold text-slate-900">Komposisi Pelanggan yang Ganti Paket</h2>
                        <p class="text-xs text-slate-500 mt-0.5">Perbandingan naik paket vs turun paket (total 1.105 kejadian).</p>
                    </div>
                    <div class="h-64 flex items-center justify-center"><canvas id="chartTitoRatio"></canvas></div>
                    <div class="mt-3 text-[11px] text-slate-600 bg-slate-50 border border-slate-200/80 rounded-lg p-2.5">
                        <span class="font-semibold text-slate-900">Peluang Bisnis:</span> Minat naik kecepatan <span class="font-semibold text-[#0f5bb5]">11,7&times; lebih tinggi</span> daripada turun paket.
                    </div>
                </div>

                <div class="surface p-5 sm:p-6 lg:col-span-7 flex flex-col">
                    <div class="pb-3.5 mb-4 border-b border-slate-100">
                        <h2 class="text-sm font-semibold text-slate-900">Jalur Perpindahan Paket Terbanyak</h2>
                        <p class="text-xs text-slate-500 mt-0.5">Arahkan kursor ke tiap jalur untuk melihat indikasi alasan perpindahan paket.</p>
                    </div>
                    <div class="h-64"><canvas id="chartTitoPaths"></canvas></div>
                    <div class="mt-3 text-[11px] text-slate-600 bg-slate-50 border border-slate-200/80 rounded-lg p-2.5">
                        <span class="font-semibold text-slate-900">Rekomendasi Sales:</span> Fokuskan penawaran promo upgrade ke pelanggan <span class="font-semibold">15 Mbps &rarr; 20 Mbps</span> (405x) dan <span class="font-semibold">10 Mbps &rarr; 15 Mbps</span> (282x).
                    </div>
                </div>
            </div>
        </section>

        <!-- =============================================================== -->
        <!-- TAB 4: RETENSI & PENCEGAHAN BERHENTI BERLANGGANAN               -->
        <!-- =============================================================== -->
        <section x-show="activeTab === 'churn'" x-cloak class="space-y-3.5">
            <div class="surface overflow-hidden">
                <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 divide-y sm:divide-y-0 sm:divide-x divide-slate-200">
                    <div class="p-4 sm:p-5">
                        <div class="flex items-center justify-between gap-1.5">
                            <span class="text-[11px] font-medium text-slate-500">Pelanggan Tetap Aktif</span>
                            <button type="button" @click="openStatInfo('churn_retained')" class="w-5 h-5 rounded-full text-slate-400 hover:text-[#0f5bb5] hover:bg-sky-50 inline-flex items-center justify-center shrink-0 cursor-pointer transition" title="Lihat penjelasan"><svg class="w-4 h-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><path d="M9.09 9a3 3 0 0 1 5.83 1c0 2-3 3-3 3"/><path d="M12 17h.01"/></svg></button>
                        </div>
                        <div class="text-2xl font-semibold font-mono text-[#0f5bb5] mt-1.5" x-text="fmtNum(data.churn.retained_count)"></div>
                        <div class="text-[11px] text-slate-500 mt-1">39,1% dari total pelanggan historis</div>
                    </div>
                    <div class="p-4 sm:p-5">
                        <div class="flex items-center justify-between gap-1.5">
                            <span class="text-[11px] font-medium text-slate-500">Pelanggan Berhenti</span>
                            <button type="button" @click="openStatInfo('churn_lost')" class="w-5 h-5 rounded-full text-slate-400 hover:text-[#0f5bb5] hover:bg-sky-50 inline-flex items-center justify-center shrink-0 cursor-pointer transition" title="Lihat penjelasan"><svg class="w-4 h-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><path d="M9.09 9a3 3 0 0 1 5.83 1c0 2-3 3-3 3"/><path d="M12 17h.01"/></svg></button>
                        </div>
                        <div class="text-2xl font-semibold font-mono text-rose-700 mt-1.5" x-text="fmtNum(data.churn.churn_count)"></div>
                        <div class="text-[11px] text-slate-500 mt-1">60,9% kumulatif sepanjang riwayat data</div>
                    </div>
                    <div class="p-4 sm:p-5">
                        <div class="flex items-center justify-between gap-1.5">
                            <span class="text-[11px] font-medium text-slate-500">Pemicu Utama Berhenti</span>
                            <button type="button" @click="openStatInfo('churn_driver')" class="w-5 h-5 rounded-full text-slate-400 hover:text-[#0f5bb5] hover:bg-sky-50 inline-flex items-center justify-center shrink-0 cursor-pointer transition" title="Lihat penjelasan"><svg class="w-4 h-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><path d="M9.09 9a3 3 0 0 1 5.83 1c0 2-3 3-3 3"/><path d="M12 17h.01"/></svg></button>
                        </div>
                        <div class="text-lg font-semibold text-slate-950 mt-2 leading-tight">Kedisiplinan Bayar</div>
                        <div class="text-[11px] text-slate-500 mt-1">Berpengaruh <span class="font-mono font-semibold text-slate-700">45,9%</span> terhadap risiko berhenti</div>
                    </div>
                    <div class="p-4 sm:p-5 bg-slate-50/60">
                        <div class="flex items-center justify-between gap-1.5">
                            <span class="text-[11px] font-medium text-slate-500">Akurasi Analisis</span>
                            <button type="button" @click="openStatInfo('churn_acc')" class="w-5 h-5 rounded-full text-slate-400 hover:text-[#0f5bb5] hover:bg-sky-50 inline-flex items-center justify-center shrink-0 cursor-pointer transition" title="Lihat penjelasan"><svg class="w-4 h-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><path d="M9.09 9a3 3 0 0 1 5.83 1c0 2-3 3-3 3"/><path d="M12 17h.01"/></svg></button>
                        </div>
                        <div class="text-2xl font-semibold font-mono text-emerald-700 mt-1.5" x-text="(data.churn.roc_auc * 100).toFixed(1).replace('.', ',') + '%'"></div>
                        <div class="text-[11px] text-slate-500 mt-1">Daya deteksi (ROC-AUC) &middot; F1 <span class="font-mono text-slate-700" x-text="(data.churn.f1 * 100).toFixed(1).replace('.', ',') + '%'"></span></div>
                    </div>
                </div>
            </div>

            <div class="grid grid-cols-1 lg:grid-cols-12 gap-3.5">
                <div class="surface p-5 sm:p-6 lg:col-span-4 flex flex-col">
                    <div class="pb-3.5 mb-4 border-b border-slate-100">
                        <h2 class="text-sm font-semibold text-slate-900">Proporsi Aktif vs Berhenti</h2>
                        <p class="text-xs text-slate-500 mt-0.5">Dari 1.445 pelanggan dengan riwayat lengkap.</p>
                    </div>
                    <div class="h-64 flex items-center justify-center"><canvas id="chartChurnRatio"></canvas></div>
                </div>

                <div class="surface p-5 sm:p-6 lg:col-span-8 flex flex-col">
                    <div class="pb-3.5 mb-4 border-b border-slate-100">
                        <h2 class="text-sm font-semibold text-slate-900">Faktor Paling Memengaruhi Pelanggan Berhenti (%)</h2>
                        <p class="text-xs text-slate-500 mt-0.5">Urutan indikator operasional terkuat yang memberi sinyal sebelum pelanggan memutus layanan.</p>
                    </div>
                    <div class="space-y-3.5 flex-1 flex flex-col justify-center">
                        <template x-for="(item, idx) in data.churn.feature_importance" :key="item.feature">
                            <div class="space-y-1.5">
                                <div class="flex items-center justify-between gap-2 text-xs">
                                    <div class="flex items-center gap-2 min-w-0">
                                        <span class="font-mono text-[10px] font-semibold px-1.5 py-0.5 rounded shrink-0"
                                              :class="idx === 0 ? 'bg-[#0b2240] text-white' : (idx === 1 ? 'bg-sky-100 text-[#0f5bb5]' : 'bg-slate-100 text-slate-600')"
                                              x-text="'#' + (idx + 1)"></span>
                                        <span class="font-medium text-slate-800 truncate" x-text="featureLabelId(item.feature)"></span>
                                    </div>
                                    <span class="font-mono font-semibold shrink-0"
                                          :class="idx === 0 ? 'text-[#0b2240]' : (idx === 1 ? 'text-[#0f5bb5]' : 'text-slate-700')"
                                          x-text="(item.importance * 100).toFixed(1) + '%'"></span>
                                </div>
                                <div class="h-2.5 w-full rounded-full bg-slate-100 overflow-hidden">
                                    <div class="h-full rounded-full transition-all duration-500"
                                         :class="idx === 0 ? 'bg-[#0b2240]' : (idx === 1 ? 'bg-[#0f5bb5]' : (idx === 2 ? 'bg-[#45bfd0]' : 'bg-slate-400'))"
                                         :style="'width: ' + Math.min(100, Math.round(item.importance * 100 / 0.55)) + '%'"></div>
                                </div>
                            </div>
                        </template>
                    </div>
                    <div class="mt-4 text-[11px] text-slate-600 bg-slate-50 border border-slate-200/80 rounded-lg p-2.5 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-2">
                        <div>
                            <span class="font-semibold text-slate-900">Aksi CS &amp; Finance:</span> Penurunan <span class="font-semibold">kedisiplinan bayar</span> &amp; <span class="font-semibold">tagihan terbit ulang</span> adalah tanda terkuat pelanggan akan berhenti.
                        </div>
                        <button type="button" @click="custFilter = 'churn'; switchTab('customers')"
                                class="px-3 py-1.5 rounded-md bg-rose-700 hover:bg-rose-800 text-white font-semibold shrink-0 cursor-pointer transition">
                            Lihat Daftar Rawan &rarr;
                        </button>
                    </div>
                </div>
            </div>
        </section>

        <!-- =============================================================== -->
        <!-- TAB 5: JADWAL PENGINGAT WHATSAPP OPTIMAL                        -->
        <!-- =============================================================== -->
        <section x-show="activeTab === 'schedule'" x-cloak class="space-y-3.5">
            <div class="surface overflow-hidden">
                <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 divide-y sm:divide-y-0 sm:divide-x divide-slate-200">
                    <div class="p-4 sm:p-5">
                        <div class="flex items-center justify-between gap-1.5">
                            <span class="text-[11px] font-medium text-slate-500">Puncak Pelunasan Bulanan</span>
                            <button type="button" @click="openStatInfo('sched_payday')" class="w-5 h-5 rounded-full text-slate-400 hover:text-[#0f5bb5] hover:bg-sky-50 inline-flex items-center justify-center shrink-0 cursor-pointer transition" title="Lihat penjelasan"><svg class="w-4 h-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><path d="M9.09 9a3 3 0 0 1 5.83 1c0 2-3 3-3 3"/><path d="M12 17h.01"/></svg></button>
                        </div>
                        <div class="text-2xl font-semibold font-mono text-[#0f5bb5] mt-1.5" x-text="data.notification_schedule.top_bucket_pct + '%'"></div>
                        <div class="text-[11px] text-slate-500 mt-1">Terkonsentrasi di <span class="font-medium text-slate-700" x-text="data.notification_schedule.top_bucket_label"></span> (jelang jatuh tempo)</div>
                    </div>
                    <div class="p-4 sm:p-5">
                        <div class="flex items-center justify-between gap-1.5">
                            <span class="text-[11px] font-medium text-slate-500">Periode Paling Sepi Bayar</span>
                            <button type="button" @click="openStatInfo('sched_low')" class="w-5 h-5 rounded-full text-slate-400 hover:text-[#0f5bb5] hover:bg-sky-50 inline-flex items-center justify-center shrink-0 cursor-pointer transition" title="Lihat penjelasan"><svg class="w-4 h-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><path d="M9.09 9a3 3 0 0 1 5.83 1c0 2-3 3-3 3"/><path d="M12 17h.01"/></svg></button>
                        </div>
                        <div class="text-2xl font-semibold font-mono text-slate-950 mt-1.5" x-text="data.notification_schedule.low_bucket_label"></div>
                        <div class="text-[11px] text-slate-500 mt-1">Hanya <span class="font-mono text-slate-700" x-text="data.notification_schedule.low_bucket_pct + '%'"></span> pelunasan &mdash; hindari blast massal</div>
                    </div>
                    <div class="p-4 sm:p-5">
                        <div class="flex items-center justify-between gap-1.5">
                            <span class="text-[11px] font-medium text-slate-500">Strategi Disarankan</span>
                            <button type="button" @click="openStatInfo('sched_strategy')" class="w-5 h-5 rounded-full text-slate-400 hover:text-[#0f5bb5] hover:bg-sky-50 inline-flex items-center justify-center shrink-0 cursor-pointer transition" title="Lihat penjelasan"><svg class="w-4 h-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><path d="M9.09 9a3 3 0 0 1 5.83 1c0 2-3 3-3 3"/><path d="M12 17h.01"/></svg></button>
                        </div>
                        <div class="text-sm font-semibold text-slate-900 mt-2">Kirim WA Personal di H-1</div>
                        <div class="text-[11px] text-slate-500 mt-1">Hemat biaya WA API &amp; cegah pelanggan merasa dispam</div>
                    </div>
                    <div class="p-4 sm:p-5 bg-slate-50/60">
                        <div class="flex items-center justify-between gap-1.5">
                            <span class="text-[11px] font-medium text-slate-500">Akurasi Analisis</span>
                            <button type="button" @click="openStatInfo('sched_acc')" class="w-5 h-5 rounded-full text-slate-400 hover:text-[#0f5bb5] hover:bg-sky-50 inline-flex items-center justify-center shrink-0 cursor-pointer transition" title="Lihat penjelasan"><svg class="w-4 h-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><path d="M9.09 9a3 3 0 0 1 5.83 1c0 2-3 3-3 3"/><path d="M12 17h.01"/></svg></button>
                        </div>
                        <div class="text-2xl font-semibold font-mono text-emerald-700 mt-1.5" x-text="Number(data.notification_schedule.within_3days_pct).toFixed(1).replace('.', ',') + '%'"></div>
                        <div class="text-[11px] text-slate-500 mt-1">Tepat dalam &plusmn;3 hari &middot; selisih &plusmn;<span class="font-mono text-slate-700" x-text="Number(data.notification_schedule.mae_days).toFixed(1).replace('.', ',')"></span> hr</div>
                    </div>
                </div>
            </div>

            <div class="surface p-5 sm:p-6">
                <div class="flex flex-col sm:flex-row sm:items-start sm:justify-between gap-2 pb-3.5 mb-4 border-b border-slate-100">
                    <div>
                        <h2 class="text-sm font-semibold text-slate-900">Pola Tanggal Kebiasaan Bayar Pelanggan dalam Sebulan</h2>
                        <p class="text-xs text-slate-500 mt-0.5">Warna biru menandai periode puncak gajian; arahkan kursor ke batang untuk melihat porsi kontribusi.</p>
                    </div>
                    <div class="flex items-center gap-4 text-[11px] font-medium text-slate-600 shrink-0">
                        <span class="inline-flex items-center gap-1.5">
                            <span class="w-2.5 h-2.5 rounded-xs bg-[#0f5bb5]"></span>Periode Gajian (Puncak)
                        </span>
                        <span class="inline-flex items-center gap-1.5">
                            <span class="w-2.5 h-2.5 rounded-xs bg-slate-400"></span>Periode Reguler
                        </span>
                    </div>
                </div>
                <div class="h-72"><canvas id="chartScheduleBuckets"></canvas></div>
                <div class="mt-4 p-3 rounded-lg bg-slate-50 border border-slate-200/80 text-xs text-slate-700 leading-relaxed">
                    <span class="font-semibold text-slate-900">Rekomendasi Penjadwalan:</span> Kirim pengingat WhatsApp personal <strong>1 hari sebelum tanggal kebiasaan bayar masing-masing pelanggan</strong> (ketepatan jadwal <span class="font-mono font-semibold text-[#0f5bb5]" x-text="data.notification_schedule.within_3days_pct + '%'"></span>) agar respons bayar tinggi tanpa mengganggu pelanggan.
                </div>
            </div>
        </section>

        <!-- =============================================================== -->
        <!-- TAB 6: DAFTAR PRIORITAS & REKOMENDASI AKSI PER PELANGGAN        -->
        <!-- =============================================================== -->
        <section x-show="activeTab === 'customers'" x-cloak class="space-y-3.5">
            <div class="surface overflow-hidden">
                <div class="p-4 sm:p-5 border-b border-slate-200 space-y-3">
                    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
                        <div>
                            <h2 class="text-sm font-semibold text-slate-900">Daftar Prioritas &amp; Rekomendasi Aksi per Pelanggan</h2>
                            <p class="text-xs text-slate-500 mt-0.5">
                                Menampilkan <span class="font-mono font-medium text-slate-700" x-text="filteredCustomers.length"></span> dari <span class="font-mono font-medium text-slate-700" x-text="fmtNum(data.customers.length)"></span> seluruh pelanggan terdaftar
                            </p>
                        </div>
                        <div class="relative w-full sm:w-72">
                            <svg class="w-4 h-4 text-slate-400 absolute left-3 top-1/2 -translate-y-1/2 pointer-events-none" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                <circle cx="11" cy="11" r="8"/><path d="m21 21-4.3-4.3"/>
                            </svg>
                            <input type="text" x-model="custQuery" placeholder="Cari ID pelanggan, invoice, paket..."
                                   class="pl-9 pr-3.5 py-2 rounded-lg border border-slate-300 bg-white text-xs text-slate-900 placeholder:text-slate-400 w-full focus:outline-none focus:border-[#0f5bb5] focus:ring-2 focus:ring-[#0f5bb5]/15 transition">
                        </div>
                    </div>

                    <!-- Operational Quick Filter Chips -->
                    <div class="flex flex-wrap items-center gap-1.5 text-[11px]">
                        <button type="button" @click="custFilter = 'all'"
                                :class="custFilter === 'all' ? 'bg-[#0b2240] text-white border-[#0b2240]' : 'bg-white text-slate-600 border-slate-200 hover:bg-slate-50'"
                                class="px-2.5 py-1 rounded-md border font-medium cursor-pointer transition-colors">Semua Pelanggan</button>
                        <button type="button" @click="custFilter = 'late'"
                                :class="custFilter === 'late' ? 'bg-rose-700 text-white border-rose-700' : 'bg-white text-slate-600 border-slate-200 hover:bg-slate-50'"
                                class="px-2.5 py-1 rounded-md border font-medium cursor-pointer transition-colors">Prioritas Tagih</button>
                        <button type="button" @click="custFilter = 'churn'"
                                :class="custFilter === 'churn' ? 'bg-amber-600 text-white border-amber-600' : 'bg-white text-slate-600 border-slate-200 hover:bg-slate-50'"
                                class="px-2.5 py-1 rounded-md border font-medium cursor-pointer transition-colors">Rawan Berhenti</button>
                        <button type="button" @click="custFilter = 'upgrade'"
                                :class="custFilter === 'upgrade' ? 'bg-[#0f5bb5] text-white border-[#0f5bb5]' : 'bg-white text-slate-600 border-slate-200 hover:bg-slate-50'"
                                class="px-2.5 py-1 rounded-md border font-medium cursor-pointer transition-colors">Peluang Upgrade</button>
                    </div>
                </div>

                <!-- Desktop Table -->
                <div class="hidden md:block overflow-x-auto">
                    <table class="w-full text-left text-xs border-collapse">
                        <thead>
                            <tr class="bg-slate-50/90 border-b border-slate-200 text-[10.5px] uppercase tracking-wider text-slate-500">
                                <th class="py-3 px-4 font-semibold whitespace-nowrap">ID Pelanggan</th>
                                <th class="py-3 px-4 font-semibold whitespace-nowrap">Paket &amp; Tagihan</th>
                                <th class="py-3 px-4 font-semibold whitespace-nowrap">Status Risiko</th>
                                <th class="py-3 px-4 font-semibold whitespace-nowrap">Est. Lunas</th>
                                <th class="py-3 px-4 font-semibold whitespace-nowrap">Aksi Disarankan</th>
                                <th class="py-3 px-4 font-semibold whitespace-nowrap text-right">Jadwal WA Optimal</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            <template x-for="c in filteredCustomers" :key="c.customer_id">
                                <tr class="hover:bg-slate-50/80 transition-colors">
                                    <td class="py-3 px-4 align-middle whitespace-nowrap font-mono font-semibold text-slate-950" x-text="c.customer_id"></td>
                                    <td class="py-3 px-4 align-middle whitespace-nowrap">
                                        <div class="font-semibold text-slate-900 leading-tight" x-text="c.paket"></div>
                                        <div class="text-slate-500 font-mono text-[11px] mt-0.5" x-text="'Rp ' + fmtNum(c.total_layanan)"></div>
                                    </td>
                                    <td class="py-3 px-4 align-middle whitespace-nowrap">
                                        <div class="flex items-center gap-1.5">
                                            <span class="inline-flex items-center px-2 py-0.5 rounded-md text-[11px] font-semibold border whitespace-nowrap"
                                                  :class="c.risk_category === 'Sangat Tinggi'
                                                      ? 'bg-rose-50 text-rose-800 border-rose-200'
                                                      : (c.risk_category === 'Tinggi'
                                                          ? 'bg-amber-50 text-amber-800 border-amber-200'
                                                          : (c.risk_category === 'Sedang'
                                                              ? 'bg-slate-100 text-slate-700 border-slate-200'
                                                              : 'bg-sky-50 text-[#0f5bb5] border-sky-200'))"
                                                  x-text="'Risiko ' + (c.risk_category || 'Rendah')"></span>
                                            <span x-show="c.churn_risk_pct >= 60"
                                                  class="inline-flex items-center px-2 py-0.5 rounded-md text-[11px] font-semibold bg-rose-700 text-white whitespace-nowrap">
                                                Rawan Berhenti
                                            </span>
                                        </div>
                                    </td>
                                    <td class="py-3 px-4 align-middle whitespace-nowrap font-mono font-medium text-slate-700" x-text="c.est_days_to_pay + ' hari'"></td>
                                    <td class="py-3 px-4 align-middle whitespace-nowrap">
                                        <span class="inline-flex items-center px-2.5 py-1 rounded-md text-[11px] font-semibold border whitespace-nowrap"
                                              :class="getCustomerAction(c).cls"
                                              x-text="getCustomerAction(c).label"></span>
                                    </td>
                                    <td class="py-3 px-4 align-middle whitespace-nowrap text-right">
                                        <span class="inline-flex items-center px-2.5 py-0.5 rounded-md bg-[#0b2240] text-white font-mono font-semibold text-[11px] whitespace-nowrap"
                                              x-text="'Kirim Tgl ' + c.recommended_notif_day"></span>
                                        <div class="text-[11px] text-slate-500 mt-1" x-text="'Biasa bayar tgl ' + c.optimal_pay_day"></div>
                                    </td>
                                </tr>
                            </template>
                        </tbody>
                    </table>
                </div>

                <!-- Mobile Card List -->
                <div class="md:hidden divide-y divide-slate-200">
                    <template x-for="c in filteredCustomers" :key="'mob-' + c.customer_id">
                        <div class="p-4 space-y-2.5 bg-white">
                            <div class="flex items-start justify-between gap-2">
                                <div>
                                    <div class="font-mono font-semibold text-sm text-slate-950" x-text="c.customer_id"></div>
                                    <div class="text-[11px] text-slate-500 font-mono mt-0.5" x-text="c.paket + ' · Rp ' + fmtNum(c.total_layanan)"></div>
                                </div>
                                <span class="px-2 py-1 rounded bg-[#0b2240] text-white font-mono font-medium text-[10px] shrink-0"
                                      x-text="'WA Tgl ' + c.recommended_notif_day"></span>
                            </div>
                            <div class="flex flex-wrap items-center justify-between gap-2 pt-2 border-t border-slate-100 text-[11px]">
                                <span class="inline-flex items-center px-2.5 py-1 rounded-md font-semibold border"
                                      :class="getCustomerAction(c).cls"
                                      x-text="getCustomerAction(c).label"></span>
                                <span class="font-mono text-slate-600" x-text="'Est. lunas ' + c.est_days_to_pay + ' hari'"></span>
                            </div>
                        </div>
                    </template>
                </div>
            </div>
        </section>

        </main>
    </div>

    <!-- Popup Info Statistik -->
    <div x-show="statModal" x-transition.opacity x-cloak
         @keydown.escape.window="statModal = null"
         @click="statModal = null"
         class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-slate-950/50 backdrop-blur-[1px]">
        <div @click.stop x-transition
             class="w-full max-w-md bg-white rounded-2xl border border-slate-200 shadow-2xl overflow-hidden">
            <div class="px-5 py-4 bg-gradient-to-r from-[#0b2240] to-[#0f5bb5] text-white flex items-start justify-between gap-3">
                <div class="min-w-0">
                    <div class="text-[10px] font-semibold uppercase tracking-wider text-sky-200/90" x-text="statModal?.category || 'Penjelasan'"></div>
                    <h3 class="text-sm font-semibold mt-0.5 leading-snug" x-text="statModal?.title"></h3>
                </div>
                <button type="button" @click="statModal = null" class="p-1 rounded-md text-sky-100/80 hover:text-white hover:bg-white/15 cursor-pointer shrink-0" aria-label="Tutup">
                    <svg class="w-4 h-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M18 6 6 18M6 6l12 12"/></svg>
                </button>
            </div>
            <div class="p-5 space-y-3.5 text-xs text-slate-700 leading-relaxed">
                <div class="flex items-baseline justify-between gap-2 pb-3 border-b border-slate-100">
                    <span class="text-[11px] font-medium text-slate-500">Nilai Saat Ini</span>
                    <span class="font-mono text-base font-bold text-[#0b2240]" x-text="statModal?.value"></span>
                </div>
                <div>
                    <div class="text-[11px] font-semibold uppercase tracking-wider text-slate-500 mb-1">Apa Artinya?</div>
                    <p x-text="statModal?.meaning"></p>
                </div>
                <div class="p-3 rounded-lg bg-sky-50/80 border border-sky-200/80 text-[#0b2240]">
                    <div class="text-[10px] font-semibold uppercase tracking-wider text-[#0f5bb5] mb-1">Aksi yang Disarankan</div>
                    <p x-text="statModal?.action"></p>
                </div>
            </div>
            <div class="px-5 py-3 bg-slate-50 border-t border-slate-100 flex justify-end">
                <button type="button" @click="statModal = null" class="px-4 py-1.5 rounded-lg bg-[#0b2240] hover:bg-[#0f5bb5] text-white text-xs font-semibold transition cursor-pointer">Mengerti</button>
            </div>
        </div>
    </div>

<script>
Chart.defaults.font.family = "'Inter', -apple-system, BlinkMacSystemFont, sans-serif";
Chart.defaults.color = '#475569';
Chart.defaults.plugins.tooltip.backgroundColor = '#0b2240';
Chart.defaults.plugins.tooltip.titleFont = { size: 12, weight: '600' };
Chart.defaults.plugins.tooltip.bodyFont = { family: "'JetBrains Mono', monospace", size: 11 };
Chart.defaults.plugins.tooltip.padding = 10;
Chart.defaults.plugins.tooltip.cornerRadius = 8;

const GRID_COLOR = '#e2e8f0';
const TICK_FONT = { family: "'JetBrains Mono', monospace", size: 11 };

const FEATURE_LABELS_ID = {
    paid_rate: 'Kedisiplinan Pelunasan Tagihan',
    avg_repub: 'Frekuensi Tagihan Terbit Ulang',
    last_bw: 'Kecepatan Paket Terakhir',
    tx_count: 'Total Riwayat Tagihan',
    avg_expiry: 'Rata-rata Masa Berlaku Tagihan',
    avg_days_pay: 'Rata-rata Lama Pelunasan (Hari)',
    tenure_months: 'Lama Berlangganan (Bulan)'
};

function psdApp() {
    return {
        data: @json($analytics),
        activeTab: 'overview',
        sidebarOpen: false,
        infoOpen: false,
        custQuery: '',
        custFilter: 'all',
        statModal: null,
        chartsInitialized: {},
        statInfos: {
            ov_total: {
                category: 'Kesehatan Pendapatan',
                title: 'Total Omzet Tagihan Lunas',
                value: 'Rp •,•• Miliar (Disamarkan · 95,4% Lunas)',
                meaning: 'Total nilai tagihan internet yang berhasil tertagih dari 1.465 pelanggan (27.183 dari 28.510 tagihan lunas).',
                action: 'Pertahankan tingkat pelunasan di atas 95% dengan fokus mencegah kenaikan tunggakan pada 4,6% sisanya.'
            },
            ov_late: {
                category: 'Efisiensi Penagihan',
                title: 'Efektivitas Prioritas Tagih (Top 5%)',
                value: '4,33× lebih tepat dari acak',
                meaning: 'Menghubungi 5% pelanggan berisiko tertinggi menangkap 4,33 kali lebih banyak kasus tunggakan (21,6% dari seluruh tunggakan) dibanding menghubungi pelanggan secara acak.',
                action: 'Gunakan menu Rekomendasi Pelanggan (filter Prioritas Tagih) untuk memprioritaskan penagihan harian tim Finance.'
            },
            ov_ttp: {
                category: 'Arus Kas (Cashflow)',
                title: 'Rata-rata Waktu Pelunasan Aktual',
                value: '18 hari (Median 20 hari)',
                meaning: 'Berdasarkan tanggal bayar aktual, rata-rata pembayaran diterima sekitar 18 hari setelah tagihan diterbitkan, dengan 74,8% pembayaran masuk mulai hari ke-15 ke atas.',
                action: 'Jadikan acuan proyeksi kas masuk bulanan agar arus kas operasional lebih terukur.'
            },
            ov_tito: {
                category: 'Pertumbuhan Paket',
                title: 'Pelanggan Naik Paket (Upgrade)',
                value: '1.018 upgrade (92,1%)',
                meaning: 'Dari seluruh pelanggan yang mengganti paket, 92,1% memilih naik kecepatan dan hanya 87 kasus yang turun paket.',
                action: 'Fokuskan promo upselling tim Sales ke segmen 10–15 Mbps menuju 20 Mbps.'
            },
            ov_sched: {
                category: 'Pola Kebiasaan Bayar',
                title: 'Puncak Pelunasan Bulanan',
                value: '40,4% di Tgl 21–25',
                meaning: 'Berdasarkan tanggal pelunasan aktual, puncak pembayaran terjadi di Tgl 21–25 (40,4%) dan Tgl 11–20 (27,6%), tepat menjelang jatuh tempo tanggal 25.',
                action: 'Jadwalkan pengingat WhatsApp personal di H-1 tanggal kebiasaan bayar masing-masing pelanggan.'
            },
            late_top5: {
                category: 'Prioritas Penagihan',
                title: 'Pelanggan Perlu Ditagih Segera (Risiko Sangat Tinggi)',
                value: '150 pelanggan (10,2% dari total)',
                meaning: 'Kelompok pelanggan dengan skor risiko telat bayar paling tinggi berdasarkan riwayat tagihan sebelumnya. Menangani kelompok ini 2,8x–4,3x lebih efektif daripada penagihan acak.',
                action: 'Hubungi langsung via WA atau telepon setiap awal minggu sebelum mendekati tanggal isolir.'
            },
            late_top30: {
                category: 'Prioritas Penagihan',
                title: 'Pelanggan Perlu Dipantau (Risiko Tinggi)',
                value: '220 pelanggan (15,0% dari total)',
                meaning: 'Kelompok pelanggan dengan risiko telat bayar cukup tinggi. Bersama kelompok Sangat Tinggi (total 370 pelanggan), penanganannya mencegah lebih dari 50% potensi tunggakan.',
                action: 'Kirim pengingat personal H-3 sebelum jatuh tempo dan pantau intensif menjelang tanggal 25.'
            },
            late_churn: {
                category: 'Retensi Pelanggan',
                title: 'Korelasi Tunggakan & Berhenti',
                value: '87,6% tagihan terakhir',
                meaning: 'Hampir 9 dari 10 tagihan yang tidak dibayar ternyata merupakan tagihan terakhir sebelum pelanggan berhenti berlangganan.',
                action: 'Saat menagih pelanggan berisiko tinggi, tanyakan juga kendala layanan agar mereka tidak berhenti.'
            },
            ttp_avg: {
                category: 'Arus Kas',
                title: 'Rata-rata Lama Pelunasan Aktual',
                value: '18 hari (Median 20 hari)',
                meaning: 'Dihitung langsung dari selisih tanggal bayar aktual dan tanggal terbit invoice pada 26.625 transaksi lunas.',
                action: 'Gunakan siklus 18–20 hari sebagai acuan perencanaan kas masuk bulanan.'
            },
            ttp_peak: {
                category: 'Arus Kas',
                title: 'Puncak Uang Masuk (22–60 Hari)',
                value: '42,4% dari total pelunasan',
                meaning: 'Sebanyak 11.292 transaksi lunas dibayarkan di rentang hari ke-22 ke atas, disusul 8.633 transaksi (32,4%) pada hari ke-15 sampai ke-21.',
                action: 'Siapkan kapasitas verifikasi Finance dan CS lebih tinggi mulai minggu ke-3 setiap bulan.'
            },
            ttp_fastest: {
                category: 'Performa Paket',
                title: 'Paket Tercepat Lunas',
                value: '10 Mbps (rata-rata 17,1 hari)',
                meaning: 'Pelanggan paket 10 Mbps membayar paling cepat dibanding paket lebih besar (30–35 Mbps rata-rata 19,0–20,1 hari).',
                action: 'Berikan pengingat lebih awal pada pelanggan paket 25–35 Mbps agar kas masuk lebih merata.'
            },
            tito_up: {
                category: 'Pertumbuhan Paket',
                title: 'Naik Paket (Upgrade)',
                value: '1.018 kejadian (92,1%)',
                meaning: 'Pelanggan jauh lebih sering meningkatkan kecepatan dibanding menurunkan paket.',
                action: 'Tawarkan promo upgrade berjenjang ke pelanggan aktif yang lancar bayar.'
            },
            tito_down: {
                category: 'Pertumbuhan Paket',
                title: 'Turun Paket (Downgrade)',
                value: '87 kejadian (7,9%)',
                meaning: 'Kasus penurunan paket relatif kecil, umumnya terjadi pada segmen 20 Mbps ke 10 Mbps.',
                action: 'Segera hubungi pelanggan yang berpotensi turun paket untuk menjaga kepuasan sebelum mereka berhenti.'
            },
            tito_top: {
                category: 'Target Promo Sales',
                title: 'Jalur Upgrade Terlaris',
                value: '15 Mbps → 20 Mbps (405 kali)',
                meaning: 'Perpindahan dari 15 Mbps ke 20 Mbps adalah jalur upgrade paling populer, disusul 10 Mbps ke 15 Mbps (282 kali).',
                action: 'Jadikan pelanggan paket 10–15 Mbps sebagai target utama kampanye upselling.'
            },
            churn_retained: {
                category: 'Retensi',
                title: 'Pelanggan Tetap Aktif',
                value: '565 pelanggan (39,1%)',
                meaning: 'Pelanggan yang terus aktif berlangganan dari total 1.445 pelanggan historis yang diamati.',
                action: 'Jaga stabilitas jaringan dan layanan purna jual untuk mempertahankan pelanggan loyal.'
            },
            churn_lost: {
                category: 'Retensi',
                title: 'Pelanggan Berhenti',
                value: '880 pelanggan (60,9%)',
                meaning: 'Akumulasi pelanggan yang berhenti berlangganan sepanjang seluruh periode historis data.',
                action: 'Lakukan follow-up dini pada pelanggan berstatus "Rawan Berhenti" sebelum mereka memutus layanan.'
            },
            churn_driver: {
                category: 'Penyebab Berhenti',
                title: 'Pemicu Utama Berhenti',
                value: 'Kedisiplinan Bayar (45,9%)',
                meaning: 'Penurunan rasio pelunasan dan tagihan yang berulang kali diterbitkan ulang (13,0%) adalah sinyal terkuat pelanggan akan berhenti.',
                action: 'Begitu pelanggan mulai menunggak atau tagihannya terbit ulang, segera lakukan pendekatan retensi CS.'
            },
            sched_payday: {
                category: 'Jadwal Pengingat WA',
                title: 'Puncak Pelunasan Bulanan',
                value: '40,4% di Tgl 21–25',
                meaning: 'Mayoritas pembayaran aktual terjadi di Tgl 21–25 (40,4%) dan Tgl 11–20 (27,6%), tepat menjelang jatuh tempo isolir tanggal 25.',
                action: 'Pusatkan aktivitas penagihan dan pengingat WA pada minggu ke-2 hingga minggu ke-4.'
            },
            sched_low: {
                category: 'Jadwal Pengingat WA',
                title: 'Periode Paling Sepi Bayar',
                value: 'Tgl 6–10 (hanya 7,9%)',
                meaning: 'Paling sedikit pelanggan yang melunasi tagihan di rentang tanggal 6–10.',
                action: 'Hindari pengiriman broadcast tagihan massal di tanggal ini agar tidak memboroskan biaya WA API.'
            },
            sched_strategy: {
                category: 'Jadwal Pengingat WA',
                title: 'Strategi Pengingat WA Personal (H-1)',
                value: 'H-1 kebiasaan bayar (tepat 69,0%)',
                meaning: 'Setiap pelanggan menerima pengingat 1 hari sebelum tanggal biasanya ia membayar, dengan ketepatan 69,0% dalam rentang ±3 hari (rata-rata selisih 2,8 hari).',
                action: 'Gunakan kolom "Jadwal WA Optimal" di menu Rekomendasi Pelanggan sebagai jadwal kirim harian.'
            },
            late_acc: {
                category: 'Evaluasi Model · Risiko Telat Bayar',
                title: 'Akurasi Pemeringkatan Risiko (ROC-AUC)',
                value: '66,9% (LightGBM · PR-AUC 12,0%)',
                meaning: 'Model LightGBM diuji pada 9.000 tagihan uji terpisah. Karena kasus tunggakan hanya 4,65% (data tidak seimbang), evaluasi utama menggunakan ROC-AUC (66,9%) dan Lift@5% (4,33x lebih tepat dari acak).',
                action: 'Gunakan hasil pemeringkatan ini sebagai prioritas antrean penagihan harian tim Finance.'
            },
            ttp_acc: {
                category: 'Evaluasi Model · Estimasi Waktu Lunas',
                title: 'Ketepatan Estimasi Durasi (R²)',
                value: '55,9% (Selisih rata-rata ±3,1 hari)',
                meaning: 'Model regresi menjelaskan 55,9% variasi lama pelunasan aktual pelanggan dengan rata-rata selisih prediksi (MAE) hanya 3,1 hari dari tanggal bayar sebenarnya.',
                action: 'Cukup presisi untuk menyusun proyeksi arus kas mingguan dan penjadwalan kapasitas tim Finance.'
            },
            tito_acc: {
                category: 'Evaluasi Model · Perubahan Paket',
                title: 'Akurasi Prediksi Perubahan Paket',
                value: '97,7% (Macro-F1 57,8%)',
                meaning: 'Diukur pada 27.045 riwayat transisi paket antar bulan (Tetap, Naik Paket, Turun Paket). Akurasi keseluruhan mencapai 97,7% dengan keseimbangan kelas (Macro-F1) sebesar 57,8%.',
                action: 'Manfaatkan peluang upgrade pada segmen 10–15 Mbps yang paling konsisten naik paket.'
            },
            churn_acc: {
                category: 'Evaluasi Model · Retensi Pelanggan',
                title: 'Daya Deteksi Pelanggan Berhenti (ROC-AUC)',
                value: '99,2% (F1-Score 97,7% · Presisi 98,8%)',
                meaning: 'Model klasifikasi mampu membedakan pelanggan yang akan tetap aktif vs berhenti dengan ROC-AUC 99,2%, Presisi 98,8%, dan Recall 96,6% berdasarkan pola kedisiplinan bayar.',
                action: 'Prioritaskan pendekatan retensi CS ke pelanggan berstatus Rawan Berhenti di menu Rekomendasi Pelanggan.'
            },
            sched_acc: {
                category: 'Evaluasi Model · Jadwal Pengingat WA',
                title: 'Ketepatan Prediksi Tanggal Bayar (±3 Hari)',
                value: '69,0% (Selisih rata-rata ±2,8 hari)',
                meaning: 'Sebanyak 69,0% pelanggan benar-benar melunasi tagihan dalam rentang ±3 hari dari tanggal yang diprediksi model (MAE 2,8 hari pada 26.625 transaksi aktual).',
                action: 'Kirim pengingat WA personal di H-1 tanggal kebiasaan bayar masing-masing pelanggan.'
            }
        },
        modelMenus: [
            { id: 'late', num: '01', label: 'Risiko Telat Bayar' },
            { id: 'ttp', num: '02', label: 'Estimasi Waktu Lunas' },
            { id: 'tito', num: '03', label: 'Perubahan Paket' },
            { id: 'churn', num: '04', label: 'Retensi Pelanggan' },
            { id: 'schedule', num: '05', label: 'Jadwal Pengingat WA' },
        ],
        tabGuides: {
            overview: {
                title: 'Ringkasan Eksekutif & Kesehatan Pembayaran',
                about: 'Gambaran besar performa penagihan, tren tunggakan bulanan, dan 5 fokus utama yang langsung bisa ditindaklanjuti manajemen Finance, CS, dan Sales.',
                insights: [
                    'Pelunasan bulanan stabil di 95%–98%, namun tren tunggakan naik ke 4,8% sehingga penagihan terarah perlu diprioritaskan.',
                    'Menghubungi Top 5% pelanggan berisiko tinggi 4,2x lebih efektif dibanding penagihan acak.',
                    '75,5% pelunasan terjadi di periode gajian — pengingat WA personal di H-1 jauh lebih efektif daripada blast massal.'
                ]
            },
            late: {
                title: '1. Prioritas Penagihan & Risiko Telat Bayar',
                about: 'Menentukan urutan pelanggan yang paling perlu dihubungi duluan sebelum jatuh tempo agar tenaga tim Finance lebih efisien.',
                insights: [
                    'Fokus ke 5% pelanggan risiko teratas sudah menjangkau 20,9% potensi tunggakan (4,2x lebih efektif).',
                    '87,6% tagihan tidak bayar merupakan sinyal terakhir sebelum pelanggan berhenti.',
                    'Gunakan tombol di bawah tabel untuk langsung membuka daftar pelanggan prioritas.'
                ]
            },
            ttp: {
                title: '2. Estimasi Arus Kas & Waktu Pelunasan',
                about: 'Memperkirakan kapan uang masuk terbesar diterima setiap bulan dan membandingkan kecepatan pelunasan antar paket internet.',
                insights: [
                    'Rata-rata pelunasan berada di 25,4 hari (median 29 hari) sejak tagihan diterbitkan.',
                    '78,4% penerimaan masuk pada rentang hari ke-22 sampai ke-45.',
                    'Paket 10 Mbps paling cepat lunas (23,8 hari), sedangkan paket 30–35 Mbps cenderung bayar di akhir siklus (28,4–29,5 hari).'
                ]
            },
            tito: {
                title: '3. Peluang Perubahan Paket (Naik / Turun)',
                about: 'Memetakan tren perpindahan kecepatan internet pelanggan untuk mendukung strategi promo upselling tim Sales.',
                insights: [
                    '92,1% perubahan paket adalah naik kecepatan (1.018 upgrade vs 87 downgrade).',
                    'Jalur upgrade tersibuk adalah 15 → 20 Mbps (405x) dan 10 → 15 Mbps (282x).',
                    'Fokuskan penawaran promo upgrade ke pelanggan aktif 10–15 Mbps.'
                ]
            },
            churn: {
                title: '4. Retensi & Pencegahan Pelanggan Berhenti',
                about: 'Menampilkan rasio pelanggan aktif vs berhenti serta faktor operasional terkuat yang memberi tanda sebelum pelanggan memutus layanan.',
                insights: [
                    'Penurunan kedisiplinan bayar (45,9%) dan tagihan terbit ulang (13,0%) adalah sinyal terkuat pelanggan akan berhenti.',
                    'Pelanggan berstatus "Rawan Berhenti" sebaiknya segera dihubungi CS sebelum terkena isolir.'
                ]
            },
            schedule: {
                title: '5. Jadwal Pengiriman Pengingat WhatsApp Optimal',
                about: 'Menentukan waktu terbaik mengirim pengingat tagihan sesuai pola tanggal gajian pelanggan agar respons tinggi dan hemat biaya WA API.',
                insights: [
                    '75,5% pelunasan terkumpul di Tgl 1–5 (61,2%) dan Tgl 26–31 (14,2%).',
                    'Hindari blast massal di Tgl 6–10 karena responsnya hanya 2,3%.',
                    'Kirim pengingat personal di H-1 tanggal kebiasaan bayar masing-masing pelanggan.'
                ]
            },
            customers: {
                title: 'Daftar Prioritas & Rekomendasi Aksi per Pelanggan',
                about: 'Daftar kerja harian yang langsung menunjukkan aksi terbaik untuk setiap pelanggan beserta jadwal kirim pengingat WhatsApp paling efektif.',
                insights: [
                    'Gunakan filter cepat untuk memilah tugas Finance (Prioritas Tagih), CS (Rawan Berhenti), dan Sales (Peluang Upgrade).',
                    'Kolom "Aksi Disarankan" merangkum langkah konkret tanpa perlu membaca banyak angka teknis.'
                ]
            }
        },
        get currentGuide() {
            return this.tabGuides[this.activeTab] || this.tabGuides.overview;
        },

        openStatInfo(key) {
            this.statModal = this.statInfos[key] || null;
        },

        getCustomerAction(c) {
            const isHighRisk = c.risk_category === 'Sangat Tinggi' || c.risk_category === 'Tinggi' || c.is_top10_priority;
            if (Number(c.churn_risk_pct) >= 60 && isHighRisk) {
                return { label: 'Hubungi Segera & Retensi CS', cls: 'bg-rose-50 text-rose-800 border-rose-200' };
            }
            if (isHighRisk) {
                return { label: 'Prioritas Follow-up Tagihan', cls: 'bg-rose-50 text-rose-800 border-rose-200' };
            }
            if (Number(c.churn_risk_pct) >= 60) {
                return { label: 'Follow-up Retensi CS', cls: 'bg-amber-50 text-amber-800 border-amber-200' };
            }
            if (Number(c.upgrade_prob_pct) >= 10) {
                return { label: 'Tawarkan Promo Upgrade', cls: 'bg-sky-50 text-[#0f5bb5] border-sky-200' };
            }
            return { label: 'Kirim Pengingat WA Rutin', cls: 'bg-slate-100 text-slate-700 border-slate-200' };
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

        featureLabelId(key) {
            return FEATURE_LABELS_ID[key] || key;
        },

        get filteredCustomers() {
            const q = this.custQuery.trim().toLowerCase();
            let list = this.data.customers || [];
            if (this.custFilter === 'late') {
                list = list.filter(c => c.risk_category === 'Sangat Tinggi' || c.risk_category === 'Tinggi' || c.is_top10_priority);
            } else if (this.custFilter === 'churn') {
                list = list.filter(c => Number(c.churn_risk_pct) >= 60);
            } else if (this.custFilter === 'upgrade') {
                list = list.filter(c => Number(c.upgrade_prob_pct) >= 10);
            }
            if (q) {
                list = list.filter(c =>
                    c.customer_id.toLowerCase().includes(q) ||
                    c.paket.toLowerCase().includes(q) ||
                    c.kode_billing.toLowerCase().includes(q)
                );
            }
            return list.slice(0, 60);
        },

        renderChartsFor(tab) {
            if (this.chartsInitialized[tab]) return;
            this.chartsInitialized[tab] = true;

            if (tab === 'overview') {
                const t = this.data.monthly_trend.filter(x => x.label !== '10/2026');
                new Chart(document.getElementById('chartMonthlyTrend'), {
                    type: 'bar',
                    data: {
                        labels: t.map(x => x.label),
                        datasets: [
                            {
                                type: 'bar',
                                label: 'Tagihan Lunas',
                                data: t.map(x => x.paid),
                                backgroundColor: '#0f5bb5',
                                borderRadius: 4,
                                barPercentage: 0.68,
                                yAxisID: 'y',
                                order: 2
                            },
                            {
                                type: 'line',
                                label: 'Persentase Belum Bayar (%)',
                                data: t.map(x => x.unpaid_pct),
                                borderColor: '#e11d48',
                                backgroundColor: 'rgba(225, 29, 72, 0.12)',
                                borderWidth: 2.2,
                                pointRadius: 3.5,
                                pointHoverRadius: 5,
                                pointBackgroundColor: '#e11d48',
                                tension: 0.25,
                                yAxisID: 'y1',
                                order: 1
                            }
                        ]
                    },
                    options: {
                        responsive: true,
                        maintainAspectRatio: false,
                        interaction: { mode: 'index', intersect: false },
                        plugins: {
                            legend: { display: false },
                            tooltip: {
                                callbacks: {
                                    afterBody: (items) => {
                                        const idx = items[0]?.dataIndex;
                                        if (idx === undefined) return '';
                                        const row = t[idx];
                                        return `Belum Bayar: ${row.unpaid} tagihan (${row.unpaid_pct}%)`;
                                    }
                                }
                            }
                        },
                        scales: {
                            x: { grid: { display: false }, border: { color: '#cbd5e1' }, ticks: { font: TICK_FONT } },
                            y: {
                                position: 'left',
                                title: { display: true, text: 'Jumlah Tagihan Lunas', font: { size: 11, weight: '600' }, color: '#475569' },
                                grid: { color: GRID_COLOR, borderDash: [3, 3] },
                                border: { display: false },
                                ticks: { font: TICK_FONT }
                            },
                            y1: {
                                position: 'right',
                                min: 0,
                                max: 10,
                                title: { display: true, text: 'Belum Bayar (%)', font: { size: 11, weight: '600' }, color: '#be123c' },
                                grid: { drawOnChartArea: false },
                                border: { display: false },
                                ticks: { font: TICK_FONT, color: '#be123c', callback: v => v + '%' }
                            }
                        }
                    }
                });
            }

            if (tab === 'late') {
                const dist = this.data.late_payment.risk_category_distribution;
                const riskCounts = [
                    Number(dist['Sangat Tinggi'] || 0),
                    Number(dist['Tinggi'] || 0),
                    Number(dist['Sedang'] || 0),
                    Number(dist['Rendah'] || 0)
                ];
                const totalRisk = riskCounts.reduce((a, b) => a + b, 0) || 1;
                const riskLabels = ['Sangat Tinggi (Tagih Segera)', 'Tinggi (Perlu Dipantau)', 'Sedang (WA Otomatis)', 'Rendah (Aman)'];

                new Chart(document.getElementById('chartLiftCurve'), {
                    type: 'doughnut',
                    data: {
                        labels: riskLabels,
                        datasets: [{
                            data: riskCounts,
                            backgroundColor: ['#e11d48', '#f59e0b', '#0f5bb5', '#059669'],
                            borderColor: '#ffffff',
                            borderWidth: 3,
                            hoverOffset: 8
                        }]
                    },
                    options: {
                        responsive: true,
                        maintainAspectRatio: false,
                        rotation: -90,
                        circumference: 180,
                        cutout: '68%',
                        layout: { padding: { top: 8, bottom: 4, left: 10, right: 10 } },
                        plugins: {
                            legend: { display: false },
                            tooltip: {
                                displayColors: false,
                                callbacks: {
                                    title: items => items[0]?.label || '',
                                    label: ctx => {
                                        const pct = ((ctx.parsed / totalRisk) * 100).toFixed(1).replace('.', ',');
                                        return `${Number(ctx.parsed).toLocaleString('id-ID')} pelanggan (${pct}%)`;
                                    }
                                }
                            }
                        }
                    }
                });
            }

            if (tab === 'ttp') {
                const dist = this.data.time_to_pay.distribution;
                const totalDist = dist.reduce((s, x) => s + Number(x.count || 0), 0) || 1;
                new Chart(document.getElementById('chartTtpDist'), {
                    type: 'line',
                    data: {
                        labels: dist.map(x => x.label),
                        datasets: [{
                            label: 'Jumlah Tagihan',
                            data: dist.map(x => x.count),
                            borderColor: '#0f5bb5',
                            backgroundColor: 'rgba(15, 91, 181, 0.16)',
                            fill: true,
                            borderWidth: 2.5,
                            pointRadius: 5,
                            pointHoverRadius: 7,
                            pointBackgroundColor: '#0f5bb5',
                            pointBorderColor: '#ffffff',
                            pointBorderWidth: 2,
                            tension: 0.32
                        }]
                    },
                    options: {
                        responsive: true,
                        maintainAspectRatio: false,
                        plugins: {
                            legend: { display: false },
                            tooltip: {
                                callbacks: {
                                    label: ctx => {
                                        const pct = ((ctx.parsed.y / totalDist) * 100).toFixed(1);
                                        return `${Number(ctx.parsed.y).toLocaleString('id-ID')} tagihan (${pct}%)`;
                                    }
                                }
                            }
                        },
                        scales: {
                            x: { title: { display: true, text: 'Rentang Waktu Pelunasan', font: { size: 11, weight: '600' } }, grid: { display: false }, border: { color: '#cbd5e1' }, ticks: { font: TICK_FONT } },
                            y: { beginAtZero: true, title: { display: true, text: 'Jumlah Tagihan', font: { size: 11, weight: '600' } }, grid: { color: GRID_COLOR, borderDash: [3, 3] }, border: { display: false }, ticks: { font: TICK_FONT } }
                        }
                    }
                });

                const bw = [...this.data.time_to_pay.by_bandwidth].sort((a, b) => (parseFloat(a.bw) || 0) - (parseFloat(b.bw) || 0));
                const overallAvg = Number(Number(this.data.time_to_pay.avg_days).toFixed(1));
                const bwLabels = bw.map(x => x.bw);
                const bwDays = bw.map(x => Number(Number(x.avg_days).toFixed(1)));
                const bwColors = bwDays.map(d => d <= overallAvg ? '#059669' : (d >= 19.5 ? '#e11d48' : '#0f5bb5'));
                const lollipopPlugin = {
                    id: 'ttpLollipopExtras',
                    afterDatasetsDraw(chart) {
                        const { ctx, chartArea: { top, bottom }, scales: { x } } = chart;
                        const avgX = x.getPixelForValue(overallAvg);
                        ctx.save();
                        ctx.beginPath();
                        ctx.setLineDash([4, 4]);
                        ctx.strokeStyle = '#64748b';
                        ctx.lineWidth = 1.5;
                        ctx.moveTo(avgX, top);
                        ctx.lineTo(avgX, bottom);
                        ctx.stroke();
                        ctx.setLineDash([]);

                        ctx.font = "600 10px 'JetBrains Mono', monospace";
                        ctx.fillStyle = '#475569';
                        ctx.textAlign = 'center';
                        ctx.fillText(`Rata-rata ${Math.round(overallAvg)} hr`, avgX, top - 6);

                        const meta = chart.getDatasetMeta(1);
                        ctx.font = "600 11px 'JetBrains Mono', monospace";
                        ctx.textAlign = 'left';
                        ctx.textBaseline = 'middle';
                        meta.data.forEach((pt, idx) => {
                            ctx.fillStyle = bwColors[idx];
                            ctx.fillText(`${bwDays[idx].toFixed(1).replace('.', ',')} hr`, pt.x + 11, pt.y);
                        });
                        ctx.restore();
                    }
                };

                new Chart(document.getElementById('chartTtpBw'), {
                    type: 'bar',
                    data: {
                        labels: bwLabels,
                        datasets: [
                            {
                                type: 'bar',
                                label: 'Garis Durasi',
                                data: bwDays,
                                backgroundColor: bwColors.map(c => c + '45'),
                                barThickness: 4,
                                borderRadius: 4,
                                order: 2
                            },
                            {
                                type: 'line',
                                label: 'Rata-rata Pelunasan',
                                data: bwDays,
                                showLine: false,
                                pointRadius: 7,
                                pointHoverRadius: 9,
                                pointBackgroundColor: bwColors,
                                pointBorderColor: '#ffffff',
                                pointBorderWidth: 2,
                                order: 1
                            }
                        ]
                    },
                    plugins: [lollipopPlugin],
                    options: {
                        indexAxis: 'y',
                        responsive: true,
                        maintainAspectRatio: false,
                        interaction: { mode: 'index', axis: 'y', intersect: false },
                        layout: { padding: { top: 20, right: 48 } },
                        plugins: {
                            legend: { display: false },
                            tooltip: {
                                displayColors: false,
                                filter: item => item.datasetIndex === 1,
                                callbacks: {
                                    title: items => 'Paket ' + (items[0]?.label || ''),
                                    label: ctx => {
                                        const row = bw[ctx.dataIndex];
                                        const diff = Number((ctx.parsed.x - overallAvg).toFixed(1));
                                        const diffTxt = diff === 0 ? 'tepat di rata-rata' : (diff < 0 ? `${Math.abs(diff).toFixed(1).replace('.', ',')} hr lebih cepat dari rata-rata` : `+${diff.toFixed(1).replace('.', ',')} hr lebih lambat dari rata-rata`);
                                        return [
                                            `Rata-rata lunas: ${ctx.parsed.x.toFixed(1).replace('.', ',')} hari (${diffTxt})`,
                                            `Volume: ${Number(row.count || 0).toLocaleString('id-ID')} tagihan`
                                        ];
                                    }
                                }
                            }
                        },
                        scales: {
                            x: {
                                min: 14,
                                max: 21.5,
                                title: { display: true, text: 'Rata-rata Lama Pelunasan (Hari)', font: { size: 11, weight: '600' } },
                                grid: { color: GRID_COLOR, borderDash: [3, 3] },
                                border: { color: '#cbd5e1' },
                                ticks: { stepSize: 1, font: TICK_FONT, callback: v => Number.isInteger(v) ? (v + ' hr') : '' }
                            },
                            y: {
                                grid: { display: false },
                                border: { color: '#cbd5e1' },
                                ticks: { font: { family: "'JetBrains Mono', monospace", size: 11, weight: '600' }, color: '#0f172a' }
                            }
                        }
                    }
                });
            }

            if (tab === 'tito') {
                const up = this.data.package_tito.upgrade_count;
                const down = this.data.package_tito.downgrade_count;
                const totalChg = (up + down) || 1;

                new Chart(document.getElementById('chartTitoRatio'), {
                    type: 'doughnut',
                    data: {
                        labels: ['Naik Paket (Upgrade)', 'Turun Paket (Downgrade)'],
                        datasets: [{
                            data: [up, down],
                            backgroundColor: ['#0f5bb5', '#d97706'],
                            borderWidth: 2,
                            borderColor: '#ffffff',
                            hoverOffset: 8
                        }]
                    },
                    options: {
                        responsive: true,
                        maintainAspectRatio: false,
                        cutout: '64%',
                        layout: { padding: 10 },
                        plugins: {
                            legend: { position: 'bottom', labels: { boxWidth: 12, padding: 14, font: { size: 11 } } },
                            tooltip: {
                                displayColors: false,
                                callbacks: {
                                    title: items => items[0]?.label || '',
                                    label: ctx => {
                                        const pct = ((ctx.parsed / totalChg) * 100).toFixed(1);
                                        return `${Number(ctx.parsed).toLocaleString('id-ID')} kasus (${pct}%)`;
                                    }
                                }
                            }
                        }
                    }
                });

                const paths = this.data.package_tito.top_paths;
                const pathReasons = {
                    '15 Mbps -> 20 Mbps': ['Alasan: Promo/penurunan harga (97,3%) & butuh bandwidth lebih tinggi (+Rp 25rb)', 'Pola: Lama ~24 bln · Lancar bayar 98,3%'],
                    '10 Mbps -> 15 Mbps': ['Alasan: Kebutuhan perangkat bertambah & promo/penurunan harga (97,9%)', 'Pola: Lama ~21 bln · Lancar bayar 97,9%'],
                    '20 Mbps -> 25 Mbps': ['Alasan: Butuh kapasitas lebih lega (WFH/streaming) & promo harga (98,2%)', 'Pola: Lama ~23 bln · Lancar bayar 99,4%'],
                    '25 Mbps -> 30 Mbps': ['Alasan: Kebutuhan bandwidth tinggi untuk pemakaian rutin & promo paket', 'Pola: Lama ~30 bln · Lancar bayar 97,9%'],
                    '30 Mbps -> 35 Mbps': ['Alasan: Pemakai intensif (keluarga besar/UMKM) butuh kecepatan tinggi', 'Pola: Lama ~22 bln · Lancar bayar 100%'],
                    '20 Mbps -> 10 Mbps': ['Alasan: Hemat biaya -Rp 50rb/bln (77,8%) & kapasitas awal berlebih', 'Pola: Terjadi lebih awal (~12,5 bln)']
                };
                new Chart(document.getElementById('chartTitoPaths'), {
                    type: 'bar',
                    data: {
                        labels: paths.map(p => p.path.replace('->', '→')),
                        datasets: [{
                            label: 'Frekuensi Kejadian',
                            data: paths.map(p => p.count),
                            backgroundColor: paths.map(p => p.type === 'Upgrade' ? '#0f5bb5' : '#d97706'),
                            borderRadius: 4,
                            barThickness: 22
                        }]
                    },
                    options: {
                        indexAxis: 'y',
                        responsive: true,
                        maintainAspectRatio: false,
                        interaction: { mode: 'y', intersect: false },
                        plugins: {
                            legend: { display: false },
                            tooltip: {
                                displayColors: false,
                                callbacks: {
                                    title: items => items[0]?.label || '',
                                    label: ctx => {
                                        const row = paths[ctx.dataIndex];
                                        const extra = pathReasons[row.path] || [
                                            row.type === 'Upgrade'
                                                ? 'Alasan: Penyesuaian kapasitas kecepatan sesuai kebutuhan'
                                                : 'Alasan: Penghematan biaya bulanan & penyesuaian kebutuhan'
                                        ];
                                        return [
                                            `${row.type === 'Upgrade' ? 'Naik Paket' : 'Turun Paket'}: ${ctx.parsed.x} kali`,
                                            ...extra
                                        ];
                                    }
                                }
                            }
                        },
                        scales: {
                            x: { title: { display: true, text: 'Jumlah Kejadian Perpindahan', font: { size: 11, weight: '600' } }, grid: { color: GRID_COLOR, borderDash: [3, 3] }, border: { display: false }, ticks: { font: TICK_FONT } },
                            y: { grid: { display: false }, border: { color: '#cbd5e1' }, ticks: { font: TICK_FONT } }
                        }
                    }
                });
            }

            if (tab === 'churn') {
                const retained = this.data.churn.retained_count;
                const churned = this.data.churn.churn_count;
                const totalCust = (retained + churned) || 1;

                new Chart(document.getElementById('chartChurnRatio'), {
                    type: 'doughnut',
                    data: {
                        labels: ['Tetap Aktif', 'Berhenti Berlangganan'],
                        datasets: [{
                            data: [retained, churned],
                            backgroundColor: ['#0f5bb5', '#e11d48'],
                            borderWidth: 2,
                            borderColor: '#ffffff',
                            hoverOffset: 8
                        }]
                    },
                    options: {
                        responsive: true,
                        maintainAspectRatio: false,
                        cutout: '64%',
                        layout: { padding: 10 },
                        plugins: {
                            legend: { position: 'bottom', labels: { boxWidth: 12, padding: 14, font: { size: 11 } } },
                            tooltip: {
                                displayColors: false,
                                callbacks: {
                                    title: items => items[0]?.label || '',
                                    label: ctx => {
                                        const pct = ((ctx.parsed / totalCust) * 100).toFixed(1);
                                        return `${Number(ctx.parsed).toLocaleString('id-ID')} pelanggan (${pct}%)`;
                                    }
                                }
                            }
                        }
                    }
                });
            }

            if (tab === 'schedule') {
                const b = this.data.notification_schedule.buckets;
                const totalPay = b.reduce((s, x) => s + Number(x.count || 0), 0) || 1;
                new Chart(document.getElementById('chartScheduleBuckets'), {
                    type: 'line',
                    data: {
                        labels: b.map(x => x.label),
                        datasets: [{
                            label: 'Jumlah Pelunasan',
                            data: b.map(x => x.count),
                            borderColor: '#0f5bb5',
                            backgroundColor: 'rgba(15, 91, 181, 0.16)',
                            fill: true,
                            borderWidth: 2.6,
                            tension: 0.35,
                            pointRadius: b.map(x => x.label.includes('21-25') ? 7.5 : 4.5),
                            pointHoverRadius: 8,
                            pointBackgroundColor: b.map(x => x.label.includes('21-25') ? '#0f5bb5' : '#94a3b8'),
                            pointBorderColor: '#ffffff',
                            pointBorderWidth: 2
                        }]
                    },
                    options: {
                        responsive: true,
                        maintainAspectRatio: false,
                        plugins: {
                            legend: { display: false },
                            tooltip: {
                                callbacks: {
                                    label: ctx => {
                                        const pct = ((ctx.parsed.y / totalPay) * 100).toFixed(1);
                                        return `${Number(ctx.parsed.y).toLocaleString('id-ID')} pelunasan (${pct}% dari total)`;
                                    }
                                }
                            }
                        },
                        scales: {
                            x: { title: { display: true, text: 'Siklus Tanggal Pelunasan dalam Sebulan', font: { size: 11, weight: '600' } }, grid: { display: false }, border: { color: '#cbd5e1' }, ticks: { font: { size: 11, weight: '500' } } },
                            y: { beginAtZero: true, title: { display: true, text: 'Jumlah Transaksi Lunas', font: { size: 11, weight: '600' } }, grid: { color: GRID_COLOR, borderDash: [3, 3] }, border: { display: false }, ticks: { font: TICK_FONT } }
                        }
                    }
                });
            }
        }
    };
}
</script>
</body>
</html>
