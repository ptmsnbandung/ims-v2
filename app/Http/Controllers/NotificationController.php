<?php

namespace App\Http\Controllers;

use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Symfony\Component\HttpFoundation\StreamedResponse;

class NotificationController extends Controller
{
    protected static array $tablesCache = [];

    /**
     * Fast Schema Table Check with In-Memory Cache to eliminate network DB queries
     */
    protected function hasTableFast(string $table): bool
    {
        if (isset(self::$tablesCache[$table])) {
            return self::$tablesCache[$table];
        }
        return self::$tablesCache[$table] = Cache::remember('schema_tbl_' . $table, 3600, function () use ($table) {
            return Schema::hasTable($table);
        });
    }

    /**
     * Polling endpoint fallback untuk notifikasi baru saat browser tidak mendukung SSE.
     */
    public function poll(Request $request): JsonResponse
    {
        /** @var \App\Models\Pengguna|null $user */
        $user = $request->user();
        if (!$user) {
            return response()->json(['status' => 'unauthenticated', 'notifications' => []], 401);
        }

        $sinceTimestamp = $request->input('since');
        $tz = 'Asia/Jakarta';
        
        if (!empty($sinceTimestamp) && is_numeric($sinceTimestamp)) {
            $since = Carbon::createFromTimestamp((int) $sinceTimestamp, $tz);
        } else {
            $since = Carbon::now($tz)->subSeconds(30);
        }

        // Otomatis proses antrean Req. Unsuspend (status 18) jika ada dan belum diproses
        try {
            $hasReqUnsuspend = false;
            try {
                $hasReqUnsuspend = DB::table('view_suspend')->whereIn('status_suspend', ['18', 18])->exists();
            } catch (\Throwable $th) {}

            if (!$hasReqUnsuspend) {
                try {
                    $hasReqUnsuspend = DB::table('trx_suspend')->whereIn('status_suspend', ['18', 18])->exists();
                } catch (\Throwable $th) {}
            }

            if ($hasReqUnsuspend) {
                Cache::lock('auto_unsuspend_process_lock', 20)->get(function () {
                    app(\App\Services\Network\CustomerProvisioningService::class)->processAutoUnsuspendQueue();
                });
            } elseif (Cache::add('periodic_auto_unsuspend_check', true, 60)) {
                Cache::lock('auto_unsuspend_process_lock', 20)->get(function () {
                    app(\App\Services\Network\CustomerProvisioningService::class)->processAutoUnsuspendQueue();
                });
            }
        } catch (\Throwable $th) {}

        $notifications = $this->getRecentNotifications($user, $since);

        $waUnreadCount = 0;
        if (method_exists($user, 'canAccessWaChat') && $user->canAccessWaChat() && $this->hasTableFast('tb_wa_messages')) {
            try {
                $waUnreadCount = (int) DB::table('tb_wa_messages')
                    ->where('direction', 'inbound')
                    ->where('is_read', 0)
                    ->count();
            } catch (\Throwable $th) {}
        }

        return response()->json([
            'status' => 'success',
            'timestamp' => Carbon::now($tz)->timestamp,
            'notifications' => $notifications,
            'wa_unread_count' => $waUnreadCount,
        ]);
    }

    /**
     * Server-Sent Events (SSE) Stream endpoint untuk notifikasi real-time instan.
     * Menggunakan persistent HTTP stream dengan keep-alive heartbeat.
     */
    public function stream(Request $request): StreamedResponse
    {
        /** @var \App\Models\Pengguna|null $user */
        $user = $request->user();
        if (!$user) {
            abort(401, 'Unauthenticated');
        }

        // Segera tutup session lock agar request navigasi halaman lain tidak tertahan
        if (session()->isStarted()) {
            session()->save();
        }

        $tz = 'Asia/Jakarta';

        $response = new StreamedResponse(function () use ($user, $tz) {
            // Matikan output buffer bawaan agar stream langsung terkirim seketika
            while (ob_get_level() > 0) {
                ob_end_clean();
            }

            // Batasi durasi satu sesi stream max 40 detik
            // Browser EventSource otomatis reconnect dalam hitungan milidetik secara mulus
            // Pola ini mencegah memory leak dan memastikan PHP-FPM worker bergantian dengan sehat
            $startTime = time();
            $lastCheck = Carbon::now($tz)->subSeconds(15);

            while ((time() - $startTime) < 40) {
                if (connection_aborted()) {
                    break;
                }

                $now = Carbon::now($tz);
                $notifications = $this->getRecentNotifications($user, $lastCheck);

                if (!empty($notifications)) {
                    foreach ($notifications as $notif) {
                        echo "event: notification\n";
                        echo "data: " . json_encode($notif) . "\n\n";
                    }
                    if (ob_get_level() > 0) ob_flush();
                    flush();
                    $lastCheck = $now;
                } else {
                    // Kirim heartbeat ping agar koneksi tetap hidup
                    echo ": heartbeat\n\n";
                    if (ob_get_level() > 0) ob_flush();
                    flush();
                }

                // Cek data baru setiap 2 detik (real-time responsif)
                sleep(2);
            }
        });

        $response->headers->set('Content-Type', 'text/event-stream');
        $response->headers->set('Cache-Control', 'no-cache, no-transform');
        $response->headers->set('Connection', 'keep-alive');
        $response->headers->set('X-Accel-Buffering', 'no'); // Instruksikan Nginx agar tidak mem-buffer stream

        return $response;
    }

