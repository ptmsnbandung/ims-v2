<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\MetaWhatsAppService;
use App\Services\WebPushService;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class WhatsAppChatController extends Controller
{
    public function __construct(protected MetaWhatsAppService $metaWaService)
    {
    }

    public function index(): View
    {
        return view('admin.whatsapp-chat', [
            'isConfigured' => $this->metaWaService->isConfigured(),
            'tableReady'   => Schema::hasTable('tb_wa_messages'),
        ]);
    }

    public function stream(Request $request): StreamedResponse|JsonResponse
    {
        if (session()->isStarted()) {
            session()->save();
        }

        $lastVersion = (string) $request->query('v', '');
        $headerLastId = $request->header('Last-Event-ID');
        $queryLastId = $request->query('last_id');
        $clientLastId = is_numeric($headerLastId)
            ? (int) $headerLastId
            : (is_numeric($queryLastId) ? (int) $queryLastId : null);

        // Lightweight non-blocking JSON poll mode so PHP-FPM workers are never held open
        if ($request->query('mode') === 'poll') {
            $hasTable = Cache::remember('wa_chat_has_messages_table', 86400, fn () => Schema::hasTable('tb_wa_messages'));
            if (!$hasTable) {
                return response()->json(['changed' => false, 'version' => '', 'unread' => 0, 'latest_inbound' => null]);
            }

            $snap = DB::table('tb_wa_messages')
                ->selectRaw("COALESCE(MAX(id), 0) as max_id, COALESCE(MAX(updated_at), '') as max_upd, SUM(CASE WHEN direction = 'inbound' AND is_read = 0 THEN 1 ELSE 0 END) as unread")
                ->first();

            $ver = ($snap->max_id ?? 0) . '|' . ($snap->max_upd ?? '') . '|' . ($snap->unread ?? 0);
            $latestIn = null;
            if ($clientLastId !== null) {
                $latestIn = DB::table('tb_wa_messages')
                    ->where('direction', 'inbound')
                    ->where('id', '>', $clientLastId)
                    ->orderByDesc('id')
                    ->first(['id', 'wa_number', 'contact_name', 'body']);
            }

            $changed = ($latestIn !== null) || ($lastVersion !== '' && $ver !== $lastVersion);

            return response()->json([
                'changed'        => $changed,
                'version'        => $ver,
                'max_id'         => (int) ($snap->max_id ?? 0),
                'unread'         => (int) ($snap->unread ?? 0),
                'latest_inbound' => $latestIn ? [
                    'id'           => (int) $latestIn->id,
                    'wa_number'    => $latestIn->wa_number,
                    'contact_name' => $latestIn->contact_name,
                    'body'         => $latestIn->body,
                ] : null,
            ]);
        }

        $response = new StreamedResponse(function () use (&$lastVersion, $clientLastId) {
            while (ob_get_level() > 0) {
                ob_end_clean();
            }

            echo "retry: 3000\n\n";
            flush();

            $lastInboundId = $clientLastId;
            $startTime = time();
            $hasTable = Cache::remember('wa_chat_has_messages_table', 86400, fn () => Schema::hasTable('tb_wa_messages'));

            while ((time() - $startTime) < 5) {
                if (connection_aborted()) {
                    break;
                }

                if ($hasTable) {
                    $snap = DB::table('tb_wa_messages')
                        ->selectRaw("COALESCE(MAX(id), 0) as max_id, COALESCE(MAX(updated_at), '') as max_upd, SUM(CASE WHEN direction = 'inbound' AND is_read = 0 THEN 1 ELSE 0 END) as unread")
                        ->first();

                    $ver = ($snap->max_id ?? 0) . '|' . ($snap->max_upd ?? '') . '|' . ($snap->unread ?? 0);

                    if ($lastInboundId === null) {
                        $lastInboundId = (int) (DB::table('tb_wa_messages')->where('direction', 'inbound')->max('id') ?? 0);
                        echo "id: {$lastInboundId}\n";
                        echo ": init\n\n";
                        flush();
                    }

                    $latestIn = DB::table('tb_wa_messages')
                        ->where('direction', 'inbound')
                        ->where('id', '>', $lastInboundId)
                        ->orderByDesc('id')
                        ->first(['id', 'wa_number', 'contact_name', 'body']);

                    $hasNewInbound = $latestIn !== null;
                    $hasVersionChange = $lastVersion !== '' && $ver !== $lastVersion;

                    if ($hasNewInbound || $hasVersionChange) {
                        if ($latestIn) {
                            $lastInboundId = (int) $latestIn->id;
                        }

                        echo "id: {$lastInboundId}\n";
                        echo "event: wa_update\n";
                        echo "data: " . json_encode([
                            'version'        => $ver,
                            'max_id'         => (int) ($snap->max_id ?? 0),
                            'unread'         => (int) ($snap->unread ?? 0),
                            'latest_inbound' => $latestIn ? [
                                'id'           => (int) $latestIn->id,
                                'wa_number'    => $latestIn->wa_number,
                                'contact_name' => $latestIn->contact_name,
                                'body'         => $latestIn->body,
                            ] : null,
                        ]) . "\n\n";
                        flush();
                    }
                    $lastVersion = $ver;
                }

                echo ": ping\n\n";
                flush();
                sleep(1);
            }
        });

        $response->headers->set('Content-Type', 'text/event-stream');
        $response->headers->set('Cache-Control', 'no-cache, no-transform');
        $response->headers->set('Connection', 'keep-alive');
        $response->headers->set('X-Accel-Buffering', 'no');

        return $response;
    }

    public function conversations(Request $request): JsonResponse
    {
        if (!Schema::hasTable('tb_wa_messages')) {
            return response()->json(['conversations' => []]);
        }

        $search = trim((string) $request->query('q', ''));
        self::ensureChatStatesTable();

        $latestIds = DB::table('tb_wa_messages')
            ->selectRaw('MAX(id) as max_id')
            ->groupBy('wa_number');

        $rows = DB::table('tb_wa_messages as m')
            ->joinSub($latestIds, 'latest', fn ($j) => $j->on('m.id', '=', 'latest.max_id'))
            ->leftJoin(
                DB::raw("(SELECT
                        t.wa_number,
                        SUM(CASE WHEN t.direction = 'inbound' AND t.is_read = 0 AND t.id > COALESCE(ao.last_admin_out_id, 0) THEN 1 ELSE 0 END) as unread_count,
                        MAX(CASE WHEN t.direction = 'inbound' THEN t.message_at ELSE NULL END) as last_inbound_at,
                        MAX(NULLIF(t.contact_name, '')) as saved_contact_name
                    FROM tb_wa_messages t
                    LEFT JOIN (
                        SELECT wa_number, MAX(id) as last_admin_out_id
                        FROM tb_wa_messages
                        WHERE direction = 'outbound' AND sent_by IS NOT NULL AND sent_by != '' AND sent_by != 'Auto-Reply'
                        GROUP BY wa_number
                    ) ao ON t.wa_number = ao.wa_number
                    GROUP BY t.wa_number) as agg"),
                'm.wa_number',
                '=',
                'agg.wa_number'
            )
            ->leftJoin('tb_wa_chat_states as cs', 'm.wa_number', '=', 'cs.wa_number')
            ->select(
                'm.wa_number',
                'm.contact_name',
                'm.message_type as last_type',
                'm.body as last_message',
                'm.direction as last_direction',
                'm.status as last_status',
                'm.message_at as last_message_at',
                'agg.unread_count',
                'agg.last_inbound_at',
                'agg.saved_contact_name',
                'cs.is_pinned',
                'cs.pinned_at',
                'cs.is_muted',
                'cs.is_blocked',
                'cs.marked_unread'
            )
            ->orderByRaw('COALESCE(cs.is_pinned, 0) DESC')
            ->orderByDesc('cs.pinned_at')
            ->orderByDesc('m.message_at')
            ->orderByDesc('m.id')
            ->limit(150)
            ->get();

        $customerMap = $this->matchCustomersByPhone($rows->pluck('wa_number')->all());

        $conversations = $rows->map(function ($row) use ($customerMap) {
            $cust = $customerMap[$row->wa_number] ?? null;
            $lastInbound = $row->last_inbound_at ? Carbon::parse($row->last_inbound_at) : null;
            $windowOpen = $lastInbound ? $lastInbound->gt(now()->subHours(24)) : false;
            $waProfileName = $row->contact_name ?: $row->saved_contact_name;

            return [
                'wa_number'       => $row->wa_number,
                'display_name'    => $cust->nama_pelanggan ?? $waProfileName ?: ('+' . $row->wa_number),
                'contact_name'    => $waProfileName,
                'nomor_internet'  => $cust->nomor_internet ?? null,
                'is_manual_link'  => !empty($cust->is_manual_link),
                'paket'           => $cust->nama_kategori_bandwith ?? null,
                'last_message'    => (string) ($row->last_message ?: match ($row->last_type ?? 'text') {
                    'image'    => '[Gambar]',
                    'sticker'  => '[Stiker]',
                    'video'    => '[Video]',
                    'audio'    => '[Pesan Suara]',
                    'document' => '[Dokumen]',
                    default    => '',
                }),
                'last_direction'  => $row->last_direction,
                'last_status'     => $row->last_status,
                'last_message_at' => $row->last_message_at ? Carbon::parse($row->last_message_at)->format('d M H:i') : '',
                'unread_count'    => ((int) ($row->unread_count ?? 0) > 0) ? (int) $row->unread_count : (!empty($row->marked_unread) ? 1 : 0),
                'is_pinned'       => !empty($row->is_pinned),
                'is_muted'        => !empty($row->is_muted),
                'is_blocked'      => !empty($row->is_blocked),
                'marked_unread'   => !empty($row->marked_unread),
                'window_open'     => $windowOpen,
                'window_expires'  => $lastInbound ? $lastInbound->copy()->addHours(24)->format('d M H:i') : null,
            ];
        });

        if ($search !== '') {
            $needle = mb_strtolower($search);
            $conversations = $conversations->filter(function ($c) use ($needle) {
                return str_contains(mb_strtolower($c['display_name']), $needle)
                    || str_contains($c['wa_number'], $needle)
                    || str_contains(mb_strtolower((string) ($c['nomor_internet'] ?? '')), $needle);
            })->values();
        }

        $latestIn = DB::table('tb_wa_messages')
            ->where('direction', 'inbound')
            ->orderByDesc('id')
            ->first(['id', 'wa_number', 'contact_name', 'body']);

        return response()->json([
            'conversations'  => $conversations->values(),
            'latest_inbound' => $latestIn ? [
                'id'           => (int) $latestIn->id,
                'wa_number'    => $latestIn->wa_number,
                'contact_name' => $latestIn->contact_name,
                'body'         => $latestIn->body,
            ] : null,
        ]);
    }

    public function messages(string $waNumber): JsonResponse
    {
        $hasTable = Cache::remember('wa_chat_has_messages_table', 86400, fn () => Schema::hasTable('tb_wa_messages'));
        if (!$hasTable) {
            return response()->json(['messages' => []]);
        }

        $clean = $this->metaWaService->formatPhone($waNumber);

        DB::table('tb_wa_messages')
            ->where('wa_number', $clean)
            ->where('direction', 'inbound')
            ->where('is_read', 0)
            ->update(['is_read' => 1, 'updated_at' => now()]);

        if (Cache::remember('wa_chat_has_states_table', 86400, fn () => Schema::hasTable('tb_wa_chat_states'))) {
            DB::table('tb_wa_chat_states')
                ->where('wa_number', $clean)
                ->where('marked_unread', 1)
                ->update(['marked_unread' => 0, 'updated_at' => now()]);
        }

        self::ensureReplyColumn();
        $msgRows = DB::table('tb_wa_messages')
            ->where('wa_number', $clean)
            ->orderByDesc('id')
            ->limit(300)
            ->get()
            ->reverse()
            ->values();

        $replyIds = $msgRows->pluck('reply_to_id')->filter()->unique()->values()->all();
        $replyMap = !empty($replyIds)
            ? DB::table('tb_wa_messages')->whereIn('id', $replyIds)->get()->keyBy('id')
            : collect();

        $messages = $msgRows->map(function ($m) use ($replyMap) {
            $dt = $m->message_at ? Carbon::parse($m->message_at) : null;
            $parent = (!empty($m->reply_to_id) && $replyMap->has($m->reply_to_id)) ? $replyMap->get($m->reply_to_id) : null;

            return [
                'id'           => $m->id,
                'direction'    => $m->direction,
                'message_type' => $m->message_type,
                'body'         => $m->body,
                'media_url'    => !empty($m->media_url) ? asset(ltrim((string) $m->media_url, '/')) : null,
                'status'         => $m->status,
                'reaction_emoji' => $m->reaction_emoji ?? null,
                'sent_by'        => $m->sent_by,
                'time'         => $dt ? $dt->format('H:i') : '',
                'date_label'   => $this->formatWaDateLabel($dt),
                'reply_to'     => $parent ? [
                    'id'           => $parent->id,
                    'direction'    => $parent->direction,
                    'sender'       => $parent->direction === 'outbound' ? ($parent->sent_by ?: 'Admin') : ($parent->contact_name ?: 'Pelanggan'),
                    'message_type' => $parent->message_type,
                    'body'         => (string) ($parent->body ?: match ($parent->message_type ?? 'text') {
                        'image'    => '[Gambar]',
                        'video'    => '[Video]',
                        'audio'    => '[Pesan Suara]',
                        'document' => '[Dokumen]',
                        default    => '',
                    }),
                ] : null,
            ];
        });

        return response()->json(['messages' => $messages]);
    }

    public function updateMessage(Request $request, int $id): JsonResponse
    {
        if (!Schema::hasTable('tb_wa_messages')) {
            return response()->json(['success' => false, 'message' => 'Tabel tidak tersedia.'], 500);
        }

        $validated = $request->validate([
            'body' => ['required', 'string', 'max:4096'],
        ]);

        $msg = DB::table('tb_wa_messages')->where('id', $id)->first();
        if (!$msg) {
            return response()->json(['success' => false, 'message' => 'Pesan tidak ditemukan.'], 404);
        }
        if ($msg->direction !== 'outbound') {
            return response()->json(['success' => false, 'message' => 'Pesan masuk dari pelanggan tidak dapat diedit.'], 403);
        }

        $newBody = trim($validated['body']);
        DB::table('tb_wa_messages')->where('id', $id)->update([
            'body'       => $newBody,
            'updated_at' => now(),
        ]);

        return response()->json(['success' => true, 'body' => $newBody]);
    }

    public function deleteMessage(int $id): JsonResponse
    {
        if (!Schema::hasTable('tb_wa_messages')) {
            return response()->json(['success' => false, 'message' => 'Tabel tidak tersedia.'], 500);
        }

        $msg = DB::table('tb_wa_messages')->where('id', $id)->first();
        if (!$msg) {
            return response()->json(['success' => false, 'message' => 'Pesan tidak ditemukan.'], 404);
        }

        $rel = ltrim((string) ($msg->media_url ?? ''), '/');
        if ($rel !== '' && str_starts_with($rel, 'uploads/') && !str_starts_with($rel, 'uploads/wa_templates/') && !str_contains($rel, '..')) {
            $fullPath = public_path($rel);
            if (is_file($fullPath)) {
                @unlink($fullPath);
            }
        }

        DB::table('tb_wa_messages')->where('id', $id)->delete();

        return response()->json(['success' => true]);
    }

    public function send(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'wa_number'           => ['required', 'string', 'max:30'],
            'message'             => ['nullable', 'string', 'max:4096'],
            'attachment'          => ['nullable', 'file', 'max:16384'],
            'template_media_path' => ['nullable', 'string', 'max:500'],
            'reply_to_id'         => ['nullable', 'integer'],
        ]);

        if (!Schema::hasTable('tb_wa_messages')) {
            return response()->json(['success' => false, 'message' => 'Tabel tb_wa_messages belum tersedia. Jalankan php artisan migrate.'], 500);
        }

        self::ensureReplyColumn();
        $replyToId = !empty($validated['reply_to_id']) ? (int) $validated['reply_to_id'] : null;
        $replyToWamid = null;
        if ($replyToId) {
            $parentMsg = DB::table('tb_wa_messages')->where('id', $replyToId)->first(['id', 'meta_message_id']);
            if ($parentMsg) {
                $replyToWamid = $parentMsg->meta_message_id ?: null;
            } else {
                $replyToId = null;
            }
        }

        $to = $this->metaWaService->formatPhone($validated['wa_number']);
        if (Schema::hasTable('tb_wa_chat_states') && Schema::hasColumn('tb_wa_chat_states', 'is_blocked')) {
            $isBlocked = (bool) DB::table('tb_wa_chat_states')->where('wa_number', $to)->value('is_blocked');
            if ($isBlocked) {
                return response()->json(['success' => false, 'message' => 'Kontak ini sedang diblokir. Buka blokir terlebih dahulu untuk mengirim pesan.'], 422);
            }
        }
        $text = trim((string) ($validated['message'] ?? ''));
        $file = $request->file('attachment');
        $tplMediaPath = trim((string) ($validated['template_media_path'] ?? ''));

        if (!$file && $tplMediaPath === '' && $text === '') {
            return response()->json(['success' => false, 'message' => 'Pesan atau file tidak boleh kosong.'], 422);
        }

        $msgType = 'text';
        $mediaUrl = null;

        if ($file) {
            $mime = $file->getMimeType() ?: 'application/octet-stream';
            $origName = $file->getClientOriginalName() ?: ('file.' . ($file->extension() ?: 'bin'));
            $isImage = str_starts_with($mime, 'image/') && !str_contains($mime, 'svg');
            $msgType = $isImage ? 'image' : 'document';

            $dir = public_path('uploads/wa_media');
            if (!is_dir($dir)) {
                @mkdir($dir, 0775, true);
            }
            $safeName = date('Ymd_His') . '_' . preg_replace('/[^a-zA-Z0-9._-]/', '_', $origName);
            $file->move($dir, $safeName);
            $fullPath = $dir . DIRECTORY_SEPARATOR . $safeName;
            $mediaUrl = 'uploads/wa_media/' . $safeName;

            $res = $this->metaWaService->sendMediaMessage($to, $msgType, $fullPath, $mime, $origName, $text !== '' ? $text : null, $replyToWamid);
            if ($text === '' && $msgType === 'document') {
                $text = $origName;
            }
        } elseif ($tplMediaPath !== '') {
            // Security: hanya izinkan file di dalam uploads/wa_templates/ tanpa traversal
            $cleanRel = ltrim(str_replace('\\', '/', $tplMediaPath), '/');
            if (!str_starts_with($cleanRel, 'uploads/wa_templates/') || str_contains($cleanRel, '..')) {
                return response()->json(['success' => false, 'message' => 'Path gambar template tidak valid.'], 422);
            }
            $fullPath = public_path($cleanRel);
            if (!is_file($fullPath)) {
                return response()->json(['success' => false, 'message' => 'File gambar template tidak ditemukan di server.'], 404);
            }
            $mime = mime_content_type($fullPath) ?: 'image/jpeg';
            $origName = basename($fullPath);
            $msgType = 'image';
            $mediaUrl = $cleanRel;

            $res = $this->metaWaService->sendMediaMessage($to, 'image', $fullPath, $mime, $origName, $text !== '' ? $text : null, $replyToWamid);
        } else {
            $res = $this->metaWaService->sendTextMessage($to, $text, false, $replyToWamid);
        }

        if (!$res['success']) {
            return response()->json([
                'success' => false,
                'message' => $res['message'] ?? 'Gagal mengirim pesan WhatsApp.',
            ], 422);
        }

        $sender = Auth::user()->nama ?? Auth::user()->name ?? Auth::user()->username ?? 'Admin';
        $msgId = $res['message_id'] ?? null;

        DB::table('tb_wa_messages')
            ->where('wa_number', $to)
            ->where('direction', 'inbound')
            ->where('is_read', 0)
            ->update(['is_read' => 1, 'updated_at' => now()]);

        if (Cache::remember('wa_chat_has_states_table', 86400, fn () => Schema::hasTable('tb_wa_chat_states'))) {
            DB::table('tb_wa_chat_states')
                ->where('wa_number', $to)
                ->where('marked_unread', 1)
                ->update(['marked_unread' => 0, 'updated_at' => now()]);
        }

        DB::table('tb_wa_messages')->insert([
            'wa_number'       => $to,
            'direction'       => 'outbound',
            'message_type'    => $msgType,
            'body'            => $text,
            'media_url'       => $mediaUrl,
            'meta_message_id' => $msgId,
            'reply_to_id'     => $replyToId,
            'status'          => 'sent',
            'is_read'         => 1,
            'sent_by'         => $sender,
            'message_at'      => now(),
            'created_at'      => now(),
            'updated_at'      => now(),
        ]);

        return response()->json([
            'success'    => true,
            'message_id' => $msgId,
        ]);
    }

    public function metaTemplates(): JsonResponse
    {
        $res = $this->metaWaService->getMessageTemplates();
        if (empty($res['success'])) {
            return response()->json([
                'success'   => false,
                'message'   => $res['message'] ?? 'Gagal mengambil template resmi Meta.',
                'templates' => [],
            ], 422);
        }

        $templates = collect($res['templates'] ?? [])
            ->filter(fn ($t) => strtoupper((string) ($t['status'] ?? '')) === 'APPROVED')
            ->map(function ($t) {
                $bodyText = '';
                foreach (($t['components'] ?? []) as $comp) {
                    if (strtoupper((string) ($comp['type'] ?? '')) === 'BODY') {
                        $bodyText = (string) ($comp['text'] ?? '');
                        break;
                    }
                }
                preg_match_all('/\{\{(\d+)\}\}/', $bodyText, $matches);
                $paramCount = !empty($matches[1]) ? max(array_map('intval', $matches[1])) : 0;

                return [
                    'name'        => $t['name'] ?? '',
                    'language'    => $t['language'] ?? 'id',
                    'category'    => $t['category'] ?? '',
                    'body_text'   => $bodyText,
                    'param_count' => $paramCount,
                ];
            })
            ->values();

        return response()->json([
            'success'   => true,
            'templates' => $templates,
        ]);
    }

    public function sendMetaTemplate(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'wa_number'     => ['required', 'string', 'max:30'],
            'template_name' => ['required', 'string', 'max:120'],
            'language'      => ['nullable', 'string', 'max:20'],
            'params'        => ['nullable', 'array'],
            'params.*'      => ['nullable', 'string', 'max:500'],
            'rendered_text' => ['nullable', 'string', 'max:4096'],
        ]);

        if (!Schema::hasTable('tb_wa_messages')) {
            return response()->json(['success' => false, 'message' => 'Tabel tb_wa_messages belum tersedia.'], 500);
        }

        $to = $this->metaWaService->formatPhone($validated['wa_number']);
        if (Schema::hasTable('tb_wa_chat_states') && Schema::hasColumn('tb_wa_chat_states', 'is_blocked')) {
            $isBlocked = (bool) DB::table('tb_wa_chat_states')->where('wa_number', $to)->value('is_blocked');
            if ($isBlocked) {
                return response()->json(['success' => false, 'message' => 'Kontak ini sedang diblokir.'], 422);
            }
        }

        $params = array_values(array_map(fn ($v) => (string) ($v ?? ''), $validated['params'] ?? []));
        $lang = $validated['language'] ?: 'id';
        $res = $this->metaWaService->sendTemplateMessage($to, $validated['template_name'], $lang, $params);

        if (empty($res['success'])) {
            return response()->json([
                'success' => false,
                'message' => $res['message'] ?? 'Gagal mengirim template Meta.',
            ], 422);
        }

        $sender = Auth::user()->nama ?? Auth::user()->name ?? Auth::user()->username ?? 'Admin';
        $msgId = $res['message_id'] ?? null;
        $bodyText = trim((string) ($validated['rendered_text'] ?? ''));
        if ($bodyText === '') {
            $bodyText = '[Template: ' . $validated['template_name'] . ']';
        }

        DB::table('tb_wa_messages')->insert([
            'wa_number'       => $to,
            'direction'       => 'outbound',
            'message_type'    => 'text',
            'body'            => $bodyText,
            'meta_message_id' => $msgId,
            'status'          => 'sent',
            'is_read'         => 1,
            'sent_by'         => $sender,
            'message_at'      => now(),
            'created_at'      => now(),
            'updated_at'      => now(),
        ]);

        return response()->json([
            'success'    => true,
            'message_id' => $msgId,
        ]);
    }

    public function customerInvoices(Request $request): JsonResponse
    {
        $nomorInternet = trim((string) $request->query('nomor_internet', ''));
        $search = trim((string) $request->query('q', ''));
        $mode = (string) $request->query('mode', 'invoices');

        // Mode autocomplete rekomendasi pelanggan (reuse searchCustomers dengan fallback lengkap)
        if ($mode === 'customers') {
            return $this->searchCustomers($request);
        }

        if (!Schema::hasTable('trx_billing_layanan')) {
            return response()->json(['invoices' => [], 'all_paid' => false, 'latest_paid' => null]);
        }

        $baseQuery = DB::table('trx_billing_layanan as b')
            ->leftJoin('m_status_bill_lay as st', 'st.status_bill_lay', '=', 'b.status_bill_lay')
            ->leftJoin('view_batchjob as v', 'v.nomor_internet', '=', 'b.nomor_internet')
            ->where('b.hide', '0')
            ->whereNotIn('b.status_bill_lay', ['16', '17', '18'])
            ->select(
                'b.kode_billing_layanan',
                'b.nomor_internet',
                DB::raw('COALESCE(v.nama_pelanggan, b.nomor_internet) as nama_pelanggan'),
                'b.periode_tagihan',
                'b.bulan_tagihan',
                'b.tahun_tagihan',
                'b.total_layanan',
                'b.status_bill_lay',
                DB::raw("COALESCE(st.desc_bill_lay, 'Belum Bayar') as status_label")
            );

        if ($nomorInternet !== '') {
            $baseQuery->where('b.nomor_internet', $nomorInternet);
        } elseif ($search !== '') {
            $baseQuery->where(function ($q) use ($search) {
                $q->where('b.nomor_internet', 'like', "%{$search}%")
                    ->orWhere('b.kode_billing_layanan', 'like', "%{$search}%")
                    ->orWhere('v.nama_pelanggan', 'like', "%{$search}%");
            });
        } else {
            return response()->json(['invoices' => [], 'all_paid' => false, 'latest_paid' => null]);
        }

        // Hanya tampilkan invoice yang BELUM dibayar (status_bill_lay != '15')
        $unpaid = (clone $baseQuery)
            ->where('b.status_bill_lay', '!=', '15')
            ->orderByDesc('b.tahun_tagihan')
            ->orderByDesc('b.bulan_tagihan')
            ->limit(25)
            ->get()
            ->map(fn ($inv) => [
                'kode_billing'   => $inv->kode_billing_layanan,
                'nomor_internet' => $inv->nomor_internet,
                'nama_pelanggan' => $inv->nama_pelanggan,
                'periode'        => $inv->periode_tagihan ?: ($inv->bulan_tagihan . '/' . $inv->tahun_tagihan),
                'total'          => (float) ($inv->total_layanan ?? 0),
                'is_paid'        => false,
                'status_label'   => $inv->status_label ?: 'Belum Bayar',
            ]);

        $latestPaid = null;
        if ($unpaid->isEmpty()) {
            $paidRow = (clone $baseQuery)
                ->where('b.status_bill_lay', '15')
                ->orderByDesc('b.tahun_tagihan')
                ->orderByDesc('b.bulan_tagihan')
                ->first();

            if ($paidRow) {
                $latestPaid = [
                    'kode_billing'   => $paidRow->kode_billing_layanan,
                    'nama_pelanggan' => $paidRow->nama_pelanggan,
                    'periode'        => $paidRow->periode_tagihan ?: ($paidRow->bulan_tagihan . '/' . $paidRow->tahun_tagihan),
                    'total'          => (float) ($paidRow->total_layanan ?? 0),
                ];
            }
        }

        return response()->json([
            'invoices'    => $unpaid,
            'all_paid'    => $unpaid->isEmpty() && $latestPaid !== null,
            'latest_paid' => $latestPaid,
        ]);
    }

    public function attachPaymentProof(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'message_id'       => ['required', 'integer'],
            'kode_billing'     => ['required', 'string', 'max:100'],
            'nominal'          => ['nullable', 'numeric', 'min:0'],
            'metode_bayar'     => ['nullable', 'string', 'in:transfer,cash'],
            'destination_bank' => ['nullable', 'string', 'max:100'],
            'no_kwitansi'      => ['nullable', 'string', 'max:120'],
            'nama_kolektor'    => ['nullable', 'string', 'max:120'],
            'notes'            => ['nullable', 'string', 'max:500'],
        ]);

        if (!Schema::hasTable('tb_wa_messages') || !Schema::hasTable('payment_confirmations')) {
            return response()->json(['success' => false, 'message' => 'Tabel yang dibutuhkan belum tersedia.'], 500);
        }

        $msg = DB::table('tb_wa_messages')->where('id', $validated['message_id'])->first();
        if (!$msg || empty($msg->media_url)) {
            return response()->json(['success' => false, 'message' => 'File media pesan WhatsApp tidak ditemukan.'], 404);
        }

        $relMedia = ltrim((string) $msg->media_url, '/');
        $srcPath = public_path($relMedia);
        if (!file_exists($srcPath)) {
            return response()->json(['success' => false, 'message' => 'File fisik bukti tidak ditemukan di server.'], 404);
        }

        $kodeBilling = trim($validated['kode_billing']);
        $inv = DB::table('trx_billing_layanan')
            ->leftJoin('view_batchjob as v', 'v.nomor_internet', '=', 'trx_billing_layanan.nomor_internet')
            ->where('trx_billing_layanan.kode_billing_layanan', $kodeBilling)
            ->select('trx_billing_layanan.*', 'v.nama_pelanggan')
            ->first();

        if (!$inv) {
            return response()->json(['success' => false, 'message' => 'Invoice tidak ditemukan di Billing Layanan.'], 404);
        }

        $ext = strtolower(pathinfo($srcPath, PATHINFO_EXTENSION) ?: 'jpg');
        $destDir = public_path('uploads/bukti_transfer');
        if (!is_dir($destDir)) {
            @mkdir($destDir, 0775, true);
        }
        $destFilename = 'proof_wa_' . preg_replace('/[^a-zA-Z0-9]/', '_', $kodeBilling) . '_' . time() . '.' . $ext;
        if (!@copy($srcPath, $destDir . DIRECTORY_SEPARATOR . $destFilename)) {
            return response()->json(['success' => false, 'message' => 'Gagal menyalin file ke folder bukti transfer.'], 500);
        }

        $proofUrl = asset('uploads/bukti_transfer/' . $destFilename);
        $adminName = Auth::user()->nama ?? Auth::user()->name ?? Auth::user()->username ?? 'Admin';
        $now = now()->toDateTimeString();

        $metodeBayar = (string) ($validated['metode_bayar'] ?? 'transfer');
        $noKwitansi = trim((string) ($validated['no_kwitansi'] ?? ''));
        $namaKolektor = ucwords(strtolower(trim((string) ($validated['nama_kolektor'] ?? ''))));

        if ($metodeBayar === 'cash') {
            $paymentType = '3';
            $bank = $namaKolektor !== '' ? "CASH ({$namaKolektor})" : 'CASH';
            $defaultNotes = 'Pembayaran Cash to Collector Terverifikasi' . ($noKwitansi !== '' ? " [Kwitansi: {$noKwitansi}]" : '');
        } else {
            $paymentType = '2';
            $bank = trim((string) ($validated['destination_bank'] ?? '')) ?: 'BCA';
            $defaultNotes = 'Pembayaran Transfer Bank Terverifikasi' . ($noKwitansi !== '' ? " [Ref: {$noKwitansi}]" : '');
        }

        $notes = trim((string) ($validated['notes'] ?? '')) ?: $defaultNotes;
        if ($noKwitansi !== '' && !str_contains($notes, $noKwitansi)) {
            $notes .= $metodeBayar === 'cash' ? " [Kwitansi: {$noKwitansi}]" : " [Ref: {$noKwitansi}]";
        }
        $nominal = isset($validated['nominal']) && $validated['nominal'] !== null
            ? (float) $validated['nominal']
            : (float) ($inv->total_layanan ?? 0);

        // 1. Langsung approve lunas di trx_billing_layanan (sama seperti confirmPayment di FinanceController)
        $trxUpdate = [
            'status_bill_lay' => '15',
            'payment_paid'    => $now,
            'amount_paid'     => (string) $nominal,
            'merchant_type'   => $bank,
            'payment_type'    => $paymentType,
            'date_update'     => $now,
            'user_update'     => $adminName,
        ];
        if (Schema::hasColumn('trx_billing_layanan', 'destination_bank')) {
            $trxUpdate['destination_bank'] = $bank;
        }
        DB::table('trx_billing_layanan')
            ->where('kode_billing_layanan', $kodeBilling)
            ->update($trxUpdate);

        // 2. Catat log pelunasan di trx_billing_layanan_log
        if (Schema::hasTable('trx_billing_layanan_log')) {
            DB::table('trx_billing_layanan_log')->insert([
                'kode_billing_lay_log' => 'LOG-' . uniqid(),
                'kode_billing_layanan' => $kodeBilling,
                'status_bill_lay'      => '15',
                'note_billing_lay'     => "Payment verified via Live Chat WA ({$bank} - Rp " . number_format($nominal, 0, ',', '.') . "): {$notes} by {$adminName}",
                'date_create'          => $now,
                'user_create'          => $adminName,
                'hide'                 => '0',
            ]);
        }

        // 3. Simpan / update payment_confirmations dengan status approved
        $pcCols = Schema::getColumnListing('payment_confirmations');
        $existPc = DB::table('payment_confirmations')
            ->where('kode_billing_layanan', $kodeBilling)
            ->orWhere('kode_billing_layanan', str_replace('/', '-', $kodeBilling))
            ->orWhere('kode_billing_layanan', str_replace('-', '/', $kodeBilling))
            ->first();

        if ($existPc) {
            $updateData = [
                'proof_file' => $proofUrl,
                'status'     => 'approved',
                'notes'      => $notes,
                'updated_at' => $now,
            ];
            if (in_array('verified_at', $pcCols)) {
                $updateData['verified_at'] = $now;
            }
            if (in_array('admin_notes', $pcCols)) {
                $updateData['admin_notes'] = "Approved dari Live Chat WA oleh {$adminName}";
            }
            if (in_array('destination_bank', $pcCols)) {
                $updateData['destination_bank'] = $bank;
            }
            DB::table('payment_confirmations')->where('id', $existPc->id)->update($updateData);
        } else {
            $insertData = [
                'kode_billing_layanan' => $kodeBilling,
                'customer_id'          => $inv->nomor_internet ?: $kodeBilling,
                'customer_name'        => $inv->nama_pelanggan ?: ($msg->contact_name ?: $inv->nomor_internet),
                'proof_file'           => $proofUrl,
                'status'               => 'approved',
                'notes'                => $notes,
                'created_at'           => $now,
                'updated_at'           => $now,
            ];
            if (in_array('verified_at', $pcCols)) {
                $insertData['verified_at'] = $now;
            }
            if (in_array('admin_notes', $pcCols)) {
                $insertData['admin_notes'] = "Approved dari Live Chat WA oleh {$adminName}";
            }
            if (in_array('destination_bank', $pcCols)) {
                $insertData['destination_bank'] = $bank;
            }
            DB::table('payment_confirmations')->insert($insertData);
        }

        // 3.5 Auto Unsuspend (buka isolir di MikroTik & aktifkan status_reg=20 jika pelanggan sedang suspend)
        $unsuspendInfo = '';
        if (!empty($inv->nomor_internet)) {
            try {
                $unsuspendInfo = app(\App\Http\Controllers\Finance\FinanceController::class)
                    ->handleAutoUnsuspendAndProrate((string) $inv->nomor_internet, $adminName, $kodeBilling, $bank);
            } catch (\Throwable $e) {
                Log::warning("Auto unsuspend from WA chat failed for {$inv->nomor_internet}: " . $e->getMessage());
            }
        }

        // 4. Simpan bubble konfirmasi & kirim ke WhatsApp pelanggan secara afterResponse agar UI instan
        $outboundMsg = null;
        if (!empty($msg->wa_number) && $this->metaWaService->isConfigured()) {
            $custName = trim((string) ($inv->nama_pelanggan ?: ($msg->contact_name ?: 'Pelanggan')));
            $periodeLabel = trim((string) ($inv->periode_tagihan ?: (($inv->bulan_tagihan ?? '') . '/' . ($inv->tahun_tagihan ?? ''))));
            $nominalFmt = 'Rp ' . number_format($nominal, 0, ',', '.');
            $autoText = "Halo *{$custName}*,\n\n"
                . "Terima kasih! Pembayaran tagihan internet Anda telah kami terima dan *terverifikasi LUNAS* ✅\n\n"
                . "• No. Invoice: *{$kodeBilling}*\n"
                . "• Periode: *{$periodeLabel}*\n"
                . "• Nominal: *{$nominalFmt}*\n"
                . "• Metode: *{$bank}*\n\n"
                . "Terima kasih telah menggunakan layanan *PT Media Solusi Network*.";

            $formattedWa = $this->metaWaService->formatPhone($msg->wa_number);
            $sentAt = now();
            $localMsgId = DB::table('tb_wa_messages')->insertGetId([
                'wa_number'       => $formattedWa,
                'direction'       => 'outbound',
                'message_type'    => 'text',
                'body'            => $autoText,
                'meta_message_id' => null,
                'status'          => 'sent',
                'is_read'         => 1,
                'sent_by'         => $adminName,
                'message_at'      => $sentAt,
                'created_at'      => $sentAt,
                'updated_at'      => $sentAt,
            ]);

            $outboundMsg = [
                'id'           => $localMsgId,
                'direction'    => 'outbound',
                'message_type' => 'text',
                'body'         => $autoText,
                'media_url'    => null,
                'status'       => 'sent',
                'sent_by'      => $adminName,
                'time'         => $sentAt->format('H:i'),
                'date_label'   => $sentAt->translatedFormat('d M Y'),
            ];

            $waService = $this->metaWaService;
            app()->terminating(function () use ($waService, $formattedWa, $autoText, $localMsgId) {
                $waRes = $waService->sendTextMessage($formattedWa, $autoText);
                if (!empty($waRes['success'])) {
                    DB::table('tb_wa_messages')->where('id', $localMsgId)->update([
                        'meta_message_id' => $waRes['message_id'] ?? null,
                        'updated_at'      => now(),
                    ]);
                } else {
                    DB::table('tb_wa_messages')->where('id', $localMsgId)->update([
                        'status'     => 'failed',
                        'updated_at' => now(),
                    ]);
                }
            });
        }

        return response()->json([
            'success'          => true,
            'wa_sent'          => $outboundMsg !== null,
            'outbound_message' => $outboundMsg,
            'message'          => "{$kodeBilling} terverifikasi LUNAS & pesan konfirmasi langsung dikirim ke WhatsApp pelanggan!{$unsuspendInfo}",
        ]);
    }

    public function quickReplies(): JsonResponse
    {
        if (!Schema::hasTable('tb_wa_quick_replies')) {
            return response()->json(['templates' => [], 'table_ready' => false]);
        }

        $hasMedia = Schema::hasColumn('tb_wa_quick_replies', 'media_url');
        $cols = $hasMedia ? ['id', 'shortcut', 'title', 'message', 'media_url'] : ['id', 'shortcut', 'title', 'message'];

        $templates = DB::table('tb_wa_quick_replies')
            ->orderBy('shortcut')
            ->get($cols)
            ->map(fn ($t) => [
                'id'         => $t->id,
                'shortcut'   => $t->shortcut,
                'title'      => $t->title,
                'message'    => $t->message,
                'media_path' => ($hasMedia && !empty($t->media_url)) ? ltrim((string) $t->media_url, '/') : null,
                'media_url'  => ($hasMedia && !empty($t->media_url)) ? asset(ltrim((string) $t->media_url, '/')) : null,
            ]);

        return response()->json(['templates' => $templates, 'table_ready' => true]);
    }

    public function saveQuickReply(Request $request): JsonResponse
    {
        if (!Schema::hasTable('tb_wa_quick_replies')) {
            return response()->json(['success' => false, 'message' => 'Tabel tb_wa_quick_replies belum tersedia. Jalankan php artisan migrate.'], 500);
        }

        $validated = $request->validate([
            'id'           => ['nullable', 'integer'],
            'shortcut'     => ['required', 'string', 'max:50'],
            'title'        => ['required', 'string', 'max:120'],
            'message'      => ['nullable', 'string', 'max:4096'],
            'image'        => ['nullable', 'image', 'max:5120'],
            'remove_image' => ['nullable'],
        ]);

        $shortcut = strtolower(preg_replace('/[^a-zA-Z0-9_-]/', '', ltrim(trim($validated['shortcut']), '/')));
        if ($shortcut === '') {
            return response()->json(['success' => false, 'message' => 'Shortcut hanya boleh berisi huruf, angka, garis bawah, atau strip.'], 422);
        }

        $exists = DB::table('tb_wa_quick_replies')
            ->where('shortcut', $shortcut)
            ->when(!empty($validated['id']), fn ($q) => $q->where('id', '!=', $validated['id']))
            ->exists();

        if ($exists) {
            return response()->json(['success' => false, 'message' => "Shortcut /{$shortcut} sudah digunakan."], 422);
        }

        $hasMediaCol = Schema::hasColumn('tb_wa_quick_replies', 'media_url');
        $newMediaPath = null;
        $removeImage = filter_var($request->input('remove_image', false), FILTER_VALIDATE_BOOLEAN);

        if ($hasMediaCol && $request->hasFile('image')) {
            $img = $request->file('image');
            $ext = strtolower($img->getClientOriginalExtension() ?: 'jpg');
            $dir = public_path('uploads/wa_templates');
            if (!is_dir($dir)) {
                @mkdir($dir, 0775, true);
            }
            $filename = 'tpl_' . $shortcut . '_' . time() . '.' . $ext;
            $img->move($dir, $filename);
            $newMediaPath = 'uploads/wa_templates/' . $filename;
        }

        $msgText = trim((string) ($validated['message'] ?? ''));
        if ($msgText === '' && !$newMediaPath && empty($validated['id'])) {
            return response()->json(['success' => false, 'message' => 'Isi pesan atau gambar template wajib diisi.'], 422);
        }

        if (!empty($validated['id'])) {
            $update = [
                'shortcut'   => $shortcut,
                'title'      => trim($validated['title']),
                'message'    => $msgText,
                'updated_at' => now(),
            ];
            if ($hasMediaCol) {
                if ($newMediaPath) {
                    $update['media_url'] = $newMediaPath;
                } elseif ($removeImage) {
                    $update['media_url'] = null;
                }
            }
            DB::table('tb_wa_quick_replies')->where('id', $validated['id'])->update($update);
        } else {
            $insert = [
                'shortcut'   => $shortcut,
                'title'      => trim($validated['title']),
                'message'    => $msgText,
                'created_at' => now(),
                'updated_at' => now(),
            ];
            if ($hasMediaCol) {
                $insert['media_url'] = $newMediaPath;
            }
            DB::table('tb_wa_quick_replies')->insert($insert);
        }

        return response()->json(['success' => true]);
    }

    public function deleteQuickReply(int $id): JsonResponse
    {
        if (!Schema::hasTable('tb_wa_quick_replies')) {
            return response()->json(['success' => false, 'message' => 'Tabel belum tersedia.'], 500);
        }

        DB::table('tb_wa_quick_replies')->where('id', $id)->delete();

        return response()->json(['success' => true]);
    }

    public function mediaGallery(Request $request): JsonResponse
    {
        if (!Schema::hasTable('tb_wa_messages')) {
            return response()->json(['items' => []]);
        }

        $direction = (string) $request->query('direction', 'all');
        $search = trim((string) $request->query('q', ''));

        $q = DB::table('tb_wa_messages')
            ->whereNotNull('media_url')
            ->where('media_url', '!=', '');

        if (in_array($direction, ['inbound', 'outbound'], true)) {
            $q->where('direction', $direction);
        }

        $rows = $q->orderByDesc('message_at')
            ->orderByDesc('id')
            ->limit(120)
            ->get(['id', 'wa_number', 'contact_name', 'direction', 'message_type', 'body', 'media_url', 'message_at']);

        $customerMap = $this->matchCustomersByPhone($rows->pluck('wa_number')->unique()->all());

        $items = $rows->map(function ($m) use ($customerMap) {
            $cust = $customerMap[$m->wa_number] ?? null;
            $dt = $m->message_at ? Carbon::parse($m->message_at) : null;
            return [
                'id'             => $m->id,
                'wa_number'      => $m->wa_number,
                'display_name'   => $cust->nama_pelanggan ?? $m->contact_name ?: ('+' . $m->wa_number),
                'nomor_internet' => $cust->nomor_internet ?? null,
                'direction'      => $m->direction,
                'message_type'   => $m->message_type,
                'body'           => (string) ($m->body ?? ''),
                'media_url'      => asset(ltrim((string) $m->media_url, '/')),
                'time'           => $dt ? $dt->format('d M H:i') : '',
            ];
        });

        if ($search !== '') {
            $needle = mb_strtolower($search);
            $items = $items->filter(fn ($it) => str_contains(mb_strtolower($it['display_name']), $needle)
                || str_contains($it['wa_number'], $needle)
                || str_contains(mb_strtolower((string) ($it['nomor_internet'] ?? '')), $needle)
                || str_contains(mb_strtolower($it['body']), $needle)
            )->values();
        }

        return response()->json(['items' => $items->values()]);
    }

    public function deleteMedia(int $id): JsonResponse
    {
        if (!Schema::hasTable('tb_wa_messages')) {
            return response()->json(['success' => false, 'message' => 'Tabel tidak tersedia.'], 500);
        }

        $msg = DB::table('tb_wa_messages')->where('id', $id)->first();
        if (!$msg) {
            return response()->json(['success' => false, 'message' => 'Media tidak ditemukan.'], 404);
        }

        $rel = ltrim((string) ($msg->media_url ?? ''), '/');
        if ($rel !== '' && str_starts_with($rel, 'uploads/') && !str_starts_with($rel, 'uploads/wa_templates/') && !str_contains($rel, '..')) {
            $fullPath = public_path($rel);
            if (is_file($fullPath)) {
                @unlink($fullPath);
            }
        }

        $update = [
            'media_url'  => null,
            'updated_at' => now(),
        ];
        if (trim((string) ($msg->body ?? '')) === '') {
            $update['body'] = '[Media dihapus]';
        }

        DB::table('tb_wa_messages')->where('id', $id)->update($update);

        return response()->json(['success' => true]);
    }

    public static function ensureAutoReplyTable(): void
    {
        if (Schema::hasTable('tb_wa_auto_reply_settings')) {
            return;
        }

        Schema::create('tb_wa_auto_reply_settings', function ($table) {
            $table->charset = 'utf8mb4';
            $table->collation = 'utf8mb4_unicode_ci';
            $table->id();
            $table->boolean('welcome_enabled')->default(false);
            $table->text('welcome_message')->nullable();
            $table->unsignedSmallInteger('welcome_cooldown_hours')->default(24);
            $table->boolean('away_enabled')->default(false);
            $table->text('away_message')->nullable();
            $table->string('work_days', 30)->default('1,2,3,4,5,6');
            $table->string('work_start', 5)->default('08:00');
            $table->string('work_end', 5)->default('17:00');
            $table->unsignedSmallInteger('away_cooldown_hours')->default(6);
            $table->timestamps();
        });
    }

    public static function getAutoReplySettings(): object
    {
        $default = [
            'id'                     => 1,
            'welcome_enabled'        => false,
            'welcome_message'        => "Halo *{nama}*,\nSelamat datang di layanan pelanggan *PT Media Solusi Network*.\nAda yang bisa kami bantu hari ini? Tim kami akan segera membalas pesan Anda.",
            'welcome_cooldown_hours' => 24,
            'away_enabled'           => false,
            'away_message'           => "Halo *{nama}*, terima kasih telah menghubungi *PT Media Solusi Network*.\nSaat ini kami sedang di luar jam operasional ({jam_operasional}).\nPesan Anda sudah kami terima dan akan segera kami balas pada jam kerja berikutnya.",
            'work_days'              => '1,2,3,4,5,6',
            'work_start'             => '08:00',
            'work_end'               => '17:00',
            'away_cooldown_hours'    => 6,
            'created_at'             => now(),
            'updated_at'             => now(),
        ];

        try {
            $arr = Cache::remember('ims_wa_auto_reply_settings_v2', 300, function () use ($default) {
                self::ensureAutoReplyTable();

                $row = DB::table('tb_wa_auto_reply_settings')->where('id', 1)->first();
                if (!$row) {
                    DB::table('tb_wa_auto_reply_settings')->insertOrIgnore($default);
                    $row = DB::table('tb_wa_auto_reply_settings')->where('id', 1)->first();
                }

                return $row ? (array) $row : $default;
            });

            return is_array($arr) ? (object) $arr : (object) $default;
        } catch (\Throwable $e) {
            Log::warning('getAutoReplySettings fallback: ' . $e->getMessage());
            return (object) $default;
        }
    }

    public static function formatWorkSchedule(string $workDaysCsv, string $workStart, string $workEnd): string
    {
        $dayNames = [1 => 'Senin', 2 => 'Selasa', 3 => 'Rabu', 4 => 'Kamis', 5 => 'Jumat', 6 => 'Sabtu', 7 => 'Minggu'];
        $days = array_values(array_unique(array_filter(array_map('intval', explode(',', $workDaysCsv)), fn ($d) => isset($dayNames[$d]))));
        sort($days);

        if (empty($days)) {
            $dayLabel = 'Setiap Hari';
        } elseif (count($days) === 7) {
            $dayLabel = 'Senin–Minggu';
        } elseif ($days === range($days[0], $days[count($days) - 1]) && count($days) >= 3) {
            $dayLabel = $dayNames[$days[0]] . '–' . $dayNames[$days[count($days) - 1]];
        } else {
            $dayLabel = implode(', ', array_map(fn ($d) => $dayNames[$d], $days));
        }

        return "{$dayLabel}, {$workStart}–{$workEnd} WIB";
    }

    public function getAutoReply(): JsonResponse
    {
        try {
            $cfg = self::getAutoReplySettings();
            $now = now('Asia/Jakarta');
            $days = array_values(array_filter(array_map('intval', explode(',', (string) ($cfg->work_days ?? '1,2,3,4,5,6')))));
            $workStart = (string) ($cfg->work_start ?? '08:00');
            $workEnd = (string) ($cfg->work_end ?? '17:00');
            $currHm = $now->format('H:i');
            $inTimeRange = $workStart <= $workEnd
                ? ($currHm >= $workStart && $currHm < $workEnd)
                : ($currHm >= $workStart || $currHm < $workEnd);
            $isWithinHours = in_array((int) $now->dayOfWeekIso, $days, true) && $inTimeRange;

            return response()->json([
                'settings' => [
                    'welcome_enabled'        => (bool) ($cfg->welcome_enabled ?? false),
                    'welcome_message'        => (string) ($cfg->welcome_message ?? ''),
                    'welcome_cooldown_hours' => (int) ($cfg->welcome_cooldown_hours ?? 24),
                    'away_enabled'           => (bool) ($cfg->away_enabled ?? false),
                    'away_message'           => (string) ($cfg->away_message ?? ''),
                    'work_days'              => $days,
                    'work_start'             => $workStart,
                    'work_end'               => $workEnd,
                    'away_cooldown_hours'    => (int) ($cfg->away_cooldown_hours ?? 6),
                ],
                'server_time'     => $now->format('H:i'),
                'is_within_hours' => $isWithinHours,
                'schedule_label'  => self::formatWorkSchedule((string) ($cfg->work_days ?? '1,2,3,4,5,6'), $workStart, $workEnd),
            ]);
        } catch (\Throwable $e) {
            Log::error('WhatsAppChatController getAutoReply error: ' . $e->getMessage());
            return response()->json([
                'error'   => $e->getMessage(),
                'message' => 'Gagal memuat pengaturan Auto-Reply.',
            ], 500);
        }
    }

    public function saveAutoReply(Request $request): JsonResponse
    {
        self::ensureAutoReplyTable();

        $validated = $request->validate([
            'welcome_enabled'        => ['required', 'boolean'],
            'welcome_message'        => ['nullable', 'string', 'max:2000'],
            'welcome_cooldown_hours' => ['required', 'integer', 'min:0', 'max:720'],
            'away_enabled'           => ['required', 'boolean'],
            'away_message'           => ['nullable', 'string', 'max:2000'],
            'work_days'              => ['array'],
            'work_days.*'            => ['integer', 'min:1', 'max:7'],
            'work_start'             => ['required', 'regex:/^\d{2}:\d{2}$/'],
            'work_end'               => ['required', 'regex:/^\d{2}:\d{2}$/'],
            'away_cooldown_hours'    => ['required', 'integer', 'min:1', 'max:168'],
        ]);

        $days = array_values(array_unique(array_map('intval', $validated['work_days'] ?? [])));
        sort($days);

        $payload = [
            'welcome_enabled'        => (bool) $validated['welcome_enabled'],
            'welcome_message'        => trim((string) ($validated['welcome_message'] ?? '')),
            'welcome_cooldown_hours' => (int) $validated['welcome_cooldown_hours'],
            'away_enabled'           => (bool) $validated['away_enabled'],
            'away_message'           => trim((string) ($validated['away_message'] ?? '')),
            'work_days'              => implode(',', $days),
            'work_start'             => $validated['work_start'],
            'work_end'               => $validated['work_end'],
            'away_cooldown_hours'    => (int) $validated['away_cooldown_hours'],
            'updated_at'             => now(),
        ];

        if (DB::table('tb_wa_auto_reply_settings')->where('id', 1)->exists()) {
            DB::table('tb_wa_auto_reply_settings')->where('id', 1)->update($payload);
        } else {
            $payload['id'] = 1;
            $payload['created_at'] = now();
            DB::table('tb_wa_auto_reply_settings')->insert($payload);
        }

        Cache::forget('ims_wa_auto_reply_settings_v1');
        Cache::forget('ims_wa_auto_reply_settings_v2');

        return $this->getAutoReply();
    }

    public function contactProfile(string $waNumber): JsonResponse
    {
        $clean = preg_replace('/[^0-9]/', '', $waNumber);
        if ($clean === '') {
            return response()->json(['error' => 'Nomor tidak valid'], 422);
        }

        $customerMap = $this->matchCustomersByPhone([$clean]);
        $matched = $customerMap[$clean] ?? null;
        $nomorInternet = $matched->nomor_internet ?? null;

        $waProfileName = null;
        $totalMessages = 0;
        $firstMessageAt = null;
        $mediaTotal = 0;
        $mediaItems = [];

        if (Schema::hasTable('tb_wa_messages')) {
            $waProfileName = DB::table('tb_wa_messages')
                ->where('wa_number', $clean)
                ->whereNotNull('contact_name')
                ->where('contact_name', '!=', '')
                ->orderByDesc('id')
                ->value('contact_name');

            $statsRow = DB::table('tb_wa_messages')
                ->where('wa_number', $clean)
                ->selectRaw('COUNT(*) as total, MIN(message_at) as first_at')
                ->first();
            $totalMessages = (int) ($statsRow->total ?? 0);
            $firstMessageAt = !empty($statsRow->first_at)
                ? Carbon::parse($statsRow->first_at)->format('d M Y')
                : null;

            $mediaBase = DB::table('tb_wa_messages')
                ->where('wa_number', $clean)
                ->whereNotNull('media_url')
                ->where('media_url', '!=', '');

            $mediaTotal = (clone $mediaBase)->count();
            $mediaItems = (clone $mediaBase)
                ->orderByDesc('message_at')
                ->orderByDesc('id')
                ->limit(9)
                ->get(['id', 'media_url', 'message_type', 'body', 'direction', 'message_at'])
                ->map(fn ($m) => [
                    'id'           => $m->id,
                    'media_url'    => asset(ltrim((string) $m->media_url, '/')),
                    'message_type' => $m->message_type,
                    'body'         => (string) ($m->body ?? ''),
                    'direction'    => $m->direction,
                    'time'         => $m->message_at ? Carbon::parse($m->message_at)->format('d M H:i') : '',
                ])
                ->values()
                ->all();
        }

        $customerInfo = null;
        $billingInfo = ['unpaid_count' => 0, 'recent' => []];

        if ($nomorInternet) {
            $paket = $matched->nama_kategori_bandwith ?? null;
            $alamat = null;
            $status = null;

            try {
                if (Schema::hasTable('view_batchjob')) {
                    $vCols = Schema::getColumnListing('view_batchjob');
                    $select = ['nomor_internet'];
                    foreach (['nama_kategori_bandwith', 'alamat_pasang', 'alamat_p', 'alamat', 'desc_status_layanan', 'status_layanan', 'status_pelanggan', 'email'] as $c) {
                        if (in_array($c, $vCols, true)) {
                            $select[] = $c;
                        }
                    }
                    $vRow = DB::table('view_batchjob')->where('nomor_internet', $nomorInternet)->select($select)->first();
                    if ($vRow) {
                        $paket = $vRow->nama_kategori_bandwith ?? $paket;
                        $alamat = $vRow->alamat_pasang ?? $vRow->alamat_p ?? $vRow->alamat ?? null;
                        $status = $vRow->desc_status_layanan ?? $vRow->status_layanan ?? $vRow->status_pelanggan ?? null;
                    }
                }
            } catch (\Throwable $e) {
                Log::warning('WhatsAppChatController contactProfile view_batchjob error: ' . $e->getMessage());
            }

            $customerInfo = [
                'nomor_internet' => $nomorInternet,
                'nama'           => $matched->nama_pelanggan ?? $waProfileName ?? ('+' . $clean),
                'paket'          => $paket,
                'alamat'         => $alamat,
                'status'         => $status,
            ];

            try {
                if (Schema::hasTable('trx_billing_layanan')) {
                    $billingInfo['unpaid_count'] = DB::table('trx_billing_layanan')
                        ->where('nomor_internet', $nomorInternet)
                        ->where('status_bill_lay', '!=', '15')
                        ->count();

                    $invQuery = DB::table('trx_billing_layanan as b')
                        ->where('b.nomor_internet', $nomorInternet)
                        ->orderByDesc('b.tahun_tagihan')
                        ->orderByDesc('b.bulan_tagihan')
                        ->limit(4);

                    if (Schema::hasTable('m_status_billing_layanan')) {
                        $invQuery->leftJoin('m_status_billing_layanan as st', 'st.status_bill_lay', '=', 'b.status_bill_lay')
                            ->select('b.kode_billing_layanan', 'b.periode_tagihan', 'b.bulan_tagihan', 'b.tahun_tagihan', 'b.total_layanan', 'b.status_bill_lay', DB::raw("COALESCE(st.desc_bill_lay, '') as status_label"));
                    } else {
                        $invQuery->select('b.kode_billing_layanan', 'b.periode_tagihan', 'b.bulan_tagihan', 'b.tahun_tagihan', 'b.total_layanan', 'b.status_bill_lay', DB::raw("'' as status_label"));
                    }

                    $billingInfo['recent'] = $invQuery->get()->map(fn ($inv) => [
                        'kode_billing' => $inv->kode_billing_layanan,
                        'periode'      => $inv->periode_tagihan ?: ($inv->bulan_tagihan . '/' . $inv->tahun_tagihan),
                        'total'        => (float) ($inv->total_layanan ?? 0),
                        'is_paid'      => (string) $inv->status_bill_lay === '15',
                        'status_label' => (string) $inv->status_bill_lay === '15' ? 'Lunas' : ($inv->status_label ?: 'Belum Bayar'),
                    ])->values()->all();
                }
            } catch (\Throwable $e) {
                Log::warning('WhatsAppChatController contactProfile billing error: ' . $e->getMessage());
            }
        }

        return response()->json([
            'wa_number'       => $clean,
            'display_name'    => $matched->nama_pelanggan ?? $waProfileName ?: ('+' . $clean),
            'wa_profile_name' => $waProfileName,
            'nomor_internet'  => $nomorInternet,
            'is_manual_link'  => !empty($matched->is_manual_link),
            'customer'        => $customerInfo,
            'billing'         => $billingInfo,
            'media'           => [
                'total' => $mediaTotal,
                'items' => $mediaItems,
            ],
            'stats'           => [
                'total_messages'   => $totalMessages,
                'first_message_at' => $firstMessageAt,
            ],
        ]);
    }

    public function pushVapidKey(WebPushService $webPush): JsonResponse
    {
        $keys = $webPush->getVapidKeys();
        if (!$keys) {
            return response()->json(['public_key' => null], 500);
        }

        return response()->json(['public_key' => $keys['public_key']]);
    }

    public function pushSubscribe(Request $request, WebPushService $webPush): JsonResponse
    {
        $validated = $request->validate([
            'endpoint'    => ['required', 'url', 'max:2000'],
            'keys.p256dh' => ['required', 'string', 'max:255'],
            'keys.auth'   => ['required', 'string', 'max:255'],
        ]);

        $user = Auth::user();
        $userId = $user ? (string) ($user->kode_pengguna ?? $user->id ?? '') : null;

        $webPush->saveSubscription(
            $validated['endpoint'],
            $validated['keys']['p256dh'],
            $validated['keys']['auth'],
            $userId,
            $request->userAgent()
        );

        return response()->json(['success' => true]);
    }

    public function pushUnsubscribe(Request $request, WebPushService $webPush): JsonResponse
    {
        $endpoint = (string) $request->input('endpoint', '');
        if ($endpoint !== '') {
            $webPush->removeSubscription($endpoint);
        }

        return response()->json(['success' => true]);
    }

    public function pushTest(WebPushService $webPush): JsonResponse
    {
        $res = $webPush->sendToAll(
            'Push Background IMS Aktif',
            'Tes Web Push dari server berhasil! Notifikasi tetap masuk ke HP & Desktop walau aplikasi ditutup.',
            '/admin/whatsapp-chat',
            'ims-wa-test-' . time()
        );

        return response()->json([
            'success'    => $res['sent'] > 0,
            'sent'       => $res['sent'],
            'total'      => $res['total'],
            'last_http'  => $res['last_http'],
            'last_error' => $res['last_error'],
        ]);
    }

    public static function ensureContactLinksTable(): void
    {
        if (Schema::hasTable('tb_wa_contact_links')) {
            return;
        }

        Schema::create('tb_wa_contact_links', function ($table) {
            $table->id();
            $table->string('wa_number', 32)->unique();
            $table->string('nomor_internet', 64)->index();
            $table->string('nama_pelanggan', 180)->nullable();
            $table->timestamps();
        });
    }

    public function searchCustomers(Request $request): JsonResponse
    {
        $q = trim((string) $request->query('q', ''));
        if ($q === '') {
            return response()->json(['customers' => []]);
        }

        $results = collect();

        try {
            if (Schema::hasTable('view_batchjob')) {
                $cols = Schema::getColumnListing('view_batchjob');
                $nameCol = collect(['nama_pelanggan', 'nama_penduduk', 'nama_p', 'nama'])->first(fn ($c) => in_array($c, $cols, true));
                if ($nameCol) {
                    $select = ['nomor_internet', "{$nameCol} as nama_pelanggan"];
                    foreach (['nomor_hp', 'nama_kategori_bandwith', 'alamat_pasang', 'alamat_p'] as $c) {
                        if (in_array($c, $cols, true)) {
                            $select[] = $c;
                        }
                    }

                    $results = DB::table('view_batchjob')
                        ->where(function ($query) use ($q, $nameCol, $cols) {
                            $query->where('nomor_internet', 'like', "%{$q}%")
                                ->orWhere($nameCol, 'like', "%{$q}%");
                            if (in_array('nomor_hp', $cols, true)) {
                                $query->orWhere('nomor_hp', 'like', "%{$q}%");
                            }
                        })
                        ->select($select)
                        ->orderBy($nameCol)
                        ->limit(12)
                        ->get()
                        ->map(fn ($r) => [
                            'nomor_internet' => $r->nomor_internet,
                            'nama_pelanggan' => $r->nama_pelanggan ?: $r->nomor_internet,
                            'nomor_hp'       => $r->nomor_hp ?? null,
                            'paket'          => $r->nama_kategori_bandwith ?? null,
                            'alamat'         => $r->alamat_pasang ?? $r->alamat_p ?? null,
                        ]);
                }
            }
        } catch (\Throwable $e) {
            Log::warning('WhatsAppChatController searchCustomers view_batchjob error: ' . $e->getMessage());
        }

        if ($results->isEmpty() && Schema::hasTable('trx_batchjob_register')) {
            try {
                $regCols = Schema::getColumnListing('trx_batchjob_register');
                $regNameCol = collect(['nama_pelanggan', 'nama_p', 'nama'])->first(fn ($c) => in_array($c, $regCols, true));
                $mpOk = Schema::hasTable('m_pelanggan') && in_array('nik_penduduk', $regCols, true);

                $query = DB::table('trx_batchjob_register as reg');
                $select = ['reg.nomor_internet'];
                if ($mpOk) {
                    $mpCols = Schema::getColumnListing('m_pelanggan');
                    $mpNameCol = collect(['nama_penduduk', 'nama_pelanggan', 'nama_p', 'nama'])->first(fn ($c) => in_array($c, $mpCols, true));
                    $query->leftJoin('m_pelanggan as mp', 'mp.nik_penduduk', '=', 'reg.nik_penduduk');
                    if ($mpNameCol && $regNameCol) {
                        $select[] = DB::raw("COALESCE(NULLIF(mp.{$mpNameCol}, ''), reg.{$regNameCol}, reg.nomor_internet) as nama_pelanggan");
                    } elseif ($mpNameCol) {
                        $select[] = "mp.{$mpNameCol} as nama_pelanggan";
                    } elseif ($regNameCol) {
                        $select[] = "reg.{$regNameCol} as nama_pelanggan";
                    }
                    if (in_array('nomor_hp', $mpCols, true)) {
                        $select[] = 'mp.nomor_hp';
                    }
                } elseif ($regNameCol) {
                    $select[] = "reg.{$regNameCol} as nama_pelanggan";
                }

                $rows = $query->where(function ($w) use ($q, $regNameCol, $mpOk) {
                    $w->where('reg.nomor_internet', 'like', "%{$q}%");
                    if ($regNameCol) {
                        $w->orWhere("reg.{$regNameCol}", 'like', "%{$q}%");
                    }
                    if ($mpOk) {
                        $w->orWhere('mp.nama_penduduk', 'like', "%{$q}%")
                          ->orWhere('mp.nomor_hp', 'like', "%{$q}%");
                    }
                })
                ->select($select)
                ->limit(12)
                ->get()
                ->map(fn ($r) => [
                    'nomor_internet' => $r->nomor_internet,
                    'nama_pelanggan' => $r->nama_pelanggan ?? $r->nomor_internet,
                    'nomor_hp'       => $r->nomor_hp ?? null,
                    'paket'          => null,
                    'alamat'         => null,
                ]);

                $results = $rows;
            } catch (\Throwable $e) {
                Log::warning('WhatsAppChatController searchCustomers register fallback error: ' . $e->getMessage());
            }
        }

        return response()->json(['customers' => $results->values()]);
    }

    public function linkCustomer(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'wa_number'      => ['required', 'string', 'max:32'],
            'nomor_internet' => ['required', 'string', 'max:64'],
        ]);

        $waClean = preg_replace('/[^0-9]/', '', $validated['wa_number']);
        $nomorInternet = trim($validated['nomor_internet']);
        if ($waClean === '' || $nomorInternet === '') {
            return response()->json(['success' => false, 'message' => 'Data tidak valid.'], 422);
        }

        $namaPelanggan = null;
        if (Schema::hasTable('view_batchjob')) {
            $cols = Schema::getColumnListing('view_batchjob');
            $nameCol = collect(['nama_pelanggan', 'nama_penduduk', 'nama_p', 'nama'])->first(fn ($c) => in_array($c, $cols, true));
            if ($nameCol) {
                $namaPelanggan = DB::table('view_batchjob')->where('nomor_internet', $nomorInternet)->value($nameCol);
            }
        }
        if (!$namaPelanggan && Schema::hasTable('trx_batchjob_register')) {
            $namaPelanggan = DB::table('trx_batchjob_register')->where('nomor_internet', $nomorInternet)->value('nama_pelanggan');
        }

        self::ensureContactLinksTable();
        $exists = DB::table('tb_wa_contact_links')->where('wa_number', $waClean)->exists();
        $data = [
            'nomor_internet' => $nomorInternet,
            'nama_pelanggan' => $namaPelanggan,
            'updated_at'     => now(),
        ];

        if ($exists) {
            DB::table('tb_wa_contact_links')->where('wa_number', $waClean)->update($data);
        } else {
            $data['wa_number'] = $waClean;
            $data['created_at'] = now();
            DB::table('tb_wa_contact_links')->insert($data);
        }

        return response()->json([
            'success'        => true,
            'nomor_internet' => $nomorInternet,
            'nama_pelanggan' => $namaPelanggan ?: $nomorInternet,
        ]);
    }

    public function unlinkCustomer(string $waNumber): JsonResponse
    {
        $waClean = preg_replace('/[^0-9]/', '', $waNumber);
        if ($waClean !== '' && Schema::hasTable('tb_wa_contact_links')) {
            DB::table('tb_wa_contact_links')->where('wa_number', $waClean)->delete();
        }

        return response()->json(['success' => true]);
    }

    protected function formatWaDateLabel(?Carbon $dt): string
    {
        if (!$dt) {
            return '';
        }
        $tz = config('app.timezone', 'Asia/Jakarta');
        $local = $dt->copy()->timezone($tz);
        $today = now($tz)->startOfDay();
        $dayStart = $local->copy()->startOfDay();
        $diffDays = (int) $dayStart->diffInDays($today, false);

        if ($diffDays === 0) {
            return 'Hari Ini';
        }
        if ($diffDays === 1) {
            return 'Kemarin';
        }
        if ($diffDays > 1 && $diffDays < 7) {
            return $local->locale('id')->translatedFormat('l');
        }

        return $local->locale('id')->translatedFormat('d M Y');
    }

    protected static function ensureReplyColumn(): void
    {
        if (Cache::get('wa_chat_reply_col_ready')) {
            return;
        }
        if (Schema::hasTable('tb_wa_messages') && !Schema::hasColumn('tb_wa_messages', 'reply_to_id')) {
            Schema::table('tb_wa_messages', function ($table) {
                $table->unsignedBigInteger('reply_to_id')->nullable()->after('meta_message_id');
            });
        }
        Cache::put('wa_chat_reply_col_ready', true, 86400);
    }

    protected static function ensureChatStatesTable(): void
    {
        if (Cache::get('wa_chat_states_schema_ready')) {
            return;
        }
        if (Schema::hasTable('tb_wa_chat_states')) {
            if (!Schema::hasColumn('tb_wa_chat_states', 'is_blocked')) {
                Schema::table('tb_wa_chat_states', function ($table) {
                    $table->boolean('is_blocked')->default(false)->after('is_muted');
                });
            }
            Cache::put('wa_chat_states_schema_ready', true, 86400);
            return;
        }
        Schema::create('tb_wa_chat_states', function ($table) {
            $table->string('wa_number', 32)->primary();
            $table->boolean('is_pinned')->default(false);
            $table->timestamp('pinned_at')->nullable();
            $table->boolean('is_muted')->default(false);
            $table->boolean('is_blocked')->default(false);
            $table->boolean('marked_unread')->default(false);
            $table->timestamps();
        });
        Cache::put('wa_chat_states_schema_ready', true, 86400);
    }

    protected function upsertChatState(string $waClean, array $attributes): void
    {
        self::ensureChatStatesTable();
        $exists = DB::table('tb_wa_chat_states')->where('wa_number', $waClean)->exists();
        $attributes['updated_at'] = now();
        if ($exists) {
            DB::table('tb_wa_chat_states')->where('wa_number', $waClean)->update($attributes);
        } else {
            $attributes['wa_number'] = $waClean;
            $attributes['created_at'] = now();
            DB::table('tb_wa_chat_states')->insert($attributes);
        }
    }

    public function togglePin(string $waNumber): JsonResponse
    {
        $waClean = preg_replace('/[^0-9]/', '', $waNumber);
        if ($waClean === '') {
            return response()->json(['success' => false], 422);
        }
        self::ensureChatStatesTable();
        $current = (bool) DB::table('tb_wa_chat_states')->where('wa_number', $waClean)->value('is_pinned');
        $next = !$current;
        $this->upsertChatState($waClean, [
            'is_pinned' => $next ? 1 : 0,
            'pinned_at' => $next ? now() : null,
        ]);

        return response()->json(['success' => true, 'is_pinned' => $next]);
    }

    public function toggleMute(string $waNumber): JsonResponse
    {
        $waClean = preg_replace('/[^0-9]/', '', $waNumber);
        if ($waClean === '') {
            return response()->json(['success' => false], 422);
        }
        self::ensureChatStatesTable();
        $current = (bool) DB::table('tb_wa_chat_states')->where('wa_number', $waClean)->value('is_muted');
        $next = !$current;
        $this->upsertChatState($waClean, ['is_muted' => $next ? 1 : 0]);

        return response()->json(['success' => true, 'is_muted' => $next]);
    }

    public function toggleUnread(string $waNumber): JsonResponse
    {
        $waClean = preg_replace('/[^0-9]/', '', $waNumber);
        if ($waClean === '') {
            return response()->json(['success' => false], 422);
        }
        self::ensureChatStatesTable();
        $hasRealUnread = Schema::hasTable('tb_wa_messages') && DB::table('tb_wa_messages')
            ->where('wa_number', $waClean)
            ->where('direction', 'inbound')
            ->where('is_read', 0)
            ->exists();
        $markedUnread = (bool) DB::table('tb_wa_chat_states')->where('wa_number', $waClean)->value('marked_unread');

        if ($hasRealUnread || $markedUnread) {
            if (Schema::hasTable('tb_wa_messages')) {
                DB::table('tb_wa_messages')
                    ->where('wa_number', $waClean)
                    ->where('direction', 'inbound')
                    ->where('is_read', 0)
                    ->update(['is_read' => 1, 'updated_at' => now()]);
            }
            $this->upsertChatState($waClean, ['marked_unread' => 0]);
            $isUnread = false;
        } else {
            $this->upsertChatState($waClean, ['marked_unread' => 1]);
            $isUnread = true;
        }

        return response()->json(['success' => true, 'is_unread' => $isUnread]);
    }

    public function toggleBlock(string $waNumber): JsonResponse
    {
        $waClean = preg_replace('/[^0-9]/', '', $waNumber);
        if ($waClean === '') {
            return response()->json(['success' => false], 422);
        }
        self::ensureChatStatesTable();
        $current = (bool) DB::table('tb_wa_chat_states')->where('wa_number', $waClean)->value('is_blocked');
        $next = !$current;
        $this->upsertChatState($waClean, ['is_blocked' => $next ? 1 : 0]);

        return response()->json(['success' => true, 'is_blocked' => $next]);
    }

    public function deleteConversation(string $waNumber): JsonResponse
    {
        $waClean = preg_replace('/[^0-9]/', '', $waNumber);
        if ($waClean === '') {
            return response()->json(['success' => false], 422);
        }
        if (Schema::hasTable('tb_wa_messages')) {
            DB::table('tb_wa_messages')->where('wa_number', $waClean)->delete();
        }
        if (Schema::hasTable('tb_wa_chat_states')) {
            DB::table('tb_wa_chat_states')->where('wa_number', $waClean)->delete();
        }

        return response()->json(['success' => true]);
    }

    protected function matchCustomersByPhone(array $waNumbers): array
    {
        if (empty($waNumbers)) {
            return [];
        }

        $cores = [];
        foreach ($waNumbers as $wa) {
            $clean = preg_replace('/[^0-9]/', '', (string) $wa);
            if ($clean === '') {
                continue;
            }
            $core = str_starts_with($clean, '62')
                ? substr($clean, 2)
                : (str_starts_with($clean, '0') ? substr($clean, 1) : $clean);
            if (strlen($core) >= 8) {
                $cores[$clean] = $core;
            }
        }

        if (empty($cores)) {
            return [];
        }

        $cleanSql = fn (string $col) => "REPLACE(REPLACE(REPLACE(REPLACE(TRIM({$col}), '-', ''), ' ', ''), '+', ''), '.', '')";
        $map = [];

        // Prioritas 0: Kontak yang ditandai manual oleh admin
        try {
            if (Schema::hasTable('tb_wa_contact_links')) {
                $links = DB::table('tb_wa_contact_links')
                    ->whereIn('wa_number', array_keys($cores))
                    ->get(['wa_number', 'nomor_internet', 'nama_pelanggan']);
                foreach ($links as $lk) {
                    $map[$lk->wa_number] = (object) [
                        'nomor_internet'         => $lk->nomor_internet,
                        'nama_pelanggan'         => $lk->nama_pelanggan ?: $lk->nomor_internet,
                        'nomor_hp'               => $lk->wa_number,
                        'nama_kategori_bandwith' => null,
                        'is_manual_link'         => true,
                    ];
                }
            }
        } catch (\Throwable $e) {
            Log::warning('WhatsAppChatController contact links error: ' . $e->getMessage());
        }

        $remainingCores = array_diff_key($cores, $map);
        if (empty($remainingCores)) {
            return $map;
        }

        try {
            if (Schema::hasTable('view_batchjob') && Schema::hasColumn('view_batchjob', 'nomor_hp')) {
                $vbCols = Schema::getColumnListing('view_batchjob');
                $nameCol = collect(['nama_pelanggan', 'nama_penduduk', 'nama_p', 'nama'])->first(fn ($c) => in_array($c, $vbCols));
                $hasHp2 = in_array('nomor_hp_2', $vbCols);

                if ($nameCol) {
                    $select = ['nomor_hp', "{$nameCol} as nama_pelanggan"];
                    if ($hasHp2) {
                        $select[] = 'nomor_hp_2';
                    }
                    if (in_array('nomor_internet', $vbCols)) {
                        $select[] = 'nomor_internet';
                    }
                    if (in_array('nama_kategori_bandwith', $vbCols)) {
                        $select[] = 'nama_kategori_bandwith';
                    }

                    $customers = DB::table('view_batchjob')
                        ->where(function ($q) use ($cores, $cleanSql, $hasHp2) {
                            foreach ($cores as $core) {
                                $q->orWhereRaw($cleanSql('nomor_hp') . ' LIKE ?', ['%' . $core . '%']);
                                if ($hasHp2) {
                                    $q->orWhereRaw($cleanSql('nomor_hp_2') . ' LIKE ?', ['%' . $core . '%']);
                                }
                            }
                        })
                        ->select($select)
                        ->get();

                    foreach ($customers as $c) {
                        $digits1 = preg_replace('/[^0-9]/', '', (string) ($c->nomor_hp ?? ''));
                        $digits2 = preg_replace('/[^0-9]/', '', (string) ($c->nomor_hp_2 ?? ''));
                        foreach ($cores as $waClean => $core) {
                            if (!isset($map[$waClean]) && (str_contains($digits1, $core) || ($digits2 !== '' && str_contains($digits2, $core)))) {
                                $map[$waClean] = (object) [
                                    'nomor_internet'         => $c->nomor_internet ?? null,
                                    'nama_pelanggan'         => $c->nama_pelanggan ?? null,
                                    'nomor_hp'               => $c->nomor_hp ?? null,
                                    'nama_kategori_bandwith' => $c->nama_kategori_bandwith ?? null,
                                ];
                            }
                        }
                    }
                }
            }
        } catch (\Throwable $e) {
            Log::warning('WhatsAppChatController view_batchjob match error: ' . $e->getMessage());
        }

        // Fallback ke m_pelanggan (nama_penduduk, nomor_hp, nomor_hp_2) + trx_batchjob_register
        $unmatched = array_diff_key($cores, $map);
        try {
            if (!empty($unmatched) && Schema::hasTable('m_pelanggan') && Schema::hasColumn('m_pelanggan', 'nomor_hp')) {
                $mpCols = Schema::getColumnListing('m_pelanggan');
                $mpNameCol = collect(['nama_penduduk', 'nama_pelanggan', 'nama_p', 'nama'])->first(fn ($c) => in_array($c, $mpCols));
                $mpHasHp2 = in_array('nomor_hp_2', $mpCols);
                $canJoinReg = in_array('nik_penduduk', $mpCols) && Schema::hasTable('trx_batchjob_register');

                if ($mpNameCol) {
                    $qMp = DB::table('m_pelanggan as mp');
                    $mpSelect = ['mp.nomor_hp', "mp.{$mpNameCol} as nama_pelanggan"];
                    if ($mpHasHp2) {
                        $mpSelect[] = 'mp.nomor_hp_2';
                    }
                    if ($canJoinReg) {
                        $qMp->leftJoin('trx_batchjob_register as reg', 'reg.nik_penduduk', '=', 'mp.nik_penduduk');
                        $mpSelect[] = 'reg.nomor_internet';
                    }

                    $mpRows = $qMp
                        ->where(function ($q) use ($unmatched, $cleanSql, $mpHasHp2) {
                            foreach ($unmatched as $core) {
                                $q->orWhereRaw($cleanSql('mp.nomor_hp') . ' LIKE ?', ['%' . $core . '%']);
                                if ($mpHasHp2) {
                                    $q->orWhereRaw($cleanSql('mp.nomor_hp_2') . ' LIKE ?', ['%' . $core . '%']);
                                }
                            }
                        })
                        ->select($mpSelect)
                        ->get();

                    foreach ($mpRows as $mp) {
                        $digits1 = preg_replace('/[^0-9]/', '', (string) ($mp->nomor_hp ?? ''));
                        $digits2 = preg_replace('/[^0-9]/', '', (string) ($mp->nomor_hp_2 ?? ''));
                        foreach ($unmatched as $waClean => $core) {
                            if (!isset($map[$waClean]) && (str_contains($digits1, $core) || ($digits2 !== '' && str_contains($digits2, $core)))) {
                                $map[$waClean] = (object) [
                                    'nomor_internet'         => $mp->nomor_internet ?? null,
                                    'nama_pelanggan'         => $mp->nama_pelanggan,
                                    'nomor_hp'               => $mp->nomor_hp,
                                    'nama_kategori_bandwith' => null,
                                ];
                            }
                        }
                    }
                }
            }
        } catch (\Throwable $e) {
            Log::warning('WhatsAppChatController m_pelanggan match error: ' . $e->getMessage());
        }

        return $map;
    }
}
