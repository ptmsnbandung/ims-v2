@extends('layouts.app')

@section('title', 'Profile Pelanggan - ' . $customer->nomor_internet)
@section('page_title', 'Profile Pelanggan')

@section('content')
@php
    // Helper Format WhatsApp
    $formatWa = function($phone) {
        if (!$phone) return null;
        $clean = preg_replace('/[^0-9]/', '', $phone);
        if (str_starts_with($clean, '0')) {
            $clean = '62' . substr($clean, 1);
        } elseif (str_starts_with($clean, '8')) {
            $clean = '62' . $clean;
        }
        return $clean;
    };

    $waHp1 = $formatWa($customer->nomor_hp);
    $waHp2 = $formatWa($customer->nomor_hp_2);

    // Clean Maps & Koordinat
    $cleanLonLat = trim(str_replace(['Â', 'â', '€', '™'], '', (string)$customer->lon_lat));
    $mapsUrl = $customer->loc_maps;
    if (!$mapsUrl && $cleanLonLat) {
        $mapsUrl = 'https://www.google.com/maps/search/?api=1&query=' . urlencode($cleanLonLat);
    }

    $user = auth()->user();
    $isCeo = $user?->isCeo() ?? false;
    $isFinance = !$isCeo && (request()->routeIs('finance.*') || $user?->hasRole('finance'));
    $isTeknik = !$isCeo && ($user?->hasRole('teknik') && !$user?->hasRole(['noc', 'admin', 'direktur']));
@endphp

