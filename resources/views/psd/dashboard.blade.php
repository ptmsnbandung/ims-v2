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
        * {
            scrollbar-width: thin;
            scrollbar-color: #cbd5e1 transparent;
        }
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
                <div class="px-2.5 mb-1.5 text-[10px] font-semibold uppercase tracking-wider text-sky-300/60">Ikhtisar Bisnis</div>
                <button type="button"
                        @click="switchTab('overview')"
                        :class="activeTab === 'overview' ? 'bg-[#0f5bb5] text-white font-semibold shadow-sm ring-1 ring-[#45bfd0]/40' : 'text-sky-100/80 hover:bg-white/10 hover:text-white font-medium'"
                        class="w-full px-2.5 py-2 rounded-lg text-xs flex items-center gap-2.5 text-left transition-colors cursor-pointer">
                    <svg class="w-4 h-4 shrink-0" :class="activeTab === 'overview' ? 'text-[#45bfd0]' : 'text-sky-300/70'" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round">
                        <rect width="7" height="9" x="3" y="3" rx="1"/><rect width="7" height="5" x="14" y="3" rx="1"/><rect width="7" height="9" x="14" y="12" rx="1"/><rect width="7" height="5" x="3" y="16" rx="1"/>
                    </svg>
                    <span>Ringkasan Eksekutif</span>
                </button>
            </div>

            <div>
                <div class="px-2.5 mb-1.5 text-[10px] font-semibold uppercase tracking-wider text-sky-300/60">Analisis &amp; Prediksi</div>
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
                <div class="px-2.5 mb-1.5 text-[10px] font-semibold uppercase tracking-wider text-sky-300/60">Tindak Lanjut Tim</div>
                <button type="button"
                        @click="switchTab('customers')"
                        :class="activeTab === 'customers' ? 'bg-[#0f5bb5] text-white font-semibold shadow-sm ring-1 ring-[#45bfd0]/40' : 'text-sky-100/80 hover:bg-white/10 hover:text-white font-medium'"
                        class="w-full px-2.5 py-2 rounded-lg text-xs flex items-center gap-2.5 text-left transition-colors cursor-pointer">
                    <svg class="w-4 h-4 shrink-0" :class="activeTab === 'customers' ? 'text-[#45bfd0]' : 'text-sky-300/70'" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round">
                        <path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M22 21v-2a4 4 0 0 0-3-3.87"/><path d="M16 3.13a4 4 0 0 1 0 7.75"/>
                    </svg>
                    <span>Rekomendasi Pelanggan</span>
                </button>
            </div>
        </nav>

        <!-- Sidebar Footer Metadata -->
        <div class="p-4 border-t border-white/10 bg-[#071830]/60 space-y-2.5 text-[11px] shrink-0">
            <div>
                <div class="text-[10px] font-semibold uppercase tracking-wider text-sky-300/60">Cakupan Data Pembayaran</div>
                <div class="text-sky-100 font-medium mt-0.5">Riwayat Tagihan Layanan</div>
                <div class="text-sky-200/75 mt-0.5">
                    <span class="font-mono text-white" x-text="fmtNum(data.dataset.total_rows)"></span> tagihan &middot;
                    <span class="font-mono text-white" x-text="fmtNum(data.dataset.unique_customers)"></span> pelanggan
                </div>
            </div>
            <div class="pt-2 border-t border-white/10">
                <div class="text-[10px] font-semibold uppercase tracking-wider text-sky-300/60">Tim Penyusun</div>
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
                <span class="px-2.5 py-0.5 rounded-md bg-sky-50 text-[#0f5bb5] border border-sky-200/80 font-medium">Analitik Operasional</span>
                <span class="font-mono text-slate-700 bg-slate-100 border border-slate-200 px-2.5 py-0.5 rounded-md" x-text="fmtNum(data.dataset.total_rows) + ' Tagihan'"></span>
            </div>
        </header>

        <main class="flex-1 max-w-[1280px] w-full mx-auto px-4 sm:px-6 lg:px-8 py-4 space-y-3.5">

        <!-- Per-Menu Executive Guide Disclosure -->
        <div class="surface overflow-hidden">
            <button type="button"
                    @click="infoOpen = !infoOpen"
                    class="w-full px-4 sm:px-5 py-3 flex items-center justify-between gap-3 text-left hover:bg-slate-50/80 transition-colors cursor-pointer">
                <div class="flex items-center gap-3 min-w-0">
                    <span class="inline-flex items-center px-2 py-0.5 rounded text-[10px] font-semibold uppercase tracking-wider bg-sky-50 text-[#0f5bb5] border border-sky-200/80 shrink-0">
                        Ringkasan Menu
                    </span>
                    <div class="min-w-0 flex flex-col sm:flex-row sm:items-center sm:gap-2">
                        <span class="text-xs sm:text-sm font-semibold text-slate-900 truncate" x-text="currentGuide.title"></span>
                        <span class="text-[11px] text-slate-400 hidden sm:inline">&middot;</span>
                        <span class="text-[11px] text-slate-500 truncate" x-text="infoOpen ? 'Tutup panduan baca' : 'Klik untuk lihat manfaat bisnis & cara membaca halaman ini'"></span>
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
                        <div class="text-[11px] font-semibold uppercase tracking-wider text-slate-500 mb-1.5">Manfaat untuk Manajemen &amp; Operasional</div>
                        <p class="text-slate-700 leading-relaxed" x-text="currentGuide.about"></p>
                    </div>
                    <div class="p-4 sm:p-5">
                        <div class="text-[11px] font-semibold uppercase tracking-wider text-slate-500 mb-1.5">Poin Keputusan Utama</div>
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
            <!-- Executive KPI Strip -->
            <div class="surface overflow-hidden">
                <div class="grid grid-cols-2 lg:grid-cols-5 divide-y lg:divide-y-0 divide-x divide-slate-200">
                    <div class="p-4 flex flex-col justify-between gap-2">
                        <div class="flex items-center justify-between gap-2">
                            <span class="text-[11px] font-medium text-slate-600 truncate">Total Tagihan</span>
                            <button type="button" @click="openStatInfo('ov_total')" class="w-5 h-5 rounded-full text-slate-400 hover:text-[#0f5bb5] hover:bg-sky-50 inline-flex items-center justify-center shrink-0 cursor-pointer transition" title="Lihat penjelasan statistik">
                                <svg class="w-4 h-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><path d="M9.09 9a3 3 0 0 1 5.83 1c0 2-3 3-3 3"/><path d="M12 17h.01"/></svg>
                            </button>
                        </div>
                        <div class="text-2xl font-semibold font-mono text-slate-950 tracking-tight leading-none" x-text="fmtNum(data.dataset.total_rows)"></div>
                        <div class="text-[11px] text-slate-500">
                            <span class="font-mono text-slate-700" x-text="fmtNum(data.dataset.unique_customers)"></span> plg &middot; Rp <span class="font-mono text-slate-700">5,93 M</span>
                        </div>
                    </div>

                    <div class="p-4 flex flex-col justify-between gap-2">
                        <div class="flex items-center justify-between gap-2">
                            <span class="text-[11px] font-medium text-slate-600 truncate">Prioritas Tagih</span>
                            <button type="button" @click="openStatInfo('ov_late')" class="w-5 h-5 rounded-full text-slate-400 hover:text-[#0f5bb5] hover:bg-sky-50 inline-flex items-center justify-center shrink-0 cursor-pointer transition" title="Lihat penjelasan statistik">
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
                            <button type="button" @click="openStatInfo('ov_ttp')" class="w-5 h-5 rounded-full text-slate-400 hover:text-[#0f5bb5] hover:bg-sky-50 inline-flex items-center justify-center shrink-0 cursor-pointer transition" title="Lihat penjelasan statistik">
                                <svg class="w-4 h-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><path d="M9.09 9a3 3 0 0 1 5.83 1c0 2-3 3-3 3"/><path d="M12 17h.01"/></svg>
                            </button>
                        </div>
                        <div class="text-2xl font-semibold font-mono text-slate-950 tracking-tight leading-none">
                            <span x-text="Number(data.time_to_pay.avg_days).toFixed(1)"></span><span class="text-xs font-sans font-normal text-slate-500 ml-1">hari</span>
                        </div>
                        <div class="text-[11px] text-slate-500">Rata-rata dari terbit tagihan</div>
                    </div>

                    <div class="p-4 flex flex-col justify-between gap-2">
                        <div class="flex items-center justify-between gap-2">
                            <span class="text-[11px] font-medium text-slate-600 truncate">Naik Paket</span>
                            <button type="button" @click="openStatInfo('ov_tito')" class="w-5 h-5 rounded-full text-slate-400 hover:text-[#0f5bb5] hover:bg-sky-50 inline-flex items-center justify-center shrink-0 cursor-pointer transition" title="Lihat penjelasan statistik">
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
                            <span class="text-[11px] font-medium text-slate-600 truncate">Jadwal WA</span>
                            <button type="button" @click="openStatInfo('ov_sched')" class="w-5 h-5 rounded-full text-slate-400 hover:text-[#0f5bb5] hover:bg-sky-50 inline-flex items-center justify-center shrink-0 cursor-pointer transition" title="Lihat penjelasan statistik">
                                <svg class="w-4 h-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><path d="M9.09 9a3 3 0 0 1 5.83 1c0 2-3 3-3 3"/><path d="M12 17h.01"/></svg>
                            </button>
                        </div>
                        <div class="text-2xl font-semibold font-mono text-slate-950 tracking-tight leading-none" x-text="data.notification_schedule.within_3days_pct + '%'"></div>
                        <div class="text-[11px] text-slate-500">75,5% bayar periode gajian</div>
                    </div>
                </div>
            </div>

            <!-- Main Combo Chart + Interactive Focus Directory -->
            <div class="grid grid-cols-1 lg:grid-cols-12 gap-3.5">
                <div class="surface p-5 sm:p-6 lg:col-span-8 flex flex-col">
                    <div class="flex flex-col sm:flex-row sm:items-start sm:justify-between gap-2 pb-4 mb-4 border-b border-slate-100">
                        <div>
                            <h2 class="text-sm font-semibold text-slate-900">Tren Pelunasan Bulanan &amp; Rasio Tunggakan (%)</h2>
                            <p class="text-xs text-slate-500 mt-0.5">18 bulan terakhir &middot; Batang = jumlah tagihan lunas, Garis = persentase belum bayar (Okt 2026 masih masa penagihan berjalan)</p>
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
                        <span class="font-semibold text-slate-900">Catatan Bisnis:</span> Tingkat pelunasan sangat sehat di kisaran <span class="font-mono font-semibold text-[#0f5bb5]">95%&ndash;98%</span> setiap bulan (Mei 2025&ndash;Sep 2026). Namun rasio tunggakan perlahan naik dari <span class="font-mono font-semibold">1,6%</span> (Agu 2025) ke <span class="font-mono font-semibold text-rose-700">4,8%</span> (Agu 2026), sehingga penagihan terarah perlu diprioritaskan.
                    </div>
                </div>

                <div class="surface p-5 sm:p-6 lg:col-span-4 flex flex-col">
                    <div class="pb-4 border-b border-slate-100">
                        <h2 class="text-sm font-semibold text-slate-900">5 Fokus Analisis Operasional</h2>
                        <p class="text-xs text-slate-500 mt-0.5">Klik salah satu topik untuk melihat detail &amp; rekomendasi</p>
                    </div>
                    <div class="divide-y divide-slate-100 mt-1 flex-1 flex flex-col justify-between">
                        <button type="button" @click="switchTab('late')" class="w-full py-3 flex items-start justify-between gap-3 text-left group cursor-pointer">
                            <div class="flex items-start gap-3">
                                <span class="font-mono text-[11px] font-semibold text-slate-400 pt-0.5">01</span>
                                <div>
                                    <div class="text-xs font-semibold text-slate-900 group-hover:text-[#0f5bb5] transition-colors">Prioritas Penagihan &amp; Risiko Telat</div>
                                    <div class="text-[11px] text-slate-500 mt-0.5 leading-relaxed">Menentukan pelanggan mana yang paling perlu dihubungi duluan agar penagihan <span class="font-mono font-medium text-slate-700" x-text="data.late_payment.report_metrics.lift_table[0].lift"></span> lebih efektif.</div>
                                </div>
                            </div>
                            <span class="text-slate-300 group-hover:text-slate-700 transition-colors text-xs mt-0.5">&rarr;</span>
                        </button>

                        <button type="button" @click="switchTab('ttp')" class="w-full py-3 flex items-start justify-between gap-3 text-left group cursor-pointer">
                            <div class="flex items-start gap-3">
                                <span class="font-mono text-[11px] font-semibold text-slate-400 pt-0.5">02</span>
                                <div>
                                    <div class="text-xs font-semibold text-slate-900 group-hover:text-[#0f5bb5] transition-colors">Estimasi Waktu Pelunasan</div>
                                    <div class="text-[11px] text-slate-500 mt-0.5 leading-relaxed">Memperkirakan berapa hari tagihan akan lunas untuk proyeksi arus kas (cashflow) bulanan.</div>
                                </div>
                            </div>
                            <span class="text-slate-300 group-hover:text-slate-700 transition-colors text-xs mt-0.5">&rarr;</span>
                        </button>

                        <button type="button" @click="switchTab('tito')" class="w-full py-3 flex items-start justify-between gap-3 text-left group cursor-pointer">
                            <div class="flex items-start gap-3">
                                <span class="font-mono text-[11px] font-semibold text-slate-400 pt-0.5">03</span>
                                <div>
                                    <div class="text-xs font-semibold text-slate-900 group-hover:text-[#0f5bb5] transition-colors">Peluang Naik / Turun Paket</div>
                                    <div class="text-[11px] text-slate-500 mt-0.5 leading-relaxed">Mendeteksi pelanggan yang berpotensi upgrade kecepatan untuk penawaran promo tepat sasaran.</div>
                                </div>
                            </div>
                            <span class="text-slate-300 group-hover:text-slate-700 transition-colors text-xs mt-0.5">&rarr;</span>
                        </button>

                        <button type="button" @click="switchTab('churn')" class="w-full py-3 flex items-start justify-between gap-3 text-left group cursor-pointer">
                            <div class="flex items-start gap-3">
                                <span class="font-mono text-[11px] font-semibold text-slate-400 pt-0.5">04</span>
                                <div>
                                    <div class="text-xs font-semibold text-slate-900 group-hover:text-[#0f5bb5] transition-colors">Pencegahan Pelanggan Berhenti</div>
                                    <div class="text-[11px] text-slate-500 mt-0.5 leading-relaxed">87,6% tagihan tidak bayar adalah sinyal terakhir sebelum pelanggan berhenti berlangganan.</div>
                                </div>
                            </div>
                            <span class="text-slate-300 group-hover:text-slate-700 transition-colors text-xs mt-0.5">&rarr;</span>
                        </button>

                        <button type="button" @click="switchTab('schedule')" class="w-full py-3 flex items-start justify-between gap-3 text-left group cursor-pointer">
                            <div class="flex items-start gap-3">
                                <span class="font-mono text-[11px] font-semibold text-slate-400 pt-0.5">05</span>
                                <div>
                                    <div class="text-xs font-semibold text-slate-900 group-hover:text-[#0f5bb5] transition-colors">Jadwal Pengingat WA Personal</div>
                                    <div class="text-[11px] text-slate-500 mt-0.5 leading-relaxed">Mengirim pengingat H-1 sesuai kebiasaan tanggal gajian pelanggan, bukan blast massal.</div>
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
            <!-- Business KPI Strip -->
            <div class="surface overflow-hidden">
                <div class="grid grid-cols-2 lg:grid-cols-4 divide-y lg:divide-y-0 divide-x divide-slate-200">
                    <div class="p-4 sm:p-5">
                        <div class="flex items-center justify-between gap-1.5">
                            <span class="text-[11px] font-medium text-slate-500">Efektivitas Fokus Top 5%</span>
                            <button type="button" @click="openStatInfo('late_top5')" class="w-4 h-4 rounded-full text-slate-400 hover:text-[#0f5bb5] hover:bg-sky-50 inline-flex items-center justify-center shrink-0 cursor-pointer transition" title="Lihat penjelasan statistik"><svg class="w-4 h-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><path d="M9.09 9a3 3 0 0 1 5.83 1c0 2-3 3-3 3"/><path d="M12 17h.01"/></svg></button>
                        </div>
                        <div class="text-2xl font-semibold font-mono text-[#0f5bb5] mt-1.5"><span x-text="data.late_payment.report_metrics.lift_table[0].lift"></span> <span class="text-xs font-sans font-normal text-slate-500">lebih efektif</span></div>
                        <div class="text-[11px] text-slate-500 mt-1">Cukup hubungi 5% pelanggan berisiko, <span class="font-mono text-slate-700" x-text="(data.late_payment.report_metrics.lift_table[0].recall * 100).toFixed(1) + '%'"></span> tunggakan tertangkap</div>
                    </div>
                    <div class="p-4 sm:p-5">
                        <div class="flex items-center justify-between gap-1.5">
                            <span class="text-[11px] font-medium text-slate-500">Cakupan Fokus Top 30%</span>
                            <button type="button" @click="openStatInfo('late_top30')" class="w-4 h-4 rounded-full text-slate-400 hover:text-[#0f5bb5] hover:bg-sky-50 inline-flex items-center justify-center shrink-0 cursor-pointer transition" title="Lihat penjelasan statistik"><svg class="w-4 h-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><path d="M9.09 9a3 3 0 0 1 5.83 1c0 2-3 3-3 3"/><path d="M12 17h.01"/></svg></button>
                        </div>
                        <div class="text-2xl font-semibold font-mono text-slate-950 mt-1.5" x-text="(data.late_payment.report_metrics.lift_table[3].recall * 100).toFixed(1) + '%'"></div>
                        <div class="text-[11px] text-slate-500 mt-1">Lebih dari separuh kasus telat tertangani sebelum jatuh tempo</div>
                    </div>
                    <div class="p-4 sm:p-5">
                        <div class="flex items-center justify-between gap-1.5">
                            <span class="text-[11px] font-medium text-slate-500">Korelasi Tunggakan &amp; Berhenti</span>
                            <button type="button" @click="openStatInfo('late_churn')" class="w-4 h-4 rounded-full text-slate-400 hover:text-[#0f5bb5] hover:bg-sky-50 inline-flex items-center justify-center shrink-0 cursor-pointer transition" title="Lihat penjelasan statistik"><svg class="w-4 h-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><path d="M9.09 9a3 3 0 0 1 5.83 1c0 2-3 3-3 3"/><path d="M12 17h.01"/></svg></button>
                        </div>
                        <div class="text-2xl font-semibold font-mono text-rose-700 mt-1.5">87,6%</div>
                        <div class="text-[11px] text-slate-500 mt-1">Tagihan tidak bayar merupakan tagihan terakhir sebelum berhenti</div>
                    </div>
                    <div class="p-4 sm:p-5">
                        <div class="flex items-center justify-between gap-1.5">
                            <span class="text-[11px] font-medium text-slate-500">Daya Pembeda Risiko</span>
                            <button type="button" @click="openStatInfo('late_auc')" class="w-4 h-4 rounded-full text-slate-400 hover:text-[#0f5bb5] hover:bg-sky-50 inline-flex items-center justify-center shrink-0 cursor-pointer transition" title="Lihat penjelasan statistik"><svg class="w-4 h-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><path d="M9.09 9a3 3 0 0 1 5.83 1c0 2-3 3-3 3"/><path d="M12 17h.01"/></svg></button>
                        </div>
                        <div class="text-2xl font-semibold font-mono text-slate-950 mt-1.5" x-text="(data.late_payment.report_metrics.svm_final_roc_auc * 100).toFixed(1) + '%'"></div>
                        <div class="text-[11px] text-slate-500 mt-1">Skor valid uji temporal (ensemble bebas bias)</div>
                    </div>
                </div>
            </div>

            <div class="grid grid-cols-1 lg:grid-cols-2 gap-3.5">
                <!-- Chart 1: Gain / Capture Curve (Line Chart - matches cumulative % data!) -->
                <div class="surface p-5 sm:p-6 flex flex-col">
                    <div class="pb-3.5 mb-4 border-b border-slate-100">
                        <h2 class="text-sm font-semibold text-slate-900">Dampak Prioritas Penagihan vs Penagihan Acak</h2>
                        <p class="text-xs text-slate-500 mt-0.5">Semakin jauh kurva biru di atas garis putus-putus, semakin hemat tenaga tim penagihan.</p>
                    </div>
                    <div class="h-72"><canvas id="chartLiftCurve"></canvas></div>
                    <div class="mt-3 text-[11px] text-slate-600 bg-slate-50 border border-slate-200/80 rounded-lg p-2.5">
                        <span class="font-semibold text-slate-900">Artinya:</span> Dengan menghubungi <span class="font-mono font-semibold text-[#0f5bb5]">5%</span> pelanggan berisiko tertinggi, tim Finance sudah menjangkau <span class="font-mono font-semibold text-[#0f5bb5]" x-text="(data.late_payment.report_metrics.lift_table[0].recall * 100).toFixed(1) + '%'"></span> potensi tunggakan (<span class="font-mono font-semibold text-[#0f5bb5]" x-text="data.late_payment.report_metrics.lift_table[0].lift"></span> lebih hemat dibanding menghubungi acak).
                    </div>
                </div>

                <!-- Chart 2: Step Progression of Prediction Reliability (Line/Bar with Business Stage Labels) -->
                <div class="surface p-5 sm:p-6 flex flex-col">
                    <div class="pb-3.5 mb-4 border-b border-slate-100">
                        <h2 class="text-sm font-semibold text-slate-900">Peningkatan Kualitas Prediksi dari Riwayat Pelanggan</h2>
                        <p class="text-xs text-slate-500 mt-0.5">Setelah data pasca-kejadian (status notif &amp; denda) dibuang, riwayat kebiasaan bayar menaikkan ketepatan secara jujur.</p>
                    </div>
                    <div class="h-72"><canvas id="chartPredictionProgress"></canvas></div>
                    <div class="mt-3 text-[11px] text-slate-600 bg-slate-50 border border-slate-200/80 rounded-lg p-2.5">
                        <span class="font-semibold text-slate-900">Kenapa data notif &amp; denda tidak dipakai?</span> Karena denda baru muncul <em>setelah</em> pelanggan telat. Prediksi harus dilakukan <em>sebelum</em> jatuh tempo agar bisa dicegah.
                    </div>
                </div>
            </div>

            <div class="grid grid-cols-1 lg:grid-cols-2 gap-3.5">
                <!-- Business-Friendly Field Test Breakdown -->
                <div class="surface p-5 sm:p-6">
                    <div class="pb-3.5 mb-4 border-b border-slate-100">
                        <h2 class="text-sm font-semibold text-slate-900">Hasil Uji Coba pada 9.000 Tagihan Nyata</h2>
                        <p class="text-xs text-slate-500 mt-0.5">Perbandingan antara perkiraan sistem sebelum jatuh tempo dengan kenyataan pembayaran.</p>
                    </div>

                    <div class="grid grid-cols-2 gap-3">
                        <div class="p-4 rounded-lg bg-[#0b2240] text-white border border-[#0f5bb5]/40">
                            <div class="text-[11px] font-semibold text-sky-300">Tepat — Lancar Bayar</div>
                            <div class="text-[11px] text-slate-300 mt-0.5">Diprediksi lancar &amp; memang lunas</div>
                            <div class="text-2xl font-semibold font-mono tracking-tight mt-2.5" x-text="fmtNum(data.late_payment.report_metrics.confusion_matrix.tn)"></div>
                        </div>
                        <div class="p-4 rounded-lg bg-slate-50 text-slate-900 border border-slate-200">
                            <div class="text-[11px] font-semibold text-slate-700">Peringatan Dini (Aman)</div>
                            <div class="text-[11px] text-slate-500 mt-0.5">Ditandai waspada, ternyata lunas</div>
                            <div class="text-2xl font-semibold font-mono tracking-tight mt-2.5" x-text="fmtNum(data.late_payment.report_metrics.confusion_matrix.fp)"></div>
                        </div>
                        <div class="p-4 rounded-lg bg-slate-50 text-slate-900 border border-slate-200">
                            <div class="text-[11px] font-semibold text-amber-800">Belum Terdeteksi</div>
                            <div class="text-[11px] text-slate-500 mt-0.5">Diprediksi lancar, ternyata telat</div>
                            <div class="text-2xl font-semibold font-mono tracking-tight mt-2.5" x-text="fmtNum(data.late_payment.report_metrics.confusion_matrix.fn)"></div>
                        </div>
                        <div class="p-4 rounded-lg bg-sky-50 text-[#0b2240] border border-sky-200">
                            <div class="text-[11px] font-semibold text-[#0f5bb5]">Tepat Sasaran — Telat</div>
                            <div class="text-[11px] text-sky-800 mt-0.5">Diprediksi telat &amp; benar-benar telat</div>
                            <div class="text-2xl font-semibold font-mono tracking-tight mt-2.5" x-text="fmtNum(data.late_payment.report_metrics.confusion_matrix.tp)"></div>
                        </div>
                    </div>
                </div>

                <!-- Priority Segment Action Table -->
                <div class="surface p-5 sm:p-6">
                    <div class="pb-3.5 mb-4 border-b border-slate-100">
                        <h2 class="text-sm font-semibold text-slate-900">Panduan Skala Prioritas Penagihan Finance</h2>
                        <p class="text-xs text-slate-500 mt-0.5">Berapa banyak potensi tunggakan yang tertangkap jika tim fokus ke kelompok risiko teratas.</p>
                    </div>
                    <div class="overflow-x-auto">
                        <table class="w-full text-left text-xs border-collapse">
                            <thead>
                                <tr class="border-b border-slate-200 bg-slate-50/80 text-[11px] uppercase tracking-wider text-slate-500">
                                    <th class="py-2.5 px-3 font-semibold">Kelompok Prioritas</th>
                                    <th class="py-2.5 px-3 font-semibold">Kasus Tertangkap</th>
                                    <th class="py-2.5 px-3 font-semibold">Porsi Tunggakan</th>
                                    <th class="py-2.5 px-3 font-semibold text-right">Keunggulan vs Acak</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-slate-100 font-mono">
                                <template x-for="row in data.late_payment.report_metrics.lift_table" :key="row.top">
                                    <tr class="hover:bg-slate-50/80 transition-colors">
                                        <td class="py-3 px-3 font-sans font-semibold text-slate-900" x-text="'Top ' + row.top + ' Risiko Tertinggi'"></td>
                                        <td class="py-3 px-3 text-slate-600" x-text="row.caught + ' tagihan'"></td>
                                        <td class="py-3 px-3 text-slate-800 font-medium" x-text="(row.recall * 100).toFixed(1) + '%'"></td>
                                        <td class="py-3 px-3 text-right font-semibold text-[#0f5bb5]" x-text="row.lift"></td>
                                    </tr>
                                </template>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </section>

        <!-- =============================================================== -->
        <!-- TAB 2: ESTIMASI WAKTU PELUNASAN                                 -->
        <!-- =============================================================== -->
        <section x-show="activeTab === 'ttp'" x-cloak class="space-y-3.5">
            <div class="surface overflow-hidden">
                <div class="grid grid-cols-2 lg:grid-cols-4 divide-y lg:divide-y-0 divide-x divide-slate-200">
                    <div class="p-4 sm:p-5">
                        <div class="flex items-center justify-between gap-1.5">
                            <span class="text-[11px] font-medium text-slate-500">Riwayat Tagihan Lunas</span>
                            <button type="button" @click="openStatInfo('ttp_samples')" class="w-4 h-4 rounded-full text-slate-400 hover:text-[#0f5bb5] hover:bg-sky-50 inline-flex items-center justify-center shrink-0 cursor-pointer transition" title="Lihat penjelasan statistik"><svg class="w-4 h-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><path d="M9.09 9a3 3 0 0 1 5.83 1c0 2-3 3-3 3"/><path d="M12 17h.01"/></svg></button>
                        </div>
                        <div class="text-2xl font-semibold font-mono text-slate-950 mt-1.5" x-text="fmtNum(data.time_to_pay.samples)"></div>
                        <div class="text-[11px] text-slate-500 mt-1">Transaksi pelunasan terverifikasi</div>
                    </div>
                    <div class="p-4 sm:p-5">
                        <div class="flex items-center justify-between gap-1.5">
                            <span class="text-[11px] font-medium text-slate-500">Rata-rata Lama Pelunasan</span>
                            <button type="button" @click="openStatInfo('ttp_avg')" class="w-4 h-4 rounded-full text-slate-400 hover:text-[#0f5bb5] hover:bg-sky-50 inline-flex items-center justify-center shrink-0 cursor-pointer transition" title="Lihat penjelasan statistik"><svg class="w-4 h-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><path d="M9.09 9a3 3 0 0 1 5.83 1c0 2-3 3-3 3"/><path d="M12 17h.01"/></svg></button>
                        </div>
                        <div class="text-2xl font-semibold font-mono text-slate-950 mt-1.5">
                            <span x-text="Number(data.time_to_pay.avg_days).toFixed(1)"></span>
                            <span class="text-xs font-sans font-normal text-slate-500">hari</span>
                        </div>
                        <div class="text-[11px] text-slate-500 mt-1">Nilai tengah (median): <span class="font-mono text-slate-700" x-text="data.time_to_pay.median_days"></span> hari</div>
                    </div>
                    <div class="p-4 sm:p-5">
                        <div class="flex items-center justify-between gap-1.5">
                            <span class="text-[11px] font-medium text-slate-500">Rata-rata Selisih Prediksi</span>
                            <button type="button" @click="openStatInfo('ttp_mae')" class="w-4 h-4 rounded-full text-slate-400 hover:text-[#0f5bb5] hover:bg-sky-50 inline-flex items-center justify-center shrink-0 cursor-pointer transition" title="Lihat penjelasan statistik"><svg class="w-4 h-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><path d="M9.09 9a3 3 0 0 1 5.83 1c0 2-3 3-3 3"/><path d="M12 17h.01"/></svg></button>
                        </div>
                        <div class="text-2xl font-semibold font-mono text-[#0f5bb5] mt-1.5">
                            &plusmn;<span x-text="Number(data.time_to_pay.mae_days).toFixed(1)"></span>
                            <span class="text-xs font-sans font-normal text-slate-500">hari</span>
                        </div>
                        <div class="text-[11px] text-slate-500 mt-1">Akurat untuk estimasi arus kas mingguan</div>
                    </div>
                    <div class="p-4 sm:p-5">
                        <div class="flex items-center justify-between gap-1.5">
                            <span class="text-[11px] font-medium text-slate-500">Daya Jelaskan Pola Bayar</span>
                            <button type="button" @click="openStatInfo('ttp_r2')" class="w-4 h-4 rounded-full text-slate-400 hover:text-[#0f5bb5] hover:bg-sky-50 inline-flex items-center justify-center shrink-0 cursor-pointer transition" title="Lihat penjelasan statistik"><svg class="w-4 h-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><path d="M9.09 9a3 3 0 0 1 5.83 1c0 2-3 3-3 3"/><path d="M12 17h.01"/></svg></button>
                        </div>
                        <div class="text-2xl font-semibold font-mono text-slate-950 mt-1.5" x-text="(data.time_to_pay.r2 * 100).toFixed(1) + '%'"></div>
                        <div class="text-[11px] text-slate-500 mt-1">Pola durasi bayar konsisten tiap bulan</div>
                    </div>
                </div>
            </div>

            <div class="grid grid-cols-1 lg:grid-cols-2 gap-3.5">
                <div class="surface p-5 sm:p-6 flex flex-col">
                    <div class="pb-3.5 mb-4 border-b border-slate-100">
                        <h2 class="text-sm font-semibold text-slate-900">Sebaran Durasi Pelunasan Tagihan</h2>
                        <p class="text-xs text-slate-500 mt-0.5">Jumlah tagihan berdasarkan berapa hari pelanggan melunasi sejak tagihan diterbitkan.</p>
                    </div>
                    <div class="h-72"><canvas id="chartTtpDist"></canvas></div>
                    <div class="mt-3 text-[11px] text-slate-600 bg-slate-50 border border-slate-200/80 rounded-lg p-2.5">
                        <span class="font-semibold text-slate-900">Temuan Utama:</span> <span class="font-mono font-semibold text-[#0f5bb5]">78,4%</span> pelanggan (21.017 tagihan) melunasi di rentang <span class="font-semibold">hari ke-22 s.d. ke-45</span> (mendekati batas akhir siklus bulanan).
                    </div>
                </div>

                <div class="surface p-5 sm:p-6 flex flex-col">
                    <div class="pb-3.5 mb-4 border-b border-slate-100">
                        <h2 class="text-sm font-semibold text-slate-900">Kecepatan Pelunasan per Paket Internet</h2>
                        <p class="text-xs text-slate-500 mt-0.5">Diurutkan dari paket terendah (10 Mbps) ke tertinggi (35 Mbps) untuk memudahkan perbandingan.</p>
                    </div>
                    <div class="h-72"><canvas id="chartTtpBw"></canvas></div>
                    <div class="mt-3 text-[11px] text-slate-600 bg-slate-50 border border-slate-200/80 rounded-lg p-2.5">
                        <span class="font-semibold text-slate-900">Temuan Utama:</span> Paket <span class="font-semibold">10 Mbps</span> paling cepat lunas (rata-rata <span class="font-mono font-semibold">23,8 hari</span>), sedangkan paket lebih besar (<span class="font-semibold">30&ndash;35 Mbps</span>) cenderung bayar lebih mendekati akhir bulan (<span class="font-mono font-semibold">28,4&ndash;29,5 hari</span>).
                    </div>
                </div>
            </div>
        </section>

        <!-- =============================================================== -->
        <!-- TAB 3: PERUBAHAN PAKET (NAIK / TURUN PAKET)                     -->
        <!-- =============================================================== -->
        <section x-show="activeTab === 'tito'" x-cloak class="space-y-3.5">
            <div class="surface overflow-hidden">
                <div class="grid grid-cols-2 lg:grid-cols-4 divide-y lg:divide-y-0 divide-x divide-slate-200">
                    <div class="p-4 sm:p-5">
                        <div class="flex items-center justify-between gap-1.5">
                            <span class="text-[11px] font-medium text-slate-500">Total Pergantian Bulan</span>
                            <button type="button" @click="openStatInfo('tito_total')" class="w-4 h-4 rounded-full text-slate-400 hover:text-[#0f5bb5] hover:bg-sky-50 inline-flex items-center justify-center shrink-0 cursor-pointer transition" title="Lihat penjelasan statistik"><svg class="w-4 h-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><path d="M9.09 9a3 3 0 0 1 5.83 1c0 2-3 3-3 3"/><path d="M12 17h.01"/></svg></button>
                        </div>
                        <div class="text-2xl font-semibold font-mono text-slate-950 mt-1.5" x-text="fmtNum(data.package_tito.total_transitions)"></div>
                        <div class="text-[11px] text-slate-500 mt-1">95,9% bertahan di paket yang sama</div>
                    </div>
                    <div class="p-4 sm:p-5">
                        <div class="flex items-center justify-between gap-1.5">
                            <span class="text-[11px] font-medium text-slate-500">Naik Paket (Upgrade)</span>
                            <button type="button" @click="openStatInfo('tito_up')" class="w-4 h-4 rounded-full text-slate-400 hover:text-[#0f5bb5] hover:bg-sky-50 inline-flex items-center justify-center shrink-0 cursor-pointer transition" title="Lihat penjelasan statistik"><svg class="w-4 h-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><path d="M9.09 9a3 3 0 0 1 5.83 1c0 2-3 3-3 3"/><path d="M12 17h.01"/></svg></button>
                        </div>
                        <div class="text-2xl font-semibold font-mono text-[#0f5bb5] mt-1.5" x-text="fmtNum(data.package_tito.upgrade_count)"></div>
                        <div class="text-[11px] text-slate-500 mt-1">92,1% dari seluruh perubahan paket</div>
                    </div>
                    <div class="p-4 sm:p-5">
                        <div class="flex items-center justify-between gap-1.5">
                            <span class="text-[11px] font-medium text-slate-500">Turun Paket (Downgrade)</span>
                            <button type="button" @click="openStatInfo('tito_down')" class="w-4 h-4 rounded-full text-slate-400 hover:text-[#0f5bb5] hover:bg-sky-50 inline-flex items-center justify-center shrink-0 cursor-pointer transition" title="Lihat penjelasan statistik"><svg class="w-4 h-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><path d="M9.09 9a3 3 0 0 1 5.83 1c0 2-3 3-3 3"/><path d="M12 17h.01"/></svg></button>
                        </div>
                        <div class="text-2xl font-semibold font-mono text-amber-700 mt-1.5" x-text="fmtNum(data.package_tito.downgrade_count)"></div>
                        <div class="text-[11px] text-slate-500 mt-1">Hanya 7,9% dari perubahan paket</div>
                    </div>
                    <div class="p-4 sm:p-5">
                        <div class="flex items-center justify-between gap-1.5">
                            <span class="text-[11px] font-medium text-slate-500">Ketepatan Prediksi Paket</span>
                            <button type="button" @click="openStatInfo('tito_acc')" class="w-4 h-4 rounded-full text-slate-400 hover:text-[#0f5bb5] hover:bg-sky-50 inline-flex items-center justify-center shrink-0 cursor-pointer transition" title="Lihat penjelasan statistik"><svg class="w-4 h-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><path d="M9.09 9a3 3 0 0 1 5.83 1c0 2-3 3-3 3"/><path d="M12 17h.01"/></svg></button>
                        </div>
                        <div class="text-2xl font-semibold font-mono text-slate-950 mt-1.5" x-text="(data.package_tito.accuracy * 100).toFixed(1) + '%'"></div>
                        <div class="text-[11px] text-slate-500 mt-1">Siap jadi acuan target penawaran promo</div>
                    </div>
                </div>
            </div>

            <div class="grid grid-cols-1 lg:grid-cols-12 gap-3.5">
                <!-- Doughnut Chart: Upgrade vs Downgrade Composition -->
                <div class="surface p-5 sm:p-6 lg:col-span-5 flex flex-col">
                    <div class="pb-3.5 mb-4 border-b border-slate-100">
                        <h2 class="text-sm font-semibold text-slate-900">Komposisi Pelanggan yang Ganti Paket</h2>
                        <p class="text-xs text-slate-500 mt-0.5">Perbandingan langsung antara naik paket vs turun paket (total 1.105 kejadian).</p>
                    </div>
                    <div class="h-64 flex items-center justify-center"><canvas id="chartTitoRatio"></canvas></div>
                    <div class="mt-3 text-[11px] text-slate-600 bg-slate-50 border border-slate-200/80 rounded-lg p-2.5">
                        <span class="font-semibold text-slate-900">Peluang Bisnis:</span> Permintaan pelanggan sangat dominan ke arah <span class="font-semibold text-[#0f5bb5]">naik kecepatan (11,7&times; lebih banyak)</span> dibanding turun paket.
                    </div>
                </div>

                <!-- Horizontal Bar Chart: Top Migration Paths -->
                <div class="surface p-5 sm:p-6 lg:col-span-7 flex flex-col">
                    <div class="pb-3.5 mb-4 border-b border-slate-100">
                        <h2 class="text-sm font-semibold text-slate-900">Jalur Perpindahan Paket Terbanyak</h2>
                        <p class="text-xs text-slate-500 mt-0.5">Menunjukkan paket mana yang paling sering menjadi tangga upgrade pelanggan.</p>
                    </div>
                    <div class="h-64"><canvas id="chartTitoPaths"></canvas></div>
                    <div class="mt-3 text-[11px] text-slate-600 bg-slate-50 border border-slate-200/80 rounded-lg p-2.5">
                        <span class="font-semibold text-slate-900">Rekomendasi Sales:</span> Fokuskan promo upselling pada pelanggan <span class="font-semibold">15 Mbps &rarr; 20 Mbps</span> (405 kasus) dan <span class="font-semibold">10 Mbps &rarr; 15 Mbps</span> (282 kasus).
                    </div>
                </div>
            </div>
        </section>

        <!-- =============================================================== -->
        <!-- TAB 4: RETENSI & PENCEGAHAN BERHENTI BERLANGGANAN               -->
        <!-- =============================================================== -->
        <section x-show="activeTab === 'churn'" x-cloak class="space-y-3.5">
            <div class="surface overflow-hidden">
                <div class="grid grid-cols-2 lg:grid-cols-4 divide-y lg:divide-y-0 divide-x divide-slate-200">
                    <div class="p-4 sm:p-5">
                        <div class="flex items-center justify-between gap-1.5">
                            <span class="text-[11px] font-medium text-slate-500">Pelanggan Tetap Aktif</span>
                            <button type="button" @click="openStatInfo('churn_retained')" class="w-4 h-4 rounded-full text-slate-400 hover:text-[#0f5bb5] hover:bg-sky-50 inline-flex items-center justify-center shrink-0 cursor-pointer transition" title="Lihat penjelasan statistik"><svg class="w-4 h-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><path d="M9.09 9a3 3 0 0 1 5.83 1c0 2-3 3-3 3"/><path d="M12 17h.01"/></svg></button>
                        </div>
                        <div class="text-2xl font-semibold font-mono text-[#0f5bb5] mt-1.5" x-text="fmtNum(data.churn.retained_count)"></div>
                        <div class="text-[11px] text-slate-500 mt-1">39,1% dari total pelanggan historis</div>
                    </div>
                    <div class="p-4 sm:p-5">
                        <div class="flex items-center justify-between gap-1.5">
                            <span class="text-[11px] font-medium text-slate-500">Pelanggan Berhenti</span>
                            <button type="button" @click="openStatInfo('churn_lost')" class="w-4 h-4 rounded-full text-slate-400 hover:text-[#0f5bb5] hover:bg-sky-50 inline-flex items-center justify-center shrink-0 cursor-pointer transition" title="Lihat penjelasan statistik"><svg class="w-4 h-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><path d="M9.09 9a3 3 0 0 1 5.83 1c0 2-3 3-3 3"/><path d="M12 17h.01"/></svg></button>
                        </div>
                        <div class="text-2xl font-semibold font-mono text-rose-700 mt-1.5" x-text="fmtNum(data.churn.churn_count)"></div>
                        <div class="text-[11px] text-slate-500 mt-1">60,9% kumulatif sepanjang riwayat data</div>
                    </div>
                    <div class="p-4 sm:p-5">
                        <div class="flex items-center justify-between gap-1.5">
                            <span class="text-[11px] font-medium text-slate-500">Ketepatan Deteksi Risiko</span>
                            <button type="button" @click="openStatInfo('churn_auc')" class="w-4 h-4 rounded-full text-slate-400 hover:text-[#0f5bb5] hover:bg-sky-50 inline-flex items-center justify-center shrink-0 cursor-pointer transition" title="Lihat penjelasan statistik"><svg class="w-4 h-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><path d="M9.09 9a3 3 0 0 1 5.83 1c0 2-3 3-3 3"/><path d="M12 17h.01"/></svg></button>
                        </div>
                        <div class="text-2xl font-semibold font-mono text-slate-950 mt-1.5" x-text="(data.churn.roc_auc * 100).toFixed(1) + '%'"></div>
                        <div class="text-[11px] text-slate-500 mt-1">Sangat akurat mengenali tanda berhenti</div>
                    </div>
                    <div class="p-4 sm:p-5">
                        <div class="flex items-center justify-between gap-1.5">
                            <span class="text-[11px] font-medium text-slate-500">Keseimbangan Deteksi</span>
                            <button type="button" @click="openStatInfo('churn_f1')" class="w-4 h-4 rounded-full text-slate-400 hover:text-[#0f5bb5] hover:bg-sky-50 inline-flex items-center justify-center shrink-0 cursor-pointer transition" title="Lihat penjelasan statistik"><svg class="w-4 h-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><path d="M9.09 9a3 3 0 0 1 5.83 1c0 2-3 3-3 3"/><path d="M12 17h.01"/></svg></button>
                        </div>
                        <div class="text-2xl font-semibold font-mono text-slate-950 mt-1.5" x-text="(data.churn.f1 * 100).toFixed(1) + '%'"></div>
                        <div class="text-[11px] text-slate-500 mt-1">Minim salah sasaran saat retensi</div>
                    </div>
                </div>
            </div>

            <div class="grid grid-cols-1 lg:grid-cols-12 gap-3.5">
                <!-- Doughnut Chart: Retained vs Churned -->
                <div class="surface p-5 sm:p-6 lg:col-span-4 flex flex-col">
                    <div class="pb-3.5 mb-4 border-b border-slate-100">
                        <h2 class="text-sm font-semibold text-slate-900">Proporsi Pelanggan Aktif vs Berhenti</h2>
                        <p class="text-xs text-slate-500 mt-0.5">Dari 1.445 pelanggan dengan riwayat lengkap.</p>
                    </div>
                    <div class="h-64 flex items-center justify-center"><canvas id="chartChurnRatio"></canvas></div>
                </div>

                <!-- Horizontal Bar Chart: Plain-Language Business Drivers -->
                <div class="surface p-5 sm:p-6 lg:col-span-8 flex flex-col">
                    <div class="pb-3.5 mb-4 border-b border-slate-100">
                        <h2 class="text-sm font-semibold text-slate-900">Faktor Paling Memengaruhi Pelanggan Berhenti (%)</h2>
                        <p class="text-xs text-slate-500 mt-0.5">Indikator operasional utama yang paling kuat memberi sinyal sebelum pelanggan memutus layanan.</p>
                    </div>
                    <div class="h-64"><canvas id="chartChurnImp"></canvas></div>
                    <div class="mt-3 text-[11px] text-slate-600 bg-slate-50 border border-slate-200/80 rounded-lg p-2.5">
                        <span class="font-semibold text-slate-900">Aksi CS &amp; Finance:</span> Penurunan <span class="font-semibold">kedisiplinan bayar (45,9%)</span> dan <span class="font-semibold">tagihan yang berulang kali diterbitkan ulang (13,0%)</span> adalah sinyal terkuat pelanggan akan berhenti. Segera lakukan follow-up retensi sebelum isolir.
                    </div>
                </div>
            </div>
        </section>

        <!-- =============================================================== -->
        <!-- TAB 5: JADWAL PENGINGAT WHATSAPP OPTIMAL                        -->
        <!-- =============================================================== -->
        <section x-show="activeTab === 'schedule'" x-cloak class="space-y-3.5">
            <div class="surface overflow-hidden">
                <div class="grid grid-cols-1 sm:grid-cols-3 divide-y sm:divide-y-0 sm:divide-x divide-slate-200">
                    <div class="p-4 sm:p-5">
                        <div class="flex items-center justify-between gap-1.5">
                            <span class="text-[11px] font-medium text-slate-500">Ketepatan Prediksi Tanggal Bayar</span>
                            <button type="button" @click="openStatInfo('sched_acc')" class="w-4 h-4 rounded-full text-slate-400 hover:text-[#0f5bb5] hover:bg-sky-50 inline-flex items-center justify-center shrink-0 cursor-pointer transition" title="Lihat penjelasan statistik"><svg class="w-4 h-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><path d="M9.09 9a3 3 0 0 1 5.83 1c0 2-3 3-3 3"/><path d="M12 17h.01"/></svg></button>
                        </div>
                        <div class="text-2xl font-semibold font-mono text-[#0f5bb5] mt-1.5" x-text="data.notification_schedule.within_3days_pct + '%'"></div>
                        <div class="text-[11px] text-slate-500 mt-1">Tepat dalam rentang &plusmn;3 hari dari tanggal bayar aktual</div>
                    </div>
                    <div class="p-4 sm:p-5">
                        <div class="flex items-center justify-between gap-1.5">
                            <span class="text-[11px] font-medium text-slate-500">Konsentrasi Periode Gajian</span>
                            <button type="button" @click="openStatInfo('sched_payday')" class="w-4 h-4 rounded-full text-slate-400 hover:text-[#0f5bb5] hover:bg-sky-50 inline-flex items-center justify-center shrink-0 cursor-pointer transition" title="Lihat penjelasan statistik"><svg class="w-4 h-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><path d="M9.09 9a3 3 0 0 1 5.83 1c0 2-3 3-3 3"/><path d="M12 17h.01"/></svg></button>
                        </div>
                        <div class="text-2xl font-semibold font-mono text-slate-950 mt-1.5">75,5%</div>
                        <div class="text-[11px] text-slate-500 mt-1">Pelunasan terjadi di Tgl 1&ndash;5 (61,2%) &amp; Tgl 26&ndash;31 (14,2%)</div>
                    </div>
                    <div class="p-4 sm:p-5">
                        <div class="flex items-center justify-between gap-1.5">
                            <span class="text-[11px] font-medium text-slate-500">Strategi Operasional Disarankan</span>
                            <button type="button" @click="openStatInfo('sched_strategy')" class="w-4 h-4 rounded-full text-slate-400 hover:text-[#0f5bb5] hover:bg-sky-50 inline-flex items-center justify-center shrink-0 cursor-pointer transition" title="Lihat penjelasan statistik"><svg class="w-4 h-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><path d="M9.09 9a3 3 0 0 1 5.83 1c0 2-3 3-3 3"/><path d="M12 17h.01"/></svg></button>
                        </div>
                        <div class="text-sm font-semibold text-slate-900 mt-1.5">Kirim Pengingat WA Personal di H-1</div>
                        <div class="text-[11px] text-slate-500 mt-1">Hemat biaya WhatsApp API &amp; cegah pelanggan merasa dispam</div>
                    </div>
                </div>
            </div>

            <div class="surface p-5 sm:p-6">
                <div class="flex flex-col sm:flex-row sm:items-start sm:justify-between gap-2 pb-3.5 mb-4 border-b border-slate-100">
                    <div>
                        <h2 class="text-sm font-semibold text-slate-900">Pola Tanggal Kebiasaan Bayar Pelanggan dalam Sebulan</h2>
                        <p class="text-xs text-slate-500 mt-0.5">Warna biru menandai periode puncak gajian; arahkan kursor ke batang untuk melihat persentase kontribusi.</p>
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
                    <span class="font-semibold text-slate-900">Rekomendasi Penjadwalan:</span> Alih-alih mengirim broadcast massal ke seluruh pelanggan di tanggal yang sama (misal Tgl 6&ndash;10 yang responsnya hanya <span class="font-mono font-semibold">2,3%</span>), sistem menjadwalkan pengingat WA personal <strong>1 hari sebelum tanggal kebiasaan bayar masing-masing pelanggan</strong>.
                </div>
            </div>
        </section>

        <!-- =============================================================== -->
        <!-- TAB 6: DAFTAR PRIORITAS & REKOMENDASI PER PELANGGAN             -->
        <!-- =============================================================== -->
        <section x-show="activeTab === 'customers'" x-cloak class="space-y-3.5">
            <div class="surface overflow-hidden">
                <div class="p-4 sm:p-5 border-b border-slate-200 space-y-3">
                    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
                        <div>
                            <h2 class="text-sm font-semibold text-slate-900">Daftar Prioritas &amp; Rekomendasi Aksi per Pelanggan</h2>
                            <p class="text-xs text-slate-500 mt-0.5">
                                Menampilkan <span class="font-mono font-medium text-slate-700" x-text="filteredCustomers.length"></span> pelanggan dari 200 sampel aktif terbaru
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

                    <!-- Operational Quick Filter Chips -->
                    <div class="flex flex-wrap items-center gap-1.5 text-[11px]">
                        <button type="button" @click="custFilter = 'all'"
                                :class="custFilter === 'all' ? 'bg-[#0b2240] text-white border-[#0b2240]' : 'bg-white text-slate-600 border-slate-200 hover:bg-slate-50'"
                                class="px-2.5 py-1 rounded-md border font-medium cursor-pointer transition-colors">Semua Pelanggan</button>
                        <button type="button" @click="custFilter = 'late'"
                                :class="custFilter === 'late' ? 'bg-rose-700 text-white border-rose-700' : 'bg-white text-slate-600 border-slate-200 hover:bg-slate-50'"
                                class="px-2.5 py-1 rounded-md border font-medium cursor-pointer transition-colors">Prioritas Tagih (Risiko Telat &ge; 50%)</button>
                        <button type="button" @click="custFilter = 'churn'"
                                :class="custFilter === 'churn' ? 'bg-amber-600 text-white border-amber-600' : 'bg-white text-slate-600 border-slate-200 hover:bg-slate-50'"
                                class="px-2.5 py-1 rounded-md border font-medium cursor-pointer transition-colors">Rawan Berhenti (&ge; 60%)</button>
                        <button type="button" @click="custFilter = 'upgrade'"
                                :class="custFilter === 'upgrade' ? 'bg-[#0f5bb5] text-white border-[#0f5bb5]' : 'bg-white text-slate-600 border-slate-200 hover:bg-slate-50'"
                                class="px-2.5 py-1 rounded-md border font-medium cursor-pointer transition-colors">Peluang Naik Paket (&ge; 10%)</button>
                    </div>
                </div>

                <!-- Desktop Table -->
                <div class="hidden md:block overflow-x-auto">
                    <table class="w-full text-left text-xs border-collapse">
                        <thead>
                            <tr class="bg-slate-50/90 border-b border-slate-200 text-[10.5px] uppercase tracking-wider text-slate-500">
                                <th class="py-3 px-4 font-semibold whitespace-nowrap">ID Pelanggan</th>
                                <th class="py-3 px-4 font-semibold whitespace-nowrap">Paket &amp; Tagihan</th>
                                <th class="py-3 px-4 font-semibold whitespace-nowrap">Risiko Telat</th>
                                <th class="py-3 px-4 font-semibold whitespace-nowrap">Est. Lunas</th>
                                <th class="py-3 px-4 font-semibold whitespace-nowrap">Peluang Paket</th>
                                <th class="py-3 px-4 font-semibold whitespace-nowrap">Risiko Berhenti</th>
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
                                        <span class="inline-flex items-center gap-1 px-2.5 py-1 rounded-md text-[11px] font-semibold border whitespace-nowrap"
                                              :class="c.late_risk_pct >= 50
                                                  ? 'bg-rose-50 text-rose-800 border-rose-200'
                                                  : (c.late_risk_pct >= 25
                                                      ? 'bg-amber-50 text-amber-800 border-amber-200'
                                                      : 'bg-sky-50 text-[#0f5bb5] border-sky-200')">
                                            <span x-text="c.late_risk_pct >= 50 ? 'Tinggi' : (c.late_risk_pct >= 25 ? 'Sedang' : 'Rendah')"></span>
                                            <span class="font-mono font-normal opacity-80" x-text="c.late_risk_pct + '%'"></span>
                                        </span>
                                    </td>
                                    <td class="py-3 px-4 align-middle whitespace-nowrap font-mono font-medium text-slate-700" x-text="c.est_days_to_pay + ' hari'"></td>
                                    <td class="py-3 px-4 align-middle whitespace-nowrap font-mono text-[11px] leading-snug">
                                        <div class="text-[#0f5bb5] font-medium" x-text="'↑ Naik ' + c.upgrade_prob_pct + '%'"></div>
                                        <div class="text-amber-700 font-medium mt-0.5" x-text="'↓ Turun ' + c.downgrade_prob_pct + '%'"></div>
                                    </td>
                                    <td class="py-3 px-4 align-middle whitespace-nowrap">
                                        <span class="inline-flex items-center gap-1 px-2.5 py-1 rounded-md text-[11px] font-semibold border whitespace-nowrap"
                                              :class="c.churn_risk_pct >= 60
                                                  ? 'bg-rose-50 text-rose-800 border-rose-200'
                                                  : 'bg-slate-100 text-slate-700 border-slate-200'">
                                            <span x-text="c.churn_risk_pct >= 60 ? 'Waspada' : 'Aman'"></span>
                                            <span class="font-mono font-normal opacity-80" x-text="c.churn_risk_pct + '%'"></span>
                                        </span>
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
                        <div class="p-4 space-y-3 bg-white">
                            <div class="flex items-start justify-between gap-2">
                                <div>
                                    <div class="font-mono font-semibold text-sm text-slate-950" x-text="c.customer_id"></div>
                                    <div class="text-[11px] text-slate-500 font-mono mt-0.5" x-text="c.paket + ' · Rp ' + fmtNum(c.total_layanan)"></div>
                                </div>
                                <span class="px-2 py-1 rounded bg-[#0b2240] text-white font-mono font-medium text-[10px] shrink-0"
                                      x-text="'WA Tgl ' + c.recommended_notif_day"></span>
                            </div>
                            <div class="grid grid-cols-2 gap-3 text-[11px] pt-2.5 border-t border-slate-100">
                                <div>
                                    <span class="text-slate-400 block text-[10px]">Risiko Telat Bayar</span>
                                    <span class="font-mono font-semibold" :class="c.late_risk_pct >= 50 ? 'text-rose-700' : 'text-[#0f5bb5]'" x-text="(c.late_risk_pct >= 50 ? 'Tinggi ' : 'Rendah ') + '(' + c.late_risk_pct + '%)'"></span>
                                </div>
                                <div>
                                    <span class="text-slate-400 block text-[10px]">Perkiraan Lunas</span>
                                    <span class="font-mono font-medium text-slate-800" x-text="c.est_days_to_pay + ' hari'"></span>
                                </div>
                                <div>
                                    <span class="text-slate-400 block text-[10px]">Peluang Ganti Paket</span>
                                    <span class="font-mono font-medium text-slate-700" x-text="'Naik ' + c.upgrade_prob_pct + '% · Turun ' + c.downgrade_prob_pct + '%'"></span>
                                </div>
                                <div>
                                    <span class="text-slate-400 block text-[10px]">Risiko Berhenti</span>
                                    <span class="font-mono font-semibold" :class="c.churn_risk_pct >= 60 ? 'text-rose-700' : 'text-slate-700'" x-text="(c.churn_risk_pct >= 60 ? 'Waspada ' : 'Aman ') + '(' + c.churn_risk_pct + '%)'"></span>
                                </div>
                            </div>
                        </div>
                    </template>
                </div>
            </div>
        </section>

        </main>
    </div>

    <!-- Popup Info Statistik -->
    <div x-show="statModal"
         x-transition.opacity
         x-cloak
         @keydown.escape.window="statModal = null"
         @click="statModal = null"
         class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-slate-950/50 backdrop-blur-[1px]">
        <div @click.stop
             x-transition
             class="w-full max-w-md bg-white rounded-2xl border border-slate-200 shadow-2xl overflow-hidden">
            <div class="px-5 py-4 bg-gradient-to-r from-[#0b2240] to-[#0f5bb5] text-white flex items-start justify-between gap-3">
                <div class="min-w-0">
                    <div class="text-[10px] font-semibold uppercase tracking-wider text-sky-200/90" x-text="statModal?.category || 'Penjelasan Statistik'"></div>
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
                <div>
                    <div class="text-[11px] font-semibold uppercase tracking-wider text-slate-500 mb-1">Sumber &amp; Cara Hitung</div>
                    <p x-text="statModal?.source"></p>
                </div>
                <div class="p-3 rounded-lg bg-sky-50/80 border border-sky-200/80 text-[#0b2240]">
                    <div class="text-[10px] font-semibold uppercase tracking-wider text-[#0f5bb5] mb-1">Manfaat &amp; Aksi Operasional</div>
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
                category: 'Ringkasan Dataset',
                title: 'Total Tagihan Dianalisis',
                value: '28.510 tagihan (95,4% Lunas)',
                meaning: 'Jumlah seluruh riwayat tagihan layanan internet yang sudah dibersihkan dari duplikasi dan data rusak, berasal dari 1.465 pelanggan dengan total nilai transaksi Rp 5,93 Miliar.',
                source: 'Dihitung dari tabel riwayat tagihan layanan setelah pembersihan data (27.183 lunas dan 1.327 belum bayar).',
                action: 'Menjadi dasar kesehatan penagihan perusahaan secara menyeluruh sebelum masuk ke analisis risiko per pelanggan.'
            },
            ov_late: {
                category: 'Prioritas Penagihan',
                title: 'Efektivitas Prioritas Tagih (Top 5%)',
                value: '4,2× lebih tepat dari acak',
                meaning: 'Jika tim Finance hanya menghubungi 5% pelanggan dengan skor risiko tertinggi, jumlah kasus tunggakan yang berhasil dicegah 4,2 kali lebih banyak dibanding memilih pelanggan secara acak.',
                source: 'Diukur dari pengujian temporal pada 9.000+ tagihan nyata menggunakan model ensemble berbasis riwayat bayar (53 kasus tunggakan tertangkap dari kelompok Top 5% risiko).',
                action: 'Fokuskan telepon/WA pengingat lebih dulu ke daftar prioritas teratas agar tenaga admin lebih hemat dan tepat sasaran.'
            },
            ov_ttp: {
                category: 'Arus Kas (Cashflow)',
                title: 'Rata-rata Waktu Pelunasan',
                value: '25,4 hari (±1,6 hari)',
                meaning: 'Rata-rata pelanggan melunasi tagihan sekitar 25 hari setelah invoice diterbitkan, dengan rata-rata selisih perkiraan sistem hanya sekitar 1,6 hari dari tanggal bayar sebenarnya.',
                source: 'Dihitung dari 26.808 transaksi lunas menggunakan riwayat kecepatan bayar historis masing-masing pelanggan.',
                action: 'Membantu manajemen memproyeksikan kapan kas masuk terbesar diterima setiap minggu dan bulan.'
            },
            ov_tito: {
                category: 'Pertumbuhan Paket',
                title: 'Pelanggan Naik Paket (Upgrade)',
                value: '1.018 upgrade (Akurasi 97,7%)',
                meaning: 'Dari seluruh pelanggan yang mengganti kecepatan internet antar bulan, lebih dari 92% memilih naik ke paket lebih tinggi dan hanya 87 kasus yang turun paket.',
                source: 'Dihitung dari 27.045 perpindahan siklus tagihan bulanan dengan ketepatan prediksi model 97,7% (bebas kebocoran data).',
                action: 'Peluang besar bagi tim Sales untuk menawarkan promo naik paket terutama dari 10–15 Mbps ke 20 Mbps.'
            },
            ov_sched: {
                category: 'Penjadwalan WA Personal',
                title: 'Ketepatan Jadwal Pengingat WA',
                value: '83,6% tepat (±3 hari)',
                meaning: 'Sebanyak 83,6% prediksi tanggal kebiasaan bayar pelanggan meleset paling jauh 3 hari dari tanggal pelunasan aslinya (rata-rata selisih hanya 1,5 hari), dan 75,5% pelunasan terkumpul di periode gajian.',
                source: 'Dipelajari menggunakan pemodelan siklus melingkar 30 hari dari pola tanggal bayar historis tiap pelanggan.',
                action: 'Jadwalkan pengingat WA personal di H-1 tanggal kebiasaan bayar pelanggan untuk mengurangi blast massal yang tidak efektif.'
            },
            late_top5: {
                category: 'Risiko Telat Bayar',
                title: 'Efektivitas Fokus Top 5%',
                value: '4,2× lebih efektif (20,9% tunggakan)',
                meaning: 'Menghubungi hanya 5% pelanggan dengan risiko tertinggi sudah menjangkau 20,9% dari seluruh tagihan bermasalah.',
                source: 'Perbandingan porsi tunggakan yang tertangkap oleh model ensemble (20,9%) dibanding penagihan acak (5%).',
                action: 'Ideal untuk tim penagihan kecil yang ingin hasil maksimal dengan jumlah panggilan minimal.'
            },
            late_top30: {
                category: 'Risiko Telat Bayar',
                title: 'Cakupan Fokus Top 30%',
                value: '54,7% kasus telat tertangani',
                meaning: 'Dengan memprioritaskan 30% pelanggan berisiko teratas, lebih dari separuh seluruh potensi keterlambatan bayar sudah terdeteksi sebelum jatuh tempo.',
                source: 'Hasil evaluasi kumulatif uji temporal (139 dari 254 kasus telat berada di Top 30%).',
                action: 'Gunakan batas Top 30% saat kapasitas tim penagihan sedang longgar untuk menekan angka tunggakan bulanan.'
            },
            late_churn: {
                category: 'Risiko Telat Bayar',
                title: 'Korelasi Tunggakan & Berhenti',
                value: '87,6% tagihan terakhir',
                meaning: 'Hampir 9 dari 10 tagihan yang tidak dibayar ternyata merupakan tagihan terakhir pelanggan sebelum berhenti berlangganan.',
                source: 'Analisis historis 1.327 tagihan tidak bayar terhadap status kelanjutan langganan bulan berikutnya.',
                action: 'Jangan hanya menagih secara kaku — tanyakan apakah ada kendala jaringan atau harga agar pelanggan tidak berhenti.'
            },
            late_auc: {
                category: 'Kualitas Prediksi',
                title: 'Daya Pembeda Risiko',
                value: '66,8% (Ensemble Uji Temporal)',
                meaning: 'Mengukur seberapa baik model ensemble mengurutkan pelanggan berisiko telat di atas pelanggan yang lancar bayar sebelum tanggal jatuh tempo.',
                source: 'Skor pengujian murni lintas waktu (data latih s.d. Jun 2025, uji Jul 2025–Sep 2026) tanpa data pasca-kejadian.',
                action: 'Gunakan skor ini sebagai peringkat prioritas (ranking) penagihan, bukan hukuman otomatis.'
            },
            ttp_samples: {
                category: 'Estimasi Waktu Lunas',
                title: 'Riwayat Tagihan Lunas',
                value: '26.808 transaksi',
                meaning: 'Jumlah transaksi lunas dengan catatan waktu terbit dan waktu bayar yang valid untuk menghitung kecepatan pelunasan.',
                source: 'Disaring dari total 27.183 tagihan lunas dengan mengeluarkan catatan tanggal anomali.',
                action: 'Semakin banyak riwayat yang tercatat rapi, semakin akurat perkiraan arus kas bulanan.'
            },
            ttp_avg: {
                category: 'Estimasi Waktu Lunas',
                title: 'Rata-rata Lama Pelunasan',
                value: '25,4 hari (Median 29 hari)',
                meaning: 'Rata-rata uang masuk diterima 25,4 hari setelah invoice diterbitkan, sementara separuh pelanggan membayar di hari ke-29 atau lebih.',
                source: 'Selisih hari antara tanggal terbit invoice dan tanggal pelunasan pada 26.808 transaksi.',
                action: 'Gunakan angka 25–29 hari sebagai patokan siklus kas masuk (cash-in cycle) operasional.'
            },
            ttp_mae: {
                category: 'Estimasi Waktu Lunas',
                title: 'Rata-rata Selisih Prediksi',
                value: '±1,6 hari',
                meaning: 'Rata-rata jarak antara tanggal lunas yang diperkirakan sistem dengan tanggal pelanggan benar-benar membayar hanya sekitar 1,6 hari.',
                source: 'Selisih absolut rata-rata pada data uji setelah menambahkan fitur riwayat kecepatan bayar tiap pelanggan.',
                action: 'Sangat presisi untuk membantu tim Finance menyusun proyeksi kas masuk mingguan.'
            },
            ttp_r2: {
                category: 'Estimasi Waktu Lunas',
                title: 'Daya Jelaskan Pola Bayar',
                value: '72,4%',
                meaning: 'Sebanyak 72,4% variasi cepat-lambatnya pelanggan melunasi tagihan dapat dijelaskan dari pola riwayat dan paket langganannya.',
                source: 'Skor kecocokan model estimasi durasi pelunasan terhadap data uji.',
                action: 'Menunjukkan kebiasaan bayar pelanggan cukup konsisten dari bulan ke bulan.'
            },
            tito_total: {
                category: 'Perubahan Paket',
                title: 'Total Pergantian Bulan',
                value: '27.045 siklus',
                meaning: 'Jumlah pasangan tagihan bulan-ke-bulan yang diamati untuk melihat apakah pelanggan bertahan, naik paket, atau turun paket.',
                source: 'Perbandingan paket bulan berjalan terhadap paket bulan sebelumnya pada pelanggan yang sama.',
                action: '95,9% pelanggan cenderung tetap di paket lama, sehingga penawaran upgrade perlu menargetkan segmen yang tepat.'
            },
            tito_up: {
                category: 'Perubahan Paket',
                title: 'Naik Paket (Upgrade)',
                value: '1.018 kejadian (92,1%)',
                meaning: 'Total kejadian pelanggan meningkatkan kapasitas bandwidth ke paket yang lebih tinggi sepanjang periode data.',
                source: 'Transisi antar bulan dengan kecepatan paket baru lebih besar dari bulan sebelumnya.',
                action: 'Prioritaskan kampanye upselling ke pengguna 10 Mbps & 15 Mbps yang riwayat bayarnya lancar.'
            },
            tito_down: {
                category: 'Perubahan Paket',
                title: 'Turun Paket (Downgrade)',
                value: '87 kejadian (7,9%)',
                meaning: 'Total kejadian pelanggan menurunkan kapasitas bandwidth ke paket yang lebih murah.',
                source: 'Transisi antar bulan dengan kecepatan paket baru lebih kecil dari bulan sebelumnya.',
                action: 'Pelanggan dengan peluang turun paket tinggi sebaiknya dihubungi CS untuk menjaga kepuasan sebelum mereka berhenti total.'
            },
            tito_acc: {
                category: 'Perubahan Paket',
                title: 'Ketepatan Prediksi Paket',
                value: '97,7%',
                meaning: 'Tingkat ketepatan sistem dalam memprediksi apakah pelanggan akan tetap, naik paket, atau turun paket di bulan berikutnya.',
                source: 'Persentase tebakan benar pada data uji menggunakan fitur riwayat bulan sebelumnya (bebas bocoran data).',
                action: 'Dapat dipakai langsung oleh tim Sales untuk memilih target penawaran promo naik paket.'
            },
            churn_retained: {
                category: 'Retensi Pelanggan',
                title: 'Pelanggan Tetap Aktif',
                value: '565 pelanggan (39,1%)',
                meaning: 'Jumlah pelanggan dari dataset historis yang masih terus aktif berlangganan hingga akhir periode pengamatan.',
                source: 'Pelanggan yang tetap memiliki tagihan aktif pada periode terbaru.',
                action: 'Pertahankan kualitas layanan dan apresiasi pelanggan loyal agar tingkat retensi terus meningkat.'
            },
            churn_lost: {
                category: 'Retensi Pelanggan',
                title: 'Pelanggan Berhenti',
                value: '880 pelanggan (60,9%)',
                meaning: 'Akumulasi seluruh pelanggan yang pernah berhenti berlangganan sepanjang seluruh rentang tahun data historis.',
                source: 'Pelanggan yang sudah tidak lagi memiliki tagihan pada bulan-bulan terakhir periode pengamatan.',
                action: 'Pelajari faktor pendorongnya (kedisiplinan bayar & tagihan terbit ulang) untuk mencegah kehilangan pelanggan baru.'
            },
            churn_auc: {
                category: 'Retensi Pelanggan',
                title: 'Ketepatan Deteksi Risiko Berhenti',
                value: '99,5%',
                meaning: 'Kemampuan sistem membedakan pelanggan yang akan tetap aktif dengan pelanggan yang berisiko berhenti berlangganan.',
                source: 'Evaluasi pemisahan risiko pada 1.445 pelanggan dengan riwayat tagihan matang.',
                action: 'Segera tindak lanjuti pelanggan berstatus "Waspada" di menu Rekomendasi Pelanggan.'
            },
            churn_f1: {
                category: 'Retensi Pelanggan',
                title: 'Keseimbangan Deteksi',
                value: '98,0%',
                meaning: 'Menunjukkan sistem tidak hanya tajam menangkap pelanggan yang akan berhenti, tetapi juga sangat jarang salah menandai pelanggan yang aman.',
                source: 'Kombinasi ketepatan dan cakupan deteksi pada pengujian data retensi.',
                action: 'Tim CS bisa langsung memercayai daftar "Rawan Berhenti" tanpa membuang waktu menghubungi pelanggan yang tidak bermasalah.'
            },
            sched_acc: {
                category: 'Jadwal Pengingat WA',
                title: 'Ketepatan Prediksi Tanggal Bayar',
                value: '83,6% (rentang ±3 hari)',
                meaning: 'Lebih dari 8 dari 10 transaksi berhasil diprediksi tanggal bayarnya dalam jarak maksimal 3 hari dari tanggal pelunasan aktual.',
                source: 'Pengujian model siklus melingkar 30 hari terhadap 26.808 transaksi historis (rata-rata selisih hanya 1,5 hari).',
                action: 'Gunakan tanggal prediksi ini sebagai acuan pengiriman pengingat WA personal di H-1.'
            },
            sched_payday: {
                category: 'Jadwal Pengingat WA',
                title: 'Konsentrasi Periode Gajian',
                value: '75,5% pelunasan',
                meaning: 'Tiga perempat dari seluruh pembayaran pelanggan terkumpul di awal bulan (Tgl 1–5: 61,2%) dan akhir bulan (Tgl 26–31: 14,2%).',
                source: 'Agregasi tanggal pelunasan aktual dari 26.808 tagihan lunas.',
                action: 'Hindari blast massal di Tgl 6–10 (respons hanya 2,3%) dan fokuskan pengingat di sekitar periode gajian.'
            },
            sched_strategy: {
                category: 'Jadwal Pengingat WA',
                title: 'Strategi Pengingat WA Personal (H-1)',
                value: 'Personal di H-1 kebiasaan bayar',
                meaning: 'Setiap pelanggan menerima pesan pengingat 1 hari sebelum tanggal biasanya ia melunasi tagihan, bukan disamaratakan ke semua pelanggan.',
                source: 'Rekomendasi operasional dari kombinasi pola gajian dan prediksi tanggal bayar per pelanggan.',
                action: 'Mengurangi risiko nomor WA diblokir/dianggap spam sekaligus menekan biaya pengiriman pesan WhatsApp Business API.'
            }
        },
        openStatInfo(key) {
            this.statModal = this.statInfos[key] || null;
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
                about: 'Menyajikan gambaran besar performa pembayaran dari 28.510 tagihan bersih (1.465 pelanggan, total omzet Rp 5,93 Miliar) agar manajemen langsung melihat tren pelunasan, rasio tunggakan, dan 5 fokus perbaikan operasional.',
                insights: [
                    'Tingkat pelunasan bulanan stabil di 95%–98%, namun rasio tunggakan perlahan naik ke 4,8% sehingga penagihan terarah perlu diutamakan.',
                    'Menghubungi Top 5% pelanggan berisiko tinggi 4,2x lebih efektif dibanding penagihan acak.',
                    '75,5% pelunasan terjadi di periode gajian (awal & akhir bulan), sehingga pengingat WA sebaiknya dijadwalkan personal.'
                ]
            },
            late: {
                title: '1. Prioritas Penagihan & Risiko Keterlambatan Bayar',
                about: 'Membantu tim Finance menentukan urutan pelanggan yang paling berisiko menunggak sebelum jatuh tempo, sehingga tenaga penagihan fokus ke pelanggan yang benar-benar membutuhkan follow-up.',
                insights: [
                    'Fokus ke 20% pelanggan berisiko tertinggi sudah menjangkau 46,1% dari seluruh potensi tunggakan.',
                    'Data pasca-kejadian (status kirim notif & denda) tidak dipakai agar prediksi murni bekerja sebelum jatuh tempo.',
                    '87,6% tagihan tidak bayar merupakan sinyal terakhir sebelum pelanggan berhenti — penagihan dini juga menjaga retensi.'
                ]
            },
            ttp: {
                title: '2. Estimasi Lama Waktu Pelunasan Tagihan',
                about: 'Memperkirakan berapa hari pelanggan melunasi tagihan sejak invoice terbit, membantu manajemen keuangan memproyeksikan arus kas masuk (cashflow) mingguan dan bulanan.',
                insights: [
                    'Rata-rata pelunasan berada di 25,4 hari (nilai tengah 29 hari) dengan rata-rata selisih estimasi hanya ±1,6 hari.',
                    'Sebanyak 78,4% tagihan dilunasi pada hari ke-22 sampai ke-45 sejak tagihan diterbitkan.',
                    'Pelanggan paket 10 Mbps cenderung melunasi lebih cepat (23,8 hari) dibanding paket 30–35 Mbps (28,4–29,5 hari).'
                ]
            },
            tito: {
                title: '3. Analisis Perubahan Paket (Naik / Turun Kecepatan)',
                about: 'Memetakan pola perpindahan paket internet pelanggan antar bulan untuk menemukan peluang penawaran naik paket (upselling) sekaligus mengantisipasi penurunan paket.',
                insights: [
                    'Dari 1.105 kejadian ganti paket, 92,1% (1.018 kasus) adalah naik paket dan hanya 7,9% (87 kasus) turun paket.',
                    'Jalur upgrade tersibuk adalah 15 Mbps ke 20 Mbps (405x) dan 10 Mbps ke 15 Mbps (282x).',
                    'Tim Sales dapat menargetkan promo upgrade secara khusus ke segmen pelanggan 10–15 Mbps yang aktif.'
                ]
            },
            churn: {
                title: '4. Deteksi Dini & Pencegahan Pelanggan Berhenti',
                about: 'Mengidentifikasi faktor operasional utama yang memicu pelanggan berhenti berlangganan agar tim CS dan NOC dapat melakukan pencegahan lebih awal.',
                insights: [
                    'Ketepatan sistem mengenali pelanggan berisiko berhenti mencapai 99,5%.',
                    'Faktor paling dominan adalah penurunan kedisiplinan bayar (45,9%) dan tagihan yang berulang kali diterbitkan ulang (13,0%).',
                    'Pelanggan dengan tanda-tanda ini perlu segera dihubungi tim CS untuk pengecekan kendala layanan atau opsi paket.'
                ]
            },
            schedule: {
                title: '5. Jadwal Pengiriman Pengingat WhatsApp Optimal',
                about: 'Memetakan tanggal kebiasaan bayar masing-masing pelanggan (mengikuti pola gajian) agar pengingat WhatsApp dikirim di waktu paling efektif (H-1) tanpa mengganggu pelanggan.',
                insights: [
                    '83,6% jadwal bayar pelanggan berhasil diprediksi tepat dalam rentang ±3 hari (rata-rata selisih hanya 1,5 hari).',
                    'Puncak pelunasan terjadi di Tgl 1–5 (61,2%) dan Tgl 26–31 (14,2%), sedangkan Tgl 6–10 sangat rendah (2,3%).',
                    'Pengiriman personal di H-1 menghemat biaya WhatsApp Business API sekaligus meningkatkan respons bayar.'
                ]
            },
            customers: {
                title: 'Daftar Prioritas & Rekomendasi Aksi per Pelanggan',
                about: 'Menggabungkan seluruh hasil analisis ke dalam daftar kerja harian yang bisa langsung dipakai tim Finance, CS, dan Sales lengkap dengan filter cepat prioritas.',
                insights: [
                    'Gunakan filter "Prioritas Tagih" untuk langsung melihat pelanggan dengan risiko telat bayar tinggi.',
                    'Gunakan filter "Rawan Berhenti" untuk tindakan retensi tim CS.',
                    'Kolom "Jadwal Kirim WA Terbaik" memberi tanggal spesifik H-1 yang paling cocok untuk tiap pelanggan.'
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
            let list = this.data.customers || [];
            if (this.custFilter === 'late') {
                list = list.filter(c => Number(c.late_risk_pct) >= 50);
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

            // ---------------------------------------------------------------
            // TAB 0: COMBO CHART (Bar: Tagihan Lunas + Line: % Belum Bayar)
            // ---------------------------------------------------------------
            if (tab === 'overview') {
                const t = this.data.monthly_trend;
                new Chart(document.getElementById('chartMonthlyTrend'), {
                    type: 'bar',
                    data: {
                        labels: t.map(x => x.label),
                        datasets: [
                            {
                                type: 'bar',
                                label: 'Tagihan Lunas',
                                data: t.map(x => x.paid),
                                backgroundColor: t.map((x, idx) => idx === t.length - 1 ? '#94a3b8' : '#0f5bb5'),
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
                                        const note = idx === t.length - 1 ? '\n(Periode berjalan, belum jatuh tempo)' : '';
                                        return `Belum Bayar: ${row.unpaid} tagihan (${row.unpaid_pct}%)${note}`;
                                    }
                                }
                            }
                        },
                        scales: {
                            x: {
                                grid: { display: false },
                                border: { color: '#cbd5e1' },
                                ticks: { font: TICK_FONT }
                            },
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
                                max: 100,
                                title: { display: true, text: 'Belum Bayar (%)', font: { size: 11, weight: '600' }, color: '#be123c' },
                                grid: { drawOnChartArea: false },
                                border: { display: false },
                                ticks: { font: TICK_FONT, color: '#be123c', callback: v => v + '%' }
                            }
                        }
                    }
                });
            }

            // ---------------------------------------------------------------
            // TAB 1: CUMULATIVE GAIN CURVE + PREDICTION IMPROVEMENT LINE
            // ---------------------------------------------------------------
            if (tab === 'late') {
                const lift = this.data.late_payment.report_metrics.lift_table;
                const labels = ['0%', ...lift.map(r => 'Top ' + r.top)];
                const modelCapture = [0, ...lift.map(r => Number((r.recall * 100).toFixed(1)))];
                const randomCapture = [0, ...lift.map(r => parseFloat(r.top))];

                new Chart(document.getElementById('chartLiftCurve'), {
                    type: 'line',
                    data: {
                        labels,
                        datasets: [
                            {
                                label: 'Prioritas Sistem (% Tunggakan Tertangkap)',
                                data: modelCapture,
                                borderColor: '#0f5bb5',
                                backgroundColor: 'rgba(15, 91, 181, 0.14)',
                                fill: true,
                                borderWidth: 2.5,
                                pointRadius: 4.5,
                                pointBackgroundColor: '#0f5bb5',
                                tension: 0.25
                            },
                            {
                                label: 'Penagihan Acak (Tanpa Prioritas)',
                                data: randomCapture,
                                borderColor: '#94a3b8',
                                borderDash: [6, 5],
                                borderWidth: 2,
                                pointRadius: 3,
                                pointBackgroundColor: '#94a3b8',
                                fill: false
                            }
                        ]
                    },
                    options: {
                        responsive: true,
                        maintainAspectRatio: false,
                        interaction: { mode: 'index', intersect: false },
                        plugins: {
                            legend: { position: 'bottom', labels: { boxWidth: 12, font: { size: 11 } } },
                            tooltip: {
                                callbacks: {
                                    label: ctx => `${ctx.dataset.label}: ${ctx.parsed.y}%`
                                }
                            }
                        },
                        scales: {
                            x: {
                                title: { display: true, text: 'Porsi Pelanggan yang Dihubungi', font: { size: 11, weight: '600' } },
                                grid: { display: false },
                                border: { color: '#cbd5e1' },
                                ticks: { font: TICK_FONT }
                            },
                            y: {
                                min: 0,
                                max: 70,
                                title: { display: true, text: '% Potensi Tunggakan Tertangkap', font: { size: 11, weight: '600' } },
                                grid: { color: GRID_COLOR, borderDash: [3, 3] },
                                border: { display: false },
                                ticks: { font: TICK_FONT, callback: v => v + '%' }
                            }
                        }
                    }
                });

                new Chart(document.getElementById('chartPredictionProgress'), {
                    type: 'bar',
                    data: {
                        labels: [
                            'Data Dasar Tagihan',
                            '+ Riwayat Kebiasaan Bayar',
                            '+ Penyesuaian Model Final'
                        ],
                        datasets: [{
                            label: 'Daya Pembeda Risiko (%)',
                            data: [60.9, 64.3, 68.9],
                            backgroundColor: ['#94a3b8', '#45bfd0', '#0f5bb5'],
                            borderRadius: 6,
                            barThickness: 38
                        }]
                    },
                    options: {
                        responsive: true,
                        maintainAspectRatio: false,
                        plugins: {
                            legend: { display: false },
                            tooltip: {
                                callbacks: {
                                    label: ctx => `Skor Ketepatan Peringkat Risiko: ${ctx.parsed.y}%`
                                }
                            }
                        },
                        scales: {
                            x: {
                                grid: { display: false },
                                border: { color: '#cbd5e1' },
                                ticks: { font: { size: 11, weight: '500' } }
                            },
                            y: {
                                min: 50,
                                max: 75,
                                title: { display: true, text: 'Daya Pembeda Risiko (%)', font: { size: 11, weight: '600' } },
                                grid: { color: GRID_COLOR, borderDash: [3, 3] },
                                border: { display: false },
                                ticks: { font: TICK_FONT, callback: v => v + '%' }
                            }
                        }
                    }
                });
            }

            // ---------------------------------------------------------------
            // TAB 2: DISTRIBUTION HISTOGRAM + SORTED HORIZONTAL BAR BY PAKET
            // ---------------------------------------------------------------
            if (tab === 'ttp') {
                const dist = this.data.time_to_pay.distribution;
                const totalDist = dist.reduce((s, x) => s + Number(x.count || 0), 0) || 1;
                new Chart(document.getElementById('chartTtpDist'), {
                    type: 'bar',
                    data: {
                        labels: dist.map(x => x.label),
                        datasets: [{
                            label: 'Jumlah Tagihan',
                            data: dist.map(x => x.count),
                            backgroundColor: dist.map((x, i) => i === dist.length - 1 ? '#0f5bb5' : '#64748b'),
                            borderRadius: 5,
                            barPercentage: 0.65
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
                            x: {
                                title: { display: true, text: 'Rentang Waktu Pelunasan', font: { size: 11, weight: '600' } },
                                grid: { display: false },
                                border: { color: '#cbd5e1' },
                                ticks: { font: TICK_FONT }
                            },
                            y: {
                                title: { display: true, text: 'Jumlah Tagihan', font: { size: 11, weight: '600' } },
                                grid: { color: GRID_COLOR, borderDash: [3, 3] },
                                border: { display: false },
                                ticks: { font: TICK_FONT }
                            }
                        }
                    }
                });

                // Sort bandwidth numerically (10 -> 15 -> 20 -> 25 -> 30 -> 35 Mbps)
                const bw = [...this.data.time_to_pay.by_bandwidth].sort((a, b) => {
                    return (parseFloat(a.bw) || 0) - (parseFloat(b.bw) || 0);
                });
                new Chart(document.getElementById('chartTtpBw'), {
                    type: 'bar',
                    data: {
                        labels: bw.map(x => x.bw),
                        datasets: [{
                            label: 'Rata-rata Hari Lunas',
                            data: bw.map(x => Number(Number(x.avg_days).toFixed(1))),
                            backgroundColor: '#0b2240',
                            borderRadius: 4,
                            barThickness: 22
                        }]
                    },
                    options: {
                        indexAxis: 'y',
                        responsive: true,
                        maintainAspectRatio: false,
                        plugins: {
                            legend: { display: false },
                            tooltip: {
                                callbacks: {
                                    label: ctx => {
                                        const row = bw[ctx.dataIndex];
                                        return `Rata-rata ${ctx.parsed.x} hari (${Number(row.count).toLocaleString('id-ID')} tagihan)`;
                                    }
                                }
                            }
                        },
                        scales: {
                            x: {
                                min: 0,
                                max: 35,
                                title: { display: true, text: 'Rata-rata Lama Pelunasan (Hari)', font: { size: 11, weight: '600' } },
                                grid: { color: GRID_COLOR, borderDash: [3, 3] },
                                border: { display: false },
                                ticks: { font: TICK_FONT, callback: v => v + ' hr' }
                            },
                            y: {
                                grid: { display: false },
                                border: { color: '#cbd5e1' },
                                ticks: { font: TICK_FONT }
                            }
                        }
                    }
                });
            }

            // ---------------------------------------------------------------
            // TAB 3: DOUGHNUT (NAIK VS TURUN) + HORIZONTAL BAR (TOP PATHS)
            // ---------------------------------------------------------------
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
                            borderColor: '#ffffff'
                        }]
                    },
                    options: {
                        responsive: true,
                        maintainAspectRatio: false,
                        cutout: '62%',
                        plugins: {
                            legend: { position: 'bottom', labels: { boxWidth: 12, font: { size: 11 } } },
                            tooltip: {
                                callbacks: {
                                    label: ctx => {
                                        const pct = ((ctx.parsed / totalChg) * 100).toFixed(1);
                                        return `${ctx.label}: ${Number(ctx.parsed).toLocaleString('id-ID')} kasus (${pct}%)`;
                                    }
                                }
                            }
                        }
                    }
                });

                const paths = this.data.package_tito.top_paths;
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
                        plugins: {
                            legend: { display: false },
                            tooltip: {
                                callbacks: {
                                    label: ctx => {
                                        const row = paths[ctx.dataIndex];
                                        const jenis = row.type === 'Upgrade' ? 'Naik Paket' : 'Turun Paket';
                                        return `${jenis}: ${ctx.parsed.x} kali`;
                                    }
                                }
                            }
                        },
                        scales: {
                            x: {
                                title: { display: true, text: 'Jumlah Kejadian Perpindahan', font: { size: 11, weight: '600' } },
                                grid: { color: GRID_COLOR, borderDash: [3, 3] },
                                border: { display: false },
                                ticks: { font: TICK_FONT }
                            },
                            y: {
                                grid: { display: false },
                                border: { color: '#cbd5e1' },
                                ticks: { font: TICK_FONT }
                            }
                        }
                    }
                });
            }

            // ---------------------------------------------------------------
            // TAB 4: DOUGHNUT (AKTIF VS BERHENTI) + BUSINESS DRIVERS BAR (%)
            // ---------------------------------------------------------------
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
                            borderColor: '#ffffff'
                        }]
                    },
                    options: {
                        responsive: true,
                        maintainAspectRatio: false,
                        cutout: '62%',
                        plugins: {
                            legend: { position: 'bottom', labels: { boxWidth: 12, font: { size: 11 } } },
                            tooltip: {
                                callbacks: {
                                    label: ctx => {
                                        const pct = ((ctx.parsed / totalCust) * 100).toFixed(1);
                                        return `${ctx.label}: ${Number(ctx.parsed).toLocaleString('id-ID')} pelanggan (${pct}%)`;
                                    }
                                }
                            }
                        }
                    }
                });

                const imp = this.data.churn.feature_importance;
                new Chart(document.getElementById('chartChurnImp'), {
                    type: 'bar',
                    data: {
                        labels: imp.map(x => FEATURE_LABELS_ID[x.feature] || x.feature),
                        datasets: [{
                            label: 'Bobot Pengaruh (%)',
                            data: imp.map(x => Number((x.importance * 100).toFixed(1))),
                            backgroundColor: imp.map((x, i) => i === 0 ? '#0b2240' : (i === 1 ? '#0f5bb5' : '#64748b')),
                            borderRadius: 4,
                            barThickness: 22
                        }]
                    },
                    options: {
                        indexAxis: 'y',
                        responsive: true,
                        maintainAspectRatio: false,
                        plugins: {
                            legend: { display: false },
                            tooltip: {
                                callbacks: {
                                    label: ctx => `Pengaruh terhadap risiko berhenti: ${ctx.parsed.x}%`
                                }
                            }
                        },
                        scales: {
                            x: {
                                min: 0,
                                max: 55,
                                title: { display: true, text: 'Kontribusi Pengaruh (%)', font: { size: 11, weight: '600' } },
                                grid: { color: GRID_COLOR, borderDash: [3, 3] },
                                border: { display: false },
                                ticks: { font: TICK_FONT, callback: v => v + '%' }
                            },
                            y: {
                                grid: { display: false },
                                border: { color: '#cbd5e1' },
                                ticks: { font: { size: 11, weight: '500' } }
                            }
                        }
                    }
                });
            }

            // ---------------------------------------------------------------
            // TAB 5: PAYDAY WINDOW BAR CHART WITH SHARE (%)
            // ---------------------------------------------------------------
            if (tab === 'schedule') {
                const b = this.data.notification_schedule.buckets;
                const totalPay = b.reduce((s, x) => s + Number(x.count || 0), 0) || 1;
                new Chart(document.getElementById('chartScheduleBuckets'), {
                    type: 'bar',
                    data: {
                        labels: b.map(x => x.label),
                        datasets: [{
                            label: 'Jumlah Pelunasan',
                            data: b.map(x => x.count),
                            backgroundColor: b.map(x => x.label.toLowerCase().includes('gajian') ? '#0f5bb5' : '#94a3b8'),
                            borderRadius: 5,
                            barPercentage: 0.58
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
                            x: {
                                title: { display: true, text: 'Kelompok Tanggal Pelunasan dalam Sebulan', font: { size: 11, weight: '600' } },
                                grid: { display: false },
                                border: { color: '#cbd5e1' },
                                ticks: { font: { size: 11, weight: '500' } }
                            },
                            y: {
                                title: { display: true, text: 'Jumlah Transaksi Lunas', font: { size: 11, weight: '600' } },
                                grid: { color: GRID_COLOR, borderDash: [3, 3] },
                                border: { display: false },
                                ticks: { font: TICK_FONT }
                            }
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
