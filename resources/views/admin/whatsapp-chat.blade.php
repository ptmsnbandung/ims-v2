@extends('layouts.app')

@section('title', 'Live Chat WhatsApp Business - IMS')
@section('page_title', 'Live Chat WhatsApp Business')

@section('content')
<div x-data="waChatApp()" x-init="init()" class="space-y-4">

    @if(!$tableReady)
    <div class="rounded-xl border border-amber-300 bg-amber-50 dark:bg-amber-950/40 dark:border-amber-700/60 p-4 text-xs text-amber-800 dark:text-amber-300">
        Tabel <code class="font-mono font-bold">tb_wa_messages</code> belum ada di database. Jalankan <code class="font-mono font-bold">php artisan migrate</code> terlebih dahulu.
    </div>
    @endif

    @if(!$isConfigured)
    <div class="rounded-xl border border-rose-300 bg-rose-50 dark:bg-rose-950/40 dark:border-rose-700/60 p-4 text-xs text-rose-800 dark:text-rose-300">
        Kredensial Meta WhatsApp Cloud API (<code class="font-mono font-bold">META_WA_TOKEN</code> / <code class="font-mono font-bold">META_WA_PHONE_NUMBER_ID</code>) belum dikonfigurasi di <code class="font-mono">.env</code>.
    </div>
    @endif

    <!-- Main 2-Pane Inbox -->
    <div class="bg-white dark:bg-slate-900 rounded-2xl border border-slate-200 dark:border-slate-800 shadow-sm overflow-hidden grid grid-cols-1 lg:grid-cols-12 h-[calc(100vh-170px)] min-h-[540px]">

        <!-- Left Pane: Conversations List -->
        <div class="lg:col-span-4 border-b lg:border-b-0 lg:border-r border-slate-200 dark:border-slate-800 flex flex-col h-full min-h-0">
            <div class="p-3.5 border-b border-slate-200 dark:border-slate-800 bg-slate-50/70 dark:bg-slate-950/50 space-y-2.5">
                <div class="flex items-center justify-between">
                    <div class="flex items-center gap-2">
                        <span class="w-2.5 h-2.5 rounded-full bg-emerald-500 animate-pulse"></span>
                        <h2 class="text-sm font-bold text-slate-800 dark:text-slate-100">Inbox WhatsApp</h2>
                    </div>
                    <span class="text-[11px] font-mono text-slate-500 dark:text-slate-400" x-text="conversations.length + ' chat'"></span>
                </div>
                <div class="relative">
                    <input type="text"
                           x-model.debounce.300ms="searchQuery"
                           @input="fetchConversations()"
                           placeholder="Cari nama, nomor WA, atau ID pelanggan..."
                           class="w-full pl-9 pr-3 py-2 text-xs rounded-xl border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-900 text-slate-700 dark:text-slate-200 focus:outline-none focus:ring-2 focus:ring-emerald-500/40 focus:border-emerald-500">
                    <svg class="w-4 h-4 text-slate-400 absolute left-3 top-2.5" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" d="m21 21-5.197-5.197m0 0A7.5 7.5 0 1 0 5.196 5.196a7.5 7.5 0 0 0 10.607 10.607Z" />
                    </svg>
                </div>
            </div>

            <div class="flex-1 overflow-y-auto divide-y divide-slate-100 dark:divide-slate-800/80">
                <template x-if="conversations.length === 0">
                    <div class="p-8 text-center text-xs text-slate-400 dark:text-slate-500">
                        Belum ada percakapan masuk. Pastikan Webhook Meta mengarah ke <code class="font-mono">/webhook/whatsapp</code>.
                    </div>
                </template>

                <template x-for="conv in conversations" :key="conv.wa_number">
                    <button type="button"
                            @click="selectConversation(conv)"
                            :class="activeConv && activeConv.wa_number === conv.wa_number ? 'bg-emerald-50/80 dark:bg-emerald-500/10 border-l-4 border-l-emerald-500' : 'hover:bg-slate-50 dark:hover:bg-slate-800/40 border-l-4 border-l-transparent'"
                            class="w-full text-left px-3.5 py-3 transition flex items-start gap-3 cursor-pointer">
                        <div class="w-10 h-10 rounded-full bg-gradient-to-br from-emerald-500 to-teal-600 text-white font-bold text-xs flex items-center justify-center shrink-0 uppercase"
                             x-text="(conv.display_name || 'WA').substring(0, 2)"></div>
                        <div class="min-w-0 flex-1">
                            <div class="flex items-center justify-between gap-2">
                                <span class="text-xs font-bold text-slate-800 dark:text-slate-100 truncate" x-text="conv.display_name"></span>
                                <span class="text-[10px] font-mono text-slate-400 shrink-0" x-text="conv.last_message_at"></span>
                            </div>
                            <div class="flex items-center gap-1.5 mt-0.5">
                                <span class="text-[10px] font-mono text-slate-500 dark:text-slate-400" x-text="'+' + conv.wa_number"></span>
                                <template x-if="conv.nomor_internet">
                                    <span class="px-1.5 py-0.2 rounded bg-cyan-50 dark:bg-cyan-500/15 text-cyan-700 dark:text-cyan-300 text-[9px] font-mono font-semibold" x-text="'#' + conv.nomor_internet"></span>
                                </template>
                            </div>
                            <div class="flex items-center justify-between gap-2 mt-1">
                                <p class="text-[11px] text-slate-500 dark:text-slate-400 truncate" x-text="(conv.last_direction === 'outbound' ? 'Anda: ' : '') + conv.last_message"></p>
                                <template x-if="conv.unread_count > 0">
                                    <span class="px-1.5 min-w-[18px] h-[18px] rounded-full bg-emerald-500 text-white text-[10px] font-bold inline-flex items-center justify-center shrink-0" x-text="conv.unread_count"></span>
                                </template>
                            </div>
                        </div>
                    </button>
                </template>
            </div>
        </div>

        <!-- Right Pane: Active Chat Thread -->
        <div class="lg:col-span-8 flex flex-col h-full min-h-0 bg-slate-50/50 dark:bg-slate-950/30">
            <template x-if="!activeConv">
                <div class="flex-1 flex flex-col items-center justify-center p-8 text-center">
                    <div class="w-16 h-16 rounded-2xl bg-emerald-50 dark:bg-emerald-500/10 border border-emerald-200 dark:border-emerald-500/20 flex items-center justify-center text-emerald-600 dark:text-emerald-400 mb-3">
                        <svg class="w-8 h-8" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.6" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M8.625 12a.375.375 0 1 1-.75 0 .375.375 0 0 1 .75 0Zm0 0H8.25m4.125 0a.375.375 0 1 1-.75 0 .375.375 0 0 1 .75 0Zm0 0H12m4.125 0a.375.375 0 1 1-.75 0 .375.375 0 0 1 .75 0Zm0 0h-.375M21 12c0 4.556-4.03 8.25-9 8.25a9.764 9.764 0 0 1-2.555-.337A5.972 5.972 0 0 1 5.41 20.97a5.969 5.969 0 0 1-.474-.065 4.48 4.48 0 0 0 .978-2.025c.09-.457-.133-.901-.467-1.226C3.93 16.178 3 14.189 3 12c0-4.556 4.03-8.25 9-8.25s9 3.694 9 8.25Z" />
                        </svg>
                    </div>
                    <h3 class="text-sm font-bold text-slate-700 dark:text-slate-200">Pilih Percakapan WhatsApp</h3>
                    <p class="text-xs text-slate-500 dark:text-slate-400 mt-1 max-w-sm">Pilih salah satu chat di sebelah kiri untuk memantau riwayat pesan dan membalas pelanggan langsung dari IMS.</p>
                </div>
            </template>

            <template x-if="activeConv">
                <div class="flex flex-col h-full min-h-0">
                    <!-- Chat Header -->
                    <div class="px-4 py-3 bg-white dark:bg-slate-900 border-b border-slate-200 dark:border-slate-800 flex items-center justify-between gap-3">
                        <div class="min-w-0">
                            <div class="flex items-center gap-2">
                                <h3 class="text-sm font-bold text-slate-800 dark:text-slate-100 truncate" x-text="activeConv.display_name"></h3>
                                <template x-if="activeConv.paket">
                                    <span class="px-2 py-0.5 rounded-md bg-blue-50 dark:bg-blue-500/15 text-blue-700 dark:text-blue-300 text-[10px] font-semibold" x-text="activeConv.paket"></span>
                                </template>
                            </div>
                            <p class="text-[11px] font-mono text-slate-500 dark:text-slate-400 mt-0.5" x-text="'+' + activeConv.wa_number"></p>
                        </div>

                        <div class="flex items-center gap-2 shrink-0">
                            <span :class="activeConv.window_open ? 'bg-emerald-50 text-emerald-700 border-emerald-200 dark:bg-emerald-500/15 dark:text-emerald-300 dark:border-emerald-500/30' : 'bg-amber-50 text-amber-700 border-amber-200 dark:bg-amber-500/15 dark:text-amber-300 dark:border-amber-500/30'"
                                  class="px-2.5 py-1 rounded-lg border text-[10px] font-semibold"
                                  x-text="activeConv.window_open ? ('Sesi Balas 24j Aktif (s/d ' + activeConv.window_expires + ')') : 'Di luar sesi 24j (gunakan template)'"></span>
                        </div>
                    </div>

                    <!-- Messages Thread -->
                    <div x-ref="chatScroll" class="flex-1 overflow-y-auto p-4 space-y-3">
                        <template x-for="msg in messages" :key="msg.id">
                            <div :class="msg.direction === 'outbound' ? 'flex justify-end' : 'flex justify-start'">
                                <div :class="msg.direction === 'outbound'
                                        ? 'bg-emerald-600 text-white rounded-2xl rounded-tr-sm'
                                        : 'bg-white dark:bg-slate-800 text-slate-800 dark:text-slate-100 border border-slate-200 dark:border-slate-700 rounded-2xl rounded-tl-sm'"
                                     class="max-w-[78%] px-3.5 py-2.5 shadow-2xs">
                                    <p class="text-xs whitespace-pre-wrap break-words leading-relaxed" x-text="msg.body"></p>
                                    <div class="flex items-center justify-end gap-1.5 mt-1 text-[10px] font-mono"
                                         :class="msg.direction === 'outbound' ? 'text-emerald-100' : 'text-slate-400'">
                                        <template x-if="msg.direction === 'outbound' && msg.sent_by">
                                            <span x-text="msg.sent_by + ' •'"></span>
                                        </template>
                                        <span x-text="msg.time"></span>
                                        <template x-if="msg.direction === 'outbound'">
                                            <span x-text="msg.status === 'read' ? '✓✓' : (msg.status === 'delivered' ? '✓✓' : (msg.status === 'failed' ? '!' : '✓'))"
                                                  :class="msg.status === 'read' ? 'text-cyan-200 font-bold' : (msg.status === 'failed' ? 'text-rose-200 font-bold' : '')"></span>
                                        </template>
                                    </div>
                                </div>
                            </div>
                        </template>
                    </div>

                    <!-- Composer -->
                    <div class="p-3 bg-white dark:bg-slate-900 border-t border-slate-200 dark:border-slate-800">
                        <template x-if="sendError">
                            <div class="mb-2 px-3 py-1.5 rounded-lg bg-rose-50 dark:bg-rose-950/50 border border-rose-200 dark:border-rose-800 text-[11px] text-rose-700 dark:text-rose-300" x-text="sendError"></div>
                        </template>
                        <form @submit.prevent="sendMessage()" class="flex items-end gap-2">
                            <textarea x-model="replyText"
                                      @keydown.enter="if (!$event.shiftKey) { $event.preventDefault(); sendMessage(); }"
                                      rows="2"
                                      placeholder="Ketik balasan WhatsApp... (Enter untuk kirim, Shift+Enter baris baru)"
                                      class="flex-1 resize-none rounded-xl border border-slate-200 dark:border-slate-700 bg-slate-50 dark:bg-slate-950 px-3.5 py-2 text-xs text-slate-800 dark:text-slate-100 focus:outline-none focus:ring-2 focus:ring-emerald-500/40 focus:border-emerald-500"></textarea>
                            <button type="submit"
                                    :disabled="sending || !replyText.trim()"
                                    class="px-4 py-2.5 rounded-xl bg-emerald-600 hover:bg-emerald-500 disabled:opacity-50 text-white text-xs font-bold transition cursor-pointer shrink-0 inline-flex items-center gap-1.5">
                                <span x-text="sending ? 'Mengirim...' : 'Kirim'"></span>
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
        replyText: '',
        sending: false,
        sendError: '',
        pollTimer: null,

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