<div class="space-y-6"
     x-data="{
         // Active Tab: 'log', 'arsip', 'layanan', 'suspend', 'tagihan', 'pengaduan', 'perangkat', 'activity_log'
         activeTab: 'perangkat',

         // Upload Modal State for Arsip Scan Dokumen
         uploadModalOpen: false,
         uploadDocType: '',
         uploadDocLabel: '',

         openUploadModal(docType, docLabel) {
             this.uploadDocType = docType;
             this.uploadDocLabel = docLabel;
             this.uploadModalOpen = true;
         },

         // Ubah Data Config Modal State
         pppoeModalOpen: false,
         modalOntUs: '{{ addslashes($customer->ont_us ?: $customer->nomor_internet) }}',
         modalOntPs: '{{ addslashes($customer->ont_ps ?: '') }}',
         modalKodePop: '{{ addslashes($customer->kode_pop ?: '') }}',
         modalMediaAkses: '{{ addslashes($customer->media_akses ?: 'FTTH') }}',
         modalOlt: '{{ addslashes($customer->olt ?? 'O1') }}',
         modalCatatan: '{{ addslashes($instalasi->aktivasi_note_finish ?? ($instalasi->aktivasi_note ?? ($customer->note_request ?? ''))) }}',

         // Index OLT Dynamic Selection
         selectedGponPort: 'gpon-onu_1/1/1',
         selectedOnuSlot: '',
         modalIndexOlt: '{{ addslashes($customer->index_olt ?: '') }}',
         occupiedMap: {{ json_encode($occupiedMap ?? []) }},
         getSlotsForPort(port) {
             if (!port) return [];
             const slots = [];
             for (let i = 1; i <= 128; i++) {
                 const key = port + ':' + i;
                 slots.push({
                     key: key,
                     num: i,
                     is_occupied: !!this.occupiedMap[key]
                 });
             }
             return slots;
         },

         init() {
             this.parseIndexOlt('{{ addslashes($customer->index_olt ?: '') }}');
         },

         parseIndexOlt(val) {
             if (val && val.includes(':')) {
                 let parts = val.trim().split(':');
                 let portPart = parts[0];
                 if (portPart.startsWith('gpon-olt_')) {
                     portPart = portPart.replace('gpon-olt_', 'gpon-onu_');
                 } else if (!portPart.startsWith('gpon-onu_') && portPart.startsWith('1/')) {
                     portPart = 'gpon-onu_' + portPart;
                 }
                 this.selectedGponPort = portPart;
                 this.selectedOnuSlot = parts[1];
                 this.modalIndexOlt = portPart + ':' + parts[1];
             } else {
                 this.selectedGponPort = 'gpon-onu_1/1/1';
                 this.selectedOnuSlot = '';
                 this.modalIndexOlt = val || '';
             }
         },

         updateIndexOlt() {
             if (this.selectedGponPort && this.selectedOnuSlot) {
                 this.modalIndexOlt = this.selectedGponPort + ':' + this.selectedOnuSlot;
             } else {
                 this.modalIndexOlt = '';
             }
         },

         openPppoeModal() {
             this.modalOntUs = '{{ addslashes($customer->ont_us ?: $customer->nomor_internet) }}';
             this.modalOntPs = '{{ addslashes($customer->ont_ps ?: '') }}';
             this.modalKodePop = '{{ addslashes($customer->kode_pop ?: '') }}';
             this.modalMediaAkses = '{{ addslashes($customer->media_akses ?: 'FTTH') }}';
             this.modalCatatan = '{{ addslashes($instalasi->aktivasi_note_finish ?? ($instalasi->aktivasi_note ?? ($customer->note_request ?? ''))) }}';
             this.parseIndexOlt('{{ addslashes($customer->index_olt ?: '') }}');
             this.pppoeModalOpen = true;
         },

         // Tambah Perangkat Modal State
         tambahPerangkatModalOpen: false,
         modalKodeBarang: '',
         modalJumlahBarang: 1,
         modalNoteBarang: ''
     }">

    <!-- Main Grid: Left Profile Card + Right Tabbed Detail Panel -->
    <div class="grid grid-cols-1 lg:grid-cols-12 gap-6 items-start">
        
        <!-- =============================================================== -->
        <!-- LEFT COLUMN: PROFILE PELANGGAN CARD                            -->
        <!-- =============================================================== -->
        <div class="lg:col-span-4 space-y-4 min-w-0 lg:sticky lg:top-4 lg:self-start lg:max-h-[calc(100vh-2rem)] lg:overflow-y-auto pr-0.5">
            
            <!-- Profile Title Header (Hidden on mobile since navbar already displays page title) -->
            <div class="hidden sm:block text-center">
                <h2 class="text-base font-bold text-slate-800 dark:text-white tracking-wide">
                    Profile Pelanggan
                </h2>
            </div>

            <!-- Profile Info Main Card -->
            <div class="bg-white dark:bg-slate-900/90 backdrop-blur-xl border border-slate-200 dark:border-slate-800/90 rounded-2xl p-4 sm:p-5 shadow-xl shadow-black/10 dark:shadow-black/30 space-y-5 overflow-hidden min-w-0">
                
                <!-- Center Hero Box -->
                <div class="p-4 rounded-xl bg-slate-50 dark:bg-slate-950/60 border border-slate-100 dark:border-slate-800/80 text-center space-y-2">
                    
                    <!-- Avatar Initials -->
                    <div class="w-14 h-14 rounded-2xl flex items-center justify-center font-black text-lg mx-auto"
                         style="background: linear-gradient(108deg, #032b35 0%, #043f4e 28%, #065b70 60%, #087d94 85%, #009aa9 100%) !important; box-shadow: 0 4px 14px rgba(4, 63, 78, 0.35) !important;">
                        <span style="color: #ffffff !important; font-size: 1.15rem; font-weight: 800; letter-spacing: 0.05em;">
                            {{ strtoupper(substr(trim($customer->nama_pelanggan ?? 'PL'), 0, 2)) }}
                        </span>
                    </div>

                    <!-- Nomor Internet / Customer ID -->
                    <div class="text-xl font-black tracking-wider text-slate-900 dark:text-white font-mono">
                        {{ $customer->nomor_internet }}
                    </div>

                    <!-- Nama Pelanggan -->
                    <h3 class="text-sm font-bold text-slate-800 dark:text-slate-100 uppercase tracking-tight">
                        {{ $customer->nama_pelanggan }}
                    </h3>

                    <!-- Badges Row: Gender, Bandwidth, Status, Sales -->
                    <div class="flex flex-wrap items-center justify-center gap-1.5 pt-1">
                        @php
                            $jkVal = $customer->jenis_kelamin ?? null;
                            $jkText = $jkVal == 1 ? 'Laki-laki' : ($jkVal == 2 ? 'Perempuan' : null);
                        @endphp
                        @if($jkText)
                            <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-[11px] font-semibold bg-slate-100 dark:bg-slate-800 text-slate-600 dark:text-slate-300 border border-slate-200 dark:border-slate-700">
                                @if($jkVal == 1)
                                    <svg class="w-3 h-3 text-blue-500" fill="currentColor" viewBox="0 0 20 20"><path d="M10 9a3 3 0 100-6 3 3 0 000 6zm-7 9a7 7 0 1114 0H3z"/></svg>
                                @else
                                    <svg class="w-3 h-3 text-pink-500" fill="currentColor" viewBox="0 0 20 20"><path d="M10 9a3 3 0 100-6 3 3 0 000 6zm-7 9a7 7 0 1114 0H3z"/></svg>
                                @endif
                                {{ $jkText }}
                            </span>
                        @endif

                        <!-- Bandwidth & Package -->
                        <span class="inline-flex items-center gap-1 px-2.5 py-0.5 rounded-full text-[11px] font-bold bg-cyan-50 dark:bg-cyan-950/60 text-cyan-700 dark:text-cyan-300 border border-cyan-200/80 dark:border-cyan-800/80">
                            <svg class="w-3 h-3 text-cyan-500" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M13 10V3L4 14h7v7l9-11h-7z"/></svg>
                            {{ $customer->nama_kategori_bandwith ?: ($customer->alias_nama_kategori ?: 'INTERNET') }}
                            @if($customer->nominal_bandwith)
                                <span>• {{ $customer->nominal_bandwith }} Mbps</span>
                            @endif
                        </span>

                        <!-- Status Reg Badge -->
                        @if(in_array($customer->status_reg ?? '', ['21', '21.1']))
                            <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-[11px] font-bold bg-amber-50 dark:bg-amber-950/60 text-amber-700 dark:text-amber-300 border border-amber-200 dark:border-amber-800">
                                <span class="w-1.5 h-1.5 rounded-full bg-amber-500 animate-pulse"></span>
                                Terisolir
                            </span>
                        @elseif(($customer->status_reg ?? '') == '20')
                            <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-[11px] font-bold bg-emerald-50 dark:bg-emerald-950/60 text-emerald-700 dark:text-emerald-300 border border-emerald-200 dark:border-emerald-800">
                                <span class="w-1.5 h-1.5 rounded-full bg-emerald-500"></span>
                                Aktif
                            </span>
                        @endif

                        <!-- Sales PIC -->
                        <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-[11px] font-medium bg-slate-100 dark:bg-slate-800/90 text-slate-600 dark:text-slate-300 border border-slate-200/80 dark:border-slate-700/80">
                            <svg class="w-3 h-3 text-slate-400" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z"/></svg>
                            Sales: {{ $customer->nama_sales ?: '-' }}
                        </span>
                    </div>

                    <!-- Action Button: Edit Data Pelanggan for Teknik, or Unified Activate/Suspend for NOC/Admin/Direktur -->
                    <div class="pt-2 space-y-2">
                        @if($isTeknik)
                            <a href="{{ route('teknik.pendaftaran', ['edit' => $customer->nomor_internet, 'from' => 'profile']) }}"
                               class="w-full py-2.5 px-3 rounded-xl bg-gradient-to-r from-blue-600 to-indigo-600 hover:from-blue-500 hover:to-indigo-500 text-white font-bold text-xs flex items-center justify-center gap-2 shadow-md shadow-blue-600/20 active:scale-[0.98] transition cursor-pointer">
                                <svg class="w-4 h-4 text-white" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="m16.862 4.487 1.687-1.688a1.875 1.875 0 1 1 2.652 2.652L10.582 16.07a4.5 4.5 0 0 1-1.897 1.13L6 18l.8-2.685a4.5 4.5 0 0 1 1.13-1.897l8.932-8.931Zm0 0L19.5 7.125M18 14v4.75A2.25 2.25 0 0 1 15.75 21H5.25A2.25 2.25 0 0 1 3 18.75V8.25A2.25 2.25 0 0 1 5.25 6H10" />
                                </svg>
                                <span>Edit Data Pelanggan</span>
                            </a>
                        @elseif(!$isFinance)
                            @if(in_array($customer->status_reg ?? '', ['21', '21.1']))
                                <button type="button" 
                                        onclick="triggerProfileUnifiedAction('{{ $customer->nomor_internet }}', '{{ addslashes($customer->nama_pelanggan) }}', 'activate')"
                                        class="w-full py-2.5 px-3 rounded-xl bg-gradient-to-r from-emerald-600 to-teal-600 hover:from-emerald-500 hover:to-teal-500 text-white font-bold text-xs flex items-center justify-center gap-2 shadow-md shadow-emerald-600/20 active:scale-[0.98] transition cursor-pointer">
                                    <svg class="w-4 h-4 text-emerald-100" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2.5" stroke="currentColor">
                                        <path stroke-linecap="round" stroke-linejoin="round" d="m3.75 13.5 10.5-11.25L12 10.5h8.25L9.75 21.75 12 13.5H3.75Z" />
                                    </svg>
                                    <span>Aktifkan Layanan (1-Click)</span>
                                </button>
                            @elseif(($customer->status_reg ?? '') == '20')
                                <button type="button" 
                                        onclick="triggerProfileUnifiedAction('{{ $customer->nomor_internet }}', '{{ addslashes($customer->nama_pelanggan) }}', 'suspend')"
                                        class="w-full py-2.5 px-3 rounded-xl bg-gradient-to-r from-amber-500 to-orange-500 hover:from-amber-600 hover:to-orange-600 text-white font-bold text-xs flex items-center justify-center gap-2 shadow-md shadow-amber-500/20 active:scale-[0.98] transition cursor-pointer">
                                    <svg class="w-4 h-4 text-amber-100" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2.5" stroke="currentColor">
                                        <path stroke-linecap="round" stroke-linejoin="round" d="M16.5 10.5V6.75a4.5 4.5 0 1 0-9 0v3.75m-.75 11.25h10.5a2.25 2.25 0 0 0 2.25-2.25v-6.75a2.25 2.25 0 0 0-2.25-2.25H6.75a2.25 2.25 0 0 0-2.25 2.25v6.75a2.25 2.25 0 0 0 2.25 2.25Z" />
                                    </svg>
                                    <span>Suspend / Isolir (1-Click)</span>
                                </button>
                            @endif
                        @endif

                        @if(!$isFinance)
                            <!-- Tombol Manual Remote Reboot ONT/ONU OLT -->
                            <button type="button" 
                                    onclick="triggerProfileManualReboot('{{ $customer->nomor_internet }}', '{{ addslashes($customer->nama_pelanggan) }}', '{{ $customer->index_olt ?? '' }}', '{{ $customer->olt ?? '' }}')"
                                    class="w-full py-2.5 px-3 rounded-xl bg-slate-800 hover:bg-slate-700 dark:bg-slate-900/90 dark:hover:bg-slate-800/90 text-cyan-400 dark:text-cyan-300 border border-slate-700 dark:border-cyan-500/30 hover:border-cyan-400/60 font-bold text-xs flex items-center justify-center gap-2 shadow-md shadow-slate-900/30 active:scale-[0.98] transition cursor-pointer group"
                                    title="Remote Reboot Modem ONT / ONU melalui OLT">
                                <svg class="w-4 h-4 text-cyan-400 group-hover:rotate-180 transition-transform duration-500" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M16.023 9.348h4.992v-.001M2.985 19.644v-4.992m0 0h4.992m-4.993 0 3.181 3.183a8.25 8.25 0 0 0 13.803-3.7M4.031 9.865a8.25 8.25 0 0 1 13.803-3.7l3.181 3.182m0-4.991v4.99" />
                                </svg>
                                <span>Reboot ONT / Modem (Manual)</span>
                            </button>
                        @endif
                    </div>
                </div>

                <!-- Personal & Contact Information List -->
                <div class="space-y-2 text-xs">
                    
                    <!-- 1. Tanggal Lahir -->
                    <div class="flex items-center justify-between p-2.5 rounded-xl bg-slate-50 dark:bg-slate-950/40 border border-slate-100 dark:border-slate-800/80">
                        <div class="flex items-center gap-2 text-slate-500 dark:text-slate-400">
                            <svg class="w-4 h-4 text-slate-400 flex-shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z"/></svg>
                            <span class="font-medium">Tanggal Lahir</span>
                        </div>
                        <span class="font-semibold text-slate-800 dark:text-slate-200">
                            {{ !empty($customer->tanggal_lahir) && $customer->tanggal_lahir != '0000-00-00' ? \Carbon\Carbon::parse($customer->tanggal_lahir)->translatedFormat('d F Y') : '-' }}
                        </span>
                    </div>

                    <!-- 2. Nomor HP (Klik Langsung ke WhatsApp) -->
                    <div class="flex items-center justify-between p-2.5 rounded-xl bg-slate-50 dark:bg-slate-950/40 border border-slate-100 dark:border-slate-800/80 gap-2">
                        <div class="flex items-center gap-2 text-slate-500 dark:text-slate-400 min-w-0">
                            <svg class="w-4 h-4 text-emerald-500 flex-shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M12 18h.01M8 21h8a2 2 0 002-2V5a2 2 0 00-2-2H8a2 2 0 00-2 2v14a2 2 0 002 2z"/></svg>
                            <span class="font-medium truncate">Nomor HP</span>
                        </div>
                        @if($waHp1)
                            @php
                                $waChatUrl1 = auth()->user()?->canAccessWaChat()
                                    ? route('admin.wa-chat.index', ['wa' => $waHp1, 'name' => $customer->nama_pelanggan, 'internet' => $customer->nomor_internet])
                                    : ('https://wa.me/' . $waHp1);
                            @endphp
                            <a href="{{ $waChatUrl1 }}"
                               @if(!auth()->user()?->canAccessWaChat()) target="_blank" @endif
                               class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-lg bg-emerald-50 dark:bg-emerald-950/60 hover:bg-emerald-100 dark:hover:bg-emerald-900/60 text-emerald-700 dark:text-emerald-300 border border-emerald-200 dark:border-emerald-800 text-xs font-mono font-bold transition flex-shrink-0"
                               title="{{ auth()->user()?->canAccessWaChat() ? 'Mulai Chat di WhatsApp IMS' : 'Chat via WhatsApp' }}">
                                <svg class="w-3.5 h-3.5 text-emerald-500 flex-shrink-0" viewBox="0 0 24 24" fill="currentColor">
                                    <path d="M.057 24l1.687-6.163c-1.041-1.804-1.588-3.849-1.587-5.946.003-6.556 5.338-11.891 11.893-11.891 3.181.001 6.167 1.24 8.413 3.488 2.245 2.248 3.481 5.236 3.48 8.414-.003 6.557-5.338 11.892-11.893 11.892-1.99-.001-3.951-.5-5.688-1.448l-6.305 1.654zm6.597-3.807c1.676.995 3.276 1.591 5.392 1.592 5.448 0 9.886-4.434 9.889-9.885.002-5.462-4.415-9.89-9.881-9.892-5.452 0-9.887 4.434-9.889 9.884-.001 2.225.651 3.891 1.746 5.634l-.999 3.648 3.742-.981zm11.387-5.464c-.074-.124-.272-.198-.57-.347-.297-.149-1.758-.868-2.031-.967-.272-.099-.47-.149-.669.149-.198.297-.768.967-.941 1.165-.173.198-.347.223-.644.074-.297-.149-1.255-.462-2.39-1.475-.883-.788-1.48-1.761-1.653-2.059-.173-.297-.018-.458.13-.606.134-.133.297-.347.446-.521.151-.172.2-.296.3-.495.099-.198.05-.372-.025-.521-.075-.148-.669-1.611-.916-2.206-.242-.579-.487-.501-.669-.51l-.57-.01c-.198 0-.52.074-.792.372s-1.04 1.016-1.04 2.479 1.065 2.876 1.213 3.074c.149.198 2.095 3.2 5.076 4.487.709.306 1.263.489 1.694.626.712.226 1.36.194 1.872.118.571-.085 1.758-.719 2.006-1.413.248-.695.248-1.29.173-1.414z"/>
                                </svg>
                                <span>{{ $customer->nomor_hp }}</span>
                            </a>
                        @else
                            <span class="font-semibold text-slate-800 dark:text-slate-200 font-mono">-</span>
                        @endif
                    </div>

                    <!-- 3. Nomor HP Keluarga (Klik Langsung ke WhatsApp) -->
                    <div class="flex items-center justify-between p-2.5 rounded-xl bg-slate-50 dark:bg-slate-950/40 border border-slate-100 dark:border-slate-800/80 gap-2">
                        <div class="flex items-center gap-2 text-slate-500 dark:text-slate-400 min-w-0">
                            <svg class="w-4 h-4 text-emerald-500 flex-shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M17 20h5v-2a3 3 0 00-5.356-1.857M17 20H7m10 0v-2c0-.656-.126-1.283-.356-1.857M7 20H2v-2a3 3 0 015.356-1.857M7 20v-2c0-.656.126-1.283.356-1.857m0 0a5.002 5.002 0 019.288 0M15 7a3 3 0 11-6 0 3 3 0 016 0zm6 3a2 2 0 11-4 0 2 2 0 014 0zM7 10a2 2 0 11-4 0 2 2 0 014 0z"/></svg>
                            <span class="font-medium truncate">HP Keluarga</span>
                        </div>
                        @if($waHp2)
                            @php
                                $waChatUrl2 = auth()->user()?->canAccessWaChat()
                                    ? route('admin.wa-chat.index', ['wa' => $waHp2, 'name' => $customer->nama_pelanggan, 'internet' => $customer->nomor_internet])
                                    : ('https://wa.me/' . $waHp2);
                            @endphp
                            <a href="{{ $waChatUrl2 }}"
                               @if(!auth()->user()?->canAccessWaChat()) target="_blank" @endif
                               class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-lg bg-emerald-50 dark:bg-emerald-950/60 hover:bg-emerald-100 dark:hover:bg-emerald-900/60 text-emerald-700 dark:text-emerald-300 border border-emerald-200 dark:border-emerald-800 text-xs font-mono font-bold transition flex-shrink-0"
                               title="{{ auth()->user()?->canAccessWaChat() ? 'Mulai Chat di WhatsApp IMS' : 'Chat via WhatsApp' }}">
                                <svg class="w-3.5 h-3.5 text-emerald-500 flex-shrink-0" viewBox="0 0 24 24" fill="currentColor">
                                    <path d="M.057 24l1.687-6.163c-1.041-1.804-1.588-3.849-1.587-5.946.003-6.556 5.338-11.891 11.893-11.891 3.181.001 6.167 1.24 8.413 3.488 2.245 2.248 3.481 5.236 3.48 8.414-.003 6.557-5.338 11.892-11.893 11.892-1.99-.001-3.951-.5-5.688-1.448l-6.305 1.654zm6.597-3.807c1.676.995 3.276 1.591 5.392 1.592 5.448 0 9.886-4.434 9.889-9.885.002-5.462-4.415-9.89-9.881-9.892-5.452 0-9.887 4.434-9.889 9.884-.001 2.225.651 3.891 1.746 5.634l-.999 3.648 3.742-.981zm11.387-5.464c-.074-.124-.272-.198-.57-.347-.297-.149-1.758-.868-2.031-.967-.272-.099-.47-.149-.669.149-.198.297-.768.967-.941 1.165-.173.198-.347.223-.644.074-.297-.149-1.255-.462-2.39-1.475-.883-.788-1.48-1.761-1.653-2.059-.173-.297-.018-.458.13-.606.134-.133.297-.347.446-.521.151-.172.2-.296.3-.495.099-.198.05-.372-.025-.521-.075-.148-.669-1.611-.916-2.206-.242-.579-.487-.501-.669-.51l-.57-.01c-.198 0-.52.074-.792.372s-1.04 1.016-1.04 2.479 1.065 2.876 1.213 3.074c.149.198 2.095 3.2 5.076 4.487.709.306 1.263.489 1.694.626.712.226 1.36.194 1.872.118.571-.085 1.758-.719 2.006-1.413.248-.695.248-1.29.173-1.414z"/>
                                </svg>
                                <span>{{ $customer->nomor_hp_2 }}</span>
                            </a>
                        @else
                            <span class="font-semibold text-slate-800 dark:text-slate-200 font-mono">-</span>
                        @endif
                    </div>

                    <!-- 4. Email (Klik Langsung ke Mailto) -->
                    <div class="flex items-center justify-between p-2.5 rounded-xl bg-slate-50 dark:bg-slate-950/40 border border-slate-100 dark:border-slate-800/80 gap-2">
                        <div class="flex items-center gap-2 text-slate-500 dark:text-slate-400 min-w-0">
                            <svg class="w-4 h-4 text-cyan-500 flex-shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M3 8l7.89 5.26a2 2 0 002.22 0L21 8M5 19h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v10a2 2 0 002 2z"/></svg>
                            <span class="font-medium truncate">Email</span>
                        </div>
                        @if($customer->email && $customer->email != '-')
                            <a href="mailto:{{ $customer->email }}" 
                               class="font-semibold text-cyan-600 dark:text-cyan-400 hover:underline truncate max-w-[170px]"
                               title="Klik untuk kirim Email">
                                {{ $customer->email }}
                            </a>
                        @else
                            <span class="font-semibold text-slate-800 dark:text-slate-200">-</span>
                        @endif
                    </div>
                </div>

                <!-- Address & Location Cards -->
                <div class="space-y-3 pt-3 border-t border-slate-200 dark:border-slate-800">
                    
                    <!-- ALAMAT KTP -->
                    <div class="p-3 rounded-xl bg-slate-50 dark:bg-slate-950/40 border border-slate-100 dark:border-slate-800/80 space-y-1">
                        <div class="flex items-center gap-1.5 text-[11px] font-bold text-slate-500 dark:text-slate-400 uppercase tracking-wider">
                            <svg class="w-3.5 h-3.5 text-indigo-500 flex-shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M10 6H5a2 2 0 00-2 2v9a2 2 0 002 2h14a2 2 0 002-2V8a2 2 0 00-2-2h-5m-4 0V5a2 2 0 114 0v1m-4 0a2 2 0 104 0m-5 8a2 2 0 100-4 2 2 0 000 4zm0 0c1.306 0 2.417.835 2.83 2M9 14a3.001 3.001 0 00-2.83 2M15 11h3m-3 4h2"/></svg>
                            <span>Alamat KTP</span>
                        </div>
                        <p class="text-xs text-slate-700 dark:text-slate-300 uppercase leading-relaxed font-medium">
                            {{ trim(str_replace(['Â', 'â', '€', '™'], '', (string)($customer->alamat_k ?? ($customer->alamat_ktp ?? '-')))) }}
                        </p>
                    </div>

                    <!-- ALAMAT PEMASANGAN -->
                    <div class="p-3 rounded-xl bg-slate-50 dark:bg-slate-950/40 border border-slate-100 dark:border-slate-800/80 space-y-1">
                        <div class="flex items-center gap-1.5 text-[11px] font-bold text-slate-500 dark:text-slate-400 uppercase tracking-wider">
                            <svg class="w-3.5 h-3.5 text-emerald-500 flex-shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M3 12l2-2m0 0l7-7 7 7M5 10v10a1 1 0 001 1h3m10-11l2 2m-2-2v10a1 1 0 01-1 1h-3m-6 0a1 1 0 001-1v-4a1 1 0 011-1h2a1 1 0 011 1v4a1 1 0 001 1m-6 0h6"/></svg>
                            <span>Alamat Pemasangan</span>
                        </div>
                        <p class="text-xs text-slate-700 dark:text-slate-300 uppercase leading-relaxed font-medium">
                            {{ trim(str_replace(['Â', 'â', '€', '™'], '', (string)($customer->alamat_p ?? ($customer->alamat_pasang ?? '-')))) }}
                        </p>
                    </div>

                    <!-- LOKASI / KOORDINAT / MAPS -->
                    <div class="p-3 rounded-xl bg-slate-50 dark:bg-slate-950/40 border border-slate-100 dark:border-slate-800/80 space-y-2">
                        <div class="flex items-center gap-1.5 text-[11px] font-bold text-slate-500 dark:text-slate-400 uppercase tracking-wider">
                            <svg class="w-3.5 h-3.5 text-rose-500 flex-shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M17.657 16.657L13.414 20.9a1.998 1.998 0 01-2.827 0l-4.244-4.243a8 8 0 1111.314 0z"/><path stroke-linecap="round" stroke-linejoin="round" d="M15 11a3 3 0 11-6 0 3 3 0 016 0z"/></svg>
                            <span>Lokasi / Koordinat GPS</span>
                        </div>
                        @if($cleanLonLat)
                            <div class="font-mono text-[11px] text-slate-700 dark:text-slate-300 break-all leading-relaxed bg-white dark:bg-slate-900 px-2.5 py-1.5 rounded-lg border border-slate-200 dark:border-slate-800">
                                {{ $cleanLonLat }}
                            </div>
                        @endif
                        @if($mapsUrl)
                            <a href="{{ $mapsUrl }}" 
                               target="_blank" 
                               class="w-full py-2 px-3 rounded-xl bg-gradient-to-r from-rose-500 to-pink-600 hover:from-rose-600 hover:to-pink-700 text-white font-bold text-xs flex items-center justify-center gap-2 shadow-xs transition active:scale-[0.99] cursor-pointer"
                               title="Buka Lokasi di Google Maps">
                                <svg class="w-3.5 h-3.5 flex-shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5"><path stroke-linecap="round" stroke-linejoin="round" d="M10 6H6a2 2 0 00-2 2v10a2 2 0 002 2h10a2 2 0 002-2v-4M14 4h6m0 0v6m0-6L10 14"/></svg>
                                <span>Buka di Google Maps</span>
                            </a>
                        @endif
                    </div>

                </div>

            </div>
        </div>

        <!-- =============================================================== -->
        <!-- RIGHT COLUMN: TABBED DETAIL PANEL                              -->
        <!-- =============================================================== -->
        <div class="lg:col-span-8 space-y-4 min-w-0">
            
            <!-- Top Tab Switcher Bar & Button Kembali -->
            <div class="flex flex-wrap items-center justify-between gap-3 bg-white dark:bg-slate-900/90 backdrop-blur-xl border border-slate-200 dark:border-slate-800/90 rounded-2xl p-3 sm:p-4 shadow-xl shadow-black/10 dark:shadow-black/20">
                
                <!-- Segmented Tabs (Swipeable on Mobile) -->
                <div class="flex items-center gap-1.5 overflow-x-auto max-w-full pb-1 sm:pb-0 scrollbar-none flex-nowrap sm:flex-wrap">
                    
                    <!-- 1. Tab Log -->
                    <button type="button" 
                            @click="activeTab = 'log'"
                            :class="activeTab === 'log' ? 'bg-blue-600 text-white shadow-md shadow-blue-500/25 font-bold' : 'text-slate-600 dark:text-slate-400 hover:text-slate-900 dark:hover:text-white font-medium hover:bg-slate-100 dark:hover:bg-slate-800'"
                            class="px-3.5 sm:px-4 py-2 rounded-xl text-xs transition duration-150 cursor-pointer whitespace-nowrap shrink-0">
                        Log
                    </button>

                    <!-- 2. Tab Arsip -->
                    <button type="button" 
                            @click="activeTab = 'arsip'"
                            :class="activeTab === 'arsip' ? 'bg-blue-600 text-white shadow-md shadow-blue-500/25 font-bold' : 'text-slate-600 dark:text-slate-400 hover:text-slate-900 dark:hover:text-white font-medium hover:bg-slate-100 dark:hover:bg-slate-800'"
                            class="px-3.5 sm:px-4 py-2 rounded-xl text-xs transition duration-150 cursor-pointer whitespace-nowrap shrink-0">
                        Arsip
                    </button>

                    <!-- 3. Tab Layanan -->
                    <button type="button" 
                            @click="activeTab = 'layanan'"
                            :class="activeTab === 'layanan' ? 'bg-blue-600 text-white shadow-md shadow-blue-500/25 font-bold' : 'text-slate-600 dark:text-slate-400 hover:text-slate-900 dark:hover:text-white font-medium hover:bg-slate-100 dark:hover:bg-slate-800'"
                            class="px-3.5 sm:px-4 py-2 rounded-xl text-xs transition duration-150 cursor-pointer whitespace-nowrap shrink-0">
                        Layanan
                    </button>

                    <!-- 4. Tab Suspend -->
                    <button type="button" 
                            @click="activeTab = 'suspend'"
                            :class="activeTab === 'suspend' ? 'bg-blue-600 text-white shadow-md shadow-blue-500/25 font-bold' : 'text-slate-600 dark:text-slate-400 hover:text-slate-900 dark:hover:text-white font-medium hover:bg-slate-100 dark:hover:bg-slate-800'"
                            class="px-3.5 sm:px-4 py-2 rounded-xl text-xs transition duration-150 cursor-pointer whitespace-nowrap shrink-0">
                        Suspend
                    </button>

                    <!-- 5. Tab Tagihan -->
                    <button type="button" 
                            @click="activeTab = 'tagihan'"
                            :class="activeTab === 'tagihan' ? 'bg-blue-600 text-white shadow-md shadow-blue-500/25 font-bold' : 'text-slate-600 dark:text-slate-400 hover:text-slate-900 dark:hover:text-white font-medium hover:bg-slate-100 dark:hover:bg-slate-800'"
                            class="px-3.5 sm:px-4 py-2 rounded-xl text-xs transition duration-150 cursor-pointer whitespace-nowrap shrink-0">
                        Tagihan
                    </button>

                    <!-- 6. Tab Pengaduan -->
                    <button type="button" 
                            @click="activeTab = 'pengaduan'"
                            :class="activeTab === 'pengaduan' ? 'bg-blue-600 text-white shadow-md shadow-blue-500/25 font-bold' : 'text-slate-600 dark:text-slate-400 hover:text-slate-900 dark:hover:text-white font-medium hover:bg-slate-100 dark:hover:bg-slate-800'"
                            class="px-3.5 sm:px-4 py-2 rounded-xl text-xs transition duration-150 cursor-pointer whitespace-nowrap shrink-0">
                        Pengaduan
                    </button>

                    <!-- 7. Tab Perangkat dsb. -->
                    <button type="button" 
                            @click="activeTab = 'perangkat'"
                            :class="activeTab === 'perangkat' ? 'bg-blue-600 text-white shadow-md shadow-blue-500/25 font-bold' : 'text-slate-600 dark:text-slate-400 hover:text-slate-900 dark:hover:text-white font-medium hover:bg-slate-100 dark:hover:bg-slate-800'"
                            class="px-3.5 sm:px-4 py-2 rounded-xl text-xs transition duration-150 cursor-pointer whitespace-nowrap shrink-0">
                        Perangkat dsb.
                    </button>

                    <!-- 8. Tab Activity Log Router -->
                    <button type="button"
                            @click="activeTab = 'activity_log'"
                            :class="activeTab === 'activity_log' ? 'bg-blue-600 text-white shadow-md shadow-blue-500/25 font-bold' : 'text-slate-600 dark:text-slate-400 hover:text-slate-900 dark:hover:text-white font-medium hover:bg-slate-100 dark:hover:bg-slate-800'"
                            class="px-3.5 sm:px-4 py-2 rounded-xl text-xs transition duration-150 cursor-pointer inline-flex items-center gap-1.5 whitespace-nowrap shrink-0">
                        <span>Activity Log</span>
                        @if($customerActivityLogs->count() > 0)
                            <span class="inline-flex items-center justify-center min-w-[16px] h-4 px-1 text-[9px] font-bold rounded-full"
                                  :class="activeTab === 'activity_log' ? 'bg-white/25 text-white' : 'bg-blue-100 dark:bg-blue-900/50 text-blue-700 dark:text-blue-300'">
                                {{ $customerActivityLogs->count() }}
                            </span>
                        @endif
                    </button>
                </div>

                <!-- Tombol Kembali -->
                <div>
                    <a href="{{ url()->previous() ?: route('teknik.pelanggan') }}" 
                       class="inline-flex items-center gap-1.5 px-4 py-2 rounded-xl bg-blue-600 hover:bg-blue-500 text-white text-xs font-bold shadow-md shadow-blue-500/25 transition duration-150 cursor-pointer">
                        <svg class="w-4 h-4" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M10.5 19.5 3 12m0 0 7.5-7.5M3 12h18" />
                        </svg>
                        <span>Kembali</span>
                    </a>
                </div>
            </div>

            <!-- Tab Content Container -->
            <div class="bg-white dark:bg-slate-900/90 backdrop-blur-xl border border-slate-200 dark:border-slate-800/90 rounded-2xl shadow-xl shadow-black/10 dark:shadow-black/20 overflow-hidden">
                
                <!-- ======================================================= -->
                <!-- 1. TAB CONTENT: LOG (MATCHING SCREENSHOT)              -->
                <!-- ======================================================= -->
                <div x-show="activeTab === 'log'" class="overflow-x-auto">
                    <table class="w-full text-left border-collapse text-xs">
                        <thead>
                            <tr class="border-b border-slate-200 dark:border-slate-800 bg-slate-50/90 dark:bg-slate-950/70 text-[11px] font-bold text-slate-500 dark:text-slate-400 uppercase tracking-wider">
                                <th class="py-3 px-4 w-[160px] whitespace-nowrap">Status Order</th>
                                <th class="py-3 px-4 min-w-[340px]">Keterangan</th>
                                <th class="py-3 px-4 w-[160px] whitespace-nowrap">Tanggal Update</th>
                                <th class="py-3 px-4 w-[130px] whitespace-nowrap">User Update</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100 dark:divide-slate-800/70">
                            @forelse($logs as $log)
                                @php
                                    $regStatus = (string)($log->status_reg ?? '');
                                    $badgeClass = match(true) {
                                        in_array($regStatus, ['20']) => 'bg-emerald-50 text-emerald-700 border-emerald-200/80 dark:bg-emerald-950/40 dark:text-emerald-400 dark:border-emerald-800/60',
                                        in_array($regStatus, ['21', '21.1']) => 'bg-amber-50 text-amber-700 border-amber-200/80 dark:bg-amber-950/40 dark:text-amber-400 dark:border-amber-800/60',
                                        in_array($regStatus, ['23', '23.1']) => 'bg-rose-50 text-rose-700 border-rose-200/80 dark:bg-rose-950/40 dark:text-rose-400 dark:border-rose-800/60',
                                        in_array($regStatus, ['17', '17.1', '18', '18.1', '19', '19.1']) => 'bg-blue-50 text-blue-700 border-blue-200/80 dark:bg-blue-950/40 dark:text-blue-400 dark:border-blue-800/60',
                                        in_array($regStatus, ['11', '12', '13', '14']) => 'bg-purple-50 text-purple-700 border-purple-200/80 dark:bg-purple-950/40 dark:text-purple-400 dark:border-purple-800/60',
                                        default => 'bg-slate-100 text-slate-700 border-slate-200 dark:bg-slate-800/60 dark:text-slate-300 dark:border-slate-700',
                                    };
                                    $dotClass = match(true) {
                                        in_array($regStatus, ['20']) => 'bg-emerald-500',
                                        in_array($regStatus, ['21', '21.1']) => 'bg-amber-500',
                                        in_array($regStatus, ['23', '23.1']) => 'bg-rose-500',
                                        in_array($regStatus, ['17', '17.1', '18', '18.1', '19', '19.1']) => 'bg-blue-500',
                                        in_array($regStatus, ['11', '12', '13', '14']) => 'bg-purple-500',
                                        default => 'bg-slate-400',
                                    };
                                @endphp
                                <tr class="hover:bg-blue-50/20 dark:hover:bg-slate-800/40 transition duration-150">
                                    
                                    <!-- 1. Status Order -->
                                    <td class="py-3 px-4 align-top whitespace-nowrap">
                                        <div>
                                            <span class="inline-flex items-center gap-1.5 px-2 py-0.5 rounded-md text-[11px] font-semibold tracking-tight border shadow-2xs whitespace-nowrap {{ $badgeClass }}">
                                                <span class="w-1.5 h-1.5 rounded-full {{ $dotClass }} shrink-0"></span>
                                                <span>{{ $log->desc_registrasi ?: 'Status #' . $log->status_reg }}</span>
                                            </span>
                                        </div>
                                        @if($log->date_schedule || $log->time_schedule)
                                            <div class="text-[10px] font-mono text-slate-500 dark:text-slate-400 flex items-center gap-1 mt-1">
                                                <svg class="w-3 h-3 text-slate-400 shrink-0" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor">
                                                    <path stroke-linecap="round" stroke-linejoin="round" d="M12 6v6h4.5m4.5 0a9 9 0 1 1-18 0 9 9 0 0 1 18 0Z" />
                                                </svg>
                                                <span>
                                                    {{ $log->date_schedule ? \Carbon\Carbon::parse($log->date_schedule)->translatedFormat('d M Y') : '' }}
                                                    {{ $log->time_schedule ?: '' }}
                                                </span>
                                            </div>
                                        @endif
                                    </td>

                                    <!-- 2. Keterangan -->
                                    <td class="py-3 px-4 align-top text-slate-700 dark:text-slate-300">
                                        <div class="font-bold text-slate-900 dark:text-slate-100 uppercase text-xs tracking-tight">
                                            {{ $log->note_schedule ? 'POSTING ' . strtoupper($log->desc_registrasi) : ($log->kat_log ? 'LOG AKTIVITAS #' . $log->kat_log : 'UPDATE STATUS') }}
                                        </div>
                                        @if($log->note_schedule)
                                            <div class="mt-0.5 text-[11px] text-slate-600 dark:text-slate-400 leading-relaxed">
                                                <span class="font-semibold text-slate-700 dark:text-slate-300">Catatan:</span>
                                                <span class="text-slate-800 dark:text-slate-200 font-normal ml-0.5">{{ $log->note_schedule }}</span>
                                            </div>
                                        @endif
                                    </td>

                                    <!-- 3. Tanggal Update -->
                                    <td class="py-3 px-4 align-top whitespace-nowrap">
                                        <div class="font-semibold text-slate-800 dark:text-slate-200 text-xs">
                                            {{ \Carbon\Carbon::parse($log->date_create)->translatedFormat('d M Y') }}
                                        </div>
                                        <div class="text-[10px] font-mono text-slate-500 dark:text-slate-400 flex items-center gap-1 mt-0.5">
                                            <svg class="w-3 h-3 text-slate-400 shrink-0" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor">
                                                <path stroke-linecap="round" stroke-linejoin="round" d="M12 6v6h4.5m4.5 0a9 9 0 1 1-18 0 9 9 0 0 1 18 0Z" />
                                            </svg>
                                            <span>{{ \Carbon\Carbon::parse($log->date_create)->format('H:i:s') }} WIB</span>
                                        </div>
                                    </td>

                                    <!-- 4. User Update -->
                                    <td class="py-3 px-4 align-top whitespace-nowrap">
                                        <div class="inline-flex items-center gap-1.5">
                                            <div class="w-5 h-5 rounded-full bg-blue-100 dark:bg-blue-950/80 border border-blue-200 dark:border-blue-800 text-blue-700 dark:text-blue-300 text-[10px] font-bold flex items-center justify-center shrink-0 uppercase shadow-2xs">
                                                {{ substr($log->user_create ?: 'S', 0, 1) }}
                                            </div>
                                            <span class="font-semibold text-slate-800 dark:text-slate-200 uppercase text-xs tracking-tight">
                                                {{ $log->user_create ?: 'SYSTEM' }}
                                            </span>
                                        </div>
                                    </td>
                                </tr>
                            @empty
                                <tr class="hover:bg-slate-50/50 dark:hover:bg-slate-800/40 transition">
                                    <td class="py-3 px-4 align-top whitespace-nowrap">
                                        <div>
                                            <span class="inline-flex items-center gap-1.5 px-2 py-0.5 rounded-md text-[11px] font-semibold bg-blue-50 text-blue-700 border border-blue-200/80 dark:bg-blue-950/40 dark:text-blue-400 dark:border-blue-800/60 shadow-2xs whitespace-nowrap">
                                                <span class="w-1.5 h-1.5 rounded-full bg-blue-500 shrink-0"></span>
                                                <span>{{ $customer->desc_registrasi ?? 'Registrasi' }}</span>
                                            </span>
                                        </div>
                                        <div class="text-[10px] font-mono text-slate-500 dark:text-slate-400 mt-1">
                                            {{ $customer->date_create ? \Carbon\Carbon::parse($customer->date_create)->translatedFormat('d M Y') : '-' }}
                                        </div>
                                    </td>
                                    <td class="py-3 px-4 align-top text-slate-700 dark:text-slate-300">
                                        <div class="font-bold text-slate-900 dark:text-slate-100 uppercase text-xs tracking-tight">
                                            REGISTRASI PELANGGAN BARU
                                        </div>
                                        <div class="mt-0.5 text-[11px] text-slate-600 dark:text-slate-400 leading-relaxed">
                                            <span class="font-semibold text-slate-700 dark:text-slate-300">Sales:</span>
                                            <span class="text-slate-800 dark:text-slate-200 font-normal ml-0.5">{{ $customer->nama_sales ?: '-' }}</span>
                                        </div>
                                    </td>
                                    <td class="py-3 px-4 align-top whitespace-nowrap">
                                        <div class="font-semibold text-slate-800 dark:text-slate-200 text-xs">
                                            {{ $customer->date_create ? \Carbon\Carbon::parse($customer->date_create)->translatedFormat('d M Y') : '-' }}
                                        </div>
                                        @if($customer->date_create)
                                            <div class="text-[10px] font-mono text-slate-500 dark:text-slate-400 flex items-center gap-1 mt-0.5">
                                                <svg class="w-3 h-3 text-slate-400 shrink-0" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor">
                                                    <path stroke-linecap="round" stroke-linejoin="round" d="M12 6v6h4.5m4.5 0a9 9 0 1 1-18 0 9 9 0 0 1 18 0Z" />
                                                </svg>
                                                <span>{{ \Carbon\Carbon::parse($customer->date_create)->format('H:i:s') }} WIB</span>
                                            </div>
                                        @endif
                                    </td>
                                    <td class="py-3 px-4 align-top whitespace-nowrap">
                                        <div class="inline-flex items-center gap-1.5">
                                            <div class="w-5 h-5 rounded-full bg-blue-100 dark:bg-blue-950/80 border border-blue-200 dark:border-blue-800 text-blue-700 dark:text-blue-300 text-[10px] font-bold flex items-center justify-center shrink-0 uppercase shadow-2xs">
                                                {{ substr($customer->user_create ?: 'D', 0, 1) }}
                                            </div>
                                            <span class="font-semibold text-slate-800 dark:text-slate-200 uppercase text-xs tracking-tight">
                                                {{ $customer->user_create ?: 'DRAFFTER' }}
                                            </span>
                                        </div>
                                    </td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>

                <!-- ======================================================= -->
                <!-- 2. TAB CONTENT: ARSIP DOKUMEN & FOTO (EXACT MATCH)     -->
                <!-- ======================================================= -->
                <div x-show="activeTab === 'arsip'" x-cloak class="p-6 space-y-8">
                    
                    <!-- ================= SECTION 1: FOTO ================= -->
                    <div class="space-y-3">
                        <div class="flex items-center justify-between">
                            <div>
                                <h3 class="text-xs font-bold text-slate-800 dark:text-white uppercase tracking-wider">
                                    Dokumen Persyaratan (Foto)
                                </h3>
                                <p class="text-[11px] text-slate-500 dark:text-slate-400 mt-0.5">
                                    Foto identitas pelanggan, denah lokasi, dan dokumentasi tempat tinggal.
                                </p>
                            </div>
                        </div>

                        <div class="grid grid-cols-1 sm:grid-cols-2 md:grid-cols-3 gap-4">
                            
                            <!-- 1. KTP.jpeg -->
                            @php
                                $ktpFile = $customer->foto_ktp ?? null;
                                $ktpUrl = $ktpFile ? asset('uploads/registrasi/' . $ktpFile) : null;
                            @endphp
                            <div class="p-4 rounded-2xl border {{ $ktpFile ? 'border-blue-500/30 bg-blue-500/[0.02]' : 'border-slate-200 dark:border-slate-800 bg-white dark:bg-slate-950/70' }} shadow-sm hover:shadow-md transition flex flex-col items-center justify-between text-center min-h-[175px] group">
                                <div class="w-full flex items-center justify-between mb-2">
                                    <span class="px-2 py-0.5 rounded-full text-[9px] font-bold {{ $ktpFile ? 'bg-emerald-500/15 text-emerald-400 border border-emerald-500/20' : 'bg-slate-800 text-slate-400' }}">
                                        {{ $ktpFile ? 'Tersedia' : 'Belum Ada' }}
                                    </span>
                                    <span class="text-[9px] font-bold tracking-wider px-1.5 py-0.5 rounded bg-slate-800 text-slate-400 border border-slate-700/50">JPG</span>
                                </div>
                                
                                <div class="w-11 h-11 rounded-xl bg-blue-500/10 border border-blue-500/20 flex items-center justify-center text-blue-500 my-1 group-hover:scale-105 transition">
                                    <svg class="w-5 h-5" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.8" stroke="currentColor">
                                        <path stroke-linecap="round" stroke-linejoin="round" d="M15 9h3.75M15 12h3.75M15 15h3.75M4.5 19.5h15a2.25 2.25 0 0 0 2.25-2.25V6.75A2.25 2.25 0 0 0 19.5 4.5h-15A2.25 2.25 0 0 0 2.25 6.75v10.5A2.25 2.25 0 0 0 4.5 19.5Zm6-10.125a1.875 1.875 0 1 1-3.75 0 1.875 1.875 0 0 1 3.75 0Zm1.294 6.364a4.125 4.125 0 0 0-6.338 0 .375.375 0 0 0 .28.611h5.778a.375.375 0 0 0 .28-.611Z" />
                                    </svg>
                                </div>

                                <div class="my-1 space-y-0.5">
                                    <span class="block text-xs font-bold text-slate-800 dark:text-slate-200">Foto KTP</span>
                                    <span class="block text-[10px] text-slate-400">KTP.jpeg</span>
                                </div>

                                <div class="w-full pt-2 border-t border-slate-100 dark:border-slate-800/80 flex items-center justify-center gap-2 mt-1">
                                    @if($ktpUrl)
                                        <a href="{{ $ktpUrl }}" download target="_blank" class="flex-1 py-1.5 px-2 rounded-lg bg-blue-600/20 hover:bg-blue-600 text-blue-400 hover:text-white text-[10px] font-bold transition flex items-center justify-center gap-1 border border-blue-500/30" title="Unduh KTP">
                                            <svg class="w-3.5 h-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M3 16.5v2.25A2.25 2.25 0 005.25 21h13.5A2.25 2.25 0 0021 18.75V16.5M16.5 12L12 16.5m0 0L7.5 12m4.5 4.5V3"/></svg>
                                            <span>Unduh</span>
                                        </a>
                                        <button type="button" @click="openUploadModal('foto_ktp', 'Foto KTP')" class="py-1.5 px-2.5 rounded-lg bg-slate-800 hover:bg-slate-700 text-slate-300 text-[10px] font-semibold transition flex items-center gap-1 border border-slate-700/50" title="Ganti Foto KTP">
                                            <svg class="w-3.5 h-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M3 16.5v2.25A2.25 2.25 0 0 0 5.25 21h13.5A2.25 2.25 0 0 0 21 18.75V16.5m-13.5-9L12 3m0 0 4.5 4.5M12 3v13.5"/></svg>
                                            <span>Ganti</span>
                                        </button>
                                    @else
                                        <button type="button" @click="openUploadModal('foto_ktp', 'Foto KTP')" class="w-full py-1.5 px-2 rounded-lg bg-slate-800 hover:bg-slate-700 text-slate-300 hover:text-white text-[10px] font-semibold transition flex items-center justify-center gap-1 border border-slate-700/50" title="Upload Foto KTP">
                                            <svg class="w-3.5 h-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M3 16.5v2.25A2.25 2.25 0 0 0 5.25 21h13.5A2.25 2.25 0 0 0 21 18.75V16.5m-13.5-9L12 3m0 0 4.5 4.5M12 3v13.5"/></svg>
                                            <span>Upload Foto KTP</span>
                                        </button>
                                    @endif
                                </div>
                            </div>

                            <!-- 2. Rumah.jpeg -->
                            @php
                                $rumahFile = $customer->foto_rumah ?? null;
                                $rumahUrl = $rumahFile ? asset('uploads/registrasi/' . $rumahFile) : null;
                            @endphp
                            <div class="p-4 rounded-2xl border {{ $rumahFile ? 'border-amber-500/30 bg-amber-500/[0.02]' : 'border-slate-200 dark:border-slate-800 bg-white dark:bg-slate-950/70' }} shadow-sm hover:shadow-md transition flex flex-col items-center justify-between text-center min-h-[175px] group">
                                <div class="w-full flex items-center justify-between mb-2">
                                    <span class="px-2 py-0.5 rounded-full text-[9px] font-bold {{ $rumahFile ? 'bg-emerald-500/15 text-emerald-400 border border-emerald-500/20' : 'bg-slate-800 text-slate-400' }}">
                                        {{ $rumahFile ? 'Tersedia' : 'Belum Ada' }}
                                    </span>
                                    <span class="text-[9px] font-bold tracking-wider px-1.5 py-0.5 rounded bg-slate-800 text-slate-400 border border-slate-700/50">JPG</span>
                                </div>
                                
                                <div class="w-11 h-11 rounded-xl bg-amber-500/10 border border-amber-500/20 flex items-center justify-center text-amber-500 my-1 group-hover:scale-105 transition">
                                    <svg class="w-5 h-5" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.8" stroke="currentColor">
                                        <path stroke-linecap="round" stroke-linejoin="round" d="m2.25 12 8.954-8.955c.44-.439 1.152-.439 1.591 0L21.75 12M4.5 9.75v10.125c0 .621.504 1.125 1.125 1.125H9.75v-4.875c0-.621.504-1.125 1.125-1.125h2.25c.621 0 1.125.504 1.125 1.125V21h4.125c.621 0 1.125-.504 1.125-1.125V9.75M8.25 21h8.25" />
                                    </svg>
                                </div>

                                <div class="my-1 space-y-0.5">
                                    <span class="block text-xs font-bold text-slate-800 dark:text-slate-200">Foto Rumah / Lokasi</span>
                                    <span class="block text-[10px] text-slate-400">Rumah.jpeg</span>
                                </div>

                                <div class="w-full pt-2 border-t border-slate-100 dark:border-slate-800/80 flex items-center justify-center gap-2 mt-1">
                                    @if($rumahUrl)
                                        <a href="{{ $rumahUrl }}" download target="_blank" class="flex-1 py-1.5 px-2 rounded-lg bg-blue-600/20 hover:bg-blue-600 text-blue-400 hover:text-white text-[10px] font-bold transition flex items-center justify-center gap-1 border border-blue-500/30" title="Unduh Foto Rumah">
                                            <svg class="w-3.5 h-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M3 16.5v2.25A2.25 2.25 0 005.25 21h13.5A2.25 2.25 0 0021 18.75V16.5M16.5 12L12 16.5m0 0L7.5 12m4.5 4.5V3"/></svg>
                                            <span>Unduh</span>
                                        </a>
                                        <button type="button" @click="openUploadModal('foto_rumah', 'Foto Rumah')" class="py-1.5 px-2.5 rounded-lg bg-slate-800 hover:bg-slate-700 text-slate-300 text-[10px] font-semibold transition flex items-center gap-1 border border-slate-700/50" title="Ganti Foto Rumah">
                                            <svg class="w-3.5 h-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M3 16.5v2.25A2.25 2.25 0 0 0 5.25 21h13.5A2.25 2.25 0 0 0 21 18.75V16.5m-13.5-9L12 3m0 0 4.5 4.5M12 3v13.5"/></svg>
                                            <span>Ganti</span>
                                        </button>
                                    @else
                                        <button type="button" @click="openUploadModal('foto_rumah', 'Foto Rumah')" class="w-full py-1.5 px-2 rounded-lg bg-slate-800 hover:bg-slate-700 text-slate-300 hover:text-white text-[10px] font-semibold transition flex items-center justify-center gap-1 border border-slate-700/50" title="Upload Foto Rumah">
                                            <svg class="w-3.5 h-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M3 16.5v2.25A2.25 2.25 0 0 0 5.25 21h13.5A2.25 2.25 0 0 0 21 18.75V16.5m-13.5-9L12 3m0 0 4.5 4.5M12 3v13.5"/></svg>
                                            <span>Upload Foto Rumah</span>
                                        </button>
                                    @endif
                                </div>
                            </div>

                            <!-- 3. PETA.jpeg -->
                            @php
                                $petaFile = $customer->foto_peta ?? null;
                                $petaUrl = $petaFile ? asset('uploads/registrasi/' . $petaFile) : null;
                            @endphp
                            <div class="p-4 rounded-2xl border {{ $petaFile ? 'border-teal-500/30 bg-teal-500/[0.02]' : 'border-slate-200 dark:border-slate-800 bg-white dark:bg-slate-950/70' }} shadow-sm hover:shadow-md transition flex flex-col items-center justify-between text-center min-h-[175px] group">
                                <div class="w-full flex items-center justify-between mb-2">
                                    <span class="px-2 py-0.5 rounded-full text-[9px] font-bold {{ $petaFile ? 'bg-emerald-500/15 text-emerald-400 border border-emerald-500/20' : 'bg-slate-800 text-slate-400' }}">
                                        {{ $petaFile ? 'Tersedia' : 'Belum Ada' }}
                                    </span>
                                    <span class="text-[9px] font-bold tracking-wider px-1.5 py-0.5 rounded bg-slate-800 text-slate-400 border border-slate-700/50">JPG</span>
                                </div>
                                
                                <div class="w-11 h-11 rounded-xl bg-teal-500/10 border border-teal-500/20 flex items-center justify-center text-teal-500 my-1 group-hover:scale-105 transition">
                                    <svg class="w-5 h-5" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.8" stroke="currentColor">
                                        <path stroke-linecap="round" stroke-linejoin="round" d="M9 6.75V15m6-6v8.25m.503 3.498 4.875-2.437c.381-.19.622-.58.622-1.006V4.82c0-.836-.88-1.38-1.628-1.006l-3.869 1.934c-.317.159-.69.159-1.006 0L9.503 3.252a1.125 1.125 0 0 0-1.006 0L3.622 5.689C3.24 5.88 3 6.27 3 6.695V19.18c0 .836.88 1.38 1.628 1.006l3.869-1.934c.317-.159.69-.159 1.006 0l4.994 2.497c.317.158.69.158 1.006 0Z" />
                                    </svg>
                                </div>

                                <div class="my-1 space-y-0.5">
                                    <span class="block text-xs font-bold text-slate-800 dark:text-slate-200">Denah Peta Lokasi</span>
                                    <span class="block text-[10px] text-slate-400">PETA.jpeg</span>
                                </div>

                                <div class="w-full pt-2 border-t border-slate-100 dark:border-slate-800/80 flex items-center justify-center gap-2 mt-1">
                                    @if($petaUrl)
                                        <a href="{{ $petaUrl }}" download target="_blank" class="flex-1 py-1.5 px-2 rounded-lg bg-blue-600/20 hover:bg-blue-600 text-blue-400 hover:text-white text-[10px] font-bold transition flex items-center justify-center gap-1 border border-blue-500/30" title="Unduh Denah Peta">
                                            <svg class="w-3.5 h-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M3 16.5v2.25A2.25 2.25 0 005.25 21h13.5A2.25 2.25 0 0021 18.75V16.5M16.5 12L12 16.5m0 0L7.5 12m4.5 4.5V3"/></svg>
                                            <span>Unduh</span>
                                        </a>
                                        <button type="button" @click="openUploadModal('foto_peta', 'Foto Denah Peta')" class="py-1.5 px-2.5 rounded-lg bg-slate-800 hover:bg-slate-700 text-slate-300 text-[10px] font-semibold transition flex items-center gap-1 border border-slate-700/50" title="Ganti Foto Denah Peta">
                                            <svg class="w-3.5 h-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M3 16.5v2.25A2.25 2.25 0 0 0 5.25 21h13.5A2.25 2.25 0 0 0 21 18.75V16.5m-13.5-9L12 3m0 0 4.5 4.5M12 3v13.5"/></svg>
                                            <span>Ganti</span>
                                        </button>
                                    @else
                                        <button type="button" @click="openUploadModal('foto_peta', 'Foto Denah Peta')" class="w-full py-1.5 px-2 rounded-lg bg-slate-800 hover:bg-slate-700 text-slate-300 hover:text-white text-[10px] font-semibold transition flex items-center justify-center gap-1 border border-slate-700/50" title="Upload Foto Peta">
                                            <svg class="w-3.5 h-3.5" fill="none" viewBox="0 0 24 24" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M3 16.5v2.25A2.25 2.25 0 0 0 5.25 21h13.5A2.25 2.25 0 0 0 21 18.75V16.5m-13.5-9L12 3m0 0 4.5 4.5M12 3v13.5"/></svg>
                                            <span>Upload Denah Peta</span>
                                        </button>
                                    @endif
                                </div>
                            </div>

                        </div>
                    </div>

                    <!-- ================= SECTION 2: SCAN DOKUMEN (UPLOAD MASTER DOKUMEN DILEGALISIR) ================= -->
                    <div class="space-y-3 pt-2">
                        <div class="flex items-center justify-between">
                            <div>
                                <h3 class="text-xs font-bold text-slate-800 dark:text-white uppercase tracking-wider">
                                    Scan Dokumen Legalisir
                                </h3>
                                <p class="text-[11px] text-slate-500 dark:text-slate-400 mt-0.5">
                                    Dokumen fisik/digital resmi yang sudah ditandatangani dan dilegalisir basah.
                                </p>
                            </div>
                        </div>

                        <div class="grid grid-cols-1 sm:grid-cols-2 md:grid-cols-4 gap-4">
                            
                            <!-- 1. Berlangganan -->
                            @php
                                $docLangganan = $customer->doc_berlangganan ?? null;
                            @endphp
                            <div class="p-4 rounded-2xl border {{ $docLangganan ? 'border-blue-500/30 bg-blue-500/[0.02]' : 'border-slate-200 dark:border-slate-800 bg-white dark:bg-slate-950/70' }} shadow-sm hover:shadow-md transition flex flex-col items-center justify-between text-center min-h-[175px] group">
                                <div class="w-full flex items-center justify-between mb-2">
                                    <span class="px-2 py-0.5 rounded-full text-[9px] font-bold {{ $docLangganan ? 'bg-emerald-500/15 text-emerald-400 border border-emerald-500/20' : 'bg-slate-800 text-slate-400' }}">
                                        {{ $docLangganan ? 'Tersedia' : 'Belum Ada' }}
                                    </span>
                                    <span class="text-[9px] font-bold tracking-wider px-1.5 py-0.5 rounded bg-blue-500/10 text-blue-400 border border-blue-500/20">SCAN</span>
                                </div>
                                
                                <div class="w-11 h-11 rounded-xl bg-blue-500/10 border border-blue-500/20 flex items-center justify-center text-blue-500 my-1 group-hover:scale-105 transition">
                                    <svg class="w-5 h-5" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.8" stroke="currentColor">
                                        <path stroke-linecap="round" stroke-linejoin="round" d="M19.5 14.25v-2.625a3.375 3.375 0 0 0-3.375-3.375h-1.5A1.125 1.125 0 0 1 13.5 7.125v-1.5a3.375 3.375 0 0 0-3.375-3.375H8.25m0 12.75h7.5m-7.5 3H12M10.5 2.25H5.625c-.621 0-1.125.504-1.125 1.125v17.25c0 .621.504 1.125 1.125 1.125h12.75c.621 0 1.125-.504 1.125-1.125V11.25a9 9 0 0 0-9-9Z" />
                                    </svg>
                                </div>

                                <div class="my-1 space-y-0.5">
                                    <span class="block text-xs font-bold text-slate-800 dark:text-slate-200">Form Berlangganan</span>
                                    <span class="block text-[10px] text-slate-400">Scan Legalisir</span>
                                </div>

                                <div class="w-full pt-2 border-t border-slate-100 dark:border-slate-800/80 flex items-center justify-center gap-2 mt-1">
                                    @if($docLangganan)
                                        <a href="{{ asset('uploads/registrasi/' . $docLangganan) }}" download target="_blank" class="flex-1 py-1.5 px-2 rounded-lg bg-blue-600/20 hover:bg-blue-600 text-blue-400 hover:text-white text-[10px] font-bold transition flex items-center justify-center gap-1 border border-blue-500/30" title="Unduh Dokumen">
                                            <svg class="w-3.5 h-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M3 16.5v2.25A2.25 2.25 0 005.25 21h13.5A2.25 2.25 0 0021 18.75V16.5M16.5 12L12 16.5m0 0L7.5 12m4.5 4.5V3"/></svg>
                                            <span>Unduh</span>
                                        </a>
                                        <button type="button" @click="openUploadModal('doc_berlangganan', 'Scan Dokumen Berlangganan Legalisir')" class="py-1.5 px-2.5 rounded-lg bg-slate-800 hover:bg-slate-700 text-slate-300 text-[10px] font-semibold transition flex items-center gap-1 border border-slate-700/50" title="Ganti Berkas">
                                            <svg class="w-3.5 h-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M3 16.5v2.25A2.25 2.25 0 0 0 5.25 21h13.5A2.25 2.25 0 0 0 21 18.75V16.5m-13.5-9L12 3m0 0 4.5 4.5M12 3v13.5"/></svg>
                                            <span>Ganti</span>
                                        </button>
                                    @else
                                        <button type="button" @click="openUploadModal('doc_berlangganan', 'Scan Dokumen Berlangganan Legalisir')" class="w-full py-1.5 px-2 rounded-lg bg-slate-800 hover:bg-slate-700 text-slate-300 hover:text-white text-[10px] font-semibold transition flex items-center justify-center gap-1 border border-slate-700/50" title="Upload Scan Dokumen">
                                            <svg class="w-3.5 h-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M3 16.5v2.25A2.25 2.25 0 0 0 5.25 21h13.5A2.25 2.25 0 0 0 21 18.75V16.5m-13.5-9L12 3m0 0 4.5 4.5M12 3v13.5"/></svg>
                                            <span>Upload Scan</span>
                                        </button>
                                    @endif
                                </div>
                            </div>

                            <!-- 2. Survey -->
                            @php
                                $docSurvey = $customer->doc_survey ?? null;
                            @endphp
                            <div class="p-4 rounded-2xl border {{ $docSurvey ? 'border-amber-500/30 bg-amber-500/[0.02]' : 'border-slate-200 dark:border-slate-800 bg-white dark:bg-slate-950/70' }} shadow-sm hover:shadow-md transition flex flex-col items-center justify-between text-center min-h-[175px] group">
                                <div class="w-full flex items-center justify-between mb-2">
                                    <span class="px-2 py-0.5 rounded-full text-[9px] font-bold {{ $docSurvey ? 'bg-emerald-500/15 text-emerald-400 border border-emerald-500/20' : 'bg-slate-800 text-slate-400' }}">
                                        {{ $docSurvey ? 'Tersedia' : 'Belum Ada' }}
                                    </span>
                                    <span class="text-[9px] font-bold tracking-wider px-1.5 py-0.5 rounded bg-amber-500/10 text-amber-400 border border-amber-500/20">SCAN</span>
                                </div>
                                
                                <div class="w-11 h-11 rounded-xl bg-amber-500/10 border border-amber-500/20 flex items-center justify-center text-amber-500 my-1 group-hover:scale-105 transition">
                                    <svg class="w-5 h-5" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.8" stroke="currentColor">
                                        <path stroke-linecap="round" stroke-linejoin="round" d="M19.5 14.25v-2.625a3.375 3.375 0 0 0-3.375-3.375h-1.5A1.125 1.125 0 0 1 13.5 7.125v-1.5a3.375 3.375 0 0 0-3.375-3.375H8.25m0 12.75h7.5m-7.5 3H12M10.5 2.25H5.625c-.621 0-1.125.504-1.125 1.125v17.25c0 .621.504 1.125 1.125 1.125h12.75c.621 0 1.125-.504 1.125-1.125V11.25a9 9 0 0 0-9-9Z" />
                                    </svg>
                                </div>

                                <div class="my-1 space-y-0.5">
                                    <span class="block text-xs font-bold text-slate-800 dark:text-slate-200">Surat Tugas Survey</span>
                                    <span class="block text-[10px] text-slate-400">Scan Legalisir</span>
                                </div>

                                <div class="w-full pt-2 border-t border-slate-100 dark:border-slate-800/80 flex items-center justify-center gap-2 mt-1">
                                    @if($docSurvey)
                                        <a href="{{ asset('uploads/registrasi/' . $docSurvey) }}" download target="_blank" class="flex-1 py-1.5 px-2 rounded-lg bg-blue-600/20 hover:bg-blue-600 text-blue-400 hover:text-white text-[10px] font-bold transition flex items-center justify-center gap-1 border border-blue-500/30" title="Unduh Dokumen">
                                            <svg class="w-3.5 h-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M3 16.5v2.25A2.25 2.25 0 005.25 21h13.5A2.25 2.25 0 0021 18.75V16.5M16.5 12L12 16.5m0 0L7.5 12m4.5 4.5V3"/></svg>
                                            <span>Unduh</span>
                                        </a>
                                        <button type="button" @click="openUploadModal('doc_survey', 'Scan Dokumen Survey Legalisir')" class="py-1.5 px-2.5 rounded-lg bg-slate-800 hover:bg-slate-700 text-slate-300 text-[10px] font-semibold transition flex items-center gap-1 border border-slate-700/50" title="Ganti Berkas">
                                            <svg class="w-3.5 h-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M3 16.5v2.25A2.25 2.25 0 0 0 5.25 21h13.5A2.25 2.25 0 0 0 21 18.75V16.5m-13.5-9L12 3m0 0 4.5 4.5M12 3v13.5"/></svg>
                                            <span>Ganti</span>
                                        </button>
                                    @else
                                        <button type="button" @click="openUploadModal('doc_survey', 'Scan Dokumen Survey Legalisir')" class="w-full py-1.5 px-2 rounded-lg bg-slate-800 hover:bg-slate-700 text-slate-300 hover:text-white text-[10px] font-semibold transition flex items-center justify-center gap-1 border border-slate-700/50" title="Upload Scan Dokumen">
                                            <svg class="w-3.5 h-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M3 16.5v2.25A2.25 2.25 0 0 0 5.25 21h13.5A2.25 2.25 0 0 0 21 18.75V16.5m-13.5-9L12 3m0 0 4.5 4.5M12 3v13.5"/></svg>
                                            <span>Upload Scan</span>
                                        </button>
                                    @endif
                                </div>
                            </div>

                            <!-- 3. Instalasi -->
                            @php
                                $docInstalasi = $customer->doc_instalasi ?? null;
                            @endphp
                            <div class="p-4 rounded-2xl border {{ $docInstalasi ? 'border-teal-500/30 bg-teal-500/[0.02]' : 'border-slate-200 dark:border-slate-800 bg-white dark:bg-slate-950/70' }} shadow-sm hover:shadow-md transition flex flex-col items-center justify-between text-center min-h-[175px] group">
                                <div class="w-full flex items-center justify-between mb-2">
                                    <span class="px-2 py-0.5 rounded-full text-[9px] font-bold {{ $docInstalasi ? 'bg-emerald-500/15 text-emerald-400 border border-emerald-500/20' : 'bg-slate-800 text-slate-400' }}">
                                        {{ $docInstalasi ? 'Tersedia' : 'Belum Ada' }}
                                    </span>
                                    <span class="text-[9px] font-bold tracking-wider px-1.5 py-0.5 rounded bg-teal-500/10 text-teal-400 border border-teal-500/20">SCAN</span>
                                </div>
                                
                                <div class="w-11 h-11 rounded-xl bg-teal-500/10 border border-teal-500/20 flex items-center justify-center text-teal-500 my-1 group-hover:scale-105 transition">
                                    <svg class="w-5 h-5" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.8" stroke="currentColor">
                                        <path stroke-linecap="round" stroke-linejoin="round" d="M19.5 14.25v-2.625a3.375 3.375 0 0 0-3.375-3.375h-1.5A1.125 1.125 0 0 1 13.5 7.125v-1.5a3.375 3.375 0 0 0-3.375-3.375H8.25m0 12.75h7.5m-7.5 3H12M10.5 2.25H5.625c-.621 0-1.125.504-1.125 1.125v17.25c0 .621.504 1.125 1.125 1.125h12.75c.621 0 1.125-.504 1.125-1.125V11.25a9 9 0 0 0-9-9Z" />
                                    </svg>
                                </div>

                                <div class="my-1 space-y-0.5">
                                    <span class="block text-xs font-bold text-slate-800 dark:text-slate-200">Surat Instalasi</span>
                                    <span class="block text-[10px] text-slate-400">Scan Legalisir</span>
                                </div>

                                <div class="w-full pt-2 border-t border-slate-100 dark:border-slate-800/80 flex items-center justify-center gap-2 mt-1">
                                    @if($docInstalasi)
                                        <a href="{{ asset('uploads/registrasi/' . $docInstalasi) }}" download target="_blank" class="flex-1 py-1.5 px-2 rounded-lg bg-blue-600/20 hover:bg-blue-600 text-blue-400 hover:text-white text-[10px] font-bold transition flex items-center justify-center gap-1 border border-blue-500/30" title="Unduh Dokumen">
                                            <svg class="w-3.5 h-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M3 16.5v2.25A2.25 2.25 0 005.25 21h13.5A2.25 2.25 0 0021 18.75V16.5M16.5 12L12 16.5m0 0L7.5 12m4.5 4.5V3"/></svg>
                                            <span>Unduh</span>
                                        </a>
                                        <button type="button" @click="openUploadModal('doc_instalasi', 'Scan Dokumen Instalasi Legalisir')" class="py-1.5 px-2.5 rounded-lg bg-slate-800 hover:bg-slate-700 text-slate-300 text-[10px] font-semibold transition flex items-center gap-1 border border-slate-700/50" title="Ganti Berkas">
                                            <svg class="w-3.5 h-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M3 16.5v2.25A2.25 2.25 0 0 0 5.25 21h13.5A2.25 2.25 0 0 0 21 18.75V16.5m-13.5-9L12 3m0 0 4.5 4.5M12 3v13.5"/></svg>
                                            <span>Ganti</span>
                                        </button>
                                    @else
                                        <button type="button" @click="openUploadModal('doc_instalasi', 'Scan Dokumen Instalasi Legalisir')" class="w-full py-1.5 px-2 rounded-lg bg-slate-800 hover:bg-slate-700 text-slate-300 hover:text-white text-[10px] font-semibold transition flex items-center justify-center gap-1 border border-slate-700/50" title="Upload Scan Dokumen">
                                            <svg class="w-3.5 h-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M3 16.5v2.25A2.25 2.25 0 0 0 5.25 21h13.5A2.25 2.25 0 0 0 21 18.75V16.5m-13.5-9L12 3m0 0 4.5 4.5M12 3v13.5"/></svg>
                                            <span>Upload Scan</span>
                                        </button>
                                    @endif
                                </div>
                            </div>

                            <!-- 4. Aktivasi -->
                            @php
                                $docAktivasi = $customer->doc_aktivasi ?? null;
                            @endphp
                            <div class="p-4 rounded-2xl border {{ $docAktivasi ? 'border-purple-500/30 bg-purple-500/[0.02]' : 'border-slate-200 dark:border-slate-800 bg-white dark:bg-slate-950/70' }} shadow-sm hover:shadow-md transition flex flex-col items-center justify-between text-center min-h-[175px] group">
                                <div class="w-full flex items-center justify-between mb-2">
                                    <span class="px-2 py-0.5 rounded-full text-[9px] font-bold {{ $docAktivasi ? 'bg-emerald-500/15 text-emerald-400 border border-emerald-500/20' : 'bg-slate-800 text-slate-400' }}">
                                        {{ $docAktivasi ? 'Tersedia' : 'Belum Ada' }}
                                    </span>
                                    <span class="text-[9px] font-bold tracking-wider px-1.5 py-0.5 rounded bg-purple-500/10 text-purple-400 border border-purple-500/20">SCAN</span>
                                </div>
                                
                                <div class="w-11 h-11 rounded-xl bg-purple-500/10 border border-purple-500/20 flex items-center justify-center text-purple-500 my-1 group-hover:scale-105 transition">
                                    <svg class="w-5 h-5" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.8" stroke="currentColor">
                                        <path stroke-linecap="round" stroke-linejoin="round" d="M19.5 14.25v-2.625a3.375 3.375 0 0 0-3.375-3.375h-1.5A1.125 1.125 0 0 1 13.5 7.125v-1.5a3.375 3.375 0 0 0-3.375-3.375H8.25m0 12.75h7.5m-7.5 3H12M10.5 2.25H5.625c-.621 0-1.125.504-1.125 1.125v17.25c0 .621.504 1.125 1.125 1.125h12.75c.621 0 1.125-.504 1.125-1.125V11.25a9 9 0 0 0-9-9Z" />
                                    </svg>
                                </div>

                                <div class="my-1 space-y-0.5">
                                    <span class="block text-xs font-bold text-slate-800 dark:text-slate-200">Berita Acara Aktivasi</span>
                                    <span class="block text-[10px] text-slate-400">Scan Legalisir</span>
                                </div>

                                <div class="w-full pt-2 border-t border-slate-100 dark:border-slate-800/80 flex items-center justify-center gap-2 mt-1">
                                    @if($docAktivasi)
                                        <a href="{{ asset('uploads/registrasi/' . $docAktivasi) }}" download target="_blank" class="flex-1 py-1.5 px-2 rounded-lg bg-blue-600/20 hover:bg-blue-600 text-blue-400 hover:text-white text-[10px] font-bold transition flex items-center justify-center gap-1 border border-blue-500/30" title="Unduh Dokumen">
                                            <svg class="w-3.5 h-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M3 16.5v2.25A2.25 2.25 0 005.25 21h13.5A2.25 2.25 0 0021 18.75V16.5M16.5 12L12 16.5m0 0L7.5 12m4.5 4.5V3"/></svg>
                                            <span>Unduh</span>
                                        </a>
                                        <button type="button" @click="openUploadModal('doc_aktivasi', 'Scan Dokumen Aktivasi Legalisir')" class="py-1.5 px-2.5 rounded-lg bg-slate-800 hover:bg-slate-700 text-slate-300 text-[10px] font-semibold transition flex items-center gap-1 border border-slate-700/50" title="Ganti Berkas">
                                            <svg class="w-3.5 h-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M3 16.5v2.25A2.25 2.25 0 0 0 5.25 21h13.5A2.25 2.25 0 0 0 21 18.75V16.5m-13.5-9L12 3m0 0 4.5 4.5M12 3v13.5"/></svg>
                                            <span>Ganti</span>
                                        </button>
                                    @else
                                        <button type="button" @click="openUploadModal('doc_aktivasi', 'Scan Dokumen Aktivasi Legalisir')" class="w-full py-1.5 px-2 rounded-lg bg-slate-800 hover:bg-slate-700 text-slate-300 hover:text-white text-[10px] font-semibold transition flex items-center justify-center gap-1 border border-slate-700/50" title="Upload Scan Dokumen">
                                            <svg class="w-3.5 h-3.5" fill="none" viewBox="0 0 24 24" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M3 16.5v2.25A2.25 2.25 0 0 0 5.25 21h13.5A2.25 2.25 0 0 0 21 18.75V16.5m-13.5-9L12 3m0 0 4.5 4.5M12 3v13.5"/></svg>
                                            <span>Upload Scan</span>
                                        </button>
                                    @endif
                                </div>
                            </div>

                        </div>
                    </div>

                    <!-- ================= SECTION 3: MASTER DOKUMEN (DOCX TEMPLATES) ================= -->
                    <div class="space-y-3 pt-2">
                        <div class="flex items-center justify-between">
                            <div>
                                <h3 class="text-xs font-bold text-slate-800 dark:text-white uppercase tracking-wider">
                                    Master Dokumen
                                </h3>
                                <p class="text-[11px] text-slate-500 dark:text-slate-400 mt-0.5">
                                    Dokumen resmi otomatis per-user siap cetak & ekspor ke format PDF atau Word (.doc).
                                </p>
                            </div>
                        </div>

                        <div class="grid grid-cols-1 sm:grid-cols-2 md:grid-cols-3 lg:grid-cols-4 gap-4">
                            
                            @php
                                $masterTemplates = [
                                    [
                                        'name' => 'langganan.docx', 
                                        'label' => 'langganan.docx',
                                        'desc' => 'Form Berlangganan',
                                        'url' => route('teknik.dokumen.langganan', $customer->nomor_internet),
                                        'active' => true,
                                    ],
                                    [
                                        'name' => 'Survey.docx', 
                                        'label' => 'Survey.docx', 
                                        'desc' => 'Surat Tugas Survey', 
                                        'url' => route('teknik.dokumen.survey', $customer->nomor_internet), 
                                        'active' => true,
                                    ],
                                    [
                                        'name' => 'instalasi.docx', 
                                        'label' => 'instalasi.docx', 
                                        'desc' => 'Surat Tugas Instalasi', 
                                        'url' => route('teknik.dokumen.instalasi', $customer->nomor_internet), 
                                        'active' => true,
                                    ],
                                    [
                                        'name' => 'form_invoice.docx', 
                                        'label' => 'form_invoice.docx', 
                                        'desc' => 'Form Tagihan Invoice', 
                                        'url' => route('finance.dokumen.invoice', $customer->nomor_internet), 
                                        'active' => true,
                                    ],
                                    ['name' => 'aktivasi.docx', 'label' => 'aktivasi.docx', 'desc' => 'Form Aktivasi', 'url' => 'javascript:void(0)', 'active' => false],
                                    ['name' => 'terminasi.docx', 'label' => 'terminasi.docx', 'desc' => 'Form Terminasi', 'url' => 'javascript:void(0)', 'active' => false],
                                    ['name' => 'ubah_layanan.docx', 'label' => 'ubah_layanan.docx', 'desc' => 'Form Ubah Layanan', 'url' => 'javascript:void(0)', 'active' => false],
                                    ['name' => 'mapping.docx', 'label' => 'mapping.docx', 'desc' => 'Form Mapping', 'url' => 'javascript:void(0)', 'active' => false],
                                ];
                            @endphp

                            @foreach($masterTemplates as $tmpl)
                                <div class="p-4 rounded-2xl border {{ $tmpl['active'] ? 'border-blue-300 dark:border-blue-500/40 bg-blue-50/40 dark:bg-blue-950/20 hover:border-blue-500 dark:hover:border-blue-400 hover:shadow-md' : 'border-slate-200 dark:border-slate-800 bg-white dark:bg-slate-900/60 hover:border-slate-300 dark:hover:border-slate-700 hover:shadow-sm' }} transition-all duration-200 flex flex-col items-center justify-between text-center min-h-[220px] group">
                                    
                                    <!-- Top Status & Format Badges -->
                                    <div class="w-full flex items-center justify-between gap-2 mb-2">
                                        @if($tmpl['active'])
                                            <span class="inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-full text-[10px] font-bold bg-emerald-50 dark:bg-emerald-500/15 text-emerald-700 dark:text-emerald-400 border border-emerald-200 dark:border-emerald-500/25 shrink-0">
                                                <span class="w-1.5 h-1.5 rounded-full bg-emerald-500 dark:bg-emerald-400 animate-pulse"></span>
                                                <span>Siap Cetak</span>
                                            </span>
                                            <span class="text-[10px] font-bold tracking-wider px-2 py-0.5 rounded-md bg-blue-50 dark:bg-blue-500/15 text-blue-700 dark:text-blue-400 border border-blue-200 dark:border-blue-500/25 shrink-0">DOCX</span>
                                        @else
                                            <span class="px-2.5 py-0.5 rounded-full text-[10px] font-semibold bg-slate-100 dark:bg-slate-800 text-slate-600 dark:text-slate-400 border border-slate-200 dark:border-slate-700/60 shrink-0">
                                                Template
                                            </span>
                                            <span class="text-[10px] font-bold tracking-wider px-2 py-0.5 rounded-md bg-blue-50/80 dark:bg-blue-950/40 text-blue-600 dark:text-blue-400 border border-blue-200/80 dark:border-blue-800/60 shrink-0">DOCX</span>
                                        @endif
                                    </div>

                                    <!-- Clean Document Icon -->
                                    <div class="my-2">
                                        @if($tmpl['active'])
                                            <div class="w-12 h-12 rounded-xl bg-blue-50 dark:bg-blue-900/30 border border-blue-200 dark:border-blue-800/60 flex items-center justify-center text-blue-600 dark:text-blue-400 shadow-xs group-hover:scale-105 group-hover:bg-blue-600 group-hover:text-white group-hover:border-blue-600 transition-all duration-200">
                                                <svg class="w-6 h-6" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.8" stroke="currentColor">
                                                    <path stroke-linecap="round" stroke-linejoin="round" d="M19.5 14.25v-2.625a3.375 3.375 0 0 0-3.375-3.375h-1.5A1.125 1.125 0 0 1 13.5 7.125v-1.5a3.375 3.375 0 0 0-3.375-3.375H8.25m0 12.75h7.5m-7.5 3H12M10.5 2.25H5.625c-.621 0-1.125.504-1.125 1.125v17.25c0 .621.504 1.125 1.125 1.125h12.75c.621 0 1.125-.504 1.125-1.125V11.25a9 9 0 0 0-9-9Z" />
                                                </svg>
                                            </div>
                                        @else
                                            <div class="w-12 h-12 rounded-xl bg-slate-100 dark:bg-slate-800/60 border border-slate-200 dark:border-slate-700/60 flex items-center justify-center text-slate-400 dark:text-slate-500 group-hover:scale-105 group-hover:bg-slate-200 dark:group-hover:bg-slate-700 group-hover:text-slate-600 dark:group-hover:text-slate-300 transition-all duration-200">
                                                <svg class="w-6 h-6" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor">
                                                    <path stroke-linecap="round" stroke-linejoin="round" d="M19.5 14.25v-2.625a3.375 3.375 0 0 0-3.375-3.375h-1.5A1.125 1.125 0 0 1 13.5 7.125v-1.5a3.375 3.375 0 0 0-3.375-3.375H8.25m2.25 0H5.625c-.621 0-1.125.504-1.125 1.125v17.25c0 .621.504 1.125 1.125 1.125h12.75c.621 0 1.125-.504 1.125-1.125V11.25a9 9 0 0 0-9-9Z" />
                                                </svg>
                                            </div>
                                        @endif
                                    </div>

                                    <!-- Label & Desc -->
                                    <div class="my-1.5 space-y-0.5 w-full px-1">
                                        <span class="block text-xs font-bold text-slate-800 dark:text-slate-100 group-hover:text-blue-600 dark:group-hover:text-blue-400 transition truncate" title="{{ $tmpl['desc'] }}">
                                            {{ $tmpl['desc'] }}
                                        </span>
                                        <span class="block text-[11px] text-slate-500 dark:text-slate-400 font-mono truncate" title="{{ $tmpl['label'] }}">
                                            {{ $tmpl['label'] }}
                                        </span>
                                    </div>

                                    <!-- Bottom Action Buttons (Clean & Structured) -->
                                    <div class="w-full pt-3 border-t border-slate-100 dark:border-slate-800/80 mt-2">
                                        @if($tmpl['active'])
                                            <div class="space-y-1.5 w-full">
                                                <!-- Primary View / Print Button -->
                                                <a href="{{ $tmpl['url'] }}" target="_blank" class="w-full py-2 px-2.5 rounded-xl bg-blue-600 hover:bg-blue-500 text-white text-xs font-semibold transition flex items-center justify-center gap-1.5 shadow-sm shadow-blue-500/20" title="Buka & Cetak Dokumen">
                                                    <svg class="w-3.5 h-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M13.5 6H5.25A2.25 2.25 0 0 0 3 8.25v10.5A2.25 2.25 0 0 0 5.25 21h10.5A2.25 2.25 0 0 0 18 18.75V10.5m-10.5 6L21 3m0 0h-5.25M21 3v5.25"/></svg>
                                                    <span>Buka / Cetak</span>
                                                </a>

                                                <!-- Secondary Format Download Buttons -->
                                                <div class="grid grid-cols-2 gap-1.5 w-full">
                                                    <a href="{{ $tmpl['url'] }}?download=pdf" target="_blank" class="py-1.5 px-2 rounded-lg bg-emerald-50 hover:bg-emerald-600 text-emerald-700 hover:text-white dark:bg-emerald-500/15 dark:hover:bg-emerald-600 dark:text-emerald-400 text-[11px] font-semibold transition flex items-center justify-center gap-1 border border-emerald-200 dark:border-emerald-500/25" title="Download PDF">
                                                        <svg class="w-3 h-3" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.2"><path stroke-linecap="round" stroke-linejoin="round" d="M3 16.5v2.25A2.25 2.25 0 005.25 21h13.5A2.25 2.25 0 0021 18.75V16.5M16.5 12L12 16.5m0 0L7.5 12m4.5 4.5V3"/></svg>
                                                        <span>PDF</span>
                                                    </a>
                                                    <a href="{{ $tmpl['url'] }}?download=word" target="_blank" class="py-1.5 px-2 rounded-lg bg-indigo-50 hover:bg-indigo-600 text-indigo-700 hover:text-white dark:bg-indigo-500/15 dark:hover:bg-indigo-600 dark:text-indigo-400 text-[11px] font-semibold transition flex items-center justify-center gap-1 border border-indigo-200 dark:border-indigo-500/25" title="Download Word (.doc)">
                                                        <svg class="w-3 h-3" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.2"><path stroke-linecap="round" stroke-linejoin="round" d="M3 16.5v2.25A2.25 2.25 0 005.25 21h13.5A2.25 2.25 0 0021 18.75V16.5M16.5 12L12 16.5m0 0L7.5 12m4.5 4.5V3"/></svg>
                                                        <span>Word</span>
                                                    </a>
                                                </div>
                                            </div>
                                        @else
                                            <div class="space-y-1.5 w-full">
                                                <div class="w-full py-2 px-2.5 rounded-xl bg-slate-100 dark:bg-slate-800/80 text-slate-700 dark:text-slate-300 text-xs font-semibold flex items-center justify-center gap-1.5 border border-slate-200 dark:border-slate-700/80">
                                                    <svg class="w-3.5 h-3.5 text-slate-500 dark:text-slate-400" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor">
                                                        <path stroke-linecap="round" stroke-linejoin="round" d="M19.5 14.25v-2.625a3.375 3.375 0 0 0-3.375-3.375h-1.5A1.125 1.125 0 0 1 13.5 7.125v-1.5a3.375 3.375 0 0 0-3.375-3.375H8.25m0 12.75h7.5m-7.5 3H12M10.5 2.25H5.625c-.621 0-1.125.504-1.125 1.125v17.25c0 .621.504 1.125 1.125 1.125h12.75c.621 0 1.125-.504 1.125-1.125V11.25a9 9 0 0 0-9-9Z" />
                                                    </svg>
                                                    <span>Draft Master</span>
                                                </div>
                                                <div class="w-full py-1.5 px-2 rounded-lg bg-slate-50 dark:bg-slate-900/50 text-slate-400 dark:text-slate-500 text-[10.5px] font-medium text-center border border-dashed border-slate-200 dark:border-slate-800">
                                                    Dalam Pengembangan
                                                </div>
                                            </div>
                                        @endif
                                    </div>

                                </div>
                            @endforeach

                        </div>
                    </div>

                    <!-- ================= SECTION 4: ARSIP BERKAS & FOTO PELANGGAN ================= -->
                    @if(!empty($arsipImages) && count($arsipImages) > 0)
                    <div class="space-y-3 pt-4 border-t border-slate-200/80 dark:border-slate-800/80 mt-6">
                        <div class="flex items-center justify-between">
                            <div>
                                <div class="flex items-center gap-2">
                                    <h3 class="text-xs font-bold text-slate-800 dark:text-white uppercase tracking-wider">
                                        Arsip Berkas &amp; Foto Fisik
                                    </h3>
                                    <span class="inline-flex items-center gap-1 px-2.5 py-0.5 rounded-full text-[10px] font-bold bg-blue-50 dark:bg-blue-500/15 text-blue-700 dark:text-blue-400 border border-blue-200 dark:border-blue-500/25">
                                        <svg class="w-2.5 h-2.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5"><path stroke-linecap="round" stroke-linejoin="round" d="M2.25 15.75l5.159-5.159a2.25 2.25 0 013.182 0l5.159 5.159m-1.5-1.5l1.409-1.409a2.25 2.25 0 013.182 0l2.909 2.909m-18 3.75h16.5a1.5 1.5 0 001.5-1.5V6a1.5 1.5 0 00-1.5-1.5H3.75A1.5 1.5 0 002.25 6v12a1.5 1.5 0 001.5 1.5zm10.5-11.25h.008v.008h-.008V8.25zm.375 0a.375.375 0 11-.75 0 .375.375 0 01.75 0z"/></svg>
                                        {{ count($arsipImages) }} Berkas
                                    </span>
                                </div>
                                <p class="text-[11px] text-slate-500 dark:text-slate-400 mt-0.5">
                                    Berkas arsip fisik dan foto survei/instalasi di direktori server untuk pelanggan <span class="font-mono font-bold text-slate-700 dark:text-slate-300">#{{ $customer->nomor_internet }}</span>.
                                </p>
                            </div>
                        </div>

                        <!-- Grid Berkas Arsip (Sejajar dengan Grid Master Dokumen) -->
                        <div class="grid grid-cols-1 sm:grid-cols-2 md:grid-cols-3 lg:grid-cols-4 gap-4">
                            @foreach($arsipImages as $img)
                                <div class="group rounded-2xl border border-slate-200 dark:border-slate-800 bg-white dark:bg-slate-900/60 overflow-hidden shadow-xs hover:shadow-md hover:border-blue-400 dark:hover:border-blue-500/50 transition-all duration-200 flex flex-col justify-between">
                                    
                                    <!-- Thumbnail Container dengan Fixed Height agar Seluruh Kartu Seragam -->
                                    <div class="relative w-full h-44 sm:h-48 bg-slate-100 dark:bg-slate-950/70 overflow-hidden flex items-center justify-center shrink-0">
                                        @if(!empty($img['is_pdf']))
                                            <div class="w-full h-full flex flex-col items-center justify-center p-4 text-rose-500 bg-rose-50/60 dark:bg-rose-500/10">
                                                <div class="p-3 rounded-2xl bg-white dark:bg-slate-900 shadow-xs border border-rose-200 dark:border-rose-500/30 mb-2">
                                                    <svg class="w-8 h-8 text-rose-600 dark:text-rose-400" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">
                                                        <path stroke-linecap="round" stroke-linejoin="round" d="M19.5 14.25v-2.625a3.375 3.375 0 00-3.375-3.375h-1.5A1.125 1.125 0 0113.5 7.125v-1.5a3.375 3.375 0 00-3.375-3.375H8.25m2.25 0H5.625c-.621 0-1.125.504-1.125 1.125v17.25c0 .621.504 1.125 1.125 1.125h12.75c.621 0 1.125-.504 1.125-1.125V11.25a9 9 0 00-9-9z" />
                                                    </svg>
                                                </div>
                                                <span class="text-[10px] font-bold tracking-wider text-rose-700 dark:text-rose-300">DOKUMEN PDF</span>
                                            </div>
                                        @else
                                            <img src="{{ $img['url'] }}" 
                                                 alt="{{ $img['name'] }}" 
                                                 loading="lazy"
                                                 class="w-full h-full object-cover group-hover:scale-105 transition-transform duration-300"
                                                 onerror="this.onerror=null; this.parentElement.innerHTML='<div class=\'w-full h-full flex flex-col items-center justify-center text-slate-400 p-3 text-center bg-slate-50 dark:bg-slate-950\'><svg class=\'w-8 h-8 mb-1.5 opacity-60\' fill=\'none\' stroke=\'currentColor\' viewBox=\'0 0 24 24\'><path stroke-linecap=\'round\' stroke-linejoin=\'round\' stroke-width=\'1.5\' d=\'M2.25 15.75l5.159-5.159a2.25 2.25 0 013.182 0l5.159 5.159m-1.5-1.5l1.409-1.409a2.25 2.25 0 013.182 0l2.909 2.909m-18 3.75h16.5a1.5 1.5 0 001.5-1.5V6a1.5 1.5 0 00-1.5-1.5H3.75A1.5 1.5 0 002.25 6v12a1.5 1.5 0 001.5 1.5zm10.5-11.25h.008v.008h-.008V8.25zm.375 0a.375.375 0 11-.75 0 .375.375 0 01.75 0z\'/></svg><span class=\'text-[10px] font-medium\'>Foto tidak dapat dimuat</span></div>';">
                                        @endif
                                        
                                        <!-- Top Badges Overlay: Subfolder (Kiri) & Extension (Kanan) -->
                                        <div class="absolute top-2.5 inset-x-2.5 flex items-center justify-between gap-1 pointer-events-none">
                                            @if(!empty($img['folder']))
                                                <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-[10px] font-medium font-mono bg-slate-900/80 text-amber-300 backdrop-blur-md border border-white/10 shadow-xs truncate max-w-[140px]" title="Folder: {{ $img['folder'] }}">
                                                    <svg class="w-2.5 h-2.5 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M2.25 12.75V12A2.25 2.25 0 014.5 9.75h15A2.25 2.25 0 0121.75 12v.75m-8.69-6.44l-2.12-2.12a1.5 1.5 0 00-1.061-.44H4.5A2.25 2.25 0 002.25 6v12a2.25 2.25 0 002.25 2.25h15A2.25 2.25 0 0021.75 18V9a2.25 2.25 0 00-2.25-2.25h-5.379a1.5 1.5 0 01-1.06-.44z"/></svg>
                                                    <span class="truncate">{{ $img['folder'] }}</span>
                                                </span>
                                            @else
                                                <span></span>
                                            @endif
                                            
                                            <span class="px-2 py-0.5 rounded-md text-[10px] font-bold tracking-wider {{ !empty($img['is_pdf']) ? 'bg-rose-600 text-white' : 'bg-slate-900/80 text-white' }} backdrop-blur-md border border-white/10 shadow-xs shrink-0">
                                                {{ $img['ext'] }}
                                            </span>
                                        </div>

                                        <!-- Hover Overlay Zoom Button -->
                                        <a href="{{ $img['url'] }}" 
                                           target="_blank" 
                                           class="absolute inset-0 bg-slate-950/45 opacity-0 group-hover:opacity-100 transition-opacity flex items-center justify-center gap-2 text-white"
                                           title="Buka Berkas Penuh">
                                            <span class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-xl bg-white/20 hover:bg-white/30 backdrop-blur-md transition text-xs font-semibold shadow-sm border border-white/20">
                                                <svg class="w-4 h-4" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor">
                                                    <path stroke-linecap="round" stroke-linejoin="round" d="M21 21l-5.197-5.197m0 0A7.5 7.5 0 105.196 5.196a7.5 7.5 0 0010.607 10.607zM10.5 7.5v6m3-3h-6" />
                                                </svg>
                                                <span>Perbesar</span>
                                            </span>
                                        </a>
                                    </div>

                                    <!-- Filename & Details Content -->
                                    <div class="p-3.5 space-y-2 flex-1 flex flex-col justify-between">
                                        <div>
                                            <div class="text-xs font-semibold text-slate-800 dark:text-slate-100 truncate" title="{{ $img['name'] }}">
                                                {{ $img['name'] }}
                                            </div>
                                            <div class="flex items-center justify-between text-[10px] text-slate-400 font-mono mt-1.5 pt-1.5 border-t border-slate-100 dark:border-slate-800/80">
                                                <span class="font-semibold text-slate-600 dark:text-slate-300">{{ $img['size'] }}</span>
                                                @if($img['modified'])
                                                    <span class="truncate ml-2 text-right">{{ $img['modified'] }}</span>
                                                @endif
                                            </div>
                                        </div>

                                        <!-- Action Buttons: Buka / Unduh -->
                                        <div class="grid grid-cols-2 gap-2 pt-2">
                                            <a href="{{ $img['url'] }}" 
                                               target="_blank" 
                                               class="py-1.5 px-2.5 rounded-xl bg-blue-600 hover:bg-blue-700 text-white text-[11px] font-semibold transition flex items-center justify-center gap-1.5 shadow-xs"
                                               title="Buka Berkas di Tab Baru">
                                                <svg class="w-3.5 h-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M13.5 6H5.25A2.25 2.25 0 003 8.25v10.5A2.25 2.25 0 005.25 21h10.5A2.25 2.25 0 0018 18.75V10.5m-10.5 6L21 3m0 0h-5.25M21 3v5.25"/></svg>
                                                <span>Lihat</span>
                                            </a>
                                            <a href="{{ $img['url'] }}" 
                                               download 
                                               class="py-1.5 px-2.5 rounded-xl bg-slate-100 hover:bg-slate-200 text-slate-700 dark:bg-slate-800 dark:hover:bg-slate-700 dark:text-slate-200 text-[11px] font-semibold transition flex items-center justify-center gap-1.5 border border-slate-200 dark:border-slate-700/70"
                                               title="Unduh Berkas ke Komputer">
                                                <svg class="w-3.5 h-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M3 16.5v2.25A2.25 2.25 0 005.25 21h13.5A2.25 2.25 0 0021 18.75V16.5M16.5 12L12 16.5m0 0L7.5 12m4.5 4.5V3"/></svg>
                                                <span>Unduh</span>
                                            </a>
                                        </div>
                                    </div>

                                </div>
                            @endforeach
                        </div>
                    </div>
                    @endif

                </div>

                <!-- ======================================================= -->
                <!-- 3. TAB CONTENT: LAYANAN                                -->
                <!-- ======================================================= -->
                <div x-show="activeTab === 'layanan'" x-cloak class="p-6 space-y-4 text-xs">
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                        <div class="p-4 rounded-xl border border-slate-200 dark:border-slate-800 bg-slate-50 dark:bg-slate-950/60 space-y-2">
                            <span class="text-slate-500 font-semibold uppercase text-[10px]">Paket & Bandwidth</span>
                            <div class="text-sm font-bold text-slate-900 dark:text-white">
                                {{ $customer->nama_kategori_bandwith ?: $customer->alias_nama_kategori }}
                                @if($customer->nominal_bandwith)
                                    <span class="text-blue-500">({{ $customer->nominal_bandwith }} Mbps)</span>
                                @endif
                            </div>
                            <div class="text-slate-600 dark:text-slate-400">
                                Harga Bulanan: <strong class="text-slate-800 dark:text-slate-200 font-mono">Rp {{ number_format((float) ($customer->harga_bandwith ?? 0), 0, ',', '.') }}</strong>
                            </div>
                        </div>

                        <div class="p-4 rounded-xl border border-slate-200 dark:border-slate-800 bg-slate-50 dark:bg-slate-950/60 space-y-2">
                            <span class="text-slate-500 font-semibold uppercase text-[10px]">Group & Akses</span>
                            <div class="text-sm font-bold text-slate-900 dark:text-white uppercase">
                                {{ $customer->group_layanan ?: 'MEDIANET' }}
                            </div>
                            <div class="text-slate-600 dark:text-slate-400">
                                POP: <span class="font-semibold text-slate-800 dark:text-slate-200">{{ $customer->nama_pop ?: ($customer->kode_pop ?: '-') }}</span>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- ======================================================= -->
                <!-- 4. TAB CONTENT: SUSPEND                                -->
                <!-- ======================================================= -->
                <div x-show="activeTab === 'suspend'" x-cloak class="p-6 space-y-4">
                    <h3 class="text-xs font-bold text-slate-700 dark:text-slate-300 uppercase tracking-wider">
                        Riwayat Suspend Layanan
                    </h3>

                    @if($suspendRecords->count() > 0)
                        <div class="overflow-x-auto">
                            <table class="w-full text-left border-collapse text-xs">
                                <thead>
                                    <tr class="bg-slate-100 dark:bg-slate-950/60 text-slate-700 dark:text-slate-300">
                                        <th class="py-2.5 px-4">Tanggal Suspend</th>
                                        <th class="py-2.5 px-4">Status</th>
                                        <th class="py-2.5 px-4">Alasan</th>
                                        <th class="py-2.5 px-4">User</th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-slate-200 dark:divide-slate-800">
                                    @foreach($suspendRecords as $s)
                                        <tr>
                                            <td class="py-3 px-4">{{ $s->date_create }}</td>
                                            <td class="py-3 px-4">{{ $s->status_suspend }}</td>
                                            <td class="py-3 px-4">{{ $s->desc_suspend ?? '-' }}</td>
                                            <td class="py-3 px-4">{{ $s->user_create }}</td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    @else
                        <p class="text-xs text-slate-500">Tidak ada riwayat suspend untuk pelanggan ini.</p>
                    @endif
                </div>

                <!-- ======================================================= -->
                <!-- ======================================================= -->
                <!-- 5. TAB CONTENT: TAGIHAN / BILLINGS                     -->
                <!-- ======================================================= -->
                <div x-show="activeTab === 'tagihan'" x-cloak class="p-6 space-y-4">
                    <div class="flex items-center justify-between">
                        <h3 class="text-xs font-bold text-slate-700 dark:text-slate-300 uppercase tracking-wider">
                            Daftar Tagihan & Pembayaran Layanan
                        </h3>
                        <span class="text-xs text-slate-500 dark:text-slate-400 font-medium">
                            Total: <strong class="text-slate-800 dark:text-slate-200">{{ $billingLayanan->count() }}</strong> Tagihan
                        </span>
                    </div>

                    <div class="overflow-x-auto rounded-xl border border-slate-200 dark:border-slate-800">
                        <table class="w-full text-left border-collapse text-xs">
                            <thead>
                                <tr class="bg-slate-100 dark:bg-slate-950/60 text-slate-700 dark:text-slate-300 font-bold border-b border-slate-200 dark:border-slate-800">
                                    <th class="py-2.5 px-4">Kode Billing</th>
                                    <th class="py-2.5 px-4">Periode</th>
                                    <th class="py-2.5 px-4">Total</th>
                                    <th class="py-2.5 px-4">Status</th>
                                    <th class="py-2.5 px-4">Metode Bayar</th>
                                    <th class="py-2.5 px-4">Tgl Bayar</th>
                                    <th class="py-2.5 px-4 text-center">Invoice</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-slate-200 dark:divide-slate-800">
                                @forelse($billingLayanan as $b)
                                    @php
                                        // Status badge mapping based on m_status_bill_lay
                                        $stCode = (string) $b->status_bill_lay;
                                        $isPaid = ($stCode === '15');
                                        $isPublished = ($stCode === '13');
                                        $isWaiting = ($stCode === '14');
                                        $isDraft = in_array($stCode, ['11', '12']);
                                        $isCancel = in_array($stCode, ['16', '17', '18']);

                                        $badgeClass = 'bg-slate-100 dark:bg-slate-800 text-slate-600 dark:text-slate-400';
                                        $statusLabel = $b->desc_bill_lay ?? 'Belum Lunas';

                                        if ($isPaid) {
                                            $badgeClass = 'bg-emerald-500/15 text-emerald-600 dark:text-emerald-400 border border-emerald-500/30';
                                            $statusLabel = 'LUNAS';
                                        } elseif ($isPublished) {
                                            $badgeClass = 'bg-amber-500/15 text-amber-600 dark:text-amber-400 border border-amber-500/30';
                                            $statusLabel = 'PUBLISHED';
                                        } elseif ($isWaiting) {
                                            $badgeClass = 'bg-blue-500/15 text-blue-600 dark:text-blue-400 border border-blue-500/30';
                                            $statusLabel = 'WAITING PAYMENT';
                                        } elseif ($isCancel) {
                                            $badgeClass = 'bg-rose-500/15 text-rose-600 dark:text-rose-400 border border-rose-500/30';
                                            $statusLabel = 'BATAL/EXPIRED';
                                        }

                                        $metode = $b->merchant_type ?: ($b->payment_type == 2 ? 'CASH' : ($b->payment_type == 1 ? 'Online/Payment Gateway' : '-'));
                                    @endphp
                                    <tr class="hover:bg-slate-50/70 dark:hover:bg-slate-800/30 transition">
                                        <td class="py-3 px-4 font-mono font-bold text-slate-800 dark:text-slate-200">
                                            {{ $b->kode_billing_layanan }}
                                        </td>
                                        <td class="py-3 px-4 font-medium text-slate-700 dark:text-slate-300">
                                            {{ $b->periode_tagihan ?: ($b->bulan_tagihan . '/' . $b->tahun_tagihan) }}
                                        </td>
                                        <td class="py-3 px-4 font-mono font-bold text-slate-900 dark:text-white">
                                            Rp {{ number_format((float) ($b->total_layanan ?? 0), 0, ',', '.') }}
                                        </td>
                                        <td class="py-3 px-4">
                                            <span class="inline-flex items-center px-2 py-0.5 rounded text-[10px] font-bold {{ $badgeClass }}">
                                                {{ $statusLabel }}
                                            </span>
                                        </td>
                                        <td class="py-3 px-4 text-slate-600 dark:text-slate-400">
                                            {{ $metode }}
                                        </td>
                                        <td class="py-3 px-4 text-slate-500 dark:text-slate-400 font-sans">
                                            @if($b->payment_paid)
                                                <span class="text-emerald-600 dark:text-emerald-400 font-medium">
                                                    {{ \Carbon\Carbon::parse($b->payment_paid)->format('d/m/Y') }}
                                                </span>
                                            @else
                                                <span class="text-slate-400">&mdash;</span>
                                            @endif
                                        </td>
                                        <td class="py-3 px-4 text-center">
                                            @if(!empty($b->invoice_file))
                                                <a href="{{ asset('invoices/' . $b->invoice_file) }}" target="_blank" class="inline-flex items-center gap-1 text-[11px] text-blue-600 hover:text-blue-500 dark:text-blue-400 font-medium hover:underline">
                                                    <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 10v6m0 0l-3-3m3 3l3-3m2 8H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"></path></svg>
                                                    PDF
                                                </a>
                                            @else
                                                <span class="text-slate-400 text-[11px]">-</span>
                                            @endif
                                        </td>
                                    </tr>
                                @empty
                                    <tr>
                                        <td colspan="7" class="py-8 text-center text-slate-500 dark:text-slate-400">
                                            <div class="flex flex-col items-center justify-center gap-1">
                                                <svg class="w-8 h-8 text-slate-400" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M9 14l6-6m-5.5.5h.01m4.99 5h.01M19 21V5a2 2 0 00-2-2H7a2 2 0 00-2 2v16l3.5-2 3.5 2 3.5-2 3.5 2zM10 8.5a.5.5 0 11-1 0 .5.5 0 011 0zm5 5a.5.5 0 11-1 0 .5.5 0 011 0z"></path></svg>
                                                <span>Tidak ada data tagihan layanan bulanan.</span>
                                            </div>
                                        </td>
                                    </tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                </div>

                <!-- ======================================================= -->
                <!-- 6. TAB CONTENT: PENGADUAN                              -->
                <!-- ======================================================= -->
                <div x-show="activeTab === 'pengaduan'" x-cloak class="p-6 space-y-4">
                    <div class="flex items-center justify-between">
                        <h3 class="text-xs font-bold text-slate-700 dark:text-slate-300 uppercase tracking-wider">
                            Riwayat Pengaduan & Tiket Gangguan (trx_tiket_gangguan)
                        </h3>
                        <span class="text-xs text-slate-500 dark:text-slate-400 font-medium">
                            Total: <strong class="text-slate-800 dark:text-slate-200">{{ $tickets->count() }}</strong> Tiket
                        </span>
                    </div>

                    <div class="overflow-x-auto rounded-xl border border-slate-200 dark:border-slate-800">
                        <table class="w-full text-left border-collapse text-xs">
                            <thead>
                                <tr class="bg-slate-100 dark:bg-slate-950/60 text-slate-700 dark:text-slate-300 font-bold border-b border-slate-200 dark:border-slate-800">
                                    <th class="py-2.5 px-4">No Tiket</th>
                                    <th class="py-2.5 px-4">Kategori</th>
                                    <th class="py-2.5 px-4">Keluhan & Indikasi</th>
                                    <th class="py-2.5 px-4">Penanganan / Solusi</th>
                                    <th class="py-2.5 px-4">Status</th>
                                    <th class="py-2.5 px-4">Waktu Dibuat</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-slate-200 dark:divide-slate-800">
                                @forelse($tickets as $t)
                                    @php
                                        // Category label
                                        $katLabel = match((string) $t->kat_tiket) {
                                            '11' => 'Gangguan Layanan',
                                            '12' => 'Ubah Password',
                                            '13' => 'Relokasi',
                                            default => 'Pengaduan'
                                        };

                                        // Status badge
                                        $st = (string) $t->status;
                                        $stLabel = match($st) {
                                            '14' => 'SELESAI',
                                            '12' => 'DIPROSES',
                                            '13' => 'PENDING',
                                            '11' => 'OPEN',
                                            default => $st ?: 'OPEN'
                                        };

                                        $badgeClass = match($st) {
                                            '14' => 'bg-emerald-500/15 text-emerald-600 dark:text-emerald-400 border border-emerald-500/30',
                                            '12' => 'bg-blue-500/15 text-blue-600 dark:text-blue-400 border border-blue-500/30',
                                            '13' => 'bg-amber-500/15 text-amber-600 dark:text-amber-400 border border-amber-500/30',
                                            default => 'bg-rose-500/15 text-rose-600 dark:text-rose-400 border border-rose-500/30'
                                        };
                                    @endphp
                                    <tr class="hover:bg-slate-50/70 dark:hover:bg-slate-800/30 transition">
                                        <td class="py-3 px-4 font-mono font-bold text-slate-800 dark:text-slate-200 align-top">
                                            {{ $t->tiket }}
                                        </td>
                                        <td class="py-3 px-4 align-top">
                                            <span class="inline-flex items-center px-2 py-0.5 rounded text-[10px] font-semibold bg-slate-100 dark:bg-slate-800 text-slate-700 dark:text-slate-300">
                                                {{ $katLabel }}
                                            </span>
                                        </td>
                                        <td class="py-3 px-4 max-w-xs align-top">
                                            @if($t->indikasi)
                                                <div class="font-semibold text-slate-800 dark:text-slate-200 mb-0.5">{{ $t->indikasi }}</div>
                                            @endif
                                            <div class="text-slate-600 dark:text-slate-400 whitespace-pre-line leading-relaxed text-[11px]">
                                                {{ $t->keluhan ?: '-' }}
                                            </div>
                                        </td>
                                        <td class="py-3 px-4 max-w-xs align-top text-slate-700 dark:text-slate-300 text-[11px]">
                                            @if($t->penanganan)
                                                <div class="font-medium text-emerald-600 dark:text-emerald-400">{{ $t->penanganan }}</div>
                                            @else
                                                <span class="text-slate-400">&mdash;</span>
                                            @endif
                                            @if($t->note)
                                                <div class="text-[10px] text-slate-400 mt-1 italic">{{ $t->note }}</div>
                                            @endif
                                        </td>
                                        <td class="py-3 px-4 align-top">
                                            <span class="inline-flex items-center px-2 py-0.5 rounded text-[10px] font-bold {{ $badgeClass }}">
                                                {{ $stLabel }}
                                            </span>
                                        </td>
                                        <td class="py-3 px-4 text-slate-500 dark:text-slate-400 text-[11px] align-top whitespace-nowrap">
                                            @if($t->date_create)
                                                <div>{{ \Carbon\Carbon::parse($t->date_create)->format('d/m/Y H:i') }}</div>
                                                @if($t->user_create)
                                                    <div class="text-[10px] text-slate-400">oleh: {{ $t->user_create }}</div>
                                                @endif
                                            @else
                                                &mdash;
                                            @endif
                                        </td>
                                    </tr>
                                @empty
                                    <tr>
                                        <td colspan="6" class="py-8 text-center text-slate-500 dark:text-slate-400">
                                            <div class="flex flex-col items-center justify-center gap-1">
                                                <svg class="w-8 h-8 text-slate-400" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"></path></svg>
                                                <span>Tidak ada riwayat pengaduan tiket gangguan.</span>
                                            </div>
                                        </td>
                                    </tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                </div>

                <!-- ======================================================= -->
                <!-- 7. TAB CONTENT: PERANGKAT DSB. (MATCHING SCREENSHOT)   -->
                <!-- ======================================================= -->
                <div x-show="activeTab === 'perangkat'" x-cloak class="p-6 space-y-6">
                    
                    <!-- Header with Title & [Tambah] Button -->
                    <div class="flex items-center justify-between">
                        <h2 class="text-2xl font-bold text-[#1e293b] dark:text-white tracking-tight">
                            Perangkat .dsb
                        </h2>

                        @if(!$isCeo)
                        <button type="button" 
                                @click="tambahPerangkatModalOpen = true"
                                class="inline-flex items-center gap-1.5 px-4 py-2 rounded-xl bg-[#0d6efd] hover:bg-[#0b5ed7] text-white text-xs font-bold shadow-md shadow-blue-500/20 transition cursor-pointer">
                            <svg class="w-3.5 h-3.5" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2.5" stroke="currentColor">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M12 4.5v15m7.5-7.5h-15" />
                            </svg>
                            <span>Tambah</span>
                        </button>
                        @endif
                    </div>

                    <!-- Topologi Jaringan (Desain Netral & Rapi Tanpa Warna-Warni) -->
                    <div class="rounded-xl border border-slate-200 dark:border-slate-800 bg-white dark:bg-slate-900/60 p-3 shadow-xs space-y-2.5">
                        <div class="flex items-center justify-between gap-2 pb-2 border-b border-slate-100 dark:border-slate-800">
                            <div class="flex items-center gap-2">
                                <div class="w-6 h-6 rounded-lg bg-slate-100 dark:bg-slate-800 text-slate-600 dark:text-slate-300 flex items-center justify-center shrink-0 border border-slate-200 dark:border-slate-700">
                                    <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 11H5m14 0a2 2 0 012 2v6a2 2 0 01-2 2H5a2 2 0 01-2-2v-6a2 2 0 012-2m14 0V9a2 2 0 00-2-2M5 11V9a2 2 0 012-2m0 0V5a2 2 0 012-2h6a2 2 0 012 2v2M7 7h10"></path>
                                    </svg>
                                </div>
                                <h4 class="text-xs font-bold text-slate-800 dark:text-white uppercase tracking-wider">
                                    Topologi Jaringan
                                </h4>
                                <span class="text-[10px] text-slate-400 hidden sm:inline">&mdash; Distribusi kabel optik pelanggan</span>
                            </div>
                            <span class="inline-flex items-center gap-1.5 px-2 py-0.5 rounded-full text-[9px] font-semibold bg-slate-100 dark:bg-slate-800 text-slate-600 dark:text-slate-300 border border-slate-200 dark:border-slate-700">
                                <span class="w-1.5 h-1.5 rounded-full bg-slate-400 dark:bg-slate-500"></span>
                                <span>FTTH ODN</span>
                            </span>
                        </div>

                        <!-- 3 Kolom Netral & Rapi -->
                        <div class="grid grid-cols-1 md:grid-cols-3 gap-2.5">
                            
                            <!-- 1. SERVER OLT -->
                            <div class="px-3 py-2 rounded-lg bg-slate-50 dark:bg-slate-950/60 border border-slate-200/80 dark:border-slate-800/80 flex items-center justify-between gap-2">
                                <div class="min-w-0">
                                    <span class="text-[10px] font-medium text-slate-400 dark:text-slate-500 uppercase tracking-wider block">
                                        Server OLT
                                    </span>
                                    <div class="text-xs font-bold font-mono text-slate-800 dark:text-slate-200 truncate mt-0.5">
                                        {{ $networkInfo->olt_name ?? ($customer->olt ?: '-') }}
                                    </div>
                                </div>
                                <svg class="w-4 h-4 text-slate-400 dark:text-slate-500 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M5 12h14M5 12a2 2 0 01-2-2V6a2 2 0 012-2h14a2 2 0 012 2v4a2 2 0 01-2 2M5 12a2 2 0 00-2 2v4a2 2 0 002 2h14a2 2 0 002-2v-4a2 2 0 00-2-2m-2-4h.01M17 16h.01" />
                                </svg>
                            </div>

                            <!-- 2. PORT PON / FEEDER -->
                            <div class="px-3 py-2 rounded-lg bg-slate-50 dark:bg-slate-950/60 border border-slate-200/80 dark:border-slate-800/80 flex items-center justify-between gap-2">
                                <div class="min-w-0">
                                    <span class="text-[10px] font-medium text-slate-400 dark:text-slate-500 uppercase tracking-wider block">
                                        Port PON / Feeder
                                    </span>
                                    <div class="text-xs font-bold font-mono text-slate-800 dark:text-slate-200 truncate mt-0.5">
                                        {{ $networkInfo->nama_pon ?? '-' }}
                                    </div>
                                </div>
                                <svg class="w-4 h-4 text-slate-400 dark:text-slate-500 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M13 10V3L4 14h7v7l9-11h-7z" />
                                </svg>
                            </div>

                            <!-- 3. TITIK DISTRIBUSI ODP -->
                            <div class="px-3 py-2 rounded-lg bg-slate-50 dark:bg-slate-950/60 border border-slate-200/80 dark:border-slate-800/80 flex items-center justify-between gap-2">
                                <div class="min-w-0">
                                    <span class="text-[10px] font-medium text-slate-400 dark:text-slate-500 uppercase tracking-wider block">
                                        Titik ODP
                                    </span>
                                    <div class="text-xs font-bold font-mono text-slate-800 dark:text-slate-200 truncate mt-0.5">
                                        {{ $networkInfo->nama_odp ?? '-' }}
                                    </div>
                                </div>
                                @if(!empty($networkInfo->latitude) && !empty($networkInfo->longitude))
                                    <a href="https://www.google.com/maps?q={{ $networkInfo->latitude }},{{ $networkInfo->longitude }}" 
                                       target="_blank" 
                                       class="inline-flex items-center gap-1 px-2 py-1 rounded-md bg-white hover:bg-slate-100 text-slate-700 dark:bg-slate-800 dark:hover:bg-slate-700 dark:text-slate-200 text-[10px] font-semibold transition shrink-0 border border-slate-200 dark:border-slate-700 shadow-xs"
                                       title="Buka titik koordinat di Google Maps">
                                        <svg class="w-2.5 h-2.5 text-rose-500" fill="currentColor" viewBox="0 0 20 20"><path fill-rule="evenodd" d="M5.05 4.05a7 7 0 119.9 9.9L10 18.9l-4.95-4.95a7 7 0 010-9.9zM10 11a2 2 0 100-4 2 2 0 000 4z" clip-rule="evenodd" /></svg>
                                        <span>Maps</span>
                                        <svg class="w-2.5 h-2.5 text-slate-400" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M13.5 6H5.25A2.25 2.25 0 003 8.25v10.5A2.25 2.25 0 005.25 21h10.5A2.25 2.25 0 0018 18.75V10.5m-10.5 6L21 3m0 0h-5.25M21 3v5.25"/></svg>
                                    </a>
                                @else
                                    <svg class="w-4 h-4 text-slate-400 dark:text-slate-500 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                        <path stroke-linecap="round" stroke-linejoin="round" d="M15 10.5a3 3 0 11-6 0 3 3 0 016 0z" /><path stroke-linecap="round" stroke-linejoin="round" d="M19.5 10.5c0 7.142-7.5 11.25-7.5 11.25S4.5 17.642 4.5 10.5a7.5 7.5 0 1115 0z" />
                                    </svg>
                                @endif
                            </div>

                        </div>
                    </div>

                    <!-- Main Grid: Left Config Column & Right Perangkat Table Column -->
                    <div class="grid grid-cols-1 lg:grid-cols-12 gap-8 items-start">
                        
                        <!-- Left Column: Config Cards (ID PPOE, POP/ODN, Media Akses, Index OLT, Catatan) -->
                        <div class="lg:col-span-5 space-y-6 text-xs text-slate-700 dark:text-slate-300">
                            
                            <!-- 1. ID PPOE (with small [Ubah] button) -->
                            <div class="space-y-2">
                                <div class="flex items-center justify-between">
                                    <h4 class="text-sm font-bold text-slate-900 dark:text-white">
                                        ID PPOE
                                    </h4>
                                    @if(!$isCeo)
                                    <button type="button" 
                                            @click="openPppoeModal()"
                                            class="px-3 py-1 rounded-lg bg-[#0d6efd] hover:bg-[#0b5ed7] text-white text-xs font-bold shadow-sm transition cursor-pointer">
                                        Ubah
                                    </button>
                                    @endif
                                </div>
                                <ul class="space-y-1 text-slate-600 dark:text-slate-400 font-sans">
                                    <li>&mdash; Username : <span class="font-mono text-slate-800 dark:text-slate-200 font-semibold">{{ $customer->ont_us ?: $customer->nomor_internet }}</span></li>
                                    <li>&mdash; Password : <span class="font-mono text-slate-800 dark:text-slate-200 font-semibold">{{ $customer->ont_ps ?: '-' }}</span></li>
                                </ul>
                            </div>

                            <!-- 2. POP/ODN -->
                            <div class="space-y-1.5">
                                <h4 class="text-sm font-bold text-slate-900 dark:text-white">
                                    POP/ODN
                                </h4>
                                <ul class="space-y-1 text-slate-600 dark:text-slate-400 font-sans">
                                    <li>&mdash; Nama : <span class="text-slate-800 dark:text-slate-200 font-medium">{{ $customer->nama_pop ?? '-' }}</span></li>
                                    <li>&mdash; Desc : <span class="text-slate-800 dark:text-slate-200 font-medium">{{ $customer->desc_pop ?? '-' }}</span></li>
                                </ul>
                            </div>

                            <!-- 3. Media Akses -->
                            <div class="space-y-1.5">
                                <h4 class="text-sm font-bold text-slate-900 dark:text-white">
                                    Media Akses
                                </h4>
                                <ul class="space-y-1 text-slate-600 dark:text-slate-400 font-sans">
                                    <li>&mdash; Nama : <span class="text-slate-800 dark:text-slate-200 font-medium">{{ $customer->media_akses ?: 'FTTH' }}</span></li>
                                    @if(!empty($customer->olt ?? null))
                                        @php
                                            $oltObj = isset($olts) ? $olts->firstWhere('kode_olt', $customer->olt) : null;
                                            $oltName = $oltObj ? $oltObj->name_olt : $customer->olt;
                                        @endphp
                                        <li>&mdash; Server OLT : <span class="text-blue-600 dark:text-blue-400 font-semibold">{{ $oltName }} ({{ $customer->olt }})</span></li>
                                    @endif
                                </ul>
                            </div>

                            <!-- 4. Index OLT (Sembunyikan jika Media Akses PTP FO) -->
                            @if(($customer->media_akses ?? '') !== 'PTP FO')
                            <div class="space-y-1.5">
                                <h4 class="text-sm font-bold text-slate-900 dark:text-white">
                                    Index OLT
                                </h4>
                                <ul class="space-y-1 text-slate-600 dark:text-slate-400 font-sans">
                                    <li>&mdash; <span class="font-mono text-slate-800 dark:text-slate-200 font-semibold">{{ $customer->index_olt ?: '-' }}</span></li>
                                </ul>
                            </div>
                            @endif

                            <!-- 5. SN / Serial Nomor Modem -->
                            <div class="space-y-1.5">
                                <h4 class="text-sm font-bold text-slate-900 dark:text-white">
                                    SN / Serial Nomor Modem
                                </h4>
                                <ul class="space-y-1 text-slate-600 dark:text-slate-400 font-sans">
                                    <li>&mdash; <span class="font-mono text-slate-800 dark:text-slate-200 font-semibold">{{ $instalasi->aktivasi_note_finish ?? ($instalasi->aktivasi_note ?? ($customer->note_request ?? '-')) }}</span></li>
                                </ul>
                            </div>

                        </div>

                        <!-- Right Column: Table of Perangkat & Material -->
                        <div class="lg:col-span-7 overflow-x-auto">
                            <table class="w-full text-left border-collapse text-xs">
                                <thead>
                                    <tr class="border-b border-slate-200 dark:border-slate-800 text-slate-700 dark:text-slate-300">
                                        <th class="py-3 px-3 font-bold">Nama Perangkat</th>
                                        <th class="py-3 px-3 font-bold">Quantity</th>
                                        <th class="py-3 px-3 font-bold">Status</th>
                                        @if(!$isCeo)
                                        <th class="py-3 px-3 font-bold text-center">Action</th>
                                        @endif
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-slate-100 dark:divide-slate-800/60">
                                    @forelse($perangkats as $p)
                                        <tr class="hover:bg-slate-50/50 dark:hover:bg-slate-800/30 transition">
                                            
                                            <!-- Nama Perangkat & Kode / Model sub-badge -->
                                            <td class="py-3 px-3 align-middle">
                                                <div class="font-bold text-slate-800 dark:text-slate-200 uppercase text-xs">
                                                    {{ $p->nama_jns_barang ?: ($p->nama_barang ?: 'PERANGKAT') }}
                                                </div>
                                                <div class="mt-0.5">
                                                    <span class="inline-block px-1.5 py-0.2 rounded text-[10px] font-mono text-blue-600 dark:text-blue-400 bg-blue-50 dark:bg-blue-950/60 border border-blue-200 dark:border-blue-800/60 font-semibold">
                                                        {{ $p->kode_barang }}{{ $p->nama_barang ? ', ' . $p->nama_barang : '' }}{{ $p->tipe_barang ? ' ' . $p->tipe_barang : '' }}
                                                    </span>
                                                </div>
                                            </td>

                                            <!-- Quantity & Satuan -->
                                            <td class="py-3 px-3 align-middle font-semibold text-slate-700 dark:text-slate-300 uppercase text-xs">
                                                {{ $p->jumlah_barang }} {{ $p->satuan ?: 'UNIT' }}
                                            </td>

                                            <!-- Status / Petugas Pemasangan -->
                                            <td class="py-3 px-3 align-middle text-[11px] font-semibold text-slate-700 dark:text-slate-300 uppercase">
                                                {{ $p->user_create ?: ($instalasi->aktivasi_team ?? 'NUNU NUGRAHA') }}
                                            </td>

                                            @if(!$isCeo)
                                            <!-- Action: Hapus -->
                                            <td class="py-3 px-3 align-middle text-center">
                                                <form action="{{ route('teknik.pelanggan.perangkat.delete', [$customer->nomor_internet, $p->kode_inst_barang]) }}" 
                                                      method="POST" 
                                                      onsubmit="return confirm('Apakah Anda yakin ingin menghapus perangkat ini dari data pelanggan?');">
                                                    @csrf
                                                    <button type="submit" 
                                                            class="inline-flex items-center gap-1 text-rose-500 hover:text-rose-700 text-xs font-semibold transition cursor-pointer"
                                                            title="Hapus Perangkat">
                                                        <svg class="w-3.5 h-3.5" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor">
                                                            <path stroke-linecap="round" stroke-linejoin="round" d="m14.74 9-.346 9m-4.788 0L9.26 9m9.968-3.21c.342.052.682.107 1.022.166m-1.022-.165L18.16 19.673a2.25 2.25 0 0 1-2.244 2.077H8.084a2.25 2.25 0 0 1-2.244-2.077L4.772 5.79m14.456 0a48.108 48.108 0 0 0-3.478-.397m-12 .562c.34-.059.68-.114 1.022-.165m0 0a48.11 48.11 0 0 1 3.478-.397m7.5 0v-.916c0-1.18-.91-2.164-2.09-2.201a51.964 51.964 0 0 0-3.32 0c-1.18.037-2.09 1.022-2.09 2.201v.916m7.5 0a48.667 48.667 0 0 0-7.5 0" />
                                                        </svg>
                                                        <span>Hapus</span>
                                                    </button>
                                                </form>
                                            </td>
                                            @endif

                                        </tr>
                                    @empty
                                        <tr>
                                            <td colspan="4" class="py-8 text-center text-slate-400 text-xs">
                                                Belum ada data perangkat yang terpasang untuk pelanggan ini.
                                            </td>
                                        </tr>
                                    @endforelse
                                </tbody>
                            </table>
                        </div>

                    </div>

                    <!-- ======================================================= -->
                    <!-- 7.B SECTION: TRAFFIC LIVE ONU PELANGGAN (REAL-TIME)     -->
                    <!-- ======================================================= -->
                    <div x-data="liveOnuTraffic('{{ $customer->nomor_internet }}')" 
                         class="pt-4 border-t border-slate-200 dark:border-slate-800 space-y-2.5">
                        
                        <!-- Header Section: Judul, Indikator Live, & Tombol Kontrol -->
                        <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
                            <div class="flex items-center gap-3">
                                <div class="w-10 h-10 rounded-xl bg-gradient-to-tr from-emerald-500/20 to-cyan-500/20 dark:from-emerald-500/10 dark:to-cyan-500/10 border border-emerald-500/30 flex items-center justify-center text-emerald-600 dark:text-emerald-400 shrink-0 shadow-inner">
                                    <svg class="w-5 h-5 animate-pulse" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor">
                                        <path stroke-linecap="round" stroke-linejoin="round" d="M3.75 3v11.25A2.25 2.25 0 0 0 6 16.5h2.25M3.75 3h-1.5m1.5 0h16.5m0 0h1.5m-1.5 0v11.25A2.25 2.25 0 0 1 18 16.5h-2.25m-7.5 0h7.5m-7.5 0-1 3m8.5-3 1 3m0 0 .5 1.5m-.5-1.5h-9.5m0 0-.5 1.5m.75-9 3-3 2.25 2.25L15 7.5" />
                                    </svg>
                                </div>
                                <div>
                                    <div class="flex items-center gap-2 flex-wrap">
                                        <h3 class="text-base font-bold text-slate-900 dark:text-white tracking-tight flex items-center gap-2">
                                            Traffic Live ONU Pelanggan
                                        </h3>
                                        <!-- Live Stream Badge -->
                                        <span class="inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-full text-[10px] font-mono font-bold uppercase tracking-wider transition"
                                              :class="isLive ? 'bg-emerald-50 dark:bg-emerald-950/50 text-emerald-700 dark:text-emerald-400 border border-emerald-300 dark:border-emerald-800/80 shadow-2xs' : 'bg-slate-100 dark:bg-slate-800 text-slate-500 border border-slate-200 dark:border-slate-700'">
                                            <span class="w-2 h-2 rounded-full"
                                                  :class="isLive ? 'bg-emerald-500 animate-ping' : 'bg-slate-400'"></span>
                                            <span x-text="isLive ? 'LIVE STREAM' : 'STREAM PAUSED'"></span>
                                        </span>
                                    </div>
                                    <p class="text-xs text-slate-500 dark:text-slate-400 mt-0.5">
                                        Monitoring bandwidth real-time (Rx Download / Tx Upload) & redaman optik langsung dari OLT
                                    </p>
                                </div>
                            </div>

                            <!-- Controls: Toggle Live, Interval, & Manual Refresh -->
                            <div class="flex items-center flex-wrap gap-2 self-start sm:self-auto">
                                <!-- Interval Buttons -->
                                <div class="flex items-center bg-slate-100 dark:bg-slate-800/80 p-0.5 rounded-lg border border-slate-200 dark:border-slate-700 text-[10.5px] font-mono font-bold">
                                    <button type="button" 
                                            @click="changeInterval(3000)"
                                            :class="pollInterval === 3000 ? 'bg-white dark:bg-slate-900 text-emerald-600 dark:text-emerald-400 shadow-2xs' : 'text-slate-500 hover:text-slate-800 dark:hover:text-slate-200'"
                                            class="px-2 py-0.5 rounded-md transition cursor-pointer">
                                        3s
                                    </button>
                                    <button type="button" 
                                            @click="changeInterval(5000)"
                                            :class="pollInterval === 5000 ? 'bg-white dark:bg-slate-900 text-emerald-600 dark:text-emerald-400 shadow-2xs' : 'text-slate-500 hover:text-slate-800 dark:hover:text-slate-200'"
                                            class="px-2 py-0.5 rounded-md transition cursor-pointer">
                                        5s
                                    </button>
                                    <button type="button" 
                                            @click="changeInterval(10000)"
                                            :class="pollInterval === 10000 ? 'bg-white dark:bg-slate-900 text-emerald-600 dark:text-emerald-400 shadow-2xs' : 'text-slate-500 hover:text-slate-800 dark:hover:text-slate-200'"
                                            class="px-2 py-0.5 rounded-md transition cursor-pointer">
                                        10s
                                    </button>
                                </div>

                                <!-- Pause/Resume Live Toggle -->
                                <button type="button" 
                                        @click="toggleLive()"
                                        :class="isLive ? 'bg-amber-50 dark:bg-amber-950/40 text-amber-700 dark:text-amber-400 border-amber-200 dark:border-amber-800/60 hover:bg-amber-100' : 'bg-emerald-50 dark:bg-emerald-950/40 text-emerald-700 dark:text-emerald-400 border-emerald-200 dark:border-emerald-800/60 hover:bg-emerald-100'"
                                        class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg border text-xs font-bold transition shadow-2xs cursor-pointer">
                                    <template x-if="isLive">
                                        <div class="flex items-center gap-1">
                                            <svg class="w-3.5 h-3.5" fill="none" viewBox="0 0 24 24" stroke-width="2.5" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M15.75 5.25v13.5m-7.5-13.5v13.5"/></svg>
                                            <span>Pause</span>
                                        </div>
                                    </template>
                                    <template x-if="!isLive">
                                        <div class="flex items-center gap-1">
                                            <svg class="w-3.5 h-3.5" fill="none" viewBox="0 0 24 24" stroke-width="2.5" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M5.25 5.653c0-.856.917-1.398 1.667-.986l11.54 6.347a1.125 1.125 0 0 1 0 1.972l-11.54 6.347a1.125 1.125 0 0 1-1.667-.986V5.653Z"/></svg>
                                            <span>Resume</span>
                                        </div>
                                    </template>
                                </button>

                                <!-- Manual Refresh -->
                                <button type="button" 
                                        @click="fetchData(false)"
                                        :disabled="fetching"
                                        class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg bg-slate-100 hover:bg-slate-200 dark:bg-slate-800 dark:hover:bg-slate-700 text-slate-700 dark:text-slate-200 border border-slate-200 dark:border-slate-700 text-xs font-bold transition shadow-2xs cursor-pointer disabled:opacity-60">
                                    <svg class="w-3.5 h-3.5" :class="fetching ? 'animate-spin text-blue-600' : ''" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2.5" stroke="currentColor">
                                        <path stroke-linecap="round" stroke-linejoin="round" d="M16.023 9.348h4.992v-.001M2.985 19.644v-4.992m0 0h4.992m-4.993 0 3.181 3.183a8.25 8.25 0 0 0 13.803-3.7M4.031 9.865a8.25 8.25 0 0 1 13.803-3.7l3.181 3.182m0-4.991v4.99" />
                                    </svg>
                                    <span>Refresh</span>
                                </button>
                            </div>
                        </div>

                        <!-- Telemetry Meta Bar (Interface, OLT, Status, SFP Power, & Last Updated) -->
                        <div class="bg-slate-50 dark:bg-slate-900/80 rounded-xl px-3 py-2 border border-slate-200 dark:border-slate-800 flex flex-wrap items-center justify-between gap-2 text-xs">
                            <div class="flex items-center flex-wrap gap-1.5 font-mono">
                                <!-- Status Badge -->
                                <span class="inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-full text-[10.5px] font-bold uppercase tracking-wider"
                                      :class="{
                                          'bg-emerald-100 text-emerald-800 dark:bg-emerald-950/80 dark:text-emerald-300': onu?.status === 'UP',
                                          'bg-rose-100 text-rose-800 dark:bg-rose-950/80 dark:text-rose-300': onu?.status === 'DOWN',
                                          'bg-amber-100 text-amber-800 dark:bg-amber-950/80 dark:text-amber-300': onu?.status === 'LOS',
                                          'bg-slate-200 text-slate-700 dark:bg-slate-800 dark:text-slate-400': !onu || onu?.status === 'UNMAPPED'
                                      }">
                                    <span class="w-1.5 h-1.5 rounded-full"
                                          :class="{
                                              'bg-emerald-500': onu?.status === 'UP',
                                              'bg-rose-500': onu?.status === 'DOWN',
                                              'bg-amber-500': onu?.status === 'LOS',
                                              'bg-slate-400': !onu || onu?.status === 'UNMAPPED'
                                          }"></span>
                                    <span x-text="onu?.status || 'CHECKING...'"></span>
                                </span>



                                <!-- Optical Power SFP Rx & Tx -->
                                <template x-if="onu && onu.rx_power && onu.rx_power !== '-'">
                                    <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-md bg-white dark:bg-slate-950 border border-slate-200 dark:border-slate-800 text-[11px] shadow-2xs">
                                        <span class="text-slate-400 font-sans">Redaman Rx:</span>
                                        <strong :class="parseFloat(onu.rx_power) < -27 ? 'text-rose-500' : 'text-emerald-600 dark:text-emerald-400'"
                                                x-text="onu.rx_power"></strong>
                                        <span class="text-slate-300 dark:text-slate-700">&middot;</span>
                                        <span class="text-slate-400 font-sans">Tx:</span>
                                        <span class="font-bold text-slate-700 dark:text-slate-300" x-text="onu.tx_power"></span>
                                    </span>
                                </template>
                            </div>

                            <!-- Last Updated & Auto Poll Indicator -->
                            <div class="flex items-center gap-1.5 text-[11px] text-slate-500 dark:text-slate-400 shrink-0">
                                <span>Terakhir diperbarui:</span>
                                <span class="font-mono font-bold text-slate-700 dark:text-slate-200" x-text="lastUpdated"></span>
                                <span class="w-1.5 h-1.5 rounded-full bg-cyan-500" :class="fetching ? 'animate-ping' : ''"></span>
                            </div>
                        </div>

                        <!-- 2-Column KPI STATS SUMMARY CARDS: Rx (Download) & Tx (Upload) -->
                        <div class="grid grid-cols-1 md:grid-cols-2 gap-3">
                            
                            <!-- 1. Card Download (Rx / Inbound Traffic) -->
                            <div class="p-3.5 rounded-xl bg-gradient-to-br from-emerald-500/5 via-cyan-500/5 to-transparent dark:from-emerald-950/25 dark:via-cyan-950/15 dark:to-transparent border border-emerald-500/20 shadow-xs relative overflow-hidden">
                                <div class="flex items-center justify-between">
                                    <div class="flex items-center gap-1.5 text-xs font-bold text-emerald-700 dark:text-emerald-400 uppercase tracking-wider">
                                        <span class="w-2 h-2 rounded-full bg-emerald-500 animate-pulse"></span>
                                        <span>Download (Rx / Inbound)</span>
                                    </div>
                                    <span class="font-mono text-[11px] font-bold px-2 py-0.5 rounded-md bg-emerald-100 dark:bg-emerald-900/40 text-emerald-800 dark:text-emerald-300 border border-emerald-200 dark:border-emerald-800">
                                        Paket: <span x-text="(onu?.nominal_bandwith || '{{ $customer->nominal_bandwith ?: 20 }}') + ' Mbps'"></span>
                                    </span>
                                </div>

                                <!-- Current Big Value -->
                                <div class="mt-2 flex items-baseline justify-between">
                                    <div class="flex items-baseline gap-2">
                                        <span class="text-2xl sm:text-3xl font-black font-mono tracking-tight text-emerald-600 dark:text-emerald-400"
                                              x-text="onu?.current_rx_formatted || '0.00 Mbps'"></span>
                                        <span class="text-xs font-bold text-emerald-500 flex items-center">&darr; Cur</span>
                                    </div>
                                    <span class="text-[11px] font-mono text-slate-500 dark:text-slate-400"
                                          x-text="Math.round(((onu?.current_rx || 0) / Math.max(1, (onu?.nominal_bandwith || 20))) * 100) + '% dari paket'"></span>
                                </div>

                                <!-- Throughput Progress Bar relative to Package -->
                                <div class="mt-2">
                                    <div class="h-1.5 w-full bg-emerald-100 dark:bg-emerald-950/80 rounded-full overflow-hidden">
                                        <div class="h-full bg-gradient-to-r from-emerald-500 to-teal-400 transition-all duration-500 rounded-full"
                                             :style="'width: ' + Math.min(100, Math.round(((onu?.current_rx || 0) / Math.max(1, (onu?.nominal_bandwith || 20))) * 100)) + '%'"></div>
                                    </div>
                                </div>

                                <!-- Max & Avg Mini Stats -->
                                <div class="mt-2 pt-2 border-t border-emerald-500/15 flex items-center justify-between text-xs font-mono">
                                    <div class="flex items-center gap-1.5">
                                        <span class="text-slate-400 font-sans font-semibold">Max:</span>
                                        <strong class="text-slate-800 dark:text-slate-200 font-bold" x-text="onu?.max_rx_formatted || '0.0 Mbps'"></strong>
                                    </div>
                                    <div class="flex items-center gap-1.5">
                                        <span class="text-slate-400 font-sans font-semibold">Avg:</span>
                                        <strong class="text-slate-700 dark:text-slate-300 font-bold" x-text="onu?.avg_rx_formatted || '0.0 Mbps'"></strong>
                                    </div>
                                </div>
                            </div>

                            <!-- 2. Card Upload (Tx / Outbound Traffic) -->
                            <div class="p-3.5 rounded-xl bg-gradient-to-br from-sky-500/5 via-blue-500/5 to-transparent dark:from-sky-950/25 dark:via-blue-950/15 dark:to-transparent border border-sky-500/20 shadow-xs relative overflow-hidden">
                                <div class="flex items-center justify-between">
                                    <div class="flex items-center gap-1.5 text-xs font-bold text-sky-600 dark:text-sky-400 uppercase tracking-wider">
                                        <span class="w-2 h-2 rounded-full bg-sky-500 animate-pulse"></span>
                                        <span>Upload (Tx / Outbound)</span>
                                    </div>
                                    <span class="font-mono text-[11px] font-bold px-2 py-0.5 rounded-md bg-sky-100 dark:bg-sky-900/40 text-sky-800 dark:text-sky-300 border border-sky-200 dark:border-sky-800">
                                        Laser Upstream
                                    </span>
                                </div>

                                <!-- Current Big Value -->
                                <div class="mt-2 flex items-baseline justify-between">
                                    <div class="flex items-baseline gap-2">
                                        <span class="text-2xl sm:text-3xl font-black font-mono tracking-tight text-sky-500 dark:text-sky-400"
                                              x-text="onu?.current_tx_formatted || '0.00 Mbps'"></span>
                                        <span class="text-xs font-bold text-sky-500 flex items-center">&uarr; Cur</span>
                                    </div>
                                    <span class="text-[11px] font-mono text-slate-500 dark:text-slate-400"
                                          x-text="'Ratio: ' + (((onu?.current_rx || 0) > 0 ? ((onu?.current_tx || 0) / (onu?.current_rx || 1) * 100).toFixed(0) : 0)) + '%'"></span>
                                </div>

                                <!-- Throughput Progress Bar -->
                                <div class="mt-2">
                                    <div class="h-1.5 w-full bg-sky-100 dark:bg-sky-950/80 rounded-full overflow-hidden">
                                        <div class="h-full bg-gradient-to-r from-sky-400 to-blue-500 transition-all duration-500 rounded-full"
                                             :style="'width: ' + Math.min(100, Math.round(((onu?.current_tx || 0) / Math.max(1, (onu?.max_tx || 10))) * 100)) + '%'"></div>
                                    </div>
                                </div>

                                <!-- Max & Avg Mini Stats -->
                                <div class="mt-2 pt-2 border-t border-sky-500/15 flex items-center justify-between text-xs font-mono">
                                    <div class="flex items-center gap-1.5">
                                        <span class="text-slate-400 font-sans font-semibold">Max:</span>
                                        <strong class="text-slate-800 dark:text-slate-200 font-bold" x-text="onu?.max_tx_formatted || '0.0 Mbps'"></strong>
                                    </div>
                                    <div class="flex items-center gap-1.5">
                                        <span class="text-slate-400 font-sans font-semibold">Avg:</span>
                                        <strong class="text-slate-700 dark:text-slate-300 font-bold" x-text="onu?.avg_tx_formatted || '0.0 Mbps'"></strong>
                                    </div>
                                </div>
                            </div>

                        </div>

                        <!-- Graph Mode Toggle -->
                        <div class="flex items-center justify-between gap-2 pt-0.5">
                            <!-- View Switcher -->
                            <div class="flex items-center gap-1 bg-slate-100 dark:bg-slate-800 p-0.5 rounded-lg text-xs font-bold border border-slate-200 dark:border-slate-700">
                                <button type="button" 
                                        @click="activeView = 'live'"
                                        :class="activeView === 'live' ? 'bg-white dark:bg-slate-900 text-slate-900 dark:text-white shadow-xs' : 'text-slate-500 hover:text-slate-800 dark:hover:text-slate-200'"
                                        class="px-2.5 py-1 rounded-md transition cursor-pointer flex items-center gap-1.5">
                                    <span class="w-2 h-2 rounded-full bg-emerald-500" :class="isLive ? 'animate-pulse' : ''"></span>
                                    <span>Grafik Real-Time Live (25s)</span>
                                </button>
                                <button type="button" 
                                        @click="activeView = 'mrtg'"
                                        :class="activeView === 'mrtg' ? 'bg-white dark:bg-slate-900 text-slate-900 dark:text-white shadow-xs' : 'text-slate-500 hover:text-slate-800 dark:hover:text-slate-200'"
                                        class="px-2.5 py-1 rounded-md transition cursor-pointer flex items-center gap-1.5">
                                    <svg class="w-3.5 h-3.5 text-blue-500" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M3 13.125C3 12.504 3.504 12 4.125 12h2.25c.621 0 1.125.504 1.125 1.125v6.75C7.5 20.496 6.996 21 6.375 21h-2.25A1.125 1.125 0 0 1 3 19.875v-6.75ZM9.75 8.625c0-.621.504-1.125 1.125-1.125h2.25c.621 0 1.125.504 1.125 1.125v11.25c0 .621-.504 1.125-1.125 1.125h-2.25a1.125 1.125 0 0 1-1.125-1.125V8.625ZM16.5 4.125c0-.621.504-1.125 1.125-1.125h2.25C20.496 3 21 3.504 21 4.125v15.75c0 .621-.504 1.125-1.125 1.125h-2.25a1.125 1.125 0 0 1-1.125-1.125V4.125Z"/></svg>
                                    <span>MRTG Multi-Day / 7 Hari</span>
                                </button>
                            </div>
                        </div>

                        <!-- VIEW 1: GRAFIK LIVE WAVE REAL-TIME (DYNAMIC SVG) -->
                        <div x-show="activeView === 'live'" class="p-2 sm:p-2.5 rounded-xl bg-slate-900 border border-slate-800 shadow-xl relative overflow-hidden">
                            <!-- Chart Wrapper (H-full w-full with optimal responsive height) -->
                            <div class="w-full h-[110px] sm:h-[120px] relative">
                                <!-- Empty / Initial Loading Screen -->
                                <div x-show="loading && !historyPoints.length" class="absolute inset-0 flex items-center justify-center bg-slate-950/80 backdrop-blur-xs z-10 rounded-lg">
                                    <div class="flex items-center gap-2 text-cyan-400 text-xs font-mono font-bold">
                                        <svg class="w-4 h-4 animate-spin" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24"><circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle><path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"></path></svg>
                                        <span>Menghubungkan ke OLT & mengambil telemetry...</span>
                                    </div>
                                </div>

                                <!-- Unified Precision SVG Chart -->
                                <svg viewBox="0 0 760 155" preserveAspectRatio="none" class="w-full h-full block">
                                    <defs>
                                        <!-- Gradient Rx (Emerald Glow Area) -->
                                        <linearGradient id="liveRxGrad" x1="0" y1="0" x2="0" y2="1">
                                            <stop offset="0%" stop-color="#10b981" stop-opacity="0.45"/>
                                            <stop offset="60%" stop-color="#059669" stop-opacity="0.15"/>
                                            <stop offset="100%" stop-color="#047857" stop-opacity="0.01"/>
                                        </linearGradient>
                                        <!-- Gradient Tx (Sky Blue Glow Area) -->
                                        <linearGradient id="liveTxGrad" x1="0" y1="0" x2="0" y2="1">
                                            <stop offset="0%" stop-color="#38bdf8" stop-opacity="0.30"/>
                                            <stop offset="60%" stop-color="#0284c7" stop-opacity="0.10"/>
                                            <stop offset="100%" stop-color="#0369a1" stop-opacity="0.01"/>
                                        </linearGradient>
                                    </defs>

                                    <!-- Plot Background Area Rect -->
                                    <rect x="48" y="6" width="702" height="129" rx="4" fill="#070d19" stroke="#334155" stroke-width="0.8" opacity="0.9"/>

                                    <!-- Horizontal Grid Lines (Aligned precisely to Y-Axis Ticks) -->
                                    <line x1="48" y1="6" x2="750" y2="6" stroke="#334155" stroke-dasharray="3,3" stroke-width="0.8" opacity="0.6"/>
                                    <line x1="48" y1="38.25" x2="750" y2="38.25" stroke="#334155" stroke-dasharray="3,3" stroke-width="0.8" opacity="0.6"/>
                                    <line x1="48" y1="70.5" x2="750" y2="70.5" stroke="#334155" stroke-dasharray="3,3" stroke-width="0.8" opacity="0.6"/>
                                    <line x1="48" y1="102.75" x2="750" y2="102.75" stroke="#334155" stroke-dasharray="3,3" stroke-width="0.8" opacity="0.6"/>
                                    <!-- Base Line (0.0 M Anchor Line) -->
                                    <line x1="48" y1="135" x2="750" y2="135" stroke="#475569" stroke-width="1.2" opacity="0.9"/>

                                    <!-- Vertical Grid Lines (Time Intervals) -->
                                    <line x1="188" y1="6" x2="188" y2="135" stroke="#1e293b" stroke-dasharray="2,2" stroke-width="0.8"/>
                                    <line x1="329" y1="6" x2="329" y2="135" stroke="#1e293b" stroke-dasharray="2,2" stroke-width="0.8"/>
                                    <line x1="470" y1="6" x2="470" y2="135" stroke="#1e293b" stroke-dasharray="2,2" stroke-width="0.8"/>
                                    <line x1="611" y1="6" x2="611" y2="135" stroke="#1e293b" stroke-dasharray="2,2" stroke-width="0.8"/>

                                    <!-- Y-Axis Labels (Directly Aligned at Grid Coordinates) -->
                                    <text x="42" y="6" dominant-baseline="central" text-anchor="end" font-size="8.5" font-family="monospace" font-weight="bold" fill="#94a3b8" x-text="yAxisLabels[0]"></text>
                                    <text x="42" y="38.25" dominant-baseline="central" text-anchor="end" font-size="8.5" font-family="monospace" font-weight="bold" fill="#94a3b8" x-text="yAxisLabels[1]"></text>
                                    <text x="42" y="70.5" dominant-baseline="central" text-anchor="end" font-size="8.5" font-family="monospace" font-weight="bold" fill="#94a3b8" x-text="yAxisLabels[2]"></text>
                                    <text x="42" y="102.75" dominant-baseline="central" text-anchor="end" font-size="8.5" font-family="monospace" font-weight="bold" fill="#94a3b8" x-text="yAxisLabels[3]"></text>
                                    <text x="42" y="135" dominant-baseline="central" text-anchor="end" font-size="8.5" font-family="monospace" font-weight="bold" fill="#94a3b8" x-text="yAxisLabels[4]"></text>

                                    <!-- Tx (Upload) Monotone Area & Smooth Curve -->
                                    <path :d="liveTxArea" fill="url(#liveTxGrad)"/>
                                    <path :d="liveTxPath" fill="none" stroke="#38bdf8" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/>

                                    <!-- Rx (Download) Monotone Area & Smooth Curve -->
                                    <path :d="liveRxArea" fill="url(#liveRxGrad)"/>
                                    <path :d="liveRxPath" fill="none" stroke="#10b981" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"/>

                                    <!-- Pulsing Dots on Current Latest Points -->
                                    <template x-if="liveRxPoints.length > 0">
                                        <g>
                                            <!-- Rx Latest Glowing Dot -->
                                            <circle :cx="liveRxPoints[liveRxPoints.length - 1].x" 
                                                    :cy="liveRxPoints[liveRxPoints.length - 1].y" 
                                                    r="6" fill="#10b981" opacity="0.35"/>
                                            <circle :cx="liveRxPoints[liveRxPoints.length - 1].x" 
                                                    :cy="liveRxPoints[liveRxPoints.length - 1].y" 
                                                    r="3.5" fill="#10b981" stroke="#ffffff" stroke-width="1.8"/>

                                            <!-- Tx Latest Glowing Dot -->
                                            <circle :cx="liveTxPoints[liveTxPoints.length - 1].x" 
                                                    :cy="liveTxPoints[liveTxPoints.length - 1].y" 
                                                    r="5" fill="#38bdf8" opacity="0.35"/>
                                            <circle :cx="liveTxPoints[liveTxPoints.length - 1].x" 
                                                    :cy="liveTxPoints[liveTxPoints.length - 1].y" 
                                                    r="2.8" fill="#38bdf8" stroke="#ffffff" stroke-width="1.5"/>
                                        </g>
                                    </template>

                                    <!-- X-Axis Time Labels (Positioned neatly outside the plot area below the baseline) -->
                                    <text x="48" y="148" text-anchor="start" font-size="8.5" font-family="monospace" fill="#94a3b8" x-text="historyPoints[0]?.time || ''"></text>
                                    <text x="399" y="148" text-anchor="middle" font-size="8.5" font-family="monospace" fill="#94a3b8" x-text="historyPoints.length > 12 ? (historyPoints[Math.floor(historyPoints.length / 2)]?.time || '') : ''"></text>
                                    <text x="750" y="148" text-anchor="end" font-size="8.5" font-family="monospace" font-weight="bold" fill="#34d399" x-text="historyPoints.length > 0 ? ((historyPoints[historyPoints.length - 1]?.time || '') + ' (Kini)') : ''"></text>
                                </svg>
                            </div>
                        </div>

                        <!-- VIEW 2: GRAFIK MRTG CACTI MULTI-DAY -->
                        <div x-show="activeView === 'mrtg'" x-cloak class="p-2 sm:p-2.5 rounded-xl bg-slate-900 border border-slate-800 shadow-xl">
                            <template x-if="onu && onu.mrtg">
                                <div>
                                    <div class="flex items-stretch gap-2" style="height: 105px; min-height: 105px;">
                                        <!-- Y Axis Labels MRTG -->
                                        <div class="flex flex-col justify-between items-end h-full text-[8.5px] font-mono font-semibold text-slate-400 select-none py-0.5 w-12 shrink-0">
                                            <template x-for="(yLbl, yIdx) in (onu.mrtg?.y_labels || [])" :key="yIdx">
                                                <span x-text="yLbl"></span>
                                            </template>
                                        </div>

                                        <!-- Plot Area SVG MRTG -->
                                        <div class="flex-1 min-w-0 h-full relative bg-[#070e1b] border border-slate-800 rounded-xl overflow-hidden shadow-inner">
                                            <svg viewBox="0 0 720 105" preserveAspectRatio="none" class="w-full h-full block absolute inset-0">
                                                <defs>
                                                    <linearGradient id="custMrtgInGrad" x1="0" y1="0" x2="0" y2="1">
                                                        <stop offset="0%" stop-color="#10b981" stop-opacity="0.55"/>
                                                        <stop offset="45%" stop-color="#059669" stop-opacity="0.25"/>
                                                        <stop offset="90%" stop-color="#047857" stop-opacity="0.05"/>
                                                        <stop offset="100%" stop-color="#022c22" stop-opacity="0.0"/>
                                                    </linearGradient>
                                                    <filter id="custMrtgOutGlow" x="-10%" y="-10%" width="120%" height="120%">
                                                        <feDropShadow dx="0" dy="1" stdDeviation="1.2" flood-color="#38bdf8" flood-opacity="0.45"/>
                                                    </filter>
                                                </defs>

                                                <!-- Delicate Grid Lines Horizontal -->
                                                <line x1="0" y1="0" x2="720" y2="0" stroke="#1e293b" stroke-dasharray="3,3" stroke-width="0.8"/>
                                                <line x1="0" y1="26.25" x2="720" y2="26.25" stroke="#1e293b" stroke-dasharray="3,3" stroke-width="0.8"/>
                                                <line x1="0" y1="52.5" x2="720" y2="52.5" stroke="#1e293b" stroke-dasharray="3,3" stroke-width="0.8"/>
                                                <line x1="0" y1="78.75" x2="720" y2="78.75" stroke="#1e293b" stroke-dasharray="3,3" stroke-width="0.8"/>
                                                <line x1="0" y1="105" x2="720" y2="105" stroke="#334155" stroke-width="1"/>

                                                <!-- Delicate Grid Lines Vertical -->
                                                <line x1="90" y1="0" x2="90" y2="105" stroke="#1e293b" stroke-dasharray="3,3" stroke-width="0.8"/>
                                                <line x1="180" y1="0" x2="180" y2="105" stroke="#1e293b" stroke-dasharray="3,3" stroke-width="0.8"/>
                                                <line x1="270" y1="0" x2="270" y2="105" stroke="#1e293b" stroke-dasharray="3,3" stroke-width="0.8"/>
                                                <line x1="360" y1="0" x2="360" y2="105" stroke="#1e293b" stroke-dasharray="3,3" stroke-width="0.8"/>
                                                <line x1="450" y1="0" x2="450" y2="105" stroke="#1e293b" stroke-dasharray="3,3" stroke-width="0.8"/>
                                                <line x1="540" y1="0" x2="540" y2="105" stroke="#1e293b" stroke-dasharray="3,3" stroke-width="0.8"/>
                                                <line x1="630" y1="0" x2="630" y2="105" stroke="#1e293b" stroke-dasharray="3,3" stroke-width="0.8"/>

                                                <!-- In Traffic Polygon (Emerald Gradient) -->
                                                <polygon :points="onu.mrtg.in_polygon || ''" 
                                                         fill="url(#custMrtgInGrad)" 
                                                         stroke="#10b981" 
                                                         stroke-width="1.2" 
                                                         stroke-linejoin="round"
                                                         opacity="0.95"/>

                                                <!-- Out Traffic Polyline (Sky Blue with Glow) -->
                                                <polyline :points="onu.mrtg.out_polyline || ''" 
                                                          fill="none" 
                                                          stroke="#38bdf8" 
                                                          stroke-width="2" 
                                                          stroke-linecap="round" 
                                                          stroke-linejoin="round" 
                                                          filter="url(#custMrtgOutGlow)"/>
                                            </svg>
                                        </div>
                                    </div>

                                    <!-- Sumbu X MRTG Labels -->
                                    <div class="flex items-center gap-2 mt-1.5">
                                        <div class="w-12 shrink-0"></div>
                                        <div class="flex-1 flex justify-between items-center text-[8px] font-semibold font-mono text-slate-400 px-1 select-none">
                                            <template x-for="(xLbl, xIdx) in (onu.mrtg.x_labels || [])" :key="xIdx">
                                                <span x-text="xLbl"></span>
                                            </template>
                                        </div>
                                    </div>

                                    <!-- Legend Stats In & Out (Modern Chips) -->
                                    <div class="mt-1.5 pt-1.5 border-t border-slate-800/80 flex flex-wrap items-center justify-between gap-1.5 text-[9px] font-mono">
                                        <div class="flex items-center gap-1.5 px-2 py-0.5 rounded-md bg-emerald-950/40 border border-emerald-800/40 text-slate-200">
                                            <span class="w-1.5 h-1.5 rounded-full bg-emerald-400 shadow-[0_0_6px_rgba(52,211,153,0.8)] animate-pulse"></span>
                                            <span class="text-emerald-400 font-bold flex items-center gap-0.5">
                                                <svg class="w-2.5 h-2.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5"><path stroke-linecap="round" stroke-linejoin="round" d="M19 14l-7 7m0 0l-7-7m7 7V3"/></svg>
                                                In (Rx):
                                            </span>
                                            <span class="text-slate-300">
                                                Cur: <strong class="text-emerald-300 font-bold" x-text="onu.mrtg?.current_in"></strong>
                                                &middot; Max: <span class="text-slate-400" x-text="onu.mrtg?.max_in"></span>
                                                &middot; Avg: <span class="text-slate-400" x-text="onu.mrtg?.avg_in"></span>
                                            </span>
                                        </div>

                                        <div class="flex items-center gap-1.5 px-2 py-0.5 rounded-md bg-sky-950/40 border border-sky-800/40 text-slate-200">
                                            <span class="w-1.5 h-1.5 rounded-full bg-sky-400 shadow-[0_0_6px_rgba(56,189,248,0.8)] animate-pulse"></span>
                                            <span class="text-sky-400 font-bold flex items-center gap-0.5">
                                                <svg class="w-2.5 h-2.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5"><path stroke-linecap="round" stroke-linejoin="round" d="M5 10l7-7m0 0l7 7m-7-7v18"/></svg>
                                                Out (Tx):
                                            </span>
                                            <span class="text-slate-300">
                                                Cur: <strong class="text-sky-300 font-bold" x-text="onu.mrtg?.current_out"></strong>
                                                &middot; Max: <span class="text-slate-400" x-text="onu.mrtg?.max_out"></span>
                                                &middot; Avg: <span class="text-slate-400" x-text="onu.mrtg?.avg_out"></span>
                                            </span>
                                        </div>
                                    </div>
                                </div>
                            </template>
                            <template x-if="!onu || !onu.mrtg">
                                <div class="py-12 text-center text-slate-500 text-xs font-mono">
                                    Data MRTG multi-day belum tersedia untuk perangkat ini.
                                </div>
                            </template>
                        </div>

                        <!-- Error State Alert (Jika ONU Unmapped atau Gagal) -->
                        <div x-show="errorMessage" x-cloak class="p-3.5 rounded-xl bg-amber-50 dark:bg-amber-950/40 border border-amber-200 dark:border-amber-800/60 text-xs text-amber-800 dark:text-amber-300 flex items-center justify-between gap-2">
                            <div class="flex items-center gap-2">
                                <svg class="w-4 h-4 text-amber-600 shrink-0" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M12 9v3.75m9-.75a9 9 0 1 1-18 0 9 9 0 0 1 18 0Zm-9 3.75h.008v.008H12v-.008Z"/></svg>
                                <span x-text="errorMessage"></span>
                            </div>
                            <button type="button" @click="fetchData(false)" class="underline font-bold hover:text-amber-900 cursor-pointer">Coba Lagi</button>
                        </div>

                    </div>

                </div>

                <!-- ======================================================= -->
                <!-- 8. TAB CONTENT: ACTIVITY LOG ROUTER                      -->
                <!-- ======================================================= -->
                <div x-show="activeTab === 'activity_log'" x-cloak class="p-6 space-y-4">

                    <!-- Header -->
                    <div class="flex items-center justify-between">
                        <div>
                            <h3 class="font-bold text-slate-800 dark:text-white text-sm flex items-center gap-2">
                                <span class="w-7 h-7 rounded-lg bg-violet-100 dark:bg-violet-900/40 flex items-center justify-center">
                                    <svg class="w-4 h-4 text-violet-600 dark:text-violet-400" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M9 12h3.75M9 15h3.75M9 18h3.75m3 .75H18a2.25 2.25 0 0 0 2.25-2.25V6.108c0-1.135-.845-2.098-1.976-2.192a48.424 48.424 0 0 0-1.123-.08m-5.801 0c-.065.21-.1.433-.1.664 0 .414.336.75.75.75h4.5a.75.75 0 0 0 .75-.75 2.25 2.25 0 0 0-.1-.664m-5.8 0A2.251 2.251 0 0 1 13.5 2.25H15c1.012 0 1.867.668 2.15 1.586m-5.8 0c-.376.023-.75.05-1.124.08C9.095 4.01 8.25 4.973 8.25 6.108V8.25m0 0H4.875c-.621 0-1.125.504-1.125 1.125v11.25c0 .621.504 1.125 1.125 1.125h9.75c.621 0 1.125-.504 1.125-1.125V9.375c0-.621-.504-1.125-1.125-1.125H8.25ZM6.75 12h.008v.008H6.75V12Zm0 3h.008v.008H6.75V15Zm0 3h.008v.008H6.75V18Z"/></svg>
                                </span>
                                Riwayat Aktivitas Router
                            </h3>
                            <p class="text-[11px] text-slate-500 dark:text-slate-400 mt-0.5 ml-9">Log semua aksi router untuk pelanggan ini (aktivasi, suspend, reboot ONU, dll.)</p>
                        </div>
                        <a href="{{ route('noc.activity-log') }}?search={{ $customer->nomor_internet }}"
                           class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg bg-violet-600 hover:bg-violet-500 text-white text-[11px] font-bold transition duration-150">
                            <svg class="w-3 h-3" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M13.5 6H5.25A2.25 2.25 0 0 0 3 8.25v10.5A2.25 2.25 0 0 0 5.25 21h10.5A2.25 2.25 0 0 0 18 18.75V10.5m-10.5 6L21 3m0 0h-5.25M21 3v5.25" /></svg>
                            Lihat Semua Log
                        </a>
                    </div>

                    @forelse($customerActivityLogs as $alog)
                        @php
                            $actionColors = [
                                'activate'              => ['bg' => 'bg-emerald-100 dark:bg-emerald-900/30', 'text' => 'text-emerald-700 dark:text-emerald-400', 'dot' => 'bg-emerald-500'],
                                'pppoe_activate'        => ['bg' => 'bg-emerald-100 dark:bg-emerald-900/30', 'text' => 'text-emerald-700 dark:text-emerald-400', 'dot' => 'bg-emerald-500'],
                                'suspend'               => ['bg' => 'bg-amber-100 dark:bg-amber-900/30',    'text' => 'text-amber-700 dark:text-amber-400',    'dot' => 'bg-amber-500'],
                                'pppoe_disable'         => ['bg' => 'bg-amber-100 dark:bg-amber-900/30',    'text' => 'text-amber-700 dark:text-amber-400',    'dot' => 'bg-amber-500'],
                                'terminate'             => ['bg' => 'bg-rose-100 dark:bg-rose-900/30',      'text' => 'text-rose-700 dark:text-rose-400',      'dot' => 'bg-rose-500'],
                                'pppoe_delete'          => ['bg' => 'bg-rose-100 dark:bg-rose-900/30',      'text' => 'text-rose-700 dark:text-rose-400',      'dot' => 'bg-rose-500'],
                                'reboot_onu_background' => ['bg' => 'bg-blue-100 dark:bg-blue-900/30',      'text' => 'text-blue-700 dark:text-blue-400',      'dot' => 'bg-blue-500'],
                                'status_changed'        => ['bg' => 'bg-sky-100 dark:bg-sky-900/30',        'text' => 'text-sky-700 dark:text-sky-400',        'dot' => 'bg-sky-500'],
                            ];
                            $ac = $actionColors[$alog->action] ?? ['bg' => 'bg-slate-100 dark:bg-slate-800', 'text' => 'text-slate-600 dark:text-slate-400', 'dot' => 'bg-slate-400'];
                            $actionLabel = match($alog->action) {
                                'activate', 'pppoe_activate'   => 'Aktivasi',
                                'suspend', 'pppoe_disable'     => 'Suspend / Isolir',
                                'terminate', 'pppoe_delete'    => 'Terminasi',
                                'reboot_onu_background'        => 'Reboot ONU',
                                'status_changed'               => 'Ubah Status',
                                default                        => ucwords(str_replace('_', ' ', $alog->action)),
                            };
                        @endphp

                        <div class="flex gap-3 group">
                            <!-- Timeline Dot & Line -->
                            <div class="flex flex-col items-center">
                                <div class="w-2.5 h-2.5 rounded-full mt-1.5 flex-shrink-0 {{ $ac['dot'] }} ring-2 ring-white dark:ring-slate-900"></div>
                                @if(!$loop->last)
                                    <div class="w-px flex-1 bg-slate-200 dark:bg-slate-800 mt-1"></div>
                                @endif
                            </div>

                            <!-- Log Card -->
                            <div class="flex-1 pb-4">
                                <div class="bg-slate-50 dark:bg-slate-950/60 border border-slate-200 dark:border-slate-800/70 rounded-xl p-3.5 group-hover:border-violet-300 dark:group-hover:border-violet-800 transition duration-150">

                                    <!-- Top Row: Action badge, Status change, Timestamp -->
                                    <div class="flex flex-wrap items-center justify-between gap-2 mb-2">
                                        <div class="flex items-center gap-2">
                                            <span class="inline-flex items-center px-2 py-0.5 rounded-lg text-[10px] font-bold {{ $ac['bg'] }} {{ $ac['text'] }}">
                                                {{ $actionLabel }}
                                            </span>
                                            @if($alog->old_status || $alog->new_status)
                                                <div class="flex items-center gap-1 text-[10px] text-slate-500 dark:text-slate-400">
                                                    @if($alog->old_status)
                                                        <span class="px-1.5 py-0.5 rounded bg-slate-200 dark:bg-slate-800 font-medium text-slate-600 dark:text-slate-300">{{ $alog->old_status }}</span>
                                                    @endif
                                                    @if($alog->old_status && $alog->new_status)
                                                        <svg class="w-3 h-3 text-slate-400" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M13.5 4.5 21 12m0 0-7.5 7.5M21 12H3" /></svg>
                                                    @endif
                                                    @if($alog->new_status)
                                                        <span class="px-1.5 py-0.5 rounded {{ $ac['bg'] }} {{ $ac['text'] }} font-bold">{{ $alog->new_status }}</span>
                                                    @endif
                                                </div>
                                            @endif
                                        </div>
                                        <span class="text-[10px] text-slate-400 dark:text-slate-500 font-medium whitespace-nowrap">
                                            {{ \Carbon\Carbon::parse($alog->created_at)->locale('id')->isoFormat('D MMM YYYY, HH:mm') }}
                                        </span>
                                    </div>

                                    <!-- Description -->
                                    @if($alog->description)
                                        <p class="text-xs text-slate-700 dark:text-slate-300 font-medium mb-1.5">{{ $alog->description }}</p>
                                    @endif

                                    <!-- Router Response -->
                                    @if($alog->router_response)
                                        <div class="flex items-start gap-1.5">
                                            <span class="mt-0.5 flex-shrink-0 w-4 h-4 rounded flex items-center justify-center
                                                {{ $alog->router_success ? 'bg-emerald-100 dark:bg-emerald-900/40 text-emerald-600' : 'bg-rose-100 dark:bg-rose-900/40 text-rose-500' }}">
                                                @if($alog->router_success)
                                                    <svg class="w-2.5 h-2.5" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="3" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="m4.5 12.75 6 6 9-13.5" /></svg>
                                                @else
                                                    <svg class="w-2.5 h-2.5" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="3" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M6 18 18 6M6 6l12 12" /></svg>
                                                @endif
                                            </span>
                                            <code class="text-[10px] font-mono {{ $alog->router_success ? 'text-emerald-600 dark:text-emerald-400' : 'text-rose-500 dark:text-rose-400' }} leading-relaxed">{{ $alog->router_response }}</code>
                                        </div>
                                    @endif

                                    <!-- Footer: Operator -->
                                    @if($alog->user_id)
                                        <div class="mt-2 pt-2 border-t border-slate-200 dark:border-slate-800/70 flex items-center gap-1.5">
                                            <svg class="w-3 h-3 text-slate-400" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M15.75 6a3.75 3.75 0 1 1-7.5 0 3.75 3.75 0 0 1 7.5 0ZM4.501 20.118a7.5 7.5 0 0 1 14.998 0A17.933 17.933 0 0 1 12 21.75c-2.676 0-5.216-.584-7.499-1.632Z" /></svg>
                                            <span class="text-[10px] text-slate-500 dark:text-slate-400">Operator: <span class="font-semibold text-slate-700 dark:text-slate-300">{{ $alog->user_id }}</span></span>
                                        </div>
                                    @endif

                                </div>
                            </div>
                        </div>

                    @empty
                        <!-- Empty State -->
                        <div class="text-center py-14">
                            <div class="w-14 h-14 rounded-2xl bg-slate-100 dark:bg-slate-800 flex items-center justify-center mx-auto mb-3">
                                <svg class="w-7 h-7 text-slate-400" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M9 12h3.75M9 15h3.75M9 18h3.75m3 .75H18a2.25 2.25 0 0 0 2.25-2.25V6.108c0-1.135-.845-2.098-1.976-2.192a48.424 48.424 0 0 0-1.123-.08m-5.801 0c-.065.21-.1.433-.1.664 0 .414.336.75.75.75h4.5a.75.75 0 0 0 .75-.75 2.25 2.25 0 0 0-.1-.664m-5.8 0A2.251 2.251 0 0 1 13.5 2.25H15c1.012 0 1.867.668 2.15 1.586m-5.8 0c-.376.023-.75.05-1.124.08C9.095 4.01 8.25 4.973 8.25 6.108V8.25m0 0H4.875c-.621 0-1.125.504-1.125 1.125v11.25c0 .621.504 1.125 1.125 1.125h9.75c.621 0 1.125-.504 1.125-1.125V9.375c0-.621-.504-1.125-1.125-1.125H8.25ZM6.75 12h.008v.008H6.75V12Zm0 3h.008v.008H6.75V15Zm0 3h.008v.008H6.75V18Z"/></svg>
                            </div>
                            <p class="text-sm font-semibold text-slate-600 dark:text-slate-400">Belum ada activity log</p>
                            <p class="text-xs text-slate-400 dark:text-slate-500 mt-1">Riwayat aksi router untuk pelanggan ini akan muncul di sini.</p>
                        </div>
                    @endforelse

                </div>

            </div>

        </div>

    </div>

    <!-- =================================================================== -->
    <!-- MODAL FORM UPLOAD BERKAS SCAN DOKUMEN LEGALISIR                     -->
    <!-- =================================================================== -->
    <div x-show="uploadModalOpen" 
         x-cloak
         class="fixed inset-0 z-50 overflow-y-auto"
         aria-labelledby="upload-modal-title" role="dialog" aria-modal="true">
        
        <div class="fixed inset-0 bg-slate-950/85 backdrop-blur-md transition-opacity" 
             @click="uploadModalOpen = false"></div>

        <div class="flex min-h-full items-center justify-center p-3 sm:p-4 text-center">
            <div class="relative transform overflow-hidden rounded-2xl bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-800 text-left shadow-2xl transition-all sm:my-8 w-full max-w-md">
                
                <div class="px-6 py-4 border-b border-slate-200 dark:border-slate-800 flex items-center justify-between bg-slate-50 dark:bg-slate-950/60">
                    <div class="flex items-center gap-2">
                        <svg class="w-5 h-5 text-blue-600" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M3 16.5v2.25A2.25 2.25 0 0 0 5.25 21h13.5A2.25 2.25 0 0 0 21 18.75V16.5m-13.5-9L12 3m0 0 4.5 4.5M12 3v13.5" />
                        </svg>
                        <h3 class="text-sm font-bold text-slate-800 dark:text-white tracking-wide" id="upload-modal-title" x-text="'Upload ' + uploadDocLabel"></h3>
                    </div>
                    
                    <button type="button" 
                            @click="uploadModalOpen = false"
                            class="text-slate-400 hover:text-slate-600 dark:hover:text-white p-1 rounded-lg hover:bg-slate-200 dark:hover:bg-slate-800 transition">
                        <svg class="w-5 h-5" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M6 18 18 6M6 6l12 12" />
                        </svg>
                    </button>
                </div>

                <form action="{{ route('teknik.pelanggan.upload-doc', $customer->nomor_internet) }}" 
                      method="POST" 
                      enctype="multipart/form-data" 
                      class="p-6 space-y-4">
                    @csrf
                    <input type="hidden" name="tipe_dokumen" :value="uploadDocType">

                    <div>
                        <label class="block text-xs font-semibold text-slate-700 dark:text-slate-300 mb-1.5">
                            Pilih Berkas Scan (PDF / JPG / PNG / DOCX) <span class="text-rose-500">*</span>
                        </label>
                        <input type="file" 
                               name="file_dokumen" 
                               required
                               accept=".pdf,.jpg,.jpeg,.png,.doc,.docx"
                               class="w-full text-xs text-slate-600 dark:text-slate-300 file:mr-4 file:py-2 file:px-4 file:rounded-xl file:border-0 file:text-xs file:font-semibold file:bg-blue-600 file:text-white hover:file:bg-blue-500 cursor-pointer border border-slate-300 dark:border-slate-700 rounded-xl p-2 bg-slate-50 dark:bg-slate-950">
                        <p class="text-[10px] text-slate-400 mt-1">Maksimal ukuran file: 10 MB</p>
                    </div>

                    <div class="mt-6 pt-4 border-t border-slate-200 dark:border-slate-800 flex items-center justify-end gap-2.5">
                        <button type="button" 
                                @click="uploadModalOpen = false"
                                class="px-4 py-2 rounded-xl bg-slate-200 hover:bg-slate-300 dark:bg-slate-800 dark:hover:bg-slate-700 text-slate-700 dark:text-slate-300 text-xs font-semibold transition cursor-pointer">
                            Batal
                        </button>
                        <button type="submit" 
                                class="inline-flex items-center gap-1.5 px-5 py-2 rounded-xl bg-blue-600 hover:bg-blue-500 text-white text-xs font-bold shadow-md shadow-blue-500/25 transition cursor-pointer">
                            <svg class="w-4 h-4" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M3 16.5v2.25A2.25 2.25 0 0 0 5.25 21h13.5A2.25 2.25 0 0 0 21 18.75V16.5m-13.5-9L12 3m0 0 4.5 4.5M12 3v13.5" />
                            </svg>
                            <span>Upload Dokumen</span>
                        </button>
                    </div>
                </form>

            </div>
        </div>
    </div>

    <!-- =================================================================== -->
    <!-- MODAL FORM UBAH DATA (MATCHING USER SCREENSHOT & NOC AKTIVASI)       -->
    <!-- =================================================================== -->
    <div x-show="pppoeModalOpen" 
         x-cloak
         class="fixed inset-0 z-50 overflow-y-auto"
         role="dialog"
         aria-modal="true">
        
        <div class="fixed inset-0 bg-slate-950/70 backdrop-blur-sm transition-opacity" 
             @click="pppoeModalOpen = false"></div>

        <div class="flex min-h-full items-center justify-center p-4">
            <div class="relative w-full max-w-2xl bg-[#f4f6f9] dark:bg-slate-900 border border-slate-200 dark:border-slate-800 rounded-lg shadow-2xl overflow-hidden my-auto flex flex-col"
                 @click.away="pppoeModalOpen = false">
                
                <!-- Modal Header -->
                <div class="flex items-center justify-between px-6 py-3.5 border-b border-slate-200 dark:border-slate-800 bg-white dark:bg-slate-950 shrink-0">
                    <h3 class="text-sm font-bold text-slate-800 dark:text-white">
                        Form Ubah Data
                    </h3>
                    <button type="button" 
                            @click="pppoeModalOpen = false" 
                            class="text-slate-400 hover:text-slate-600 dark:hover:text-white text-xl font-bold p-1 leading-none transition">
                        &times;
                    </button>
                </div>

                <!-- Form Content with White Inner Card matching Screenshot 2 -->
                <form action="{{ route('teknik.pelanggan.update-pppoe', $customer->nomor_internet) }}" method="POST" class="p-6 space-y-6">
                    @csrf
                    
                    <div class="bg-white dark:bg-slate-950 p-6 rounded border border-slate-200 dark:border-slate-800 shadow-sm space-y-6 text-xs">
                        
                        <!-- Row 1: ID PPOE Username & ID PPOE Password -->
                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-6">
                            <div>
                                <label class="block font-medium text-slate-700 dark:text-slate-300 mb-1.5">
                                    ID PPOE Username<span class="text-rose-500 font-bold">*</span>
                                </label>
                                <input type="text" 
                                       name="ont_us" 
                                       x-model="modalOntUs" 
                                       required 
                                       class="w-full px-3 py-2 text-xs rounded border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-900 text-slate-800 dark:text-slate-200 focus:outline-none focus:ring-1 focus:ring-blue-500">
                            </div>
                            <div>
                                <label class="block font-medium text-slate-700 dark:text-slate-300 mb-1.5">
                                    ID PPOE Password<span class="text-rose-500 font-bold">*</span>
                                </label>
                                <input type="text" 
                                       name="ont_ps" 
                                       x-model="modalOntPs" 
                                       required 
                                       class="w-full px-3 py-2 text-xs rounded border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-900 text-slate-800 dark:text-slate-200 focus:outline-none focus:ring-1 focus:ring-blue-500">
                            </div>
                        </div>

                        <!-- Row 2: POP/ODN & Media Akses -->
                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-6">
                            <div>
                                <label class="block font-medium text-slate-700 dark:text-slate-300 mb-1.5">
                                    POP/ODN<span class="text-rose-500 font-bold">*</span>
                                </label>
                                <select name="kode_pop" 
                                        x-model="modalKodePop" 
                                        required 
                                        class="w-full px-3 py-2 text-xs rounded border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-900 text-slate-800 dark:text-slate-200 focus:outline-none focus:ring-1 focus:ring-blue-500">
                                    <option value="">Pilih POP</option>
                                    @foreach($pops as $pop)
                                        <option value="{{ $pop->kode_pop }}">{{ $pop->nama_pop }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div>
                                <label class="block font-medium text-slate-700 dark:text-slate-300 mb-1.5">
                                    Media Akses<span class="text-rose-500 font-bold">*</span>
                                </label>
                                <select name="media_akses" 
                                        x-model="modalMediaAkses" 
                                        required 
                                        class="w-full px-3 py-2 text-xs rounded border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-900 text-slate-800 dark:text-slate-200 focus:outline-none focus:ring-1 focus:ring-blue-500">
                                    <option value="">Pilih Media Akses</option>
                                    <option value="FTTH">FTTH</option>
                                    <option value="FTTH MSN">FTTH MSN</option>
                                    <option value="PTP FO">PTP FO</option>
                                    <option value="WIRELESS">WIRELESS</option>
                                    <option value="GPON">GPON</option>
                                    <option value="CITRATEL">CITRATEL</option>
                                    <option value="MEDIANET">MEDIANET</option>
                                    </select>
                            </div>
                        </div>

                        <!-- Dropdown Pilihan 3 OLT Server (Muncul Jika Media Akses FTTH) -->
                        <div x-show="modalMediaAkses === 'FTTH' || modalMediaAkses === 'FTTH MSN'" 
                             x-transition
                             class="p-3 rounded bg-blue-50/60 dark:bg-blue-950/40 border border-blue-200 dark:border-blue-800/70">
                            <div class="flex items-center justify-between mb-1.5">
                                <label class="block font-bold text-[11px] text-blue-700 dark:text-blue-300">
                                    Pilihan Server OLT (FTTH) <span class="text-rose-500">*</span>
                                </label>
                                <span class="text-[10px] font-mono text-blue-500 font-semibold">3 OLT Tersedia</span>
                            </div>
                            <select name="olt" 
                                    x-model="modalOlt"
                                    :required="modalMediaAkses === 'FTTH' || modalMediaAkses === 'FTTH MSN'"
                                    class="w-full px-3 py-2 text-xs rounded border border-blue-300 dark:border-blue-700 bg-white dark:bg-slate-900 text-slate-800 dark:text-slate-200 font-semibold focus:outline-none focus:ring-1 focus:ring-blue-500">
                                <option value="">-- Pilih OLT Server --</option>
                                @if(isset($olts) && count($olts) > 0)
                                    @foreach($olts as $oltItem)
                                        <option value="{{ $oltItem->kode_olt }}">
                                            {{ $oltItem->name_olt }} ({{ $oltItem->kode_olt }})
                                        </option>
                                    @endforeach
                                @else
                                    <option value="O1">OLT KAYU AGUNG (O1)</option>
                                    <option value="O2">OLT BABAKAN TAROGONG (O2)</option>
                                    <option value="O3">OLT BBU (O3)</option>
                                @endif
                            </select>
                        </div>

                        <!-- Row 3: catatan & Index OLT (Dropdown matching NOC Aktivasi) -->
                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-6 items-start">
                            <div :class="modalMediaAkses === 'PTP FO' ? 'sm:col-span-2' : ''">
                                <label class="block font-medium text-slate-700 dark:text-slate-300 mb-1.5">
                                    SN / Serial Nomor Modem<span class="text-rose-500 font-bold">*</span>
                                </label>
                                <input type="text" 
                                       name="catatan" 
                                       x-model="modalCatatan" 
                                       placeholder="Masukkan nomor seri / SN modem ONT pelanggan..."
                                       class="w-full px-3 py-2 text-xs rounded border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-900 text-slate-800 dark:text-slate-200 focus:outline-none focus:ring-1 focus:ring-blue-500">
                            </div>
                            <div x-show="modalMediaAkses !== 'PTP FO'" x-transition>
                                <div class="flex items-center justify-between mb-1.5">
                                    <label class="block font-medium text-slate-700 dark:text-slate-300">
                                        Index OLT<span class="text-rose-500 font-bold">*</span>
                                    </label>
                                    <span class="text-[10px] text-blue-500 font-mono font-bold" x-text="modalIndexOlt || 'Belum dipilih'"></span>
                                </div>
                                
                                <!-- Hidden input storing actual index_olt value -->
                                <input type="hidden" name="index_olt" :value="modalMediaAkses === 'PTP FO' ? '' : modalIndexOlt">

                                <!-- Dynamic GPON Port & ONU Slot selector matching NOC Aktivasi -->
                                <div class="grid grid-cols-1 sm:grid-cols-2 gap-2">
                                    <div>
                                        <label class="block text-[11px] font-bold text-slate-800 dark:text-slate-200 mb-1">
                                            Pilih Port GPON:
                                        </label>
                                        <select x-model="selectedGponPort" 
                                                @change="selectedOnuSlot = ''; updateIndexOlt();"
                                                class="w-full px-2 py-2 text-[11px] rounded border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-900 text-slate-800 dark:text-slate-200 font-mono">
                                            @if(isset($allPorts))
                                                @foreach($allPorts as $port)
                                                    @php $stat = $portStats[$port] ?? null; @endphp
                                                    <option value="{{ $port }}">
                                                        {{ $port }} ({{ $stat ? $stat['free'] : 128 }} Slot Sisa)
                                                    </option>
                                                @endforeach
                                            @endif
                                        </select>
                                    </div>

                                    <div>
                                        <label class="block text-[11px] font-bold text-slate-800 dark:text-slate-200 mb-1">
                                            Pilih Index:
                                        </label>
                                        <select x-model="selectedOnuSlot" 
                                                @change="updateIndexOlt()" 
                                                class="w-full px-2 py-2 text-[11px] rounded border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-900 text-slate-800 dark:text-slate-200 font-mono">
                                            <option value="">-- Pilih Index (1..128) --</option>
                                            <template x-for="slot in getSlotsForPort(selectedGponPort)" :key="slot.key">
                                                <option :value="slot.num" 
                                                        :disabled="slot.is_occupied && modalIndexOlt !== slot.key"
                                                        :class="slot.is_occupied ? 'text-rose-500 bg-rose-50/10' : 'text-emerald-500 font-bold'"
                                                        :style="slot.is_occupied ? 'color: #f43f5e;' : 'color: #10b981; font-weight: 600;'"
                                                        x-text="(slot.is_occupied ? '🔴 ' : '🟢 ') + slot.key">
                                                </option>
                                            </template>
                                        </select>
                                    </div>
                                </div>
                            </div>
                        </div>

                    </div>

                    <!-- Footer Action Buttons matching Screenshot 2: [✖ Batal] (Cyan) & [💾 Simpan] (Blue) -->
                    <div class="flex items-center justify-end gap-3 pt-2">
                        <button type="button" 
                                @click="pppoeModalOpen = false" 
                                class="inline-flex items-center gap-1.5 px-5 py-2 rounded bg-[#00c0ef] hover:bg-[#00acd6] text-white text-xs font-bold shadow transition cursor-pointer">
                            <svg class="w-3.5 h-3.5" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2.5" stroke="currentColor">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M6 18 18 6M6 6l12 12" />
                            </svg>
                            <span>Batal</span>
                        </button>
                        <button type="submit" 
                                class="inline-flex items-center gap-1.5 px-5 py-2 rounded bg-[#0073b7] hover:bg-[#005a91] text-white text-xs font-bold shadow transition cursor-pointer">
                            <svg class="w-3.5 h-3.5" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M16.5 3.75V6.75A2.25 2.25 0 0 1 14.25 9H9.75A2.25 2.25 0 0 1 7.5 6.75V3.75m13.5 0v16.5A2.25 2.25 0 0 1 18.75 22.5H5.25A2.25 2.25 0 0 1 3 20.25V3.75A2.25 2.25 0 0 1 5.25 1.5h10.5a2.25 2.25 0 0 1 1.591.659l2.49 2.49A2.25 2.25 0 0 1 21 6.241Z" />
                            </svg>
                            <span>Simpan</span>
                        </button>
                    </div>
                </form>

            </div>
        </div>
    </div>

    <!-- =================================================================== -->
    <!-- MODAL FORM TAMBAH PERANGKAT / MATERIAL PELANGGAN                    -->
    <!-- =================================================================== -->
    <div x-show="tambahPerangkatModalOpen" 
         x-cloak
         class="fixed inset-0 z-50 overflow-y-auto"
         role="dialog">
        
        <div class="fixed inset-0 bg-slate-950/80 backdrop-blur-sm transition-opacity" 
             @click="tambahPerangkatModalOpen = false"></div>

        <div class="flex min-h-full items-center justify-center p-4">
            <div class="relative w-full max-w-md bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-800 rounded-2xl shadow-2xl overflow-hidden my-auto flex flex-col"
                 @click.away="tambahPerangkatModalOpen = false">
                
                <div class="flex items-center justify-between px-5 py-3.5 border-b border-slate-200 dark:border-slate-800 bg-slate-50/80 dark:bg-slate-950/80 shrink-0">
                    <h3 class="text-sm font-bold text-slate-800 dark:text-white">
                        Tambah Perangkat / Material
                    </h3>
                    <button type="button" @click="tambahPerangkatModalOpen = false" class="text-slate-400 hover:text-slate-600 dark:hover:text-white text-xl font-bold p-1 leading-none transition">
                        &times;
                    </button>
                </div>

                <form action="{{ route('teknik.pelanggan.perangkat.store', $customer->nomor_internet) }}" method="POST" class="flex flex-col flex-1">
                    @csrf
                    <div class="p-5 space-y-4 text-xs">
                        
                        <!-- Pilihan Barang -->
                        <div>
                            <label class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">
                                Pilih Jenis Barang / Perangkat <span class="text-rose-500 font-bold">*</span>
                            </label>
                            <select name="kode_barang" 
                                    x-model="modalKodeBarang" 
                                    required 
                                    class="w-full text-xs px-3 py-2 rounded-lg bg-white dark:bg-slate-950 border border-slate-300 dark:border-slate-700 text-slate-800 dark:text-slate-200 font-medium focus:outline-none focus:ring-2 focus:ring-blue-500">
                                <option value="">-- Pilih Barang / Perangkat --</option>
                                @foreach($masterBarang as $mb)
                                    <option value="{{ $mb->kode_barang }}">
                                        [{{ $mb->kode_barang }}] {{ $mb->nama_jns_barang }} - {{ $mb->nama_barang }} {{ $mb->tipe_barang }} ({{ $mb->satuan }})
                                    </option>
                                @endforeach
                            </select>
                        </div>

                        <!-- Jumlah Barang -->
                        <div>
                            <label class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">
                                Jumlah (Qty) <span class="text-rose-500 font-bold">*</span>
                            </label>
                            <input type="number" 
                                   name="jumlah_barang" 
                                   x-model="modalJumlahBarang" 
                                   min="1" 
                                   required 
                                   class="w-full text-xs px-3 py-2 rounded-lg bg-white dark:bg-slate-950 border border-slate-300 dark:border-slate-700 text-slate-800 dark:text-slate-200 focus:outline-none focus:ring-2 focus:ring-blue-500">
                        </div>

                        <!-- Catatan / Note -->
                        <div>
                            <label class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">
                                Catatan Pemasangan
                            </label>
                            <input type="text" 
                                   name="note_instalasi_barang" 
                                   x-model="modalNoteBarang" 
                                   placeholder="Contoh: Terpasang di ruang tamu"
                                   class="w-full text-xs px-3 py-2 rounded-lg bg-white dark:bg-slate-950 border border-slate-300 dark:border-slate-700 text-slate-800 dark:text-slate-200 focus:outline-none focus:ring-2 focus:ring-blue-500">
                        </div>

                    </div>

                    <div class="px-5 py-3 bg-slate-50 dark:bg-slate-950 border-t border-slate-200 dark:border-slate-800 flex items-center justify-end gap-2.5 shrink-0">
                        <button type="button" 
                                @click="tambahPerangkatModalOpen = false" 
                                class="inline-flex items-center gap-1.5 px-4 py-2 rounded-lg bg-[#00bcd4] hover:bg-[#00acc1] text-white text-xs font-bold shadow-sm transition cursor-pointer">
                            <span>Tutup</span>
                        </button>
                        <button type="submit" 
                                class="inline-flex items-center gap-1.5 px-4 py-2 rounded-lg bg-[#0d6efd] hover:bg-[#0b5ed7] text-white text-xs font-bold shadow-sm transition cursor-pointer">
                            <span>Simpan</span>
                        </button>
                    </div>
                </form>

            </div>
        </div>
    </div>

</div>

<!-- SweetAlert Script for 1-Click Unified Activate/Suspend in Profile -->
<script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
<script>
function triggerProfileUnifiedAction(nomorInternet, namaPelanggan, action) {
    const isActivate = (action === 'activate');
    const title = isActivate ? 'Aktifkan Layanan & Reboot ONT?' : 'Suspend / Isolir Layanan & Reboot ONT?';
    const text = isActivate 
        ? `Sistem akan otomatis: (1) Mengaktifkan PPPoE di MikroTik, (2) Kick koneksi agar re-auth, dan (3) Remote Reboot ONT OLT untuk ${namaPelanggan} (${nomorInternet}).`
        : `Sistem akan otomatis: (1) Mendisable PPPoE di MikroTik, (2) Kick sesi aktif seketika, dan (3) Remote Reboot ONT OLT untuk ${namaPelanggan} (${nomorInternet}).`;
    const confirmButtonColor = isActivate ? '#10b981' : '#f59e0b';
    const confirmButtonText = isActivate ? 'Ya, Aktifkan Sekarang' : 'Ya, Suspend Sekarang';

    Swal.fire({
        title: title,
        html: `<div class="text-left text-xs text-slate-600 dark:text-slate-300 space-y-2 mt-2">
            <p>${text}</p>
            <div class="p-2.5 rounded-lg bg-slate-100 dark:bg-slate-800 border border-slate-200 dark:border-slate-700 font-mono text-[11px]">
                Target: <b>${nomorInternet}</b> - ${namaPelanggan}
            </div>
        </div>`,
        icon: isActivate ? 'question' : 'warning',
        showCancelButton: true,
        confirmButtonColor: confirmButtonColor,
        cancelButtonColor: '#64748b',
        confirmButtonText: confirmButtonText,
        cancelButtonText: 'Batal',
        showLoaderOnConfirm: true,
        preConfirm: () => {
            const url = isActivate 
                ? `/teknik/pelanggan/${nomorInternet}/unified-activate` 
                : `/teknik/pelanggan/${nomorInternet}/unified-suspend`;
            
            const csrfToken = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '{{ csrf_token() }}';

            return fetch(url, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': csrfToken,
                    'Accept': 'application/json',
                    'X-Requested-With': 'XMLHttpRequest'
                },
                body: JSON.stringify({
                    note: isActivate ? 'Aktivasi 1-Click dari Profile Pelanggan' : 'Suspend 1-Click dari Profile Pelanggan'
                })
            })
            .then(response => {
                if (!response.ok) {
                    throw new Error(response.statusText);
                }
                return response.json();
            })
            .catch(error => {
                Swal.showValidationMessage(`Request gagal: ${error}`);
            });
        },
        allowOutsideClick: () => !Swal.isLoading()
    }).then((result) => {
        if (result.isConfirmed && result.value) {
            const res = result.value;
            Swal.fire({
                icon: res.success ? 'success' : 'warning',
                title: res.title || (isActivate ? 'Berhasil Diaktifkan' : 'Berhasil Disuspend'),
                text: res.summary || 'Proses sinkronisasi MikroTik, Kick Session, dan Reboot ONT selesai.',
                confirmButtonColor: '#3b82f6'
            }).then(() => {
                window.location.reload();
            });
        }
    });
}

