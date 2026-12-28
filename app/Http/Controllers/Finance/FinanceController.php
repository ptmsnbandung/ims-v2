<?php

namespace App\Http\Controllers\Finance;

use App\Http\Controllers\Controller;
use App\Services\Network\CustomerProvisioningService;
use App\Services\MidtransService;
use App\Services\BillingService;
use Carbon\Carbon;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class FinanceController extends Controller
{
    /**
     * Menu Utama: Billing Layanan (Recurring Monthly Invoices)
     */
    public function billingLayanan(Request $request): View
    {
        $perPage = (int) $request->input('per_page', 10);
        if (!in_array($perPage, [10, 25, 50, 100])) {
            $perPage = 10;
        }

        // Default or Filtered Month & Year (Default to all months '' and current year)
        $selectedBulan = (string)$request->input('bulan', '');
        $selectedTahun = $request->has('tahun') ? (string)$request->input('tahun') : (string) date('Y');

        // Query view_billing_layanan
        $query = DB::table('view_billing_layanan');

        // Ambil daftar kode billing yang sedang menunggu verifikasi bukti transfer
        $pendingKodes = collect();
        if (Schema::hasTable('payment_confirmations')) {
            $pendingKodes = DB::table('payment_confirmations')
                ->where('status', '!=', 'approved')
                ->where('status', '!=', 'rejected')
                ->pluck('kode_billing_layanan')
                ->filter()
                ->toArray();
        }

        $allPendingKodeBillings = [];
        foreach ($pendingKodes as $k) {
            $allPendingKodeBillings[] = $k;
            $allPendingKodeBillings[] = str_replace('/', '-', $k);
            $allPendingKodeBillings[] = str_replace('-', '/', $k);
        }

        try {
            $ptmsnPending = DB::select("SELECT kode_billing_layanan FROM ptmsn.payment_confirmations WHERE status != 'approved' AND status != 'rejected'");
            foreach ($ptmsnPending as $p) {
                if (!empty($p->kode_billing_layanan)) {
                    $allPendingKodeBillings[] = $p->kode_billing_layanan;
                    $allPendingKodeBillings[] = str_replace('/', '-', $p->kode_billing_layanan);
                    $allPendingKodeBillings[] = str_replace('-', '/', $p->kode_billing_layanan);
                }
            }
        } catch (\Throwable $e) {}

        $allPendingKodeBillings = array_values(array_unique(array_filter($allPendingKodeBillings)));

        // Apply Filters
        if ($selectedBulan !== '' && $selectedBulan !== null) {
            $query->where('bulan_tagihan', str_pad($selectedBulan, 2, '0', STR_PAD_LEFT));
        }
        if ($selectedTahun !== '' && $selectedTahun !== null) {
            $query->where('tahun_tagihan', $selectedTahun);
        }
        if ($request->filled('layanan')) {
            $query->where('nama_kategori_bandwith', $request->input('layanan'));
        }
        if ($request->filled('status_user')) {
            $query->where('status_reg', $request->input('status_user'));
        }
        if ($request->filled('status_bayar')) {
            $statusBayar = trim((string)$request->input('status_bayar'));
            if ($statusBayar === 'menunggu_verifikasi' || $statusBayar === 'waiting_verification') {
                $query->where(function ($q) use ($allPendingKodeBillings) {
                    $q->where('status_bill_lay', '!=', '15');
                    if (!empty($allPendingKodeBillings)) {
                        $q->whereIn('kode_billing_layanan', $allPendingKodeBillings);
                    } else {
                        $q->where('status_bill_lay', '14')
                          ->where(function ($sub) {
                              $sub->where('payment_type', '2')
                                  ->orWhere('merchant_type', 'like', '%transfer%')
                                  ->orWhere('merchant_type', 'like', '%bca%')
                                  ->orWhere('merchant_type', 'like', '%mandiri%')
                                  ->orWhere('merchant_type', 'like', '%bri%')
                                  ->orWhere('merchant_type', 'like', '%bni%')
                                  ->orWhere('merchant_type', 'like', '%bsi%')
                                  ->orWhere('merchant_type', 'like', '%permata%');
                          });
                    }
                });
            } else {
                $query->where('status_bill_lay', $statusBayar);
            }
        }
        if ($request->filled('wilayah')) {
            $this->applyWilayahFilter($query, (string) $request->input('wilayah'));
        }
        if ($request->filled('metode_bayar')) {
            $query->where('payment_type', $request->input('metode_bayar'));
        }
        if ($request->filled('search')) {
            $search = trim($request->input('search'));
            $query->where(function ($q) use ($search) {
                $q->where('kode_billing_layanan', 'LIKE', "%{$search}%")
                  ->orWhere('nomor_internet', 'LIKE', "%{$search}%")
                  ->orWhere('nama_pelanggan', 'LIKE', "%{$search}%")
                  ->orWhere('invoice_file', 'LIKE', "%{$search}%");
            });
        }

        // HIGH PERFORMANCE: 1 SINGLE AGGREGATED QUERY instead of 8 separate full-view scans
        $kpiQuery = DB::table('trx_billing_layanan')
            ->selectRaw("
                COUNT(CASE WHEN status_bill_lay IN ('11', '12') THEN 1 END) as generating_count,
                COALESCE(SUM(CASE WHEN status_bill_lay IN ('11', '12') THEN CAST(total_layanan AS DECIMAL(15,2)) ELSE 0 END), 0) as generating_amount,
                COUNT(CASE WHEN status_bill_lay = '13' THEN 1 END) as publish_count,
                COALESCE(SUM(CASE WHEN status_bill_lay = '13' THEN CAST(total_layanan AS DECIMAL(15,2)) ELSE 0 END), 0) as publish_amount,
                COUNT(CASE WHEN status_bill_lay = '14' THEN 1 END) as waiting_count,
                COALESCE(SUM(CASE WHEN status_bill_lay = '14' THEN CAST(total_layanan AS DECIMAL(15,2)) ELSE 0 END), 0) as waiting_amount,
                COUNT(CASE WHEN status_bill_lay = '15' THEN 1 END) as paid_count,
                COALESCE(SUM(CASE WHEN status_bill_lay = '15' THEN CAST(total_layanan AS DECIMAL(15,2)) ELSE 0 END), 0) as paid_amount
            ");

        if ($selectedBulan !== '' && $selectedBulan !== null) {
            $kpiQuery->where('bulan_tagihan', str_pad($selectedBulan, 2, '0', STR_PAD_LEFT));
        }
        if ($selectedTahun !== '' && $selectedTahun !== null) {
            $kpiQuery->where('tahun_tagihan', $selectedTahun);
        }

        $kpi = $kpiQuery->first();

        $generatingCount = (int) ($kpi->generating_count ?? 0);
        $generatingAmount = (float) ($kpi->generating_amount ?? 0);
        $publishCount = (int) ($kpi->publish_count ?? 0);
        $publishAmount = (float) ($kpi->publish_amount ?? 0);
        $waitingCount = (int) ($kpi->waiting_count ?? 0);
        $waitingAmount = (float) ($kpi->waiting_amount ?? 0);
        $paidCount = (int) ($kpi->paid_count ?? 0);
        $paidAmount = (float) ($kpi->paid_amount ?? 0);

        // Prioritaskan Status Menunggu Verifikasi di paling atas, apapun bulannya
        if (!empty($allPendingKodeBillings)) {
            $escapedPendingList = "'" . implode("','", array_map('addslashes', $allPendingKodeBillings)) . "'";
            $query->orderByRaw("CASE WHEN status_bill_lay != '15' AND kode_billing_layanan IN ({$escapedPendingList}) THEN 0 ELSE 1 END ASC");
        }

        // Fetch Paginated Invoices (Data teratas adalah yang paling baru bayar atau approve)
        $invoices = $query->orderByDesc(DB::raw("COALESCE(NULLIF(payment_paid, ''), date_update, date_create)"))
            ->paginate($perPage)
            ->withQueryString();

        // Ambil Data Konfirmasi Pembayaran & merchant_type / payment_type langsung dari database
        $kodeBillings = collect($invoices->items())->pluck('kode_billing_layanan')->filter()->toArray();
        $expandedKodeBillings = [];
        foreach ($kodeBillings as $kb) {
            $expandedKodeBillings[] = $kb;
            $expandedKodeBillings[] = str_replace('/', '-', $kb);
            $expandedKodeBillings[] = str_replace('-', '/', $kb);
        }
        $expandedKodeBillings = array_unique(array_filter($expandedKodeBillings));

        $trxBillings = collect();
        $confirmationsByKode = collect();

        if (!empty($kodeBillings)) {
            try {
                if (Schema::hasTable('trx_billing_layanan')) {
                    $trxSelect = ['kode_billing_layanan', 'merchant_type', 'payment_type'];
                    if (Schema::hasColumn('trx_billing_layanan', 'destination_bank')) {
                        $trxSelect[] = 'destination_bank';
                    }
                    $trxBillings = DB::table('trx_billing_layanan')
                        ->whereIn('kode_billing_layanan', $kodeBillings)
                        ->select($trxSelect)
                        ->get()
                        ->keyBy('kode_billing_layanan');
                }
            } catch (\Throwable $e) {
                Log::info('Query trx_billing_layanan notice: ' . $e->getMessage());
            }

            $records = collect();

            // 1. Coba ambil dari tabel payment_confirmations di database aktif (ims_v3)
            try {
                if (Schema::hasTable('payment_confirmations') && !empty($expandedKodeBillings)) {
                    $localRecords = DB::table('payment_confirmations')
                        ->whereIn('kode_billing_layanan', $expandedKodeBillings)
                        ->orderBy('id', 'desc')
                        ->get();

                    if ($localRecords->isNotEmpty()) {
                        $records = $records->merge($localRecords);
                    }
                }
            } catch (\Throwable $e) {
                Log::info('Query local payment_confirmations notice: ' . $e->getMessage());
            }

            // 2. Fallback cross-database ke database ptmsn.payment_confirmations (seperti di bayar_transfer.php)
            try {
                if (!empty($expandedKodeBillings)) {
                    $escapedKodes = "'" . implode("','", array_map('addslashes', $expandedKodeBillings)) . "'";
                    $ptmsnRecords = DB::select("
                        SELECT * FROM ptmsn.payment_confirmations 
                        WHERE kode_billing_layanan IN ({$escapedKodes}) 
                        ORDER BY id DESC
                    ");

                    if (!empty($ptmsnRecords)) {
                        $records = $records->merge(collect($ptmsnRecords));
                    }
                }
            } catch (\Throwable $e) {
                // Ignore jika ptmsn bukan database lokal
            }

            if ($records->isNotEmpty()) {
                foreach ($records as $rec) {
                    if (!empty($rec->kode_billing_layanan)) {
                        $recProof = ($rec->proof_file ?? null) ?: (($rec->bukti_transfer ?? null) ?: ($rec->file ?? null));
                        if (!empty($recProof) && empty($rec->proof_file)) {
                            $rec->proof_file = $recProof;
                        }

                        $keys = array_unique([
                            $rec->kode_billing_layanan,
                            str_replace('/', '-', $rec->kode_billing_layanan),
                            str_replace('-', '/', $rec->kode_billing_layanan),
                        ]);

                        foreach ($keys as $key) {
                            $existing = $confirmationsByKode->get($key);
                            if (!$existing) {
                                $confirmationsByKode->put($key, clone $rec);
                            } elseif (empty($existing->proof_file) && !empty($recProof)) {
                                $existing->proof_file = $recProof;
                                if (empty($existing->destination_bank) && !empty($rec->destination_bank ?? $rec->bank_name ?? null)) {
                                    $existing->destination_bank = $rec->destination_bank ?? $rec->bank_name;
                                }
                                if ((empty($existing->notes) || $existing->notes === '-') && !empty($rec->notes)) {
                                    $existing->notes = $rec->notes;
                                }
                            }
                        }
                    }
                }
            }
        }

        foreach ($invoices as $inv) {
            $trx = $trxBillings->get($inv->kode_billing_layanan);
            if ($trx) {
                if (!empty($trx->merchant_type)) {
                    $inv->merchant_type = $trx->merchant_type;
                }
                if (isset($trx->payment_type) && $trx->payment_type !== null && $trx->payment_type !== '') {
                    $inv->payment_type = (string) $trx->payment_type;
                }
                if (isset($trx->destination_bank) && !empty($trx->destination_bank)) {
                    $inv->destination_bank = $trx->destination_bank;
                }
            }

            $kode = $inv->kode_billing_layanan;
            $altKode1 = str_replace('/', '-', $kode);
            $altKode2 = str_replace('-', '/', $kode);

            $confirmation = $confirmationsByKode->get($kode)
                ?? $confirmationsByKode->get($altKode1)
                ?? $confirmationsByKode->get($altKode2)
                ?? null;

            $inv->payment_confirmation = $confirmation;

            // Pastikan destination_bank terisi dari kolom tabel atau confirmation jika ada
            if (empty($inv->destination_bank)) {
                $inv->destination_bank = $confirmation?->destination_bank 
                    ?? $confirmation?->bank_name 
                    ?? null;
            }

            // Jika invoice memiliki bukti transfer terdaftar, tandai payment_type menjadi transfer manual (2)
            if ($confirmation && !empty($confirmation->proof_file)) {
                $inv->has_manual_transfer_proof = true;
                if (empty($inv->payment_type) || $inv->payment_type == '1') {
                    $inv->payment_type = '2';
                }
            } else {
                $inv->has_manual_transfer_proof = false;
            }
        }

        // Master Dropdown Data (Optimized to fast master tables)
        $bulanList = [
            '01' => 'Januari',
            '02' => 'Februari',
            '03' => 'Maret',
            '04' => 'April',
            '05' => 'Mei',
            '06' => 'Juni',
            '07' => 'Juli',
            '08' => 'Agustus',
            '09' => 'September',
            '10' => 'Oktober',
            '11' => 'November',
            '12' => 'Desember',
        ];

        $currentYear = (int) date('Y');
        $tahunList = [(string) ($currentYear + 1), (string) $currentYear, (string) ($currentYear - 1), (string) ($currentYear - 2), (string) ($currentYear - 3)];

        $bandwithKategoriList = Schema::hasTable('m_bandwith_kategori')
            ? DB::table('m_bandwith_kategori')->where('disable', 0)->orderBy('nama_kategori_bandwith', 'asc')->get()
            : collect();

        $layananList = Schema::hasTable('m_bandwith_kategori')
            ? DB::table('m_bandwith_kategori')->where('disable', 0)->pluck('nama_kategori_bandwith')->filter()->unique()->values()->toArray()
            : ['BROADBAND', 'DEDICATED', 'SOHO', 'CORPORATE'];

        $wilayahList = Schema::hasTable('m_wilayah_perangkat')
            ? DB::table('m_wilayah_perangkat')->pluck('name_w')->filter()->unique()->toArray()
            : [];

        if (empty($wilayahList) && Schema::hasTable('m_wilayah')) {
            $wilayahList = DB::table('m_wilayah')->limit(50)->pluck('nama_kota')->filter()->unique()->toArray();
        }

        $statusBillList = Schema::hasTable('m_status_bill_lay')
            ? DB::table('m_status_bill_lay')
                ->where('hide', '0')
                ->whereNotIn('status_bill_lay', ['17', '18'])
                ->where('desc_bill_lay', 'NOT LIKE', '%cancel midtrans%')
                ->where('desc_bill_lay', 'NOT LIKE', '%expire midtrans%')
                ->get()
            : collect();

        $statusUserList = [
            '20' => 'User Aktif',
            '21' => 'User Suspend',
            '22' => 'Req. Suspend',
            '23' => 'Terminasi',
            '18' => 'Selesai Instalasi',
        ];

        $pendingRequestCount = 0;
        try {
            $this->ensureBillingRequestTable();
            $pendingRequestCount = DB::table('trx_billing_request')
                ->where('status_request', 'pending')
                ->count();
        } catch (\Throwable $e) {
            $pendingRequestCount = 0;
        }

        return view('finance.billing-layanan', [
            'user' => $request->user(),
            'invoices' => $invoices,
            'kpis' => [
                'generating' => ['count' => $generatingCount, 'amount' => $generatingAmount],
                'publish' => ['count' => $publishCount, 'amount' => $publishAmount],
                'waiting' => ['count' => $waitingCount, 'amount' => $waitingAmount],
                'paid' => ['count' => $paidCount, 'amount' => $paidAmount],
            ],
            'pendingRequestCount' => $pendingRequestCount,
            'bulanList' => $bulanList,
            'tahunList' => $tahunList,
            'bandwithKategoriList' => $bandwithKategoriList,
            'layananList' => $layananList,
            'wilayahList' => $wilayahList,
            'statusBillList' => $statusBillList,
            'statusUserList' => $statusUserList,
            'selectedBulan' => $selectedBulan,
            'selectedTahun' => $selectedTahun,
        ]);
    }

    /**
     * Batch Generate Monthly Invoice Massal
     */
    public function generateInvoice(Request $request): RedirectResponse
    {
        $request->validate([
            'bulan' => 'required',
            'tahun' => 'required',
        ]);

        $bulan = str_pad($request->input('bulan'), 2, '0', STR_PAD_LEFT);
        $tahun = (string) $request->input('tahun');
        $userCreator = Auth::user()?->nama ?? 'FINANCE';
        $jenisGenerate = $request->input('jenis_generate', 'single');
        $nomorInternet = $request->input('nomor_internet');
        $autoPublish = $request->input('auto_publish', 'yes');
        $ppnSetting = $request->input('ppn', 'default');
        $kirimWa = $request->has('kirim_wa') || $request->input('kirim_wa') == '1' || $request->input('kirim_wa') === 'true';
        $kirimEmail = $request->has('kirim_email') || $request->input('kirim_email') == '1' || $request->input('kirim_email') === 'true';
        $ignoreSequential = $request->boolean('ignore_sequential') || $request->input('ignore_sequential') == '1';

        if ($jenisGenerate === 'single' && $nomorInternet) {
            $p = Schema::hasTable('view_batchjob')
                ? DB::table('view_batchjob')->where('nomor_internet', $nomorInternet)->first()
                : DB::table('trx_batchjob_register as reg')
                    ->leftJoin('m_bandwith as b', 'reg.kode_bandwith', '=', 'b.kode_bandwith')
                    ->leftJoin('m_bandwith_kategori as bk', 'b.kode_kategori_bandwith', '=', 'bk.kode_kategori_bandwith')
                    ->where('reg.nomor_internet', $nomorInternet)
                    ->select('reg.*', 'b.nominal_bandwith', 'b.harga_bandwith', 'bk.kode_kategori_bandwith', 'bk.alias_nama_kategori', 'bk.nama_kategori_bandwith')
                    ->first();

            if (!$p) {
                return redirect()->back()->with('error', "Pelanggan dengan nomor internet {$nomorInternet} tidak ditemukan.");
            }

            $kodeBilling = "INV/{$p->nomor_internet}/{$bulan}/{$tahun}";
            $namaBulanShort = Carbon::createFromDate((int)$tahun, (int)$bulan, 1)->format('M');
            $periodeTagihan = "{$namaBulanShort} {$tahun}";

            $exists = DB::table('trx_billing_layanan')->where('kode_billing_layanan', $kodeBilling)->exists();
            if ($exists) {
                return redirect()->back()->with('info', "Invoice {$kodeBilling} sudah pernah diterbitkan sebelumnya.");
            }

            // Validasi urutan bulan invoice (sequential billing)
            $bulanInt = (int)$bulan;
            $tahunInt = (int)$tahun;
            $prevMonthInt = ($bulanInt === 1) ? 12 : ($bulanInt - 1);
            $prevYearInt = ($bulanInt === 1) ? ($tahunInt - 1) : $tahunInt;

            $custLastMonth = (int) ($p->last_month_billing ?? 0);
            $custLastYear = (int) ($p->last_year_billing ?? 0);

            // Handle jika pelanggan baru (last billing null, 0, atau <= 1970 akibat Unix Epoch)
            if ($custLastYear <= 1970 || $custLastMonth <= 0) {
                $hasPriorBilling = DB::table('trx_billing_layanan')
                    ->where('nomor_internet', $p->nomor_internet)
                    ->where('hide', 0)
                    ->exists();
                if (!$hasPriorBilling) {
                    $custLastMonth = $prevMonthInt;
                    $custLastYear = $prevYearInt;
                }
            }

            if (!$ignoreSequential && ($custLastMonth !== $prevMonthInt || $custLastYear !== $prevYearInt)) {
                $expectedName = Carbon::createFromDate($prevYearInt, $prevMonthInt, 1)->format('M Y');
                $lastStr = ($custLastMonth > 0 && $custLastYear > 1970)
                    ? Carbon::createFromDate($custLastYear, $custLastMonth, 1)->format('M Y')
                    : 'Belum Ada';
                return redirect()->back()->with('error', "Invoice periode {$periodeTagihan} tidak dapat dibuat untuk {$p->nama_pelanggan} ({$p->nomor_internet}). Invoice bulan sebelumnya ({$expectedName}) belum di-generate. Last Billing: {$lastStr}. Centang 'Abaikan Urutan Bulan' jika pelanggan baru re-aktif.");
            }

            $hargaBandwith = (float) ($p->harga_bandwith ?? $p->nominal_bandwith ?? 0);
            $potongan = (float) ($p->potongan ?? 0);
            $totalLayanan = max(0, $hargaBandwith - $potongan);
            $statusBill = '13'; // Langsung Publish Billing (tanpa Draft)
            $now = Carbon::now()->toDateTimeString();

            DB::table('trx_billing_layanan')->insert([
                'kode_billing_layanan' => $kodeBilling,
                'nomor_internet' => $p->nomor_internet,
                'kode_bandwith' => $p->kode_bandwith ?? null,
                'nominal_bandwith' => $p->nominal_bandwith ?? '0',
                'bulan_tagihan' => $bulan,
                'tahun_tagihan' => $tahun,
                'periode_tagihan' => $periodeTagihan,
                'potongan' => (string) $potongan,
                'desc_potongan' => $p->potongan_note ?? '-',
                'ppn' => ($ppnSetting === 'exclude' ? '0' : ($p->ppn_nom ?? '0.11')),
                'tax' => ($ppnSetting === 'exclude' ? '0' : ($p->ppn ?? '2')),
                'voucher' => '-',
                'total_layanan' => (string) $totalLayanan,
                'notif_mail' => $kirimEmail ? '1' : '0',
                'notif_wa' => $kirimWa ? '1' : '0',
                'status_bill_lay' => $statusBill,
                'denda' => null,
                'invoice_file' => null,
                'payment_type' => '1',
                'payment_post' => '-',
                'payment_publish' => $now,
                'date_create' => $now,
                'user_create' => $userCreator,
                'date_update' => $now,
                'user_update' => $userCreator,
                'hide' => '0',
                'islock' => null,
            ]);

            // Detail item layanan
            if (Schema::hasTable('trx_billing_layanan_detail')) {
                DB::table('trx_billing_layanan_detail')->insertOrIgnore([
                    'kode_billing_lay_detail' => "D-{$p->nomor_internet}-{$bulan}/{$tahun}-T11",
                    'kode_billing_layanan' => $kodeBilling,
                    'kode_item' => 'T11',
                    'komponen' => 'LAYANAN ' . ($p->nama_kategori_bandwith ?? 'INTERNET') . ' ' . ($p->nominal_bandwith ?? '') . ' Mbps',
                    'qty' => 1,
                    'biaya' => (string) $hargaBandwith,
                    'date_create' => $now,
                    'user_create' => $userCreator,
                    'hide' => null,
                ]);
            }

            // Log transaksi
            if (Schema::hasTable('trx_billing_layanan_log')) {
                DB::table('trx_billing_layanan_log')->insert([
                    'kode_billing_lay_log' => "LOG-{$p->nomor_internet}-{$bulan}/{$tahun}-" . time(),
                    'kode_billing_layanan' => $kodeBilling,
                    'status_bill_lay' => $statusBill,
                    'note_billing_lay' => "Single Invoice Generated by {$userCreator}" . ($ignoreSequential ? " (Bypass Sequential: Re-Aktivasi Pasca Suspend)" : ""),
                    'date_create' => $now,
                    'user_create' => $userCreator,
                    'hide' => '0',
                ]);
            }

            // Update riwayat last_month_billing dan last_year_billing di trx_batchjob_register
            if (Schema::hasTable('trx_batchjob_register')) {
                DB::table('trx_batchjob_register')
                    ->where('nomor_internet', $p->nomor_internet)
                    ->update([
                        'last_month_billing' => $bulan,
                        'last_year_billing' => $tahun,
                    ]);
            }

            return redirect()->route('finance.billing-layanan', [
                'bulan' => $bulan,
                'tahun' => $tahun,
            ])->with('success', "Invoice {$kodeBilling} berhasil dibuat" . ($ignoreSequential ? " (Re-Aktivasi Pasca Suspend)" : "") . ".");
        }

        $includeSuspend = $request->boolean('include_suspend') || $request->input('status_pelanggan') === 'all';
        $result = BillingService::generateMonthlyInvoices($bulan, $tahun, $userCreator, !$includeSuspend);

        if ($result['success']) {
            return redirect()->route('finance.billing-layanan', [
                'bulan' => $bulan,
                'tahun' => $tahun,
            ])->with('success', $result['message']);
        }

        return redirect()->back()->with('error', $result['message']);
    }

    /**
     * Publish Single Invoice Bulanan (Status 11/12 -> 13)
     */
    public function publishBillingLayanan(Request $request, ?string $kodeBilling = null): RedirectResponse
    {
        $user = Auth::user()?->nama ?? 'FINANCE';
        $decodedKode = $request->input('kode_billing') ? trim($request->input('kode_billing')) : urldecode($kodeBilling ?? '');

        try {
            $inv = DB::table('trx_billing_layanan')->where('kode_billing_layanan', $decodedKode)->first();
            if (!$inv) {
                return redirect()->back()->with('error', 'Invoice tidak ditemukan.');
            }

            $updateData = [
                'status_bill_lay' => '13', // Publish
                'payment_publish' => Carbon::now()->toDateTimeString(),
                'date_update' => Carbon::now()->toDateTimeString(),
                'user_update' => $user,
            ];

            // If payment_type is Midtrans (1) and link not yet generated or empty, generate Snap link
            if ($inv->payment_type == 1 && empty($inv->payment_respond_post)) {
                $customer = DB::table('view_batchjob')->where('nomor_internet', $inv->nomor_internet)->first();
                $customerDetails = [
                    'nama' => $customer->nama_pelanggan ?? 'Pelanggan',
                    'email' => $customer->email ?? 'billing@ims-router.net',
                    'nomor_hp' => $customer->nomor_hp ?? '08123456789',
                ];
                $amount = (float) ($inv->total_layanan ?? $inv->nominal_bandwith ?? 0);
                $midtrans = app(MidtransService::class)->generateSnapLink($decodedKode, $amount, $customerDetails);
                $updateData['payment_post'] = $midtrans['payment_post'];
                $updateData['payment_respond_post'] = $midtrans['payment_respond_post'];
                $updateData['expiry'] = $midtrans['expiry'];
            }

            DB::table('trx_billing_layanan')
                ->where('kode_billing_layanan', $decodedKode)
                ->update($updateData);

            DB::table('trx_billing_layanan_log')->insert([
                'kode_billing_lay_log' => 'LOG-' . uniqid(),
                'kode_billing_layanan' => $decodedKode,
                'status_bill_lay' => '13',
                'note_billing_lay' => "Invoice published by {$user}" . ($inv->payment_type == 1 ? " (Midtrans Link Generated)" : ""),
                'date_create' => Carbon::now()->toDateTimeString(),
                'user_create' => $user,
                'hide' => '0',
            ]);

            return redirect()->back()->with('success', "Invoice {$decodedKode} berhasil di-publish.");
        } catch (\Exception $e) {
            return redirect()->back()->with('error', 'Gagal publish invoice: ' . $e->getMessage());
        }
    }

    /**
     * Generate Link Midtrans on-demand untuk Billing Layanan
     */
    public function generateMidtransLayanan(Request $request): RedirectResponse
    {
        $user = Auth::user()?->nama ?? 'FINANCE';
        $kodeBilling = trim($request->input('kode_billing', ''));

        $inv = DB::table('trx_billing_layanan')->where('kode_billing_layanan', $kodeBilling)->first();
        if (!$inv) {
            return redirect()->back()->with('error', 'Invoice tidak ditemukan.');
        }

        try {
            $customer = DB::table('view_batchjob')->where('nomor_internet', $inv->nomor_internet)->first();
            $customerDetails = [
                'nama' => $customer->nama_pelanggan ?? 'Pelanggan',
                'email' => $customer->email ?? 'billing@ims-router.net',
                'nomor_hp' => $customer->nomor_hp ?? '08123456789',
            ];
            $amount = (float) ($inv->total_layanan ?? $inv->nominal_bandwith ?? 0);
            $midtrans = app(MidtransService::class)->generateSnapLink($kodeBilling, $amount, $customerDetails);

            DB::table('trx_billing_layanan')
                ->where('kode_billing_layanan', $kodeBilling)
                ->update([
                    'payment_type' => '1',
                    'payment_post' => $midtrans['payment_post'],
                    'payment_respond_post' => $midtrans['payment_respond_post'],
                    'expiry' => $midtrans['expiry'],
                    'date_update' => Carbon::now()->toDateTimeString(),
                    'user_update' => $user,
                ]);

            DB::table('trx_billing_layanan_log')->insert([
                'kode_billing_lay_log' => 'LOG-' . uniqid(),
                'kode_billing_layanan' => $kodeBilling,
                'status_bill_lay' => $inv->status_bill_lay,
                'note_billing_lay' => "Link Pembayaran Midtrans berhasil di-generate oleh {$user} (Berlaku s/d {$midtrans['expiry']})",
                'date_create' => Carbon::now()->toDateTimeString(),
                'user_create' => $user,
                'hide' => '0',
            ]);

            return redirect()->back()->with('success', "Link Pembayaran Midtrans untuk invoice {$kodeBilling} berhasil dibuat!");
        } catch (\Exception $e) {
            return redirect()->back()->with('error', 'Gagal generate link Midtrans: ' . $e->getMessage());
        }
    }

    /**
     * Renew Expired Link Midtrans untuk Billing Layanan
     */
    public function renewMidtransLayanan(Request $request): RedirectResponse
    {
        $user = Auth::user()?->nama ?? 'FINANCE';
        $kodeBilling = trim($request->input('kode_billing', ''));

        $inv = DB::table('trx_billing_layanan')->where('kode_billing_layanan', $kodeBilling)->first();
        if (!$inv) {
            return redirect()->back()->with('error', 'Invoice tidak ditemukan.');
        }

        try {
            $customer = DB::table('view_batchjob')->where('nomor_internet', $inv->nomor_internet)->first();
            $customerDetails = [
                'nama' => $customer->nama_pelanggan ?? 'Pelanggan',
                'email' => $customer->email ?? 'billing@ims-router.net',
                'nomor_hp' => $customer->nomor_hp ?? '08123456789',
            ];
            $amount = (float) ($inv->total_layanan ?? $inv->nominal_bandwith ?? 0);
            $rePublishCount = ((int) ($inv->re_publish ?? 0)) + 1;

            $midtrans = app(MidtransService::class)->renewSnapLink($kodeBilling, $amount, $customerDetails, [], $rePublishCount);

            DB::table('trx_billing_layanan')
                ->where('kode_billing_layanan', $kodeBilling)
                ->update([
                    'payment_type' => '1',
                    'payment_post' => $midtrans['payment_post'],
                    'payment_respond_post' => $midtrans['payment_respond_post'],
                    'expiry' => $midtrans['expiry'],
                    're_publish' => (string) $rePublishCount,
                    'status_bill_lay' => in_array($inv->status_bill_lay, ['11', '12']) ? '13' : $inv->status_bill_lay,
                    'date_update' => Carbon::now()->toDateTimeString(),
                    'user_update' => $user,
                ]);

            DB::table('trx_billing_layanan_log')->insert([
                'kode_billing_lay_log' => 'LOG-' . uniqid(),
                'kode_billing_layanan' => $kodeBilling,
                'status_bill_lay' => $inv->status_bill_lay,
                'note_billing_lay' => "Link Midtrans di-renew ke Order ID {$midtrans['order_id']} oleh {$user} (Berlaku s/d {$midtrans['expiry']})",
                'date_create' => Carbon::now()->toDateTimeString(),
                'user_create' => $user,
                'hide' => '0',
            ]);

            return redirect()->back()->with('success', "Link Midtrans untuk invoice {$kodeBilling} berhasil di-renew! Berlaku hingga " . Carbon::parse($midtrans['expiry'])->translatedFormat('d M Y H:i'));
        } catch (\Exception $e) {
            return redirect()->back()->with('error', 'Gagal renew link Midtrans: ' . $e->getMessage());
        }
    }

    /**
     * Konfirmasi Pembayaran Manual Invoice Bulanan
     */
    public function konfirmasiBayarLayanan(Request $request, ?string $kodeBilling = null): RedirectResponse
    {
        $request->validate([
            'nominal_bayar' => 'required|numeric|min:1',
            'metode_bayar' => 'required|string',
            'bank_tujuan' => 'nullable|string',
            'nama_kolektor' => 'nullable|string',
            'no_kwitansi' => 'nullable|string',
            'catatan' => 'nullable|string',
        ]);

        $user = Auth::user()?->nama ?? Auth::user()?->name ?? 'FINANCE';
        $userUpdate = mb_substr($user, 0, 50);
        $decodedKode = $request->input('kode_billing') ? trim($request->input('kode_billing')) : urldecode($kodeBilling ?? '');
        $nominal = $request->input('nominal_bayar');
        $metodeBayar = $request->input('metode_bayar');
        $namaKolektor = ucwords(strtolower(trim((string) $request->input('nama_kolektor', ''))));
        $noKwitansi = trim((string) $request->input('no_kwitansi', ''));

        if ($metodeBayar === 'cash' || $metodeBayar === '3') {
            $paymentType = '3';
            $penerima = trim((string) $request->input('bank_tujuan', ''));
            $bankList = ['cash to collector', 'cash', 'kasir / tunai', 'tunai', 'bca', 'mandiri', 'bri', 'bni', 'bsi', 'permata', 'cimb', 'bjb', 'danamon', 'transfer', 'transfer manual'];
            if ($penerima === '' || in_array(strtolower($penerima), $bankList)) {
                $penerima = 'CASH';
            }
            $bank = $namaKolektor !== '' ? "{$penerima} ({$namaKolektor})" : $penerima;
            $catatanDefault = "Pembayaran Cash to Collector Terverifikasi" . ($noKwitansi !== '' ? " [Kwitansi: {$noKwitansi}]" : "");
        } else {
            $paymentType = '2';
            $bank = $request->input('bank_tujuan') ?: 'BCA';
            $catatanDefault = "Pembayaran Transfer Bank Terverifikasi" . ($noKwitansi !== '' ? " [Ref: {$noKwitansi}]" : "");
        }

        $catatan = $request->input('catatan') ?: $catatanDefault;

        try {
            $inv = DB::table('trx_billing_layanan')->where('kode_billing_layanan', $decodedKode)->first();
            $nomorInternet = $inv?->nomor_internet;

            $updateData = [
                'status_bill_lay' => '15', // Paid
                'payment_paid' => Carbon::now()->toDateTimeString(),
                'amount_paid' => (string) $nominal,
                'merchant_type' => $bank,
                'payment_type' => $paymentType,
                'date_update' => Carbon::now()->toDateTimeString(),
                'user_update' => $userUpdate,
            ];
            if (Schema::hasColumn('trx_billing_layanan', 'destination_bank')) {
                $updateData['destination_bank'] = $bank;
            }

            DB::table('trx_billing_layanan')
                ->where('kode_billing_layanan', $decodedKode)
                ->update($updateData);

            DB::table('trx_billing_layanan_log')->insert([
                'kode_billing_lay_log' => 'LOG-' . uniqid(),
                'kode_billing_layanan' => $decodedKode,
                'status_bill_lay' => '15',
                'note_billing_lay' => "Payment verified ({$bank} - Rp " . number_format($nominal, 0, ',', '.') . "): {$catatan} by {$userUpdate}",
                'date_create' => Carbon::now()->toDateTimeString(),
                'user_create' => $userUpdate,
                'hide' => '0',
            ]);

            // Handle upload foto bukti transfer (jika diupload via modal / kamera)
            if ($request->hasFile('foto_bukti')) {
                try {
                    $file = $request->file('foto_bukti');
                    if ($file->isValid()) {
                        $rawExt = strtolower($file->getClientOriginalExtension() ?: 'jpg');
                        $ext = in_array($rawExt, ['jpg', 'jpeg', 'png', 'webp', 'pdf']) ? $rawExt : 'jpg';
                        $filename = 'proof_' . preg_replace('/[^a-zA-Z0-9]/', '_', $decodedKode) . '_' . time() . '.' . $ext;
                        $uploadPath = public_path('uploads/bukti_transfer');
                        if (!file_exists($uploadPath)) {
                            \Illuminate\Support\Facades\File::ensureDirectoryExists($uploadPath, 0775, true);
                        }
                        $file->move($uploadPath, $filename);
                        $proofUrl = asset('uploads/bukti_transfer/' . $filename);

                        if (Schema::hasTable('payment_confirmations')) {
                            $existPc = DB::table('payment_confirmations')
                                ->where('kode_billing_layanan', $decodedKode)
                                ->orWhere('kode_billing_layanan', str_replace('/', '-', $decodedKode))
                                ->orWhere('kode_billing_layanan', str_replace('-', '/', $decodedKode))
                                ->first();

                            if ($existPc) {
                                $pcUpdate = [
                                    'status' => 'approved',
                                    'verified_at' => Carbon::now()->toDateTimeString(),
                                    'admin_notes' => "Diverifikasi oleh {$userUpdate} via Approval Billing Layanan",
                                    'updated_at' => Carbon::now()->toDateTimeString(),
                                ];
                                if ($proofUrl) {
                                    $pcUpdate['proof_file'] = $proofUrl;
                                }
                                if (Schema::hasColumn('payment_confirmations', 'destination_bank')) {
                                    $pcUpdate['destination_bank'] = $bank;
                                }
                                DB::table('payment_confirmations')
                                    ->where('id', $existPc->id)
                                    ->update($pcUpdate);
                            } else {
                                $pcInsert = [
                                    'kode_billing_layanan' => $decodedKode,
                                    'customer_id' => $nomorInternet,
                                    'status' => 'approved',
                                    'verified_at' => Carbon::now()->toDateTimeString(),
                                    'notes' => $catatan,
                                    'admin_notes' => "Diupload & diverifikasi oleh {$userUpdate}",
                                    'created_at' => Carbon::now()->toDateTimeString(),
                                    'updated_at' => Carbon::now()->toDateTimeString(),
                                ];
                                if ($proofUrl) {
                                    $pcInsert['proof_file'] = $proofUrl;
                                }
                                if (Schema::hasColumn('payment_confirmations', 'destination_bank')) {
                                    $pcInsert['destination_bank'] = $bank;
                                }
                                DB::table('payment_confirmations')->insert($pcInsert);
                            }
                        }
                    }
                } catch (\Throwable $e) {
                    Log::warning('Upload foto bukti notice: ' . $e->getMessage());
                }
            }

            // Sinkronisasi status di tabel payment_confirmations menjadi approved
            try {
                if (Schema::hasTable('payment_confirmations')) {
                    DB::table('payment_confirmations')
                        ->where('kode_billing_layanan', $decodedKode)
                        ->orWhere('kode_billing_layanan', str_replace('/', '-', $decodedKode))
                        ->orWhere('kode_billing_layanan', str_replace('-', '/', $decodedKode))
                        ->update([
                            'status' => 'approved',
                            'verified_at' => Carbon::now()->toDateTimeString(),
                            'admin_notes' => "Diverifikasi oleh {$userUpdate} via Approval Billing Layanan",
                            'updated_at' => Carbon::now()->toDateTimeString(),
                        ]);
                }
            } catch (\Throwable $e) {
                Log::info('Update local payment_confirmations note: ' . $e->getMessage());
            }

            // Cross-database update ke database ptmsn jika ada
            try {
                $escapedKode = addslashes($decodedKode);
                $escapedAlt1 = addslashes(str_replace('/', '-', $decodedKode));
                $escapedAlt2 = addslashes(str_replace('-', '/', $decodedKode));
                $nowStr = Carbon::now()->toDateTimeString();
                $adminNoteStr = addslashes("Diverifikasi oleh {$userUpdate} via Approval Billing Layanan");

                try {
                    DB::statement("
                        UPDATE ptmsn.payment_confirmations 
                        SET status = 'approved',
                            verified_at = '{$nowStr}',
                            admin_notes = '{$adminNoteStr}',
                            updated_at = '{$nowStr}'
                        WHERE kode_billing_layanan IN ('{$escapedKode}', '{$escapedAlt1}', '{$escapedAlt2}')
                    ");
                } catch (\Throwable $e) {
                    try {
                        DB::statement("
                            UPDATE ptmsn.payment_confirmations 
                            SET status = 'approved'
                            WHERE kode_billing_layanan IN ('{$escapedKode}', '{$escapedAlt1}', '{$escapedAlt2}')
                        ");
                    } catch (\Throwable $e2) {
                        // Ignore jika ptmsn bukan database lokal
                    }
                }
            } catch (\Throwable $e) {
                // Ignore jika ptmsn bukan database lokal
            }

            // Auto Unsuspend & Prorate Penyesuaian Tagihan Bulan Berjalan
            $unsuspendInfo = '';
            if ($nomorInternet) {
                $unsuspendInfo = $this->handleAutoUnsuspendAndProrate($nomorInternet, $userUpdate, $decodedKode, $bank);
            }

            // Dispatch background job kirim email konfirmasi pembayaran lunas ke pelanggan
            try {
                \App\Jobs\SendPaymentSuccessMailJob::dispatch($decodedKode, [
                    'nominal' => $nominal,
                    'metode_bayar' => $bank,
                    'catatan' => $catatan,
                    'user' => $userUpdate,
                ]);
            } catch (\Throwable $qe) {
                Log::warning("Gagal dispatch SendPaymentSuccessMailJob di konfirmasiBayarLayanan: " . $qe->getMessage());
            }

            return redirect()->back()->with('success', "Pembayaran invoice {$decodedKode} sebesar Rp " . number_format($nominal, 0, ',', '.') . " berhasil diverifikasi{$unsuspendInfo}");
        } catch (\Exception $e) {
            return redirect()->back()->with('error', 'Gagal konfirmasi pembayaran: ' . $e->getMessage());
        }
    }

    /**
     * Adjustment Diskon Potongan / Denda Invoice Bulanan
     */
    public function adjustBillingLayanan(Request $request, ?string $kodeBilling = null): RedirectResponse
    {
        $request->validate([
            'potongan' => 'nullable|numeric|min:0',
            'denda' => 'nullable|numeric|min:0',
            'desc_potongan' => 'nullable|string',
            'note_adjustment' => 'nullable|string',
        ]);

        $user = Auth::user()?->nama ?? 'FINANCE';
        $decodedKode = $request->input('kode_billing') ? trim($request->input('kode_billing')) : urldecode($kodeBilling ?? '');

        $inv = DB::table('trx_billing_layanan')->where('kode_billing_layanan', $decodedKode)->first();
        if (!$inv) {
            return redirect()->back()->with('error', 'Invoice tidak ditemukan.');
        }

        $potongan = (float) $request->input('potongan', $inv->potongan ?? 0);
        $denda = (float) $request->input('denda', $inv->denda ?? 0);
        $descPotongan = $request->input('desc_potongan', $inv->desc_potongan);
        $noteAdj = $request->input('note_adjustment', 'Penyesuaian tagihan oleh ' . $user);

        // Hitung total baru dari detail pokok
        $subtotal = DB::table('trx_billing_layanan_detail')
            ->where('kode_billing_layanan', $decodedKode)
            ->where('kode_item', 'T11')
            ->sum('biaya');

        if ($subtotal <= 0) {
            $subtotal = (float) $inv->total_layanan;
        }

        $totalBaru = max(0, $subtotal - $potongan + $denda);

        try {
            DB::table('trx_billing_layanan')
                ->where('kode_billing_layanan', $decodedKode)
                ->update([
                    'potongan' => (string) $potongan,
                    'desc_potongan' => $descPotongan,
                    'denda' => $denda > 0 ? (string) $denda : null,
                    'total_layanan' => (string) $totalBaru,
                    'note_adjusment' => $noteAdj,
                    'date_update' => Carbon::now()->toDateTimeString(),
                    'user_update' => $user,
                ]);

            DB::table('trx_billing_layanan_log')->insert([
                'kode_billing_lay_log' => 'LOG-' . uniqid(),
                'kode_billing_layanan' => $decodedKode,
                'status_bill_lay' => $inv->status_bill_lay,
                'note_billing_lay' => "Adjustment: Diskon Rp " . number_format($potongan, 0, ',', '.') . ", Denda Rp " . number_format($denda, 0, ',', '.') . " -> Total Rp " . number_format($totalBaru, 0, ',', '.') . " ({$noteAdj})",
                'date_create' => Carbon::now()->toDateTimeString(),
                'user_create' => $user,
                'hide' => '0',
            ]);

            return redirect()->back()->with('success', "Penyesuaian invoice {$decodedKode} berhasil disimpan. Total baru: Rp " . number_format($totalBaru, 0, ',', '.'));
        } catch (\Exception $e) {
            return redirect()->back()->with('error', 'Gagal melakukan penyesuaian tagihan: ' . $e->getMessage());
        }
    }

    /**
     * Membatalkan Pembayaran (Rollback Approval) Invoice Bulanan
     */
    public function rollbackBillingLayanan(Request $request, ?string $kodeBilling = null): RedirectResponse
    {
        if (Auth::user()?->isCeo()) {
            return redirect()->back()->with('error', 'Akses ditolak. CEO hanya memiliki izin view.');
        }

        $user = Auth::user()?->nama ?? Auth::user()?->name ?? 'FINANCE';
        $userUpdate = mb_substr($user, 0, 50);
        $decodedKode = $request->input('kode_billing') ? trim($request->input('kode_billing')) : urldecode($kodeBilling ?? '');
        $alasan = trim((string) $request->input('alasan', ''));

        if (empty($decodedKode)) {
            return redirect()->back()->with('error', 'Kode billing tidak valid.');
        }

        try {
            $inv = DB::table('trx_billing_layanan')->where('kode_billing_layanan', $decodedKode)->first();
            if (!$inv) {
                return redirect()->back()->with('error', 'Invoice tidak ditemukan.');
            }

            if ((string) $inv->status_bill_lay !== '15') {
                return redirect()->back()->with('error', "Invoice {$decodedKode} belum lunas atau bukan berstatus PAID (Lunas).");
            }

            // Kembalikan status tagihan: jika Midtrans kembalikan ke '14' (waiting payment), jika manual/transfer ke '13' (publish billing)
            $pType = (string) ($inv->payment_type ?? '1');
            $newStatus = ($pType === '1') ? '14' : '13';

            $noteLog = "Pembatalan pembayaran (Rollback approval) oleh {$userUpdate}" . ($alasan !== '' ? ". Alasan: {$alasan}" : "");

            DB::beginTransaction();

            $updateData = [
                'status_bill_lay' => $newStatus,
                'payment_paid' => null,
                'amount_paid' => null,
                'payment_cancel' => Carbon::now()->toDateTimeString(),
                'payment_respond_cancel' => json_encode([
                    'status' => 'cancelled',
                    'action' => 'rollback_approval',
                    'note' => $noteLog,
                    'user' => $userUpdate,
                    'reason' => $alasan ?: null,
                    'cancelled_at' => Carbon::now()->toDateTimeString(),
                ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE),
                'date_update' => Carbon::now()->toDateTimeString(),
                'user_update' => $userUpdate,
            ];

            DB::table('trx_billing_layanan')
                ->where('kode_billing_layanan', $decodedKode)
                ->update($updateData);

            DB::table('trx_billing_layanan_log')->insert([
                'kode_billing_lay_log' => 'LOG-' . uniqid(),
                'kode_billing_layanan' => $decodedKode,
                'status_bill_lay' => $newStatus,
                'note_billing_lay' => $noteLog,
                'date_create' => Carbon::now()->toDateTimeString(),
                'user_create' => $userUpdate,
                'hide' => '0',
            ]);

            // Kembalikan payment_confirmations jika ada
            if (Schema::hasTable('payment_confirmations')) {
                DB::table('payment_confirmations')
                    ->where('kode_billing_layanan', $decodedKode)
                    ->orWhere('kode_billing_layanan', str_replace('/', '-', $decodedKode))
                    ->orWhere('kode_billing_layanan', str_replace('-', '/', $decodedKode))
                    ->update([
                        'status' => 'pending',
                        'verified_at' => null,
                        'admin_notes' => "Approval dibatalkan oleh {$userUpdate}" . ($alasan !== '' ? ": {$alasan}" : ""),
                        'updated_at' => Carbon::now()->toDateTimeString(),
                    ]);
            }

            // Cross-database update ke database ptmsn jika ada
            try {
                $escapedKode = addslashes($decodedKode);
                $escapedAlt1 = addslashes(str_replace('/', '-', $decodedKode));
                $escapedAlt2 = addslashes(str_replace('-', '/', $decodedKode));
                $nowStr = Carbon::now()->toDateTimeString();
                $adminNoteStr = addslashes("Approval dibatalkan oleh {$userUpdate}" . ($alasan !== '' ? ": {$alasan}" : ""));

                DB::statement("
                    UPDATE ptmsn.payment_confirmations 
                    SET status = 'pending',
                        verified_at = NULL,
                        admin_notes = '{$adminNoteStr}',
                        updated_at = '{$nowStr}'
                    WHERE kode_billing_layanan IN ('{$escapedKode}', '{$escapedAlt1}', '{$escapedAlt2}')
                ");
            } catch (\Throwable $e) {
                // Ignore jika ptmsn bukan database lokal
            }

            DB::commit();

            return redirect()->back()->with('success', "Pembayaran invoice {$decodedKode} berhasil dibatalkan. Status dikembalikan ke Belum Bayar.");
        } catch (\Exception $e) {
            DB::rollBack();
            return redirect()->back()->with('error', 'Gagal membatalkan pembayaran: ' . $e->getMessage());
        }
    }

    /**
     * Penyesuaian Harga, Potongan/Diskon, dan PPN Pelanggan (trx_batchjob_register)
     */
    public function adjustCustomerPricing(Request $request, ?string $nomorInternet = null): RedirectResponse
    {
        $nomorInternet = $request->input('nomor_internet', $nomorInternet);

        $request->validate([
            'nomor_internet' => 'required|string',
            'potongan' => 'nullable|numeric|min:0',
            'potongan_note' => 'nullable|string|max:255',
            'ppn_type' => 'required|in:none,include,exclude',
            'ppn_percent' => 'nullable|numeric|min:0|max:100',
            'update_unpaid_invoices' => 'nullable',
        ]);

        $user = Auth::user()?->nama ?? 'FINANCE';
        $customer = DB::table('trx_batchjob_register')->where('nomor_internet', $nomorInternet)->first();
        if (!$customer) {
            return redirect()->back()->with('error', "Pelanggan dengan No. Internet {$nomorInternet} tidak ditemukan.");
        }

        $potongan = (float) $request->input('potongan', 0);
        $potonganNote = $request->input('potongan_note', '');
        $ppnType = $request->input('ppn_type', 'none');
        $ppnPercent = (float) $request->input('ppn_percent', 11);

        if ($ppnType === 'none') {
            $ppn = '2'; // Non-PPN
            $ppnNom = 0;
        } else {
            $ppn = '1'; // Include / Exclude PPN
            $ppnNom = round($ppnPercent / 100, 4);
        }

        try {
            DB::table('trx_batchjob_register')
                ->where('nomor_internet', $nomorInternet)
                ->update([
                    'potongan' => (string) $potongan,
                    'potongan_note' => $potonganNote ?: null,
                    'ppn' => $ppn,
                    'ppn_nom' => (string) $ppnNom,
                    'date_update' => Carbon::now()->toDateTimeString(),
                    'user_update' => $user,
                ]);

            $updatedInvoices = 0;
            $shouldUpdateInvoices = $request->has('update_unpaid_invoices') && ($request->input('update_unpaid_invoices') == '1' || $request->input('update_unpaid_invoices') === true || $request->input('update_unpaid_invoices') === 'on');

            if ($shouldUpdateInvoices) {
                // Update open/unpaid monthly invoices
                $queryUnpaid = DB::table('trx_billing_layanan')
                    ->where('nomor_internet', $nomorInternet);

                if (Schema::hasColumn('trx_billing_layanan', 'status_bill_lay')) {
                    $queryUnpaid->where('status_bill_lay', '!=', '15');
                } elseif (Schema::hasColumn('trx_billing_layanan', 'status_bayar')) {
                    $queryUnpaid->where('status_bayar', '!=', '1');
                }

                $unpaidInvoices = $queryUnpaid->get();

                foreach ($unpaidInvoices as $inv) {
                    $hargaBw = (float) ($inv->nominal_bandwith ?? $inv->harga_bandwith ?? 0);
                    if ($hargaBw <= 0 && !empty($customer->kode_bandwith)) {
                        $paket = DB::table('m_bandwith')->where('kode_bandwith', $customer->kode_bandwith)->first();
                        $hargaBw = (float) ($paket->harga_bandwith ?? $paket->nominal_bandwith ?? 0);
                    }
                    if ($hargaBw <= 0) {
                        $hargaBw = max(0, (float) ($inv->total_layanan ?? 0) + (float) ($inv->potongan ?? 0));
                    }

                    $subtotal = max(0, $hargaBw - $potongan);
                    $ppnVal = ($ppnType === 'exclude') ? ($subtotal * $ppnNom) : 0;
                    $totalLayanan = $subtotal + $ppnVal;

                    $updateInv = [
                        'potongan' => (string) $potongan,
                        'desc_potongan' => $potonganNote ?: ($inv->desc_potongan ?? '-'),
                        'ppn' => (string) $ppnVal,
                        'total_layanan' => (string) $totalLayanan,
                        'date_update' => Carbon::now()->toDateTimeString(),
                        'user_update' => $user,
                    ];

                    DB::table('trx_billing_layanan')
                        ->where('kode_billing_layanan', $inv->kode_billing_layanan)
                        ->update($updateInv);

                    $updatedInvoices++;
                }
            }

            $infoMsg = "Berhasil memperbarui potongan & PPN untuk pelanggan {$customer->nama_pelanggan} ({$nomorInternet}).";
            if ($updatedInvoices > 0) {
                $infoMsg .= " Otomatis memperbarui {$updatedInvoices} invoice tagihan berjalan.";
            }

            return redirect()->back()->with('success', $infoMsg);
        } catch (\Exception $e) {
            return redirect()->back()->with('error', 'Gagal menyimpan penyesuaian: ' . $e->getMessage());
        }
    }


    /**
     * Hapus Tagihan Billing Layanan
     */
    public function deleteBillingLayanan(Request $request, ?string $kodeBilling = null): RedirectResponse
    {
        $user = Auth::user()?->nama ?? 'FINANCE';
        $decodedKode = $request->input('kode_billing') ? trim($request->input('kode_billing')) : urldecode($kodeBilling ?? '');

        try {
            if (empty($decodedKode)) {
                return redirect()->back()->with('error', 'Kode billing tidak valid.');
            }

            if (Schema::hasTable('trx_billing_layanan_detail')) {
                DB::table('trx_billing_layanan_detail')->where('kode_billing_layanan', $decodedKode)->delete();
            }

            if (Schema::hasTable('trx_billing_layanan_log')) {
                DB::table('trx_billing_layanan_log')->where('kode_billing_layanan', $decodedKode)->delete();
            }

            DB::table('trx_billing_layanan')->where('kode_billing_layanan', $decodedKode)->delete();

            return redirect()->back()->with('success', "Invoice tagihan {$decodedKode} berhasil dihapus!");
        } catch (\Exception $e) {
            return redirect()->back()->with('error', 'Gagal menghapus tagihan: ' . $e->getMessage());
        }
    }

    /**
     * Change Payment Method for Billing Layanan (1: Midtrans, 2: Manual Transfer, 3: Cash To Collector)
     */
    public function changePaymentMethodLayanan(Request $request, ?string $kodeBilling = null): RedirectResponse
    {
        $request->validate([
            'payment_type' => 'required|in:1,2,3',
        ]);

        $user = Auth::user()?->nama ?? 'FINANCE';
        $decodedKode = $request->input('kode_billing') ? trim($request->input('kode_billing')) : urldecode($kodeBilling ?? '');
        $paymentType = (string) $request->input('payment_type');
        $paymentTypeName = $paymentType == '1' ? 'Midtrans' : ($paymentType == '2' ? 'Manual Transfer' : 'Cash To Collector');

        try {
            DB::table('trx_billing_layanan')
                ->where('kode_billing_layanan', $decodedKode)
                ->update([
                    'payment_type' => $paymentType,
                    'status_bill_lay' => '20', // Change Payment Method
                    'date_update' => Carbon::now()->toDateTimeString(),
                    'user_update' => $user,
                ]);

            DB::table('trx_billing_layanan_log')->insert([
                'kode_billing_lay_log' => 'LOG-' . uniqid(),
                'kode_billing_layanan' => $decodedKode,
                'status_bill_lay' => '20',
                'note_billing_lay' => "Metode pembayaran diubah ke {$paymentTypeName} oleh {$user}",
                'date_create' => Carbon::now()->toDateTimeString(),
                'user_create' => $user,
                'hide' => '0',
            ]);

            return redirect()->back()->with('success', "Metode pembayaran invoice {$decodedKode} berhasil diubah ke {$paymentTypeName}!");
        } catch (\Exception $e) {
            return redirect()->back()->with('error', 'Gagal mengubah metode pembayaran: ' . $e->getMessage());
        }
    }

    /**
     * Change Payment Method for Billing Registrasi (1: Midtrans, 2: Manual Transfer, 3: Cash To Collector)
     */
    public function changePaymentMethodRegistrasi(Request $request, ?string $kodeBilling = null): RedirectResponse
    {
        $request->validate([
            'payment_type' => 'required|in:1,2,3',
        ]);

        $user = Auth::user()?->nama ?? 'FINANCE';
        $decodedKode = $request->input('kode_billing') ? trim($request->input('kode_billing')) : urldecode($kodeBilling ?? '');
        $paymentType = (string) $request->input('payment_type');
        $paymentTypeName = $paymentType == '1' ? 'Midtrans' : ($paymentType == '2' ? 'Manual Transfer' : 'Cash To Collector');

        try {
            DB::table('trx_billing_registrasi')
                ->where('kode_billing_registrasi', $decodedKode)
                ->update([
                    'payment_type' => $paymentType,
                    'status_bill_reg' => '19', // Change Payment Method
                    'date_update' => Carbon::now()->toDateTimeString(),
                    'user_update' => $user,
                ]);

            DB::table('trx_billing_registrasi_log')->insert([
                'kode_billing_regis_log' => 'LOG-' . uniqid(),
                'kode_billing_regis_log' => $decodedKode,
                'status_bill_reg' => '19',
                'note_billing_reg' => "Metode pembayaran registrasi diubah ke {$paymentTypeName} oleh {$user}",
                'date_create' => Carbon::now()->toDateTimeString(),
                'user_create' => $user,
                'hide' => '0',
            ]);

            return redirect()->back()->with('success', "Metode pembayaran registrasi {$decodedKode} berhasil diubah ke {$paymentTypeName}!");
        } catch (\Exception $e) {
            return redirect()->back()->with('error', 'Gagal mengubah metode pembayaran: ' . $e->getMessage());
        }
    }

    /**
     * AJAX Endpoint: Get Detail Breakdown Invoice
     */
    public function getBillingLayananDetail(Request $request, ?string $kodeBilling = null): JsonResponse
    {
        $decodedKode = $request->input('kode_billing') ?: ($request->input('kode') ?: urldecode($kodeBilling ?? ''));

        $invoice = DB::table('view_billing_layanan')
            ->where('kode_billing_layanan', $decodedKode)
            ->first();

        if (!$invoice) {
            return response()->json(['error' => 'Invoice tidak ditemukan'], 404);
        }

        if (Schema::hasTable('trx_billing_layanan')) {
            $trx = DB::table('trx_billing_layanan')->where('kode_billing_layanan', $decodedKode)->first();
            if ($trx) {
                if (!empty($trx->merchant_type)) {
                    $invoice->merchant_type = $trx->merchant_type;
                }
                if (isset($trx->payment_type) && $trx->payment_type !== null && $trx->payment_type !== '') {
                    $invoice->payment_type = (string) $trx->payment_type;
                }
            }
        }

        $items = DB::table('trx_billing_layanan_detail')
            ->where('kode_billing_layanan', $decodedKode)
            ->get();

        $logs = DB::table('trx_billing_layanan_log')
            ->where('kode_billing_layanan', $decodedKode)
            ->orderBy('date_create', 'desc')
            ->limit(10)
            ->get();

        $confirmation = null;
        if (Schema::hasTable('payment_confirmations')) {
            $confirmation = DB::table('payment_confirmations')
                ->where('kode_billing_layanan', $decodedKode)
                ->orWhere('kode_billing_layanan', str_replace('/', '-', $decodedKode))
                ->orWhere('kode_billing_layanan', str_replace('-', '/', $decodedKode))
                ->orderBy('id', 'desc')
                ->first();
        }

        if (!$confirmation) {
            try {
                $escapedKode = addslashes($decodedKode);
                $escapedAlt1 = addslashes(str_replace('/', '-', $decodedKode));
                $escapedAlt2 = addslashes(str_replace('-', '/', $decodedKode));
                $ptmsnConf = DB::selectOne("
                    SELECT * FROM ptmsn.payment_confirmations 
                    WHERE kode_billing_layanan IN ('{$escapedKode}', '{$escapedAlt1}', '{$escapedAlt2}')
                    ORDER BY id DESC
                    LIMIT 1
                ");
                if ($ptmsnConf) {
                    $confirmation = $ptmsnConf;
                }
            } catch (\Throwable $e) {}
        }

        return response()->json([
            'invoice' => $invoice,
            'items' => $items,
            'logs' => $logs,
            'confirmation' => $confirmation,
        ]);
    }

    /**
     * Export Data Invoice Bulanan to CSV
     */
    /**
     * Export Excel Billing Layanan sesuai filter aktif
     */
    public function exportBillingLayanan(Request $request): \Symfony\Component\HttpFoundation\BinaryFileResponse
    {
        $query = DB::table('view_billing_layanan');

        $selectedBulan = $request->has('bulan') ? $request->input('bulan') : date('m');
        $selectedTahun = $request->has('tahun') ? $request->input('tahun') : date('Y');

        if ($selectedBulan !== '' && $selectedBulan !== null) {
            $query->where('bulan_tagihan', str_pad($selectedBulan, 2, '0', STR_PAD_LEFT));
        }
        if ($selectedTahun !== '' && $selectedTahun !== null) {
            $query->where('tahun_tagihan', $selectedTahun);
        }
        if ($request->filled('layanan')) {
            $query->where('nama_kategori_bandwith', $request->input('layanan'));
        }
        if ($request->filled('status_user')) {
            $query->where('status_reg', $request->input('status_user'));
        }
        if ($request->filled('status_bayar')) {
            $statusBayar = trim((string) $request->input('status_bayar'));
            if ($statusBayar === 'menunggu_verifikasi' || $statusBayar === 'waiting_verification') {
                $pendingKodes = [];
                if (Schema::hasTable('payment_confirmations')) {
                    try {
                        foreach (DB::table('payment_confirmations')->where('status', '!=', 'approved')->where('status', '!=', 'rejected')->pluck('kode_billing_layanan') as $k) {
                            if (!empty($k)) {
                                $pendingKodes[] = $k;
                                $pendingKodes[] = str_replace('/', '-', $k);
                                $pendingKodes[] = str_replace('-', '/', $k);
                            }
                        }
                    } catch (\Throwable $e) {}
                }
                $pendingKodes = array_values(array_unique(array_filter($pendingKodes)));
                $query->where(function ($q) use ($pendingKodes) {
                    $q->where('status_bill_lay', '!=', '15');
                    if (!empty($pendingKodes)) {
                        $q->whereIn('kode_billing_layanan', $pendingKodes);
                    } else {
                        $q->where('status_bill_lay', '14');
                    }
                });
            } else {
                $query->where('status_bill_lay', $statusBayar);
            }
        }
        if ($request->filled('wilayah')) {
            $this->applyWilayahFilter($query, (string) $request->input('wilayah'));
        }
        if ($request->filled('metode_bayar')) {
            $query->where('payment_type', $request->input('metode_bayar'));
        }
        if ($request->filled('search')) {
            $search = trim($request->input('search'));
            $query->where(function ($q) use ($search) {
                $q->where('kode_billing_layanan', 'LIKE', "%{$search}%")
                  ->orWhere('nomor_internet', 'LIKE', "%{$search}%")
                  ->orWhere('nama_pelanggan', 'LIKE', "%{$search}%")
                  ->orWhere('invoice_file', 'LIKE', "%{$search}%");
            });
        }

        $invoices = $query->orderByDesc(DB::raw("COALESCE(NULLIF(payment_paid, ''), date_update, date_create)"))->get();

        $headers = [
            'No Invoice',
            'No Layanan / Internet',
            'Nama Pelanggan',
            'Kategori Layanan',
            'Bandwidth (Mbps)',
            'Periode',
            'Tagihan (Rp)',
            'Potongan (Rp)',
            'Denda (Rp)',
            'Total Bayar (Rp)',
            'Jumlah Dibayar (Rp)',
            'Status Tagihan',
            'Metode Pembayaran',
            'Tanggal Terbit',
            'Tanggal Bayar',
            'Wilayah Pasang',
        ];
        $widths = [24, 18, 28, 20, 15, 14, 16, 15, 14, 16, 18, 18, 22, 20, 20, 20];

        $periodeLabel = ($selectedBulan ?: 'Semua') . '/' . ($selectedTahun ?: 'Semua');
        $subtitle = "Periode: {$periodeLabel} | Total Data: " . $invoices->count() . " | Dicetak: " . date('d/m/Y H:i');

        $filePath = \App\Services\ExcelExportService::generateXlsx(
            'REKAP BILLING LAYANAN BULANAN',
            $subtitle,
            $headers,
            $widths,
            function (callable $writeRow) use ($invoices) {
                foreach ($invoices as $inv) {
                    $methodStr = $inv->merchant_type ?? ($inv->desc_payment_type ?? ($inv->payment_type == 1 ? 'Midtrans' : ($inv->payment_type == 3 ? 'Cash To Collector' : 'Manual Transfer')));
                    $writeRow([
                        $inv->kode_billing_layanan ?? '',
                        $inv->nomor_internet ?? '',
                        $inv->nama_pelanggan ?? '',
                        $inv->nama_kategori_bandwith ?? '',
                        $inv->nominal_bandwith ?? '',
                        $inv->periode_tagihan ?? '',
                        (float) ($inv->harga_bandwith ?? $inv->total_layanan ?? 0),
                        (float) ($inv->potongan ?? 0),
                        (float) ($inv->denda ?? 0),
                        (float) ($inv->total_layanan ?? 0),
                        (float) ($inv->amount_paid ?? 0),
                        $inv->desc_bill_lay ?? '',
                        $methodStr,
                        $inv->payment_publish ?? $inv->date_create ?? '',
                        $inv->payment_paid ?? '',
                        $inv->nama_kota_pasang ?? '',
                    ]);
                }
            }
        );

        $filename = 'rekap_billing_layanan_' . date('Ymd_His') . '.xlsx';

        return response()->download($filePath, $filename, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ])->deleteFileAfterSend(true);
    }

    // =========================================================================
    // BILLING REGISTRASI (TAGIHAN PASANG BARU)
    // =========================================================================

    /**
     * Menu Billing Registrasi (Tagihan Pendaftaran / Pasang Baru)
     */
    public function billingRegistrasi(Request $request): View
    {
        $perPage = (int) $request->input('per_page', 10);
        if (!in_array($perPage, [10, 25, 50, 100])) {
            $perPage = 10;
        }

        $query = DB::table('view_billing_reg');

        // Filters
        if ($request->filled('layanan')) {
            $query->where('nama_kategori_bandwith', $request->input('layanan'));
        }
        if ($request->filled('status_bayar')) {
            $statusBayar = trim((string)$request->input('status_bayar'));
            if ($statusBayar === 'menunggu_verifikasi' || $statusBayar === 'waiting_verification') {
                $pendingKodes = collect();
                if (Schema::hasTable('payment_confirmations')) {
                    $pendingKodes = DB::table('payment_confirmations')
                        ->where('status', '!=', 'approved')
                        ->where('status', '!=', 'rejected')
                        ->pluck('kode_billing_layanan')
                        ->filter()
                        ->toArray();
                }

                $expandedKodes = [];
                foreach ($pendingKodes as $k) {
                    $expandedKodes[] = $k;
                    $expandedKodes[] = str_replace('/', '-', $k);
                    $expandedKodes[] = str_replace('-', '/', $k);
                }
                $expandedKodes = array_unique(array_filter($expandedKodes));

                $query->where(function ($q) use ($expandedKodes) {
                    $q->where('status_bill_reg', '!=', '14');
                    if (!empty($expandedKodes)) {
                        $q->whereIn('kode_billing_registrasi', $expandedKodes);
                    } else {
                        $q->where('payment_type', '2');
                    }
                });
            } else {
                $query->where('status_bill_reg', $statusBayar);
            }
        }
        if ($request->filled('wilayah')) {
            $query->where('alamat_p', 'LIKE', '%' . $request->input('wilayah') . '%');
        }
        if ($request->filled('metode_bayar')) {
            $query->where('payment_type', $request->input('metode_bayar'));
        }
        if ($request->filled('search')) {
            $search = trim($request->input('search'));
            $query->where(function ($q) use ($search) {
                $q->where('kode_billing_registrasi', 'LIKE', "%{$search}%")
                  ->orWhere('nomor_internet', 'LIKE', "%{$search}%")
                  ->orWhere('nama_pelanggan', 'LIKE', "%{$search}%");
            });
        }

        // HIGH PERFORMANCE: 1 SINGLE AGGREGATED QUERY for Billing Registrasi KPIs
        $kpi = DB::table('trx_billing_registrasi')
            ->selectRaw("
                COUNT(*) as total_count,
                COUNT(CASE WHEN (status_bill_reg IN ('11', '11.1') OR status_bill_reg IS NULL) AND payment_publish IS NULL THEN 1 END) as draft_count,
                COUNT(CASE WHEN status_bill_reg = '12' OR payment_publish IS NOT NULL THEN 1 END) as published_count,
                COUNT(CASE WHEN payment_type = '1' THEN 1 END) as midtrans_count,
                COUNT(CASE WHEN payment_type IN ('2', '3') THEN 1 END) as manual_count
            ")
            ->first();

        $kpiTotal = (int) ($kpi->total_count ?? 0);
        $kpiDraft = (int) ($kpi->draft_count ?? 0);
        $kpiPublished = (int) ($kpi->published_count ?? 0);
        $kpiMidtrans = (int) ($kpi->midtrans_count ?? 0);
        $kpiManual = (int) ($kpi->manual_count ?? 0);

        $registrations = $query->orderBy('date_create', 'desc')
            ->paginate($perPage)
            ->withQueryString();

        $layananList = Schema::hasTable('m_bandwith_kategori')
            ? DB::table('m_bandwith_kategori')->pluck('nama_kategori_bandwith')->filter()->unique()->toArray()
            : ['BROADBAND', 'DEDICATED', 'SOHO', 'CORPORATE'];

        $wilayahList = Schema::hasTable('m_wilayah_perangkat')
            ? DB::table('m_wilayah_perangkat')->pluck('name_w')->filter()->unique()->toArray()
            : [];

        if (empty($wilayahList) && Schema::hasTable('m_wilayah')) {
            $wilayahList = DB::table('m_wilayah')->limit(50)->pluck('nama_kota')->filter()->unique()->toArray();
        }

        $statusBillRegList = Schema::hasTable('m_status_bill_reg')
            ? DB::table('m_status_bill_reg')
                ->where('hide', '0')
                ->whereNotIn('status_bill_reg', ['17', '18'])
                ->where('desc_bill_reg', 'NOT LIKE', '%cancel midtrans%')
                ->where('desc_bill_reg', 'NOT LIKE', '%expire midtrans%')
                ->get()
            : collect();

        return view('finance.billing-registrasi', [
            'user' => $request->user(),
            'registrations' => $registrations,
            'kpis' => [
                'total' => $kpiTotal,
                'draft' => $kpiDraft,
                'published' => $kpiPublished,
                'midtrans' => $kpiMidtrans,
                'manual' => $kpiManual,
            ],
            'layananList' => $layananList,
            'wilayahList' => $wilayahList,
            'statusBillRegList' => $statusBillRegList,
        ]);
    }

    /**
     * Publish Billing Registrasi
     */
    public function publishBillingRegistrasi(Request $request, ?string $kodeBilling = null): RedirectResponse
    {
        $user = Auth::user()?->nama ?? 'FINANCE';
        $decodedKode = $request->input('kode_billing') ? trim($request->input('kode_billing')) : urldecode($kodeBilling ?? '');

        try {
            $reg = DB::table('trx_billing_registrasi')->where('kode_billing_registrasi', $decodedKode)->first();
            if (!$reg) {
                return redirect()->back()->with('error', 'Tagihan registrasi tidak ditemukan.');
            }

            $updateData = [
                'status_bill_reg' => '12', // Publish
                'payment_publish' => Carbon::now()->toDateTimeString(),
                'date_update' => Carbon::now()->toDateTimeString(),
                'user_update' => $user,
            ];

            // If payment_type is Midtrans (1) and link not yet generated or empty, generate Snap link
            if ($reg->payment_type == 1 && empty($reg->payment_respond_post)) {
                $customer = DB::table('view_batchjob')->where('nomor_internet', $reg->nomor_internet)->first();
                $customerDetails = [
                    'nama' => $customer->nama_pelanggan ?? 'Pelanggan',
                    'email' => $customer->email ?? 'billing@ims-router.net',
                    'nomor_hp' => $customer->nomor_hp ?? '08123456789',
                ];
                $amount = (float) ($reg->total_reg ?? 0);
                $midtrans = app(MidtransService::class)->generateSnapLink($decodedKode, $amount, $customerDetails);
                $updateData['payment_post'] = $midtrans['payment_post'];
                $updateData['payment_respond_post'] = $midtrans['payment_respond_post'];
                $updateData['expiry'] = $midtrans['expiry'];
            }

            DB::table('trx_billing_registrasi')
                ->where('kode_billing_registrasi', $decodedKode)
                ->update($updateData);

            DB::table('trx_billing_registrasi_log')->insert([
                'kode_billing_regis_log' => 'LOG-' . uniqid(),
                'kode_billing_registrasi' => $decodedKode,
                'status_bill_reg' => '12',
                'note_billing_reg' => "Billing Registrasi published by {$user}" . ($reg->payment_type == 1 ? " (Midtrans Link Generated)" : ""),
                'date_create' => Carbon::now()->toDateTimeString(),
                'user_create' => $user,
                'hide' => '0',
            ]);

            return redirect()->back()->with('success', "Tagihan Registrasi {$decodedKode} berhasil di-publish.");
        } catch (\Exception $e) {
            return redirect()->back()->with('error', 'Gagal publish billing registrasi: ' . $e->getMessage());
        }
    }

    /**
     * Generate Link Midtrans on-demand untuk Billing Registrasi
     */
    public function generateMidtransRegistrasi(Request $request): RedirectResponse
    {
        $user = Auth::user()?->nama ?? 'FINANCE';
        $kodeBilling = trim($request->input('kode_billing', ''));

        $reg = DB::table('trx_billing_registrasi')->where('kode_billing_registrasi', $kodeBilling)->first();
        if (!$reg) {
            return redirect()->back()->with('error', 'Tagihan registrasi tidak ditemukan.');
        }

        try {
            $customer = DB::table('view_batchjob')->where('nomor_internet', $reg->nomor_internet)->first();
            $customerDetails = [
                'nama' => $customer->nama_pelanggan ?? 'Pelanggan',
                'email' => $customer->email ?? 'billing@ims-router.net',
                'nomor_hp' => $customer->nomor_hp ?? '08123456789',
            ];
            $amount = (float) ($reg->total_reg ?? 0);
            $midtrans = app(MidtransService::class)->generateSnapLink($kodeBilling, $amount, $customerDetails);

            DB::table('trx_billing_registrasi')
                ->where('kode_billing_registrasi', $kodeBilling)
                ->update([
                    'payment_type' => '1',
                    'payment_post' => $midtrans['payment_post'],
                    'payment_respond_post' => $midtrans['payment_respond_post'],
                    'expiry' => $midtrans['expiry'],
                    'date_update' => Carbon::now()->toDateTimeString(),
                    'user_update' => $user,
                ]);

            DB::table('trx_billing_registrasi_log')->insert([
                'kode_billing_regis_log' => 'LOG-' . uniqid(),
                'kode_billing_registrasi' => $kodeBilling,
                'status_bill_reg' => $reg->status_bill_reg,
                'note_billing_reg' => "Link Pembayaran Midtrans berhasil di-generate oleh {$user} (Berlaku s/d {$midtrans['expiry']})",
                'date_create' => Carbon::now()->toDateTimeString(),
                'user_create' => $user,
                'hide' => '0',
            ]);

            return redirect()->back()->with('success', "Link Pembayaran Midtrans untuk registrasi {$kodeBilling} berhasil dibuat!");
        } catch (\Exception $e) {
            return redirect()->back()->with('error', 'Gagal generate link Midtrans registrasi: ' . $e->getMessage());
        }
    }

    /**
     * Renew Expired Link Midtrans untuk Billing Registrasi
     */
    public function renewMidtransRegistrasi(Request $request): RedirectResponse
    {
        $user = Auth::user()?->nama ?? 'FINANCE';
        $kodeBilling = trim($request->input('kode_billing', ''));

        $reg = DB::table('trx_billing_registrasi')->where('kode_billing_registrasi', $kodeBilling)->first();
        if (!$reg) {
            return redirect()->back()->with('error', 'Tagihan registrasi tidak ditemukan.');
        }

        try {
            $customer = DB::table('view_batchjob')->where('nomor_internet', $reg->nomor_internet)->first();
            $customerDetails = [
                'nama' => $customer->nama_pelanggan ?? 'Pelanggan',
                'email' => $customer->email ?? 'billing@ims-router.net',
                'nomor_hp' => $customer->nomor_hp ?? '08123456789',
            ];
            $amount = (float) ($reg->total_reg ?? 0);

            $midtrans = app(MidtransService::class)->renewSnapLink($kodeBilling, $amount, $customerDetails);

            DB::table('trx_billing_registrasi')
                ->where('kode_billing_registrasi', $kodeBilling)
                ->update([
                    'payment_type' => '1',
                    'payment_post' => $midtrans['payment_post'],
                    'payment_respond_post' => $midtrans['payment_respond_post'],
                    'expiry' => $midtrans['expiry'],
                    'status_bill_reg' => '12', // Published
                    'date_update' => Carbon::now()->toDateTimeString(),
                    'user_update' => $user,
                ]);

            DB::table('trx_billing_registrasi_log')->insert([
                'kode_billing_regis_log' => 'LOG-' . uniqid(),
                'kode_billing_registrasi' => $kodeBilling,
                'status_bill_reg' => '12',
                'note_billing_reg' => "Link Midtrans Registrasi di-renew ke Order ID {$midtrans['order_id']} oleh {$user} (Berlaku s/d {$midtrans['expiry']})",
                'date_create' => Carbon::now()->toDateTimeString(),
                'user_create' => $user,
                'hide' => '0',
            ]);

            return redirect()->back()->with('success', "Link Midtrans untuk registrasi {$kodeBilling} berhasil di-renew! Berlaku hingga " . Carbon::parse($midtrans['expiry'])->translatedFormat('d M Y H:i'));
        } catch (\Exception $e) {
            return redirect()->back()->with('error', 'Gagal renew link Midtrans registrasi: ' . $e->getMessage());
        }
    }

    /**
     * Konfirmasi Pembayaran Manual Billing Registrasi
     */
    public function konfirmasiBayarRegistrasi(Request $request, ?string $kodeBilling = null): RedirectResponse
    {
        $request->validate([
            'nominal_bayar' => 'required|numeric|min:1',
            'metode_bayar' => 'required|string',
            'bank_tujuan' => 'nullable|string',
            'nama_kolektor' => 'nullable|string',
            'no_kwitansi' => 'nullable|string',
            'catatan' => 'nullable|string',
        ]);

        $user = Auth::user()?->nama ?? Auth::user()?->name ?? 'FINANCE';
        $userUpdate = mb_substr($user, 0, 50);
        $decodedKode = $request->input('kode_billing') ? trim($request->input('kode_billing')) : urldecode($kodeBilling ?? '');
        $nominal = $request->input('nominal_bayar');
        $metodeBayar = $request->input('metode_bayar');
        $namaKolektor = ucwords(strtolower(trim((string) $request->input('nama_kolektor', ''))));
        $noKwitansi = trim((string) $request->input('no_kwitansi', ''));

        if ($metodeBayar === 'cash' || $metodeBayar === '3') {
            $paymentType = '3';
            $penerima = trim((string) $request->input('bank_tujuan', ''));
            $bankList = ['cash to collector', 'cash', 'kasir / tunai', 'tunai', 'bca', 'mandiri', 'bri', 'bni', 'bsi', 'permata', 'cimb', 'bjb', 'danamon', 'transfer', 'transfer manual'];
            if ($penerima === '' || in_array(strtolower($penerima), $bankList)) {
                $penerima = 'CASH';
            }
            $bank = $namaKolektor !== '' ? "{$penerima} ({$namaKolektor})" : $penerima;
            $catatanDefault = "Pembayaran Registrasi Cash to Collector Terverifikasi" . ($noKwitansi !== '' ? " [Kwitansi: {$noKwitansi}]" : "");
        } else {
            $paymentType = '2';
            $bank = $request->input('bank_tujuan') ?: 'BCA';
            $catatanDefault = "Pembayaran Registrasi Transfer Bank Terverifikasi" . ($noKwitansi !== '' ? " [Ref: {$noKwitansi}]" : "");
        }

        $catatan = $request->input('catatan') ?: $catatanDefault;

        try {
            $reg = DB::table('trx_billing_registrasi')->where('kode_billing_registrasi', $decodedKode)->first();
            $nomorInternet = $reg?->nomor_internet;

            DB::table('trx_billing_registrasi')
                ->where('kode_billing_registrasi', $decodedKode)
                ->update([
                    'status_bill_reg' => '14', // Paid
                    'payment_paid' => Carbon::now()->toDateTimeString(),
                    'amount_paid' => (string) $nominal,
                    'merchant_type' => $bank,
                    'payment_type' => $paymentType,
                    'date_update' => Carbon::now()->toDateTimeString(),
                    'user_update' => $userUpdate,
                ]);

            DB::table('trx_billing_registrasi_log')->insert([
                'kode_billing_regis_log' => 'LOG-' . uniqid(),
                'kode_billing_registrasi' => $decodedKode,
                'status_bill_reg' => '14',
                'note_billing_reg' => "Registration payment verified ({$bank} - Rp " . number_format($nominal, 0, ',', '.') . "): {$catatan} by {$userUpdate}",
                'date_create' => Carbon::now()->toDateTimeString(),
                'user_create' => $userUpdate,
                'hide' => '0',
            ]);

            // Auto Unsuspend Langsung HANYA JIKA pelanggan memang sedang suspend dan seluruh tagihan telah lunas bersih
            $unsuspendInfo = '';
            if ($nomorInternet) {
                $customerReg = Schema::hasTable('trx_batchjob_register')
                    ? DB::table('trx_batchjob_register')->where('nomor_internet', $nomorInternet)->first()
                    : null;
                $isCustSuspended = false;
                if ($customerReg) {
                    $regStatus = (string)($customerReg->status_reg ?? '');
                    if (in_array($regStatus, ['21', '21.1', '22'])) {
                        $isCustSuspended = true;
                    }
                }

                // HANYA jika pelanggan memang sebelumnya suspend, baru ada proses unsuspend ke router
                if ($isCustSuspended && Schema::hasTable('trx_suspend')) {
                    $isFullyPaid = $this->isCustomerFullyPaid($nomorInternet);

                    $activeSuspend = DB::table('trx_suspend')
                        ->where('nomor_internet', $nomorInternet)
                        ->whereIn('status_suspend', ['11', '12', '18'])
                        ->orderBy('date_create', 'desc')
                        ->first();

                    if ($isFullyPaid && $activeSuspend) {
                        try {
                            $provisioning = app(CustomerProvisioningService::class);
                            $unsuspendRes = $provisioning->activateCustomer(
                                $nomorInternet,
                                $userUpdate,
                                "Auto Unsuspend Otomatis: Pembayaran registrasi & seluruh tagihan lunas ({$decodedKode} - {$bank})"
                            );

                            if ($unsuspendRes['success'] ?? false) {
                                DB::table('trx_suspend')
                                    ->where('kode_suspend', $activeSuspend->kode_suspend)
                                    ->update([
                                        'status_suspend' => '13', // 13: Un Suspend (Selesai Buka Isolir)
                                        'suspend_end' => now()->format('Y-m-d'),
                                        'desc_suspend_cancel' => "Otomatis dibuka isolir: Seluruh tagihan termasuk registrasi telah lunas ({$decodedKode})",
                                        'date_update' => Carbon::now()->toDateTimeString(),
                                        'user_update' => $userUpdate,
                                    ]);
                                $unsuspendInfo = " serta Layanan Internet otomatis dibuka isolirnya (Unsuspend) karena seluruh tagihan telah lunas.";
                            }
                        } catch (\Throwable $exAct) {
                            Log::warning("Gagal auto unsuspend regis payment {$nomorInternet}: " . $exAct->getMessage());
                        }
                    } elseif (!$isFullyPaid && $activeSuspend) {
                        $unsuspendInfo = " (Catatan: Layanan tetap terisolir karena masih terdapat tagihan/tunggakan lain yang belum lunas).";
                    }
                }
            }

            // Dispatch background job kirim email konfirmasi pembayaran lunas ke pelanggan
            try {
                \App\Jobs\SendPaymentSuccessMailJob::dispatch($decodedKode, [
                    'nominal' => $nominal,
                    'metode_bayar' => $bank,
                    'catatan' => $catatan,
                    'user' => $userUpdate,
                ]);
            } catch (\Throwable $qe) {
                Log::warning("Gagal dispatch SendPaymentSuccessMailJob di konfirmasiBayarRegistrasi: " . $qe->getMessage());
            }

            return redirect()->back()->with('success', "Pembayaran Registrasi {$decodedKode} sebesar Rp " . number_format($nominal, 0, ',', '.') . " berhasil diverifikasi{$unsuspendInfo}");
        } catch (\Exception $e) {
            return redirect()->back()->with('error', 'Gagal konfirmasi pembayaran registrasi: ' . $e->getMessage());
        }
    }

    /**
     * AJAX Endpoint: Get Detail Breakdown Billing Registrasi
     */
    public function getBillingRegistrasiDetail(Request $request, ?string $kodeBilling = null): JsonResponse
    {
        $decodedKode = $request->input('kode_billing') ?: ($request->input('kode') ?: urldecode($kodeBilling ?? ''));

        $reg = DB::table('view_billing_reg')
            ->where('kode_billing_registrasi', $decodedKode)
            ->first();

        if (!$reg) {
            return response()->json(['error' => 'Data registrasi tidak ditemukan'], 404);
        }

        $items = DB::table('trx_billing_registrasi_detail')
            ->where('kode_billing_registrasi', $decodedKode)
            ->get();

        $logs = DB::table('trx_billing_registrasi_log')
            ->where('kode_billing_registrasi', $decodedKode)
            ->orderBy('date_create', 'desc')
            ->limit(10)
            ->get();

        return response()->json([
            'billing' => $reg,
            'items' => $items,
            'logs' => $logs,
        ]);
    }

    /**
     * Export Data Billing Registrasi to CSV
     */
    public function exportBillingRegistrasi(Request $request): StreamedResponse
    {
        $query = DB::table('view_billing_reg');

        if ($request->filled('layanan')) {
            $query->where('nama_kategori_bandwith', $request->input('layanan'));
        }
        if ($request->filled('status_bayar')) {
            $query->where('status_bill_reg', $request->input('status_bayar'));
        }
        if ($request->filled('wilayah')) {
            $query->where('alamat_p', 'LIKE', '%' . $request->input('wilayah') . '%');
        }
        if ($request->filled('search')) {
            $search = trim($request->input('search'));
            $query->where(function ($q) use ($search) {
                $q->where('kode_billing_registrasi', 'LIKE', "%{$search}%")
                  ->orWhere('nomor_internet', 'LIKE', "%{$search}%")
                  ->orWhere('nama_pelanggan', 'LIKE', "%{$search}%");
            });
        }

        $regs = $query->orderBy('date_create', 'desc')->get();
        $filename = 'rekap_billing_registrasi_' . date('Ymd_His') . '.csv';

        return response()->stream(function () use ($regs) {
            $handle = fopen('php://output', 'w');
            fputs($handle, "\xEF\xBB\xBF");

            fputcsv($handle, [
                'Kode Registrasi',
                'No Layanan / Internet',
                'Nama Pelanggan',
                'Kategori Layanan',
                'Bandwidth',
                'Biaya Pasang (Rp)',
                'Potongan (Rp)',
                'Total Tagihan (Rp)',
                'Jumlah Dibayar (Rp)',
                'Status Bayar',
                'Metode Pembayaran',
                'Tanggal Publish',
                'Tanggal Bayar',
                'Wilayah Pasang',
            ]);

            foreach ($regs as $r) {
                fputcsv($handle, [
                    $r->kode_billing_registrasi ?? '',
                    $r->nomor_internet ?? '',
                    $r->nama_pelanggan ?? '',
                    $r->nama_kategori_bandwith ?? '',
                    $r->nominal_bandwith ?? '',
                    $r->biaya_reg ?? 0,
                    $r->potongan ?? 0,
                    $r->total_reg ?? 0,
                    $r->amount_paid ?? 0,
                    $r->desc_bill_reg ?? '',
                    $r->desc_payment_type ?? ($r->payment_type == 1 ? 'Midtrans' : 'Manual Transfer'),
                    $r->payment_publish ?? $r->date_create ?? '',
                    $r->payment_paid ?? '',
                    $r->alamat_p ?? $r->alamat_pasang ?? '',
                ]);
            }

            fclose($handle);
        }, 200, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => "attachment; filename=\"{$filename}\"",
        ]);
    }

    // =========================================================================
    // MODUL PERMINTAAN KE NOC (UP/DOWNGRADE, SUSPEND, TERMINASI)
    // =========================================================================

    /**
     * Permintaan: UP / Downgrade Bandwidth Layanan
     */
    public function upDowngrade(Request $request): View
    {
        $search = $request->query('search');
        $layanan = $request->query('layanan');
        $wilayah = $request->query('wilayah');
        $status = $request->query('status');

        $query = DB::table('view_ubah_layanan as u')
            ->leftJoin('view_batchjob as b', 'u.nomor_internet', '=', 'b.nomor_internet')
            ->select(
                'u.*',
                'b.alamat_p',
                'b.alamat_pasang',
                'b.jenis_bangunan',
                'b.jenis_kelamin',
                'b.status_reg as status_pelanggan'
            );

        if ($layanan) {
            $query->where(function($q) use ($layanan) {
                $q->where('u.nama_kategori_bandwith_baru', $layanan)
                  ->orWhere('u.nama_kategori_bandwith_lama', $layanan);
            });
        }

        if ($search) {
            $query->where(function($q) use ($search) {
                $q->where('u.kode_trx_ubah_layanan', 'like', "%{$search}%")
                  ->orWhere('u.nomor_internet', 'like', "%{$search}%")
                  ->orWhere('u.nama_pelanggan', 'like', "%{$search}%");
            });
        }

        if ($wilayah) {
            $query->where('b.alamat_p', 'like', "%{$wilayah}%");
        }

        if ($status) {
            $query->where('u.status_ubah_layanan', $status);
        }

        $ubahLayanans = $query->orderBy('u.date_create', 'desc')->paginate(10)->withQueryString();

        // HIGH PERFORMANCE: Single aggregated query for UP/Downgrade KPIs
        $counts = DB::table('trx_ubah_layanan')
            ->selectRaw("
                COUNT(CASE WHEN status_ubah_layanan = '11' THEN 1 END) as c11,
                COUNT(CASE WHEN status_ubah_layanan = '12' THEN 1 END) as c12,
                COUNT(CASE WHEN status_ubah_layanan = '13' THEN 1 END) as c13,
                COUNT(CASE WHEN status_ubah_layanan = '14' THEN 1 END) as c14
            ")
            ->first();

        $count11 = (int) ($counts->c11 ?? 0);
        $count12 = (int) ($counts->c12 ?? 0);
        $count13 = (int) ($counts->c13 ?? 0);
        $count14 = (int) ($counts->c14 ?? 0);

        $layananList = DB::table('m_bandwith_kategori')->pluck('nama_kategori_bandwith')->filter()->unique();

        // List Paket Bandwidth untuk modal create
        $paketList = DB::table('m_bandwith as b')
            ->join('m_bandwith_kategori as k', 'b.kode_kategori_bandwith', '=', 'k.kode_kategori_bandwith')
            ->select('b.kode_bandwith', 'b.nominal_bandwith', 'b.harga_bandwith', 'k.nama_kategori_bandwith')
            ->where('b.hide', '0')
            ->orderBy('k.nama_kategori_bandwith')
            ->orderBy('b.nominal_bandwith')
            ->get();

        return view('finance.permintaan.up-downgrade', [
            'user' => $request->user(),
            'ubahLayanans' => $ubahLayanans,
            'search' => $search,
            'layanan' => $layanan,
            'wilayah' => $wilayah,
            'status' => $status,
            'count11' => $count11,
            'count12' => $count12,
            'count13' => $count13,
            'count14' => $count14,
            'layananList' => $layananList,
            'paketList' => $paketList,
        ]);
    }

    /**
     * Store Request UP / Downgrade ke NOC
     */
    public function storeUpDowngrade(Request $request): RedirectResponse
    {
        $request->validate([
            'nomor_internet' => 'required|string',
            'kode_bandwith_baru' => 'required|string',
            'date_schedule' => 'required|date',
            'note_request' => 'nullable|string',
        ]);

        $customer = DB::table('view_batchjob')->where('nomor_internet', $request->nomor_internet)->first();
        if (!$customer) {
            return redirect()->back()->with('error', "Pelanggan dengan No. Layanan {$request->nomor_internet} tidak ditemukan.");
        }

        $now = now()->format('Y-m-d H:i:s');
        $currentUser = auth()->user()->nama ?? 'Finance';
        $kodeTrx = 'UB-' . $request->nomor_internet . rand(1000, 9999);

        DB::table('trx_ubah_layanan')->insert([
            'kode_trx_ubah_layanan' => $kodeTrx,
            'nomor_internet' => $request->nomor_internet,
            'kode_bandwith_lama' => $customer->kode_bandwith ?? null,
            'kode_bandwith_baru' => $request->kode_bandwith_baru,
            'status_ubah_layanan' => '11', // 11: Request Baru ke NOC
            'date_request' => now()->format('Y-m-d'),
            'note_request' => $request->note_request ?? 'Pengajuan ubah kecepatan/paket oleh Finance',
            'date_schedule' => $request->date_schedule,
            'note_schedule' => $request->note_request ?? '-',
            'date_create' => $now,
            'user_create' => $currentUser,
            'hide' => '0',
        ]);

        return redirect()->back()->with('success', "Request Ubah Layanan {$kodeTrx} berhasil dibuat dan dikirim ke tim NOC!");
    }

    /**
     * Cancel Permintaan UP / Downgrade
     */
    public function cancelUpDowngrade(Request $request, string $kodeTrx): RedirectResponse
    {
        $now = now()->format('Y-m-d H:i:s');
        $currentUser = auth()->user()->nama ?? 'Finance';

        DB::table('trx_ubah_layanan')->where('kode_trx_ubah_layanan', $kodeTrx)->update([
            'status_ubah_layanan' => '14', // Canceled
            'date_cancel' => now()->format('Y-m-d'),
            'note_cancel' => $request->note_cancel ?? 'Dibatalkan oleh Finance',
            'date_update' => $now,
            'user_update' => $currentUser,
        ]);

        return redirect()->back()->with('success', "Permintaan ubah layanan {$kodeTrx} berhasil dibatalkan!");
    }

    /**
     * Permintaan: Suspend Layanan (Pelanggan Menunggak / Jatuh Tempo)
     */
    public function suspend(Request $request): View
    {
        CustomerProvisioningService::reconcilePendingSuspendRequests();

        $search = $request->query('search');
        $layanan = $request->query('layanan');
        $groupLayanan = $request->query('group_layanan');
        $wilayah = $request->query('wilayah');
        $status = $request->query('status');
        $perPage = (int) $request->query('per_page', 10);
        if (!in_array($perPage, [10, 20, 50, 100], true)) {
            $perPage = 10;
        }

        // Otomatis proses antrean Req. Unsuspend (status 18) tanpa perlu approve manual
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
                app(\App\Services\Network\CustomerProvisioningService::class)->processAutoUnsuspendQueue();
            }
        } catch (\Throwable $th) {}

        $query = DB::table('view_suspend');

        if ($layanan) {
            $query->where('nama_kategori_bandwith', $layanan);
        }

        if ($groupLayanan) {
            $custTable = Schema::hasTable('trx_batchjob_register') ? 'trx_batchjob_register' : (Schema::hasTable('view_batchjob') ? 'view_batchjob' : null);
            if ($custTable && Schema::hasColumn($custTable, 'group_layanan')) {
                $query->whereIn('nomor_internet', function ($sub) use ($custTable, $groupLayanan) {
                    $sub->select('nomor_internet')->from($custTable);
                    if (strtoupper($groupLayanan) === 'MEDIANET') {
                        $sub->where(function ($q) {
                            $q->where('group_layanan', 'MEDIANET')
                              ->orWhereNull('group_layanan')
                              ->orWhere('group_layanan', '');
                        });
                    } else {
                        $sub->where('group_layanan', $groupLayanan);
                    }
                });
            }
        }

        if ($search) {
            $query->where(function($q) use ($search) {
                $q->where('nomor_internet', 'like', "%{$search}%")
                  ->orWhere('nama_pelanggan', 'like', "%{$search}%")
                  ->orWhere('desc_suspend', 'like', "%{$search}%");
            });
        }

        if ($wilayah) {
            $query->where(function ($q) use ($wilayah) {
                $q->where('alamat_p', 'like', "%{$wilayah}%");
                if (Schema::hasTable('view_batchjob')) {
                    $q->orWhereIn('nomor_internet', function ($sub) use ($wilayah) {
                        $sub->select('nomor_internet')
                            ->from('view_batchjob')
                            ->where('nama_kota_pasang', 'like', "%{$wilayah}%")
                            ->orWhere('kode_wilayah_kota_pasang', 'like', "%{$wilayah}%");
                    });
                }
            });
        }

        if ($status) {
            $query->where('status_suspend', $status);
        }

        $suspends = $query->orderBy('date_create', 'desc')->paginate($perPage)->withQueryString();

        // HIGH PERFORMANCE: Single aggregated query for Suspend KPIs
        $counts = DB::table('trx_suspend')
            ->selectRaw("
                COUNT(CASE WHEN status_suspend = '11' THEN 1 END) as cRequest,
                COUNT(CASE WHEN status_suspend = '12' THEN 1 END) as cSuspend,
                COUNT(CASE WHEN status_suspend = '18' THEN 1 END) as cReqUnsuspend,
                COUNT(CASE WHEN status_suspend = '13' THEN 1 END) as cUnsuspend
            ")
            ->first();

        $countRequest = (int) ($counts->cRequest ?? 0);
        $countSuspend = (int) ($counts->cSuspend ?? 0);
        $countReqUnsuspend = (int) ($counts->cReqUnsuspend ?? 0);
        $countUnsuspend = (int) ($counts->cUnsuspend ?? 0);

        $layananList = DB::table('m_bandwith_kategori')->pluck('nama_kategori_bandwith')->filter()->unique();
        $groupSourceTable = Schema::hasTable('view_batchjob') ? 'view_batchjob' : (Schema::hasTable('trx_batchjob_register') ? 'trx_batchjob_register' : null);
        $groupLayananList = ($groupSourceTable && Schema::hasColumn($groupSourceTable, 'group_layanan'))
            ? DB::table($groupSourceTable)
                ->whereNotNull('group_layanan')
                ->where('group_layanan', '!=', '')
                ->distinct()
                ->orderBy('group_layanan')
                ->pluck('group_layanan')
            : collect(['MEDIANET']);
        if (!$groupLayananList->contains('MEDIANET')) {
            $groupLayananList->prepend('MEDIANET');
        }
        $wilayahList = Schema::hasTable('m_wilayah_perangkat')
            ? DB::table('m_wilayah_perangkat')->pluck('name_w')->filter()->unique()->values()
            : collect(['KOTA BANDUNG', 'KAB. BANDUNG', 'KAB. BANDUNG BARAT']);
        if ($wilayahList->isEmpty()) {
            $wilayahList = collect(['KOTA BANDUNG', 'KAB. BANDUNG', 'KAB. BANDUNG BARAT']);
        }

        return view('finance.permintaan.suspend', [
            'user' => $request->user(),
            'suspends' => $suspends,
            'search' => $search,
            'layanan' => $layanan,
            'groupLayanan' => $groupLayanan,
            'wilayah' => $wilayah,
            'status' => $status,
            'perPage' => $perPage,
            'countRequest' => $countRequest,
            'countSuspend' => $countSuspend,
            'countReqUnsuspend' => $countReqUnsuspend,
            'countUnsuspend' => $countUnsuspend,
            'layananList' => $layananList,
            'groupLayananList' => $groupLayananList,
            'wilayahList' => $wilayahList,
        ]);
    }

    /**
     * Store Request Suspend ke NOC
     */
    public function storeSuspend(Request $request): RedirectResponse
    {
        $request->validate([
            'nomor_internet' => 'required|string',
            'suspend_start' => 'required|date',
            'desc_suspend' => 'required|string',
        ]);

        $customer = DB::table('view_batchjob')->where('nomor_internet', $request->nomor_internet)->first();
        if (!$customer) {
            return redirect()->back()->with('error', "Pelanggan dengan No. Layanan {$request->nomor_internet} tidak ditemukan.");
        }

        $now = now()->format('Y-m-d H:i:s');
        $currentUser = auth()->user()->nama ?? 'Finance';
        $kodeSuspend = $request->nomor_internet . '-' . rand(1000000, 9999999);

        DB::table('trx_suspend')->insert([
            'kode_suspend' => $kodeSuspend,
            'nomor_internet' => $request->nomor_internet,
            'suspend_start' => $request->suspend_start,
            'status_suspend' => '11', // 11: Request Suspend Baru ke NOC
            'desc_suspend' => $request->desc_suspend,
            'date_create' => $now,
            'user_create' => $currentUser,
            'hide' => '0',
        ]);

        return redirect()->back()->with('success', "Request Suspend {$kodeSuspend} berhasil dibuat dan diteruskan ke tim NOC!");
    }

    /**
     * Trigger Manual Process Auto Request Suspend ke NOC untuk Pelanggan Belum Bayar (Jatuh Tempo Tgl 25)
     */
    public function autoSuspendUnpaid(Request $request): RedirectResponse
    {
        $currentUser = auth()->user()->nama ?? 'Finance';

        Artisan::call('suspend:unpaid-customers', [
            '--user' => $currentUser . ' (Manual Trigger)',
        ]);

        return redirect()->back()->with('success', "Proses Auto Request Suspend Jatuh Tempo Tanggal 25 berhasil dijalankan ke tim NOC!");
    }

    /**
     * Unsuspend Langsung (Pelanggan Telah Melunasi Tagihan - Langsung Aktifkan & Catat Log)
     */
    public function requestUnsuspend(Request $request, string $kodeSuspend, CustomerProvisioningService $provisioning): RedirectResponse
    {
        $now = now()->format('Y-m-d H:i:s');
        $currentUser = auth()->user()->nama ?? 'Finance';

        $suspend = DB::table('trx_suspend')->where('kode_suspend', $kodeSuspend)->first();
        if (!$suspend) {
            return redirect()->back()->with('error', 'Data suspend tidak ditemukan.');
        }

        $nomorInternet = $suspend->nomor_internet;

        // Langsung eksekusi aktivasi / buka isolir ke MikroTik, Database (#20), OLT reboot, dan catat activity_logs
        $result = $provisioning->activateCustomer(
            $nomorInternet,
            $currentUser,
            "Unsuspend langsung diproses oleh Finance ({$kodeSuspend})"
        );

        if ($result['success'] ?? false) {
            DB::table('trx_suspend')->where('kode_suspend', $kodeSuspend)->update([
                'status_suspend' => '13', // 13: Un Suspend (Selesai Buka Isolir)
                'suspend_end' => now()->format('Y-m-d'),
                'desc_suspend_cancel' => "Buka isolir langsung diproses oleh Finance ({$currentUser}).",
                'date_update' => $now,
                'user_update' => $currentUser,
            ]);

            return redirect()->back()->with('success', "Unsuspend untuk {$nomorInternet} berhasil diproses langsung! PPPoE telah diaktifkan kembali di router MikroTik dan log aktivitas telah dicatat.");
        } else {
            return redirect()->back()->with('error', "Gagal memproses unsuspend {$nomorInternet}: " . ($result['summary'] ?? 'Gagal pada router MikroTik'));
        }
    }

    /**
     * Cancel Permintaan Suspend
     */
    public function cancelSuspend(Request $request, string $kodeSuspend): RedirectResponse
    {
        $now = now()->format('Y-m-d H:i:s');
        $currentUser = auth()->user()->nama ?? 'Finance';

        DB::table('trx_suspend')->where('kode_suspend', $kodeSuspend)->update([
            'status_suspend' => '14', // 14: Cancel Suspend
            'desc_suspend_cancel' => $request->desc_cancel ?? 'Dibatalkan oleh Finance',
            'date_update' => $now,
            'user_update' => $currentUser,
        ]);

        return redirect()->back()->with('success', "Permintaan suspend {$kodeSuspend} berhasil dibatalkan!");
    }

    /**
     * Permintaan: Terminasi Layanan (Pelanggan Berhenti Berlangganan)
     */
    public function terminasi(Request $request): View
    {
        $search = $request->query('search');
        $layanan = $request->query('layanan');
        $wilayah = $request->query('wilayah');
        $status = $request->query('status');
        $bulan = $request->query('bulan');
        $tahun = $request->query('tahun');

        $query = DB::table('view_terminasi');

        if ($layanan) {
            $query->where('nama_kategori_bandwith', $layanan);
        }

        if ($search) {
            $query->where(function($q) use ($search) {
                $q->where('kode_trx_terminasi', 'like', "%{$search}%")
                  ->orWhere('nomor_internet', 'like', "%{$search}%")
                  ->orWhere('nama_pelanggan', 'like', "%{$search}%");
            });
        }

        if ($wilayah) {
            $query->where('alamat_p', 'like', "%{$wilayah}%");
        }

        if ($status) {
            $query->where('status_terminasi', $status);
        }

        if ($bulan) {
            $query->whereMonth('date_create', $bulan);
        }

        if ($tahun) {
            $query->whereYear('date_create', $tahun);
        }

        $terminasis = $query->orderByRaw("
            CASE 
                WHEN status_terminasi = '11' THEN 1
                WHEN status_terminasi IN ('12', '12.1') THEN 2
                WHEN status_terminasi = '13' THEN 3
                WHEN status_terminasi = '14' THEN 4
                ELSE 5
            END ASC
        ")->orderBy('date_create', 'desc')->paginate(10)->withQueryString();

        // HIGH PERFORMANCE: Single aggregated query for Terminasi KPIs
        $counts = DB::table('trx_terminasi')
            ->selectRaw("
                COUNT(CASE WHEN status_terminasi = '11' THEN 1 END) as c11,
                COUNT(CASE WHEN status_terminasi IN ('12', '12.1') THEN 1 END) as c12,
                COUNT(CASE WHEN status_terminasi = '13' THEN 1 END) as c13,
                COUNT(CASE WHEN status_terminasi = '16' THEN 1 END) as c16
            ")
            ->first();

        $count11 = (int) ($counts->c11 ?? 0);
        $count12 = (int) ($counts->c12 ?? 0);
        $count13 = (int) ($counts->c13 ?? 0);
        $count16 = (int) ($counts->c16 ?? 0);

        $layananList = DB::table('m_bandwith_kategori')->pluck('nama_kategori_bandwith')->filter()->unique();

        return view('finance.permintaan.terminasi', [
            'user' => $request->user(),
            'terminasis' => $terminasis,
            'search' => $search,
            'layanan' => $layanan,
            'wilayah' => $wilayah,
            'status' => $status,
            'bulan' => $bulan,
            'tahun' => $tahun,
            'count11' => $count11,
            'count12' => $count12,
            'count13' => $count13,
            'count16' => $count16,
            'layananList' => $layananList,
        ]);
    }

    /**
     * Store Request Terminasi ke NOC
     */
    public function storeTerminasi(Request $request): RedirectResponse
    {
        $request->validate([
            'nomor_internet' => 'required|string',
            'note_termin' => 'required|string',
            'note_termin_custom' => 'nullable|string|max:500',
        ]);

        $customer = DB::table('view_batchjob')->where('nomor_internet', $request->nomor_internet)->first();
        if (!$customer) {
            return redirect()->back()->with('error', "Pelanggan dengan No. Layanan {$request->nomor_internet} tidak ditemukan.");
        }

        $now = now()->format('Y-m-d H:i:s');
        $currentUser = auth()->user()->nama ?? 'Finance';
        $kodeTrx = 'TR-' . $request->nomor_internet . rand(1000, 9999);

        $reason = trim($request->note_termin);
        if ($reason === 'Lainnya') {
            $reason = trim($request->note_termin_custom ?? '') ?: 'Lainnya';
        } elseif ($request->filled('note_termin_custom')) {
            $reason .= ' - ' . trim($request->note_termin_custom);
        }

        DB::table('trx_terminasi')->insert([
            'kode_trx_terminasi' => $kodeTrx,
            'nomor_internet' => $request->nomor_internet,
            'note_termin' => $reason,
            'status_terminasi' => '11', // 11: Request Baru ke NOC
            'collect_perangkat' => '0',
            'collect_payment' => '0',
            'date_create' => $now,
            'user_create' => $currentUser,
            'date_update' => $now,
            'user_update' => $currentUser,
            'hide' => '0',
        ]);

        return redirect()->back()->with('success', "Request Terminasi {$kodeTrx} berhasil dibuat dan dikirim ke tim NOC!");
    }

    /**
     * Cancel Permintaan Terminasi
     */
    public function cancelTerminasi(Request $request, string $kodeTrx): RedirectResponse
    {
        $now = now()->format('Y-m-d H:i:s');
        $currentUser = auth()->user()->nama ?? 'Finance';

        DB::table('trx_terminasi')->where('kode_trx_terminasi', $kodeTrx)->update([
            'status_terminasi' => '16', // Cancel Terminasi
            'note_termin_cancel' => $request->note_cancel ?? 'Dibatalkan oleh Finance',
            'date_update' => $now,
            'user_update' => $currentUser,
        ]);

        return redirect()->back()->with('success', "Permintaan terminasi {$kodeTrx} berhasil dibatalkan!");
    }

    /**
     * Memastikan struktur tabel m_bandwith dan m_bandwith_kategori tersedia di database
     */
    protected function ensurePaketTableColumns(): void
    {
        try {
            if (!Schema::hasTable('m_bandwith_kategori')) {
                Schema::create('m_bandwith_kategori', function (Blueprint $table) {
                    $table->string('kode_kategori_bandwith', 50)->primary();
                    $table->string('nama_kategori_bandwith', 100);
                    $table->string('alias_nama_kategori', 100)->nullable();
                    $table->decimal('biaya_reg', 15, 2)->default(0);
                    $table->tinyInteger('disable')->default(0);
                    $table->timestamps();
                });

                // Seed Kategori Awal
                DB::table('m_bandwith_kategori')->insert([
                    ['kode_kategori_bandwith' => 'KB01', 'nama_kategori_bandwith' => 'CORPORATE', 'alias_nama_kategori' => 'Corporate Dedicated', 'biaya_reg' => 500000, 'disable' => 0],
                    ['kode_kategori_bandwith' => 'KB02', 'nama_kategori_bandwith' => 'LAST MILE', 'alias_nama_kategori' => 'Last Mile FTTH', 'biaya_reg' => 250000, 'disable' => 0],
                    ['kode_kategori_bandwith' => 'KB03', 'nama_kategori_bandwith' => 'BROADBAND', 'alias_nama_kategori' => 'Broadband Internet', 'biaya_reg' => 150000, 'disable' => 0],
                    ['kode_kategori_bandwith' => 'KB04', 'nama_kategori_bandwith' => 'HOME', 'alias_nama_kategori' => 'Home Fiber', 'biaya_reg' => 100000, 'disable' => 0],
                    ['kode_kategori_bandwith' => 'KB05', 'nama_kategori_bandwith' => 'DEDICATED', 'alias_nama_kategori' => '1:1 Symmetrical Dedicated', 'biaya_reg' => 1000000, 'disable' => 0],
                    ['kode_kategori_bandwith' => 'KB06', 'nama_kategori_bandwith' => 'BUSINESS', 'alias_nama_kategori' => 'SOHO & Business', 'biaya_reg' => 300000, 'disable' => 0],
                    ['kode_kategori_bandwith' => 'KB07', 'nama_kategori_bandwith' => 'CUSTOM', 'alias_nama_kategori' => 'Custom SLA Bandwidth', 'biaya_reg' => 500000, 'disable' => 0],
                    ['kode_kategori_bandwith' => 'KB08', 'nama_kategori_bandwith' => 'EVENT', 'alias_nama_kategori' => 'Temporary / Event Bandwidth', 'biaya_reg' => 750000, 'disable' => 0],
                ]);
            }

            if (!Schema::hasTable('m_bandwith')) {
                Schema::create('m_bandwith', function (Blueprint $table) {
                    $table->string('kode_bandwith', 50)->primary();
                    $table->string('nama_bandwith', 150)->nullable();
                    $table->string('kode_kategori_bandwith', 50)->nullable();
                    $table->integer('nominal_bandwith')->default(0);
                    $table->decimal('harga_bandwith', 15, 2)->default(0);
                    $table->string('peruntukan_bangunan', 255)->nullable();
                    $table->string('kategori_bangunan', 100)->nullable();
                    $table->tinyInteger('disable')->default(0);
                    $table->char('hide', 1)->default('0');
                    $table->dateTime('date_create')->nullable();
                    $table->string('user_create', 100)->nullable();
                    $table->dateTime('date_update')->nullable();
                    $table->string('user_update', 100)->nullable();
                    $table->timestamps();
                });
            } else {
                Schema::table('m_bandwith', function (Blueprint $table) {
                    if (!Schema::hasColumn('m_bandwith', 'nama_bandwith')) {
                        $table->string('nama_bandwith', 150)->nullable();
                    }
                    if (!Schema::hasColumn('m_bandwith', 'peruntukan_bangunan')) {
                        $table->string('peruntukan_bangunan', 255)->nullable();
                    }
                    if (!Schema::hasColumn('m_bandwith', 'kategori_bangunan')) {
                        $table->string('kategori_bangunan', 100)->nullable();
                    }
                    if (!Schema::hasColumn('m_bandwith', 'disable')) {
                        $table->tinyInteger('disable')->default(0);
                    }
                    if (!Schema::hasColumn('m_bandwith', 'hide')) {
                        $table->char('hide', 1)->default('0');
                    }
                });
            }

            // Auto-populate peruntukan_bangunan for existing packages if empty
            if (Schema::hasTable('m_bandwith')) {
                $emptyPackages = DB::table('m_bandwith')
                    ->where(function($q) {
                        $q->whereNull('peruntukan_bangunan')
                          ->orWhere('peruntukan_bangunan', '')
                          ->orWhere('peruntukan_bangunan', 'RUMAH-KANTOR'); // re-evaluate default fallback
                    })
                    ->get();

                if ($emptyPackages->isNotEmpty()) {
                    // Check actual building usage in customer registers
                    $regBuildings = [];
                    if (Schema::hasTable('trx_batchjob_register') && Schema::hasColumn('trx_batchjob_register', 'jenis_bangunan')) {
                        $usage = DB::table('trx_batchjob_register')
                            ->select('kode_bandwith', 'jenis_bangunan')
                            ->whereNotNull('jenis_bangunan')
                            ->where('jenis_bangunan', '!=', '')
                            ->distinct()
                            ->get();

                        foreach ($usage as $u) {
                            $regBuildings[$u->kode_bandwith][] = strtoupper(trim($u->jenis_bangunan));
                        }
                    }

                    foreach ($emptyPackages as $pkg) {
                        $assigned = [];
                        if (!empty($regBuildings[$pkg->kode_bandwith])) {
                            $assigned = array_values(array_unique($regBuildings[$pkg->kode_bandwith]));
                        } else {
                            // Smart assignment based on category and nominal speed
                            $kat = strtoupper($pkg->kode_kategori_bandwith ?? '');
                            $speed = (int) ($pkg->nominal_bandwith ?? 0);

                            if (str_contains($kat, 'KB02') || str_contains($kat, 'LAST') || $speed >= 1000) {
                                $assigned = ['RUMAH-KANTOR', 'GEDUNG', 'OUTDOOR/EVENT'];
                            } elseif (str_contains($kat, 'KB01') || str_contains($kat, 'CORP') || str_contains($kat, 'DEDICATED')) {
                                if ($speed >= 100) {
                                    $assigned = ['RUMAH-KANTOR', 'GEDUNG'];
                                } elseif ($speed >= 50) {
                                    $assigned = ['RUMAH-KANTOR', 'RUKO'];
                                } else {
                                    $assigned = ['RUMAH-KANTOR'];
                                }
                            } elseif (str_contains($kat, 'KB04') || str_contains($kat, 'HOME')) {
                                $assigned = ['RUMAH-PRIBADI', 'KOS-KOSAN'];
                            } elseif (str_contains($kat, 'KB03') || str_contains($kat, 'BROAD')) {
                                if ($speed <= 30) {
                                    $assigned = ['RUMAH-PRIBADI', 'KOS-KOSAN'];
                                } else {
                                    $assigned = ['RUMAH-PRIBADI', 'APARTEMEN'];
                                }
                            } elseif (str_contains($kat, 'KB06') || str_contains($kat, 'BUSI')) {
                                $assigned = ['RUMAH-KANTOR', 'RUKO', 'GEDUNG'];
                            } elseif (str_contains($kat, 'KB08') || str_contains($kat, 'EVENT')) {
                                $assigned = ['OUTDOOR/EVENT', 'GEDUNG'];
                            } else {
                                if ($speed >= 100) {
                                    $assigned = ['RUMAH-KANTOR', 'GEDUNG'];
                                } elseif ($speed >= 50) {
                                    $assigned = ['RUMAH-PRIBADI', 'RUMAH-KANTOR'];
                                } else {
                                    $assigned = ['RUMAH-PRIBADI', 'KOS-KOSAN'];
                                }
                            }
                        }

                        $cleanName = $pkg->nama_bandwith ?: ("Paket " . ($pkg->nominal_bandwith ?: 50) . " Mbps");

                        DB::table('m_bandwith')
                            ->where('kode_bandwith', $pkg->kode_bandwith)
                            ->update([
                                'peruntukan_bangunan' => implode(',', $assigned),
                                'kategori_bangunan' => $assigned[0] ?? 'RUMAH-KANTOR',
                                'nama_bandwith' => $cleanName,
                            ]);
                    }
                }
            }
        } catch (\Throwable $e) {
            Log::warning("Auto-ensure m_bandwith columns: " . $e->getMessage());
        }
    }

    /**
     * Master Data Paket Internet & Layanan Bandwidth (Finance)
     */
    public function paket(Request $request): View
    {
        $this->ensurePaketTableColumns();

        $search = $request->query('search');
        $selectedBangunan = $request->query('bangunan', 'all');
        $selectedKategori = $request->query('kategori', 'all');

        $query = DB::table('m_bandwith as b')
            ->leftJoin('m_bandwith_kategori as k', 'b.kode_kategori_bandwith', '=', 'k.kode_kategori_bandwith')
            ->select(
                'b.*',
                'k.nama_kategori_bandwith',
                'k.alias_nama_kategori'
            )
            ->where('b.hide', '0');

        if ($search) {
            $hasNamaBandwith = Schema::hasColumn('m_bandwith', 'nama_bandwith');
            $hasPeruntukan = Schema::hasColumn('m_bandwith', 'peruntukan_bangunan');
            $query->where(function($q) use ($search, $hasNamaBandwith, $hasPeruntukan) {
                $q->where('b.kode_bandwith', 'like', "%{$search}%");
                if ($hasNamaBandwith) {
                    $q->orWhere('b.nama_bandwith', 'like', "%{$search}%");
                }
                $q->orWhere('k.nama_kategori_bandwith', 'like', "%{$search}%");
                if ($hasPeruntukan) {
                    $q->orWhere('b.peruntukan_bangunan', 'like', "%{$search}%");
                }
                $q->orWhere('b.nominal_bandwith', 'like', "%{$search}%");
            });
        }

        if ($selectedBangunan !== 'all' && !empty($selectedBangunan)) {
            $query->where(function($q) use ($selectedBangunan) {
                $q->where('b.peruntukan_bangunan', 'like', "%{$selectedBangunan}%")
                  ->orWhere('b.kategori_bangunan', 'like', "%{$selectedBangunan}%");
            });
        }

        if ($selectedKategori !== 'all' && !empty($selectedKategori)) {
            $query->where(function($q) use ($selectedKategori) {
                $q->where('b.kode_kategori_bandwith', $selectedKategori)
                  ->orWhere('k.nama_kategori_bandwith', $selectedKategori);
            });
        }

        $pakets = $query->orderBy('b.nominal_bandwith', 'asc')
            ->orderBy('b.kode_bandwith', 'asc')
            ->paginate(15)
            ->withQueryString();

        // Attach default name_bandwith jika masih kosong & cast data types
        foreach ($pakets as $p) {
            $p->harga_bandwith = (float) ($p->harga_bandwith ?? 0);
            $p->nominal_bandwith = (int) ($p->nominal_bandwith ?? 0);
            if (empty($p->nama_bandwith)) {
                $p->nama_bandwith = "Paket {$p->nominal_bandwith} Mbps";
            }
        }

        // List Kategori untuk dropdown
        $kategoriList = DB::table('m_bandwith_kategori')->where('disable', 0)->get();

        // 1. KPI Counters
        $totalPaket = DB::table('m_bandwith')->where('hide', '0')->count();
        $totalAktif = DB::table('m_bandwith')->where('hide', '0')->where('disable', 0)->count();
        $totalKategori = DB::table('m_bandwith_kategori')->where('disable', 0)->count();
        $minSpeed = DB::table('m_bandwith')->where('hide', '0')->min('nominal_bandwith') ?: 1;
        $maxSpeed = DB::table('m_bandwith')->where('hide', '0')->max('nominal_bandwith') ?: 1000;

        // 2. Count per Building Types
        $buildingTypes = [
            'KOS-KOSAN' => 'KOS-KOSAN',
            'RUMAH-PRIBADI' => 'RUMAH-PRIBADI',
            'RUMAH-KANTOR' => 'RUMAH-KANTOR',
            'RUKO' => 'RUKO',
            'APARTEMEN' => 'APARTEMEN',
            'GEDUNG' => 'GEDUNG',
            'OUTDOOR/EVENT' => 'OUTDOOR/EVENT',
        ];

        // Merge extra types from database if exists
        if (Schema::hasTable('m_jns_bangunan')) {
            $dbBangunan = DB::table('m_jns_bangunan')->where('hide', '0')->pluck('jenis_bangunan')->filter();
            foreach ($dbBangunan as $b) {
                $bUpper = strtoupper(trim($b));
                if (!empty($bUpper) && !isset($buildingTypes[$bUpper])) {
                    $buildingTypes[$bUpper] = $bUpper;
                }
            }
        }

        $buildingCounts = [];
        foreach ($buildingTypes as $key => $label) {
            $buildingCounts[$key] = DB::table('m_bandwith')
                ->where('hide', '0')
                ->where(function($q) use ($key) {
                    $q->where('peruntukan_bangunan', 'like', "%{$key}%")
                      ->orWhere('kategori_bangunan', 'like', "%{$key}%");
                })
                ->count();
        }

        return view('finance.paket', [
            'user' => $request->user(),
            'pakets' => $pakets,
            'kategoriList' => $kategoriList,
            'totalPaket' => $totalPaket,
            'totalAktif' => $totalAktif,
            'totalKategori' => $totalKategori,
            'minSpeed' => $minSpeed,
            'maxSpeed' => $maxSpeed,
            'buildingTypes' => $buildingTypes,
            'buildingCounts' => $buildingCounts,
            'selectedBangunan' => $selectedBangunan,
            'selectedKategori' => $selectedKategori,
            'search' => $search,
        ]);
    }

    /**
     * Store / Update Master Paket Bandwidth
     * Otomatis mengupdate data tarif pelanggan aktif dan tagihan billing berjalan
     */
    public function storePaket(Request $request): RedirectResponse
    {
        $this->ensurePaketTableColumns();

        $request->validate([
            'kode_bandwith' => 'required|string|max:50',
            'nama_bandwith' => 'required|string|max:150',
            'kode_kategori_bandwith' => 'required|string|max:50',
            'nominal_bandwith' => 'required|numeric|min:1',
            'harga_bandwith' => 'required|numeric|min:0',
            'peruntukan_bangunan' => 'nullable|array',
            'is_active' => 'nullable|boolean',
        ]);

        $now = Carbon::now()->toDateTimeString();
        $currentUser = substr(Auth::user()?->username ?? (Auth::user()?->nama ?? 'FINANCE'), 0, 20);
        $kodeBandwith = trim($request->kode_bandwith);

        $peruntukanString = 'RUMAH-KANTOR';
        if ($request->has('peruntukan_bangunan') && is_array($request->peruntukan_bangunan)) {
            $peruntukanString = implode(', ', $request->peruntukan_bangunan);
        } elseif ($request->filled('peruntukan_bangunan_text')) {
            $peruntukanString = $request->peruntukan_bangunan_text;
        }

        $disable = $request->has('is_active') && $request->is_active ? 0 : 0;
        if ($request->has('status_aktif')) {
            $disable = $request->status_aktif == '1' ? 0 : 1;
        }

        $newHarga = (float) $request->harga_bandwith;
        $newSpeed = (int) $request->nominal_bandwith;

        $existing = DB::table('m_bandwith')->where('kode_bandwith', $kodeBandwith)->first();

        DB::beginTransaction();
        try {
            if ($existing) {
                // UPDATE Paket
                DB::table('m_bandwith')->where('kode_bandwith', $kodeBandwith)->update([
                    'nama_bandwith' => $request->nama_bandwith,
                    'kode_kategori_bandwith' => $request->kode_kategori_bandwith,
                    'nominal_bandwith' => $newSpeed,
                    'harga_bandwith' => $newHarga,
                    'peruntukan_bangunan' => $peruntukanString,
                    'kategori_bangunan' => is_array($request->peruntukan_bangunan) ? ($request->peruntukan_bangunan[0] ?? 'RUMAH-KANTOR') : $peruntukanString,
                    'disable' => $disable,
                    'hide' => '0',
                    'date_update' => $now,
                    'user_update' => $currentUser,
                ]);
            } else {
                // INSERT Paket Baru
                DB::table('m_bandwith')->insert([
                    'kode_bandwith' => $kodeBandwith,
                    'nama_bandwith' => $request->nama_bandwith,
                    'kode_kategori_bandwith' => $request->kode_kategori_bandwith,
                    'nominal_bandwith' => $newSpeed,
                    'harga_bandwith' => $newHarga,
                    'peruntukan_bangunan' => $peruntukanString,
                    'kategori_bangunan' => is_array($request->peruntukan_bangunan) ? ($request->peruntukan_bangunan[0] ?? 'RUMAH-KANTOR') : $peruntukanString,
                    'disable' => $disable,
                    'hide' => '0',
                    'date_create' => $now,
                    'user_create' => $currentUser,
                    'date_update' => $now,
                    'user_update' => $currentUser,
                ]);
            }

            // ===================================================================
            // CASCADING AUTO-UPDATE: Update Pelanggan & Billing Terkait
            // ===================================================================
            $updatedCustomerCount = 0;
            $updatedBillingCount = 0;

            // 1. Update data master tarif di trx_batchjob_register (Pelanggan)
            if (Schema::hasTable('trx_batchjob_register')) {
                $custUpdate = [
                    'user_update' => $currentUser,
                    'date_update' => $now,
                ];
                if (Schema::hasColumn('trx_batchjob_register', 'harga_bandwith')) {
                    $custUpdate['harga_bandwith'] = (string) $newHarga;
                }
                if (Schema::hasColumn('trx_batchjob_register', 'nominal_bandwith')) {
                    $custUpdate['nominal_bandwith'] = (string) $newSpeed;
                }
                $updatedCustomerCount = DB::table('trx_batchjob_register')
                    ->where('kode_bandwith', $kodeBandwith)
                    ->update($custUpdate);
            }

            // 2. Update tagihan billing berjalan yang belum lunas (status 11, 12, 13, 14)
            if (Schema::hasTable('trx_billing_layanan')) {
                $unpaidBillings = DB::table('trx_billing_layanan')
                    ->where('kode_bandwith', $kodeBandwith)
                    ->whereIn('status_bill_lay', ['11', '12', '13', '14']) // Draft, Published Unpaid, Overdue, Partial
                    ->get();

                foreach ($unpaidBillings as $bill) {
                    $potongan = (float) ($bill->potongan ?? 0);
                    $totalLayanan = max(0, $newHarga - $potongan);

                    DB::table('trx_billing_layanan')
                        ->where('kode_billing_layanan', $bill->kode_billing_layanan)
                        ->update([
                            'nominal_bandwith' => (string) $newSpeed,
                            'total_layanan' => (string) $totalLayanan,
                            'user_update' => $currentUser,
                            'date_update' => $now,
                        ]);

                    // Update detail invoice item T11
                    if (Schema::hasTable('trx_billing_layanan_detail')) {
                        DB::table('trx_billing_layanan_detail')
                            ->where('kode_billing_layanan', $bill->kode_billing_layanan)
                            ->where('kode_item', 'T11')
                            ->update([
                                'biaya' => (string) $newHarga,
                                'user_update' => $currentUser,
                            ]);
                    }

                    // Log audit trail
                    if (Schema::hasTable('trx_billing_layanan_log')) {
                        DB::table('trx_billing_layanan_log')->insert([
                            'kode_billing_lay_log' => "LOG-TARIFF-" . substr(md5($bill->kode_billing_layanan . microtime()), 0, 16),
                            'kode_billing_layanan' => $bill->kode_billing_layanan,
                            'status_bill_lay' => $bill->status_bill_lay,
                            'note_billing_lay' => "Tarif paket diubah otomatis dari Master Paket menjadi Rp " . number_format($newHarga, 0, ',', '.') . " oleh {$currentUser}",
                            'date_create' => $now,
                            'user_create' => $currentUser,
                            'hide' => '0',
                        ]);
                    }

                    $updatedBillingCount++;
                }
            }

            DB::commit();

            $msg = "Paket {$request->nama_bandwith} ({$kodeBandwith}) berhasil disimpan!";
            if ($updatedCustomerCount > 0 || $updatedBillingCount > 0) {
                $msg .= " Otomatis memperbarui {$updatedCustomerCount} data pelanggan aktif dan {$updatedBillingCount} invoice tagihan berjalan.";
            }

            return redirect()->route('finance.paket')->with('success', $msg);
        } catch (\Throwable $e) {
            DB::rollBack();
            return redirect()->back()->with('error', "Gagal menyimpan paket: " . $e->getMessage());
        }
    }

    /**
     * Hapus Master Paket Bandwidth
     */
    public function deletePaket(Request $request, string $kode_bandwith): RedirectResponse
    {
        // Cek jika ada pelanggan aktif yang masih berlangganan paket ini
        $activeCustomerCount = 0;
        if (Schema::hasTable('trx_batchjob_register')) {
            $activeCustomerCount = DB::table('trx_batchjob_register')
                ->where('kode_bandwith', $kode_bandwith)
                ->whereNotIn('status_reg', ['23', '23.1', '15']) // Bukan terminasi
                ->count();
        }

        if ($activeCustomerCount > 0) {
            return redirect()->route('finance.paket')->with('error', "Gagal menghapus paket {$kode_bandwith}. Terdapat {$activeCustomerCount} pelanggan aktif yang masih menggunakan paket ini.");
        }

        DB::table('m_bandwith')->where('kode_bandwith', $kode_bandwith)->delete();

        return redirect()->route('finance.paket')->with('success', "Paket {$kode_bandwith} berhasil dihapus.");
    }

    /**
     * API Search Pelanggan Aktif (Autocomplete untuk Modal Permintaan)
     */
    public function apiPelangganSearch(Request $request): JsonResponse
    {
        $q = trim($request->input('q', ''));
        if (strlen($q) < 2) {
            return response()->json([]);
        }

        $customers = DB::table('view_batchjob')
            ->select('nomor_internet', 'nama_pelanggan', 'nama_kategori_bandwith', 'nominal_bandwith', 'harga_bandwith', 'kode_bandwith', 'alamat_p', 'status_reg', 'desc_registrasi')
            ->where(function($query) use ($q) {
                $query->where('nomor_internet', 'like', "%{$q}%")
                      ->orWhere('nama_pelanggan', 'like', "%{$q}%")
                      ->orWhere('alamat_p', 'like', "%{$q}%");
            })
            ->limit(10)
            ->get();

        return response()->json($customers);
    }

    /**
     * Tampilan Dokumen Resmi Form Invoice / Tagihan Pelanggan (PDF, Word, Cetak)
     */
    public function dokumenInvoice(Request $request, string $kodeBilling): View
    {
        $decodedKode = urldecode($kodeBilling);

        // 1. Ambil invoice dari view_billing_layanan atau trx_billing_layanan
        $invoice = null;
        if (Schema::hasTable('view_billing_layanan')) {
            $invoice = DB::table('view_billing_layanan')
                ->where('kode_billing_layanan', $decodedKode)
                ->orWhere('kode_billing_layanan', str_replace('-', '/', $decodedKode))
                ->orWhere('kode_billing_layanan', str_replace('/', '-', $decodedKode))
                ->orWhere('invoice_file', $decodedKode)
                ->orWhere('nomor_internet', $decodedKode)
                ->first();
        }

        if (!$invoice && Schema::hasTable('trx_billing_layanan')) {
            $invoice = DB::table('trx_billing_layanan')
                ->where('kode_billing_layanan', $decodedKode)
                ->orWhere('kode_billing_layanan', str_replace('-', '/', $decodedKode))
                ->orWhere('kode_billing_layanan', str_replace('/', '-', $decodedKode))
                ->orWhere('invoice_file', $decodedKode)
                ->orWhere('nomor_internet', $decodedKode)
                ->first();
        }

        if (!$invoice) {
            abort(404, "Dokumen Invoice [{$decodedKode}] tidak ditemukan.");
        }

        // Ambil data pelanggan lengkap (alamat, nama, no internet)
        $customer = null;
        if (Schema::hasTable('view_batchjob')) {
            $customer = DB::table('view_batchjob')
                ->where('nomor_internet', $invoice->nomor_internet)
                ->first();
        }
        if (!$customer && Schema::hasTable('trx_batchjob_register')) {
            $katTable = Schema::hasTable('m_bandwith_kategori') ? 'm_bandwith_kategori' : 'm_kategori_bandwith';
            $custQuery = DB::table('trx_batchjob_register');
            if (Schema::hasTable('m_pelanggan')) {
                $custQuery->leftJoin('m_pelanggan', 'trx_batchjob_register.nik_penduduk', '=', 'm_pelanggan.nik_penduduk');
            }
            if (Schema::hasTable('m_bandwith')) {
                $custQuery->leftJoin('m_bandwith', 'trx_batchjob_register.kode_bandwith', '=', 'm_bandwith.kode_bandwith');
                if (Schema::hasTable($katTable)) {
                    $custQuery->leftJoin($katTable, 'm_bandwith.kode_kategori_bandwith', '=', "{$katTable}.kode_kategori_bandwith");
                }
            }
            $customer = $custQuery->where('trx_batchjob_register.nomor_internet', $invoice->nomor_internet)
                ->select(
                    'trx_batchjob_register.*',
                    'm_pelanggan.nama_penduduk',
                    'm_pelanggan.alamat_ktp',
                    'm_pelanggan.rt_ktp',
                    'm_pelanggan.rw_ktp',
                    'm_bandwith.nominal_bandwith',
                    'm_bandwith.harga_bandwith',
                    "{$katTable}.nama_kategori_bandwith"
                )
                ->first();
        }

        // Ambil rincian item jika ada
        $items = collect();
        if (Schema::hasTable('trx_billing_layanan_detail')) {
            $items = DB::table('trx_billing_layanan_detail')
                ->where('kode_billing_layanan', $invoice->kode_billing_layanan)
                ->get();
        }

        // Format data
        $customerName = $invoice->nama_pelanggan ?? ($customer->nama_pelanggan ?? ($customer->nama_penduduk ?? 'Pelanggan'));
        $nomorInternet = $invoice->nomor_internet ?? ($customer->nomor_internet ?? '-');
        $noInvoice = $invoice->kode_billing_layanan ?? $decodedKode;
        
        // Alamat lengkap
        $alamat = $invoice->alamat_pasang ?? ($customer->alamat_pasang ?? ($customer->alamat_p ?? ($customer->alamat_ktp ?? '-')));
        if (!empty($customer->rt_pasang) || !empty($customer->rw_pasang)) {
            $alamat .= " RT." . ($customer->rt_pasang ?? '00') . " / RW." . ($customer->rw_pasang ?? '00');
        }
        if (!empty($customer->nama_kel_pasang)) {
            $alamat .= ", Kel. " . $customer->nama_kel_pasang;
        }
        if (!empty($customer->nama_kec_pasang)) {
            $alamat .= ", Kec. " . $customer->nama_kec_pasang;
        }
        if (!empty($customer->nama_kota_pasang)) {
            $alamat .= ", " . $customer->nama_kota_pasang;
        }

        // Periode & Jatuh tempo
        $bulanTagihan = $invoice->bulan_tagihan ?? date('m');
        $tahunTagihan = $invoice->tahun_tagihan ?? date('Y');
        
        $monthName = date('M', mktime(0, 0, 0, (int)$bulanTagihan, 1, (int)$tahunTagihan));
        $periodeTagihan = $invoice->periode_tagihan ?: ($monthName . ' ' . $tahunTagihan);
        
        $jatuhTempo = !empty($invoice->expiry) 
            ? Carbon::parse($invoice->expiry)->locale('id')->isoFormat('D MMMM Y')
            : 'Tanggal 20 Setiap Bulan';

        // Layanan & Nominal
        $kategoriBandwith = $invoice->nama_kategori_bandwith ?? ($customer->nama_kategori_bandwith ?? 'BROADBAND');
        $nominalBandwith = $invoice->nominal_bandwith ?? ($customer->nominal_bandwith ?? '');
        $namaLayanan = "LAYANAN INTERNET {$kategoriBandwith}" . ($nominalBandwith ? " {$nominalBandwith} MBps" : '');

        $subtotal = (float) ($invoice->harga_bandwith ?? ($customer->harga_bandwith ?? ($invoice->total_layanan ?? 0)));
        $potongan = (float) ($invoice->potongan ?? 0);
        $ppn = (float) ($invoice->ppn ?? 0);
        $total = (float) ($invoice->total_layanan ?? max(0, $subtotal - $potongan + $ppn));

        $terbilangText = $this->terbilangRupiah($total);

        // Payment Link (Midtrans redirect / QR)
        $paymentUrl = null;
        if (!empty($invoice->payment_respond_post)) {
            $resp = json_decode($invoice->payment_respond_post, true);
            $paymentUrl = $resp['redirect_url'] ?? null;
        }
        if (!$paymentUrl) {
            $paymentUrl = route('finance.billing-layanan', ['search' => $noInvoice]);
        }

        // Encode Base64 Kop and Stamp for seamless offline/PDF/doc export
        $headerPath = public_path('assets/images/invoice_kop_header.png');
        if (!file_exists($headerPath)) {
            $headerPath = public_path('assets/images/kop_header.png');
        }
        $footerPath = public_path('assets/images/invoice_kop_footer.png');
        if (!file_exists($footerPath)) {
            $footerPath = public_path('assets/images/kop_footer.png');
        }
        $stampPath = public_path('assets/images/invoice_stempel_keuangan.png');

        $headerBase64 = file_exists($headerPath) ? 'data:image/png;base64,' . base64_encode(file_get_contents($headerPath)) : asset('assets/images/kop_header.png');
        $footerBase64 = file_exists($footerPath) ? 'data:image/png;base64,' . base64_encode(file_get_contents($footerPath)) : asset('assets/images/kop_footer.png');
        $stampBase64 = file_exists($stampPath) ? 'data:image/png;base64,' . base64_encode(file_get_contents($stampPath)) : null;

        return view('finance.dokumen.invoice', compact(
            'invoice',
            'customer',
            'items',
            'customerName',
            'nomorInternet',
            'noInvoice',
            'alamat',
            'periodeTagihan',
            'jatuhTempo',
            'namaLayanan',
            'subtotal',
            'potongan',
            'ppn',
            'total',
            'terbilangText',
            'paymentUrl',
            'headerBase64',
            'footerBase64',
            'stampBase64'
        ));
    }

    /**
     * API JSON Pencarian Invoice untuk Cetak Massal (Modal Print)
     */
    public function searchBatchInvoiceJson(Request $request): JsonResponse
    {
        $bulan = $request->query('bulan', '');
        $tahun = $request->query('tahun', '');
        $search = trim($request->query('search', ''));
        $statusBayar = $request->query('status_bayar', '');

        $statusDescriptions = [
            '11' => 'Draft',
            '12' => 'Auto Publish',
            '13' => 'Published (Belum Bayar)',
            '14' => 'Menunggu Verifikasi',
            '15' => 'Lunas (Paid)',
            '16' => 'Dibatalkan',
            '17' => 'Expired',
            '18' => 'Kadaluarsa',
            '1' => 'Published',
            '2' => 'Lunas',
        ];

        $invoices = collect();
        try {
            $query = DB::table('view_billing_layanan')
                ->whereNotIn('status_bill_lay', ['15', '2']);

            if ($bulan !== '' && $bulan !== null) {
                $bulanPad = str_pad((string)$bulan, 2, '0', STR_PAD_LEFT);
                $bulanInt = (int)$bulan;
                $query->where(function($q) use ($bulanPad, $bulanInt) {
                    $q->where('bulan_tagihan', $bulanPad)
                      ->orWhere('bulan_tagihan', (string)$bulanInt);
                });
            }
            if ($tahun !== '' && $tahun !== null) {
                $query->where('tahun_tagihan', (string)$tahun);
            }
            if ($statusBayar !== '' && $statusBayar !== null) {
                $query->where('status_bill_lay', $statusBayar);
            }
            if ($search) {
                $query->where(function($q) use ($search) {
                    $q->where('nama_pelanggan', 'like', "%{$search}%")
                      ->orWhere('nomor_internet', 'like', "%{$search}%")
                      ->orWhere('kode_billing_layanan', 'like', "%{$search}%");
                });
            }

            $invoices = $query->select([
                'kode_billing_layanan',
                'nomor_internet',
                'nama_pelanggan',
                'nama_kategori_bandwith',
                'nominal_bandwith',
                'total_layanan',
                'harga_bandwith',
                'bulan_tagihan',
                'tahun_tagihan',
                'periode_tagihan',
                'status_bill_lay',
                'desc_bill_lay',
            ])->orderBy('nama_pelanggan', 'asc')->limit(250)->get();
        } catch (\Throwable $e) {
            Log::info('searchBatchInvoiceJson view_billing_layanan query fallback: ' . $e->getMessage());
            try {
                $query = DB::table('trx_billing_layanan')
                    ->leftJoin('view_batchjob', 'trx_billing_layanan.nomor_internet', '=', 'view_batchjob.nomor_internet')
                    ->whereNotIn('trx_billing_layanan.status_bill_lay', ['15', '2']);

                if ($bulan !== '' && $bulan !== null) {
                    $bulanPad = str_pad((string)$bulan, 2, '0', STR_PAD_LEFT);
                    $query->where('trx_billing_layanan.bulan_tagihan', $bulanPad);
                }
                if ($tahun !== '' && $tahun !== null) {
                    $query->where('trx_billing_layanan.tahun_tagihan', (string)$tahun);
                }
                if ($statusBayar !== '' && $statusBayar !== null) {
                    $query->where('trx_billing_layanan.status_bill_lay', $statusBayar);
                }
                if ($search) {
                    $query->where(function($q) use ($search) {
                        $q->where('view_batchjob.nama_pelanggan', 'like', "%{$search}%")
                          ->orWhere('trx_billing_layanan.nomor_internet', 'like', "%{$search}%")
                          ->orWhere('trx_billing_layanan.kode_billing_layanan', 'like', "%{$search}%");
                    });
                }

                $invoices = $query->select([
                    'trx_billing_layanan.kode_billing_layanan',
                    'trx_billing_layanan.nomor_internet',
                    'view_batchjob.nama_pelanggan',
                    'trx_billing_layanan.total_layanan',
                    'trx_billing_layanan.harga_bandwith',
                    'trx_billing_layanan.bulan_tagihan',
                    'trx_billing_layanan.tahun_tagihan',
                    'trx_billing_layanan.status_bill_lay',
                ])->limit(250)->get();
            } catch (\Throwable $e2) {
                Log::error('searchBatchInvoiceJson fallback failed: ' . $e2->getMessage());
                $invoices = DB::table('trx_billing_layanan')->limit(100)->get();
            }
        }

        $data = $invoices->map(function($inv) use ($statusDescriptions) {
            $statusKey = (string)($inv->status_bill_lay ?? '');
            $statusDesc = $inv->desc_bill_lay ?? ($statusDescriptions[$statusKey] ?? 'Draft');

            return [
                'kode_billing_layanan' => $inv->kode_billing_layanan ?? '',
                'nomor_internet' => $inv->nomor_internet ?? '-',
                'nama_pelanggan' => $inv->nama_pelanggan ?? 'Pelanggan',
                'nama_kategori_bandwith' => $inv->nama_kategori_bandwith ?? '',
                'nominal_bandwith' => $inv->nominal_bandwith ?? '',
                'total_layanan' => (float)($inv->total_layanan ?? $inv->harga_bandwith ?? 0),
                'bulan_tagihan' => $inv->bulan_tagihan ?? '',
                'tahun_tagihan' => $inv->tahun_tagihan ?? '',
                'periode_tagihan' => $inv->periode_tagihan ?? (($inv->bulan_tagihan ?? '') . '/' . ($inv->tahun_tagihan ?? '')),
                'status_bill_lay' => $statusKey,
                'status_desc' => $statusDesc,
            ];
        });

        return response()->json([
            'success' => true,
            'total' => $data->count(),
            'data' => $data
        ]);
    }

    /**
     * API JSON Kandidat Pelanggan untuk Form Generate Invoice
     */
    public function getGenerateCandidatesJson(Request $request): JsonResponse
    {
        $bulan = $request->query('bulan', date('m'));
        $tahun = $request->query('tahun', date('Y'));
        $search = trim($request->query('search', ''));
        $layanan = trim($request->query('layanan', ''));

        if (empty($layanan)) {
            return response()->json([
                'success' => true,
                'data' => [],
                'count' => 0,
            ]);
        }

        $bulanPad = str_pad((string)$bulan, 2, '0', STR_PAD_LEFT);
        $bulanInt = (int)$bulan;
        $tahunInt = (int)$tahun;
        if ($bulanInt === 1) {
            $prevMonthInt = 12;
            $prevYearInt = $tahunInt - 1;
        } else {
            $prevMonthInt = $bulanInt - 1;
            $prevYearInt = $tahunInt;
        }

        $namaBulanShort = Carbon::createFromDate((int)$tahun, (int)$bulanPad, 1)->format('M');
        $periodeStr = "{$namaBulanShort} {$tahun}";

        $hasViewBatchjob = Schema::hasTable('view_batchjob');
        if ($hasViewBatchjob) {
            $query = DB::table('view_batchjob as reg');
            $bwAlias = 'reg';
            $katAlias = 'reg';
            $hpCol = 'reg.nomor_hp';
        } else {
            $query = DB::table('trx_batchjob_register as reg')
                ->leftJoin('m_bandwith as b', 'reg.kode_bandwith', '=', 'b.kode_bandwith')
                ->leftJoin('m_bandwith_kategori as bk', 'b.kode_kategori_bandwith', '=', 'bk.kode_kategori_bandwith')
                ->leftJoin('m_pelanggan as mp', 'reg.nik_penduduk', '=', 'mp.nik_penduduk');
            $bwAlias = 'b';
            $katAlias = 'bk';
            $hpCol = 'mp.nomor_hp';
        }

        $query->whereIn('reg.status_reg', ['20', '20.0', '20.1', '21', '21.1', '22'])
            ->where(function ($q) {
                $q->where('reg.hide', '0')->orWhereNull('reg.hide')->orWhere('reg.hide', '');
            })
            ->whereNotNull('reg.nomor_internet')
            ->where('reg.nomor_internet', '!=', '');

        if ($search !== '') {
            $query->where(function ($q) use ($search, $hpCol) {
                $q->where('reg.nama_pelanggan', 'like', "%{$search}%")
                  ->orWhere('reg.nomor_internet', 'like', "%{$search}%")
                  ->orWhere($hpCol, 'like', "%{$search}%");
            });
        }

        if ($layanan && $layanan !== 'Semua Layanan') {
            $query->where("{$katAlias}.nama_kategori_bandwith", 'like', "%{$layanan}%");
        }

        $pelanggans = $query->select([
            'reg.nomor_internet',
            'reg.nama_pelanggan',
            "{$katAlias}.kode_kategori_bandwith",
            "{$katAlias}.alias_nama_kategori",
            "{$katAlias}.nama_kategori_bandwith",
            "{$bwAlias}.nominal_bandwith",
            "{$bwAlias}.harga_bandwith",
            'reg.potongan',
            'reg.status_reg',
            'reg.last_month_billing',
            'reg.last_year_billing',
        ])->orderBy('reg.nama_pelanggan', 'asc')->get()->unique('nomor_internet');

        // Filter kandidat: Hanya kecualikan BROADBAND FREE (BF).
        // Pelanggan aktif/suspend non-BF tetap ditampilkan meski potongan >= harga_bandwith.
        $pelanggans = $pelanggans->filter(function ($p) {
            $kodeKategori = strtoupper(trim($p->kode_kategori_bandwith ?? ''));
            $aliasKategori = strtoupper(trim($p->alias_nama_kategori ?? ''));
            $namaKategori = strtoupper(trim($p->nama_kategori_bandwith ?? ''));
            if ($kodeKategori === 'BF' || $aliasKategori === 'BF' || str_contains($namaKategori, 'BROADBAND FREE')) {
                return false;
            }
            return true;
        })->values();

        // Check which ones already have invoices generated
        $noInternets = $pelanggans->pluck('nomor_internet')->filter()->values();
        $existingInvoices = $noInternets->isNotEmpty()
            ? DB::table('trx_billing_layanan')
                ->whereIn('bulan_tagihan', array_unique([$bulanPad, (string)$bulanInt]))
                ->where('tahun_tagihan', (string)$tahun)
                ->whereIn('nomor_internet', $noInternets)
                ->pluck('status_bill_lay', 'nomor_internet')
            : collect();

        // Check which customers have any invoice history ever created
        $priorInvoices = $noInternets->isNotEmpty()
            ? DB::table('trx_billing_layanan')
                ->whereIn('nomor_internet', $noInternets)
                ->where(function ($q) {
                    $q->where('hide', 0)->orWhere('hide', '0')->orWhereNull('hide');
                })
                ->pluck('nomor_internet')
                ->flip()
            : collect();

        $expectedPrevStr = Carbon::createFromDate($prevYearInt, $prevMonthInt, 1)->format('M Y');

        $data = $pelanggans->map(function($p) use ($existingInvoices, $priorInvoices, $periodeStr, $prevMonthInt, $prevYearInt, $expectedPrevStr) {
            $hasInv = $existingInvoices->has($p->nomor_internet);
            $harga = (float)($p->harga_bandwith ?? $p->nominal_bandwith ?? 0);
            $pot = (float)($p->potongan ?? 0);
            $pendingNominal = max(0, $harga - $pot);

            $custLastMonth = (int) ($p->last_month_billing ?? 0);
            $custLastYear = (int) ($p->last_year_billing ?? 0);

            $isFirstBilling = false;
            if ($custLastYear <= 1970 || $custLastMonth <= 0) {
                if (!$priorInvoices->has($p->nomor_internet)) {
                    $isFirstBilling = true;
                    $custLastMonth = $prevMonthInt;
                    $custLastYear = $prevYearInt;
                }
            }

            $lastBillingDisplay = '-';
            if ($isFirstBilling) {
                $lastBillingDisplay = 'Pelanggan Baru';
            } elseif ($custLastMonth > 0 && $custLastYear > 1970) {
                try {
                    $lastBillingDisplay = Carbon::createFromDate($custLastYear, $custLastMonth, 1)->format('M Y');
                } catch (\Throwable $e) {
                    $lastBillingDisplay = "{$custLastMonth}/{$custLastYear}";
                }
            }

            $isSequentialValid = ($custLastMonth === $prevMonthInt && $custLastYear === $prevYearInt);
            $canGenerate = !$hasInv && $isSequentialValid;

            return [
                'nomor_internet' => $p->nomor_internet,
                'nama_pelanggan' => $p->nama_pelanggan,
                'layanan' => $p->nama_kategori_bandwith ?? '-',
                'periode' => $periodeStr,
                'last_billing' => $lastBillingDisplay,
                'expected_prev_billing' => $expectedPrevStr,
                'is_sequential_valid' => $isSequentialValid,
                'can_generate' => $canGenerate,
                'pending_nominal' => $pendingNominal,
                'pending_formatted' => 'Rp ' . number_format($pendingNominal, 0, ',', '.'),
                'is_generated' => $hasInv,
                'status_bill_lay' => $existingInvoices[$p->nomor_internet] ?? null,
            ];
        })->values();

        return response()->json([
            'success' => true,
            'total' => $data->count(),
            'data' => $data
        ]);
    }

    /**
     * Cetak Banyak Invoice Sekaligus (Batch Print Invoices)
     */
    public function batchDokumenInvoice(Request $request): View
    {
        $kodes = $request->input('kodes', $request->query('kodes'));
        if (is_string($kodes)) {
            $kodes = explode(',', $kodes);
        }
        $kodes = array_filter((array)$kodes);

        $bulan = $request->input('bulan', $request->query('bulan'));
        $tahun = $request->input('tahun', $request->query('tahun'));

        $rawInvoices = collect();
        try {
            $query = DB::table('view_billing_layanan');
            if (!empty($kodes)) {
                $query->whereIn('kode_billing_layanan', $kodes);
            } else {
                if ($bulan !== '' && $bulan !== null) {
                    $bulanPad = str_pad((string)$bulan, 2, '0', STR_PAD_LEFT);
                    $bulanInt = (int)$bulan;
                    $query->where(function($q) use ($bulanPad, $bulanInt) {
                        $q->where('bulan_tagihan', $bulanPad)
                          ->orWhere('bulan_tagihan', (string)$bulanInt);
                    });
                }
                if ($tahun) {
                    $query->where('tahun_tagihan', (string)$tahun);
                }
            }
            $rawInvoices = $query->orderBy('nama_pelanggan', 'asc')->get();
        } catch (\Throwable $e) {
            $query = DB::table('trx_billing_layanan')
                ->leftJoin('view_batchjob', 'trx_billing_layanan.nomor_internet', '=', 'view_batchjob.nomor_internet');
            if (!empty($kodes)) {
                $query->whereIn('trx_billing_layanan.kode_billing_layanan', $kodes);
            } else {
                if ($bulan !== '' && $bulan !== null) {
                    $bulanPad = str_pad((string)$bulan, 2, '0', STR_PAD_LEFT);
                    $query->where('trx_billing_layanan.bulan_tagihan', $bulanPad);
                }
                if ($tahun) {
                    $query->where('trx_billing_layanan.tahun_tagihan', (string)$tahun);
                }
            }
            $rawInvoices = $query->select('trx_billing_layanan.*', 'view_batchjob.nama_pelanggan', 'view_batchjob.alamat_pasang')->get();
        }

        if ($rawInvoices->isEmpty()) {
            abort(404, "Tidak ada data invoice yang ditemukan untuk dicetak.");
        }

        $headerPath = public_path('assets/images/invoice_kop_header.png');
        if (!file_exists($headerPath)) $headerPath = public_path('assets/images/kop_header.png');
        $footerPath = public_path('assets/images/invoice_kop_footer.png');
        if (!file_exists($footerPath)) $footerPath = public_path('assets/images/kop_footer.png');

        $headerBase64 = file_exists($headerPath) ? 'data:image/png;base64,' . base64_encode(file_get_contents($headerPath)) : asset('assets/images/kop_header.png');
        $footerBase64 = file_exists($footerPath) ? 'data:image/png;base64,' . base64_encode(file_get_contents($footerPath)) : asset('assets/images/kop_footer.png');

        $invoicesData = [];
        foreach ($rawInvoices as $invoice) {
            $customer = null;
            if (Schema::hasTable('view_batchjob')) {
                $customer = DB::table('view_batchjob')->where('nomor_internet', $invoice->nomor_internet)->first();
            }

            $customerName = $invoice->nama_pelanggan ?? ($customer->nama_pelanggan ?? ($customer->nama_penduduk ?? 'Pelanggan'));
            $nomorInternet = $invoice->nomor_internet ?? ($customer->nomor_internet ?? '-');
            $noInvoice = $invoice->kode_billing_layanan;

            $alamat = $invoice->alamat_pasang ?? ($customer->alamat_pasang ?? ($customer->alamat_p ?? ($customer->alamat_ktp ?? '-')));
            if (!empty($customer->rt_pasang) || !empty($customer->rw_pasang)) {
                $alamat .= " RT." . ($customer->rt_pasang ?? '00') . " / RW." . ($customer->rw_pasang ?? '00');
            }
            if (!empty($customer->nama_kel_pasang)) $alamat .= ", Kel. " . $customer->nama_kel_pasang;
            if (!empty($customer->nama_kec_pasang)) $alamat .= ", Kec. " . $customer->nama_kec_pasang;
            if (!empty($customer->nama_kota_pasang)) $alamat .= ", " . $customer->nama_kota_pasang;

            $bTagihan = $invoice->bulan_tagihan ?? date('m');
            $tTagihan = $invoice->tahun_tagihan ?? date('Y');
            $monthName = date('M', mktime(0, 0, 0, (int)$bTagihan, 1, (int)$tTagihan));
            $periodeTagihan = $invoice->periode_tagihan ?: ($monthName . ' ' . $tTagihan);

            $jatuhTempo = !empty($invoice->expiry) 
                ? Carbon::parse($invoice->expiry)->locale('id')->isoFormat('D MMMM Y')
                : 'Tanggal 20 Setiap Bulan';

            $kategoriBandwith = $invoice->nama_kategori_bandwith ?? ($customer->nama_kategori_bandwith ?? 'BROADBAND');
            $nominalBandwith = $invoice->nominal_bandwith ?? ($customer->nominal_bandwith ?? '');
            $namaLayanan = "LAYANAN INTERNET {$kategoriBandwith}" . ($nominalBandwith ? " {$nominalBandwith} MBps" : '');

            $subtotal = (float) ($invoice->harga_bandwith ?? ($customer->harga_bandwith ?? ($invoice->total_layanan ?? 0)));
            $potongan = (float) ($invoice->potongan ?? 0);
            $ppn = (float) ($invoice->ppn ?? 0);
            $total = (float) ($invoice->total_layanan ?? max(0, $subtotal - $potongan + $ppn));

            $terbilangText = $this->terbilangRupiah($total);

            $paymentUrl = null;
            if (!empty($invoice->payment_respond_post)) {
                $resp = json_decode($invoice->payment_respond_post, true);
                $paymentUrl = $resp['redirect_url'] ?? null;
            }
            if (!$paymentUrl) {
                $paymentUrl = route('finance.billing-layanan', ['search' => $noInvoice]);
            }

            $invoicesData[] = [
                'customerName' => $customerName,
                'nomorInternet' => $nomorInternet,
                'noInvoice' => $noInvoice,
                'alamat' => $alamat,
                'periodeTagihan' => $periodeTagihan,
                'jatuhTempo' => $jatuhTempo,
                'namaLayanan' => $namaLayanan,
                'subtotal' => $subtotal,
                'potongan' => $potongan,
                'ppn' => $ppn,
                'total' => $total,
                'terbilangText' => $terbilangText,
                'paymentUrl' => $paymentUrl
            ];
        }

        return view('finance.dokumen.batch_invoice', compact(
            'invoicesData',
            'headerBase64',
            'footerBase64',
            'bulan',
            'tahun'
        ));
    }

    /**
     * Helper Terbilang Bahasa Indonesia
     */
    private function terbilangRupiah(float $angka): string
    {
        $angka = abs((float) $angka);
        if ($angka == 0) {
            return 'Nol Rupiah';
        }

        $terbilang = $this->penyebut($angka);
        return trim(preg_replace('/\s+/', ' ', $terbilang)) . ' Rupiah';
    }

    private function penyebut(float $nilai): string
    {
        $nilai = abs((float)$nilai);
        $huruf = ['', 'Satu', 'Dua', 'Tiga', 'Empat', 'Lima', 'Enam', 'Tujuh', 'Delapan', 'Sembilan', 'Sepuluh', 'Sebelas'];
        $temp = '';
        if ($nilai < 12) {
            $temp = ' ' . $huruf[(int)$nilai];
        } elseif ($nilai < 20) {
            $temp = $this->penyebut($nilai - 10) . ' Belas';
        } elseif ($nilai < 100) {
            $temp = $this->penyebut((int)($nilai / 10)) . ' Puluh' . $this->penyebut(fmod($nilai, 10));
        } elseif ($nilai < 200) {
            $temp = ' Seratus' . $this->penyebut($nilai - 100);
        } elseif ($nilai < 1000) {
            $temp = $this->penyebut((int)($nilai / 100)) . ' Ratus' . $this->penyebut(fmod($nilai, 100));
        } elseif ($nilai < 2000) {
            $temp = ' Seribu' . $this->penyebut($nilai - 1000);
        } elseif ($nilai < 1000000) {
            $temp = $this->penyebut((int)($nilai / 1000)) . ' Ribu' . $this->penyebut(fmod($nilai, 1000));
        } elseif ($nilai < 1000000000) {
            $temp = $this->penyebut((int)($nilai / 1000000)) . ' Juta' . $this->penyebut(fmod($nilai, 1000000));
        } elseif ($nilai < 1000000000000) {
            $temp = $this->penyebut((int)($nilai / 1000000000)) . ' Milyar' . $this->penyebut(fmod($nilai, 1000000000));
        } elseif ($nilai < 1000000000000000) {
            $temp = $this->penyebut((int)($nilai / 1000000000000)) . ' Trilyun' . $this->penyebut(fmod($nilai, 1000000000000));
        }
        return $temp;
    }

    /**
     * Pastikan tabel trx_billing_request tersedia di database
     */
    public function ensureBillingRequestTable(): void
    {
        try {
            if (!Schema::hasTable('trx_billing_request')) {
                Schema::create('trx_billing_request', function (Blueprint $table) {
                    $table->id();
                    $table->string('nomor_internet', 50)->index();
                    $table->string('nama_pelanggan', 255)->nullable();
                    $table->string('bulan_tagihan', 10);
                    $table->string('tahun_tagihan', 10);
                    $table->string('periode_tagihan', 50)->nullable();
                    $table->string('layanan', 100)->nullable();
                    $table->decimal('nominal', 15, 2)->default(0);
                    $table->text('catatan_pelanggan')->nullable();
                    $table->enum('status_request', ['pending', 'approved', 'rejected'])->default('pending')->index();
                    $table->string('kode_billing_layanan', 100)->nullable()->index();
                    $table->string('approved_by', 100)->nullable();
                    $table->dateTime('approved_at')->nullable();
                    $table->string('rejected_by', 100)->nullable();
                    $table->dateTime('rejected_at')->nullable();
                    $table->text('rejection_note')->nullable();
                    $table->timestamps();

                    $table->index(['bulan_tagihan', 'tahun_tagihan']);
                });
            }
        } catch (\Throwable $e) {
            Log::info('ensureBillingRequestTable info: ' . $e->getMessage());
        }
    }

    /**
     * API JSON: Ambil daftar request invoice dari portal pelanggan
     */
    public function getBillingRequestsJson(Request $request): JsonResponse
    {
        $this->ensureBillingRequestTable();

        $status = $request->query('status', 'pending');
        $query = DB::table('trx_billing_request');
        if ($status && $status !== 'all') {
            $query->where('status_request', $status);
        }

        $requests = $query->orderBy('created_at', 'desc')->get();

        // Ambil info detail pelanggan & last bill status
        $internetNumbers = $requests->pluck('nomor_internet')->unique();
        $customers = DB::table('view_batchjob')
            ->whereIn('nomor_internet', $internetNumbers)
            ->get()
            ->keyBy('nomor_internet');

        $data = $requests->map(function ($req) use ($customers) {
            $cust = $customers->get($req->nomor_internet);
            $nama = $req->nama_pelanggan ?: ($cust->nama_pelanggan ?? 'Pelanggan');
            $layanan = $req->layanan ?: ($cust->nama_kategori_bandwith ?? 'BROADBAND');
            $nominal = (float)($req->nominal > 0 ? $req->nominal : ($cust->harga_bandwith ?? $cust->nominal_bandwith ?? 0));

            return [
                'id' => $req->id,
                'nomor_internet' => $req->nomor_internet,
                'nama_pelanggan' => $nama,
                'layanan' => $layanan,
                'nominal' => $nominal,
                'nominal_formatted' => 'Rp ' . number_format($nominal, 0, ',', '.'),
                'bulan_tagihan' => $req->bulan_tagihan,
                'tahun_tagihan' => $req->tahun_tagihan,
                'periode_tagihan' => $req->periode_tagihan ?: ($req->bulan_tagihan . '/' . $req->tahun_tagihan),
                'catatan_pelanggan' => $req->catatan_pelanggan ?: '-',
                'status_request' => $req->status_request,
                'kode_billing_layanan' => $req->kode_billing_layanan,
                'created_at_formatted' => $req->created_at ? Carbon::parse($req->created_at)->format('d M Y, H:i') : '-',
                'created_at_diff' => $req->created_at ? Carbon::parse($req->created_at)->diffForHumans() : '-',
                'approved_by' => $req->approved_by,
                'approved_at' => $req->approved_at,
            ];
        });

        return response()->json([
            'success' => true,
            'count' => $data->count(),
            'data' => $data,
        ]);
    }

    /**
     * Endpoint API: Menerima Request Invoice dari Portal Pelanggan
     */
    public function storeBillingRequest(Request $request): JsonResponse
    {
        $this->ensureBillingRequestTable();

        $nomorInternet = trim((string)$request->input('nomor_internet'));
        if (empty($nomorInternet)) {
            return response()->json([
                'success' => false,
                'message' => 'Nomor internet pelanggan wajib diisi.',
            ], 422);
        }

        // Cari data pelanggan
        $customer = DB::table('view_batchjob')->where('nomor_internet', $nomorInternet)->first();
        if (!$customer) {
            return response()->json([
                'success' => false,
                'message' => "Pelanggan dengan nomor internet {$nomorInternet} tidak ditemukan.",
            ], 404);
        }

        // Default bulan & tahun ke bulan depan jika tidak dispesifikasikan
        $bulanReq = $request->input('bulan_tagihan');
        $tahunReq = $request->input('tahun_tagihan');

        if (!$bulanReq || !$tahunReq) {
            $nextMonthDate = Carbon::now()->addMonth();
            $bulanReq = $bulanReq ?: $nextMonthDate->format('m');
            $tahunReq = $tahunReq ?: $nextMonthDate->format('Y');
        }

        $bulanPad = str_pad((string)$bulanReq, 2, '0', STR_PAD_LEFT);
        $tahunStr = (string)$tahunReq;
        $namaBulanShort = Carbon::createFromDate((int)$tahunStr, (int)$bulanPad, 1)->format('M');
        $periodeStr = "{$namaBulanShort} {$tahunStr}";

        $kodeBillingTarget = "INV/{$nomorInternet}/{$bulanPad}/{$tahunStr}";

        // 1. Cek apakah invoice periode ini sudah pernah terbit di trx_billing_layanan
        $existsInvoice = DB::table('trx_billing_layanan')
            ->where('kode_billing_layanan', $kodeBillingTarget)
            ->first();

        if ($existsInvoice) {
            return response()->json([
                'success' => false,
                'message' => "Invoice tagihan untuk periode {$periodeStr} sudah pernah diterbitkan ({$kodeBillingTarget}).",
                'kode_billing_layanan' => $kodeBillingTarget,
            ], 400);
        }

        // 2. Cek apakah ada request pending yang sama
        $existsPendingReq = DB::table('trx_billing_request')
            ->where('nomor_internet', $nomorInternet)
            ->where('bulan_tagihan', $bulanPad)
            ->where('tahun_tagihan', $tahunStr)
            ->where('status_request', 'pending')
            ->first();

        if ($existsPendingReq) {
            return response()->json([
                'success' => true,
                'message' => "Permintaan invoice untuk periode {$periodeStr} sudah terdaftar dan sedang menunggu persetujuan Finance.",
                'request_id' => $existsPendingReq->id,
            ]);
        }

        $hargaBandwith = (float)($customer->harga_bandwith ?? $customer->nominal_bandwith ?? 0);
        $potongan = (float)($customer->potongan ?? 0);
        $nominalTotal = max(0, $hargaBandwith - $potongan);

        $reqId = DB::table('trx_billing_request')->insertGetId([
            'nomor_internet' => $nomorInternet,
            'nama_pelanggan' => $customer->nama_pelanggan ?? 'Pelanggan',
            'bulan_tagihan' => $bulanPad,
            'tahun_tagihan' => $tahunStr,
            'periode_tagihan' => $periodeStr,
            'layanan' => $customer->nama_kategori_bandwith ?? 'BROADBAND',
            'nominal' => $nominalTotal,
            'catatan_pelanggan' => $request->input('catatan') ?: 'Permintaan pembayaran bulan berikutnya dari Portal Pelanggan',
            'status_request' => 'pending',
            'created_at' => Carbon::now(),
            'updated_at' => Carbon::now(),
        ]);

        return response()->json([
            'success' => true,
            'message' => "Permintaan invoice periode {$periodeStr} berhasil dikirim. Finance akan segera memproses penerbitan tagihan Anda.",
            'request_id' => $reqId,
        ]);
    }

    /**
     * Approve Single Billing Request (Generate Invoice & Publish)
     */
    public function approveBillingRequest(Request $request, $id): JsonResponse
    {
        $this->ensureBillingRequestTable();
        $user = Auth::user()?->nama ?? 'FINANCE';

        $reqItem = DB::table('trx_billing_request')->where('id', $id)->first();
        if (!$reqItem) {
            return response()->json([
                'success' => false,
                'message' => 'Data permintaan invoice tidak ditemukan.',
            ], 404);
        }

        if ($reqItem->status_request === 'approved') {
            return response()->json([
                'success' => true,
                'message' => "Permintaan ini sudah disetujui sebelumnya ({$reqItem->kode_billing_layanan}).",
                'kode_billing_layanan' => $reqItem->kode_billing_layanan,
            ]);
        }

        $nomorInternet = $reqItem->nomor_internet;
        $bulan = str_pad((string)$reqItem->bulan_tagihan, 2, '0', STR_PAD_LEFT);
        $tahun = (string)$reqItem->tahun_tagihan;
        $kodeBilling = "INV/{$nomorInternet}/{$bulan}/{$tahun}";

        $customer = DB::table('view_batchjob')->where('nomor_internet', $nomorInternet)->first();
        if (!$customer) {
            return response()->json([
                'success' => false,
                'message' => "Pelanggan dengan nomor internet {$nomorInternet} tidak ditemukan.",
            ], 404);
        }

        $now = Carbon::now()->toDateTimeString();
        $namaBulanShort = Carbon::createFromDate((int)$tahun, (int)$bulan, 1)->format('M');
        $periodeTagihan = "{$namaBulanShort} {$tahun}";

        $hargaBandwith = (float)($customer->harga_bandwith ?? $customer->nominal_bandwith ?? 0);
        $potongan = (float)($customer->potongan ?? 0);
        $totalLayanan = max(0, $hargaBandwith - $potongan);

        // Periksa apakah invoice sudah ada di trx_billing_layanan
        $existsInvoice = DB::table('trx_billing_layanan')->where('kode_billing_layanan', $kodeBilling)->first();

        if (!$existsInvoice) {
            DB::table('trx_billing_layanan')->insert([
                'kode_billing_layanan' => $kodeBilling,
                'nomor_internet' => $nomorInternet,
                'kode_bandwith' => $customer->kode_bandwith ?? null,
                'nominal_bandwith' => $customer->nominal_bandwith ?? '0',
                'bulan_tagihan' => $bulan,
                'tahun_tagihan' => $tahun,
                'periode_tagihan' => $periodeTagihan,
                'potongan' => (string)$potongan,
                'desc_potongan' => $customer->potongan_note ?? '-',
                'ppn' => $customer->ppn_nom ?? '0.11',
                'tax' => $customer->ppn ?? '2',
                'voucher' => '-',
                'total_layanan' => (string)$totalLayanan,
                'notif_mail' => '1',
                'notif_wa' => '1',
                'status_bill_lay' => '13', // Published
                'payment_type' => '1',
                'payment_post' => '-',
                'payment_publish' => $now,
                'date_create' => $now,
                'user_create' => $user . ' (via Portal Request)',
                'date_update' => $now,
                'user_update' => $user,
                'hide' => '0',
            ]);

            // Snap Link Midtrans
            try {
                $customerDetails = [
                    'nama' => $customer->nama_pelanggan ?? 'Pelanggan',
                    'email' => $customer->email ?? 'billing@ims-router.net',
                    'nomor_hp' => $customer->nomor_hp ?? '08123456789',
                ];
                $midtrans = app(MidtransService::class)->generateSnapLink($kodeBilling, $totalLayanan, $customerDetails);
                if (!empty($midtrans['payment_post'])) {
                    DB::table('trx_billing_layanan')->where('kode_billing_layanan', $kodeBilling)->update([
                        'payment_post' => $midtrans['payment_post'],
                        'payment_respond_post' => $midtrans['payment_respond_post'] ?? null,
                        'expiry' => $midtrans['expiry'] ?? null,
                    ]);
                }
            } catch (\Throwable $eMidtrans) {
                Log::warning("Snap link generation on portal request approve: {$eMidtrans->getMessage()}");
            }

            // Log
            try {
                DB::table('trx_billing_layanan_log')->insert([
                    'kode_billing_lay_log' => 'LOG-' . uniqid(),
                    'kode_billing_layanan' => $kodeBilling,
                    'status_bill_lay' => '13',
                    'note_billing_lay' => "Invoice generated & approved from Customer Portal Request by {$user}",
                    'date_create' => $now,
                    'user_create' => $user,
                ]);
            } catch (\Throwable $eLog) {}
        }

        // Update Request Record
        DB::table('trx_billing_request')->where('id', $id)->update([
            'status_request' => 'approved',
            'kode_billing_layanan' => $kodeBilling,
            'approved_by' => $user,
            'approved_at' => Carbon::now(),
            'updated_at' => Carbon::now(),
        ]);

        return response()->json([
            'success' => true,
            'message' => "Permintaan invoice untuk {$reqItem->nama_pelanggan} ({$kodeBilling}) berhasil disetujui dan diterbitkan.",
            'kode_billing_layanan' => $kodeBilling,
        ]);
    }

    /**
     * Approve All Pending Billing Requests
     */
    public function approveAllBillingRequests(Request $request): JsonResponse
    {
        $this->ensureBillingRequestTable();
        $user = Auth::user()?->nama ?? 'FINANCE';

        $pendingList = DB::table('trx_billing_request')
            ->where('status_request', 'pending')
            ->get();

        if ($pendingList->isEmpty()) {
            return response()->json([
                'success' => false,
                'message' => 'Tidak ada antrean permintaan invoice yang pending.',
            ]);
        }

        $successCount = 0;
        foreach ($pendingList as $item) {
            try {
                $nomorInternet = $item->nomor_internet;
                $bulan = str_pad((string)$item->bulan_tagihan, 2, '0', STR_PAD_LEFT);
                $tahun = (string)$item->tahun_tagihan;
                $kodeBilling = "INV/{$nomorInternet}/{$bulan}/{$tahun}";

                $customer = DB::table('view_batchjob')->where('nomor_internet', $nomorInternet)->first();
                if ($customer) {
                    $now = Carbon::now()->toDateTimeString();
                    $namaBulanShort = Carbon::createFromDate((int)$tahun, (int)$bulan, 1)->format('M');
                    $periodeTagihan = "{$namaBulanShort} {$tahun}";
                    $hargaBandwith = (float)($customer->harga_bandwith ?? $customer->nominal_bandwith ?? 0);
                    $potongan = (float)($customer->potongan ?? 0);
                    $totalLayanan = max(0, $hargaBandwith - $potongan);

                    $exists = DB::table('trx_billing_layanan')->where('kode_billing_layanan', $kodeBilling)->exists();
                    if (!$exists) {
                        DB::table('trx_billing_layanan')->insert([
                            'kode_billing_layanan' => $kodeBilling,
                            'nomor_internet' => $nomorInternet,
                            'kode_bandwith' => $customer->kode_bandwith ?? null,
                            'nominal_bandwith' => $customer->nominal_bandwith ?? '0',
                            'bulan_tagihan' => $bulan,
                            'tahun_tagihan' => $tahun,
                            'periode_tagihan' => $periodeTagihan,
                            'potongan' => (string)$potongan,
                            'desc_potongan' => $customer->potongan_note ?? '-',
                            'ppn' => $customer->ppn_nom ?? '0.11',
                            'tax' => $customer->ppn ?? '2',
                            'voucher' => '-',
                            'total_layanan' => (string)$totalLayanan,
                            'notif_mail' => '1',
                            'notif_wa' => '1',
                            'status_bill_lay' => '13',
                            'payment_type' => '1',
                            'payment_post' => '-',
                            'payment_publish' => $now,
                            'date_create' => $now,
                            'user_create' => $user . ' (via Portal Bulk Approve)',
                            'date_update' => $now,
                            'user_update' => $user,
                            'hide' => '0',
                        ]);
                    }

                    DB::table('trx_billing_request')->where('id', $item->id)->update([
                        'status_request' => 'approved',
                        'kode_billing_layanan' => $kodeBilling,
                        'approved_by' => $user,
                        'approved_at' => Carbon::now(),
                        'updated_at' => Carbon::now(),
                    ]);

                    $successCount++;
                }
            } catch (\Throwable $eItem) {
                Log::error("Approve all request item {$item->id} error: {$eItem->getMessage()}");
            }
        }

        return response()->json([
            'success' => true,
            'message' => "Berhasil menyetujui dan menerbitkan {$successCount} tagihan dari permintaan pelanggan.",
            'count' => $successCount,
        ]);
    }

    /**
     * Reject Billing Request
     */
    public function rejectBillingRequest(Request $request, $id): JsonResponse
    {
        $this->ensureBillingRequestTable();
        $user = Auth::user()?->nama ?? 'FINANCE';
        $note = $request->input('note', 'Ditolak oleh Finance');

        $reqItem = DB::table('trx_billing_request')->where('id', $id)->first();
        if (!$reqItem) {
            return response()->json([
                'success' => false,
                'message' => 'Data permintaan invoice tidak ditemukan.',
            ], 404);
        }

        DB::table('trx_billing_request')->where('id', $id)->update([
            'status_request' => 'rejected',
            'rejected_by' => $user,
            'rejected_at' => Carbon::now(),
            'rejection_note' => $note,
            'updated_at' => Carbon::now(),
        ]);

        return response()->json([
            'success' => true,
            'message' => "Permintaan invoice untuk {$reqItem->nama_pelanggan} telah ditolak.",
        ]);
    }

    /**
     * Webhook Handler untuk Notifikasi Pembayaran Online Midtrans
     * Otomatis memverifikasi invoice, mengupdate status lunas, dan LANGSUNG mengeksekusi Unsuspend di MikroTik + OLT
     */
    public function handleMidtransWebhook(Request $request, CustomerProvisioningService $provisioning): JsonResponse
    {
        $payload = $request->all();
        Log::info('Midtrans Webhook Received: ' . json_encode($payload));

        $orderId = isset($payload['order_id']) ? (string) $payload['order_id'] : null;
        $statusCode = isset($payload['status_code']) ? (string) $payload['status_code'] : null;
        $grossAmount = isset($payload['gross_amount']) ? (string) $payload['gross_amount'] : null;
        $signatureKey = isset($payload['signature_key']) ? (string) $payload['signature_key'] : null;
        $transactionStatus = $payload['transaction_status'] ?? null;
        $paymentType = $payload['payment_type'] ?? 'midtrans';
        $fraudStatus = $payload['fraud_status'] ?? 'accept';

        // 1. Validasi Kelengkapan Payload Wajib
        if (empty($orderId) || empty($transactionStatus) || empty($statusCode) || empty($grossAmount) || empty($signatureKey)) {
            Log::warning('Midtrans Webhook Rejected: Missing required verification parameters in payload', [
                'order_id' => $orderId,
                'has_status_code' => !empty($statusCode),
                'has_gross_amount' => !empty($grossAmount),
                'has_signature' => !empty($signatureKey),
                'has_tx_status' => !empty($transactionStatus),
            ]);
            return response()->json(['status' => 'error', 'message' => 'Invalid or incomplete payload'], 400);
        }

        // 2. Verifikasi Signature SHA-512 (Fail-Closed & Timing-Safe)
        $serverKey = config('services.midtrans.server_key', env('MIDTRANS_SERVER_KEY', ''));
        if (empty($serverKey)) {
            Log::error("Midtrans Webhook Rejected: MIDTRANS_SERVER_KEY is not configured on this server.");
            return response()->json(['status' => 'error', 'message' => 'Server payment configuration missing'], 500);
        }

        $expectedSignature = hash('sha512', $orderId . $statusCode . $grossAmount . $serverKey);
        if (!hash_equals($expectedSignature, $signatureKey)) {
            Log::warning("Midtrans Webhook Signature Mismatch for Order {$orderId}");
            return response()->json(['status' => 'error', 'message' => 'Signature mismatch'], 403);
        }

        // 3. Filter status sukses: settlement atau capture (accept)
        $isSuccessPayment = ($transactionStatus === 'settlement') || ($transactionStatus === 'capture' && $fraudStatus === 'accept');

        if ($isSuccessPayment) {
            // Optional/Defense-in-depth: Double-check langsung ke API status gateway jika tersedia
            $midtransService = app(MidtransService::class);
            $remoteStatus = $midtransService->getTransactionStatus($orderId);
            if ($remoteStatus) {
                $remoteTxStatus = $remoteStatus['transaction_status'] ?? null;
                $remoteFraud = $remoteStatus['fraud_status'] ?? 'accept';
                $isRemoteValid = ($remoteTxStatus === 'settlement') || ($remoteTxStatus === 'capture' && $remoteFraud === 'accept');

                if (!$isRemoteValid) {
                    Log::warning("Midtrans Webhook Rejected: Remote gateway status is not successful for Order {$orderId}. Gateway status: {$remoteTxStatus}");
                    return response()->json(['status' => 'error', 'message' => 'Transaction not confirmed by payment gateway'], 422);
                }
            }

            // Extract base kode billing jika order_id memiliki suffix renew (-R...) atau midtrans token (-M...)
            $baseParts = preg_split('/-[RM]/i', $orderId);
            $baseKode = $baseParts[0] ?? $orderId;
            $settlementTime = $payload['settlement_time'] ?? now()->toDateTimeString();
            $merchantName = 'Midtrans (' . strtoupper($paymentType) . ')';
            $paidAmountFloat = (float) $grossAmount;

            $possibleCodes = array_values(array_unique(array_filter([
                $orderId,
                $baseKode,
                str_replace('-', '/', $baseKode),
                str_replace('/', '-', $baseKode),
            ])));

            $nomorInternet = null;
            $invoiceMatched = false;

            // 4. Cek pada trx_billing_layanan
            $billingLayanan = DB::table('trx_billing_layanan')
                ->whereIn('kode_billing_layanan', $possibleCodes)
                ->first();

            if ($billingLayanan) {
                $invoiceMatched = true;

                // Idempotency: Jika invoice sudah lunas, langsung kembalikan 200 OK
                if ((string)$billingLayanan->status_bill_lay === '15') {
                    return response()->json([
                        'status' => 'success',
                        'message' => 'Invoice already paid (idempotent).',
                    ]);
                }

                // Validasi Nominal: Gross amount harus sesuai nilai tagihan asli
                $expectedAmount = (float) ($billingLayanan->total_layanan ?? $billingLayanan->nominal_bandwith ?? 0);
                if ($expectedAmount > 0 && abs($expectedAmount - $paidAmountFloat) >= 1.0) {
                    Log::warning("Midtrans Webhook Rejected: Amount mismatch for {$billingLayanan->kode_billing_layanan}. Expected: {$expectedAmount}, Received: {$paidAmountFloat}");
                    return response()->json([
                        'status' => 'error',
                        'message' => 'Gross amount does not match invoice total',
                    ], 422);
                }

                $nomorInternet = $billingLayanan->nomor_internet;

                DB::table('trx_billing_layanan')
                    ->where('kode_billing_layanan', $billingLayanan->kode_billing_layanan)
                    ->update([
                        'status_bill_lay' => '15', // Paid
                        'payment_paid' => $settlementTime,
                        'amount_paid' => (string)$grossAmount,
                        'merchant_type' => $merchantName,
                        'payment_type' => '1',
                        'date_update' => now()->toDateTimeString(),
                        'user_update' => 'MIDTRANS_WEBHOOK',
                    ]);

                if (Schema::hasTable('trx_billing_layanan_log')) {
                    DB::table('trx_billing_layanan_log')->insert([
                        'kode_billing_lay_log' => 'LOG-' . uniqid(),
                        'kode_billing_layanan' => $billingLayanan->kode_billing_layanan,
                        'status_bill_lay' => '15',
                        'note_billing_lay' => "Pembayaran otomatis diverifikasi via Midtrans ({$merchantName} - Rp " . number_format((float)$grossAmount, 0, ',', '.') . ")",
                        'date_create' => now()->toDateTimeString(),
                        'user_create' => 'MIDTRANS_WEBHOOK',
                        'hide' => '0',
                    ]);
                }
            }

            // 5. Cek pada trx_billing_registrasi jika belum ditemukan di billing layanan
            if (!$billingLayanan && Schema::hasTable('trx_billing_registrasi')) {
                $billingRegis = DB::table('trx_billing_registrasi')
                    ->whereIn('kode_billing_registrasi', $possibleCodes)
                    ->first();

                if ($billingRegis) {
                    $invoiceMatched = true;

                    // Idempotency: Jika billing registrasi sudah lunas
                    if ((string)$billingRegis->status_bill_reg === '14') {
                        return response()->json([
                            'status' => 'success',
                            'message' => 'Registration billing already paid (idempotent).',
                        ]);
                    }

                    // Validasi Nominal Registrasi
                    $expectedRegAmount = (float) ($billingRegis->total_reg ?? 0);
                    if ($expectedRegAmount > 0 && abs($expectedRegAmount - $paidAmountFloat) >= 1.0) {
                        Log::warning("Midtrans Webhook Rejected: Registration amount mismatch for {$billingRegis->kode_billing_registrasi}. Expected: {$expectedRegAmount}, Received: {$paidAmountFloat}");
                        return response()->json([
                            'status' => 'error',
                            'message' => 'Gross amount does not match registration invoice total',
                        ], 422);
                    }

                    $nomorInternet = $billingRegis->nomor_internet;

                    DB::table('trx_billing_registrasi')
                        ->where('kode_billing_registrasi', $billingRegis->kode_billing_registrasi)
                        ->update([
                            'status_bill_reg' => '14', // Paid
                            'payment_paid' => $settlementTime,
                            'amount_paid' => (string)$grossAmount,
                            'merchant_type' => $merchantName,
                            'payment_type' => '1',
                            'date_update' => now()->toDateTimeString(),
                            'user_update' => 'MIDTRANS_WEBHOOK',
                        ]);

                    if (Schema::hasTable('trx_billing_registrasi_log')) {
                        DB::table('trx_billing_registrasi_log')->insert([
                            'kode_billing_regis_log' => 'LOG-' . uniqid(),
                            'kode_billing_registrasi' => $billingRegis->kode_billing_registrasi,
                            'status_bill_reg' => '14',
                            'note_billing_reg' => "Pembayaran Registrasi otomatis diverifikasi via Midtrans ({$merchantName} - Rp " . number_format((float)$grossAmount, 0, ',', '.') . ")",
                            'date_create' => now()->toDateTimeString(),
                            'user_create' => 'MIDTRANS_WEBHOOK',
                            'hide' => '0',
                        ]);
                    }
                }
            }

            // Jika invoice tidak ditemukan di sistem
            if (!$invoiceMatched) {
                Log::warning("Midtrans Webhook Rejected: No invoice record matched for Order ID {$orderId}");
                return response()->json([
                    'status' => 'error',
                    'message' => 'Invoice not found in system',
                ], 404);
            }

            // 6. EKSEKUSI AUTO UNSUSPEND & PRORATE BULAN BERJALAN JIKA TUNGGAKAN LUNAS
            if ($nomorInternet) {
                $this->handleAutoUnsuspendAndProrate($nomorInternet, 'MIDTRANS_WEBHOOK', $orderId, $merchantName);
            }

            return response()->json([
                'status' => 'success',
                'message' => 'Payment confirmed and fully-paid check evaluated.',
            ]);
        }

        return response()->json([
            'status' => 'ignored',
            'message' => 'Transaction status not settlement/capture.',
        ]);
    }

    /**
     * Auto Unsuspend & Penyesuaian Prorate Tagihan Bulan Berjalan.
     * Jika pelanggan suspend membayar tagihan bulan sebelumnya (misal September):
     * 1. Otomatis Unsuspend (Buka Isolir) ke MikroTik & database jika seluruh tunggakan bulan lalu telah lunas.
     * 2. Tagihan bulan berjalan (Oktober) otomatis disesuaikan nilainya menjadi prorate (hanya bayar hari aktif).
     * 3. Tagihan bulan berikutnya (November) tetap terbit normal penuh saat digenerate.
     */
    public function handleAutoUnsuspendAndProrate(string $nomorInternet, string $userUpdate, string $kodeBilling, string $bank = ''): string
    {
        if (empty($nomorInternet)) {
            return '';
        }

        // 1. Ambil data pelanggan dari trx_batchjob_register
        $customerReg = null;
        if (Schema::hasTable('trx_batchjob_register')) {
            $customerReg = DB::table('trx_batchjob_register')
                ->where('nomor_internet', $nomorInternet)
                ->first();
        }

        // Ambil data suspend aktif di trx_suspend (jika ada)
        $activeSuspend = null;
        if (Schema::hasTable('trx_suspend')) {
            $activeSuspend = DB::table('trx_suspend')
                ->where('nomor_internet', $nomorInternet)
                ->whereIn('status_suspend', ['11', '12', '18'])
                ->orderBy('date_create', 'desc')
                ->first();
        }

        // 2. Evaluasi status pelanggan:
        // Dianggap SUSPEND jika:
        // - Ada data di trx_suspend (status 11, 12, atau 18), ATAU
        // - status_reg di trx_batchjob_register adalah status suspend (21, 21.1, 22).
        // (Catatan: is_suspend adalah counter berapa kali pernah disuspend, bukan status aktif/tidaknya)
        $isSuspended = false;
        if ($activeSuspend) {
            $isSuspended = true;
        }
        if ($customerReg) {
            $regStatus = (string)($customerReg->status_reg ?? '');
            if (in_array($regStatus, ['21', '21.1', '22'])) {
                $isSuspended = true;
            }
        }

        // Jika pelanggan sebelumnya memang aktif normal dan tidak ada catatan suspend sama sekali:
        if (!$isSuspended) {
            return '';
        }

        $now = Carbon::now('Asia/Jakarta');

        // 3. Langsung eksekusi Auto Unsuspend ke MikroTik & Database tanpa terblokir tagihan bulan lama
        $unsuspendRes = null;
        try {
            $provisioning = app(CustomerProvisioningService::class);
            $unsuspendRes = $provisioning->activateCustomer(
                $nomorInternet,
                $userUpdate,
                "Auto Unsuspend: Pembayaran tunggakan telah lunas ({$kodeBilling} - {$bank})"
            );
        } catch (\Throwable $e) {
            Log::warning("Gagal auto unsuspend payment {$nomorInternet}: " . $e->getMessage());
            return " (Gagal memproses aktivasi router: {$e->getMessage()})";
        }

        if (!($unsuspendRes['success'] ?? false)) {
            return " namun gagal aktivasi otomatis di router: " . ($unsuspendRes['summary'] ?? '');
        }

        // Update status di trx_suspend menjadi 13 (Selesai Unsuspend)
        if (Schema::hasTable('trx_suspend')) {
            DB::table('trx_suspend')
                ->where('nomor_internet', $nomorInternet)
                ->whereIn('status_suspend', ['11', '12', '18'])
                ->update([
                    'status_suspend' => '13',
                    'suspend_end' => $now->format('Y-m-d'),
                    'desc_suspend_cancel' => "Otomatis dibuka isolir: Pembayaran tunggakan telah lunas ({$kodeBilling})",
                    'date_update' => $now->toDateTimeString(),
                    'user_update' => mb_substr($userUpdate, 0, 20),
                ]);
        }

        // Update status di trx_batchjob_register menjadi 20 (Aktif Online)
        if (Schema::hasTable('trx_batchjob_register')) {
            DB::table('trx_batchjob_register')
                ->where('nomor_internet', $nomorInternet)
                ->update([
                    'status_reg' => '20',
                    'prorate' => '0',
                    'date_update' => $now->toDateTimeString(),
                    'user_update' => mb_substr($userUpdate, 0, 20),
                ]);
        }

        // 4. Perhitungan Prorate Otomatis untuk Tagihan Bulan Berjalan
        $prorateInfo = '';
        $autoGenInfo = '';
        $currentMonthStr = $now->format('m');
        $currentYearStr = $now->format('Y');

        if (Schema::hasTable('trx_billing_layanan')) {
            $currInv = DB::table('trx_billing_layanan')
                ->where('nomor_internet', $nomorInternet)
                ->where('bulan_tagihan', $currentMonthStr)
                ->where('tahun_tagihan', $currentYearStr)
                ->where('hide', '!=', '1')
                ->first();

            // Jika invoice bulan berjalan belum ada (misal terlewat saat auto-generate karena masih suspend),
            // langsung buatkan invoice bulan berjalan otomatis saat unsuspend berhasil.
            $autoGenInfo = '';
            if (!$currInv) {
                $custData = Schema::hasTable('view_batchjob')
                    ? DB::table('view_batchjob')->where('nomor_internet', $nomorInternet)->first()
                    : DB::table('trx_batchjob_register as reg')
                        ->leftJoin('m_bandwith as b', 'reg.kode_bandwith', '=', 'b.kode_bandwith')
                        ->leftJoin('m_bandwith_kategori as bk', 'b.kode_kategori_bandwith', '=', 'bk.kode_kategori_bandwith')
                        ->where('reg.nomor_internet', $nomorInternet)
                        ->select('reg.*', 'b.nominal_bandwith', 'b.harga_bandwith', 'bk.kode_kategori_bandwith', 'bk.alias_nama_kategori', 'bk.nama_kategori_bandwith')
                        ->first();

                if ($custData) {
                    $kodeKat = strtoupper(trim($custData->kode_kategori_bandwith ?? ''));
                    $aliasKat = strtoupper(trim($custData->alias_nama_kategori ?? ''));
                    $namaKat = strtoupper(trim($custData->nama_kategori_bandwith ?? ''));
                    $isBf = ($kodeKat === 'BF' || $aliasKat === 'BF' || str_contains($namaKat, 'BROADBAND FREE'));

                    if (!$isBf) {
                        $newKodeBilling = "INV/{$nomorInternet}/{$currentMonthStr}/{$currentYearStr}";
                        if (!DB::table('trx_billing_layanan')->where('kode_billing_layanan', $newKodeBilling)->exists()) {
                            $hargaBw = (float)($custData->harga_bandwith ?? $custData->nominal_bandwith ?? 0);
                            $pot = (float)($custData->potongan ?? 0);
                            $totalLay = max(0, $hargaBw - $pot);
                            $nowStr = $now->toDateTimeString();
                            $periodeStr = $now->format('M Y');

                            DB::table('trx_billing_layanan')->insert([
                                'kode_billing_layanan' => $newKodeBilling,
                                'nomor_internet' => $nomorInternet,
                                'kode_bandwith' => $custData->kode_bandwith ?? null,
                                'nominal_bandwith' => $custData->nominal_bandwith ?? '0',
                                'bulan_tagihan' => $currentMonthStr,
                                'tahun_tagihan' => $currentYearStr,
                                'periode_tagihan' => $periodeStr,
                                'potongan' => (string)$pot,
                                'desc_potongan' => $custData->potongan_note ?? '-',
                                'ppn' => $custData->ppn_nom ?? '0.11',
                                'tax' => $custData->ppn ?? '2',
                                'voucher' => '-',
                                'total_layanan' => (string)$totalLay,
                                'notif_mail' => '0',
                                'notif_wa' => '0',
                                'status_bill_lay' => '13',
                                'denda' => null,
                                'invoice_file' => null,
                                'payment_type' => '1',
                                'payment_post' => '-',
                                'payment_publish' => $nowStr,
                                'date_create' => $nowStr,
                                'user_create' => mb_substr($userUpdate, 0, 20),
                                'date_update' => $nowStr,
                                'user_update' => mb_substr($userUpdate, 0, 20),
                                'hide' => '0',
                                'islock' => null,
                            ]);

                            if (Schema::hasTable('trx_billing_layanan_detail')) {
                                DB::table('trx_billing_layanan_detail')->insertOrIgnore([
                                    'kode_billing_lay_detail' => "D-{$nomorInternet}-{$currentMonthStr}/{$currentYearStr}-T11",
                                    'kode_billing_layanan' => $newKodeBilling,
                                    'kode_item' => 'T11',
                                    'komponen' => 'LAYANAN ' . ($custData->nama_kategori_bandwith ?? 'INTERNET') . ' ' . ($custData->nominal_bandwith ?? '') . ' Mbps',
                                    'qty' => 1,
                                    'biaya' => (string)$hargaBw,
                                    'date_create' => $nowStr,
                                    'user_create' => mb_substr($userUpdate, 0, 20),
                                    'hide' => null,
                                ]);
                            }

                            if (Schema::hasTable('trx_batchjob_register')) {
                                DB::table('trx_batchjob_register')
                                    ->where('nomor_internet', $nomorInternet)
                                    ->update([
                                        'last_month_billing' => $currentMonthStr,
                                        'last_year_billing' => $currentYearStr,
                                    ]);
                            }

                            $currInv = DB::table('trx_billing_layanan')->where('kode_billing_layanan', $newKodeBilling)->first();
                            $autoGenInfo = " & Invoice {$periodeStr} ({$newKodeBilling}) otomatis diterbitkan";
                        }
                    }
                }
            }

            if ($currInv && (string)$currInv->status_bill_lay !== '15') {
                $totalDays = (int)$now->daysInMonth;
                $currentDay = (int)$now->format('d');

                if ($currentDay > 1) {
                    $activeDays = max(1, $totalDays - $currentDay + 1);

                    // Ambil tarif normal bulanan paket
                    $normalPrice = (float)($currInv->total_layanan ?? 0) + (float)($currInv->potongan ?? 0);
                    if ($normalPrice <= 0) {
                        $custTable = Schema::hasTable('view_batchjob') ? 'view_batchjob' : 'trx_batchjob_register';
                        $custObj = DB::table($custTable)->where('nomor_internet', $nomorInternet)->first();
                        $normalPrice = (float)($custObj->harga_bandwith ?? 0);
                    }

                    if ($normalPrice > 0 && $activeDays < $totalDays) {
                        $prorateAmount = round(($activeDays / $totalDays) * $normalPrice);
                        $prorateDiscount = max(0, $normalPrice - $prorateAmount);

                        DB::table('trx_billing_layanan')
                            ->where('kode_billing_layanan', $currInv->kode_billing_layanan)
                            ->update([
                                'potongan' => (string)$prorateDiscount,
                                'desc_potongan' => "Prorate Suspend: Aktif tgl {$currentDay}-{$totalDays} ({$activeDays}/{$totalDays} hari)",
                                'total_layanan' => (string)$prorateAmount,
                                'date_update' => $now->toDateTimeString(),
                                'user_update' => $userUpdate,
                            ]);

                        if (Schema::hasTable('trx_billing_layanan_log')) {
                            DB::table('trx_billing_layanan_log')->insert([
                                'kode_billing_lay_log' => 'LOG-' . uniqid(),
                                'kode_billing_layanan' => $currInv->kode_billing_layanan,
                                'status_bill_lay' => $currInv->status_bill_lay,
                                'note_billing_lay' => "Penyesuaian Prorate otomatis: Tagihan {$currInv->kode_billing_layanan} disesuaikan menjadi Rp " . number_format($prorateAmount, 0, ',', '.') . " (aktif {$activeDays}/{$totalDays} hari setelah unsuspend tgl {$currentDay})",
                                'date_create' => $now->toDateTimeString(),
                                'user_create' => $userUpdate,
                                'hide' => '0',
                            ]);
                        }

                        $prorateInfo = " serta Tagihan Bulan Berjalan ({$currInv->kode_billing_layanan}) otomatis disesuaikan menjadi Prorate Rp " . number_format($prorateAmount, 0, ',', '.') . " ({$activeDays}/{$totalDays} hari aktif).";
                    }
                }
            }
        }

        return " serta Layanan Internet otomatis dibuka isolirnya (Unsuspend) dan PPPoE diaktifkan kembali.{$autoGenInfo}{$prorateInfo}";
    }

    /**
     * Helper: Cek apakah seluruh tagihan pelanggan sudah lunas bersih (tidak ada tunggakan / tagihan tersisa)
     * Hanya jika tagihan terbaru sudah lunas dan tidak ada lagi tagihan tertunggak, maka auto-unsuspend diizinkan.
     */
    private function isCustomerFullyPaid(string $nomorInternet): bool
    {
        if (empty($nomorInternet)) {
            return false;
        }

        // 1. Cek apakah masih ada tagihan bulanan (trx_billing_layanan) yang belum lunas (status_bill_lay != '15')
        if (Schema::hasTable('trx_billing_layanan')) {
            $unpaidMonthly = DB::table('trx_billing_layanan')
                ->where('nomor_internet', $nomorInternet)
                ->where('hide', '!=', '1')
                ->whereNotIn('status_bill_lay', ['15', '2'])
                ->exists();

            if ($unpaidMonthly) {
                return false; // Masih ada tagihan bulanan lain yang belum lunas
            }
        }

        // 2. Cek apakah masih ada tagihan registrasi (trx_billing_registrasi) yang belum lunas (status_bill_reg != '14')
        if (Schema::hasTable('trx_billing_registrasi')) {
            $unpaidRegis = DB::table('trx_billing_registrasi')
                ->where('nomor_internet', $nomorInternet)
                ->where('hide', '!=', '1')
                ->whereNotIn('status_bill_reg', ['14', '2'])
                ->exists();

            if ($unpaidRegis) {
                return false; // Masih ada tagihan registrasi yang belum lunas
            }
        }

        return true; // Bersih, seluruh tagihan sampai yang terbaru telah lunas
    }

    /**
     * Upload / Ganti Bukti Transfer untuk Invoice
     */
    public function uploadProofFile(Request $request)
    {
        $request->validate([
            'kode_billing' => 'required',
            'foto_bukti' => 'required|file|mimes:jpg,jpeg,png,webp,pdf|max:10240',
        ]);

        $rawKode = (string) $request->input('kode_billing');
        $decodedKode = urldecode($rawKode);
        $userUpdate = Auth::user()->name ?? 'Finance Admin';
        $nomorInternet = (string) $request->input('nomor_internet', '');

        try {
            $file = $request->file('foto_bukti');
            if ($file && $file->isValid()) {
                $rawExt = strtolower($file->getClientOriginalExtension() ?: 'jpg');
                $ext = in_array($rawExt, ['jpg', 'jpeg', 'png', 'webp', 'pdf']) ? $rawExt : 'jpg';
                $filename = 'proof_' . preg_replace('/[^a-zA-Z0-9]/', '_', $decodedKode) . '_' . time() . '.' . $ext;
                $uploadPath = public_path('uploads/bukti_transfer');
                if (!file_exists($uploadPath)) {
                    \Illuminate\Support\Facades\File::ensureDirectoryExists($uploadPath, 0775, true);
                }
                $file->move($uploadPath, $filename);
                $proofUrl = asset('uploads/bukti_transfer/' . $filename);

                if (Schema::hasTable('payment_confirmations')) {
                    $existPc = DB::table('payment_confirmations')
                        ->where('kode_billing_layanan', $decodedKode)
                        ->orWhere('kode_billing_layanan', str_replace('/', '-', $decodedKode))
                        ->orWhere('kode_billing_layanan', str_replace('-', '/', $decodedKode))
                        ->first();

                    if ($existPc) {
                        DB::table('payment_confirmations')
                            ->where('id', $existPc->id)
                            ->update([
                                'proof_file' => $proofUrl,
                                'status' => 'approved',
                                'verified_at' => Carbon::now()->toDateTimeString(),
                                'admin_notes' => "Bukti transfer diupload/diperbarui oleh {$userUpdate}",
                                'updated_at' => Carbon::now()->toDateTimeString(),
                            ]);
                    } else {
                        DB::table('payment_confirmations')->insert([
                            'kode_billing_layanan' => $decodedKode,
                            'customer_id' => $nomorInternet ?: $decodedKode,
                            'customer_name' => (string) $request->input('nama_pelanggan', ''),
                            'proof_file' => $proofUrl,
                            'status' => 'approved',
                            'verified_at' => Carbon::now()->toDateTimeString(),
                            'notes' => (string) $request->input('notes', 'Upload bukti transfer manual oleh admin'),
                            'admin_notes' => "Diupload oleh {$userUpdate}",
                            'created_at' => Carbon::now()->toDateTimeString(),
                            'updated_at' => Carbon::now()->toDateTimeString(),
                        ]);
                    }
                }

                return response()->json([
                    'success' => true,
                    'message' => 'Bukti transfer berhasil diupload.',
                    'proof_url' => asset('uploads/bukti_transfer/' . $filename),
                ]);
            }

            return response()->json(['success' => false, 'message' => 'File tidak valid.'], 400);
        } catch (\Throwable $e) {
            return response()->json(['success' => false, 'message' => 'Gagal mengupload bukti: ' . $e->getMessage()], 500);
        }
    }

    private function applyWilayahFilter($query, string $wilayah): void
    {
        $wilayah = trim($wilayah);
        if ($wilayah === '') {
            return;
        }

        $query->where(function ($q) use ($wilayah) {
            if (stripos($wilayah, 'BARAT') !== false) {
                $q->where('nama_kota_pasang', 'like', '%BANDUNG BARAT%');
            } elseif (stripos($wilayah, 'KOTA') !== false) {
                $q->where('nama_kota_pasang', 'like', '%KOTA%BANDUNG%');
            } elseif (stripos($wilayah, 'KAB') !== false && stripos($wilayah, 'BANDUNG') !== false) {
                $q->where(function ($sub) {
                    $sub->where(function ($w) {
                        $w->where('nama_kota_pasang', 'like', '%KAB%BANDUNG%')
                          ->orWhere('nama_kota_pasang', 'KABUPATEN BANDUNG')
                          ->orWhere('nama_kota_pasang', 'KAB. BANDUNG')
                          ->orWhere('nama_kota_pasang', 'KAB.BANDUNG');
                    })
                    ->where('nama_kota_pasang', 'not like', '%BARAT%')
                    ->where('nama_kota_pasang', 'not like', '%KOTA%');
                });
            } else {
                $q->where('nama_kota_pasang', $wilayah)
                  ->orWhere('nama_kota_pasang', 'like', '%' . $wilayah . '%');
            }
        });
    }

    /**
     * Halaman Notifikasi Pembayaran & Approval (Khusus Finance)
     */
    public function notifikasiIndex(Request $request): View
    {
        $tab = $request->input('tab', 'all'); // 'all', 'pending', 'approved'
        $search = trim((string) $request->input('search', ''));
        $perPage = (int) $request->input('per_page', 15);
        if (!in_array($perPage, [10, 15, 25, 50, 100])) {
            $perPage = 15;
        }

        // Master Dropdown Data Bulan & Tahun
        $bulanList = [
            '01' => 'Januari',
            '02' => 'Februari',
            '03' => 'Maret',
            '04' => 'April',
            '05' => 'Mei',
            '06' => 'Juni',
            '07' => 'Juli',
            '08' => 'Agustus',
            '09' => 'September',
            '10' => 'Oktober',
            '11' => 'November',
            '12' => 'Desember',
        ];

        $currentYear = (int) date('Y');
        $tahunList = [
            (string) ($currentYear + 1),
            (string) $currentYear,
            (string) ($currentYear - 1),
            (string) ($currentYear - 2),
            (string) ($currentYear - 3)
        ];

        // Filter Parameter: Tanggal Spesifik (misal hari ini), Bulan, Tahun, dan Saluran Bayar
        $selectedTanggal = (string) $request->input('tanggal', '');
        if ($selectedTanggal === 'today') {
            $selectedTanggal = Carbon::today('Asia/Jakarta')->format('Y-m-d');
        } elseif (!empty($selectedTanggal) && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $selectedTanggal)) {
            $selectedTanggal = '';
        }

        if ($selectedTanggal !== '') {
            $dtParsed = Carbon::parse($selectedTanggal, 'Asia/Jakarta');
            $selectedBulan = (string) $dtParsed->format('m');
            $selectedTahun = (string) $dtParsed->format('Y');
        } else {
            $selectedBulan = $request->has('bulan') ? (string) $request->input('bulan', '') : (string) date('m');
            $selectedTahun = $request->has('tahun') ? (string) $request->input('tahun', '') : (string) date('Y');
        }
        $selectedMetode = (string) $request->input('metode', ''); // '', 'portal', 'cash', 'manual_finance'

        // 1. Ambil Payment Confirmations dari local database DAN cross-db ptmsn.payment_confirmations
        $confirmations = collect();
        $seenConfKeys = [];
        $pendingKodeBillings = [];

        // A. Dari tabel payment_confirmations database aktif
        if (Schema::hasTable('payment_confirmations')) {
            try {
                $qConf = DB::table('payment_confirmations');
                if ($tab === 'pending') {
                    $qConf->where('status', '!=', 'approved')->where('status', '!=', 'rejected');
                } elseif ($tab === 'approved') {
                    $qConf->where('status', 'approved');
                }

                if ($selectedTanggal !== '') {
                    $qConf->whereDate('created_at', $selectedTanggal);
                } else {
                    if ($selectedBulan !== '') {
                        $bPad = str_pad($selectedBulan, 2, '0', STR_PAD_LEFT);
                        $bInt = (int) $selectedBulan;
                        $qConf->where(function ($q) use ($bPad, $bInt) {
                            $q->whereMonth('created_at', $bInt)
                              ->orWhere('kode_billing_layanan', 'like', "%/{$bPad}/%")
                              ->orWhere('kode_billing_layanan', 'like', "%-{$bPad}-%");
                        });
                    }
                    if ($selectedTahun !== '') {
                        $qConf->where(function ($q) use ($selectedTahun) {
                            $q->whereYear('created_at', $selectedTahun)
                              ->orWhere('kode_billing_layanan', 'like', "%/{$selectedTahun}%")
                              ->orWhere('kode_billing_layanan', 'like', "%-{$selectedTahun}%");
                        });
                    }
                }

                if ($search !== '') {
                    $qConf->where(function ($q) use ($search) {
                        $q->where('kode_billing_layanan', 'like', "%{$search}%")
                          ->orWhere('customer_id', 'like', "%{$search}%")
                          ->orWhere('customer_name', 'like', "%{$search}%");
                    });
                }
                $localConfs = $qConf->orderByDesc('id')->limit(300)->get();
                foreach ($localConfs as $lc) {
                    $k = $lc->kode_billing_layanan ?? '';
                    $key = 'loc_' . ($lc->id ?? '') . '_' . $k;
                    if (!isset($seenConfKeys[$key])) {
                        $seenConfKeys[$key] = true;
                        $confirmations->push($lc);
                    }
                    if (($lc->status ?? '') !== 'approved' && ($lc->status ?? '') !== 'rejected' && !empty($k)) {
                        $pendingKodeBillings[] = $k;
                        $pendingKodeBillings[] = str_replace('/', '-', $k);
                        $pendingKodeBillings[] = str_replace('-', '/', $k);
                    }
                }
            } catch (\Throwable $e) {
                Log::info('Local payment_confirmations notice: ' . $e->getMessage());
            }
        }

        // B. Fallback cross-database ke ptmsn.payment_confirmations (seperti di bayar_transfer.php & billingLayanan)
        try {
            $wherePtmsn = "WHERE 1=1";
            if ($tab === 'pending') {
                $wherePtmsn .= " AND status != 'approved' AND status != 'rejected'";
            } elseif ($tab === 'approved') {
                $wherePtmsn .= " AND status = 'approved'";
            }

            if ($selectedTanggal !== '') {
                $wherePtmsn .= " AND DATE(created_at) = '{$selectedTanggal}'";
            } else {
                if ($selectedBulan !== '') {
                    $bPad = str_pad($selectedBulan, 2, '0', STR_PAD_LEFT);
                    $bInt = (int) $selectedBulan;
                    $wherePtmsn .= " AND (MONTH(created_at) = {$bInt} OR kode_billing_layanan LIKE '%/{$bPad}/%' OR kode_billing_layanan LIKE '%-{$bPad}-%')";
                }
                if ($selectedTahun !== '') {
                    $sThn = (int) $selectedTahun;
                    $wherePtmsn .= " AND (YEAR(created_at) = {$sThn} OR kode_billing_layanan LIKE '%/{$sThn}%' OR kode_billing_layanan LIKE '%-{$sThn}%')";
                }
            }

            if ($search !== '') {
                $escapedSearch = addslashes($search);
                $wherePtmsn .= " AND (kode_billing_layanan LIKE '%{$escapedSearch}%' OR customer_id LIKE '%{$escapedSearch}%' OR customer_name LIKE '%{$escapedSearch}%')";
            }
            $ptmsnConfs = DB::select("SELECT * FROM ptmsn.payment_confirmations {$wherePtmsn} ORDER BY id DESC LIMIT 200");
            foreach ($ptmsnConfs as $pc) {
                $pc->is_ptmsn_source = true;
                $k = $pc->kode_billing_layanan ?? '';
                $key = 'ptmsn_' . ($pc->id ?? '') . '_' . $k;
                if (!isset($seenConfKeys[$key])) {
                    $seenConfKeys[$key] = true;
                    $confirmations->push($pc);
                }
                if (($pc->status ?? '') !== 'approved' && ($pc->status ?? '') !== 'rejected' && !empty($k)) {
                    $pendingKodeBillings[] = $k;
                    $pendingKodeBillings[] = str_replace('/', '-', $k);
                    $pendingKodeBillings[] = str_replace('-', '/', $k);
                }
            }
        } catch (\Throwable $e) {
            // Abaikan jika database ptmsn tidak dapat diakses
        }

        $pendingKodeBillings = array_values(array_unique(array_filter($pendingKodeBillings)));

        // 2. KPI Counts
        $countedPendingKodes = [];
        if (Schema::hasTable('payment_confirmations')) {
            try {
                $locPending = DB::table('payment_confirmations')
                    ->where('status', '!=', 'approved')
                    ->where('status', '!=', 'rejected')
                    ->get();
                foreach ($locPending as $lp) {
                    $k = $lp->kode_billing_layanan ?? ('loc_' . $lp->id);
                    $countedPendingKodes[$k] = true;
                }
            } catch (\Throwable $e) {}
        }
        try {
            $ptPending = DB::select("SELECT id, kode_billing_layanan FROM ptmsn.payment_confirmations WHERE status != 'approved' AND status != 'rejected'");
            foreach ($ptPending as $pp) {
                $k = $pp->kode_billing_layanan ?? ('ptmsn_' . $pp->id);
                $countedPendingKodes[$k] = true;
            }
        } catch (\Throwable $e) {}

        // Keluarkan invoice yang sudah Lunas (status_bill_lay = '15') di trx_billing_layanan agar tidak terhitung pending
        if (!empty($countedPendingKodes)) {
            $allPendingVariants = [];
            foreach (array_keys($countedPendingKodes) as $pk) {
                $allPendingVariants[] = $pk;
                $allPendingVariants[] = str_replace('/', '-', $pk);
                $allPendingVariants[] = str_replace('-', '/', $pk);
            }
            $paidKodesMap = DB::table('trx_billing_layanan')
                ->where('status_bill_lay', '15')
                ->whereIn('kode_billing_layanan', array_values(array_unique($allPendingVariants)))
                ->pluck('kode_billing_layanan')
                ->map(fn($k) => strtoupper(str_replace('-', '/', trim((string)$k))))
                ->flip()
                ->all();

            foreach (array_keys($countedPendingKodes) as $pk) {
                $normPk = strtoupper(str_replace('-', '/', trim((string)$pk)));
                if (isset($paidKodesMap[$normPk])) {
                    unset($countedPendingKodes[$pk]);
                }
            }
        }

        $kpiPendingCount = count($countedPendingKodes);

        // Tambahkan tagihan status '14' (Menunggu Verifikasi) di trx_billing_layanan yang belum terhitung
        try {
            $stat14Count = DB::table('trx_billing_layanan')
                ->where('status_bill_lay', '14')
                ->when(!empty($countedPendingKodes), function ($q) use ($countedPendingKodes) {
                    $q->whereNotIn('kode_billing_layanan', array_keys($countedPendingKodes));
                })
                ->count();
            $kpiPendingCount += $stat14Count;
        } catch (\Throwable $e) {}

        $kpiTodayCount = DB::table('trx_billing_layanan')
            ->where('status_bill_lay', '15')
            ->whereDate(DB::raw('COALESCE(payment_paid, date_update)'), Carbon::today())
            ->count();

        // Hitung total lunas bulan yang dipilih (atau bulan berjalan)
        $kpiFilterYear = $selectedTahun !== '' ? (int)$selectedTahun : Carbon::now()->year;
        $kpiFilterMonth = $selectedBulan !== '' ? (int)$selectedBulan : Carbon::now()->month;

        $kpiMonthPaidAmount = (float) DB::table('trx_billing_layanan')
            ->where('status_bill_lay', '15')
            ->whereYear(DB::raw('COALESCE(payment_paid, date_update)'), $kpiFilterYear)
            ->whereMonth(DB::raw('COALESCE(payment_paid, date_update)'), $kpiFilterMonth)
            ->sum(DB::raw('CAST(COALESCE(amount_paid, total_layanan, 0) AS DECIMAL(15,2))'));

        // 3. Query Invoices from trx_billing_layanan
        $tableCustomer = Schema::hasTable('view_batchjob') ? 'view_batchjob' : 'trx_batchjob_register';
        $qBill = DB::table('trx_billing_layanan')
            ->leftJoin($tableCustomer, 'trx_billing_layanan.nomor_internet', '=', "{$tableCustomer}.nomor_internet");

        // Abaikan user BROADBAND FREE agar tabel bersih
        if (Schema::hasColumn($tableCustomer, 'nama_kategori_bandwith')) {
            $qBill->where(function ($q) use ($tableCustomer) {
                $q->whereNull("{$tableCustomer}.nama_kategori_bandwith")
                  ->orWhere("{$tableCustomer}.nama_kategori_bandwith", 'NOT LIKE', '%BROADBAND FREE%');
            });
        }

        if ($tab === 'pending') {
            $qBill->where(function ($q) use ($pendingKodeBillings) {
                $q->where('trx_billing_layanan.status_bill_lay', '14');
                if (!empty($pendingKodeBillings)) {
                    $q->orWhere(function ($sub) use ($pendingKodeBillings) {
                        $sub->whereIn('trx_billing_layanan.kode_billing_layanan', $pendingKodeBillings)
                            ->where('trx_billing_layanan.status_bill_lay', '!=', '15');
                    });
                }
            });
        } elseif ($tab === 'approved') {
            $qBill->where('trx_billing_layanan.status_bill_lay', '15');
        } else {
            $qBill->where(function ($q) use ($pendingKodeBillings) {
                $q->whereIn('trx_billing_layanan.status_bill_lay', ['14', '15']);
                if (!empty($pendingKodeBillings)) {
                    $q->orWhere(function ($sub) use ($pendingKodeBillings) {
                        $sub->whereIn('trx_billing_layanan.kode_billing_layanan', $pendingKodeBillings)
                            ->where('trx_billing_layanan.status_bill_lay', '!=', '15');
                    });
                }
            });
        }

        // Filter Bulan & Tahun pada query billing (atau filter Tanggal jika dipilih)
        if ($selectedTanggal !== '') {
            $qBill->where(function ($q) use ($selectedTanggal, $pendingKodeBillings) {
                $q->whereDate(DB::raw('COALESCE(trx_billing_layanan.payment_paid, trx_billing_layanan.date_update, trx_billing_layanan.date_create)'), $selectedTanggal);
                if (!empty($pendingKodeBillings)) {
                    $q->orWhereIn('trx_billing_layanan.kode_billing_layanan', $pendingKodeBillings);
                }
                $q->orWhere('trx_billing_layanan.status_bill_lay', '14');
            });
        } else {
            if ($selectedBulan !== '') {
                $bPad = str_pad($selectedBulan, 2, '0', STR_PAD_LEFT);
                $bInt = (int) $selectedBulan;
                $qBill->where(function ($q) use ($bPad, $bInt, $pendingKodeBillings) {
                    $q->where(function ($sub) use ($bPad, $bInt) {
                        $sub->whereMonth(DB::raw('COALESCE(trx_billing_layanan.payment_paid, trx_billing_layanan.date_update)'), $bInt)
                            ->orWhere('trx_billing_layanan.bulan_tagihan', $bPad)
                            ->orWhere('trx_billing_layanan.bulan_tagihan', (string)$bInt);
                    });
                    // Invoice menunggu approval jangan sampai tersembunyi
                    if (!empty($pendingKodeBillings)) {
                        $q->orWhereIn('trx_billing_layanan.kode_billing_layanan', $pendingKodeBillings);
                    }
                    $q->orWhere('trx_billing_layanan.status_bill_lay', '14');
                });
            }

            if ($selectedTahun !== '') {
                $qBill->where(function ($q) use ($selectedTahun, $pendingKodeBillings) {
                    $q->where(function ($sub) use ($selectedTahun) {
                        $sub->whereYear(DB::raw('COALESCE(trx_billing_layanan.payment_paid, trx_billing_layanan.date_update, trx_billing_layanan.date_create)'), $selectedTahun)
                            ->orWhere('trx_billing_layanan.tahun_tagihan', $selectedTahun);
                    });
                    if (!empty($pendingKodeBillings)) {
                        $q->orWhereIn('trx_billing_layanan.kode_billing_layanan', $pendingKodeBillings);
                    }
                    $q->orWhere('trx_billing_layanan.status_bill_lay', '14');
                });
            }
        }

        if ($search !== '') {
            $qBill->where(function ($q) use ($search, $tableCustomer) {
                $q->where('trx_billing_layanan.kode_billing_layanan', 'like', "%{$search}%")
                  ->orWhere('trx_billing_layanan.nomor_internet', 'like', "%{$search}%")
                  ->orWhere("{$tableCustomer}.nama_pelanggan", 'like', "%{$search}%");
            });
        }

        $billingRows = $qBill->select([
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
            'trx_billing_layanan.bulan_tagihan',
            'trx_billing_layanan.tahun_tagihan',
            "{$tableCustomer}.nama_pelanggan",
        ])
        ->orderByRaw("CASE WHEN trx_billing_layanan.status_bill_lay != '15' THEN 0 ELSE 1 END")
        ->orderByDesc(DB::raw('COALESCE(trx_billing_layanan.payment_paid, trx_billing_layanan.date_update, trx_billing_layanan.date_create)'))
        ->limit(500)
        ->get();

        // 4. Transform & Gabungkan Data Notifikasi
        $items = collect();
        $seenKodes = [];
        $nowJkt = Carbon::now('Asia/Jakarta');

        // Mapping konfirmasi berdasarkan kode billing untuk lookup instan
        $confirmationsByKode = collect();
        foreach ($confirmations as $c) {
            $k = $c->kode_billing_layanan ?? '';
            if (!empty($k)) {
                if (!$confirmationsByKode->has($k)) $confirmationsByKode->put($k, $c);
                $kDash = str_replace('/', '-', $k);
                if (!$confirmationsByKode->has($kDash)) $confirmationsByKode->put($kDash, $c);
                $kSlash = str_replace('-', '/', $k);
                if (!$confirmationsByKode->has($kSlash)) $confirmationsByKode->put($kSlash, $c);
            }
        }

        // Kumpulkan nomor internet yang memerlukan lookup nama pelanggan asli
        $missingCustNos = [];
        foreach ($confirmations as $c) {
            $cName = trim((string)($c->customer_name ?? ''));
            if (empty($cName) || strcasecmp($cName, 'Pelanggan') === 0 || $cName === '-') {
                if (!empty($c->customer_id) && $c->customer_id !== '-') {
                    $missingCustNos[] = $c->customer_id;
                }
            }
        }
        $custNameMap = [];
        if (!empty($missingCustNos)) {
            $custNameMap = DB::table($tableCustomer)
                ->whereIn('nomor_internet', array_unique($missingCustNos))
                ->pluck('nama_pelanggan', 'nomor_internet')
                ->toArray();
        }

        // Helper normalisasi format kode billing (menghilangkan perbedaan slash dan dash)
        $normalizeKode = function($k) {
            return strtolower(trim(str_replace(['/', '-'], '_', (string)$k)));
        };

        // Normalisasi dan Penggabungan (Deduplikasi) Konfirmasi per Invoice:
        // Jika ada lebih dari satu entri konfirmasi untuk tagihan yang sama (misal dari local DB dan cross-db ptmsn,
        // atau pelanggan submit ulang), gabungkan menjadi 1 entri terbaik agar foto bukti transfer, catatan pelanggan,
        // dan status approval tidak hilang dan tidak pernah muncul baris ganda di tabel.
        $mergedConfirmations = collect();
        $groupedByKode = [];

        foreach ($confirmations as $c) {
            $rawK = trim((string)($c->kode_billing_layanan ?? ''));
            if ($rawK === '') {
                $mergedConfirmations->push($c);
                continue;
            }
            $normKey = $normalizeKode($rawK);
            if (!isset($groupedByKode[$normKey])) {
                $groupedByKode[$normKey] = [];
            }
            $groupedByKode[$normKey][] = $c;
        }

        foreach ($groupedByKode as $normKey => $confGroup) {
            if (count($confGroup) === 1) {
                $mergedConfirmations->push($confGroup[0]);
                continue;
            }

            // Pilih kandidat terbaik yang memiliki foto bukti transfer (proof_file) asli
            $bestConf = null;
            foreach ($confGroup as $candidate) {
                $pf = ($candidate->proof_file ?? null) ?: (($candidate->bukti_transfer ?? null) ?: ($candidate->file ?? null));
                if (!empty($pf)) {
                    $bestConf = clone $candidate;
                    break;
                }
            }
            if (!$bestConf) {
                $bestConf = clone $confGroup[0];
            }

            // Gabungkan atribut dari seluruh kandidat
            foreach ($confGroup as $other) {
                // Pertahankan proof file asli jika kandidat terpilih belum ada
                $pfOther = ($other->proof_file ?? null) ?: (($other->bukti_transfer ?? null) ?: ($other->file ?? null));
                if (empty($bestConf->proof_file) && !empty($pfOther)) {
                    $bestConf->proof_file = $pfOther;
                }

                // Pertahankan bank & nomor rekening yang lebih detail
                $bOther = ($other->destination_bank ?? null) ?: (($other->bank ?? null) ?: ($other->bank_name ?? null));
                if (!empty($bOther) && (empty($bestConf->destination_bank) || strlen((string)$bOther) > strlen((string)$bestConf->destination_bank))) {
                    $bestConf->destination_bank = $bOther;
                }

                // Pertahankan catatan asli pelanggan (bukan catatan generic sistem "Terverifikasi")
                $notesOther = (string)($other->notes ?? ($other->keterangan ?? ''));
                if (!empty($notesOther) && !str_contains($notesOther, 'Terverifikasi')) {
                    $bestConf->notes = $notesOther;
                }

                // Pertahankan admin notes dari verifikator finance jika ada
                if (!empty($other->admin_notes)) {
                    $bestConf->admin_notes = $other->admin_notes;
                }

                // Jika salah satunya sudah approved, maka status hasil penggabungan adalah approved
                if (($other->status ?? '') === 'approved') {
                    $bestConf->status = 'approved';
                }

                // Nama pelanggan asli
                if (!empty($other->customer_name) && strcasecmp($other->customer_name, 'Pelanggan') !== 0) {
                    $bestConf->customer_name = $other->customer_name;
                }
            }

            $mergedConfirmations->push($bestConf);
        }

        $detectPaymentSource = function($confObj, $billObj, $bankDest, $proof) {
            $bankLower = strtolower((string)$bankDest);
            $merchantLower = strtolower((string)($billObj?->merchant_type ?? ''));
            $paymentType = (string)($billObj?->payment_type ?? '');
            $proofStr = (string)$proof;
            $adminNotes = (string)($confObj?->admin_notes ?? '');
            $notes = (string)($confObj?->notes ?? ($confObj?->keterangan ?? ''));
            $userUpdate = strtoupper(trim((string)($billObj?->user_update ?? '')));

            // 1. CASH / Kolektor / Kasir loket
            $isCash = ($paymentType === '3')
                || str_contains($bankLower, 'cash')
                || str_contains($bankLower, 'kolektor')
                || str_contains($bankLower, 'collector')
                || str_contains($bankLower, 'kasir')
                || str_contains($bankLower, 'tunai')
                || str_contains($merchantLower, 'cash')
                || str_contains($merchantLower, 'kolektor')
                || str_contains($merchantLower, 'collector')
                || str_contains($merchantLower, 'kasir')
                || str_contains($merchantLower, 'tunai');

            if ($isCash) {
                return [
                    'is_portal' => false,
                    'source_type' => 'cash',
                    'label' => 'Cash / Kolektor',
                ];
            }

            // 2. Bukti transfer yang diupload manual oleh staf/admin di IMS2
            $isManualAdminUpload = str_contains($proofStr, 'proof_')
                || stripos($notes, 'manual oleh admin') !== false
                || stripos($adminNotes, 'diupload oleh') !== false
                || stripos($adminNotes, 'diupload & diverifikasi') !== false
                || stripos($adminNotes, 'diperbarui oleh') !== false
                || stripos($notes, 'diinput oleh admin') !== false;

            if ($isManualAdminUpload) {
                return [
                    'is_portal' => false,
                    'source_type' => 'manual_finance',
                    'label' => 'Transfer Manual Finance',
                ];
            }

            // 3. Online Payment Gateway (QRIS, Midtrans, Snap, Gopay, ShopeePay) -> Portal Pelanggan
            $isGateway = ($paymentType === '1')
                || in_array($merchantLower, ['qris', 'gopay', 'shopeepay', 'midtrans', 'snap'])
                || str_contains($merchantLower, 'qris')
                || str_contains($merchantLower, 'midtrans')
                || str_contains($merchantLower, 'snap')
                || str_contains($bankLower, 'qris')
                || str_contains($bankLower, 'gopay')
                || str_contains($bankLower, 'shopeepay')
                || str_contains($bankLower, 'midtrans')
                || str_contains($bankLower, 'snap')
                || str_contains($userUpdate, 'MIDTRANS');

            if ($isGateway) {
                return [
                    'is_portal' => true,
                    'source_type' => 'portal',
                    'label' => 'Portal Pelanggan',
                ];
            }

            // 4. Bukti transfer dari Portal Pelanggan
            if (!empty($proofStr)) {
                if (str_contains($proofStr, 'tf_')
                    || str_contains($proofStr, 'portal.ptmsn.co.id')
                    || (str_contains($proofStr, 'ptmsn.co.id') && !str_contains($proofStr, 'proof_'))) {
                    return [
                        'is_portal' => true,
                        'source_type' => 'portal',
                        'label' => 'Portal Pelanggan',
                    ];
                }
            }

            // 5. Konfirmasi dari tabel payment_confirmations (bukan upload manual admin)
            if ($confObj && !$isManualAdminUpload) {
                return [
                    'is_portal' => true,
                    'source_type' => 'portal',
                    'label' => 'Portal Pelanggan',
                ];
            }

            // 6. Transfer manual langsung oleh Finance di IMS
            return [
                'is_portal' => false,
                'source_type' => 'manual_finance',
                'label' => 'Transfer Manual Finance',
            ];
        };

        // Tambahkan dari Payment Confirmations yang sudah dideduplikasi
        foreach ($mergedConfirmations as $c) {
            $kodeBillingConf = $c->kode_billing_layanan ?? '';
            $normK = !empty($kodeBillingConf) ? $normalizeKode($kodeBillingConf) : null;

            // Pastikan tidak ada invoice yang dimasukkan lebih dari satu kali
            if ($normK && isset($seenKodes[$normK])) {
                continue;
            }

            if (!empty($kodeBillingConf)) {
                $seenKodes[$normK] = true;
                $seenKodes[$kodeBillingConf] = true;
                $seenKodes[str_replace('/', '-', $kodeBillingConf)] = true;
                $seenKodes[str_replace('-', '/', $kodeBillingConf)] = true;
            }

            $cDate = ($c->created_at ?? null) ?: (($c->updated_at ?? null) ?: $nowJkt);
            $carbonDate = Carbon::parse($cDate, 'Asia/Jakarta');

            // Cek invoice terkait jika ada (mendukung variasi / dan -)
            $relatedBill = null;
            if (!empty($kodeBillingConf)) {
                $relatedBill = DB::table('trx_billing_layanan')
                    ->where('kode_billing_layanan', $kodeBillingConf)
                    ->orWhere('kode_billing_layanan', str_replace('/', '-', $kodeBillingConf))
                    ->orWhere('kode_billing_layanan', str_replace('-', '/', $kodeBillingConf))
                    ->first();
            }

            // Jika invoice di trx_billing_layanan sudah PAID/Lunas (status '15'), anggap sudah approved/terverifikasi
            $isBillPaid = ($relatedBill && (string)$relatedBill->status_bill_lay === '15');
            $isApproved = (($c->status ?? '') === 'approved') || $isBillPaid;

            if ($tab === 'pending' && $isApproved) {
                continue;
            }

            $nominal = (float) ($relatedBill?->total_layanan ?: $relatedBill?->amount_paid ?: 0);
            $bankTujuan = ($c->destination_bank ?? null) ?: (($c->bank ?? null) ?: (($c->bank_name ?? null) ?: ($relatedBill?->merchant_type ?: 'Transfer Manual')));

            $rawCustName = trim((string)($c->customer_name ?? ''));
            $noInternet = $c->customer_id ?? null;
            if ($relatedBill && (empty($noInternet) || $noInternet === '-')) {
                $noInternet = $relatedBill->nomor_internet;
            }

            // Jika nama pelanggan kosong, strip, atau bertuliskan 'Pelanggan', cari nama aslinya dari view_batchjob / trx_batchjob_register
            $namaPelanggan = $rawCustName;
            if (empty($namaPelanggan) || strcasecmp($namaPelanggan, 'Pelanggan') === 0 || $namaPelanggan === '-') {
                if ($noInternet && isset($custNameMap[$noInternet])) {
                    $namaPelanggan = $custNameMap[$noInternet];
                } elseif ($relatedBill?->nomor_internet && isset($custNameMap[$relatedBill->nomor_internet])) {
                    $namaPelanggan = $custNameMap[$relatedBill->nomor_internet];
                } elseif ($noInternet && $noInternet !== '-') {
                    $cRow = DB::table($tableCustomer)->where('nomor_internet', $noInternet)->first();
                    $namaPelanggan = $cRow?->nama_pelanggan ?: ($noInternet ?: 'Pelanggan');
                }
            }
            if (empty($namaPelanggan)) {
                $namaPelanggan = 'Pelanggan';
            }

            $proofFile = ($c->proof_file ?? null) ?: (($c->bukti_transfer ?? null) ?: ($c->file ?? null));

            $sourceInfo = $detectPaymentSource($c, $relatedBill, $bankTujuan, $proofFile);
            $isPortal = $sourceInfo['is_portal'];

            $items->push((object)[
                'type' => 'confirmation',
                'id' => $c->id ?? $kodeBillingConf,
                'kode_billing' => $kodeBillingConf ?: ($relatedBill?->kode_billing_layanan ?? '-'),
                'nomor_internet' => $noInternet ?: ($relatedBill?->nomor_internet ?? '-'),
                'nama_pelanggan' => $namaPelanggan,
                'nominal' => $nominal,
                'nominal_formatted' => $nominal > 0 ? ('Rp ' . number_format($nominal, 0, ',', '.')) : 'Menunggu Pengecekan',
                'bank_tujuan' => $bankTujuan,
                'payment_type' => $relatedBill?->payment_type ?? (stripos($bankTujuan, 'cash') !== false || stripos($bankTujuan, 'kolektor') !== false ? '3' : '2'),
                'is_portal' => $isPortal,
                'source_type' => $sourceInfo['source_type'],
                'portal_source' => $sourceInfo['label'],
                'proof_file' => $proofFile,
                'notes' => $c->notes ?? ($c->keterangan ?? null),
                'admin_notes' => $c->admin_notes ?? null,
                'status' => $isApproved ? 'approved' : ($c->status ?? 'pending'),
                'is_approved' => $isApproved,
                'date' => $carbonDate->format('d M Y H:i'),
                'time_ago' => $carbonDate->locale('id')->diffForHumans($nowJkt),
                'timestamp' => $carbonDate->timestamp,
            ]);
        }

        // Tambahkan dari billingRows jika belum ada di confirmation
        foreach ($billingRows as $b) {
            $kb = $b->kode_billing_layanan;
            $normKb = $normalizeKode($kb);
            if (isset($seenKodes[$normKb]) || isset($seenKodes[$kb]) || isset($seenKodes[str_replace('/', '-', $kb)]) || isset($seenKodes[str_replace('-', '/', $kb)])) {
                continue;
            }
            $seenKodes[$normKb] = true;

            $conf = $confirmationsByKode->get($kb)
                ?? $confirmationsByKode->get(str_replace('/', '-', $kb))
                ?? $confirmationsByKode->get(str_replace('-', '/', $kb))
                ?? null;

            $isPaid = ((string)$b->status_bill_lay === '15');
            $nominal = (float) ($b->amount_paid ?: $b->total_layanan ?: 0);
            $dateStr = $b->payment_paid ?: ($b->date_update ?: $b->date_create);
            $carbonDate = $dateStr ? Carbon::parse($dateStr, 'Asia/Jakarta') : $nowJkt;

            $proofFile = $conf ? (($conf->proof_file ?? null) ?: (($conf->bukti_transfer ?? null) ?: ($conf->file ?? null))) : null;
            $isPendingVerif = (!$isPaid && ($b->status_bill_lay === '14' || !empty($proofFile) || ($conf && ($conf->status ?? '') !== 'approved')));

            $bankTujuanRow = (function() use ($conf, $b) {
                $raw = ($conf->destination_bank ?? null) ?: ($b->merchant_type ?: ($b->payment_type == '2' ? 'Transfer Bank' : ($b->payment_type == '3' ? 'CASH' : 'Online / Snap')));
                if (($b->payment_type ?? '') == '3' || stripos($raw, 'collector') !== false || stripos($raw, 'kasir') !== false) {
                    $raw = preg_replace('/^(?:bca|mandiri|bri|bni|bsi|permata|cimb|bjb|danamon|cash\s+to\s+collector)\s*\(/i', 'CASH (', $raw);
                    if (in_array(strtolower($raw), ['cash to collector', 'kasir / tunai', 'tunai'])) {
                        $raw = 'CASH';
                    }
                }
                return $raw;
            })();

            $sourceInfo = $detectPaymentSource($conf, $b, $bankTujuanRow, $proofFile);
            $isPortal = $sourceInfo['is_portal'];

            $items->push((object)[
                'type' => 'billing',
                'id' => $b->kode_billing_layanan,
                'kode_billing' => $b->kode_billing_layanan,
                'nomor_internet' => $b->nomor_internet ?? '-',
                'nama_pelanggan' => $b->nama_pelanggan ?? ($b->nomor_internet ?: 'Pelanggan'),
                'nominal' => $nominal,
                'nominal_formatted' => 'Rp ' . number_format($nominal, 0, ',', '.'),
                'bank_tujuan' => $bankTujuanRow,
                'payment_type' => $b->payment_type ?? (stripos($conf->destination_bank ?? $b->merchant_type ?? '', 'cash') !== false || stripos($conf->destination_bank ?? $b->merchant_type ?? '', 'kolektor') !== false ? '3' : '2'),
                'is_portal' => $isPortal,
                'source_type' => $sourceInfo['source_type'],
                'portal_source' => $sourceInfo['label'],
                'proof_file' => $proofFile,
                'notes' => $conf->notes ?? null,
                'admin_notes' => $conf->admin_notes ?? null,
                'status' => $isPaid ? 'approved' : ($isPendingVerif ? 'pending' : 'pending'),
                'is_approved' => $isPaid,
                'date' => $carbonDate->format('d M Y H:i'),
                'time_ago' => $carbonDate->locale('id')->diffForHumans($nowJkt),
                'timestamp' => $carbonDate->timestamp,
            ]);
        }

        // Filter Berdasarkan Tanggal Spesifik (jika ada)
        if ($selectedTanggal !== '') {
            $items = $items->filter(function ($item) use ($selectedTanggal) {
                $itemDate = Carbon::createFromTimestamp($item->timestamp, 'Asia/Jakarta')->format('Y-m-d');
                return $itemDate === $selectedTanggal;
            })->values();
        }

        // 5. Hitung Breakdown Statistik Saluran Pembayaran untuk Header Hijau
        // Dihitung dari seluruh transaksi pada periode bulan & tahun yang dipilih sebelum filter metode diterapkan
        $countPortal = $items->filter(fn($item) => ($item->source_type ?? '') === 'portal' || ($item->is_portal ?? false) === true)->count();
        $countCash = $items->filter(fn($item) => ($item->source_type ?? '') === 'cash')->count();
        $countManual = $items->filter(fn($item) => ($item->source_type ?? '') === 'manual_finance')->count();

        // 6. Filter Berdasarkan Saluran Pembayaran (Bayar Lewat Mana)
        if ($selectedMetode !== '') {
            if ($selectedMetode === 'portal') {
                $items = $items->filter(fn($item) => ($item->source_type ?? '') === 'portal' || ($item->is_portal ?? false) === true);
            } elseif ($selectedMetode === 'cash') {
                $items = $items->filter(fn($item) => ($item->source_type ?? '') === 'cash');
            } elseif (in_array($selectedMetode, ['manual_finance', 'manual', 'transfer_manual'])) {
                $items = $items->filter(fn($item) => ($item->source_type ?? '') === 'manual_finance');
            }
        }

        // Pencarian Teks
        if ($search !== '') {
            $sLower = strtolower($search);
            if (in_array($sLower, ['portal', 'portal pelanggan', 'portal-pelanggan'])) {
                $items = $items->filter(fn($item) => ($item->source_type ?? '') === 'portal' || ($item->is_portal ?? false) === true);
            } elseif (in_array($sLower, ['manual', 'finance', 'manual finance', 'transfer manual'])) {
                $items = $items->filter(fn($item) => ($item->source_type ?? '') === 'manual_finance');
            } elseif (in_array($sLower, ['cash', 'kolektor', 'tunai'])) {
                $items = $items->filter(fn($item) => ($item->source_type ?? '') === 'cash');
            } elseif (in_array($sLower, ['bukan portal', 'non portal', 'non-portal'])) {
                $items = $items->filter(fn($item) => ($item->is_portal ?? false) === false);
            }
        }

        // Urutkan item:
        // 1. Yang menunggu approval (is_approved === false dan status !== 'rejected') selalu di paling atas
        // 2. Berdasarkan waktu terbaru (timestamp DESC)
        $items = $items->sort(function ($a, $b) {
            $aPending = (!$a->is_approved && $a->status !== 'rejected') ? 1 : 0;
            $bPending = (!$b->is_approved && $b->status !== 'rejected') ? 1 : 0;

            if ($aPending !== $bPending) {
                return $bPending <=> $aPending; // 1 (pending) selalu di atas 0
            }

            return $b->timestamp <=> $a->timestamp; // terbaru di atas
        })->values();

        // Manual Pagination via LengthAwarePaginator
        $currentPage = \Illuminate\Pagination\Paginator::resolveCurrentPage() ?: 1;
        $currentItems = $items->slice(($currentPage - 1) * $perPage, $perPage)->all();
        $paginatedItems = new \Illuminate\Pagination\LengthAwarePaginator(
            $currentItems,
            $items->count(),
            $perPage,
            $currentPage,
            ['path' => \Illuminate\Pagination\Paginator::resolveCurrentPath(), 'query' => $request->query()]
        );

        return view('finance.notifikasi', [
            'notifications' => $paginatedItems,
            'tab' => $tab,
            'search' => $search,
            'perPage' => $perPage,
            'selectedTanggal' => $selectedTanggal,
            'selectedBulan' => $selectedBulan,
            'selectedTahun' => $selectedTahun,
            'selectedMetode' => $selectedMetode,
            'bulanList' => $bulanList,
            'tahunList' => $tahunList,
            'countPortal' => $countPortal,
            'countCash' => $countCash,
            'countManual' => $countManual,
            'kpiPendingCount' => $kpiPendingCount,
            'kpiTodayCount' => $kpiTodayCount,
            'kpiMonthPaidAmount' => $kpiMonthPaidAmount,
        ]);
    }

    /**
     * Approve Notifikasi Pembayaran (Finance)
     */
    public function approvePaymentNotification(Request $request): JsonResponse|RedirectResponse
    {
        $request->validate([
            'kode_billing' => 'required|string',
            'nominal_bayar' => 'nullable|numeric|min:0',
            'metode_bayar' => 'nullable|string',
            'bank_tujuan' => 'nullable|string',
            'nama_kolektor' => 'nullable|string',
            'no_kwitansi' => 'nullable|string',
            'catatan' => 'nullable|string',
            'foto_bukti' => 'nullable|file|mimes:jpg,jpeg,png,webp,pdf|max:10240',
        ]);

        $user = Auth::user()?->nama ?? Auth::user()?->username ?? Auth::user()?->name ?? 'FINANCE';
        $userUpdate = mb_substr($user, 0, 50);
        $kodeBilling = trim($request->input('kode_billing'));
        $nominal = $request->input('nominal_bayar');
        $metodeBayar = $request->input('metode_bayar', 'transfer');
        $namaKolektor = ucwords(strtolower(trim((string) $request->input('nama_kolektor', ''))));
        $noKwitansi = trim((string) $request->input('no_kwitansi', ''));

        if ($metodeBayar === 'cash' || $metodeBayar === '3') {
            $paymentType = '3';
            $penerima = trim((string) $request->input('bank_tujuan', ''));
            $bankList = ['cash to collector', 'cash', 'kasir / tunai', 'tunai', 'bca', 'mandiri', 'bri', 'bni', 'bsi', 'permata', 'cimb', 'bjb', 'danamon', 'transfer', 'transfer manual'];
            if ($penerima === '' || in_array(strtolower($penerima), $bankList)) {
                $penerima = 'CASH';
            }
            $bank = $namaKolektor !== '' ? "{$penerima} ({$namaKolektor})" : $penerima;
            $catatanDefault = "Pembayaran Cash to Collector Terverifikasi" . ($noKwitansi !== '' ? " [Kwitansi: {$noKwitansi}]" : "");
        } else {
            $paymentType = '2';
            $bank = $request->input('bank_tujuan') ?: 'BCA';
            $catatanDefault = "Pembayaran Transfer Bank Terverifikasi" . ($noKwitansi !== '' ? " [Ref: {$noKwitansi}]" : "");
        }

        $catatan = $request->input('catatan') ?: $catatanDefault;

        try {
            $inv = DB::table('trx_billing_layanan')
                ->where('kode_billing_layanan', $kodeBilling)
                ->orWhere('kode_billing_layanan', str_replace('/', '-', $kodeBilling))
                ->orWhere('kode_billing_layanan', str_replace('-', '/', $kodeBilling))
                ->first();

            // Resolve nama pelanggan yang sebenarnya dari customer database
            $tableCustomer = Schema::hasTable('view_batchjob') ? 'view_batchjob' : 'trx_batchjob_register';
            $custName = trim((string) $request->input('nama_pelanggan', ''));
            $custNo = $inv?->nomor_internet ?: $request->input('nomor_internet');
            if ((empty($custName) || strcasecmp($custName, 'Pelanggan') === 0 || $custName === '-') && $custNo) {
                $custRow = DB::table($tableCustomer)->where('nomor_internet', $custNo)->first();
                if ($custRow && !empty($custRow->nama_pelanggan)) {
                    $custName = $custRow->nama_pelanggan;
                }
            }
            if (empty($custName)) {
                $custName = 'Pelanggan';
            }

            if (empty($nominal) || (float)$nominal <= 0) {
                $nominal = (float) ($inv?->total_layanan ?: 0);
            }

            // Handle upload foto bukti transfer jika diupload via modal
            $proofUrl = null;
            if ($request->hasFile('foto_bukti')) {
                try {
                    $file = $request->file('foto_bukti');
                    if ($file->isValid()) {
                        $rawExt = strtolower($file->getClientOriginalExtension() ?: 'jpg');
                        $ext = in_array($rawExt, ['jpg', 'jpeg', 'png', 'webp', 'pdf']) ? $rawExt : 'jpg';
                        $cleanKode = preg_replace('/[^a-zA-Z0-9]/', '_', $kodeBilling);
                        $filename = 'proof_' . $cleanKode . '_' . time() . '.' . $ext;
                        $uploadPath = public_path('uploads/bukti_transfer');
                        if (!file_exists($uploadPath)) {
                            \Illuminate\Support\Facades\File::ensureDirectoryExists($uploadPath, 0775, true);
                        }
                        $file->move($uploadPath, $filename);
                        $proofUrl = asset('uploads/bukti_transfer/' . $filename);
                    }
                } catch (\Throwable $fe) {
                    Log::warning("Gagal menyimpan foto bukti di approve notifikasi: " . $fe->getMessage());
                }
            }

            if ($inv) {
                // Update trx_billing_layanan menjadi LUNAS (15)
                $updateData = [
                    'status_bill_lay' => '15',
                    'payment_paid' => Carbon::now()->toDateTimeString(),
                    'amount_paid' => (string) $nominal,
                    'merchant_type' => $bank,
                    'payment_type' => $paymentType,
                    'date_update' => Carbon::now()->toDateTimeString(),
                    'user_update' => $userUpdate,
                ];
                if (Schema::hasColumn('trx_billing_layanan', 'destination_bank')) {
                    $updateData['destination_bank'] = $bank;
                }

                DB::table('trx_billing_layanan')
                    ->where('kode_billing_layanan', $inv->kode_billing_layanan)
                    ->update($updateData);

                // Insert log billing
                DB::table('trx_billing_layanan_log')->insert([
                    'kode_billing_lay_log' => 'LOG-' . uniqid(),
                    'kode_billing_layanan' => $kodeBilling,
                    'status_bill_lay' => '15',
                    'note_billing_lay' => "Payment verified ({$bank} - Rp " . number_format($nominal, 0, ',', '.') . "): {$catatan} by {$userUpdate}" . ($proofUrl ? ' (disertai bukti transfer)' : ''),
                    'date_create' => Carbon::now()->toDateTimeString(),
                    'user_create' => $userUpdate,
                    'hide' => '0',
                ]);
            }

            // Update status di payment_confirmations jika ada
            if (Schema::hasTable('payment_confirmations')) {
                $existPc = DB::table('payment_confirmations')
                    ->where('kode_billing_layanan', $kodeBilling)
                    ->orWhere('kode_billing_layanan', str_replace('/', '-', $kodeBilling))
                    ->orWhere('kode_billing_layanan', str_replace('-', '/', $kodeBilling))
                    ->first();

                $pcCols = Schema::getColumnListing('payment_confirmations');
                $hasCol = fn($col) => in_array($col, $pcCols);

                $pcData = [
                    'status' => 'approved',
                    'verified_at' => Carbon::now()->toDateTimeString(),
                    'admin_notes' => "Diverifikasi & disetujui oleh {$userUpdate} via Approval Notifikasi: {$catatan}",
                    'updated_at' => Carbon::now()->toDateTimeString(),
                ];
                if ($hasCol('customer_name') && !empty($custName) && strcasecmp($custName, 'Pelanggan') !== 0) {
                    $pcData['customer_name'] = $custName;
                }
                if ($hasCol('customer_id') && !empty($custNo) && $custNo !== '-') {
                    $pcData['customer_id'] = $custNo;
                }
                if ($hasCol('destination_bank')) {
                    $pcData['destination_bank'] = $bank;
                } elseif ($hasCol('bank_name')) {
                    $pcData['bank_name'] = $bank;
                } elseif ($hasCol('bank')) {
                    $pcData['bank'] = $bank;
                }
                if ($proofUrl && $hasCol('proof_file')) {
                    $pcData['proof_file'] = $proofUrl;
                }

                // Cek apakah ada record konfirmasi di cross-db ptmsn.payment_confirmations (dari Portal Pelanggan)
                $existPtmsn = null;
                try {
                    $escapedKode = addslashes($kodeBilling);
                    $escapedAlt1 = addslashes(str_replace('/', '-', $kodeBilling));
                    $escapedAlt2 = addslashes(str_replace('-', '/', $kodeBilling));
                    $ptRows = DB::select("SELECT * FROM ptmsn.payment_confirmations WHERE kode_billing_layanan IN ('{$escapedKode}', '{$escapedAlt1}', '{$escapedAlt2}') ORDER BY id DESC LIMIT 1");
                    if (!empty($ptRows)) {
                        $existPtmsn = $ptRows[0];
                    }
                } catch (\Throwable $e) {}

                if ($existPc) {
                    $updateData = array_intersect_key($pcData, array_flip($pcCols));
                    // Jika di lokal belum ada proof_file tetapi di ptmsn ada, bawa proof_file dari ptmsn
                    if (empty($existPc->proof_file) && $existPtmsn && !empty($existPtmsn->proof_file) && $hasCol('proof_file')) {
                        $updateData['proof_file'] = $existPtmsn->proof_file;
                    }
                    if (empty($existPc->notes) && $existPtmsn && !empty($existPtmsn->notes) && $hasCol('notes')) {
                        $updateData['notes'] = $existPtmsn->notes;
                    }
                    DB::table('payment_confirmations')
                        ->where('id', $existPc->id)
                        ->update($updateData);
                } else {
                    // Jika di tabel lokal belum ada, bawa data bukti transfer dan catatan asli dari ptmsn agar tidak menjadi entri duplikat kosong
                    $inheritedNotes = ($existPtmsn && !empty($existPtmsn->notes)) ? $existPtmsn->notes : $catatan;
                    $inheritedProof = ($existPtmsn && !empty($existPtmsn->proof_file)) ? $existPtmsn->proof_file : ($proofUrl ?: '');
                    $inheritedBank = ($existPtmsn && !empty($existPtmsn->destination_bank)) ? $existPtmsn->destination_bank : $bank;

                    $newPcData = array_merge($pcData, [
                        'kode_billing_layanan' => $kodeBilling,
                        'customer_id' => $custNo ?: ($inv?->nomor_internet ?? ($existPtmsn?->customer_id ?? '-')),
                        'customer_name' => (!empty($custName) && strcasecmp($custName, 'Pelanggan') !== 0) ? $custName : ($existPtmsn?->customer_name ?? $custName),
                        'notes' => $inheritedNotes,
                        'created_at' => ($existPtmsn?->created_at ?? Carbon::now()->toDateTimeString()),
                    ]);
                    if ($hasCol('destination_bank')) {
                        $newPcData['destination_bank'] = $inheritedBank;
                    }
                    if ($hasCol('proof_file')) {
                        $newPcData['proof_file'] = $inheritedProof;
                    }

                    $insertData = array_intersect_key($newPcData, array_flip($pcCols));
                    DB::table('payment_confirmations')->insert($insertData);
                }
            }

            // Cross-db sync jika ptmsn.payment_confirmations ada
            try {
                $escapedKode = addslashes($kodeBilling);
                $escapedAlt1 = addslashes(str_replace('/', '-', $kodeBilling));
                $escapedAlt2 = addslashes(str_replace('-', '/', $kodeBilling));
                $nowStr = Carbon::now()->toDateTimeString();
                $adminNoteStr = addslashes("Diverifikasi & disetujui oleh {$userUpdate} via Approval Notifikasi: {$catatan}");

                try {
                    DB::statement("
                        UPDATE ptmsn.payment_confirmations 
                        SET status = 'approved',
                            verified_at = '{$nowStr}',
                            admin_notes = '{$adminNoteStr}',
                            updated_at = '{$nowStr}'
                        WHERE kode_billing_layanan IN ('{$escapedKode}', '{$escapedAlt1}', '{$escapedAlt2}')
                    ");
                } catch (\Throwable $e) {
                    try {
                        DB::statement("
                            UPDATE ptmsn.payment_confirmations 
                            SET status = 'approved'
                            WHERE kode_billing_layanan IN ('{$escapedKode}', '{$escapedAlt1}', '{$escapedAlt2}')
                        ");
                    } catch (\Throwable $e2) {
                        // Ignore jika ptmsn bukan database lokal
                    }
                }

                if (!empty($custName) && strcasecmp($custName, 'Pelanggan') !== 0) {
                    $escapedCustName = addslashes($custName);
                    try {
                        DB::statement("
                            UPDATE ptmsn.payment_confirmations 
                            SET customer_name = '{$escapedCustName}'
                            WHERE kode_billing_layanan IN ('{$escapedKode}', '{$escapedAlt1}', '{$escapedAlt2}')
                              AND (customer_name IS NULL OR customer_name = '' OR customer_name = 'Pelanggan')
                        ");
                    } catch (\Throwable $e) {}
                }
            } catch (\Throwable $e) {}

            $unsuspendInfo = '';
            $nomorInternet = $inv?->nomor_internet;
            if ($nomorInternet) {
                $unsuspendInfo = $this->handleAutoUnsuspendAndProrate($nomorInternet, $userUpdate, $kodeBilling, $bank);
            }

            // Dispatch background job kirim email konfirmasi pembayaran lunas ke pelanggan
            try {
                \App\Jobs\SendPaymentSuccessMailJob::dispatch($kodeBilling, [
                    'nominal' => $nominal,
                    'metode_bayar' => $bank,
                    'catatan' => $catatan,
                    'user' => $userUpdate,
                ]);
            } catch (\Throwable $qe) {
                Log::warning("Gagal dispatch SendPaymentSuccessMailJob di approvePaymentNotification: " . $qe->getMessage());
            }

            $msg = "Pembayaran untuk {$kodeBilling} sebesar Rp " . number_format($nominal, 0, ',', '.') . " berhasil disetujui! Invoice telah ditandai LUNAS.{$unsuspendInfo}";
            if ($request->ajax() || $request->wantsJson()) {
                return response()->json(['success' => true, 'message' => $msg]);
            }
            return redirect()->back()->with('success', $msg);
        } catch (\Throwable $e) {
            Log::error("Approve notifikasi error: " . $e->getMessage());
            if ($request->ajax() || $request->wantsJson()) {
                return response()->json(['success' => false, 'message' => 'Gagal menyetujui: ' . $e->getMessage()], 500);
            }
            return redirect()->back()->with('error', 'Gagal menyetujui pembayaran: ' . $e->getMessage());
        }
    }

    /**
     * Tolak / Reject Notifikasi Pembayaran (Finance)
     */
    public function rejectPaymentNotification(Request $request): JsonResponse|RedirectResponse
    {
        $request->validate([
            'kode_billing' => 'required|string',
            'alasan_tolak' => 'nullable|string',
        ]);

        $user = Auth::user()?->nama ?? Auth::user()?->username ?? 'FINANCE';
        $userUpdate = mb_substr($user, 0, 50);
        $kodeBilling = trim($request->input('kode_billing'));
        $alasan = $request->input('alasan_tolak', 'Bukti transfer tidak valid / tidak sesuai.');

        try {
            if (Schema::hasTable('payment_confirmations')) {
                DB::table('payment_confirmations')
                    ->where('kode_billing_layanan', $kodeBilling)
                    ->orWhere('kode_billing_layanan', str_replace('/', '-', $kodeBilling))
                    ->orWhere('kode_billing_layanan', str_replace('-', '/', $kodeBilling))
                    ->update([
                        'status' => 'rejected',
                        'admin_notes' => "Ditolak oleh {$userUpdate}: {$alasan}",
                        'updated_at' => Carbon::now()->toDateTimeString(),
                    ]);
            }

            try {
                $escapedKode = addslashes($kodeBilling);
                $escapedAlt1 = addslashes(str_replace('/', '-', $kodeBilling));
                $escapedAlt2 = addslashes(str_replace('-', '/', $kodeBilling));
                $nowStr = Carbon::now()->toDateTimeString();
                $adminNoteStr = addslashes("Ditolak oleh {$userUpdate}: {$alasan}");
                DB::statement("
                    UPDATE ptmsn.payment_confirmations 
                    SET status = 'rejected',
                        admin_notes = '{$adminNoteStr}',
                        updated_at = '{$nowStr}'
                    WHERE kode_billing_layanan IN ('{$escapedKode}', '{$escapedAlt1}', '{$escapedAlt2}')
                ");
            } catch (\Throwable $e) {}

            $msg = "Konfirmasi pembayaran untuk {$kodeBilling} telah ditolak.";
            if ($request->ajax() || $request->wantsJson()) {
                return response()->json(['success' => true, 'message' => $msg]);
            }
            return redirect()->back()->with('warning', $msg);
        } catch (\Throwable $e) {
            Log::error("Reject notifikasi error: " . $e->getMessage());
            if ($request->ajax() || $request->wantsJson()) {
                return response()->json(['success' => false, 'message' => 'Gagal menolak: ' . $e->getMessage()], 500);
            }
            return redirect()->back()->with('error', 'Gagal menolak pembayaran: ' . $e->getMessage());
        }
    }
}