    /**
     * Kumpulan query pengecekan notifikasi berdasarkan role dan waktu.
     */
    public function getRecentNotifications($user, Carbon $since): array
    {
        $sinceFormatted = $since->format('Y-m-d H:i:s');
        $notifications = [];

        $isAdminOrDirektur = $user->isAdmin() || $user->isDirektur();
        $isNoc = $user->isNoc();
        $isTeknik = $user->isTeknik();
        $isFinance = $user->isFinance();

        // -------------------------------------------------------------
        // 1. TIKET GANGGUAN BARU -> DITUJUKAN UNTUK NOC, TEKNIK, ADMIN
        // -------------------------------------------------------------
        if (($isAdminOrDirektur || $isNoc || $isTeknik) && $this->hasTableFast('trx_tiket_gangguan')) {
            try {
                $newTickets = DB::table('trx_tiket_gangguan')
                    ->leftJoin('view_batchjob', 'trx_tiket_gangguan.nomor_internet', '=', 'view_batchjob.nomor_internet')
                    ->where('trx_tiket_gangguan.status', '11') // 11: Request Baru
                    ->where('trx_tiket_gangguan.date_create', '>=', $sinceFormatted)
                    ->select([
                        'trx_tiket_gangguan.tiket',
                        'trx_tiket_gangguan.nomor_internet',
                        'trx_tiket_gangguan.keluhan',
                        'trx_tiket_gangguan.kat_tiket',
                        'trx_tiket_gangguan.date_create',
                        'view_batchjob.nama_pelanggan',
                    ])
                    ->orderBy('trx_tiket_gangguan.date_create', 'desc')
                    ->limit(5)
                    ->get();

                foreach ($newTickets as $t) {
                    $nama = $t->nama_pelanggan ?: ($t->nomor_internet ?: 'Pelanggan');
                    $keluhan = $t->keluhan ? ' - ' . substr($t->keluhan, 0, 40) : '';
                    $tKey = $t->tiket ?: $t->nomor_internet;
                    $tDate = $t->date_create ?: 'created';
                    $kat = (string)($t->kat_tiket ?? '11');

                    if ($kat === '12') {
                        $title = 'Tiket Ubah Password';
                        $speech = "Ada tiket ubah password baru dari {$nama}";
                        $url = route('teknik.tiket.gangguan', ['kategori' => 'ubah_password']);
                    } elseif ($kat === '13') {
                        $title = 'Tiket Relokasi Layanan';
                        $speech = "Ada tiket relokasi layanan baru dari {$nama}";
                        $url = route('teknik.tiket.gangguan', ['kategori' => 'relokasi']);
                    } else {
                        $title = 'Tiket Gangguan Baru';
                        $speech = "Ada tiket gangguan baru dari {$nama}";
                        $url = route('teknik.tiket.gangguan', ['kategori' => 'gangguan']);
                    }

                    $notifications[] = [
                        'id' => 'tiket_' . $tKey . '_' . md5($tDate),
                        'type' => 'tiket',
                        'title' => $title,
                        'message' => "{$title} dari {$nama}{$keluhan}",
                        'speech_text' => $speech,
                        'url' => $url,
                        'created_at' => $t->date_create,
                    ];
                }
            } catch (\Throwable $e) {
                Log::warning('Poll tiket gangguan error: ' . $e->getMessage());
            }
        }

        // -------------------------------------------------------------
        // 2. PENDAFTARAN BARU -> NOC/TEKNIK (SURVEY/INSTALASI) & FINANCE (BILLING REGISTRASI)
        // -------------------------------------------------------------
        if (($isAdminOrDirektur || $isTeknik || $isNoc || $isFinance) && $this->hasTableFast('trx_pendaftaran')) {
            try {
                $newRegistrations = DB::table('trx_pendaftaran')
                    ->where('hide', 0)
                    ->where('date_create', '>=', $sinceFormatted)
                    ->whereIn('status_reg', ['11', '12', '13']) // Pendaftaran Baru / Draft
                    ->select([
                        'nomor_internet',
                        'nama_pelanggan',
                        'date_create',
                        'date_update',
                    ])
                    ->orderBy('date_create', 'desc')
                    ->limit(5)
                    ->get();

                foreach ($newRegistrations as $reg) {
                    $nama = $reg->nama_pelanggan ?: 'Pelanggan';
                    $speechText = $isFinance 
                        ? "Ada pendaftaran pelanggan baru atas nama {$nama} untuk penagihan registrasi"
                        : "Ada pelanggan baru terdaftar, atas nama {$nama}";
                    
                    $regKey = $reg->nomor_internet ?: md5($reg->nama_pelanggan);
                    $regDate = $reg->date_create ?: 'reg';

                    $notifications[] = [
                        'id' => 'reg_' . $regKey . '_' . md5($regDate),
                        'type' => 'pendaftaran',
                        'title' => 'Pelanggan Baru Terdaftar',
                        'message' => "Pendaftaran baru atas nama {$nama} (No: {$reg->nomor_internet})",
                        'speech_text' => $speechText,
                        'url' => $isFinance ? route('finance.billing-registrasi') : route('teknik.pendaftaran'),
                        'created_at' => $reg->date_create,
                    ];
                }
            } catch (\Throwable $e) {
                Log::warning('Poll pendaftaran error: ' . $e->getMessage());
            }
        }

        // -------------------------------------------------------------
        // 3. PEMBAYARAN TAGIHAN MASUK -> DITUJUKAN UNTUK FINANCE & ADMIN
        // -------------------------------------------------------------
        if ($isAdminOrDirektur || $isFinance) {
            
            // 3.1 Tagihan Bulanan Baru yang Dibayar / Lunas (trx_billing_layanan)
            if ($this->hasTableFast('trx_billing_layanan')) {
                try {
                    $paidInvoices = DB::table('trx_billing_layanan')
                        ->leftJoin('view_batchjob', 'trx_billing_layanan.nomor_internet', '=', 'view_batchjob.nomor_internet')
                        ->where('trx_billing_layanan.status_bill_lay', '15') // 15 = Paid / Lunas
                        ->where(function ($q) use ($sinceFormatted) {
                            $q->where('trx_billing_layanan.payment_paid', '>=', $sinceFormatted)
                              ->orWhere('trx_billing_layanan.date_update', '>=', $sinceFormatted);
                        })
                        ->select([
                            'trx_billing_layanan.kode_billing_layanan',
                            'trx_billing_layanan.nomor_internet',
                            'trx_billing_layanan.total_layanan',
                            'trx_billing_layanan.amount_paid',
                            'trx_billing_layanan.payment_paid',
                            'trx_billing_layanan.date_update',
                            'trx_billing_layanan.merchant_type',
                            'view_batchjob.nama_pelanggan',
                        ])
                        ->orderBy('trx_billing_layanan.date_update', 'desc')
                        ->limit(5)
                        ->get();

                    foreach ($paidInvoices as $inv) {
                        $nama = $inv->nama_pelanggan ?: ($inv->nomor_internet ?: 'Pelanggan');
                        $nominal = (float) ($inv->amount_paid ?: $inv->total_layanan ?: 0);
                        $nominalFmt = 'Rp ' . number_format($nominal, 0, ',', '.');
                        $tgl = $inv->payment_paid ?: ($inv->date_update ?: 'paid');
                        $invKey = str_replace(['/', '-', ' '], '_', $inv->kode_billing_layanan ?: $inv->nomor_internet);

                        $notifications[] = [
                            'id' => 'paid_inv_' . $invKey . '_' . md5($tgl),
                            'type' => 'pembayaran',
                            'title' => 'Pembayaran Tagihan Lunas',
                            'message' => "Pembayaran {$inv->kode_billing_layanan} sebesar {$nominalFmt} diterima dari {$nama}",
                            'speech_text' => "Ada pembayaran tagihan masuk sebesar {$nominalFmt} dari {$nama}",
                            'url' => route('finance.billing-layanan', ['search' => $inv->kode_billing_layanan]),
                            'created_at' => $tgl,
                        ];
                    }
                } catch (\Throwable $e) {
                    Log::warning('Poll paid invoices error: ' . $e->getMessage());
                }
            }

            // 3.2 Tagihan Registrasi Pasang Baru yang Lunas (trx_billing_registrasi)
            if ($this->hasTableFast('trx_billing_registrasi')) {
                try {
                    $paidRegs = DB::table('trx_billing_registrasi')
                        ->leftJoin('view_batchjob', 'trx_billing_registrasi.nomor_internet', '=', 'view_batchjob.nomor_internet')
                        ->where('trx_billing_registrasi.status_bill_reg', '15')
                        ->where(function ($q) use ($sinceFormatted) {
                            $q->where('trx_billing_registrasi.payment_paid', '>=', $sinceFormatted)
                              ->orWhere('trx_billing_registrasi.date_update', '>=', $sinceFormatted);
                        })
                        ->select([
                            'trx_billing_registrasi.kode_billing_registrasi',
                            'trx_billing_registrasi.nomor_internet',
                            'trx_billing_registrasi.total_reg',
                            'trx_billing_registrasi.amount_paid',
                            'trx_billing_registrasi.payment_paid',
                            'trx_billing_registrasi.date_update',
                            'view_batchjob.nama_pelanggan',
                        ])
                        ->orderBy('trx_billing_registrasi.date_update', 'desc')
                        ->limit(5)
                        ->get();

                    foreach ($paidRegs as $r) {
                        $nama = $r->nama_pelanggan ?: ($r->nomor_internet ?: 'Pelanggan');
                        $nominal = (float) ($r->amount_paid ?: $r->total_reg ?: 0);
                        $nominalFmt = 'Rp ' . number_format($nominal, 0, ',', '.');
                        $tgl = $r->payment_paid ?: ($r->date_update ?: 'paid');
                        $regBillKey = str_replace(['/', '-', ' '], '_', $r->kode_billing_registrasi ?: $r->nomor_internet);

                        $notifications[] = [
                            'id' => 'paid_reg_' . $regBillKey . '_' . md5($tgl),
                            'type' => 'pembayaran',
                            'title' => 'Pembayaran Biaya Pasang Lunas',
                            'message' => "Biaya registrasi {$r->kode_billing_registrasi} sebesar {$nominalFmt} diterima dari {$nama}",
                            'speech_text' => "Ada pembayaran biaya registrasi pasang baru dari {$nama}",
                            'url' => route('finance.billing-registrasi', ['search' => $r->kode_billing_registrasi]),
                            'created_at' => $tgl,
                        ];
                    }
                } catch (\Throwable $e) {
                    Log::warning('Poll paid registration error: ' . $e->getMessage());
                }
            }

            // 3.3 Tagihan Layanan Menunggu Verifikasi (trx_billing_layanan status_bill_lay = '14')
            if ($this->hasTableFast('trx_billing_layanan')) {
                try {
                    $waitingInvoices = DB::table('trx_billing_layanan')
                        ->leftJoin('view_batchjob', 'trx_billing_layanan.nomor_internet', '=', 'view_batchjob.nomor_internet')
                        ->where('trx_billing_layanan.status_bill_lay', '14') // 14 = Menunggu Verifikasi
                        ->where('trx_billing_layanan.date_update', '>=', $sinceFormatted)
                        ->select([
                            'trx_billing_layanan.kode_billing_layanan',
                            'trx_billing_layanan.nomor_internet',
                            'trx_billing_layanan.total_layanan',
                            'trx_billing_layanan.date_update',
                            'view_batchjob.nama_pelanggan',
                        ])
                        ->orderBy('trx_billing_layanan.date_update', 'desc')
                        ->limit(5)
                        ->get();

                    foreach ($waitingInvoices as $w) {
                        $nama = $w->nama_pelanggan ?: ($w->nomor_internet ?: 'Pelanggan');
                        $nominal = (float) ($w->total_layanan ?: 0);
                        $nominalFmt = $nominal > 0 ? ' (Rp ' . number_format($nominal, 0, ',', '.') . ')' : '';
                        $tgl = $w->date_update ?: 'waiting';
                        $waitBillKey = str_replace(['/', '-', ' '], '_', $w->kode_billing_layanan ?: $w->nomor_internet);

                        $notifications[] = [
                            'id' => 'waiting_verif_' . $waitBillKey . '_' . md5($tgl),
                            'type' => 'pembayaran',
                            'title' => 'Konfirmasi Pembayaran Masuk',
                            'message' => "Bukti transfer {$w->kode_billing_layanan}{$nominalFmt} dari {$nama} menunggu verifikasi",
                            'speech_text' => "Ada konfirmasi pembayaran transfer baru dari {$nama} menunggu verifikasi",
                            'url' => route('finance.billing-layanan', ['search' => $w->kode_billing_layanan]),
                            'created_at' => $tgl,
                        ];
                    }
                } catch (\Throwable $e) {
                    Log::warning('Poll waiting verification billing error: ' . $e->getMessage());
                }
            }

            // 3.4 Konfirmasi Transfer Manual / Bukti Upload Pelanggan (payment_confirmations & ptmsn.payment_confirmations)
            $seenPayKodes = [];
            $pendingLocalPayments = collect();
            $pendingPtmsnPayments = [];
            if ($this->hasTableFast('payment_confirmations')) {
                try {
                    $pendingLocalPayments = DB::table('payment_confirmations')
                        ->where(function ($q) use ($sinceFormatted) {
                            $q->where('created_at', '>=', $sinceFormatted)
                              ->orWhere('updated_at', '>=', $sinceFormatted);
                        })
                        ->where('status', '!=', 'approved')
                        ->where('status', '!=', 'rejected')
                        ->orderBy('created_at', 'desc')
                        ->limit(5)
                        ->get();
                } catch (\Throwable $e) {
                    Log::warning('Poll payment confirmations error: ' . $e->getMessage());
                }
            }

            try {
                $pendingPtmsnPayments = DB::select("
                    SELECT * FROM ptmsn.payment_confirmations
                    WHERE (created_at >= '{$sinceFormatted}' OR updated_at >= '{$sinceFormatted}')
                      AND status != 'approved' AND status != 'rejected'
                    ORDER BY id DESC LIMIT 5
                ");
            } catch (\Throwable $e) {
                // Ignore if ptmsn cross-db table unavailable
            }

            $allPollKodes = array_merge(
                $pendingLocalPayments->pluck('kode_billing_layanan')->filter()->all(),
                array_filter(array_map(fn($p) => $p->kode_billing_layanan ?? null, $pendingPtmsnPayments))
            );
            $paidPollKodes = $this->getPaidBillingCodes($allPollKodes);

            foreach ($pendingLocalPayments as $pay) {
                $k = $pay->kode_billing_layanan ?? '';
                $normK = !empty($k) ? strtoupper(str_replace('-', '/', trim((string)$k))) : null;
                if ($normK && isset($paidPollKodes[$normK])) {
                    continue;
                }
                if ($normK) {
                    $seenPayKodes[$normK] = true;
                }

                $nama = $pay->nama_pelanggan ?? ($pay->nomor_internet ?? 'Pelanggan');
                $payId = $pay->id ?: ($pay->kode_billing_layanan ?: 'pay');
                $payDate = $pay->created_at ?: ($pay->updated_at ?: 'pending');

                $notifications[] = [
                    'id' => 'pay_conf_' . $payId . '_' . md5($payDate),
                    'type' => 'pembayaran',
                    'title' => 'Konfirmasi Pembayaran Masuk',
                    'message' => "Konfirmasi transfer dari {$nama} (" . ($pay->kode_billing_layanan ?? '') . ")",
                    'speech_text' => "Ada konfirmasi pembayaran transfer baru dari {$nama} menunggu verifikasi",
                    'url' => route('finance.billing-layanan', ['search' => $pay->kode_billing_layanan ?? '']),
                    'created_at' => $pay->created_at,
                ];
            }

            foreach ($pendingPtmsnPayments as $pay) {
                $k = $pay->kode_billing_layanan ?? '';
                $normK = !empty($k) ? strtoupper(str_replace('-', '/', trim((string)$k))) : null;
                if ($normK && (isset($seenPayKodes[$normK]) || isset($paidPollKodes[$normK]))) {
                    continue;
                }
                if ($normK) {
                    $seenPayKodes[$normK] = true;
                }

                $nama = $pay->nama_pelanggan ?? ($pay->nomor_internet ?? 'Pelanggan');
                $payId = $pay->id ?: ($pay->kode_billing_layanan ?: 'ptmsn_pay');
                $payDate = $pay->created_at ?: ($pay->updated_at ?: 'pending');

                $notifications[] = [
                    'id' => 'ptmsn_pay_conf_' . $payId . '_' . md5($payDate),
                    'type' => 'pembayaran',
                    'title' => 'Konfirmasi Pembayaran Masuk',
                    'message' => "Konfirmasi transfer dari {$nama} (" . ($pay->kode_billing_layanan ?? '') . ")",
                    'speech_text' => "Ada konfirmasi pembayaran transfer baru dari {$nama} menunggu verifikasi",
                    'url' => route('finance.billing-layanan', ['search' => $pay->kode_billing_layanan ?? '']),
                    'created_at' => $pay->created_at,
                ];
            }

            // 3.5 Request Invoice Tagihan Mandiri dari Pelanggan (trx_billing_request)
            if ($this->hasTableFast('trx_billing_request')) {
                try {
                    $newBillingRequests = DB::table('trx_billing_request')
                        ->where('status_request', 'pending')
                        ->where('created_at', '>=', $sinceFormatted)
                        ->orderBy('created_at', 'desc')
                        ->limit(5)
                        ->get();

                    foreach ($newBillingRequests as $breq) {
                        $nama = $breq->nama_pelanggan ?: 'Pelanggan';
                        $bulanThn = ($breq->bulan_tagihan ?? '') . '/' . ($breq->tahun_tagihan ?? '');
                        $breqId = $breq->id ?: ($breq->nomor_internet ?: 'breq');
                        $breqDate = $breq->created_at ?: 'req';

                        $notifications[] = [
                            'id' => 'breq_' . $breqId . '_' . md5($breqDate),
                            'type' => 'request_invoice',
                            'title' => 'Permintaan Invoice Tagihan',
                            'message' => "Pelanggan {$nama} mengajukan penerbitan invoice ({$bulanThn})",
                            'speech_text' => "Ada permintaan penerbitan invoice tagihan dari pelanggan {$nama}",
                            'url' => route('finance.billing-layanan'),
                            'created_at' => $breq->created_at,
                        ];
                    }
                } catch (\Throwable $e) {
                    Log::warning('Poll billing requests error: ' . $e->getMessage());
                }
            }
        }

        // -------------------------------------------------------------
        // 4. PERMINTAAN UP/DOWNGRADE -> DARI FINANCE UNTUK EKSEKUSI NOC/TEKNIK
        // -------------------------------------------------------------
        if (($isAdminOrDirektur || $isNoc || $isTeknik) && $this->hasTableFast('trx_ubah_layanan')) {
            try {
                $newUpdowns = DB::table('trx_ubah_layanan')
                    ->where('status_ubah_layanan', '11') // 11: Request Baru dari Finance
                    ->where('date_create', '>=', $sinceFormatted)
                    ->orderBy('date_create', 'desc')
                    ->limit(5)
                    ->get();

                foreach ($newUpdowns as $u) {
                    $nama = $u->nama_pelanggan ?? ($u->nomor_internet ?? 'Pelanggan');
                    $uKey = $u->kode_trx_ubah_layanan ?: ($u->nomor_internet ?: 'updown');
                    $uDate = $u->date_create ?: 'req';

                    $notifications[] = [
                        'id' => 'updown_' . $uKey . '_' . md5($uDate),
                        'type' => 'updown',
                        'title' => 'Request Ubah Bandwidth (NOC)',
                        'message' => "Finance mengajukan perubahan paket untuk {$nama}",
                        'speech_text' => "Ada permintaan ubah layanan bandwidth dari Finance untuk {$nama}",
                        'url' => route('teknik.permintaan.up-downgrade'),
                        'created_at' => $u->date_create,
                    ];
                }
            } catch (\Throwable $e) {
                Log::warning('Poll ubah layanan error: ' . $e->getMessage());
            }
        }

        // -------------------------------------------------------------
        // 5. PERMINTAAN SUSPEND (ISOLIR) -> DARI FINANCE UNTUK EKSEKUSI NOC
        // -------------------------------------------------------------
        if (($isAdminOrDirektur || $isNoc || $isTeknik) && $this->hasTableFast('trx_suspend')) {
            try {
                $newSuspends = DB::table('trx_suspend')
                    ->where('status_suspend', '11') // 11: Request Suspend
                    ->where('date_create', '>=', $sinceFormatted)
                    ->orderBy('date_create', 'desc')
                    ->limit(5)
                    ->get();

                foreach ($newSuspends as $s) {
                    $nama = $s->nama_pelanggan ?? ($s->nomor_internet ?? 'Pelanggan');
                    $sKey = $s->kode_suspend ?: ($s->nomor_internet ?: 'suspend');
                    $sDate = $s->date_create ?: 'req';

                    $notifications[] = [
                        'id' => 'suspend_' . $sKey . '_' . md5($sDate),
                        'type' => 'suspend',
                        'title' => 'Request Isolir Jaringan (NOC)',
                        'message' => "Finance mengajukan isolir tagihan untuk {$nama}",
                        'speech_text' => "Ada permintaan isolir tagihan dari Finance untuk {$nama}",
                        'url' => route('teknik.permintaan.suspend'),
                        'created_at' => $s->date_create,
                    ];
                }
            } catch (\Throwable $e) {
                Log::warning('Poll suspend error: ' . $e->getMessage());
            }
        }

        // -------------------------------------------------------------
        // 6. PERMINTAAN TERMINASI -> DARI FINANCE UNTUK LAPANGAN/NOC
        // -------------------------------------------------------------
        if (($isAdminOrDirektur || $isNoc || $isTeknik) && $this->hasTableFast('trx_terminasi')) {
            try {
                $newTerminasis = DB::table('trx_terminasi')
                    ->where('status_terminasi', '11') // 11: Request Terminasi
                    ->where('date_create', '>=', $sinceFormatted)
                    ->orderBy('date_create', 'desc')
                    ->limit(5)
                    ->get();

                foreach ($newTerminasis as $term) {
                    $nama = $term->nama_pelanggan ?? ($term->nomor_internet ?? 'Pelanggan');
                    $termKey = $term->kode_terminasi ?: ($term->nomor_internet ?: 'terminasi');
                    $termDate = $term->date_create ?: 'req';

                    $notifications[] = [
                        'id' => 'terminasi_' . $termKey . '_' . md5($termDate),
                        'type' => 'terminasi',
                        'title' => 'Request Terminasi (NOC/Teknik)',
                        'message' => "Finance mengajukan putus berlangganan & penarikan ONT untuk {$nama}",
                        'speech_text' => "Ada permintaan terminasi layanan dari Finance untuk {$nama}",
                        'url' => route('teknik.permintaan.terminasi'),
                        'created_at' => $term->date_create,
                    ];
                }
            } catch (\Throwable $e) {
                Log::warning('Poll terminasi error: ' . $e->getMessage());
            }
        }

        // -------------------------------------------------------------
        // 7. REPORT INSTALASI DARI TEKNISI (STATUS #18 SELESAI INSTALASI / SIAP AKTIVASI) -> DITUJUKAN UNTUK NOC & ADMIN
        // -------------------------------------------------------------
        if (($isAdminOrDirektur || $isNoc) && $this->hasTableFast('trx_batchjob_register')) {
            try {
                $reportedInstalasi = DB::table('trx_batchjob_register')
                    ->leftJoin('trx_instalasi', 'trx_batchjob_register.nomor_internet', '=', 'trx_instalasi.nomor_internet')
                    ->where('trx_batchjob_register.status_reg', '18') // 18: Selesai Instalasi (Siap Aktivasi NOC)
                    ->where(function ($q) use ($sinceFormatted) {
                        $q->where('trx_batchjob_register.date_update', '>=', $sinceFormatted)
                          ->orWhere('trx_instalasi.date_update', '>=', $sinceFormatted);
                    })
                    ->select([
                        'trx_batchjob_register.nomor_internet',
                        'trx_batchjob_register.nama_pelanggan',
                        'trx_batchjob_register.date_update',
                        'trx_batchjob_register.user_update',
                        'trx_batchjob_register.media_akses',
                        'trx_batchjob_register.olt',
                        'trx_instalasi.instalasi_team',
                        'trx_instalasi.instalasi_note_finish',
                        'trx_instalasi.aktivasi_note',
                    ])
                    ->orderBy('trx_batchjob_register.date_update', 'desc')
                    ->limit(5)
                    ->get();

                foreach ($reportedInstalasi as $inst) {
                    $nama = $inst->nama_pelanggan ?: ($inst->nomor_internet ?: 'Pelanggan');
                    $teknisi = $inst->instalasi_team ?: ($inst->user_update ?: 'Teknisi');
                    $tgl = $inst->date_update ?: 'done';
                    $instKey = $inst->nomor_internet ?: 'inst';
                    
                    $notifications[] = [
                        'id' => 'report_inst_' . $instKey . '_' . md5($tgl),
                        'type' => 'instalasi',
                        'title' => 'Report Instalasi Selesai (NOC)',
                        'message' => "Teknisi ({$teknisi}) telah menyelesaikan instalasi untuk {$nama}. Siap dieksekusi aktivasi di NOC.",
                        'speech_text' => "Ada report instalasi selesai dari teknisi untuk pelanggan {$nama}, siap diaktivasi NOC.",
                        'url' => route('noc.aktivasi', ['status' => 'siap_aktivasi', 'search' => $inst->nomor_internet]),
                        'created_at' => $inst->date_update,
                    ];
                }
            } catch (\Throwable $e) {
                Log::warning('Poll report instalasi error: ' . $e->getMessage());
            }
        }

        // -------------------------------------------------------------
        // 8. PESAN WHATSAPP BUSINESS MASUK -> ADMIN, DIREKTUR & FINANCE TERTENTU (GLOBAL DI SEMUA HALAMAN & PWA)
        // -------------------------------------------------------------
        if ($user->canAccessWaChat() && $this->hasTableFast('tb_wa_messages')) {
            try {
                $mutedNumbers = [];
                if ($this->hasTableFast('tb_wa_chat_states')) {
                    $hasBlockedCol = Schema::hasColumn('tb_wa_chat_states', 'is_blocked');
                    $mutedNumbers = DB::table('tb_wa_chat_states')
                        ->where('is_muted', 1)
                        ->when($hasBlockedCol, fn ($q) => $q->orWhere('is_blocked', 1))
                        ->pluck('wa_number')
                        ->all();
                }

                $newWaMessages = DB::table('tb_wa_messages')
                    ->where('direction', 'inbound')
                    ->when(!empty($mutedNumbers), fn ($q) => $q->whereNotIn('wa_number', $mutedNumbers))
                    ->where(function ($q) use ($sinceFormatted) {
                        $q->where('created_at', '>=', $sinceFormatted)
                          ->orWhere('message_at', '>=', $sinceFormatted);
                    })
                    ->orderBy('id', 'desc')
                    ->limit(5)
                    ->get(['id', 'wa_number', 'contact_name', 'message_type', 'body', 'created_at']);

                foreach ($newWaMessages as $wm) {
                    $sender = trim((string) ($wm->contact_name ?? '')) ?: ('+' . $wm->wa_number);
                    $body = trim((string) ($wm->body ?? ''));
                    if ($body === '') {
                        $body = match ($wm->message_type ?? 'text') {
                            'image'    => '[Gambar]',
                            'document' => '[Dokumen]',
                            'audio'    => '[Pesan Suara]',
                            'video'    => '[Video]',
                            'sticker'  => '[Stiker]',
                            default    => 'Pesan WhatsApp baru masuk',
                        };
                    }

                    $notifications[] = [
                        'id'          => 'wa_msg_' . $wm->id,
                        'wa_id'       => (int) $wm->id,
                        'type'        => 'whatsapp',
                        'title'       => "WhatsApp • {$sender}",
                        'message'     => mb_substr($body, 0, 140),
                        'speech_text' => '',
                        'skipChime'   => true,
                        'url'         => route('admin.wa-chat.index'),
                        'created_at'  => $wm->created_at,
                    ];
                }
            } catch (\Throwable $e) {
                Log::warning('Poll whatsapp messages error: ' . $e->getMessage());
            }
        }

        return $notifications;
    }

    /**
     * Endpoint untuk daftar pembayaran masuk terbaru (Khusus Finance & Direktur)
     */
    public function getRecentPayments(Request $request): JsonResponse
    {
        /** @var \App\Models\Pengguna|null $user */
        $user = $request->user();
        if (!$user || !$user->hasRole(['finance', 'direktur', 'admin'])) {
            return response()->json(['status' => 'forbidden', 'payments' => []], 403);
        }

        try {
            $payments = [];

            // 1. Tagihan Layanan Lunas (status 15) & Menunggu Verifikasi (status 14)
            if ($this->hasTableFast('trx_billing_layanan')) {
                $query = DB::table('trx_billing_layanan')
                    ->whereIn('trx_billing_layanan.status_bill_lay', ['14', '15']);

                if ($this->hasTableFast('trx_batchjob_register')) {
                    $query->leftJoin('trx_batchjob_register', 'trx_billing_layanan.nomor_internet', '=', 'trx_batchjob_register.nomor_internet')
                        ->select([
                            'trx_billing_layanan.kode_billing_layanan',
                            'trx_billing_layanan.nomor_internet',
                            'trx_billing_layanan.total_layanan',
                            'trx_billing_layanan.amount_paid',
                            'trx_billing_layanan.status_bill_lay',
                            'trx_billing_layanan.payment_type',
                            'trx_billing_layanan.merchant_type',
                            'trx_billing_layanan.payment_paid',
                            'trx_billing_layanan.date_update',
                            'trx_billing_layanan.date_create',
                            'trx_batchjob_register.nama_pelanggan',
                        ]);
                } else {
                    $query->select([
                        'trx_billing_layanan.kode_billing_layanan',
                        'trx_billing_layanan.nomor_internet',
                        'trx_billing_layanan.total_layanan',
                        'trx_billing_layanan.amount_paid',
                        'trx_billing_layanan.status_bill_lay',
                        'trx_billing_layanan.payment_type',
                        'trx_billing_layanan.merchant_type',
                        'trx_billing_layanan.payment_paid',
                        'trx_billing_layanan.date_update',
                        'trx_billing_layanan.date_create',
                    ]);
                }

                $billingRows = $query->orderByDesc(DB::raw('COALESCE(trx_billing_layanan.payment_paid, trx_billing_layanan.date_update, trx_billing_layanan.date_create)'))
                    ->limit(15)
                    ->get();

                foreach ($billingRows as $b) {
                    $isPaid = (string) $b->status_bill_lay === '15';
                    $nominal = (float) ($b->amount_paid ?: $b->total_layanan ?: 0);
                    $nama = $b->nama_pelanggan ?? ($b->nomor_internet ?: 'Pelanggan');
                    $dateStr = $b->payment_paid ?: ($b->date_update ?: $b->date_create);
                    $nowJkt = Carbon::now('Asia/Jakarta');
                    $carbonDate = $dateStr ? Carbon::parse($dateStr, 'Asia/Jakarta') : $nowJkt;

                    $payments[] = [
                        'id' => 'bill_' . md5($b->kode_billing_layanan . '_' . $dateStr),
                        'kode_billing' => $b->kode_billing_layanan,
                        'nomor_internet' => $b->nomor_internet ?? '-',
                        'nama_pelanggan' => $nama,
                        'nominal' => $nominal,
                        'nominal_formatted' => 'Rp ' . number_format($nominal, 0, ',', '.'),
                        'status' => $isPaid ? 'paid' : 'waiting',
                        'status_label' => $isPaid ? 'LUNAS' : 'MENUNGGU VERIFIKASI',
                        'merchant' => $b->merchant_type ?: ($b->payment_type == '2' ? 'Transfer Bank' : ($b->payment_type == '3' ? 'CASH' : 'Online / Snap')),
                        'date' => $carbonDate->format('d M Y H:i'),
                        'time_ago' => $carbonDate->locale('id')->diffForHumans($nowJkt),
                        'timestamp' => $carbonDate->timestamp,
                        'url' => route('finance.billing-layanan', ['search' => $b->kode_billing_layanan]),
                    ];
                }
            }

            // 2. Konfirmasi Transfer Manual dari Pelanggan (payment_confirmations lokal & ptmsn)
            $seenConfKodes = [];
            $localConfirmations = collect();
            $ptmsnPending = [];

            if ($this->hasTableFast('payment_confirmations')) {
                try {
                    $localConfirmations = DB::table('payment_confirmations')
                        ->where('status', '!=', 'approved')
                        ->where('status', '!=', 'rejected')
                        ->orderBy('created_at', 'desc')
                        ->limit(10)
                        ->get();
                } catch (\Throwable $e) {}
            }

            try {
                $ptmsnPending = DB::select("
                    SELECT * FROM ptmsn.payment_confirmations 
                    WHERE status != 'approved' AND status != 'rejected'
                    ORDER BY id DESC LIMIT 10
                ");
            } catch (\Throwable $e) {}

            $allRecentConfKodes = array_merge(
                $localConfirmations->pluck('kode_billing_layanan')->filter()->all(),
                array_filter(array_map(fn($c) => $c->kode_billing_layanan ?? null, $ptmsnPending))
            );
            $paidRecentKodes = $this->getPaidBillingCodes($allRecentConfKodes);

            $nowJkt = Carbon::now('Asia/Jakarta');
            foreach ($localConfirmations as $c) {
                $k = $c->kode_billing_layanan ?? '';
                $normK = !empty($k) ? strtoupper(str_replace('-', '/', trim((string)$k))) : null;
                if ($normK && isset($paidRecentKodes[$normK])) {
                    continue;
                }
                if ($normK) {
                    $seenConfKodes[$normK] = true;
                }

                $cDate = ($c->created_at ?? null) ?: (($c->updated_at ?? null) ?: $nowJkt);
                $carbonDate = Carbon::parse($cDate, 'Asia/Jakarta');
                $merchant = ($c->destination_bank ?? null) ?: (($c->bank ?? null) ?: (($c->bank_name ?? null) ?: 'Transfer Manual'));
                $namaPelanggan = trim((string)($c->customer_name ?? ''));
                if ((empty($namaPelanggan) || strcasecmp($namaPelanggan, 'Pelanggan') === 0 || $namaPelanggan === '-') && !empty($c->customer_id) && $c->customer_id !== '-') {
                    $custRow = DB::table(Schema::hasTable('view_batchjob') ? 'view_batchjob' : 'trx_batchjob_register')
                        ->where('nomor_internet', $c->customer_id)
                        ->first();
                    if ($custRow && !empty($custRow->nama_pelanggan)) {
                        $namaPelanggan = $custRow->nama_pelanggan;
                    }
                }
                if (empty($namaPelanggan)) {
                    $namaPelanggan = 'Pelanggan';
                }

                $payments[] = [
                    'id' => 'conf_' . md5(($c->id ?? '') . '_' . $k),
                    'kode_billing' => $k ?: '-',
                    'nomor_internet' => $c->customer_id ?? '-',
                    'nama_pelanggan' => $namaPelanggan,
                    'nominal' => 0,
                    'nominal_formatted' => 'Bukti Transfer',
                    'status' => 'waiting',
                    'status_label' => 'MENUNGGU VERIFIKASI',
                    'merchant' => $merchant,
                    'date' => $carbonDate->format('d M Y H:i'),
                    'time_ago' => $carbonDate->locale('id')->diffForHumans($nowJkt),
                    'timestamp' => $carbonDate->timestamp,
                    'url' => route('finance.billing-layanan', ['search' => $k ?: '']),
                ];
            }

            foreach ($ptmsnPending as $c) {
                $k = $c->kode_billing_layanan ?? '';
                $normK = !empty($k) ? strtoupper(str_replace('-', '/', trim((string)$k))) : null;
                if ($normK && (isset($seenConfKodes[$normK]) || isset($paidRecentKodes[$normK]))) {
                    continue;
                }
                if ($normK) {
                    $seenConfKodes[$normK] = true;
                }

                $cDate = ($c->created_at ?? null) ?: (($c->updated_at ?? null) ?: $nowJkt);
                $carbonDate = Carbon::parse($cDate, 'Asia/Jakarta');
                $merchant = ($c->destination_bank ?? null) ?: (($c->bank ?? null) ?: (($c->bank_name ?? null) ?: 'Transfer Manual'));

                $namaPelanggan = trim((string)($c->customer_name ?? ''));
                if ((empty($namaPelanggan) || strcasecmp($namaPelanggan, 'Pelanggan') === 0 || $namaPelanggan === '-') && !empty($c->customer_id) && $c->customer_id !== '-') {
                    $custRow = DB::table(Schema::hasTable('view_batchjob') ? 'view_batchjob' : 'trx_batchjob_register')
                        ->where('nomor_internet', $c->customer_id)
                        ->first();
                    if ($custRow && !empty($custRow->nama_pelanggan)) {
                        $namaPelanggan = $custRow->nama_pelanggan;
                    }
                }
                if (empty($namaPelanggan)) {
                    $namaPelanggan = 'Pelanggan';
                }

                $payments[] = [
                    'id' => 'ptmsn_conf_' . md5(($c->id ?? '') . '_' . $k),
                    'kode_billing' => $k ?: '-',
                    'nomor_internet' => $c->customer_id ?? '-',
                    'nama_pelanggan' => $namaPelanggan,
                    'nominal' => 0,
                    'nominal_formatted' => 'Bukti Transfer',
                    'status' => 'waiting',
                    'status_label' => 'MENUNGGU VERIFIKASI',
                    'merchant' => $merchant,
                    'date' => $carbonDate->format('d M Y H:i'),
                    'time_ago' => $carbonDate->locale('id')->diffForHumans($nowJkt),
                    'timestamp' => $carbonDate->timestamp,
                    'url' => route('finance.billing-layanan', ['search' => $k ?: '']),
                ];
            }

            // Urutkan: transaksi waiting di paling atas, lalu terbaru berdasarkan timestamp
            usort($payments, function($a, $b) {
                $aWaiting = ($a['status'] === 'waiting') ? 1 : 0;
                $bWaiting = ($b['status'] === 'waiting') ? 1 : 0;
                if ($aWaiting !== $bWaiting) {
                    return $bWaiting <=> $aWaiting;
                }
                return $b['timestamp'] <=> $a['timestamp'];
            });
            $payments = array_slice($payments, 0, 15);

            return response()->json([
                'status' => 'success',
                'payments' => $payments,
                'count' => count($payments),
                'server_time' => Carbon::now()->timestamp,
            ]);
        } catch (\Throwable $e) {
            Log::error('Get recent payments error: ' . $e->getMessage());
            return response()->json(['status' => 'error', 'payments' => [], 'message' => $e->getMessage()], 500);
        }
    }

    private function getPaidBillingCodes(array $kodes): array
    {
        if (empty($kodes) || !$this->hasTableFast('trx_billing_layanan')) {
            return [];
        }

        $variants = [];
        foreach ($kodes as $k) {
            $k = trim((string)$k);
            if ($k === '') {
                continue;
            }
            $variants[] = $k;
            $variants[] = str_replace('/', '-', $k);
            $variants[] = str_replace('-', '/', $k);
        }

        if (empty($variants)) {
            return [];
        }

        return DB::table('trx_billing_layanan')
            ->where('status_bill_lay', '15')
            ->whereIn('kode_billing_layanan', array_values(array_unique($variants)))
            ->pluck('kode_billing_layanan')
            ->map(fn($k) => strtoupper(str_replace('-', '/', trim((string)$k))))
            ->flip()
            ->all();
    }
}