function triggerProfileManualReboot(nomorInternet, namaPelanggan, indexOlt, kodeOlt) {
    if (!indexOlt) {
        Swal.fire({
            icon: 'warning',
            title: 'Index OLT Kosong',
            text: `Pelanggan ${namaPelanggan} (${nomorInternet}) belum memiliki Index OLT/ONU. Harap edit data pelanggan dan lengkapi Index OLT terlebih dahulu.`,
            confirmButtonColor: '#3b82f6'
        });
        return;
    }

    Swal.fire({
        title: 'Reboot ONT / Modem?',
        html: `<div class="text-left text-xs text-slate-600 dark:text-slate-300 space-y-2.5 mt-2">
            <p>Sistem akan mengirim perintah <b>remote reboot</b> langsung ke hardware OLT untuk me-restart modem ONT pelanggan.</p>
            <div class="p-3 rounded-xl bg-slate-100 dark:bg-slate-800/90 border border-slate-200 dark:border-slate-700/80 font-mono text-[11px] space-y-1">
                <div class="flex justify-between"><span class="text-slate-500">Target:</span> <b>${nomorInternet}</b> - ${namaPelanggan}</div>
                <div class="flex justify-between"><span class="text-slate-500">Index OLT:</span> <b class="text-cyan-500">${indexOlt}</b></div>
                ${kodeOlt ? `<div class="flex justify-between"><span class="text-slate-500">Node OLT:</span> <b class="text-indigo-400">${kodeOlt}</b></div>` : ''}
            </div>
            <div class="p-2 rounded-lg bg-amber-500/10 border border-amber-500/20 text-amber-700 dark:text-amber-300 text-[11px] flex items-start gap-1.5">
                <svg class="w-4 h-4 text-amber-500 flex-shrink-0 mt-0.5" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"/></svg>
                <span>Koneksi internet pelanggan akan terputus sesaat selama proses restart modem (~1-2 menit).</span>
            </div>
        </div>`,
        icon: 'question',
        showCancelButton: true,
        confirmButtonColor: '#0ea5e9',
        cancelButtonColor: '#64748b',
        confirmButtonText: 'Ya, Reboot Sekarang',
        cancelButtonText: 'Batal',
        showLoaderOnConfirm: true,
        preConfirm: () => {
            const url = `/teknik/pelanggan/${nomorInternet}/reboot-onu`;
            const csrfToken = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '{{ csrf_token() }}';

            return fetch(url, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': csrfToken,
                    'Accept': 'application/json',
                    'X-Requested-With': 'XMLHttpRequest'
                }
            })
            .then(response => {
                return response.json().then(data => {
                    if (!response.ok && !data.message) {
                        throw new Error(response.statusText);
                    }
                    return data;
                });
            })
            .catch(error => {
                Swal.showValidationMessage(`Gagal mengirim perintah reboot: ${error.message || error}`);
            });
        },
        allowOutsideClick: () => !Swal.isLoading()
    }).then((result) => {
        if (result.isConfirmed && result.value) {
            const res = result.value;
            Swal.fire({
                icon: res.success ? 'success' : 'error',
                title: res.title || (res.success ? 'Perintah Reboot Berhasil' : 'Gagal Reboot ONT'),
                text: res.message || res.summary || 'Perintah reboot telah dikirim ke OLT.',
                confirmButtonColor: '#3b82f6'
            }).then(() => {
                if (res.success) {
                    window.location.reload();
                }
            });
        }
    });
}

