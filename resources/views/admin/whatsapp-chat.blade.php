@extends('layouts.app')

@section('title', 'Live Chat WhatsApp Business - IMS')
@section('page_title', 'Live Chat WhatsApp Business')

@section('content')
<style>
    .wa-chat-bg {
        background-color: #efeae2;
        background-image: radial-gradient(rgba(17, 27, 33, 0.06) 1px, transparent 1px);
        background-size: 20px 20px;
    }
    .dark .wa-chat-bg {
        background-color: #0b141a;
        background-image: radial-gradient(rgba(255, 255, 255, 0.04) 1px, transparent 1px);
        background-size: 20px 20px;
    }
</style>

<div x-data="waChatApp()" x-init="init()" class="space-y-3">

    @if(!$tableReady)
    <div class="rounded-xl border border-amber-300 bg-amber-50 dark:bg-amber-950/40 dark:border-amber-700/60 p-3.5 text-xs text-amber-800 dark:text-amber-300">
        Tabel <code class="font-mono font-bold">tb_wa_messages</code> belum ada di database. Jalankan <code class="font-mono font-bold">php artisan migrate</code> terlebih dahulu.
    </div>
    @endif

    @if(!$isConfigured)
    <div class="rounded-xl border border-rose-300 bg-rose-50 dark:bg-rose-950/40 dark:border-rose-700/60 p-3.5 text-xs text-rose-800 dark:text-rose-300">
        Kredensial Meta WhatsApp Cloud API (<code class="font-mono font-bold">META_WA_TOKEN</code> / <code class="font-mono font-bold">META_WA_PHONE_NUMBER_ID</code>) belum dikonfigurasi di <code class="font-mono">.env</code>.
    </div>
    @endif

    <!-- WhatsApp Web 2-Pane Container -->
    <div class="bg-white dark:bg-[#111b21] rounded-2xl border border-slate-200/90 dark:border-slate-800 shadow-sm overflow-hidden grid grid-cols-1 lg:grid-cols-12 h-[calc(100vh-148px)] min-h-[560px]">

        <!-- Left Pane: Chat List -->
        <div :class="activeConv ? 'hidden lg:flex' : 'flex'"
             class="lg:col-span-4 border-r border-slate-200/80 dark:border-slate-800 flex-col h-full min-h-0 bg-white dark:bg-[#111b21]">

            <!-- Left Header -->
            <div class="px-4 py-3 bg-[#f0f2f5] dark:bg-[#202c33] border-b border-slate-200/70 dark:border-slate-800 flex items-center justify-between">
                <div class="flex items-center gap-2.5">
                    <div class="w-9 h-9 rounded-full bg-[#00a884] text-white flex items-center justify-center shadow-xs">
                        <svg class="w-5 h-5" viewBox="0 0 24 24" fill="currentColor">
                            <path d="M12.031 2c-5.516 0-9.969 4.453-9.969 9.969 0 1.766.469 3.484 1.344 5l-1.406 5.156 5.281-1.375c1.469.797 3.109 1.219 4.75 1.219 5.516 0 9.969-4.453 9.969-9.969S17.547 2 12.031 2Zm5.813 14.125c-.25.703-1.438 1.344-2 1.422-.516.078-1.172.109-1.891-.125-.438-.141-.984-.328-1.688-.641-2.969-1.281-4.906-4.281-5.047-4.469-.141-.188-1.203-1.609-1.203-3.063 0-1.453.766-2.172 1.031-2.469.266-.297.594-.375.797-.375.203 0 .391 0 .563.016.188 0 .438-.078.688.531.25.609.859 2.109.938 2.266.078.156.125.344.016.547-.109.203-.156.328-.313.5-.156.172-.328.391-.469.516-.156.141-.313.297-.141.594.172.297.781 1.297 1.672 2.094 1.156 1.031 2.125 1.359 2.422 1.5.297.141.469.125.641-.078.172-.203.75-.875.953-1.172.203-.297.406-.25.672-.141.266.109 1.719.813 2.016.953.297.141.484.219.563.344.078.125.078.734-.172 1.438Z"/>
                        </svg>
                    </div>
                    <div>
                        <h2 class="text-sm font-bold text-slate-800 dark:text-slate-100 leading-tight">WhatsApp Business</h2>
                        <div class="flex items-center gap-1.5 text-[10px] text-emerald-600 dark:text-emerald-400 font-medium">
                            <span class="w-1.5 h-1.5 rounded-full bg-emerald-500 animate-pulse"></span>
                            <span>Terhubung • <span class="font-mono" x-text="conversations.length"></span> chat</span>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Search & Filter Pills -->
            <div class="px-3 py-2.5 border-b border-slate-100 dark:border-slate-800/80 space-y-2">
                <div class="relative">
                    <input type="text"
                           x-model.debounce.300ms="searchQuery"
                           @input="fetchConversations()"
                           placeholder="Cari nama, nomor WA, atau ID pelanggan..."
                           class="w-full pl-9 pr-3 py-1.5 text-xs rounded-lg bg-[#f0f2f5] dark:bg-[#202c33] text-slate-700 dark:text-slate-200 placeholder-slate-400 border-0 focus:outline-none focus:ring-2 focus:ring-[#00a884]/40">
                    <svg class="w-4 h-4 text-slate-400 absolute left-2.5 top-2" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" d="m21 21-5.197-5.197m0 0A7.5 7.5 0 1 0 5.196 5.196a7.5 7.5 0 0 0 10.607 10.607Z" />
                    </svg>
                </div>
                <div class="flex items-center gap-1.5">
                    <button type="button" @click="filterMode = 'all'"
                            :class="filterMode === 'all' ? 'bg-[#e7fce3] text-[#008069] dark:bg-[#00a884]/20 dark:text-[#00a884]' : 'bg-[#f0f2f5] text-slate-600 dark:bg-[#202c33] dark:text-slate-400 hover:bg-slate-200/70'"
                            class="px-2.5 py-1 rounded-full text-[11px] font-semibold transition cursor-pointer">
                        Semua
                    </button>
                    <button type="button" @click="filterMode = 'unread'"
                            :class="filterMode === 'unread' ? 'bg-[#e7fce3] text-[#008069] dark:bg-[#00a884]/20 dark:text-[#00a884]' : 'bg-[#f0f2f5] text-slate-600 dark:bg-[#202c33] dark:text-slate-400 hover:bg-slate-200/70'"
                            class="px-2.5 py-1 rounded-full text-[11px] font-semibold transition cursor-pointer inline-flex items-center gap-1">
                        <span>Belum Dibaca</span>
                        <span x-show="totalUnread > 0" class="px-1.5 rounded-full bg-[#00a884] text-white text-[9px] font-bold" x-text="totalUnread"></span>
                    </button>
                </div>
            </div>

            <!-- Conversations List -->
            <div class="flex-1 overflow-y-auto divide-y divide-slate-100/80 dark:divide-slate-800/60">
                <template x-if="filteredConversations.length === 0">
                    <div class="p-8 text-center text-xs text-slate-400 dark:text-slate-500">
                        <span x-text="filterMode === 'unread' ? 'Tidak ada pesan belum dibaca.' : 'Belum ada percakapan masuk.'"></span>
                    </div>
                </template>

                <template x-for="conv in filteredConversations" :key="conv.wa_number">
                    <button type="button"
                            @click="selectConversation(conv)"
                            :class="activeConv && activeConv.wa_number === conv.wa_number ? 'bg-[#f0f2f5] dark:bg-[#2a3942]' : 'hover:bg-[#f5f6f6] dark:hover:bg-[#202c33]/70'"
                            class="w-full text-left px-3.5 py-3 transition flex items-center gap-3 cursor-pointer">
                        <!-- Avatar -->
                        <div class="w-11 h-11 rounded-full bg-gradient-to-br from-[#00a884] to-[#008069] text-white font-bold text-xs flex items-center justify-center shrink-0 uppercase shadow-2xs">
                            <template x-if="conv.display_name && !conv.display_name.startsWith('+')">
                                <span x-text="conv.display_name.substring(0, 2)"></span>
                            </template>
                            <template x-if="!conv.display_name || conv.display_name.startsWith('+')">
                                <svg class="w-5 h-5 text-white/95" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.8" stroke="currentColor">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M15.75 6a3.75 3.75 0 1 1-7.5 0 3.75 3.75 0 0 1 7.5 0ZM4.501 20.118a7.5 7.5 0 0 1 14.998 0A17.933 17.933 0 0 1 12 21.75c-2.676 0-5.216-.584-7.499-1.632Z" />
                                </svg>
                            </template>
                        </div>

                        <!-- Info -->
                        <div class="min-w-0 flex-1">
                            <div class="flex items-center justify-between gap-2">
                                <span class="text-[13px] font-semibold text-slate-900 dark:text-slate-100 truncate" x-text="conv.display_name"></span>
                                <span class="text-[10px] font-mono shrink-0"
                                      :class="conv.unread_count > 0 ? 'text-[#00a884] font-bold' : 'text-slate-400'"
                                      x-text="conv.last_message_at"></span>
                            </div>

                            <template x-if="conv.nomor_internet || (conv.display_name && !conv.display_name.startsWith('+'))">
                                <div class="flex items-center gap-1.5 mt-0.5">
                                    <span class="text-[10px] font-mono text-slate-400" x-text="'+' + conv.wa_number"></span>
                                    <template x-if="conv.nomor_internet">
                                        <span class="px-1.5 rounded bg-cyan-50 dark:bg-cyan-500/15 text-cyan-700 dark:text-cyan-300 text-[9px] font-mono font-semibold" x-text="'#' + conv.nomor_internet"></span>
                                    </template>
                                </div>
                            </template>

                            <div class="flex items-center justify-between gap-2 mt-1">
                                <p class="text-xs text-slate-500 dark:text-slate-400 truncate flex items-center gap-1">
                                    <template x-if="conv.last_direction === 'outbound'">
                                        <span class="text-[11px] shrink-0" :class="conv.last_status === 'read' ? 'text-[#53bdeb]' : 'text-slate-400'"
                                              x-text="conv.last_status === 'read' || conv.last_status === 'delivered' ? '✓✓' : '✓'"></span>
                                    </template>
                                    <span class="truncate" x-text="conv.last_message"></span>
                                </p>
                                <template x-if="conv.unread_count > 0">
                                    <span class="px-1.5 min-w-[19px] h-[19px] rounded-full bg-[#25d366] text-white text-[10px] font-bold inline-flex items-center justify-center shrink-0" x-text="conv.unread_count"></span>
                                </template>
                            </div>
                        </div>
                    </button>
                </template>
            </div>
        </div>

        <!-- Right Pane: Active Chat Thread -->
        <div :class="activeConv ? 'flex' : 'hidden lg:flex'"
             class="lg:col-span-8 flex-col h-full min-h-0 wa-chat-bg">

            <!-- Empty State -->
            <template x-if="!activeConv">
                <div class="flex-1 flex flex-col items-center justify-center p-8 text-center bg-[#f0f2f5] dark:bg-[#222e35]">
                    <div class="w-20 h-20 rounded-full bg-[#00a884]/15 flex items-center justify-center text-[#00a884] mb-4">
                        <svg class="w-10 h-10" viewBox="0 0 24 24" fill="currentColor">
                            <path d="M12.031 2c-5.516 0-9.969 4.453-9.969 9.969 0 1.766.469 3.484 1.344 5l-1.406 5.156 5.281-1.375c1.469.797 3.109 1.219 4.75 1.219 5.516 0 9.969-4.453 9.969-9.969S17.547 2 12.031 2Z"/>
                        </svg>
                    </div>
                    <h3 class="text-base font-semibold text-slate-700 dark:text-slate-200">IMS WhatsApp Web</h3>
                    <p class="text-xs text-slate-500 dark:text-slate-400 mt-1.5 max-w-sm leading-relaxed">
                        Pilih percakapan di sebelah kiri untuk memantau pesan pelanggan dan membalas langsung menggunakan akun WhatsApp Business resmi.
                    </p>
                </div>
            </template>

            <!-- Active Thread -->
            <template x-if="activeConv">
                <div class="flex flex-col h-full min-h-0">
                    <!-- Chat Header -->
                    <div class="px-4 py-2.5 bg-[#f0f2f5] dark:bg-[#202c33] border-b border-slate-200/70 dark:border-slate-800 flex items-center justify-between gap-3">
                        <div class="flex items-center gap-3 min-w-0">
                            <button type="button" @click="activeConv = null" class="lg:hidden p-1.5 rounded-lg hover:bg-slate-200/70 dark:hover:bg-slate-700 text-slate-600 dark:text-slate-300 cursor-pointer">
                                <svg class="w-5 h-5" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M15.75 19.5 8.25 12l7.5-7.5" />
                                </svg>
                            </button>
                            <div class="w-10 h-10 rounded-full bg-gradient-to-br from-[#00a884] to-[#008069] text-white font-bold text-xs flex items-center justify-center shrink-0 uppercase">
                                <template x-if="activeConv.display_name && !activeConv.display_name.startsWith('+')">
                                    <span x-text="activeConv.display_name.substring(0, 2)"></span>
                                </template>
                                <template x-if="!activeConv.display_name || activeConv.display_name.startsWith('+')">
                                    <svg class="w-5 h-5" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.8" stroke="currentColor">
                                        <path stroke-linecap="round" stroke-linejoin="round" d="M15.75 6a3.75 3.75 0 1 1-7.5 0 3.75 3.75 0 0 1 7.5 0ZM4.501 20.118a7.5 7.5 0 0 1 14.998 0A17.933 17.933 0 0 1 12 21.75c-2.676 0-5.216-.584-7.499-1.632Z" />
                                    </svg>
                                </template>
                            </div>
                            <div class="min-w-0">
                                <div class="flex items-center gap-2">
                                    <h3 class="text-sm font-bold text-slate-800 dark:text-slate-100 truncate" x-text="activeConv.display_name"></h3>
                                    <template x-if="activeConv.paket">
                                        <span class="px-2 py-0.5 rounded-md bg-cyan-500/15 text-cyan-700 dark:text-cyan-300 text-[10px] font-semibold shrink-0" x-text="activeConv.paket"></span>
                                    </template>
                                </div>
                                <p class="text-[11px] font-mono text-slate-500 dark:text-slate-400"
                                   x-text="activeConv.display_name && activeConv.display_name.startsWith('+') ? 'Pelanggan WhatsApp' : ('+' + activeConv.wa_number)"></p>
                            </div>
                        </div>

                        <div class="flex items-center gap-2 shrink-0">
                            <span :class="activeConv.window_open ? 'bg-emerald-500/15 text-emerald-700 dark:text-emerald-300 border-emerald-500/30' : 'bg-amber-500/15 text-amber-700 dark:text-amber-300 border-amber-500/30'"
                                  class="px-2.5 py-1 rounded-full border text-[10px] font-semibold"
                                  x-text="activeConv.window_open ? ('Sesi 24j Aktif • s/d ' + activeConv.window_expires) : 'Di luar sesi 24j'"></span>
                        </div>
                    </div>

                    <!-- Messages Thread -->
                    <div x-ref="chatScroll" class="flex-1 overflow-y-auto px-4 sm:px-8 py-4 space-y-2">
                        <template x-for="(msg, idx) in messages" :key="msg.id">
                            <div class="space-y-2">
                                <!-- Date Divider -->
                                <template x-if="idx === 0 || (msg.date_label && msg.date_label !== messages[idx - 1].date_label)">
                                    <div class="flex justify-center my-2">
                                        <span class="px-3 py-1 rounded-lg bg-white/90 dark:bg-[#182229] text-slate-600 dark:text-slate-300 text-[11px] font-medium shadow-2xs" x-text="msg.date_label"></span>
                                    </div>
                                </template>

                                <!-- Bubble -->
                                <div :class="msg.direction === 'outbound' ? 'flex justify-end' : 'flex justify-start'">
                                    <div :class="msg.direction === 'outbound'
                                            ? 'bg-[#d9fdd3] dark:bg-[#005c4b] text-[#111b21] dark:text-slate-100 rounded-xl rounded-tr-none'
                                            : 'bg-white dark:bg-[#202c33] text-[#111b21] dark:text-slate-100 rounded-xl rounded-tl-none'"
                                         class="max-w-[82%] sm:max-w-[68%] px-3.5 py-2 shadow-xs">
                                        <p class="text-[13px] whitespace-pre-wrap break-words leading-relaxed" x-text="msg.body"></p>
                                        <div class="flex items-center justify-end gap-1 mt-1 text-[10px] font-mono"
                                             :class="msg.direction === 'outbound' ? 'text-slate-500 dark:text-emerald-200/80' : 'text-slate-400'">
                                            <template x-if="msg.direction === 'outbound' && msg.sent_by">
                                                <span x-text="msg.sent_by + ' •'"></span>
                                            </template>
                                            <span x-text="msg.time"></span>
                                            <template x-if="msg.direction === 'outbound'">
                                                <span class="font-bold leading-none"
                                                      :class="msg.status === 'read' ? 'text-[#53bdeb]' : (msg.status === 'failed' ? 'text-rose-500' : 'text-slate-500 dark:text-emerald-200/80')"
                                                      x-text="msg.status === 'read' ? '✓✓' : (msg.status === 'delivered' ? '✓✓' : (msg.status === 'failed' ? '!' : '✓'))"></span>
                                            </template>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </template>
                    </div>

                    <!-- Composer Bar -->
                    <div class="px-3 sm:px-4 py-2.5 bg-[#f0f2f5] dark:bg-[#202c33] border-t border-slate-200/70 dark:border-slate-800">
                        <template x-if="sendError">
                            <div class="mb-2 px-3 py-1.5 rounded-lg bg-rose-50 dark:bg-rose-950/50 border border-rose-200 dark:border-rose-800 text-[11px] text-rose-700 dark:text-rose-300" x-text="sendError"></div>
                        </template>
                        <form @submit.prevent="sendMessage()" class="flex items-end gap-2.5">
                            <textarea x-model="replyText"
                                      @keydown.enter="if (!$event.shiftKey) { $event.preventDefault(); sendMessage(); }"
                                      rows="1"
                                      placeholder="Ketik pesan balasan..."
                                      class="flex-1 resize-none rounded-xl border border-slate-200/80 dark:border-slate-700 bg-white dark:bg-[#2a3942] px-4 py-2.5 text-[13px] text-slate-800 dark:text-slate-100 placeholder-slate-400 focus:outline-none focus:ring-2 focus:ring-[#00a884]/35 focus:border-[#00a884] max-h-32"></textarea>
                            <button type="submit"
                                    :disabled="sending || !replyText.trim()"
                                    title="Kirim Pesan"
                                    class="w-10 h-10 rounded-full bg-[#00a884] hover:bg-[#008f72] disabled:opacity-45 text-white flex items-center justify-center transition cursor-pointer shrink-0 shadow-xs">
                                <svg class="w-4 h-4 translate-x-0.5" viewBox="0 0 24 24" fill="currentColor">
                                    <path d="M3.478 2.404a.75.75 0 0 0-.926.941l2.432 7.905H13.5a.75.75 0 0 1 0 1.5H4.984l-2.432 7.905a.75.75 0 0 0 .926.94 60.519 60.519 0 0 0 18.445-8.986.75.75 0 0 0 0-1.218A60.517 60.517 0 0 0 3.478 2.404Z" />
                                </svg>
                            </button>
                        </form>
                    </div>
                </div>
            </template>
        </div>
    </div>