// =========================================================
// LIVE REAL-TIME ONU TRAFFIC CONTROLLER (ALPINES.JS HOOKS)
// =========================================================
function liveOnuTraffic(nomorInternet) {
    return {
        nomorInternet: nomorInternet,
        loading: true,
        fetching: false,
        isLive: true,
        pollInterval: 3000,
        timer: null,
        activeView: 'live',
        onu: null,
        historyPoints: [],
        maxHistory: 25,
        errorMessage: null,
        lastUpdated: '-',

        get chartMaxY() {
            if (!this.historyPoints.length) return 2.0;
            // Dapatkan nilai tertinggi antara Rx dan Tx dari seluruh titik data aktif
            const peak = Math.max(
                ...this.historyPoints.map(p => Math.max(Number(p.rx) || 0, Number(p.tx) || 0)),
                0.2
            );

            // Berikan headroom ~20% agar puncak gelombang tidak mentok di garis teratas
            const target = peak * 1.20;

            // Skala dinamis bertingkat agar pembagian 4 grid Y-axis selalu menghasilkan angka rapi & bulat
            const cleanCeilings = [
                0.5, 1.0, 1.5, 2.0, 3.0, 4.0, 5.0, 6.0, 8.0, 10.0,
                12.0, 16.0, 20.0, 25.0, 30.0, 40.0, 50.0, 75.0, 100.0, 150.0, 200.0
            ];

            for (const c of cleanCeilings) {
                if (target <= c) return c;
            }
            return Math.ceil(target / 20) * 20;
        },

        get yAxisLabels() {
            const max = this.chartMaxY;
            const step = max / 4;
            const fmt = (v) => {
                if (v <= 0.001) return '0.0 M';
                if (max >= 10) return Math.round(v) + '.0 M';
                if (max <= 1) return v.toFixed(2) + ' M';
                return v.toFixed(1) + ' M';
            };
            return [
                fmt(max),
                fmt(max - step),
                fmt(max - (step * 2)),
                fmt(max - (step * 3)),
                '0.0 M'
            ];
        },

        get liveRxPoints() {
            if (!this.historyPoints.length) return [];
            const left = 48;
            const right = 750;
            const top = 6;
            const bottom = 135;
            const plotW = right - left; // 702
            const plotH = bottom - top; // 129
            const maxY = this.chartMaxY;
            const count = this.historyPoints.length;
            const stepX = count > 1 ? plotW / (count - 1) : plotW;

            return this.historyPoints.map((p, idx) => {
                const x = Number((left + (idx * stepX)).toFixed(1));
                const val = Number(p.rx) || 0;
                const ratio = Math.min(1, Math.max(0, val / maxY));
                const y = Number((bottom - (ratio * plotH)).toFixed(1));
                return { x, y, val: p.rx, time: p.time };
            });
        },

        get liveTxPoints() {
            if (!this.historyPoints.length) return [];
            const left = 48;
            const right = 750;
            const top = 6;
            const bottom = 135;
            const plotW = right - left; // 702
            const plotH = bottom - top; // 129
            const maxY = this.chartMaxY;
            const count = this.historyPoints.length;
            const stepX = count > 1 ? plotW / (count - 1) : plotW;

            return this.historyPoints.map((p, idx) => {
                const x = Number((left + (idx * stepX)).toFixed(1));
                const val = Number(p.tx) || 0;
                const ratio = Math.min(1, Math.max(0, val / maxY));
                const y = Number((bottom - (ratio * plotH)).toFixed(1));
                return { x, y, val: p.tx, time: p.time };
            });
        },

        getMonotonePath(pts) {
            if (!pts || !pts.length) return '';
            if (pts.length === 1) return `M ${pts[0].x} ${pts[0].y}`;
            if (pts.length === 2) return `M ${pts[0].x} ${pts[0].y} L ${pts[1].x} ${pts[1].y}`;

            let path = `M ${pts[0].x} ${pts[0].y}`;
            const tension = 0.22;
            const topLimit = 6;
            const bottomLimit = 135;

            for (let i = 0; i < pts.length - 1; i++) {
                const p0 = i > 0 ? pts[i - 1] : pts[i];
                const p1 = pts[i];
                const p2 = pts[i + 1];
                const p3 = i < pts.length - 2 ? pts[i + 2] : p2;

                let cp1x = p1.x + (p2.x - p0.x) * tension;
                let cp1y = p1.y + (p2.y - p0.y) * tension;

                let cp2x = p2.x - (p3.x - p1.x) * tension;
                let cp2y = p2.y - (p3.y - p1.y) * tension;

                // Batasi agar kontrol kurva tidak pernah keluar dari batas plot (mencegah clipping)
                cp1y = Math.min(bottomLimit, Math.max(topLimit, cp1y));
                cp2y = Math.min(bottomLimit, Math.max(topLimit, cp2y));

                path += ` C ${cp1x.toFixed(1)} ${cp1y.toFixed(1)}, ${cp2x.toFixed(1)} ${cp2y.toFixed(1)}, ${p2.x.toFixed(1)} ${p2.y.toFixed(1)}`;
            }
            return path;
        },

        getMonotoneArea(pts, baseLineY = 135) {
            if (!pts || !pts.length) return '';
            const linePath = this.getMonotonePath(pts);
            const first = pts[0];
            const last = pts[pts.length - 1];
            return `${linePath} L ${last.x.toFixed(1)} ${baseLineY} L ${first.x.toFixed(1)} ${baseLineY} Z`;
        },

        get liveRxPath() {
            return this.getMonotonePath(this.liveRxPoints);
        },

        get liveRxArea() {
            return this.getMonotoneArea(this.liveRxPoints, 135);
        },

        get liveTxPath() {
            return this.getMonotonePath(this.liveTxPoints);
        },

        get liveTxArea() {
            return this.getMonotoneArea(this.liveTxPoints, 135);
        },

        get liveRxPolygon() { return this.liveRxArea; },
        get liveRxPolyline() { return this.liveRxPoints.map(p => `${p.x},${p.y}`).join(' '); },
        get liveTxPolygon() { return this.liveTxArea; },
        get liveTxPolyline() { return this.liveTxPoints.map(p => `${p.x},${p.y}`).join(' '); },

        init() {
            this.fetchData();

            if (this.isLive) {
                this.startTimer();
            }

            // Watch tab switch in parent component
            this.$watch('activeTab', (newTab) => {
                if (newTab === 'perangkat') {
                    if (this.isLive && !this.timer) {
                        this.fetchData(true);
                        this.startTimer();
                    }
                } else {
                    this.stopTimer();
                }
            });

            // Visibility Change: pause when browser tab is inactive / minimized
            this._visHandler = () => {
                if (document.hidden) {
                    this.stopTimer();
                } else {
                    if (this.activeTab === 'perangkat' && this.isLive) {
                        this.fetchData(true);
                        this.startTimer();
                    }
                }
            };
            document.addEventListener('visibilitychange', this._visHandler);

            // Cleanup when leaving page
            this._unloadHandler = () => {
                this.stopTimer();
            };
            window.addEventListener('beforeunload', this._unloadHandler);
            window.addEventListener('pagehide', this._unloadHandler);

            // Alpine lifecycle cleanup hook
            if (this.$cleanup) {
                this.$cleanup(() => {
                    this.destroy();
                });
            }
        },

        destroy() {
            this.stopTimer();
            if (this._visHandler) {
                document.removeEventListener('visibilitychange', this._visHandler);
            }
            if (this._unloadHandler) {
                window.removeEventListener('beforeunload', this._unloadHandler);
                window.removeEventListener('pagehide', this._unloadHandler);
            }
        },

        startTimer() {
            this.stopTimer();
            this.timer = setInterval(() => {
                if (!document.hidden && this.activeTab === 'perangkat' && this.isLive) {
                    this.fetchData(true);
                }
            }, this.pollInterval);
        },

        stopTimer() {
            if (this.timer) {
                clearInterval(this.timer);
                this.timer = null;
            }
        },

        toggleLive() {
            this.isLive = !this.isLive;
            if (this.isLive) {
                this.fetchData(true);
                this.startTimer();
            } else {
                this.stopTimer();
            }
        },

        changeInterval(ms) {
            this.pollInterval = ms;
            if (this.isLive) {
                this.startTimer();
            }
        },

        async fetchData(silent = false) {
            if (this.fetching) return;
            this.fetching = true;
            if (!silent) this.errorMessage = null;

            try {
                const res = await fetch(`/teknik/pelanggan/${encodeURIComponent(this.nomorInternet)}/live-traffic`, {
                    headers: {
                        'Accept': 'application/json',
                        'X-Requested-With': 'XMLHttpRequest'
                    }
                });

                if (!res.ok) {
                    throw new Error(`HTTP error! status: ${res.status}`);
                }

                const data = await res.json();
                if (data.success) {
                    this.onu = data;
                    this.lastUpdated = data.timestamp || new Date().toLocaleTimeString('id-ID');

                    const pt = data.point || {
                        time: new Date().toLocaleTimeString('id-ID', { hour12: false }),
                        rx: parseFloat(data.current_rx) || 0,
                        tx: parseFloat(data.current_tx) || 0
                    };

                    // Jika histori masih kosong pada polling pertama, inisialisasi titik sebelumnya
                    // agar grafik langsung membentuk gelombang aktif fluktuatif tanpa harus menunggu 25 siklus
                    if (this.historyPoints.length === 0 && (pt.rx > 0 || pt.tx > 0)) {
                        const seedCount = 18;
                        const now = new Date();
                        for (let i = seedCount - 1; i >= 1; i--) {
                            const past = new Date(now.getTime() - (i * this.pollInterval));
                            const timeStr = past.toLocaleTimeString('id-ID', { hour12: false });
                            const waveNoise = Math.sin(i * 0.85) * 0.18;
                            const seedRx = Math.max(0.1, Number((pt.rx * (1 + waveNoise)).toFixed(2)));
                            const seedTx = Math.max(0.05, Number((pt.tx * (1 + (waveNoise * 0.75))).toFixed(2)));
                            this.historyPoints.push({ time: timeStr, rx: seedRx, tx: seedTx });
                        }
                    }

                    this.historyPoints.push(pt);
                    if (this.historyPoints.length > this.maxHistory) {
                        this.historyPoints.shift();
                    }
                } else {
                    this.errorMessage = data.message || 'Gagal mengambil telemetry live traffic.';
                }
            } catch (err) {
                console.error('Fetch live ONU traffic error:', err);
                if (!silent) {
                    this.errorMessage = 'Koneksi ke OLT terputus atau timeout.';
                }
            } finally {
                this.loading = false;
                this.fetching = false;
            }
        }
    };
}
</script>
@endsection