</div>

<script>
function waChatApp() {
    return {
        conversations: [],
        activeConv: null,
        messages: [],
        searchQuery: '',
        filterMode: 'all',
        replyText: '',
        sending: false,
        sendError: '',
        pollTimer: null,

        get totalUnread() {
            return this.conversations.reduce((sum, c) => sum + (c.unread_count || 0), 0);
        },

        get filteredConversations() {
            if (this.filterMode === 'unread') {
                return this.conversations.filter(c => (c.unread_count || 0) > 0);
            }
            return this.conversations;
        },

        init() {
            this.fetchConversations();
            this.pollTimer = setInterval(() => {
                this.fetchConversations();
                if (this.activeConv) {
                    this.fetchMessages(this.activeConv.wa_number, false);
                }
            }, 5000);
        },

        async fetchConversations() {
            const url = `{{ route('admin.wa-chat.conversations') }}?q=${encodeURIComponent(this.searchQuery)}`;
            const res = await fetch(url, { headers: { 'Accept': 'application/json' } });
            if (!res.ok) return;
            const data = await res.json();
            this.conversations = data.conversations || [];
            if (this.activeConv) {
                const updated = this.conversations.find(c => c.wa_number === this.activeConv.wa_number);
                if (updated) this.activeConv = updated;
            }
        },

        async selectConversation(conv) {
            this.activeConv = conv;
            this.sendError = '';
            await this.fetchMessages(conv.wa_number, true);
            conv.unread_count = 0;
        },

        async fetchMessages(waNumber, scrollBottom = true) {
            const url = `{{ url('/admin/whatsapp-chat/messages') }}/${encodeURIComponent(waNumber)}`;
            const res = await fetch(url, { headers: { 'Accept': 'application/json' } });
            if (!res.ok) return;
            const data = await res.json();
            const prevLen = this.messages.length;
            this.messages = data.messages || [];
            if (scrollBottom || this.messages.length > prevLen) {
                this.$nextTick(() => {
                    const el = this.$refs.chatScroll;
                    if (el) el.scrollTop = el.scrollHeight;
                });
            }
        },

        async sendMessage() {
            if (!this.activeConv || !this.replyText.trim() || this.sending) return;
            this.sending = true;
            this.sendError = '';

            try {
                const res = await fetch(`{{ route('admin.wa-chat.send') }}`, {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'Accept': 'application/json',
                        'X-CSRF-TOKEN': '{{ csrf_token() }}',
                    },
                    body: JSON.stringify({
                        wa_number: this.activeConv.wa_number,
                        message: this.replyText.trim(),
                    }),
                });
                const data = await res.json();
                if (!res.ok || !data.success) {
                    this.sendError = data.message || 'Gagal mengirim pesan.';
                } else {
                    this.replyText = '';
                    await this.fetchMessages(this.activeConv.wa_number, true);
                    await this.fetchConversations();
                }
            } catch (e) {
                this.sendError = 'Terjadi kesalahan jaringan saat mengirim pesan.';
            } finally {
                this.sending = false;
            }
        }
    };
}
</script>
@endsection
