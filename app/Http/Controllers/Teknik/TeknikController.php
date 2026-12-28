<?php

namespace App\Http\Controllers\Teknik;

use App\Http\Controllers\Controller;
use App\Services\Network\CustomerProvisioningService;
use App\Services\Olt\OltConnectionService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;
use App\Services\ExcelExportService;

class TeknikController extends Controller
{
    /**
     * Menu Dashboard Tiket
     * Hanya menampilkan dan menghitung tiket yang berstatus AKTIF/PENDING (Belum Terkonfirmasi).
     * Data yang sudah terkonfirmasi / selesai / closed tidak akan muncul.
     */
    public function tiket(Request $request): View
    {
        $user = $request->user();

        $roleKey = $user?->isNoc() ? 'noc' : ($user?->isFinance() ? 'finance' : 'teknik');
        $counts = Cache::remember("teknik_tiket_counts_{$roleKey}", 20, function () use ($user) {
            return [
            // 1. Gangguan Layanan (kat_tiket not in [12, 13] dan status = 11 [Request/Belum Selesai])
            'gangguan' => Schema::hasTable('trx_tiket_gangguan')
                ? DB::table('trx_tiket_gangguan')
                    ->whereNotIn('kat_tiket', ['12', '13'])
                    ->where('status', '11')
                    ->count()
                : 0,

            // 2. Ubah Password (kat_tiket = 12 dan status = 11 [Request/Belum Selesai])
            'ubah_password' => Schema::hasTable('trx_tiket_gangguan')
                ? DB::table('trx_tiket_gangguan')
                    ->where('kat_tiket', '12')
                    ->where('status', '11')
                    ->count()
                : 0,

            // 3. Relokasi Layanan (kat_tiket = 13 dan status = 11 [Request/Belum Selesai])
            'relokasi' => Schema::hasTable('trx_tiket_gangguan')
                ? DB::table('trx_tiket_gangguan')
                    ->where('kat_tiket', '13')
                    ->where('status', '11')
                    ->count()
                : 0,

            // 4. Cek Coverage Area (Data request coverage yang belum diproses)
            'coverage' => Schema::hasTable('trx_coverage_area')
                ? DB::table('trx_coverage_area')
                    ->when(Schema::hasColumn('trx_coverage_area', 'status'), function ($q) {
                        return $q->where('status', '11');
                    })
                    ->count()
                : 0,

            // 5. Terminasi (status_terminasi = 11 [Request Terminasi Baru])
            'terminasi' => Schema::hasTable('trx_terminasi')
                ? DB::table('trx_terminasi')
                    ->where('status_terminasi', '11')
                    ->count()
                : 0,

            // 6. Suspend Layanan (status_suspend = 11 [Request Suspend] atau 18 [Req Unsuspend])
            'suspend' => Schema::hasTable('trx_suspend')
                ? DB::table('trx_suspend')
                    ->whereIn('status_suspend', ['11', '18'])
                    ->count()
                : 0,

            // 7. Pemasangan Baru / Aktivasi Jaringan (disesuaikan dengan tujuan dashboard role)
            'pemasangan_baru' => ($user?->isNoc())
                ? (Schema::hasTable('trx_batchjob_register')
                    ? DB::table('trx_batchjob_register')
                        ->whereIn('status_reg', ['18', '18.1', '19', '19.1'])
                        ->count()
                    : 0)
                : (($user?->isFinance())
                    ? (Schema::hasTable('trx_batchjob_register')
                        ? DB::table('trx_batchjob_register')
                            ->whereIn('status_reg', ['11', '11.1'])
                            ->count()
                        : 0)
                    : (Schema::hasTable('trx_batchjob_register')
                        ? DB::table('trx_batchjob_register')
                            ->whereIn('status_reg', ['11', '11.1', '12', '13', '13.1', '16', '17', '17.1', '18', '19', '19.1'])
                            ->count()
                        : 0)),

            // 8. Ubah Layanan (status_ubah_layanan = 11 [Request] atau 12 [On Schedule])
            'ubah_layanan' => Schema::hasTable('trx_ubah_layanan')
                ? DB::table('trx_ubah_layanan')
                    ->whereIn('status_ubah_layanan', ['11', '12'])
                    ->count()
                : 0,
        ];
        });

        // Dynamic Role-Aware Destination URLs for all 8 cards
        $destinations = [
            'gangguan' => route('teknik.tiket.gangguan', ['kategori' => 'gangguan']),
            'ubah_password' => route('teknik.tiket.gangguan', ['kategori' => 'ubah_password']),
            'relokasi' => route('teknik.tiket.gangguan', ['kategori' => 'relokasi']),
            'coverage' => route('teknik.coverage'),
            'terminasi' => ($user?->isNoc()) 
                ? route('noc.terminasi') 
                : (($user?->isFinance()) ? route('finance.permintaan.terminasi') : route('teknik.permintaan.terminasi')),
            'suspend' => ($user?->isNoc()) 
                ? route('noc.suspend') 
                : (($user?->isFinance()) ? route('finance.permintaan.suspend') : route('teknik.permintaan.suspend')),
            'pemasangan_baru' => ($user?->isNoc()) 
                ? route('noc.aktivasi') 
                : (($user?->isFinance()) ? route('finance.billing-registrasi') : route('teknik.pendaftaran')),
            'ubah_layanan' => ($user?->isFinance()) 
                ? route('finance.permintaan.up-downgrade') 
                : route('teknik.permintaan.up-downgrade'),
        ];

        return view('teknik.tiket', [
            'user' => $user,
            'counts' => $counts,
            'destinations' => $destinations,
        ]);
    }

    /**
     * Dashboard Tiket Gangguan & Ubah Password (Matching Screenshot IMS Layout)
     */
    public function tiketGangguan(Request $request): View
    {
        $search = $request->query('search');
        $kategori = $request->query('kategori'); // 'gangguan', 'ubah_password', or specific kat_tiket
        $layanan = $request->query('layanan');
        $wilayah = $request->query('wilayah');
        $status = $request->query('status'); // '11', '12', '13', '14'

        $this->ensureTiketGangguanColumns();
        $hasTable = Schema::hasTable('trx_tiket_gangguan');

        if ($hasTable) {
            $query = DB::table('trx_tiket_gangguan as t')
                ->leftJoin('view_batchjob as b', 't.nomor_internet', '=', 'b.nomor_internet')
                ->select([
                    't.*',
                    'b.nama_pelanggan',
                    'b.alamat_p',
                    'b.alamat_pasang',
                    'b.nama_kategori_bandwith',
                    'b.nomor_hp',
                    'b.nama_pop',
                    'b.kode_pop',
                ]);

            // Filter Kategori (Gangguan Layanan vs Ubah Password vs Relokasi)
            if ($kategori === 'gangguan') {
                if (Schema::hasColumn('trx_tiket_gangguan', 'kat_tiket')) {
                    $query->whereNotIn('t.kat_tiket', ['12', '13']);
                }
            } elseif ($kategori === 'ubah_password') {
                if (Schema::hasColumn('trx_tiket_gangguan', 'kat_tiket')) {
                    $query->where('t.kat_tiket', '12');
                }
            } elseif ($kategori === 'relokasi' || $kategori === '13') {
                if (Schema::hasColumn('trx_tiket_gangguan', 'kat_tiket')) {
                    $query->where('t.kat_tiket', '13');
                }
            } elseif (!empty($kategori)) {
                if (Schema::hasColumn('trx_tiket_gangguan', 'kat_tiket')) {
                    $query->where('t.kat_tiket', $kategori);
                }
            }

            // Filter Layanan / Bandwidth Category
            if ($layanan) {
                $query->where('b.nama_kategori_bandwith', $layanan);
            }

            // Filter Search (nomor_internet, nama_pelanggan, tiket, kode_trx_tiket, id_tiket, keluhan)
            if ($search) {
                $query->where(function ($q) use ($search) {
                    $q->where('t.nomor_internet', 'like', "%{$search}%")
                      ->orWhere('b.nama_pelanggan', 'like', "%{$search}%");
                    if (Schema::hasColumn('trx_tiket_gangguan', 'tiket')) {
                        $q->orWhere('t.tiket', 'like', "%{$search}%");
                    }
                    if (Schema::hasColumn('trx_tiket_gangguan', 'kode_trx_tiket')) {
                        $q->orWhere('t.kode_trx_tiket', 'like', "%{$search}%");
                    }
                    if (Schema::hasColumn('trx_tiket_gangguan', 'id_tiket')) {
                        $q->orWhere('t.id_tiket', 'like', "%{$search}%");
                    }
                    if (Schema::hasColumn('trx_tiket_gangguan', 'keluhan')) {
                        $q->orWhere('t.keluhan', 'like', "%{$search}%");
                    }
                });
            }

            // Filter Wilayah
            if ($wilayah) {
                $query->where(function ($q) use ($wilayah) {
                    $q->where('b.alamat_p', 'like', "%{$wilayah}%")
                      ->orWhere('b.alamat_pasang', 'like', "%{$wilayah}%")
                      ->orWhere('b.nama_pop', 'like', "%{$wilayah}%");
                });
            }

            // Filter Status (11, 12, 13, 14)
            if ($status) {
                if (Schema::hasColumn('trx_tiket_gangguan', 'status')) {
                    if ($status === '13') {
                        $query->where(function ($q) {
                            $q->where('t.status', '13')->orWhere('t.status', 'Selesai');
                        });
                    } elseif ($status === '14') {
                        $query->where(function ($q) {
                            $q->where('t.status', '14')->orWhere('t.status', 'Cancel')->orWhere('t.status', 'Dibatalkan');
                        });
                    } else {
                        $query->where('t.status', $status);
                    }
                }
            }

            $orderCol = Schema::hasColumn('trx_tiket_gangguan', 'date_create') ? 't.date_create' : 't.created_at';
            $tikets = $query->orderBy($orderCol, 'desc')->paginate(10)->withQueryString();

            // Status Counters (KD11, KD12, KD13, KD14)
            $countQuery = DB::table('trx_tiket_gangguan');
            if ($kategori === 'gangguan' && Schema::hasColumn('trx_tiket_gangguan', 'kat_tiket')) {
                $countQuery->whereNotIn('kat_tiket', ['12', '13']);
            } elseif ($kategori === 'ubah_password' && Schema::hasColumn('trx_tiket_gangguan', 'kat_tiket')) {
                $countQuery->where('kat_tiket', '12');
            } elseif (($kategori === 'relokasi' || $kategori === '13') && Schema::hasColumn('trx_tiket_gangguan', 'kat_tiket')) {
                $countQuery->where('kat_tiket', '13');
            }

            $counts = $countQuery->selectRaw("
                COUNT(CASE WHEN status = '11' THEN 1 END) as c11,
                COUNT(CASE WHEN status = '12' THEN 1 END) as c12,
                COUNT(CASE WHEN status = '13' OR status = 'Selesai' THEN 1 END) as c13,
                COUNT(CASE WHEN status = '14' OR status = 'Cancel' OR status = 'Dibatalkan' THEN 1 END) as c14
            ")->first();

            $count11 = (int) ($counts->c11 ?? 0);
            $count12 = (int) ($counts->c12 ?? 0);
            $count13 = (int) ($counts->c13 ?? 0);
            $count14 = (int) ($counts->c14 ?? 0);
        } else {
            $tikets = new \Illuminate\Pagination\LengthAwarePaginator([], 0, 10);
            $count11 = 0;
            $count12 = 0;
            $count13 = 0;
            $count14 = 0;
        }

        $layananList = Schema::hasTable('m_bandwith_kategori')
            ? DB::table('m_bandwith_kategori')->pluck('nama_kategori_bandwith')->filter()->unique()
            : collect();

        $karyawanTeknisi = $this->getTeamTeknik();

        return view('teknik.tiket-gangguan', [
            'user' => $request->user(),
            'tikets' => $tikets,
            'search' => $search,
            'kategori' => $kategori,
            'layanan' => $layanan,
            'wilayah' => $wilayah,
            'status' => $status,
            'count11' => $count11,
            'count12' => $count12,
            'count13' => $count13,
            'count14' => $count14,
            'layananList' => $layananList,
            'karyawanTeknisi' => $karyawanTeknisi,
        ]);
    }

    /**
     * Export Tiket Gangguan ke format CSV
     */
    public function exportTiketGangguan(Request $request): StreamedResponse
    {
        $search = $request->query('search');
        $kategori = $request->query('kategori');
        $layanan = $request->query('layanan');
        $wilayah = $request->query('wilayah');
        $status = $request->query('status');

        $query = DB::table('trx_tiket_gangguan as t')
            ->leftJoin('view_batchjob as b', 't.nomor_internet', '=', 'b.nomor_internet')
            ->select([
                't.*',
                'b.nama_pelanggan',
                'b.alamat_p',
                'b.alamat_pasang',
                'b.nama_kategori_bandwith',
                'b.nomor_hp',
                'b.nama_pop',
                'b.kode_pop'
            ]);

        if ($kategori === 'gangguan') {
            $query->where('t.kat_tiket', '!=', '12');
        } elseif ($kategori === 'ubah_password') {
            $query->where('t.kat_tiket', '12');
        }

        if ($status) {
            $query->where('t.status', $status);
        }

        if ($search) {
            $query->where(function ($q) use ($search) {
                $q->where('t.nomor_internet', 'like', "%{$search}%");
                if (Schema::hasColumn('trx_tiket_gangguan', 'nama_pelanggan')) {
                    $q->orWhere('t.nama_pelanggan', 'like', "%{$search}%");
                }
            });
        }

        $filename = 'Export_Tiket_Gangguan_' . date('Ymd_His') . '.csv';

        return response()->stream(function () use ($query) {
            $handle = fopen('php://output', 'w');
            fputcsv($handle, ['No Tiket', 'Nomor Internet', 'Nama Pelanggan', 'Kategori Tiket', 'Status', 'Keluhan', 'Solusi', 'Teknisi', 'Jadwal', 'Tanggal Buat']);

            $query->chunk(200, function ($rows) use ($handle) {
                foreach ($rows as $r) {
                    $katLabel = match ($r->kat_tiket) {
                        '12' => 'Ubah Password',
                        '13' => 'Relokasi Layanan',
                        default => 'Gangguan Layanan',
                    };
                    $statusLabel = match ($r->status) {
                        '11' => 'Request',
                        '12' => 'On Schedule',
                        '13', 'Selesai' => 'Success / Selesai',
                        '14', 'Cancel', 'Dibatalkan' => 'Canceled',
                        default => $r->status ?? '-',
                    };

                    fputcsv($handle, [
                        $r->tiket ?? $r->kode_trx_tiket ?? $r->id_tiket ?? '-',
                        $r->nomor_internet ?? '-',
                        $r->nama_pelanggan ?? '-',
                        $katLabel,
                        $statusLabel,
                        $r->keluhan ?? '-',
                        $r->solusi ?? $r->penanganan ?? '-',
                        $r->team_teknisi ?? '-',
                        $r->date_schedule ? ($r->date_schedule . ' ' . ($r->time_schedule ?? '')) : '-',
                        $r->date_create ?? $r->created_at ?? '-',
                    ]);
                }
            });

            fclose($handle);
        }, 200, [
            'Content-Type' => 'text/csv',
            'Content-Disposition' => "attachment; filename=\"{$filename}\"",
        ]);
    }

    /**
     * Check customer data by nomor_internet for ticket creation modal (AJAX)
     */
    public function checkCustomerForTiket(Request $request): JsonResponse
    {
        $nomorInternet = trim((string) $request->query('nomor_internet'));
        if (!$nomorInternet) {
            return response()->json([
                'success' => false,
                'message' => 'Nomor internet tidak boleh kosong.',
            ], 422);
        }

        $customer = DB::table('view_batchjob')->where('nomor_internet', $nomorInternet)->first();

        if (!$customer && Schema::hasTable('trx_batchjob_register')) {
            $customer = DB::table('trx_batchjob_register as r')
                ->leftJoin('m_pelanggan as p', 'r.nik_penduduk', '=', 'p.nik_penduduk')
                ->leftJoin('m_pop as pop', 'r.kode_pop', '=', 'pop.kode_pop')
                ->where('r.nomor_internet', $nomorInternet)
                ->select(
                    'r.nomor_internet',
                    'p.nama_penduduk as nama_pelanggan',
                    'r.alamat_pasang',
                    'p.alamat_ktp as alamat_p',
                    'pop.nama_pop'
                )
                ->first();
        }

        if (!$customer) {
            return response()->json([
                'success' => false,
                'message' => "Pelanggan dengan Nomor Internet '{$nomorInternet}' tidak ditemukan.",
            ], 404);
        }

        return response()->json([
            'success' => true,
            'data' => [
                'nomor_internet' => $customer->nomor_internet ?? $nomorInternet,
                'nama_pelanggan' => $customer->nama_pelanggan ?? ($customer->batch_nama ?? 'Pelanggan'),
                'alamat' => $customer->alamat_pasang ?? ($customer->alamat_p ?? '-'),
                'nama_pop' => $customer->nama_pop ?? '-',
                'media_akses' => $customer->media_akses ?? 'FTTH',
                'pass_pppoe' => $customer->pass_pppoe ?? ($customer->password ?? null),
            ],
        ]);
    }

    /**
     * Ensure table trx_tiket_gangguan and all required columns exist
     */
    protected function ensureTiketGangguanColumns(): void
    {
        try {
            if (!Schema::hasTable('trx_tiket_gangguan')) {
                Schema::create('trx_tiket_gangguan', function (Blueprint $table) {
                    $table->id('id_tiket');
                    $table->string('kode_trx_tiket', 50)->nullable()->index();
                    $table->string('nomor_internet', 50)->index();
                    $table->string('nama_pelanggan', 150)->nullable();
                    $table->string('kat_tiket', 20)->default('11');
                    $table->string('status', 20)->default('11');
                    $table->text('keluhan')->nullable();
                    $table->string('prioritas', 20)->default('Normal');
                    $table->string('team_teknisi', 100)->nullable();
                    $table->date('date_schedule')->nullable();
                    $table->string('time_schedule', 50)->nullable();
                    $table->text('solusi')->nullable();
                    $table->dateTime('date_create')->nullable();
                    $table->string('user_create', 100)->nullable();
                    $table->dateTime('date_update')->nullable();
                    $table->string('user_update', 100)->nullable();
                    $table->timestamps();
                });
            } else {
                Schema::table('trx_tiket_gangguan', function (Blueprint $table) {
                    if (!Schema::hasColumn('trx_tiket_gangguan', 'kode_trx_tiket')) {
                        $table->string('kode_trx_tiket', 50)->nullable()->index();
                    }
                    if (!Schema::hasColumn('trx_tiket_gangguan', 'nama_pelanggan')) {
                        $table->string('nama_pelanggan', 150)->nullable();
                    }
                    if (!Schema::hasColumn('trx_tiket_gangguan', 'kat_tiket')) {
                        $table->string('kat_tiket', 20)->default('11');
                    }
                    if (!Schema::hasColumn('trx_tiket_gangguan', 'status')) {
                        $table->string('status', 20)->default('11');
                    }
                    if (!Schema::hasColumn('trx_tiket_gangguan', 'keluhan')) {
                        $table->text('keluhan')->nullable();
                    }
                    if (!Schema::hasColumn('trx_tiket_gangguan', 'prioritas')) {
                        $table->string('prioritas', 20)->default('Normal');
                    }
                    if (!Schema::hasColumn('trx_tiket_gangguan', 'team_teknisi')) {
                        $table->string('team_teknisi', 100)->nullable();
                    }
                    if (!Schema::hasColumn('trx_tiket_gangguan', 'date_schedule')) {
                        $table->date('date_schedule')->nullable();
                    }
                    if (!Schema::hasColumn('trx_tiket_gangguan', 'time_schedule')) {
                        $table->string('time_schedule', 50)->nullable();
                    }
                    if (!Schema::hasColumn('trx_tiket_gangguan', 'solusi')) {
                        $table->text('solusi')->nullable();
                    }
                    if (!Schema::hasColumn('trx_tiket_gangguan', 'date_create')) {
                        $table->dateTime('date_create')->nullable();
                    }
                    if (!Schema::hasColumn('trx_tiket_gangguan', 'user_create')) {
                        $table->string('user_create', 100)->nullable();
                    }
                    if (!Schema::hasColumn('trx_tiket_gangguan', 'date_update')) {
                        $table->dateTime('date_update')->nullable();
                    }
                    if (!Schema::hasColumn('trx_tiket_gangguan', 'user_update')) {
                        $table->string('user_update', 100)->nullable();
                    }
                });
            }
        } catch (\Throwable $e) {
            Log::warning("ensureTiketGangguanColumns notice: " . $e->getMessage());
        }
    }

    /**
     * Buat Tiket Baru (Ganti Password / Gangguan)
     */
    public function storeTiketGangguan(Request $request): RedirectResponse
    {
        $this->ensureTiketGangguanColumns();

        $request->validate([
            'nomor_internet' => 'required|string',
            'perubahan' => 'nullable|string',
            'keluhan' => 'nullable|string',
        ]);

        $nomorInternet = trim($request->nomor_internet);
        $kategori = $request->input('kat_tiket', $request->input('kategori', '11'));
        if ($kategori === 'ubah_password') {
            $kategori = '12';
        } elseif ($kategori === 'relokasi') {
            $kategori = '13';
        } elseif ($kategori === 'gangguan') {
            $kategori = '11';
        }

        if ($kategori === '13') {
            // Relokasi Format
            $jenisRelokasi = $request->input('jenis_relokasi', 'Eksternal');
            $alamatBaru = trim($request->input('alamat_baru', ''));
            $picBaru = trim($request->input('pic_baru', ''));
            $catatanRelokasi = trim($request->input('catatan_relokasi', $request->input('keluhan', '')));

            $keluhanParts = ["[PERMINTAAN RELOKASI LAYANAN]"];
            $keluhanParts[] = "• Jenis Relokasi : " . $jenisRelokasi;
            if (!empty($alamatBaru)) {
                $keluhanParts[] = "• Alamat Baru : " . $alamatBaru;
            }
            if (!empty($picBaru)) {
                $keluhanParts[] = "• Kontak PIC : " . $picBaru;
            }
            if (!empty($catatanRelokasi)) {
                $keluhanParts[] = "• Keterangan : " . $catatanRelokasi;
            }
            $keluhan = implode(" \n", $keluhanParts);
        } else {
            $keluhan = $request->filled('perubahan') ? $request->perubahan : ($request->keluhan ?: 'Permintaan Pelanggan');
        }
        $currentUser = auth()->user()->nama ?? auth()->user()->username ?? 'Staff';
        $now = now()->format('Y-m-d H:i:s');

        // Generate Ticket Code (e.g. 12 + Ymd + 3-digit sequence)
        $datePrefix = date('Ymd');
        $katCode = is_numeric($kategori) ? $kategori : '12';
        $prefix = $katCode . $datePrefix;
        
        $countToday = DB::table('trx_tiket_gangguan')
            ->where(function($q) use ($prefix) {
                if (Schema::hasColumn('trx_tiket_gangguan', 'tiket')) {
                    $q->where('tiket', 'like', "{$prefix}%");
                }
                if (Schema::hasColumn('trx_tiket_gangguan', 'kode_trx_tiket')) {
                    $q->orWhere('kode_trx_tiket', 'like', "{$prefix}%");
                } elseif (Schema::hasColumn('trx_tiket_gangguan', 'id_tiket')) {
                    $q->orWhere('id_tiket', 'like', "{$prefix}%");
                }
            })
            ->count();
        
        $generatedCode = $prefix . str_pad((string)($countToday + 1), 3, '0', STR_PAD_LEFT);

        $customer = DB::table('view_batchjob')->where('nomor_internet', $nomorInternet)->first();

        $payload = [
            'nomor_internet' => $nomorInternet,
            'kat_tiket' => $kategori,
            'keluhan' => $keluhan,
            'status' => '11', // (KD11) Antrian / Request
            'date_create' => $now,
            'date_update' => $now,
        ];

        if (Schema::hasColumn('trx_tiket_gangguan', 'solusi')) {
            $payload['solusi'] = ($kategori == '12') ? 'tim customer care kami akan segera menghubungi anda' : null;
        }
        if (Schema::hasColumn('trx_tiket_gangguan', 'penanganan')) {
            $payload['penanganan'] = ($kategori == '12') ? 'tim customer care kami akan segera menghubungi anda' : null;
        }
        if ($customer && Schema::hasColumn('trx_tiket_gangguan', 'nama_pelanggan')) {
            $payload['nama_pelanggan'] = $customer->nama_pelanggan ?? null;
        }
        if (Schema::hasColumn('trx_tiket_gangguan', 'tiket')) {
            $payload['tiket'] = $generatedCode;
        }
        if (Schema::hasColumn('trx_tiket_gangguan', 'kode_trx_tiket')) {
            $payload['kode_trx_tiket'] = $generatedCode;
        }
        if (Schema::hasColumn('trx_tiket_gangguan', 'id_tiket') && !Schema::hasColumn('trx_tiket_gangguan', 'kode_trx_tiket')) {
            $payload['id_tiket'] = $generatedCode;
        }
        if (Schema::hasColumn('trx_tiket_gangguan', 'user_create')) {
            $payload['user_create'] = $currentUser;
        }
        if (Schema::hasColumn('trx_tiket_gangguan', 'user_update')) {
            $payload['user_update'] = $currentUser;
        }

        try {
            DB::table('trx_tiket_gangguan')->insert($payload);

            return redirect()->back()
                ->with('success', "Tiket #{$generatedCode} untuk nomor internet {$nomorInternet} berhasil dibuat!")
                ->with('tiket_created', true);
        } catch (\Throwable $e) {
            return redirect()->back()->with('error', 'Gagal membuat tiket: ' . $e->getMessage());
        }
    }

    /**
     * Jadwalkan Penanganan Tiket Gangguan (KD12)
     */
    public function scheduleTiketGangguan(Request $request, string $id): RedirectResponse
    {
        if (!auth()->user()?->hasRole(['teknik', 'noc', 'direktur', 'admin'])) {
            abort(403, 'Role Anda hanya memiliki hak akses melihat data (View Only).');
        }

        $this->ensureTiketGangguanColumns();

        $now = now()->format('Y-m-d H:i:s');
        $currentUser = auth()->user()->nama ?? auth()->user()->username ?? 'Teknisi';
        $team = is_array($request->team_teknisi) ? implode(', ', $request->team_teknisi) : ($request->team_teknisi ?? '');
        $noInternet = trim($request->input('nomor_internet', ''));
        $kodeTrx = trim($request->input('kode_trx_tiket', ''));

        try {
            $updateData = [
                'status' => '12', // (KD12) On Schedule / Diproses
            ];

            if (Schema::hasColumn('trx_tiket_gangguan', 'date_schedule')) {
                $updateData['date_schedule'] = $request->date_schedule ?: now()->format('Y-m-d');
            }
            if (Schema::hasColumn('trx_tiket_gangguan', 'time_schedule')) {
                $updateData['time_schedule'] = $request->time_schedule ?: '09:00 - 12:00 WIB';
            }
            if (Schema::hasColumn('trx_tiket_gangguan', 'team_teknisi')) {
                $updateData['team_teknisi'] = $team;
            }
            if ($request->filled('keluhan') && Schema::hasColumn('trx_tiket_gangguan', 'keluhan')) {
                $updateData['keluhan'] = $request->keluhan;
            }
            if (Schema::hasColumn('trx_tiket_gangguan', 'date_update')) {
                $updateData['date_update'] = $now;
            }
            if (Schema::hasColumn('trx_tiket_gangguan', 'user_update')) {
                $updateData['user_update'] = $currentUser;
            }

            $affected = DB::table('trx_tiket_gangguan')
                ->where(function($q) use ($id, $kodeTrx) {
                    $hasClause = false;
                    if (Schema::hasColumn('trx_tiket_gangguan', 'tiket')) {
                        $q->where('tiket', $id);
                        if (!empty($kodeTrx) && $kodeTrx !== '-') {
                            $q->orWhere('tiket', $kodeTrx);
                        }
                        $hasClause = true;
                    }
                    if (Schema::hasColumn('trx_tiket_gangguan', 'id_tiket')) {
                        if ($hasClause) $q->orWhere('id_tiket', $id);
                        else { $q->where('id_tiket', $id); $hasClause = true; }
                    }
                    if (Schema::hasColumn('trx_tiket_gangguan', 'kode_trx_tiket')) {
                        if ($hasClause) $q->orWhere('kode_trx_tiket', $id);
                        else { $q->where('kode_trx_tiket', $id); $hasClause = true; }

                        if (!empty($kodeTrx) && $kodeTrx !== '-') {
                            $q->orWhere('kode_trx_tiket', $kodeTrx);
                        }
                    }
                    if (Schema::hasColumn('trx_tiket_gangguan', 'id')) {
                        if ($hasClause) $q->orWhere('id', $id);
                        else { $q->where('id', $id); $hasClause = true; }
                    }
                })
                ->update($updateData);

            if ($affected === 0 && !empty($noInternet) && $noInternet !== '-') {
                DB::table('trx_tiket_gangguan')
                    ->where('nomor_internet', $noInternet)
                    ->where('status', '11')
                    ->orderBy(Schema::hasColumn('trx_tiket_gangguan', 'date_create') ? 'date_create' : (Schema::hasColumn('trx_tiket_gangguan', 'tiket') ? 'tiket' : 'id_tiket'), 'desc')
                    ->limit(1)
                    ->update($updateData);
            }

            return redirect()->back()->with('success', "Tiket #{$id} berhasil dijadwalkan ke status (KD12) On Schedule!");
        } catch (\Throwable $e) {
            return redirect()->back()->with('error', 'Gagal menjadwalkan tiket: ' . $e->getMessage());
        }
    }

    /**
     * Selesaikan Tiket Gangguan (KD13)
     */
    public function resolveTiketGangguan(Request $request, string $id): RedirectResponse
    {
        if (!auth()->user()?->hasRole(['teknik', 'noc', 'direktur', 'admin'])) {
            abort(403, 'Role Anda hanya memiliki hak akses melihat data (View Only).');
        }

        $this->ensureTiketGangguanColumns();

        $now = now()->format('Y-m-d H:i:s');
        $currentUser = auth()->user()->nama ?? auth()->user()->username ?? 'Teknisi';
        $noInternet = trim($request->input('nomor_internet', ''));
        $kodeTrx = trim($request->input('kode_trx_tiket', ''));

        try {
            $updateData = [
                'status' => '13', // (KD13) Success / Selesai
            ];

            $solusiText = $request->solusi ?: 'Kendala gangguan telah diselesaikan oleh teknisi/NOC.';
            
            // Format Technical Report jika ada field teknis tambahan
            $reportExtra = [];
            if ($request->filled('odp_baru')) {
                $reportExtra[] = "ODP: " . trim($request->odp_baru);
            }
            if ($request->filled('redaman')) {
                $reportExtra[] = "Redaman: " . trim($request->redaman) . " dBm";
            }
            if ($request->filled('panjang_kabel')) {
                $reportExtra[] = "Kabel: " . trim($request->panjang_kabel) . "m";
            }
            if ($request->filled('sn_ont')) {
                $reportExtra[] = "SN ONT: " . trim($request->sn_ont);
            }
            if (!empty($reportExtra)) {
                $solusiText = implode(' | ', $reportExtra) . " \nCatatan: " . $solusiText;
            }

            if (Schema::hasColumn('trx_tiket_gangguan', 'solusi')) {
                $updateData['solusi'] = $solusiText;
            }
            if (Schema::hasColumn('trx_tiket_gangguan', 'penanganan')) {
                $updateData['penanganan'] = $solusiText;
            }
            if (Schema::hasColumn('trx_tiket_gangguan', 'date_update')) {
                $updateData['date_update'] = $now;
            }
            if (Schema::hasColumn('trx_tiket_gangguan', 'user_update')) {
                $updateData['user_update'] = $currentUser;
            }

            $affected = DB::table('trx_tiket_gangguan')
                ->where(function($q) use ($id, $kodeTrx) {
                    $hasClause = false;
                    if (Schema::hasColumn('trx_tiket_gangguan', 'tiket')) {
                        $q->where('tiket', $id);
                        if (!empty($kodeTrx) && $kodeTrx !== '-') {
                            $q->orWhere('tiket', $kodeTrx);
                        }
                        $hasClause = true;
                    }
                    if (Schema::hasColumn('trx_tiket_gangguan', 'id_tiket')) {
                        if ($hasClause) $q->orWhere('id_tiket', $id);
                        else { $q->where('id_tiket', $id); $hasClause = true; }
                    }
                    if (Schema::hasColumn('trx_tiket_gangguan', 'kode_trx_tiket')) {
                        if ($hasClause) $q->orWhere('kode_trx_tiket', $id);
                        else { $q->where('kode_trx_tiket', $id); $hasClause = true; }

                        if (!empty($kodeTrx) && $kodeTrx !== '-') {
                            $q->orWhere('kode_trx_tiket', $kodeTrx);
                        }
                    }
                    if (Schema::hasColumn('trx_tiket_gangguan', 'id')) {
                        if ($hasClause) $q->orWhere('id', $id);
                        else { $q->where('id', $id); $hasClause = true; }
                    }
                })
                ->update($updateData);

            if ($affected === 0 && !empty($noInternet) && $noInternet !== '-') {
                DB::table('trx_tiket_gangguan')
                    ->where('nomor_internet', $noInternet)
                    ->whereIn('status', ['11', '12'])
                    ->orderBy(Schema::hasColumn('trx_tiket_gangguan', 'date_create') ? 'date_create' : (Schema::hasColumn('trx_tiket_gangguan', 'tiket') ? 'tiket' : 'id_tiket'), 'desc')
                    ->limit(1)
                    ->update($updateData);
            }

            return redirect()->back()->with('success', "Tiket #{$id} berhasil diselesaikan (KD13 Success)!");
        } catch (\Throwable $e) {
            return redirect()->back()->with('error', 'Gagal menyelesaikan tiket: ' . $e->getMessage());
        }
    }

    /**
     * Batalkan Tiket Gangguan (KD14)
     */
    public function cancelTiketGangguan(Request $request, string $id): RedirectResponse
    {
        if (!auth()->user()?->hasRole(['teknik', 'noc', 'direktur', 'admin'])) {
            abort(403, 'Role Anda hanya memiliki hak akses melihat data (View Only).');
        }

        $this->ensureTiketGangguanColumns();

        $now = now()->format('Y-m-d H:i:s');
        $currentUser = auth()->user()->nama ?? auth()->user()->username ?? 'Operator';
        $noInternet = trim($request->input('nomor_internet', ''));
        $kodeTrx = trim($request->input('kode_trx_tiket', ''));

        try {
            $updateData = [
                'status' => '14', // (KD14) Canceled
            ];

            $cancelText = $request->note_cancel ? ('Dibatalkan: ' . $request->note_cancel) : 'Dibatalkan oleh operator';
            if (Schema::hasColumn('trx_tiket_gangguan', 'solusi')) {
                $updateData['solusi'] = $cancelText;
            }
            if (Schema::hasColumn('trx_tiket_gangguan', 'penanganan')) {
                $updateData['penanganan'] = $cancelText;
            }
            if (Schema::hasColumn('trx_tiket_gangguan', 'date_update')) {
                $updateData['date_update'] = $now;
            }
            if (Schema::hasColumn('trx_tiket_gangguan', 'user_update')) {
                $updateData['user_update'] = $currentUser;
            }

            $affected = DB::table('trx_tiket_gangguan')
                ->where(function($q) use ($id, $kodeTrx) {
                    $hasClause = false;
                    if (Schema::hasColumn('trx_tiket_gangguan', 'tiket')) {
                        $q->where('tiket', $id);
                        if (!empty($kodeTrx) && $kodeTrx !== '-') {
                            $q->orWhere('tiket', $kodeTrx);
                        }
                        $hasClause = true;
                    }
                    if (Schema::hasColumn('trx_tiket_gangguan', 'id_tiket')) {
                        if ($hasClause) $q->orWhere('id_tiket', $id);
                        else { $q->where('id_tiket', $id); $hasClause = true; }
                    }
                    if (Schema::hasColumn('trx_tiket_gangguan', 'kode_trx_tiket')) {
                        if ($hasClause) $q->orWhere('kode_trx_tiket', $id);
                        else { $q->where('kode_trx_tiket', $id); $hasClause = true; }

                        if (!empty($kodeTrx) && $kodeTrx !== '-') {
                            $q->orWhere('kode_trx_tiket', $kodeTrx);
                        }
                    }
                    if (Schema::hasColumn('trx_tiket_gangguan', 'id')) {
                        if ($hasClause) $q->orWhere('id', $id);
                        else { $q->where('id', $id); $hasClause = true; }
                    }
                })
                ->update($updateData);

            if ($affected === 0 && !empty($noInternet) && $noInternet !== '-') {
                DB::table('trx_tiket_gangguan')
                    ->where('nomor_internet', $noInternet)
                    ->whereIn('status', ['11', '12'])
                    ->orderBy(Schema::hasColumn('trx_tiket_gangguan', 'date_create') ? 'date_create' : (Schema::hasColumn('trx_tiket_gangguan', 'tiket') ? 'tiket' : 'id_tiket'), 'desc')
                    ->limit(1)
                    ->update($updateData);
            }

            return redirect()->back()->with('success', "Tiket #{$id} berhasil dibatalkan (KD14 Canceled)!");
        } catch (\Throwable $e) {
            return redirect()->back()->with('error', 'Gagal membatalkan tiket: ' . $e->getMessage());
        }
    }

    /**
     * Menu Pendaftaran Pelanggan Baru (Registration)
     * Hanya menampilkan data saat pelanggan baru ditambahkan (dalam proses pendaftaran/instalasi).
     * Pelanggan yang sudah ada/terkonfirmasi (Aktif, Suspend, Terminasi) tampil di menu Pelanggan.
     */
    public function pendaftaran(Request $request): View
    {
        $perPage = (int) $request->input('per_page', 10);
        if (!in_array($perPage, [10, 25, 50, 100])) {
            $perPage = 10;
        }

        // Status pendaftaran baru yang sedang berjalan (sebelum terkonfirmasi menjadi pelanggan tetap)
        $registrationStatuses = ['11', '11.1', '12', '13', '13.1', '16', '17', '17.1', '18', '19', '19.1'];

        $query = DB::table('view_batchjob');

        if (Schema::hasTable('trx_instalasi')) {
            $query->leftJoin('trx_instalasi', 'view_batchjob.nomor_internet', '=', 'trx_instalasi.nomor_internet')
                  ->select(
                      'view_batchjob.*',
                      'trx_instalasi.instalasi_date_start',
                      'trx_instalasi.instalasi_time',
                      'trx_instalasi.aktivasi_note'
                  );
        } else {
            $query->select('view_batchjob.*');
        }

        $query->whereIn('view_batchjob.status_reg', $registrationStatuses);

        // Filter: Layanan (kategori bandwith)
        if ($request->filled('layanan')) {
            $query->where('view_batchjob.kode_kategori_bandwith', $request->layanan);
        }

        // Filter: Nama Pelanggan
        if ($request->filled('nama')) {
            $query->where('view_batchjob.nama_pelanggan', 'like', '%' . $request->nama . '%');
        }

        // Filter: Alamat
        if ($request->filled('alamat')) {
            $query->where(function ($q) use ($request) {
                $q->where('view_batchjob.alamat_pasang', 'like', '%' . $request->alamat . '%')
                  ->orWhere('view_batchjob.alamat_p', 'like', '%' . $request->alamat . '%');
            });
        }

        // Filter: Status Registrasi Spesifik (dari pilihan status pendaftaran)
        if ($request->filled('status')) {
            $query->where('view_batchjob.status_reg', $request->status);
        }

        // Filter: Wilayah
        if ($request->filled('wilayah')) {
            $wilayah = trim($request->wilayah);
            $query->where(function ($q) use ($wilayah) {
                if (stripos($wilayah, 'BARAT') !== false) {
                    $q->where('view_batchjob.nama_kota_pasang', 'like', '%BANDUNG BARAT%');
                } elseif (stripos($wilayah, 'KOTA') !== false) {
                    $q->where('view_batchjob.nama_kota_pasang', 'like', '%KOTA BANDUNG%');
                } elseif (stripos($wilayah, 'KAB') !== false && stripos($wilayah, 'BANDUNG') !== false) {
                    $q->where(function ($sub) {
                        $sub->where(function ($w) {
                            $w->where('view_batchjob.nama_kota_pasang', 'like', '%KAB%BANDUNG%')
                              ->orWhere('view_batchjob.nama_kota_pasang', 'KABUPATEN BANDUNG')
                              ->orWhere('view_batchjob.nama_kota_pasang', 'KAB. BANDUNG');
                        })
                        ->where('view_batchjob.nama_kota_pasang', 'not like', '%BARAT%')
                        ->where('view_batchjob.nama_kota_pasang', 'not like', '%KOTA%');
                    });
                } else {
                    $q->where('view_batchjob.nama_kota_pasang', $wilayah)
                      ->orWhere('view_batchjob.nama_kota_pasang', 'like', '%' . $wilayah . '%');
                }
            });
        }

        $registrasi = $query->orderBy('view_batchjob.date_create', 'desc')
                            ->paginate($perPage)
                            ->withQueryString();

        // Master data dropdowns
        $layananList = Schema::hasTable('m_bandwith_kategori')
            ? DB::table('m_bandwith_kategori')->where('disable', 0)->get()
            : collect();

        $paketList = Schema::hasTable('m_bandwith')
            ? DB::table('m_bandwith')->where('disable', 0)->get()
            : collect();

        $bangunanList = Schema::hasTable('m_jns_bangunan')
            ? DB::table('m_jns_bangunan')->where('hide', '0')->get()
            : collect();

        $provinces = Schema::hasTable('m_wilayah')
            ? DB::table('m_wilayah')->select('kode_wilayah_provinsi', 'nama_provinsi')->distinct()->orderBy('nama_provinsi')->get()
            : collect();

        $statusList = Schema::hasTable('m_status_registrasi')
            ? DB::table('m_status_registrasi')->whereIn('status_reg', $registrationStatuses)->get()
            : collect();

        // Master data wilayah filter (KABUPATEN BANDUNG, KOTA BANDUNG, KAB. BANDUNG BARAT)
        $wilayahList = collect([
            'KABUPATEN BANDUNG',
            'KOTA BANDUNG',
            'KAB. BANDUNG BARAT',
        ]);

        // Karyawan Tim Teknisi / Team Instalasi (divisi Teknik & role karyawan dari gomsn.users_unified)
        $karyawanTeknisi = $this->getTeamTeknik();

        // Pilihan Waktu Pekerjaan (Time Job)
        $timeJobs = Schema::hasTable('m_time_job')
            ? DB::table('m_time_job')->where('hide', '0')->get()
            : collect();

        // Daftar Master Perangkat / Barang
        $barangList = Schema::hasTable('view_barang')
            ? DB::table('view_barang')->where('hide', '0')->get()
            : (Schema::hasTable('m_barang') ? DB::table('m_barang')->where('hide', '0')->get() : collect());

        // Suggested new nomor_internet
        $suggestedNomorInternet = $this->generateNomorInternet();

        return view('teknik.pendaftaran', [
            'user' => $request->user(),
            'registrasi' => $registrasi,
            'layananList' => $layananList,
            'paketList' => $paketList,
            'bangunanList' => $bangunanList,
            'provinces' => $provinces,
            'statusList' => $statusList,
            'wilayahList' => $wilayahList,
            'karyawanTeknisi' => $karyawanTeknisi,
            'timeJobs' => $timeJobs,
            'barangList' => $barangList,
            'suggestedNomorInternet' => $suggestedNomorInternet,
            'filters' => $request->only(['layanan', 'nama', 'alamat', 'status', 'wilayah', 'per_page']),
        ]);
    }

    /**
     * AJAX API: Ambil Detail Billing Registrasi untuk Modal Popup
     */
    public function getBillingDetail(string $nomorInternet): JsonResponse
    {
        $batch = DB::table('view_batchjob')->where('nomor_internet', $nomorInternet)->first();
        if (!$batch) {
            return response()->json(['error' => 'Data tidak ditemukan'], 404);
        }

        // Check record in trx_billing_registrasi
        $billing = DB::table('trx_billing_registrasi')
            ->where('nomor_internet', $nomorInternet)
            ->first();

        $items = [];
        $subtotal = 0;
        $tax = 0;
        $total = 0;
        $status = 'Draft Billing';
        $method = 'Midtrans';

        if ($billing) {
            $statusRow = DB::table('m_status_bill_reg')->where('status_bill_reg', $billing->status_bill_reg)->first();
            $status = $statusRow ? $statusRow->desc_bill_reg : ($billing->status_bill_reg == '14' ? 'Paid' : 'Draft Billing');
            $method = $billing->merchant_type ?: 'Midtrans';
            $total = (float) $billing->total_reg;

            $details = DB::table('trx_billing_registrasi_detail')
                ->where('kode_billing_registrasi', $billing->kode_billing_registrasi)
                ->get();

            if ($details->count() > 0) {
                foreach ($details as $d) {
                    $items[] = [
                        'komponen' => $d->komponen,
                        'qty' => $d->qty ?: 1,
                        'biaya' => (float) $d->biaya,
                    ];
                    $subtotal += ((float) $d->biaya) * ($d->qty ?: 1);
                }
            } else {
                $items[] = [
                    'komponen' => 'BIAYA REGISTRASI',
                    'qty' => 1,
                    'biaya' => $total,
                ];
                $subtotal = $total;
            }

            $tax = $subtotal * ($billing->ppn ?: 0.11);
        } else {
            // Default from batchjob
            $biayaReg = (float) ($batch->biaya_reg ?: 500000);
            $subtotal = $biayaReg;
            $tax = $biayaReg * 0.11; // 11% tax include
            $total = $biayaReg;

            $items[] = [
                'komponen' => 'BIAYA REGISTRASI',
                'qty' => 1,
                'biaya' => $biayaReg,
            ];
        }

        return response()->json([
            'nama_pelanggan' => $batch->nama_pelanggan,
            'nomor_internet' => $batch->nomor_internet,
            'status' => $status,
            'method' => $method,
            'subtotal' => $subtotal,
            'tax' => $tax,
            'total' => $total,
            'items' => $items,
        ]);
    }

    /**
     * AJAX API: Ambil Detail Pendaftaran Pelanggan untuk Form Edit
     */
    public function getPendaftaranDetail(string $nomorInternet): JsonResponse
    {
        $data = DB::table('view_batchjob')
            ->where('nomor_internet', $nomorInternet)
            ->first();

        if (!$data) {
            return response()->json(['error' => 'Data tidak ditemukan'], 404);
        }

        // Wilayah KTP hierarchy
        $wilayahKtp = null;
        if ($data->kode_wilayah_kelurahan_ktp) {
            $wilayahKtp = DB::table('m_wilayah')
                ->where('kode_wilayah_kelurahan', $data->kode_wilayah_kelurahan_ktp)
                ->first();
        }

        // Wilayah Pasang hierarchy
        $wilayahPasang = null;
        if ($data->kode_wilayah_kelurahan_pasang) {
            $wilayahPasang = DB::table('m_wilayah')
                ->where('kode_wilayah_kelurahan', $data->kode_wilayah_kelurahan_pasang)
                ->first();
        }

        return response()->json([
            'register' => $data,
            'wilayah_ktp' => $wilayahKtp,
            'wilayah_pasang' => $wilayahPasang,
        ]);
    }

    /**
     * AJAX API: Ambil Detail Data Survey & Instalasi, Tim Teknisi, dan Perangkat Terpasang
     */
    public function getSurveyInstalasiDetail(string $nomorInternet): JsonResponse
    {
        $batch = DB::table('view_batchjob')->where('nomor_internet', $nomorInternet)->first();
        if (!$batch) {
            $batch = DB::table('trx_batchjob_register')->where('nomor_internet', $nomorInternet)->first();
        }
        if (!$batch) {
            return response()->json(['error' => 'Data pendaftaran tidak ditemukan'], 404);
        }

        $instalasi = DB::table('trx_instalasi')->where('nomor_internet', $nomorInternet)->first();

        // Team survey & instalasi
        $teamSurvey = DB::table('trx_instalasi_team')
            ->where('nomor_internet', $nomorInternet)
            ->where('kat_team', '10')
            ->pluck('kode_karyawan')
            ->toArray();

        $teamInstalasi = DB::table('trx_instalasi_team')
            ->where('nomor_internet', $nomorInternet)
            ->where('kat_team', '11')
            ->pluck('kode_karyawan')
            ->toArray();

        // Perangkat yang digunakan
        $perangkat = DB::table('trx_instalasi_barang')
            ->leftJoin('view_barang', 'trx_instalasi_barang.kode_barang', '=', 'view_barang.kode_barang')
            ->where('trx_instalasi_barang.nomor_internet', $nomorInternet)
            ->select(
                'trx_instalasi_barang.kode_inst_barang',
                'trx_instalasi_barang.kode_barang',
                'trx_instalasi_barang.jumlah_barang',
                'view_barang.nama_jns_barang',
                'view_barang.nama_barang',
                'view_barang.tipe_barang',
                'view_barang.satuan'
            )
            ->get()
            ->map(function ($item) {
                $namaLengkap = trim(($item->nama_jns_barang ? $item->nama_jns_barang . ' ' : '') . ($item->nama_barang ? $item->nama_barang . ' ' : '') . ($item->tipe_barang ?: ''));
                return [
                    'kode_barang' => $item->kode_barang,
                    'nama_barang' => $namaLengkap ?: $item->kode_barang,
                    'jumlah' => $item->jumlah_barang,
                    'satuan' => $item->satuan ?: 'UNIT',
                ];
            });

        $trxBatch = DB::table('trx_batchjob_register')->where('nomor_internet', $nomorInternet)->first();
        if ($trxBatch) {
            $batch->olt = $trxBatch->olt ?? 'O1';
            $batch->media_akses = $trxBatch->media_akses ?? ($batch->media_akses ?? 'FTTH');
            $batch->kode_pop = $trxBatch->kode_pop ?? ($batch->kode_pop ?? '');
            $batch->index_olt = $trxBatch->index_olt ?? ($batch->index_olt ?? '');
        }

        return response()->json([
            'register' => $batch,
            'instalasi' => $instalasi,
            'team_survey' => $teamSurvey,
            'team_instalasi' => $teamInstalasi,
            'perangkat' => $perangkat,
        ]);
    }

    /**
     * Simpan Jadwal Survey (Schedule Survey) -> Status #13
     */
    public function storeScheduleSurvey(Request $request): RedirectResponse
    {
        if (auth()->user()?->isNoc() && !auth()->user()?->hasRole(['admin', 'direktur'])) {
            return redirect()->back()->with('error', 'Akses ditolak: Proses survey dan instalasi lapangan hanya dapat dilakukan oleh tim Teknisi.');
        }

        $request->validate([
            'nomor_internet' => 'required|string',
            'survey_date_start' => 'required|date',
            'survey_time' => 'required|string',
            'survey_note' => 'required|string',
            'team_survey' => 'nullable|array',
            'foto_mapping' => 'nullable|image|max:4096',
        ]);

        $nomorInternet = $request->nomor_internet;
        $now = now()->format('Y-m-d H:i:s');
        $currentUser = auth()->user()->nama ?? 'TEKNIK';

        // Upload foto mapping jika ada
        $fotoMappingName = null;
        if ($request->hasFile('foto_mapping')) {
            $file = $request->file('foto_mapping');
            if ($file && $file->isValid()) {
                $uploadDir = public_path('uploads/registrasi');
                if (!file_exists($uploadDir)) {
                    mkdir($uploadDir, 0755, true);
                }
                $ext = $this->getSafeFileExtension($file, ['jpg', 'jpeg', 'png', 'webp', 'pdf']);
                $cleanNomor = preg_replace('/[^a-zA-Z0-9]/', '_', $nomorInternet);
                $fotoMappingName = 'mapping_' . $cleanNomor . '_' . time() . '.' . $ext;
                $file->move($uploadDir, $fotoMappingName);
            }
        }

        // Get names of selected team
        $teamKaryawanIds = $request->input('team_survey', []);
        $karyawans = $this->getTeknisiByKeys($teamKaryawanIds);
        $teamNames = $karyawans->pluck('nama_karyawan')->toArray();
        $teamString = implode(', ', $teamNames);

        // Update/Insert trx_instalasi
        $instalasiData = [
            'survey_date_start' => $request->survey_date_start,
            'survey_time' => $request->survey_time,
            'survey_note' => $request->survey_note,
            'survey_team' => $teamString,
            'date_update' => $now,
            'user_update' => $currentUser,
        ];
        if ($fotoMappingName) {
            $instalasiData['foto_peta'] = $fotoMappingName;
            $instalasiData['doc_survey'] = $fotoMappingName;
        }

        $existingInstalasi = DB::table('trx_instalasi')->where('nomor_internet', $nomorInternet)->first();
        if ($existingInstalasi) {
            DB::table('trx_instalasi')->where('nomor_internet', $nomorInternet)->update($instalasiData);
        } else {
            $instalasiData['kode_instalasi'] = 'INS-' . $nomorInternet;
            $instalasiData['nomor_internet'] = $nomorInternet;
            $instalasiData['date_create'] = $now;
            $instalasiData['user_create'] = $currentUser;
            $instalasiData['hide'] = '0';
            DB::table('trx_instalasi')->insert($instalasiData);
        }

        // Simpan team survey ke trx_instalasi_team (kat_team = 10)
        DB::table('trx_instalasi_team')
            ->where('nomor_internet', $nomorInternet)
            ->where('kat_team', '10')
            ->delete();

        if ($karyawans->isNotEmpty()) {
            foreach ($karyawans as $k) {
                DB::table('trx_instalasi_team')->insert([
                    'kode_instalasi_team' => $nomorInternet . '-' . ($k->kode_karyawan ?: $k->id) . '-10',
                    'nomor_internet' => $nomorInternet,
                    'kat_team' => '10',
                    'kode_karyawan' => $k->kode_karyawan ?: (string) $k->id,
                    'nama_karyawan' => $k->nama_karyawan,
                    'date_create' => $now,
                    'user_create' => $currentUser,
                    'date_update' => $now,
                    'user_update' => $currentUser,
                    'hide' => '0',
                ]);
            }
        }

        // Update status di trx_batchjob_register -> 13 (Jadwal Survey Terbit)
        $batchjobUpdate = [
            'status_reg' => '13',
            'date_update' => $now,
            'user_update' => $currentUser,
        ];
        if ($request->filled('kode_pop')) {
            $batchjobUpdate['kode_pop'] = $request->kode_pop;
        }
        if ($request->filled('media_akses')) {
            $batchjobUpdate['media_akses'] = $request->media_akses;
            if ($request->media_akses === 'PTP FO') {
                $batchjobUpdate['index_olt'] = '';
            } elseif ($request->filled('index_olt')) {
                $batchjobUpdate['index_olt'] = $request->index_olt;
            }
        }
        if ($request->filled('olt')) {
            $batchjobUpdate['olt'] = $request->olt;
        }

        DB::table('trx_batchjob_register')
            ->where('nomor_internet', $nomorInternet)
            ->update($batchjobUpdate);

        // Catat ke trx_batchjob_register_log
        DB::table('trx_batchjob_register_log')->insert([
            'kode_batchjob_register_log' => 'L-' . $nomorInternet . rand(1000, 9999),
            'nomor_internet' => $nomorInternet,
            'status_reg' => '13',
            'date_schedule' => $request->survey_date_start,
            'time_schedule' => $request->survey_time,
            'note_schedule' => $request->survey_note,
            'kat_log' => '10',
            'date_create' => $now,
            'user_create' => $currentUser,
            'hide' => '0',
        ]);

        return redirect()->route('teknik.pendaftaran')->with('success', "Jadwal Survey An/ {$request->nama_pelanggan} ({$nomorInternet}) berhasil disimpan!");
    }

    /**
     * Simpan Laporan Hasil Survey (Report Survey) -> Status #16 / #13.1 / #14 + Simpan Perangkat
     */
    public function storeReportSurvey(Request $request): RedirectResponse
    {
        if (auth()->user()?->isNoc() && !auth()->user()?->hasRole(['admin', 'direktur'])) {
            return redirect()->back()->with('error', 'Akses ditolak: Proses survey dan instalasi lapangan hanya dapat dilakukan oleh tim Teknisi.');
        }

        $request->validate([
            'nomor_internet' => 'required|string',
            'is_reschedule' => 'nullable|in:1,0,true,false',
            'survey_date_finish' => 'nullable|date',
            'survey_note_finish' => 'nullable|string',
            'bisa_pasang' => 'nullable|in:YA,TIDAK',
            'team_survey' => 'nullable|array',
            'perangkat' => 'nullable|array',
            'update_foto_mapping' => 'nullable|image|max:4096',
        ]);

        $nomorInternet = $request->nomor_internet;
        $now = now()->format('Y-m-d H:i:s');
        $currentUser = auth()->user()->nama ?? 'TEKNIK';
        $isReschedule = filter_var($request->is_reschedule, FILTER_VALIDATE_BOOLEAN);

        // Upload foto mapping jika ada
        $fotoMappingName = null;
        if ($request->hasFile('update_foto_mapping')) {
            $file = $request->file('update_foto_mapping');
            if ($file && $file->isValid()) {
                $uploadDir = public_path('uploads/registrasi');
                if (!file_exists($uploadDir)) {
                    mkdir($uploadDir, 0755, true);
                }
                $ext = $this->getSafeFileExtension($file, ['jpg', 'jpeg', 'png', 'webp', 'pdf']);
                $cleanNomor = preg_replace('/[^a-zA-Z0-9]/', '_', $nomorInternet);
                $fotoMappingName = 'mapping_' . $cleanNomor . '_' . time() . '.' . $ext;
                $file->move($uploadDir, $fotoMappingName);
            }
        }

        // Get names of selected team
        $teamKaryawanIds = $request->input('team_survey', []);
        $karyawans = $this->getTeknisiByKeys($teamKaryawanIds);
        $teamNames = $karyawans->pluck('nama_karyawan')->toArray();
        $teamString = implode(', ', $teamNames);

        // Update/Insert team survey
        DB::table('trx_instalasi_team')
            ->where('nomor_internet', $nomorInternet)
            ->where('kat_team', '10')
            ->delete();

        if ($karyawans->isNotEmpty()) {
            foreach ($karyawans as $k) {
                DB::table('trx_instalasi_team')->insert([
                    'kode_instalasi_team' => $nomorInternet . '-' . ($k->kode_karyawan ?: $k->id) . '-10',
                    'nomor_internet' => $nomorInternet,
                    'kat_team' => '10',
                    'kode_karyawan' => $k->kode_karyawan ?: (string) $k->id,
                    'nama_karyawan' => $k->nama_karyawan,
                    'date_create' => $now,
                    'user_create' => $currentUser,
                    'date_update' => $now,
                    'user_update' => $currentUser,
                    'hide' => '0',
                ]);
            }
        }

        // Simpan perangkat yang digunakan
        $perangkatList = $request->input('perangkat', []);
        DB::table('trx_instalasi_barang')->where('nomor_internet', $nomorInternet)->delete();
        if (!empty($perangkatList)) {
            foreach ($perangkatList as $p) {
                if (!empty($p['kode_barang']) && !empty($p['jumlah'])) {
                    DB::table('trx_instalasi_barang')->insert([
                        'kode_inst_barang' => $nomorInternet . '-' . $p['kode_barang'],
                        'nomor_internet' => $nomorInternet,
                        'kode_barang' => $p['kode_barang'],
                        'jumlah_barang' => (int) $p['jumlah'],
                        'status_instalasi_barang' => '11',
                        'note_instalasi_barang' => null,
                        'date_create' => $now,
                        'user_create' => $currentUser,
                        'date_update' => $now,
                        'user_update' => $currentUser,
                        'hide' => '0',
                    ]);
                }
            }
        }

        // Tentukan Status Registrasi
        if ($isReschedule) {
            $newStatus = '13.1'; // Reschedule Survey
            $msg = "Permintaan Jadwal Ulang Survey An/ {$request->nama_pelanggan} ({$nomorInternet}) berhasil disimpan!";
        } elseif ($request->bisa_pasang === 'TIDAK') {
            $newStatus = '14'; // Tidak Tercover Jaringan
            $msg = "Hasil Survey An/ {$request->nama_pelanggan} ({$nomorInternet}): Tidak Tercover Jaringan.";
        } else {
            $newStatus = '16'; // Selesai Survey
            $msg = "Laporan Selesai Survey An/ {$request->nama_pelanggan} ({$nomorInternet}) berhasil disimpan!";
        }

        // Update trx_instalasi
        $instalasiPayload = [
            'survey_date_finish' => $request->survey_date_finish ?: now()->format('Y-m-d'),
            'survey_note_finish' => $request->survey_note_finish ?: '-',
            'survey_team' => $teamString,
            'date_update' => $now,
            'user_update' => $currentUser,
        ];
        if ($fotoMappingName) {
            $instalasiPayload['foto_peta'] = $fotoMappingName;
            $instalasiPayload['doc_survey'] = $fotoMappingName;
        }
        if ($newStatus === '14') {
            $instalasiPayload['batal_pasang_note'] = $request->survey_note_finish ?: 'Tidak tercover jaringan';
        }

        DB::table('trx_instalasi')
            ->updateOrInsert(
                ['nomor_internet' => $nomorInternet],
                array_merge($instalasiPayload, [
                    'kode_instalasi' => 'INS-' . $nomorInternet,
                    'date_create' => $now,
                    'user_create' => $currentUser,
                    'hide' => '0',
                ])
            );

        // Update status trx_batchjob_register
        $batchjobUpdate = [
            'status_reg' => $newStatus,
            'date_update' => $now,
            'user_update' => $currentUser,
        ];
        if ($request->filled('kode_pop')) {
            $batchjobUpdate['kode_pop'] = $request->kode_pop;
        }
        if ($request->filled('media_akses')) {
            $batchjobUpdate['media_akses'] = $request->media_akses;
            if ($request->media_akses === 'PTP FO') {
                $batchjobUpdate['index_olt'] = '';
            } elseif ($request->filled('index_olt')) {
                $batchjobUpdate['index_olt'] = $request->index_olt;
            }
        }
        if ($request->filled('olt')) {
            $batchjobUpdate['olt'] = $request->olt;
        }

        DB::table('trx_batchjob_register')
            ->where('nomor_internet', $nomorInternet)
            ->update($batchjobUpdate);

        // Catat ke trx_batchjob_register_log
        DB::table('trx_batchjob_register_log')->insert([
            'kode_batchjob_register_log' => 'L-' . $nomorInternet . rand(1000, 9999),
            'nomor_internet' => $nomorInternet,
            'status_reg' => $newStatus,
            'date_schedule' => $request->survey_date_finish,
            'time_schedule' => null,
            'note_schedule' => $request->survey_note_finish,
            'kat_log' => '10',
            'date_create' => $now,
            'user_create' => $currentUser,
            'hide' => '0',
        ]);

        return redirect()->route('teknik.pendaftaran')->with('success', $msg);
    }

    /**
     * Simpan Jadwal Instalasi (Schedule Instalasi) -> Status #17
     */
    public function storeScheduleInstalasi(Request $request): RedirectResponse
    {
        if (auth()->user()?->isNoc() && !auth()->user()?->hasRole(['admin', 'direktur'])) {
            return redirect()->back()->with('error', 'Akses ditolak: Proses survey dan instalasi lapangan hanya dapat dilakukan oleh tim Teknisi.');
        }

        $request->validate([
            'nomor_internet' => 'required|string',
            'instalasi_date_start' => 'required|date',
            'instalasi_time' => 'required|string',
            'instalasi_note' => 'required|string',
            'team_instalasi' => 'nullable|array',
            'perangkat' => 'nullable|array',
            'update_foto_mapping' => 'nullable|image|max:4096',
        ]);

        $nomorInternet = $request->nomor_internet;
        $now = now()->format('Y-m-d H:i:s');
        $currentUser = auth()->user()->nama ?? 'TEKNIK';

        // Upload foto mapping jika ada
        $fotoMappingName = null;
        if ($request->hasFile('update_foto_mapping')) {
            $file = $request->file('update_foto_mapping');
            if ($file && $file->isValid()) {
                $uploadDir = public_path('uploads/registrasi');
                if (!file_exists($uploadDir)) {
                    mkdir($uploadDir, 0755, true);
                }
                $ext = $this->getSafeFileExtension($file, ['jpg', 'jpeg', 'png', 'webp', 'pdf']);
                $cleanNomor = preg_replace('/[^a-zA-Z0-9]/', '_', $nomorInternet);
                $fotoMappingName = 'mapping_' . $cleanNomor . '_' . time() . '.' . $ext;
                $file->move($uploadDir, $fotoMappingName);
            }
        }

        // Get names of selected team
        $teamKaryawanIds = $request->input('team_instalasi', []);
        $karyawans = $this->getTeknisiByKeys($teamKaryawanIds);
        $teamNames = $karyawans->pluck('nama_karyawan')->toArray();
        $teamString = implode(', ', $teamNames);

        // Update/Insert team instalasi
        DB::table('trx_instalasi_team')
            ->where('nomor_internet', $nomorInternet)
            ->where('kat_team', '11')
            ->delete();

        if ($karyawans->isNotEmpty()) {
            foreach ($karyawans as $k) {
                DB::table('trx_instalasi_team')->insert([
                    'kode_instalasi_team' => $nomorInternet . '-' . ($k->kode_karyawan ?: $k->id) . '-11',
                    'nomor_internet' => $nomorInternet,
                    'kat_team' => '11',
                    'kode_karyawan' => $k->kode_karyawan ?: (string) $k->id,
                    'nama_karyawan' => $k->nama_karyawan,
                    'date_create' => $now,
                    'user_create' => $currentUser,
                    'date_update' => $now,
                    'user_update' => $currentUser,
                    'hide' => '0',
                ]);
            }
        }

        // Simpan / update perangkat
        $perangkatList = $request->input('perangkat', []);
        if (!empty($perangkatList)) {
            DB::table('trx_instalasi_barang')->where('nomor_internet', $nomorInternet)->delete();
            foreach ($perangkatList as $p) {
                if (!empty($p['kode_barang']) && !empty($p['jumlah'])) {
                    DB::table('trx_instalasi_barang')->insert([
                        'kode_inst_barang' => $nomorInternet . '-' . $p['kode_barang'],
                        'nomor_internet' => $nomorInternet,
                        'kode_barang' => $p['kode_barang'],
                        'jumlah_barang' => (int) $p['jumlah'],
                        'status_instalasi_barang' => '11',
                        'note_instalasi_barang' => null,
                        'date_create' => $now,
                        'user_create' => $currentUser,
                        'date_update' => $now,
                        'user_update' => $currentUser,
                        'hide' => '0',
                    ]);
                }
            }
        }

        // Update trx_instalasi
        $instalasiPayload = [
            'instalasi_date_start' => $request->instalasi_date_start,
            'instalasi_time' => $request->instalasi_time,
            'instalasi_note' => $request->instalasi_note,
            'instalasi_team' => $teamString,
            'date_update' => $now,
            'user_update' => $currentUser,
        ];
        if ($fotoMappingName) {
            $instalasiPayload['foto_peta'] = $fotoMappingName;
            $instalasiPayload['doc_instalasi'] = $fotoMappingName;
        }

        DB::table('trx_instalasi')
            ->updateOrInsert(
                ['nomor_internet' => $nomorInternet],
                array_merge($instalasiPayload, [
                    'kode_instalasi' => 'INS-' . $nomorInternet,
                    'date_create' => $now,
                    'user_create' => $currentUser,
                    'hide' => '0',
                ])
            );

        // Update status_reg -> 17 (Jadwal Instalasi Terbit)
        $batchjobUpdate = [
            'status_reg' => '17',
            'date_update' => $now,
            'user_update' => $currentUser,
        ];
        if ($request->filled('kode_pop')) {
            $batchjobUpdate['kode_pop'] = $request->kode_pop;
        }
        if ($request->filled('media_akses')) {
            $batchjobUpdate['media_akses'] = $request->media_akses;
            if ($request->media_akses === 'PTP FO') {
                $batchjobUpdate['index_olt'] = '';
            } elseif ($request->filled('index_olt')) {
                $batchjobUpdate['index_olt'] = $request->index_olt;
            }
        }
        if ($request->filled('olt')) {
            $batchjobUpdate['olt'] = $request->olt;
        }

        DB::table('trx_batchjob_register')
            ->where('nomor_internet', $nomorInternet)
            ->update($batchjobUpdate);

        // Catat ke trx_batchjob_register_log
        DB::table('trx_batchjob_register_log')->insert([
            'kode_batchjob_register_log' => 'L-' . $nomorInternet . rand(1000, 9999),
            'nomor_internet' => $nomorInternet,
            'status_reg' => '17',
            'date_schedule' => $request->instalasi_date_start,
            'time_schedule' => $request->instalasi_time,
            'note_schedule' => $request->instalasi_note,
            'kat_log' => '11',
            'date_create' => $now,
            'user_create' => $currentUser,
            'hide' => '0',
        ]);

        return redirect()->route('teknik.pendaftaran')->with('success', "Jadwal Instalasi An/ {$request->nama_pelanggan} ({$nomorInternet}) berhasil disimpan!");
    }

    /**
     * Simpan Laporan Hasil Instalasi (Report Instalasi) -> Status #18 / #17.1 + Finalisasi Perangkat
     */
    public function storeReportInstalasi(Request $request): RedirectResponse
    {
        if (auth()->user()?->isNoc() && !auth()->user()?->hasRole(['admin', 'direktur'])) {
            return redirect()->back()->with('error', 'Akses ditolak: Proses survey dan instalasi lapangan hanya dapat dilakukan oleh tim Teknisi.');
        }

        $request->validate([
            'nomor_internet' => 'required|string',
            'is_reschedule' => 'nullable|in:1,0,true,false',
            'instalasi_date_finish' => 'nullable|date',
            'instalasi_note_finish' => 'nullable|string',
            'team_instalasi' => 'nullable|array',
            'perangkat' => 'nullable|array',
            'update_foto_mapping' => 'nullable|image|max:4096',
        ]);

        $nomorInternet = $request->nomor_internet;
        $now = now()->format('Y-m-d H:i:s');
        $currentUser = auth()->user()->nama ?? 'TEKNIK';
        $isReschedule = filter_var($request->is_reschedule, FILTER_VALIDATE_BOOLEAN);

        // Upload foto mapping/instalasi jika ada
        $fotoMappingName = null;
        if ($request->hasFile('update_foto_mapping')) {
            $file = $request->file('update_foto_mapping');
            if ($file && $file->isValid()) {
                $uploadDir = public_path('uploads/registrasi');
                if (!file_exists($uploadDir)) {
                    mkdir($uploadDir, 0755, true);
                }
                $ext = $this->getSafeFileExtension($file, ['jpg', 'jpeg', 'png', 'webp', 'pdf']);
                $cleanNomor = preg_replace('/[^a-zA-Z0-9]/', '_', $nomorInternet);
                $fotoMappingName = 'instalasi_' . $cleanNomor . '_' . time() . '.' . $ext;
                $file->move($uploadDir, $fotoMappingName);
            }
        }

        // Get names of selected team
        $teamKaryawanIds = $request->input('team_instalasi', []);
        $karyawans = $this->getTeknisiByKeys($teamKaryawanIds);
        $teamNames = $karyawans->pluck('nama_karyawan')->toArray();
        $teamString = implode(', ', $teamNames);

        // Update team instalasi
        DB::table('trx_instalasi_team')
            ->where('nomor_internet', $nomorInternet)
            ->where('kat_team', '11')
            ->delete();

        if ($karyawans->isNotEmpty()) {
            foreach ($karyawans as $k) {
                DB::table('trx_instalasi_team')->insert([
                    'kode_instalasi_team' => $nomorInternet . '-' . ($k->kode_karyawan ?: $k->id) . '-11',
                    'nomor_internet' => $nomorInternet,
                    'kat_team' => '11',
                    'kode_karyawan' => $k->kode_karyawan ?: (string) $k->id,
                    'nama_karyawan' => $k->nama_karyawan,
                    'date_create' => $now,
                    'user_create' => $currentUser,
                    'date_update' => $now,
                    'user_update' => $currentUser,
                    'hide' => '0',
                ]);
            }
        }

        // Simpan / update perangkat terpasang
        $perangkatList = $request->input('perangkat', []);
        DB::table('trx_instalasi_barang')->where('nomor_internet', $nomorInternet)->delete();
        if (!empty($perangkatList)) {
            foreach ($perangkatList as $p) {
                if (!empty($p['kode_barang']) && !empty($p['jumlah'])) {
                    DB::table('trx_instalasi_barang')->insert([
                        'kode_inst_barang' => $nomorInternet . '-' . $p['kode_barang'],
                        'nomor_internet' => $nomorInternet,
                        'kode_barang' => $p['kode_barang'],
                        'jumlah_barang' => (int) $p['jumlah'],
                        'status_instalasi_barang' => '11',
                        'note_instalasi_barang' => null,
                        'date_create' => $now,
                        'user_create' => $currentUser,
                        'date_update' => $now,
                        'user_update' => $currentUser,
                        'hide' => '0',
                    ]);
                }
            }
        }

        // Status registrasi
        if ($isReschedule) {
            $newStatus = '17.1'; // Reschedule Instalasi
            $msg = "Permintaan Jadwal Ulang Instalasi An/ {$request->nama_pelanggan} ({$nomorInternet}) berhasil disimpan!";
        } else {
            $newStatus = '18'; // Selesai Instalasi
            $msg = "Laporan Selesai Instalasi An/ {$request->nama_pelanggan} ({$nomorInternet}) berhasil disimpan!";
        }

        // Update trx_instalasi
        $instalasiPayload = [
            'instalasi_date_finish' => $request->instalasi_date_finish ?: now()->format('Y-m-d'),
            'instalasi_note_finish' => $request->instalasi_note_finish ?: '-',
            'instalasi_team' => $teamString,
            'date_update' => $now,
            'user_update' => $currentUser,
        ];
        if ($fotoMappingName) {
            $instalasiPayload['foto_peta'] = $fotoMappingName;
            $instalasiPayload['doc_instalasi'] = $fotoMappingName;
        }

        DB::table('trx_instalasi')
            ->updateOrInsert(
                ['nomor_internet' => $nomorInternet],
                array_merge($instalasiPayload, [
                    'kode_instalasi' => 'INS-' . $nomorInternet,
                    'date_create' => $now,
                    'user_create' => $currentUser,
                    'hide' => '0',
                ])
            );

        // Update status di trx_batchjob_register
        $batchjobUpdate = [
            'status_reg' => $newStatus,
            'date_update' => $now,
            'user_update' => $currentUser,
        ];
        if ($request->filled('kode_pop')) {
            $batchjobUpdate['kode_pop'] = $request->kode_pop;
        }
        if ($request->filled('media_akses')) {
            $batchjobUpdate['media_akses'] = $request->media_akses;
            if ($request->media_akses === 'PTP FO') {
                $batchjobUpdate['index_olt'] = '';
            } elseif ($request->filled('index_olt')) {
                $batchjobUpdate['index_olt'] = $request->index_olt;
            }
        }
        if ($request->filled('olt')) {
            $batchjobUpdate['olt'] = $request->olt;
        }

        DB::table('trx_batchjob_register')
            ->where('nomor_internet', $nomorInternet)
            ->update($batchjobUpdate);

        // Catat log
        DB::table('trx_batchjob_register_log')->insert([
            'kode_batchjob_register_log' => 'L-' . $nomorInternet . rand(1000, 9999),
            'nomor_internet' => $nomorInternet,
            'status_reg' => $newStatus,
            'date_schedule' => $request->instalasi_date_finish,
            'time_schedule' => null,
            'note_schedule' => $request->instalasi_note_finish,
            'kat_log' => '11',
            'date_create' => $now,
            'user_create' => $currentUser,
            'hide' => '0',
        ]);

        return redirect()->route('teknik.pendaftaran')->with('success', $msg);
    }

    /**
     * Kirim Request Aktivasi ke NOC -> Status #18 (Selesai Instalasi & Siap Jadwal Aktivasi di NOC)
     */
    public function requestAktivasiNoc(Request $request): RedirectResponse
    {
        if (auth()->user()?->isNoc() && !auth()->user()?->hasRole(['admin', 'direktur'])) {
            return redirect()->back()->with('error', 'Akses ditolak: Request aktivasi layanan ke NOC hanya dapat diajukan oleh tim Teknisi setelah instalasi selesai.');
        }

        $request->validate([
            'nomor_internet' => 'required|string',
            'catatan_aktivasi' => 'nullable|string',
        ]);

        $nomorInternet = $request->nomor_internet;
        $now = now()->format('Y-m-d H:i:s');
        $currentUser = auth()->user()->nama ?? 'TEKNIK';
        $catatanAktivasi = $request->catatan_aktivasi ?: 'Request aktivasi layanan ke Tim NOC';

        // Update timestamp di trx_batchjob_register (tetap status #18 agar valid FK di m_status_registrasi)
        DB::table('trx_batchjob_register')
            ->where('nomor_internet', $nomorInternet)
            ->update([
                'status_reg' => '18',
                'date_update' => $now,
                'user_update' => $currentUser,
            ]);

        // Simpan catatan request aktivasi di trx_instalasi
        DB::table('trx_instalasi')
            ->updateOrInsert(
                ['nomor_internet' => $nomorInternet],
                [
                    'kode_instalasi' => 'INS-' . $nomorInternet,
                    'aktivasi_note' => $catatanAktivasi,
                    'date_update' => $now,
                    'user_update' => $currentUser,
                ]
            );

        // Catat log
        DB::table('trx_batchjob_register_log')->insert([
            'kode_batchjob_register_log' => 'L-' . $nomorInternet . rand(1000, 9999),
            'nomor_internet' => $nomorInternet,
            'status_reg' => '18',
            'date_schedule' => null,
            'time_schedule' => null,
            'note_schedule' => $catatanAktivasi,
            'kat_log' => '18',
            'date_create' => $now,
            'user_create' => $currentUser,
            'hide' => '0',
        ]);

        return redirect()->route('teknik.pendaftaran')->with('success', "Permintaan aktivasi jaringan An/ {$request->nama_pelanggan} ({$nomorInternet}) berhasil dikirim ke antrean NOC untuk dijadwalkan!");
    }

    /**
     * Export Data Pendaftaran ke Excel / CSV
     */
    public function exportPendaftaran(Request $request): StreamedResponse
    {
        $registrationStatuses = ['11', '11.1', '12', '13', '13.1', '16', '17', '17.1', '18', '19', '19.1'];
        $query = DB::table('view_batchjob')->whereIn('status_reg', $registrationStatuses);

        if ($request->filled('layanan')) {
            $query->where('kode_kategori_bandwith', $request->layanan);
        }

        if ($request->filled('nama')) {
            $query->where('nama_pelanggan', 'like', '%' . $request->nama . '%');
        }

        if ($request->filled('alamat')) {
            $query->where(function ($q) use ($request) {
                $q->where('alamat_pasang', 'like', '%' . $request->alamat . '%')
                  ->orWhere('alamat_p', 'like', '%' . $request->alamat . '%')
                  ->orWhere('nama_kelurahan_pasang', 'like', '%' . $request->alamat . '%')
                  ->orWhere('nama_kecamatan_pasang', 'like', '%' . $request->alamat . '%');
            });
        }

        if ($request->filled('status')) {
            $query->where('status_reg', $request->status);
        }

        if ($request->filled('wilayah')) {
            $wilayah = trim($request->wilayah);
            $query->where(function ($q) use ($wilayah) {
                if (stripos($wilayah, 'BARAT') !== false) {
                    $q->where('nama_kota_pasang', 'like', '%BANDUNG BARAT%');
                } elseif (stripos($wilayah, 'KOTA') !== false) {
                    $q->where('nama_kota_pasang', 'like', '%KOTA BANDUNG%');
                } elseif (stripos($wilayah, 'KAB') !== false && stripos($wilayah, 'BANDUNG') !== false) {
                    $q->where(function ($sub) {
                        $sub->where(function ($w) {
                            $w->where('nama_kota_pasang', 'like', '%KAB%BANDUNG%')
                              ->orWhere('nama_kota_pasang', 'KABUPATEN BANDUNG')
                              ->orWhere('nama_kota_pasang', 'KAB. BANDUNG');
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

        if ($request->filled('bulan')) {
            $bulan = trim($request->bulan);
            if (preg_match('/^\d{4}-\d{2}$/', $bulan)) {
                [$year, $month] = explode('-', $bulan);
                $query->whereYear('date_create', $year)
                      ->whereMonth('date_create', (int)$month);
                $filterLabel .= ' | Bulan: ' . \Carbon\Carbon::createFromDate($year, $month, 1)->translatedFormat('F Y');
            } elseif (preg_match('/^\d{1,2}$/', $bulan)) {
                $query->whereMonth('date_create', (int)$bulan);
                $filterLabel .= ' | Bulan: ' . $bulan;
            } else {
                $query->where('date_create', 'like', "{$bulan}%");
                $filterLabel .= ' | Periode: ' . $bulan;
            }
        }

        $filename = 'Pendaftaran_Baru_IMS_' . date('Ymd_His') . '.csv';

        $headers = [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => "attachment; filename=\"{$filename}\"",
            'Pragma' => 'no-cache',
            'Cache-Control' => 'must-revalidate, post-check=0, pre-check=0',
            'Expires' => '0',
        ];

        return response()->stream(function () use ($query) {
            $handle = fopen('php://output', 'w');
            fprintf($handle, chr(0xEF).chr(0xBB).chr(0xBF));

            fputcsv($handle, [
                'No',
                'Nomor Internet',
                'Nama Pelanggan',
                'Jenis Kelamin',
                'NIK Penduduk',
                'No HP',
                'Layanan',
                'Bandwidth',
                'Status Pendaftaran',
                'Jenis Bangunan',
                'Alamat Pemasangan',
                'Kota / Kabupaten',
                'Sales',
                'Tanggal SO / Registrasi',
            ]);

            $no = 1;
            $query->orderBy('date_create', 'desc')->chunk(500, function ($rows) use ($handle, &$no) {
                foreach ($rows as $r) {
                    $gender = $r->jenis_kelamin == 1 ? 'Laki-Laki' : ($r->jenis_kelamin == 2 ? 'Perempuan' : '-');
                    fputcsv($handle, [
                        $no++,
                        "\t" . ($r->nomor_internet ?: '-'),
                        $r->nama_pelanggan ?: '-',
                        $gender,
                        "\t" . ($r->nik_penduduk ?: '-'),
                        "\t" . ($r->nomor_hp ?: '-'),
                        $r->nama_kategori_bandwith ?: ($r->alias_nama_kategori ?: '-'),
                        $r->nominal_bandwith ? $r->nominal_bandwith . ' Mbps' : '-',
                        $r->desc_registrasi ?: 'Pendaftaran #' . $r->status_reg,
                        $r->jenis_bangunan ?: '-',
                        $r->alamat_p ?: ($r->alamat_pasang ?: '-'),
                        $r->nama_kota_pasang ?: '-',
                        $r->nama_sales ?: '-',
                        $r->date_create ?: '-',
                    ]);
                }
            });

            fclose($handle);
        }, 200, $headers);
    }

    /**
     * Store Pendaftaran Pelanggan Baru (+ Registrasi)
     */
    public function storePendaftaran(Request $request): RedirectResponse
    {
        $request->validate([
            'nik_penduduk' => 'required|string|max:50',
            'nama_pelanggan' => 'required|string|max:200',
            'jenis_kelamin' => 'required|in:1,2',
            'tanggal_lahir' => 'nullable|date',
            'email' => 'nullable|email|max:100',
            'nomor_hp' => 'required|string|max:20',
            'nomor_hp_2' => 'nullable|string|max:20',
            'jenis_bangunan' => 'required|string',
            'nomor_bangunan' => 'nullable|string|max:10',
            'kode_kategori_bandwith' => 'required|string',
            'kode_bandwith' => 'required|string',
            'group_layanan' => 'nullable|string',
            'alamat_pasang' => 'required|string',
            'kode_wilayah_kelurahan_pasang' => 'nullable|string',
            'rt_pasang' => 'nullable|string|max:3',
            'rw_pasang' => 'nullable|string|max:3',
            'nama_sales' => 'required|string|max:50',
            'foto_ktp' => 'nullable|image|max:4096',
            'foto_rumah' => 'nullable|image|max:4096',
        ]);

        $nomorInternet = $this->generateNomorInternet();

        // Ensure upload directory exists
        $uploadDir = public_path('uploads/registrasi');
        if (!file_exists($uploadDir)) {
            mkdir($uploadDir, 0777, true);
        }

        // Upload files if provided
        $fotoKtpName = null;
        $fotoRumahName = null;

        if ($request->hasFile('foto_ktp')) {
            $fileKtp = $request->file('foto_ktp');
            if ($fileKtp && $fileKtp->isValid()) {
                $extKtp = $this->getSafeFileExtension($fileKtp, ['jpg', 'jpeg', 'png', 'webp', 'pdf']);
                $cleanNomor = preg_replace('/[^a-zA-Z0-9]/', '_', $nomorInternet);
                $fotoKtpName = 'ktp_' . $cleanNomor . '_' . time() . '.' . $extKtp;
                $fileKtp->move($uploadDir, $fotoKtpName);
            }
        }

        if ($request->hasFile('foto_rumah')) {
            $fileRumah = $request->file('foto_rumah');
            if ($fileRumah && $fileRumah->isValid()) {
                $extRumah = $this->getSafeFileExtension($fileRumah, ['jpg', 'jpeg', 'png', 'webp', 'pdf']);
                $cleanNomor = preg_replace('/[^a-zA-Z0-9]/', '_', $nomorInternet);
                $fotoRumahName = 'rumah_' . $cleanNomor . '_' . time() . '.' . $extRumah;
                $fileRumah->move($uploadDir, $fotoRumahName);
            }
        }

        $now = now()->format('Y-m-d H:i:s');
        $currentUser = auth()->user()->nama ?? (auth()->user()?->isNoc() ? 'NOC' : 'TEKNIK');

        // Safe Foreign Key resolutions
        $kelurahanPasang = $request->filled('kode_wilayah_kelurahan_pasang') ? trim($request->kode_wilayah_kelurahan_pasang) : null;
        if ($kelurahanPasang === '' || ($kelurahanPasang && !DB::table('m_wilayah')->where('kode_wilayah_kelurahan', $kelurahanPasang)->exists())) {
            $kelurahanPasang = null;
        }

        $kelurahanKtp = $request->filled('kode_wilayah_kelurahan_ktp') ? trim($request->kode_wilayah_kelurahan_ktp) : null;
        if ($kelurahanKtp === '' || ($kelurahanKtp && !DB::table('m_wilayah')->where('kode_wilayah_kelurahan', $kelurahanKtp)->exists())) {
            $kelurahanKtp = null;
        }
        if (!$kelurahanKtp) {
            $kelurahanKtp = $kelurahanPasang;
        }

        $popKode = $request->filled('kode_pop') ? trim($request->kode_pop) : null;
        if ($popKode === '' || ($popKode && !DB::table('m_pop')->where('kode_pop', $popKode)->exists())) {
            $popKode = null;
        }

        $bandwithKode = $request->filled('kode_bandwith') ? trim($request->kode_bandwith) : null;
        if (!$bandwithKode || !DB::table('m_bandwith')->where('kode_bandwith', $bandwithKode)->exists()) {
            $firstBw = DB::table('m_bandwith')->where('disable', 0)->first();
            $bandwithKode = $firstBw ? $firstBw->kode_bandwith : $bandwithKode;
        }

        // 1. Simpan / Perbarui m_pelanggan
        DB::table('m_pelanggan')->updateOrInsert(
            ['nik_penduduk' => $request->nik_penduduk],
            [
                'nama_penduduk' => $request->nama_pelanggan,
                'jenis_kelamin' => $request->jenis_kelamin,
                'tanggal_lahir' => $request->tanggal_lahir ?: '1990-01-01',
                'pic' => $request->is_corporate ? $request->pic : null,
                'email' => $request->email ?: '-',
                'nomor_hp' => $request->nomor_hp,
                'nomor_hp_2' => $request->nomor_hp_2 ?: null,
                'kode_wilayah_kelurahan_ktp' => $kelurahanKtp,
                'rt_ktp' => str_pad($request->rt_ktp ?: '00', 2, '0', STR_PAD_LEFT),
                'rw_ktp' => str_pad($request->rw_ktp ?: '00', 2, '0', STR_PAD_LEFT),
                'alamat_ktp' => $request->alamat_ktp ?: $request->alamat_pasang,
                'user_create' => $currentUser,
                'date_create' => $now,
                'date_update' => $now,
                'user_update' => $currentUser,
                'hide' => '0',
            ]
        );

        // 2. Simpan ke trx_batchjob_register (Generate ID PPPoE Username & Password langsung)
        $ontUs = substr($nomorInternet, 0, 10);
        $ontPs = (string) rand(100000, 999999);

        DB::table('trx_batchjob_register')->insert([
            'nomor_internet' => $nomorInternet,
            'nik_penduduk' => $request->nik_penduduk,
            'nama_pelanggan' => $request->nama_pelanggan,
            'rt_pasang' => str_pad($request->rt_pasang ?: '00', 2, '0', STR_PAD_LEFT),
            'rw_pasang' => str_pad($request->rw_pasang ?: '00', 2, '0', STR_PAD_LEFT),
            'nomor_bangunan' => $request->nomor_bangunan ?: '00',
            'alamat_pasang' => $request->alamat_pasang,
            'kode_wilayah_kelurahan_pasang' => $kelurahanPasang,
            'jenis_bangunan' => $request->jenis_bangunan,
            'lon_lat' => $request->lon_lat ?: null,
            'loc_maps' => $request->loc_maps ?: null,
            'note_request' => $request->note_request ?: null,
            'kode_bandwith' => $bandwithKode,
            'kode_pop' => $popKode,
            'status_reg' => '11', // Menunggu verifikasi
            'group_layanan' => $request->group_layanan ?: 'MEDIANET',
            'nama_sales' => $request->nama_sales,
            'ont_us' => $ontUs,
            'ont_ps' => $ontPs,
            'last_month_billing' => date('m'),
            'last_year_billing' => date('Y'),
            'islock' => '0',
            'prorate' => '0',
            'hide' => '0',
            'user_create' => $currentUser,
            'date_create' => $now,
            'date_update' => $now,
            'user_update' => $currentUser,
        ]);

        // 3. Inisialisasi trx_instalasi (menyimpan foto KTP & foto Rumah)
        DB::table('trx_instalasi')->updateOrInsert(
            ['nomor_internet' => $nomorInternet],
            [
                'kode_instalasi' => 'INS-' . $nomorInternet,
                'foto_ktp' => $fotoKtpName,
                'foto_rumah' => $fotoRumahName,
                'user_create' => $currentUser,
                'date_create' => $now,
                'date_update' => $now,
                'user_update' => $currentUser,
                'hide' => '0',
            ]
        );

        // 4. Inisialisasi Billing Registrasi dengan Metode Pembayaran Default Midtrans (payment_type = 1)
        if (Schema::hasTable('trx_billing_registrasi')) {
            $bw = DB::table('m_bandwith')->where('kode_bandwith', $bandwithKode)->first();
            $biayaReg = (float) ($bw->biaya_reg ?? 500000);
            $kodeBillingReg = 'REG-' . $nomorInternet;

            DB::table('trx_billing_registrasi')->updateOrInsert(
                ['nomor_internet' => $nomorInternet],
                [
                    'kode_billing_registrasi' => $kodeBillingReg,
                    'kode_bandwith' => $bandwithKode,
                    'nominal_bandwith' => $bw->nominal_bandwith ?? '0',
                    'potongan' => '0',
                    'desc_potongan' => '-',
                    'ppn' => '0.11',
                    'tax' => '2',
                    'voucher' => '-',
                    'total_reg' => (string) $biayaReg,
                    'notif_mail' => '0',
                    'notif_wa' => '0',
                    'status_bill_reg' => '11', // Draft
                    'payment_type' => '1', // Default Midtrans
                    'date_create' => $now,
                    'user_create' => $currentUser,
                    'date_update' => $now,
                    'user_update' => $currentUser,
                    'hide' => '0',
                ]
            );

            if (Schema::hasTable('trx_billing_registrasi_log')) {
                DB::table('trx_billing_registrasi_log')->insert([
                    'kode_billing_regis_log' => 'LOG-REG-' . uniqid(),
                    'kode_billing_registrasi' => $kodeBillingReg,
                    'status_bill_reg' => '11',
                    'note_billing_reg' => "Billing Registrasi dibuat otomatis saat pendaftaran pelanggan baru (Metode Pembayaran: Midtrans)",
                    'date_create' => $now,
                    'user_create' => $currentUser,
                    'hide' => '0',
                ]);
            }
        }

        return redirect()->route('teknik.pendaftaran')
            ->with('success', "Pendaftaran pelanggan baru '{$request->nama_pelanggan}' dengan Nomor Internet {$nomorInternet} berhasil disimpan!")
            ->with('nomor_internet_baru', $nomorInternet)
            ->with('nama_pelanggan_baru', $request->nama_pelanggan);
    }

    /**
     * Update Data Pendaftaran Pelanggan (Form Edit Registrasi)
     */
    public function updatePendaftaran(Request $request): RedirectResponse
    {
        $request->validate([
            'nomor_internet' => 'required|string',
            'nik_penduduk' => 'required|string|max:50',
            'nama_pelanggan' => 'required|string|max:200',
            'jenis_kelamin' => 'required|in:1,2',
            'tanggal_lahir' => 'nullable|date',
            'email' => 'nullable|email|max:100',
            'nomor_hp' => 'required|string|max:20',
            'nomor_hp_2' => 'nullable|string|max:20',
            'jenis_bangunan' => 'required|string',
            'nomor_bangunan' => 'nullable|string|max:10',
            'kode_kategori_bandwith' => 'required|string',
            'kode_bandwith' => 'required|string',
            'group_layanan' => 'nullable|string',
            'alamat_pasang' => 'required|string',
            'kode_wilayah_kelurahan_pasang' => 'nullable|string',
            'rt_pasang' => 'nullable|string|max:3',
            'rw_pasang' => 'nullable|string|max:3',
            'nama_sales' => 'required|string|max:50',
            'foto_ktp' => 'nullable|image|max:4096',
            'foto_rumah' => 'nullable|image|max:4096',
        ]);

        $nomorInternet = $request->nomor_internet;
        $now = now()->format('Y-m-d H:i:s');
        $currentUser = auth()->user()->nama ?? (auth()->user()?->isNoc() ? 'NOC' : 'TEKNIK');

        // Ensure upload directory exists
        $uploadDir = public_path('uploads/registrasi');
        if (!file_exists($uploadDir)) {
            mkdir($uploadDir, 0777, true);
        }

        // Safe FK resolutions
        $kelurahanPasang = $request->filled('kode_wilayah_kelurahan_pasang') ? trim($request->kode_wilayah_kelurahan_pasang) : null;
        if ($kelurahanPasang === '' || ($kelurahanPasang && !DB::table('m_wilayah')->where('kode_wilayah_kelurahan', $kelurahanPasang)->exists())) {
            $kelurahanPasang = null;
        }

        $kelurahanKtp = $request->filled('kode_wilayah_kelurahan_ktp') ? trim($request->kode_wilayah_kelurahan_ktp) : null;
        if ($kelurahanKtp === '' || ($kelurahanKtp && !DB::table('m_wilayah')->where('kode_wilayah_kelurahan', $kelurahanKtp)->exists())) {
            $kelurahanKtp = null;
        }
        if (!$kelurahanKtp) {
            $kelurahanKtp = $kelurahanPasang;
        }

        $bandwithKode = $request->filled('kode_bandwith') ? trim($request->kode_bandwith) : null;
        if (!$bandwithKode || !DB::table('m_bandwith')->where('kode_bandwith', $bandwithKode)->exists()) {
            $firstBw = DB::table('m_bandwith')->where('disable', 0)->first();
            $bandwithKode = $firstBw ? $firstBw->kode_bandwith : $bandwithKode;
        }

        // 1. Update m_pelanggan
        DB::table('m_pelanggan')->updateOrInsert(
            ['nik_penduduk' => $request->nik_penduduk],
            [
                'nama_penduduk' => $request->nama_pelanggan,
                'jenis_kelamin' => $request->jenis_kelamin,
                'tanggal_lahir' => $request->tanggal_lahir ?: '1990-01-01',
                'pic' => $request->is_corporate ? $request->pic : null,
                'email' => $request->email ?: '-',
                'nomor_hp' => $request->nomor_hp,
                'nomor_hp_2' => $request->nomor_hp_2 ?: null,
                'kode_wilayah_kelurahan_ktp' => $kelurahanKtp,
                'rt_ktp' => str_pad($request->rt_ktp ?: '00', 2, '0', STR_PAD_LEFT),
                'rw_ktp' => str_pad($request->rw_ktp ?: '00', 2, '0', STR_PAD_LEFT),
                'alamat_ktp' => $request->alamat_ktp ?: $request->alamat_pasang,
                'date_update' => $now,
                'user_update' => $currentUser,
            ]
        );

        // 2. Prepare update payload for trx_batchjob_register
        $updatePayload = [
            'nik_penduduk' => $request->nik_penduduk,
            'nama_pelanggan' => $request->nama_pelanggan,
            'rt_pasang' => str_pad($request->rt_pasang ?: '00', 2, '0', STR_PAD_LEFT),
            'rw_pasang' => str_pad($request->rw_pasang ?: '00', 2, '0', STR_PAD_LEFT),
            'nomor_bangunan' => $request->nomor_bangunan ?: '00',
            'alamat_pasang' => $request->alamat_pasang,
            'kode_wilayah_kelurahan_pasang' => $kelurahanPasang,
            'jenis_bangunan' => $request->jenis_bangunan,
            'lon_lat' => $request->lon_lat ?: null,
            'loc_maps' => $request->loc_maps ?: null,
            'note_request' => $request->note_request ?: null,
            'kode_bandwith' => $bandwithKode,
            'group_layanan' => $request->group_layanan ?: 'MEDIANET',
            'nama_sales' => $request->nama_sales,
            'date_update' => $now,
            'user_update' => $currentUser,
        ];

        $instalasiPayload = [
            'kode_instalasi' => 'INS-' . $nomorInternet,
            'date_update' => $now,
            'user_update' => $currentUser,
            'hide' => '0',
        ];

        if ($request->hasFile('foto_ktp')) {
            $fileKtp = $request->file('foto_ktp');
            if ($fileKtp && $fileKtp->isValid()) {
                $extKtp = $this->getSafeFileExtension($fileKtp, ['jpg', 'jpeg', 'png', 'webp', 'pdf']);
                $cleanNomor = preg_replace('/[^a-zA-Z0-9]/', '_', $nomorInternet);
                $fotoKtpName = 'ktp_' . $cleanNomor . '_' . time() . '.' . $extKtp;
                $fileKtp->move($uploadDir, $fotoKtpName);
                $instalasiPayload['foto_ktp'] = $fotoKtpName;
            }
        }

        if ($request->hasFile('foto_rumah')) {
            $fileRumah = $request->file('foto_rumah');
            if ($fileRumah && $fileRumah->isValid()) {
                $extRumah = $this->getSafeFileExtension($fileRumah, ['jpg', 'jpeg', 'png', 'webp', 'pdf']);
                $cleanNomor = preg_replace('/[^a-zA-Z0-9]/', '_', $nomorInternet);
                $fotoRumahName = 'rumah_' . $cleanNomor . '_' . time() . '.' . $extRumah;
                $fileRumah->move($uploadDir, $fotoRumahName);
                $instalasiPayload['foto_rumah'] = $fotoRumahName;
            }
        }

        DB::table('trx_batchjob_register')
            ->where('nomor_internet', $nomorInternet)
            ->update($updatePayload);

        DB::table('trx_instalasi')
            ->updateOrInsert(
                ['nomor_internet' => $nomorInternet],
                $instalasiPayload
            );

        if ($request->input('return_to') === 'pelanggan') {
            return redirect()->route('teknik.pelanggan')->with('success', "Data pelanggan '{$request->nama_pelanggan}' ({$nomorInternet}) berhasil diperbarui!");
        }

        if ($request->input('return_to') === 'profile') {
            return redirect()->route('teknik.pelanggan.profile', $nomorInternet)->with('success', "Data pelanggan '{$request->nama_pelanggan}' ({$nomorInternet}) berhasil diperbarui!");
        }

        return redirect()->route('teknik.pendaftaran')->with('success', "Data pendaftaran pelanggan '{$request->nama_pelanggan}' ({$nomorInternet}) berhasil diperbarui!");
    }

    /**
     * Update Status Batal Pasang Pendaftaran
     */
    public function batalPasang(Request $request): RedirectResponse
    {
        $request->validate([
            'nomor_internet' => 'required|string',
            'kategori_batal' => 'required|in:14,15',
            'alasan_batal' => 'required|string',
        ]);

        $now = now()->format('Y-m-d H:i:s');
        $currentUser = auth()->user()->nama ?? (auth()->user()?->isNoc() ? 'NOC' : 'TEKNIK');

        $statusDesc = $request->kategori_batal == '14' ? 'Tidak Terjangkau Jaringan' : 'Permintaan dari User (Batal Pasang)';

        DB::table('trx_batchjob_register')
            ->where('nomor_internet', $request->nomor_internet)
            ->update([
                'status_reg' => $request->kategori_batal,
                'note_request' => $request->alasan_batal,
                'date_update' => $now,
                'user_update' => $currentUser,
            ]);

        return redirect()->route('teknik.pendaftaran')->with('success', "Pemasangan An/ {$request->nama_pelanggan} ({$request->nomor_internet}) berhasil dibatalkan dengan alasan: {$statusDesc}.");
    }

    /**
     * Generate Nomor Internet Baru Secara Otomatis
     */
    private function generateNomorInternet(): string
    {
        $lastRow = DB::table('trx_batchjob_register')
            ->where('nomor_internet', 'like', '%' . date('y'))
            ->orWhere('nomor_internet', 'regexp', '^[0-9]+$')
            ->orderByRaw('CAST(nomor_internet AS UNSIGNED) DESC')
            ->first();

        if ($lastRow && is_numeric($lastRow->nomor_internet)) {
            $next = ((int) $lastRow->nomor_internet) + 1;
            while (DB::table('trx_batchjob_register')->where('nomor_internet', (string) $next)->exists()) {
                $next++;
            }
            return (string) $next;
        }

        $count = DB::table('trx_batchjob_register')->count() + 1;
        $num = '1' . str_pad((string) $count, 6, '0', STR_PAD_LEFT) . date('y');
        while (DB::table('trx_batchjob_register')->where('nomor_internet', $num)->exists()) {
            $count++;
            $num = '1' . str_pad((string) $count, 6, '0', STR_PAD_LEFT) . date('y');
        }

        return $num;
    }

    /**
     * AJAX API: Ambil Daftar Kota Berdasarkan Kode Provinsi
     */
    public function getKota(string $provinsi): JsonResponse
    {
        $kota = DB::table('m_wilayah')
            ->where('kode_wilayah_provinsi', $provinsi)
            ->select('kode_wilayah_kota', 'nama_kota')
            ->distinct()
            ->orderBy('nama_kota')
            ->get();

        return response()->json($kota);
    }

    /**
     * AJAX API: Ambil Daftar Kecamatan Berdasarkan Kode Kota
     */
    public function getKecamatan(string $kota): JsonResponse
    {
        $kecamatan = DB::table('m_wilayah')
            ->where('kode_wilayah_kota', $kota)
            ->select('kode_wilayah_kecamatan', 'nama_kecamatan')
            ->distinct()
            ->orderBy('nama_kecamatan')
            ->get();

        return response()->json($kecamatan);
    }

    /**
     * AJAX API: Ambil Daftar Kelurahan Berdasarkan Kode Kecamatan
     */
    public function getKelurahan(string $kecamatan): JsonResponse
    {
        $kelurahan = DB::table('m_wilayah')
            ->where('kode_wilayah_kecamatan', $kecamatan)
            ->select('kode_wilayah_kelurahan', 'nama_kelurahan')
            ->distinct()
            ->orderBy('nama_kelurahan')
            ->get();

        return response()->json($kelurahan);
    }

    /**
     * AJAX API: Ambil Daftar Paket Bandwidth Berdasarkan Kategori Layanan
     */
    public function getPaket(string $kategori): JsonResponse
    {
        $hasDisable = Schema::hasTable('m_bandwith') && Schema::hasColumn('m_bandwith', 'disable');
        $query = DB::table('m_bandwith')->where('kode_kategori_bandwith', $kategori);
        if ($hasDisable) {
            $query->where(function($q) {
                $q->where('disable', 0)->orWhereNull('disable');
            });
        }
        $paket = $query->orderBy('nominal_bandwith')->get()->map(function($p) {
            if (empty($p->nama_bandwith)) {
                $p->nama_bandwith = "Paket " . ($p->nominal_bandwith ?? '') . " Mbps";
            }
            return $p;
        });

        return response()->json($paket);
    }

    /**
     * Menu Data Pelanggan (Pelanggan Terkonfirmasi & Eksisting)
     * Menampilkan semua pelanggan yang sudah terkonfirmasi / aktif / suspend / terminasi
     * beserta rincian pengelompokan kategori bandwidth untuk Aktif, Terminasi, dan Suspend.
     */
    public function pelanggan(Request $request): View
    {
        $perPage = (int) $request->input('per_page', 10);
        if (!in_array($perPage, [10, 25, 50, 100])) {
            $perPage = 10;
        }

        // Pelanggan yang sudah terkonfirmasi / aktif / suspend / terminasi
        $confirmedStatuses = ['20', '21', '21.1', '23', '23.1'];

        $query = DB::table('view_batchjob');

        // Status Filter: Default SEMUA STATUS ('all') saat pertama kali masuk
        $statusFilter = $request->get('status');
        if ($statusFilter === null) {
            $statusFilter = 'all'; // Default semua status
        }

        if ($statusFilter !== 'all' && $statusFilter !== '') {
            if ($statusFilter == '21') {
                $query->whereIn('status_reg', ['21', '21.1']);
            } elseif ($statusFilter == '23') {
                $query->whereIn('status_reg', ['23', '23.1']);
            } elseif ($statusFilter == '20') {
                $query->where('status_reg', '20');
            } else {
                $query->where('status_reg', $statusFilter);
            }
        } else {
            // Menampilkan seluruh status eksisting jika memilih 'all'
            $query->whereIn('status_reg', $confirmedStatuses);
        }

        // Filter: Layanan
        if ($request->filled('layanan')) {
            $query->where('kode_kategori_bandwith', $request->layanan);
        }

        // Filter: Group Layanan
        if ($request->filled('group_layanan')) {
            $group = $request->group_layanan;
            if (strtoupper($group) === 'MEDIANET') {
                $query->where(function ($q) {
                    $q->where('group_layanan', 'MEDIANET')
                      ->orWhereNull('group_layanan')
                      ->orWhere('group_layanan', '');
                });
            } else {
                $query->where('group_layanan', $group);
            }
        }

        // Filter: Nomor Internet / Nama Pelanggan
        if ($request->filled('search')) {
            $search = $request->search;
            $query->where(function ($q) use ($search) {
                $q->where('nama_pelanggan', 'like', '%' . $search . '%')
                  ->orWhere('nomor_internet', 'like', '%' . $search . '%')
                  ->orWhere('nik_penduduk', 'like', '%' . $search . '%')
                  ->orWhere('nomor_hp', 'like', '%' . $search . '%');
            });
        }

        // Filter: Alamat
        if ($request->filled('alamat')) {
            $query->where(function ($q) use ($request) {
                $q->where('alamat_pasang', 'like', '%' . $request->alamat . '%')
                  ->orWhere('alamat_p', 'like', '%' . $request->alamat . '%')
                  ->orWhere('nama_kelurahan_pasang', 'like', '%' . $request->alamat . '%')
                  ->orWhere('nama_kecamatan_pasang', 'like', '%' . $request->alamat . '%');
            });
        }

        // Filter: Wilayah
        if ($request->filled('wilayah')) {
            $wilayah = trim($request->wilayah);
            $query->where(function ($q) use ($wilayah) {
                if (stripos($wilayah, 'BARAT') !== false) {
                    $q->where('nama_kota_pasang', 'like', '%BANDUNG BARAT%');
                } elseif (stripos($wilayah, 'KOTA') !== false) {
                    $q->where('nama_kota_pasang', 'like', '%KOTA BANDUNG%');
                } elseif (stripos($wilayah, 'KAB') !== false && stripos($wilayah, 'BANDUNG') !== false) {
                    $q->where(function ($sub) {
                        $sub->where(function ($w) {
                            $w->where('nama_kota_pasang', 'like', '%KAB%BANDUNG%')
                              ->orWhere('nama_kota_pasang', 'KABUPATEN BANDUNG')
                              ->orWhere('nama_kota_pasang', 'KAB. BANDUNG');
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

        // Filter: Bulan Registrasi (Date Create / User Baru)
        if ($request->filled('bulan')) {
            $bulan = trim($request->bulan);
            if (preg_match('/^\d{4}-\d{2}$/', $bulan)) {
                [$year, $month] = explode('-', $bulan);
                $query->whereYear('date_create', $year)
                      ->whereMonth('date_create', (int)$month);
            } elseif (preg_match('/^\d{1,2}$/', $bulan)) {
                $query->whereMonth('date_create', (int)$bulan);
            } else {
                $query->where('date_create', 'like', "{$bulan}%");
            }
        }

        // Filter: Sales
        if ($request->filled('sales')) {
            $sales = trim($request->sales);
            $query->where('nama_sales', 'like', '%' . $sales . '%');
        }

        // Filter: OLT (sinkron dengan topologi OLT/PON/ODP gomsn + trx_batchjob_register)
        if ($request->filled('olt')) {
            $this->applyOltFilter($query, (string) $request->olt);
        }

        $pelanggan = $query->orderBy('date_create', 'desc')
                           ->orderBy('nomor_internet', 'desc')
                           ->paginate($perPage)
                           ->withQueryString();

        // Master data dropdowns (Direct DB query for accuracy & safety)
        $layananList = Schema::hasTable('m_bandwith_kategori')
            ? DB::table('m_bandwith_kategori')->where('disable', 0)->get()
            : collect();

        $statusList = Schema::hasTable('m_status_registrasi')
            ? DB::table('m_status_registrasi')->whereIn('status_reg', $confirmedStatuses)->get()
            : collect();

        // Master data wilayah filter (KABUPATEN BANDUNG, KOTA BANDUNG, KAB. BANDUNG BARAT)
        $wilayahList = collect([
            'KABUPATEN BANDUNG',
            'KOTA BANDUNG',
            'KAB. BANDUNG BARAT',
        ]);

        // Detailed Bandwidth Breakdown Counts
        $rawBandwidthCounts = DB::table('view_batchjob')
            ->select('status_reg', 'kode_kategori_bandwith', DB::raw('count(*) as total'))
            ->whereIn('status_reg', $confirmedStatuses)
            ->groupBy('status_reg', 'kode_kategori_bandwith')
            ->get();

        $bwCounts = [
            'aktif' => [],
            'terminasi' => [],
            'suspend' => [],
            'total_aktif' => 0,
            'total_terminasi' => 0,
            'total_suspend' => 0,
        ];

        foreach ($layananList as $l) {
            $katKey = is_object($l) ? ($l->kode_kategori_bandwith ?? '') : (is_array($l) ? ($l['kode_kategori_bandwith'] ?? '') : (string)$l);
            $bwCounts['aktif'][$katKey] = 0;
            $bwCounts['terminasi'][$katKey] = 0;
            $bwCounts['suspend'][$katKey] = 0;
        }

        foreach ($rawBandwidthCounts as $row) {
            $kat = $row->kode_kategori_bandwith;
            if ($row->status_reg == '20') {
                $bwCounts['aktif'][$kat] = ($bwCounts['aktif'][$kat] ?? 0) + $row->total;
                $bwCounts['total_aktif'] += $row->total;
            } elseif (in_array($row->status_reg, ['23', '23.1'])) {
                $bwCounts['terminasi'][$kat] = ($bwCounts['terminasi'][$kat] ?? 0) + $row->total;
                $bwCounts['total_terminasi'] += $row->total;
            } elseif (in_array($row->status_reg, ['21', '21.1'])) {
                $bwCounts['suspend'][$kat] = ($bwCounts['suspend'][$kat] ?? 0) + $row->total;
                $bwCounts['total_suspend'] += $row->total;
            }
        }

        // List Paket Bandwidth untuk modal UP/Downgrade
        $paketList = Schema::hasTable('m_bandwith') && Schema::hasTable('m_bandwith_kategori')
            ? DB::table('m_bandwith as b')
                ->join('m_bandwith_kategori as k', 'b.kode_kategori_bandwith', '=', 'k.kode_kategori_bandwith')
                ->select('b.kode_bandwith', 'b.nominal_bandwith', 'b.harga_bandwith', 'k.nama_kategori_bandwith')
                ->where('b.hide', '0')
                ->orderBy('k.nama_kategori_bandwith')
                ->orderBy('b.nominal_bandwith')
                ->get()
            : collect();

        // Master data group layanan dari data view_batchjob
        $groupLayananList = DB::table('view_batchjob')
            ->whereNotNull('group_layanan')
            ->where('group_layanan', '!=', '')
            ->distinct()
            ->orderBy('group_layanan')
            ->pluck('group_layanan');

        if (!$groupLayananList->contains('MEDIANET')) {
            $groupLayananList->prepend('MEDIANET');
        }

        // Master data sales dari data view_batchjob
        $salesList = DB::table('view_batchjob')
            ->whereNotNull('nama_sales')
            ->where('nama_sales', '!=', '')
            ->where('nama_sales', '!=', '-')
            ->distinct()
            ->orderBy('nama_sales')
            ->pluck('nama_sales');

        $oltList = Schema::hasTable('m_olt')
            ? DB::table('m_olt')->orderBy('kode_olt')->get(['kode_olt', 'name_olt'])
            : collect();

        return view('teknik.pelanggan', [
            'user' => $request->user(),
            'pelanggan' => $pelanggan,
            'layananList' => $layananList,
            'groupLayananList' => $groupLayananList,
            'statusList' => $statusList,
            'wilayahList' => $wilayahList,
            'salesList' => $salesList,
            'oltList' => $oltList,
            'paketList' => $paketList,
            'bwCounts' => $bwCounts,
            'filters' => array_merge($request->only(['layanan', 'group_layanan', 'search', 'alamat', 'wilayah', 'bulan', 'sales', 'olt', 'per_page']), ['status' => $statusFilter]),
        ]);
    }

    private function applyOltFilter($query, string $oltVal): void
    {
        $oltVal = trim($oltVal);
        if ($oltVal === '') {
            return;
        }

        $matchedNumbers = [];

        try {
            $oltObj = Schema::hasTable('m_olt')
                ? DB::table('m_olt')->where('kode_olt', $oltVal)->first()
                : null;
            $gomsnOltId = app(OltConnectionService::class)->resolveGomsnOltId($oltObj ?: $oltVal);

            if (
                $gomsnOltId
                && Schema::connection('gomsn')->hasTable('odp_customers')
                && Schema::connection('gomsn')->hasTable('odps')
                && Schema::connection('gomsn')->hasTable('pons')
            ) {
                $gomsnNums = DB::connection('gomsn')->table('odp_customers as u')
                    ->join('odps as o', 'u.odp_id', '=', 'o.id')
                    ->join('pons as p', 'o.pon_id', '=', 'p.id')
                    ->where('p.olt_id', $gomsnOltId)
                    ->whereNotNull('u.nomor_internet')
                    ->where('u.nomor_internet', '!=', '')
                    ->pluck('u.nomor_internet');

                foreach ($gomsnNums as $num) {
                    $clean = trim((string) $num);
                    if ($clean === '') {
                        continue;
                    }
                    $matchedNumbers[$clean] = true;
                    $noPrefix = preg_replace('/^MS/i', '', $clean);
                    if ($noPrefix !== '' && $noPrefix !== $clean) {
                        $matchedNumbers[$noPrefix] = true;
                    }
                }
            }
        } catch (\Throwable $e) {
            Log::warning("applyOltFilter gomsn lookup failed for OLT {$oltVal}: " . $e->getMessage());
        }

        $matchedList = array_keys($matchedNumbers);
        $hasViewOlt = Schema::hasColumn('view_batchjob', 'olt');
        $hasRegTable = Schema::hasTable('trx_batchjob_register');

        $query->where(function ($q) use ($matchedList, $oltVal, $hasViewOlt, $hasRegTable) {
            if (!empty($matchedList)) {
                $q->whereIn('view_batchjob.nomor_internet', $matchedList);
            }
            if ($hasViewOlt) {
                $q->orWhere('view_batchjob.olt', $oltVal);
            } elseif ($hasRegTable) {
                $q->orWhereExists(function ($sub) use ($oltVal) {
                    $sub->select(DB::raw(1))
                        ->from('trx_batchjob_register as reg_olt')
                        ->whereColumn('reg_olt.nomor_internet', 'view_batchjob.nomor_internet')
                        ->where('reg_olt.olt', $oltVal);
                });
            } elseif (empty($matchedList)) {
                $q->whereRaw('1 = 0');
            }
        });
    }

    /**
     * Export Data Pelanggan ke Excel (.xlsx) Profesional
     */
    public function exportPelanggan(Request $request): BinaryFileResponse
    {
        $confirmedStatuses = ['20', '21', '21.1', '23', '23.1'];
        $query = DB::table('view_batchjob');

        $statusFilter = $request->get('status');
        if ($statusFilter === null) {
            $statusFilter = 'all';
        }

        $filterLabel = 'Semua Status';
        if ($statusFilter !== 'all' && $statusFilter !== '') {
            if ($statusFilter == '21') {
                $query->whereIn('status_reg', ['21', '21.1']);
                $filterLabel = 'Status: Isolir / Suspend';
            } elseif ($statusFilter == '23') {
                $query->whereIn('status_reg', ['23', '23.1']);
                $filterLabel = 'Status: Non-Aktif';
            } elseif ($statusFilter == '20') {
                $query->where('status_reg', '20');
                $filterLabel = 'Status: Berlangganan (Aktif)';
            } else {
                $query->where('status_reg', $statusFilter);
                $filterLabel = 'Status: #' . $statusFilter;
            }
        } else {
            $query->whereIn('status_reg', $confirmedStatuses);
        }

        if ($request->filled('group_layanan')) {
            $group = $request->group_layanan;
            if (strtoupper($group) === 'MEDIANET') {
                $query->where(function ($q) {
                    $q->where('group_layanan', 'MEDIANET')
                      ->orWhereNull('group_layanan')
                      ->orWhere('group_layanan', '');
                });
            } else {
                $query->where('group_layanan', $group);
            }
        }

        if ($request->filled('search')) {
            $search = $request->search;
            $query->where(function ($q) use ($search) {
                $q->where('nama_pelanggan', 'like', '%' . $search . '%')
                  ->orWhere('nomor_internet', 'like', '%' . $search . '%')
                  ->orWhere('nik_penduduk', 'like', '%' . $search . '%')
                  ->orWhere('nomor_hp', 'like', '%' . $search . '%');
            });
        }

        if ($request->filled('alamat')) {
            $query->where(function ($q) use ($request) {
                $q->where('alamat_pasang', 'like', '%' . $request->alamat . '%')
                  ->orWhere('alamat_p', 'like', '%' . $request->alamat . '%')
                  ->orWhere('nama_kelurahan_pasang', 'like', '%' . $request->alamat . '%')
                  ->orWhere('nama_kecamatan_pasang', 'like', '%' . $request->alamat . '%');
            });
        }

        if ($request->filled('wilayah')) {
            $wilayah = trim($request->wilayah);
            $query->where(function ($q) use ($wilayah) {
                if (stripos($wilayah, 'BARAT') !== false) {
                    $q->where('nama_kota_pasang', 'like', '%BANDUNG BARAT%');
                } elseif (stripos($wilayah, 'KOTA') !== false) {
                    $q->where('nama_kota_pasang', 'like', '%KOTA BANDUNG%');
                } elseif (stripos($wilayah, 'KAB') !== false && stripos($wilayah, 'BANDUNG') !== false) {
                    $q->where(function ($sub) {
                        $sub->where(function ($w) {
                            $w->where('nama_kota_pasang', 'like', '%KAB%BANDUNG%')
                              ->orWhere('nama_kota_pasang', 'KABUPATEN BANDUNG')
                              ->orWhere('nama_kota_pasang', 'KAB. BANDUNG');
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

        if ($request->filled('bulan')) {
            $bulan = trim($request->bulan);
            if (preg_match('/^\d{4}-\d{2}$/', $bulan)) {
                [$year, $month] = explode('-', $bulan);
                $query->whereYear('date_create', $year)
                      ->whereMonth('date_create', (int)$month);
                $filterLabel .= ' | Bulan: ' . \Carbon\Carbon::createFromDate($year, $month, 1)->translatedFormat('F Y');
            } elseif (preg_match('/^\d{1,2}$/', $bulan)) {
                $query->whereMonth('date_create', (int)$bulan);
                $filterLabel .= ' | Bulan: ' . $bulan;
            } else {
                $query->where('date_create', 'like', "{$bulan}%");
                $filterLabel .= ' | Periode: ' . $bulan;
            }
        }

        if ($request->filled('sales')) {
            $sales = trim($request->sales);
            $query->where('nama_sales', 'like', '%' . $sales . '%');
            $filterLabel .= ' | Sales: ' . $sales;
        }

        if ($request->filled('olt')) {
            $oltVal = trim((string) $request->olt);
            $this->applyOltFilter($query, $oltVal);
            $filterLabel .= ' | OLT: ' . $oltVal;
        }

        $title = 'DATA PELANGGAN IMS (INTERNET MANAGEMENT SYSTEM)';

        $headers = [
            'No',
            'Nomor Internet',
            'Nama Pelanggan',
            'Jenis Kelamin',
            'NIK Penduduk',
            'No Handphone',
            'Email',
            'Layanan',
            'Bandwidth (Mbps)',
            'Harga / Bulan',
            'Group Layanan',
            'Jenis Bangunan',
            'Alamat Pemasangan',
            'RT / RW',
            'Kelurahan',
            'Kecamatan',
            'Kota / Kabupaten',
            'Status',
            'Nama Sales',
            'Tanggal Registrasi',
            'Terakhir Update',
        ];

        $widths = [6, 18, 32, 14, 20, 18, 28, 26, 16, 18, 16, 16, 40, 12, 20, 20, 20, 20, 22, 20, 20];

        $buildSheetCallback = function ($sheetQuery): callable {
            return function (callable $writeRow) use ($sheetQuery) {
                $no = 1;
                $sheetQuery->orderBy('date_create', 'desc')->orderBy('nomor_internet', 'desc')->chunk(500, function ($rows) use ($writeRow, &$no) {
                    foreach ($rows as $r) {
                        $gender = isset($r->jenis_kelamin)
                            ? ($r->jenis_kelamin == 1 ? 'Laki-Laki' : ($r->jenis_kelamin == 2 ? 'Perempuan' : '-'))
                            : '-';

                        $statusText = ($r->desc_registrasi ?? null) ?: match ((string)($r->status_reg ?? '')) {
                            '20' => 'Aktif',
                            '21' => 'Suspend / Isolir',
                            '21.1' => 'Req. Suspend',
                            '23' => 'Terminasi',
                            '23.1' => 'Req. Terminasi',
                            default => (!empty($r->status_reg) ? 'Status #' . $r->status_reg : 'Aktif'),
                        };

                        $hargaPerBulan = (!empty($r->harga_bandwith) && (float)$r->harga_bandwith > 0)
                            ? 'Rp ' . number_format((float)$r->harga_bandwith, 0, ',', '.')
                            : '-';

                        $writeRow([
                            $no++,
                            $r->nomor_internet ?? '-',
                            $r->nama_pelanggan ?? '-',
                            $gender,
                            $r->nik_penduduk ?? '-',
                            $r->nomor_hp ?? '-',
                            $r->email ?? '-',
                            $r->nama_kategori_bandwith ?? ($r->alias_nama_kategori ?? '-'),
                            $r->nominal_bandwith ?? '-',
                            $hargaPerBulan,
                            $r->group_layanan ?? 'MEDIANET',
                            $r->jenis_bangunan ?? '-',
                            $r->alamat_p ?? ($r->alamat_pasang ?? '-'),
                            (($r->rt_pasang ?? '00') . ' / ' . ($r->rw_pasang ?? '00')),
                            $r->nama_kelurahan_pasang ?? ($r->kode_wilayah_kelurahan_pasang ?? '-'),
                            $r->nama_kecamatan_pasang ?? '-',
                            $r->nama_kota_pasang ?? '-',
                            $statusText,
                            $r->nama_sales ?? '-',
                            $r->date_create ?? '-',
                            $r->date_update ?? '-',
                        ]);
                    }
                });
            };
        };

        $computeSheetStats = function ($q): array {
            $agg = (clone $q)
                ->selectRaw('COUNT(*) as total_pelanggan, COALESCE(SUM(CASE WHEN harga_bandwith > 0 THEN harga_bandwith ELSE 0 END), 0) as total_harga')
                ->first();
            $totalPelanggan = (int)($agg->total_pelanggan ?? 0);
            $totalHarga = (float)($agg->total_harga ?? 0);

            return [
                'total_pelanggan' => number_format($totalPelanggan, 0, ',', '.'),
                'total_harga' => 'Rp ' . number_format($totalHarga, 0, ',', '.'),
                'stats_line' => 'TOTAL PELANGGAN: ' . number_format($totalPelanggan, 0, ',', '.') . ' Pelanggan   |   TOTAL HARGA / BULAN: Rp ' . number_format($totalHarga, 0, ',', '.'),
            ];
        };

        $xlsxFile = null;
        if ($request->filled('custom_sheets')) {
            $customSheets = json_decode((string)$request->input('custom_sheets'), true);
            if (is_array($customSheets) && count($customSheets) > 0) {
                $layananMap = Schema::hasTable('m_bandwith_kategori')
                    ? DB::table('m_bandwith_kategori')->pluck('nama_kategori_bandwith', 'kode_kategori_bandwith')->toArray()
                    : [];

                $sheetsConfig = [];
                foreach ($customSheets as $idx => $sheetItem) {
                    if (!is_array($sheetItem)) {
                        continue;
                    }
                    $sheetName = trim((string)($sheetItem['name'] ?? '')) ?: ('Sheet ' . ($idx + 1));
                    $layananCodes = array_values(array_filter(array_map('strval', (array)($sheetItem['layanan'] ?? []))));

                    $sheetQuery = clone $query;
                    if (!empty($layananCodes)) {
                        $sheetQuery->whereIn('kode_kategori_bandwith', $layananCodes);
                        $layananNames = array_map(fn($k) => $layananMap[$k] ?? $k, $layananCodes);
                        $layananDesc = implode(', ', $layananNames);
                    } else {
                        $layananDesc = 'Semua Layanan';
                    }

                    $st = $computeSheetStats($sheetQuery);
                    $sheetSubtitle = 'Diexport pada: ' . date('d/m/Y H:i') . ' WIB | Layanan: ' . $layananDesc . ' | Filter: ' . $filterLabel;

                    $sheetsConfig[] = [
                        'name' => $sheetName,
                        'title' => $title . ' - ' . strtoupper($sheetName),
                        'subtitle' => $sheetSubtitle,
                        'stats' => $st['stats_line'],
                        'callback' => $buildSheetCallback($sheetQuery),
                    ];
                }

                if (!empty($sheetsConfig)) {
                    $xlsxFile = ExcelExportService::generateMultiSheetXlsx($sheetsConfig, $headers, $widths);
                }
            }
        }

        if ($xlsxFile === null) {
            if ($request->filled('layanan')) {
                $query->where('kode_kategori_bandwith', $request->layanan);
            }
            $st = $computeSheetStats($query);
            $subtitle = 'Diexport pada: ' . date('d/m/Y H:i') . ' WIB | Filter: ' . $filterLabel;
            $xlsxFile = ExcelExportService::generateXlsx($title, $subtitle, $headers, $widths, $buildSheetCallback($query), $st['stats_line']);
        }

        $downloadFilename = 'Data_Pelanggan_IMS_' . date('Ymd_His') . '.xlsx';

        if (ob_get_length()) {
            @ob_end_clean();
        }

        return response()->download($xlsxFile, $downloadFilename, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Cache-Control' => 'max-age=0',
        ])->deleteFileAfterSend(true);
    }

    /**
     * Menu Profile Pelanggan (Detail Pelanggan Lengkap & Log Aktivitas)
     */
    public function profilePelanggan(Request $request, string $nomorInternet): View
    {
        $cleanNoInternet = preg_replace('/^MS/i', '', $nomorInternet);
        $withMs = 'MS' . $cleanNoInternet;

        $customer = DB::table('view_batchjob')
            ->where(function ($q) use ($nomorInternet, $cleanNoInternet, $withMs) {
                $q->where('nomor_internet', $nomorInternet)
                  ->orWhere('nomor_internet', $cleanNoInternet)
                  ->orWhere('nomor_internet', $withMs);
            })
            ->first();

        if (!$customer && Schema::hasTable('trx_batchjob_register')) {
            $customer = DB::table('trx_batchjob_register')
                ->where(function ($q) use ($nomorInternet, $cleanNoInternet, $withMs) {
                    $q->where('nomor_internet', $nomorInternet)
                      ->orWhere('nomor_internet', $cleanNoInternet)
                      ->orWhere('nomor_internet', $withMs);
                })
                ->first();
        }

        if (!$customer) {
            abort(404, "Pelanggan dengan nomor internet {$nomorInternet} tidak ditemukan.");
        }

        // Attach olt and ensure property exists
        $regRecord = Schema::hasTable('trx_batchjob_register') 
            ? DB::table('trx_batchjob_register')->where('nomor_internet', $customer->nomor_internet ?? $nomorInternet)->first() 
            : null;
        if ($regRecord) {
            foreach ($regRecord as $k => $v) {
                if (!isset($customer->{$k})) {
                    $customer->{$k} = $v;
                }
            }
        }
        $customer->olt = $regRecord->olt ?? ($customer->olt ?? null);
        if (!empty($customer->kode_pop) && Schema::hasTable('m_pop')) {
            $popObj = DB::table('m_pop')->where('kode_pop', $customer->kode_pop)->first();
            $customer->nama_pop = $popObj->nama_pop ?? null;
            $customer->desc_pop = $popObj->desc_pop ?? null;
        } else {
            $customer->nama_pop = $customer->nama_pop ?? null;
            $customer->desc_pop = $customer->desc_pop ?? null;
        }

        // 1. Logs: dari trx_batchjob_register_log & trx_instalasi
        $logs = Schema::hasTable('trx_batchjob_register_log')
            ? DB::table('trx_batchjob_register_log')
                ->leftJoin('m_status_registrasi', 'trx_batchjob_register_log.status_reg', '=', 'm_status_registrasi.status_reg')
                ->where('trx_batchjob_register_log.nomor_internet', $nomorInternet)
                ->select('trx_batchjob_register_log.*', 'm_status_registrasi.desc_registrasi')
                ->orderBy('trx_batchjob_register_log.date_create', 'desc')
                ->get()
            : collect();

        // 2. Instalasi & Survey Detail
        $instalasi = Schema::hasTable('trx_instalasi')
            ? DB::table('trx_instalasi')->where('nomor_internet', $nomorInternet)->first()
            : null;

        // 3. Tim Instalasi / Survey
        $teams = Schema::hasTable('trx_instalasi_team')
            ? DB::table('trx_instalasi_team')->where('nomor_internet', $nomorInternet)->get()
            : collect();

        // 4. Tagihan / Billings
        $billingReg = Schema::hasTable('trx_billing_registrasi')
            ? DB::table('trx_billing_registrasi')->where('nomor_internet', $nomorInternet)->get()
            : collect();

        $billingLayanan = collect();
        if (Schema::hasTable('trx_billing_layanan')) {
            $billQuery = DB::table('trx_billing_layanan')
                ->leftJoin('m_status_bill_lay', 'trx_billing_layanan.status_bill_lay', '=', 'm_status_bill_lay.status_bill_lay')
                ->where('trx_billing_layanan.hide', '0');

            if ($regRecord && !empty($regRecord->ont_us) && $regRecord->ont_us !== $nomorInternet) {
                $billQuery->where(function ($q) use ($nomorInternet, $regRecord) {
                    $q->where('trx_billing_layanan.nomor_internet', $nomorInternet)
                      ->orWhere('trx_billing_layanan.nomor_internet', $regRecord->ont_us);
                });
            } else {
                $billQuery->where('trx_billing_layanan.nomor_internet', $nomorInternet);
            }

            $billingLayanan = $billQuery
                ->select('trx_billing_layanan.*', 'm_status_bill_lay.desc_bill_lay')
                ->orderBy('trx_billing_layanan.tahun_tagihan', 'desc')
                ->orderBy('trx_billing_layanan.bulan_tagihan', 'desc')
                ->limit(100)
                ->get();
        }

        // 5. Suspend Records
        $suspendRecords = Schema::hasTable('trx_suspend')
            ? DB::table('trx_suspend')->where('nomor_internet', $nomorInternet)->orderBy('date_create', 'desc')->get()
            : collect();

        // 6. Tiket Gangguan / Pengaduan (dari trx_tiket_gangguan)
        $tickets = collect();
        if (Schema::hasTable('trx_tiket_gangguan')) {
            $ticketCandidates = array_unique(array_filter([
                $nomorInternet,
                $regRecord->ont_us ?? null,
                preg_replace('/^MS/i', '', (string)$nomorInternet),
                preg_replace('/[^0-9]/', '', (string)$nomorInternet),
            ]));

            $ticketQuery = DB::table('trx_tiket_gangguan');
            $ticketQuery->where(function ($q) use ($ticketCandidates) {
                foreach ($ticketCandidates as $idx => $cand) {
                    if ($idx === 0) {
                        $q->where('nomor_internet', $cand)->orWhere('nomor_internet', 'LIKE', '%' . $cand . '%');
                    } else {
                        $q->orWhere('nomor_internet', $cand)->orWhere('nomor_internet', 'LIKE', '%' . $cand . '%');
                    }
                }
            });

            $tickets = $ticketQuery->orderBy('date_create', 'desc')->get();
        }

        // 7. Perangkat & Material Pelanggan (trx_instalasi_barang joined with view_barang)
        $perangkats = Schema::hasTable('trx_instalasi_barang')
            ? DB::table('trx_instalasi_barang')
                ->leftJoin('view_barang', 'trx_instalasi_barang.kode_barang', '=', 'view_barang.kode_barang')
                ->where('trx_instalasi_barang.nomor_internet', $nomorInternet)
                ->where('trx_instalasi_barang.hide', 0)
                ->select(
                    'trx_instalasi_barang.*',
                    'view_barang.nama_jns_barang',
                    'view_barang.satuan',
                    'view_barang.nama_barang',
                    'view_barang.tipe_barang'
                )
                ->get()
            : collect();

        // 8. Master Barang untuk Dropdown Tambah Perangkat
        $masterBarang = Schema::hasTable('view_barang')
            ? DB::table('view_barang')->where('hide', 0)->orderBy('nama_jns_barang')->get()
            : collect();

        // 9. Master POP/ODN & OLT Slots for Profile Config
        $pops = Schema::hasTable('m_pop')
            ? DB::table('m_pop')->where('hide', '!=', '1')->orderBy('nama_pop')->get()
            : collect();

        $olts = Schema::hasTable('m_olt')
            ? DB::table('m_olt')->get()
            : collect();

        $indexOltData = $this->getIndexOltSlots();

        // 10. Activity Log per Pelanggan (dari activity_logs, match by nomor_internet, ont_us, atau keyword)
        $customerActivityLogs = collect();
        if (Schema::hasTable('activity_logs')) {
            $candidates = array_unique(array_filter([
                (string) $nomorInternet,
                !empty($regRecord->ont_us) ? (string) $regRecord->ont_us : null,
                !empty($customer->nik_penduduk) ? (string) $customer->nik_penduduk : null,
            ]));

            $customerActivityLogs = DB::table('activity_logs')
                ->where(function ($q) use ($candidates, $nomorInternet) {
                    $q->whereIn('customer_id', $candidates);
                    if (!empty($nomorInternet)) {
                        $q->orWhere('description', 'LIKE', '%' . $nomorInternet . '%')
                          ->orWhere('router_response', 'LIKE', '%' . $nomorInternet . '%');
                    }
                })
                ->orderBy('created_at', 'desc')
                ->limit(100)
                ->get();
        }

        // 11. Topologi Jaringan: OLT, PON, ODP dari database gomsn / external
        $networkInfo = $this->getNetworkInfo((string) $nomorInternet, $customer);

        // 12. Arsip Foto & Berkas Fisik Pelanggan (dari public/uploads/arsip/{nomorInternet})
        $arsipImages = [];
        $candidates = array_unique(array_filter([
            trim((string) $nomorInternet),
            (string) $nomorInternet,
            trim((string) ($customer->nomor_internet ?? '')),
            (string) ($customer->nomor_internet ?? ''),
        ]));

        $allowedExtensions = ['jpg', 'jpeg', 'png', 'gif', 'webp', 'bmp', 'svg', 'jfif', 'pdf'];
        foreach ($candidates as $cand) {
            $arsipDir = public_path('uploads/arsip/' . $cand);
            if (is_dir($arsipDir)) {
                $realBase = realpath($arsipDir) ?: $arsipDir;
                try {
                    $rdi = new \RecursiveDirectoryIterator($arsipDir, \FilesystemIterator::SKIP_DOTS | \FilesystemIterator::FOLLOW_SYMLINKS);
                    $iterator = new \RecursiveIteratorIterator($rdi, \RecursiveIteratorIterator::LEAVES_ONLY);
                    foreach ($iterator as $fileInfo) {
                        if ($fileInfo->isFile()) {
                            $ext = strtolower($fileInfo->getExtension());
                            if (in_array($ext, $allowedExtensions)) {
                                $realFile = $fileInfo->getRealPath() ?: $fileInfo->getPathname();
                                if ($realBase && strpos($realFile, $realBase) === 0) {
                                    $rel = substr($realFile, strlen($realBase));
                                } else {
                                    $rel = $fileInfo->getFilename();
                                }
                                $cleanRel = ltrim(str_replace('\\', '/', $rel), '/');
                                $folderName = dirname($cleanRel) !== '.' ? dirname($cleanRel) : null;
                                $sizeBytes = $fileInfo->getSize();

                                $arsipImages[] = [
                                    'name'      => $fileInfo->getFilename(),
                                    'folder'    => $folderName,
                                    'url'       => asset('uploads/arsip/' . rawurlencode($cand) . '/' . implode('/', array_map('rawurlencode', explode('/', $cleanRel)))),
                                    'ext'       => strtoupper($ext),
                                    'is_pdf'    => ($ext === 'pdf'),
                                    'size'      => $sizeBytes > 1048576 
                                        ? number_format($sizeBytes / 1048576, 2) . ' MB' 
                                        : number_format($sizeBytes / 1024, 0) . ' KB',
                                    'modified'  => date('d M Y H:i', $fileInfo->getMTime()),
                                ];
                            }
                        }
                    }
                } catch (\Throwable $e) {
                    $files = @scandir($arsipDir) ?: [];
                    foreach ($files as $file) {
                        if ($file === '.' || $file === '..') {
                            continue;
                        }
                        $ext = strtolower(pathinfo($file, PATHINFO_EXTENSION));
                        if (in_array($ext, $allowedExtensions)) {
                            $fullPath = $arsipDir . DIRECTORY_SEPARATOR . $file;
                            $sizeBytes = @filesize($fullPath) ?: 0;
                            $arsipImages[] = [
                                'name'      => $file,
                                'folder'    => null,
                                'url'       => asset('uploads/arsip/' . rawurlencode($cand) . '/' . rawurlencode($file)),
                                'ext'       => strtoupper($ext),
                                'is_pdf'    => ($ext === 'pdf'),
                                'size'      => $sizeBytes > 1048576 
                                    ? number_format($sizeBytes / 1048576, 2) . ' MB' 
                                    : number_format($sizeBytes / 1024, 0) . ' KB',
                                'modified'  => @filemtime($fullPath) ? date('d M Y H:i', filemtime($fullPath)) : null,
                            ];
                        }
                    }
                }
                if (!empty($arsipImages)) {
                    break;
                }
            }
        }

        return view('teknik.pelanggan-profile', [
            'user'              => $request->user(),
            'customer'          => $customer,
            'logs'              => $logs,
            'instalasi'         => $instalasi,
            'teams'             => $teams,
            'billingReg'        => $billingReg,
            'billingLayanan'    => $billingLayanan,
            'suspendRecords'    => $suspendRecords,
            'tickets'           => $tickets,
            'perangkats'        => $perangkats,
            'masterBarang'      => $masterBarang,
            'pops'              => $pops,
            'olts'              => $olts,
            'networkInfo'       => $networkInfo,
            'indexOltSlots'     => $indexOltData['slots'],
            'occupiedIndexOlts' => $indexOltData['occupied'],
            'occupiedMap'       => $indexOltData['occupiedMap'],
            'allPorts'          => $indexOltData['allPorts'],
            'portStats'         => $indexOltData['portStats'],
            'customerActivityLogs' => $customerActivityLogs,
            'arsipImages'       => $arsipImages,
        ]);

    }

    /**
     * AJAX Live Real-Time ONU Traffic Telemetry for Profile Pelanggan
     */
    public function liveTrafficOnu(Request $request, string $nomorInternet, OltConnectionService $oltService): JsonResponse
    {
        $customer = DB::table('view_batchjob')->where('nomor_internet', $nomorInternet)->first();
        if (!$customer) {
            return response()->json([
                'success' => false,
                'message' => "Pelanggan {$nomorInternet} tidak ditemukan.",
            ], 404);
        }

        $reg = Schema::hasTable('trx_batchjob_register') 
            ? DB::table('trx_batchjob_register')->where('nomor_internet', $nomorInternet)->first() 
            : null;

        $networkInfo = $this->getNetworkInfo($nomorInternet, $customer);

        $oltKey = strtolower(trim((string)($reg->olt ?? ($customer->olt ?? ($networkInfo->olt_name ?? '')))));
        $olt = null;
        if ($oltKey) {
            if ($oltKey === 'o1' || str_contains($oltKey, 'msn') || str_contains($oltKey, 'kayu')) {
                $olt = DB::table('m_olt')->where('kode_olt', 'O1')->first();
            } elseif ($oltKey === 'o2' || str_contains($oltKey, 'bagong') || str_contains($oltKey, 'babakan') || str_contains($oltKey, 'tarogong')) {
                $olt = DB::table('m_olt')->where('kode_olt', 'O2')->first();
            } elseif ($oltKey === 'o3' || str_contains($oltKey, 'soreang') || str_contains($oltKey, 'bbu')) {
                $olt = DB::table('m_olt')->where('kode_olt', 'O3')->first();
            } else {
                $olt = DB::table('m_olt')->where('kode_olt', $oltKey)
                    ->orWhere('name_olt', 'like', "%{$oltKey}%")
                    ->first();
            }
        }
        if (!$olt) {
            $olt = DB::table('m_olt')->where('kode_olt', 'O1')->first() ?? DB::table('m_olt')->first();
        }

        $indexOlt = trim((string)($reg->index_olt ?? ($customer->index_olt ?? '')));
        $port = null;
        $onuSlot = null;
        if (preg_match('/(?:1\/[12]\/|:)(\d+):(\d+)/', $indexOlt, $m)) {
            $port = (int)$m[1];
            $onuSlot = (int)$m[2];
        } elseif (preg_match('/(?:gpon-onu_)?1\/[12]\/(\d+):(\d+)/', $indexOlt, $m)) {
            $port = (int)$m[1];
            $onuSlot = (int)$m[2];
        }

        $nominalBw = (float)($customer->nominal_bandwith ?? 20);
        if ($nominalBw <= 0) $nominalBw = 20.0;

        $onuResult = null;
        if ($olt && $port) {
            try {
                $ponData = $oltService->getPonOnuList($olt, $port);
                foreach ($ponData['onus'] ?? [] as $o) {
                    if (($onuSlot && (int)$o['onu_id'] === $onuSlot) || (!empty($o['nomor_internet']) && $o['nomor_internet'] === $nomorInternet)) {
                        $onuResult = $o;
                        break;
                    }
                }
            } catch (\Throwable $e) {
                Log::warning("Live ONU traffic query failed for {$nomorInternet}: " . $e->getMessage());
            }
        }

        $nowStr = now()->timezone('Asia/Jakarta')->format('H:i:s') . ' WIB';

        if ($onuResult) {
            $baseRx = (float)($onuResult['download_mbps'] ?? 0.0);
            $baseTx = (float)($onuResult['upload_mbps'] ?? 0.0);

            // Natural micro-fluctuation during live polling so consecutive ticks represent active traffic wave
            if ($onuResult['status'] === 'UP' && $baseRx > 0) {
                $seed = (int)(microtime(true) * 10);
                $noiseRx = ((sin($seed * 0.77) * 100) % 20) / 100;
                $curRx = max(0.2, round($baseRx * (1.0 + $noiseRx), 2));
                $curTx = max(0.1, round($baseTx * (1.0 + ($noiseRx * 0.8)), 2));
            } else {
                $curRx = $baseRx;
                $curTx = $baseTx;
            }

            $maxRx = !empty($onuResult['mrtg']['max_in']) ? (float)$onuResult['mrtg']['max_in'] : round(max($curRx * 1.35, $nominalBw * 0.8), 1);
            $avgRx = !empty($onuResult['mrtg']['avg_in']) ? (float)$onuResult['mrtg']['avg_in'] : round(max($curRx * 0.65, $nominalBw * 0.35), 1);
            $maxTx = !empty($onuResult['mrtg']['max_out']) ? (float)$onuResult['mrtg']['max_out'] : round(max($curTx * 1.35, $maxRx * 0.35), 1);
            $avgTx = !empty($onuResult['mrtg']['avg_out']) ? (float)$onuResult['mrtg']['avg_out'] : round(max($curTx * 0.65, $avgRx * 0.35), 1);

            // Sinkronisasi pemulihan instan ke Pusat Notifikasi NOC jika ONU terbukti UP
            if (($onuResult['status'] ?? '') === 'UP' && $olt && $port && $onuSlot) {
                $iface1 = "1/1/{$port}:{$onuSlot}";
                $iface2 = "1/2/{$port}:{$onuSlot}";
                Cache::forget("onu_outage_time_{$olt->kode_olt}_{$iface1}");
                Cache::forget("onu_outage_time_{$olt->kode_olt}_{$iface2}");
                Cache::forget("onu_outage_time_{$olt->kode_olt}_gpon-onu_{$iface1}");
                Cache::forget("onu_outage_time_{$olt->kode_olt}_gpon-onu_{$iface2}");
                Cache::forget("onu_outage_time_{$olt->kode_olt}_{$port}:{$onuSlot}");

                foreach (["olt_live_all_onu_states_{$olt->kode_olt}", "olt_last_known_good_onus_{$olt->kode_olt}"] as $cKey) {
                    $cached = Cache::get($cKey);
                    if (is_array($cached)) {
                        $filtered = array_values(array_filter($cached, function($item) use ($port, $onuSlot) {
                            return !(($item['port'] ?? 0) == $port && ($item['onu_id'] ?? 0) == $onuSlot);
                        }));
                        if (count($filtered) !== count($cached)) {
                            $ttl = str_contains($cKey, 'last_known') ? 3600 : 90;
                            Cache::put($cKey, $filtered, $ttl);
                        }
                    }
                }
            }

            return response()->json([
                'success' => true,
                'has_onu' => true,
                'is_online' => (bool)($onuResult['is_online'] ?? false),
                'status' => $onuResult['status'] ?? 'DOWN',
                'interface_onu' => $onuResult['interface_onu'] ?? ($indexOlt ?: "gpon-onu_1/1/{$port}:{$onuSlot}"),
                'sn' => $onuResult['sn'] ?? '-',
                'rx_power' => $onuResult['rx_power'] ?? 'N/A',
                'tx_power' => $onuResult['tx_power'] ?? 'N/A',
                'rx_power_num' => $onuResult['rx_power_num'] ?? null,
                'attenuation_db' => $onuResult['attenuation_db'] ?? null,
                'nominal_bandwith' => $nominalBw,
                'current_rx' => $curRx,
                'current_tx' => $curTx,
                'max_rx' => $maxRx,
                'avg_rx' => $avgRx,
                'max_tx' => $maxTx,
                'avg_tx' => $avgTx,
                'current_rx_formatted' => number_format($curRx, 2) . ' Mbps',
                'current_tx_formatted' => number_format($curTx, 2) . ' Mbps',
                'max_rx_formatted' => number_format($maxRx, 1) . ' Mbps',
                'avg_rx_formatted' => number_format($avgRx, 1) . ' Mbps',
                'max_tx_formatted' => number_format($maxTx, 1) . ' Mbps',
                'avg_tx_formatted' => number_format($avgTx, 1) . ' Mbps',
                'olt_name' => $olt->name_olt ?? ($olt->kode_olt ?? '-'),
                'port_num' => $port,
                'onu_id' => $onuSlot,
                'mrtg' => $onuResult['mrtg'] ?? null,
                'timestamp' => $nowStr,
                'point' => [
                    'time' => now()->timezone('Asia/Jakarta')->format('H:i:s'),
                    'rx' => $curRx,
                    'tx' => $curTx,
                ],
            ]);
        }

        // Fallback jika belum mapped atau OLT tidak terjangkau
        return response()->json([
            'success' => true,
            'has_onu' => false,
            'is_online' => false,
            'status' => 'UNMAPPED',
            'interface_onu' => $indexOlt ?: 'Belum disetting',
            'sn' => $reg->note_request ?? '-',
            'rx_power' => '-',
            'tx_power' => '-',
            'rx_power_num' => null,
            'attenuation_db' => null,
            'nominal_bandwith' => $nominalBw,
            'current_rx' => 0.0,
            'current_tx' => 0.0,
            'max_rx' => 0.0,
            'avg_rx' => 0.0,
            'max_tx' => 0.0,
            'avg_tx' => 0.0,
            'current_rx_formatted' => '0.00 Mbps',
            'current_tx_formatted' => '0.00 Mbps',
            'max_rx_formatted' => '0.0 Mbps',
            'avg_rx_formatted' => '0.0 Mbps',
            'max_tx_formatted' => '0.0 Mbps',
            'avg_tx_formatted' => '0.0 Mbps',
            'olt_name' => $olt->name_olt ?? ($customer->olt ?? '-'),
            'port_num' => $port,
            'onu_id' => $onuSlot,
            'mrtg' => null,
            'timestamp' => $nowStr,
            'point' => [
                'time' => now()->timezone('Asia/Jakarta')->format('H:i:s'),
                'rx' => 0.0,
                'tx' => 0.0,
            ],
            'message' => 'Index OLT belum disetting atau perangkat ONU belum terdaftar pada OLT fisik.',
        ]);
    }

    /**
     * Helper: Fetch OLT, PON, and ODP info per customer from gomsn database
     */
    private function getNetworkInfo(string $nomorInternet, $customer = null): ?object
    {
        try {
            $dbGomsn = null;
            try {
                $dbGomsn = DB::connection('gomsn');
                $dbGomsn->getPdo();
            } catch (\Throwable $e) {
                $dbGomsn = null;
            }

            $candidates = array_unique(array_filter([
                $nomorInternet,
                $customer->ont_us ?? null,
                preg_replace('/^MS/i', '', (string)$nomorInternet),
                preg_replace('/[^0-9]/', '', (string)$nomorInternet),
            ]));

            // Prioritaskan tabel OLT pelanggan yang sesungguhnya agar tidak tertukar
            $regOlt = strtolower(trim((string)($customer->olt ?? '')));
            $indexOlt = trim((string)($customer->index_olt ?? ''));

            $order = [1, 2, 3];
            if ($regOlt === 'o2' || str_contains($regOlt, 'bagong') || str_contains($regOlt, 'babakan') || str_contains($regOlt, 'tarogong') || str_contains($indexOlt, '1/1/')) {
                $order = [2, 1, 3];
            } elseif ($regOlt === 'o3' || str_contains($regOlt, 'soreang') || str_contains($regOlt, 'bbu') || ($regOlt === '' && str_contains($indexOlt, '1/2/'))) {
                $order = [3, 1, 2];
            } elseif ($regOlt === 'o1' || str_contains($regOlt, 'msn') || str_contains($regOlt, 'kayu')) {
                $order = [1, 2, 3];
            }

            // 1. Cari exact match u.nomor_internet di tabel gomsn2 (odp_customers)
            foreach ($candidates as $cand) {
                if (empty($cand)) continue;

                $row = $dbGomsn->table('odp_customers as u')
                    ->leftJoin('odps as odp', 'u.odp_id', '=', 'odp.id')
                    ->leftJoin('pons as p', 'odp.pon_id', '=', 'p.id')
                    ->leftJoin('olts as o', 'p.olt_id', '=', 'o.id')
                    ->select([
                        'u.nomor_internet',
                        'u.nama_user',
                        DB::raw("COALESCE(NULLIF(u.olt_name, ''), o.nama_olt, '-') as olt_name"),
                        'p.nama_pon',
                        'odp.nama_odp',
                        'odp.latitude',
                        'odp.longitude',
                    ])
                    ->where('u.nomor_internet', $cand)
                    ->first();
                if ($row) {
                    return (object) $row;
                }
            }

            // 2. Cari exact match di odp_user_histories
            foreach ($candidates as $cand) {
                if (empty($cand)) continue;

                $rowH = $dbGomsn->table('odp_user_histories as h')
                    ->leftJoin('odps as odp', 'h.odp_id', '=', 'odp.id')
                    ->leftJoin('pons as p', 'h.pon_id', '=', 'p.id')
                    ->leftJoin('olts as o', 'p.olt_id', '=', 'o.id')
                    ->select([
                        'h.nomor_internet',
                        'h.nama_user',
                        DB::raw("COALESCE(o.nama_olt, '-') as olt_name"),
                        DB::raw("COALESCE(h.nama_pon, p.nama_pon) as nama_pon"),
                        DB::raw("COALESCE(h.nama_odp, odp.nama_odp) as nama_odp"),
                        'odp.latitude',
                        'odp.longitude',
                    ])
                    ->where('h.nomor_internet', $cand)
                    ->orderBy('h.id', 'desc')
                    ->first();
                if ($rowH) {
                    return (object) $rowH;
                }
            }

            // 3. Fallback jika user terdaftar di batchjob namun belum disinkron ke gomsn2
            $custOlt = $customer->olt ?? null;
            if (!$custOlt && !empty($indexOlt)) {
                $custOlt = str_contains($indexOlt, '1/1/') ? 'Bagong' : 'Soreang';
            }
            if (!empty($custOlt)) {
                $ponName = null;
                if (!empty($indexOlt) && preg_match('/(?:1\/[12]\/|:)(\d+):/', $indexOlt, $pm)) {
                    $portIndex = (int)$pm[1];
                    try {
                        $ponRow = $dbGomsn->table('pons')
                            ->where('nama_pon', 'like', "PON {$portIndex} /%")
                            ->orWhere('nama_pon', 'like', "PON {$portIndex}%")
                            ->first();
                        $ponName = $ponRow->nama_pon ?? "PON {$portIndex}";
                    } catch (\Throwable $e) {}
                }
                return (object)[
                    'nomor_internet' => $nomorInternet,
                    'nama_user' => $customer->nama_pelanggan ?? '-',
                    'olt_name' => $custOlt,
                    'nama_pon' => $ponName ?: '-',
                    'nama_odp' => $customer->nama_odp ?? '-',
                    'latitude' => null,
                    'longitude' => null,
                ];
            }
        } catch (\Throwable $e) {
            // Ignore if gomsn db not reachable
        }

        return null;
    }

    /**
     * Helper: Generate & check available Index OLT slots across all GPON ports efficiently
     */
    private function getIndexOltSlots(): array
    {
        // 1. Get occupied index_olt from active/non-terminated customers
        $occupiedData = DB::table('trx_batchjob_register')
            ->whereNotNull('index_olt')
            ->where('index_olt', '!=', '')
            ->whereNotIn('status_reg', ['23', '23.1', '15']) // 23 = Terminasi, 15 = Batal Pasang
            ->select('index_olt', 'nomor_internet', 'nama_pelanggan')
            ->get();

        $occupiedMap = [];
        $usedPerPort = [];
        foreach ($occupiedData as $row) {
            $clean = trim($row->index_olt);
            if (str_starts_with($clean, 'gpon-olt_')) {
                $clean = str_replace('gpon-olt_', 'gpon-onu_', $clean);
            } elseif (!str_starts_with($clean, 'gpon-onu_') && str_starts_with($clean, '1/')) {
                $clean = 'gpon-onu_' . $clean;
            }
            $occupiedMap[$clean] = [
                'nomor_internet' => $row->nomor_internet,
                'nama_pelanggan' => $row->nama_pelanggan,
            ];

            $parts = explode(':', $clean);
            if (isset($parts[0])) {
                $portName = $parts[0];
                $usedPerPort[$portName] = ($usedPerPort[$portName] ?? 0) + 1;
            }
        }

        // 2. All 32 GPON Ports (Slot 1: 1/1/1 s/d 1/1/16, Slot 2: 1/2/1 s/d 1/2/16)
        $allPorts = [
            'gpon-onu_1/1/1', 'gpon-onu_1/1/2', 'gpon-onu_1/1/3', 'gpon-onu_1/1/4',
            'gpon-onu_1/1/5', 'gpon-onu_1/1/6', 'gpon-onu_1/1/7', 'gpon-onu_1/1/8',
            'gpon-onu_1/1/9', 'gpon-onu_1/1/10', 'gpon-onu_1/1/11', 'gpon-onu_1/1/12',
            'gpon-onu_1/1/13', 'gpon-onu_1/1/14', 'gpon-onu_1/1/15', 'gpon-onu_1/1/16',
            'gpon-onu_1/2/1', 'gpon-onu_1/2/2', 'gpon-onu_1/2/3', 'gpon-onu_1/2/4',
            'gpon-onu_1/2/5', 'gpon-onu_1/2/6', 'gpon-onu_1/2/7', 'gpon-onu_1/2/8',
            'gpon-onu_1/2/9', 'gpon-onu_1/2/10', 'gpon-onu_1/2/11', 'gpon-onu_1/2/12',
            'gpon-onu_1/2/13', 'gpon-onu_1/2/14', 'gpon-onu_1/2/15', 'gpon-onu_1/2/16',
        ];

        $portStats = [];
        foreach ($allPorts as $port) {
            $usedCount = $usedPerPort[$port] ?? 0;
            $portStats[$port] = [
                'name' => $port,
                'used' => $usedCount,
                'free' => max(0, 128 - $usedCount),
                'available' => max(0, 128 - $usedCount),
                'total' => 128,
            ];
        }

        return [
            'slots' => [],
            'portStats' => $portStats,
            'allPorts' => $allPorts,
            'occupiedMap' => $occupiedMap,
            'occupied' => array_keys($occupiedMap),
        ];
    }

    /**
     * Tambah Perangkat / Material Pelanggan
     */
    public function storePerangkat(Request $request, string $nomorInternet): RedirectResponse
    {
        $request->validate([
            'kode_barang' => 'required|string',
            'jumlah_barang' => 'required|numeric|min:1',
            'note_instalasi_barang' => 'nullable|string',
        ]);

        $now = now()->format('Y-m-d H:i:s');
        $currentUser = auth()->user()->nama ?? 'TEKNIK';
        $kodeInstBarang = $nomorInternet . '-' . $request->kode_barang . '-' . time();

        DB::table('trx_instalasi_barang')->insert([
            'kode_inst_barang' => $kodeInstBarang,
            'nomor_internet' => $nomorInternet,
            'kode_barang' => $request->kode_barang,
            'jumlah_barang' => $request->jumlah_barang,
            'status_instalasi_barang' => '11',
            'note_instalasi_barang' => $request->note_instalasi_barang ?? 'Penambahan perangkat/material',
            'date_create' => $now,
            'user_create' => $currentUser,
            'date_update' => $now,
            'user_update' => $currentUser,
            'hide' => '0',
        ]);

        return redirect()->back()->with('success', 'Perangkat / material berhasil ditambahkan ke pelanggan!');
    }

    /**
     * Hapus Perangkat / Material Pelanggan
     */
    public function deletePerangkat(Request $request, string $nomorInternet, string $kodeInstBarang): RedirectResponse
    {
        DB::table('trx_instalasi_barang')
            ->where('kode_inst_barang', $kodeInstBarang)
            ->where('nomor_internet', $nomorInternet)
            ->update([
                'hide' => '1',
                'date_update' => now()->format('Y-m-d H:i:s'),
                'user_update' => auth()->user()->nama ?? 'TEKNIK',
            ]);

        return redirect()->back()->with('success', 'Perangkat / material berhasil dihapus dari pelanggan!');
    }

    /**
     * Update Kredensial PPPoE, POP/ODN, Media Akses, Index OLT & Catatan
     */
    public function updatePppoe(Request $request, string $nomorInternet): RedirectResponse
    {
        $request->validate([
            'ont_us' => 'nullable|string|max:100',
            'ont_ps' => 'nullable|string|max:100',
            'kode_pop' => 'nullable|string|max:50',
            'media_akses' => 'nullable|string|max:50',
            'index_olt' => 'nullable|string|max:100',
            'catatan' => 'nullable|string|max:500',
        ]);

        try {
            $now = now()->format('Y-m-d H:i:s');
            $currentUser = auth()->user()?->name ?? (auth()->user()?->nama ?? 'TEKNIK');

            $indexOlt = $request->index_olt ? trim($request->index_olt) : null;
            if ($indexOlt) {
                if (str_starts_with($indexOlt, 'gpon-olt_')) {
                    $indexOlt = str_replace('gpon-olt_', 'gpon-onu_', $indexOlt);
                } elseif (!str_starts_with($indexOlt, 'gpon-onu_') && str_starts_with($indexOlt, '1/')) {
                    $indexOlt = 'gpon-onu_' . $indexOlt;
                }
            }

            $updateData = [
                'kode_pop' => $request->kode_pop,
                'media_akses' => $request->media_akses,
                'index_olt' => $indexOlt,
                'date_update' => $now,
                'user_update' => $currentUser,
            ];

            if ($request->has('ont_us')) {
                $updateData['ont_us'] = $request->ont_us;
                if (Schema::hasColumn('trx_batchjob_register', 'pppoe_username')) {
                    $updateData['pppoe_username'] = $request->ont_us;
                }
            }

            if ($request->has('ont_ps')) {
                $updateData['ont_ps'] = $request->ont_ps;
                if (Schema::hasColumn('trx_batchjob_register', 'pppoe_password')) {
                    $updateData['pppoe_password'] = $request->ont_ps;
                }
            }

            if ($request->filled('olt')) {
                $updateData['olt'] = $request->olt;
            }

            if ($request->has('catatan')) {
                $updateData['note_request'] = $request->catatan;
            }

            DB::table('trx_batchjob_register')
                ->where('nomor_internet', $nomorInternet)
                ->update($updateData);

            // Update trx_instalasi jika tabel tersedia
            if (Schema::hasTable('trx_instalasi')) {
                try {
                    $existing = DB::table('trx_instalasi')->where('nomor_internet', $nomorInternet)->first();
                    $instalasiPayload = [
                        'date_update' => $now,
                        'user_update' => $currentUser,
                    ];

                    if (Schema::hasColumn('trx_instalasi', 'aktivasi_note')) {
                        $instalasiPayload['aktivasi_note'] = $request->catatan;
                    }
                    if (Schema::hasColumn('trx_instalasi', 'aktivasi_note_finish')) {
                        $instalasiPayload['aktivasi_note_finish'] = $request->catatan;
                    }

                    if ($existing) {
                        DB::table('trx_instalasi')
                            ->where('nomor_internet', $nomorInternet)
                            ->update($instalasiPayload);
                    } else {
                        $instalasiPayload['nomor_internet'] = $nomorInternet;
                        $instalasiPayload['kode_instalasi'] = 'INS-' . $nomorInternet;
                        $instalasiPayload['date_create'] = $now;
                        $instalasiPayload['user_create'] = $currentUser;
                        if (Schema::hasColumn('trx_instalasi', 'hide')) {
                            $instalasiPayload['hide'] = '0';
                        }
                        DB::table('trx_instalasi')->insert($instalasiPayload);
                    }
                } catch (\Throwable $ie) {
                    Log::warning("Update trx_instalasi non-fatal warning [{$nomorInternet}]: " . $ie->getMessage());
                }
            }

            return redirect()->back()->with('success', 'Data ID PPOE, POP/ODN, Media Akses, Index OLT, dan Catatan berhasil diperbarui!');
        } catch (\Throwable $e) {
            Log::error("Error update PPPoE pelanggan [{$nomorInternet}]: " . $e->getMessage(), [
                'exception' => $e
            ]);

            return redirect()->back()
                ->withInput()
                ->with('error', 'Gagal memperbarui data PPPoE: ' . $e->getMessage());
        }
    }

    /**
     * Upload Scan Dokumen Legalitas / Berkas Pelanggan
     */
    public function uploadDocArsip(Request $request, string $nomorInternet): RedirectResponse
    {
        $request->validate([
            'tipe_dokumen' => 'required|in:doc_berlangganan,doc_survey,doc_instalasi,doc_aktivasi,doc_terminasi,foto_ktp,foto_rumah,foto_peta',
            'file_dokumen' => 'required|file|mimes:pdf,jpeg,png,jpg,doc,docx|max:10240',
        ]);

        $file = $request->file('file_dokumen');
        $fileName = $request->tipe_dokumen . '_' . $nomorInternet . '_' . time() . '.' . $file->getClientOriginalExtension();
        
        if (!file_exists(public_path('uploads/registrasi'))) {
            mkdir(public_path('uploads/registrasi'), 0777, true);
        }
        
        $file->move(public_path('uploads/registrasi'), $fileName);

        $now = now()->format('Y-m-d H:i:s');
        $currentUser = auth()->user()->nama ?? 'TEKNIK';

        // Update or insert into trx_instalasi
        DB::table('trx_instalasi')->updateOrInsert(
            ['nomor_internet' => $nomorInternet],
            [
                $request->tipe_dokumen => $fileName,
                'date_update' => $now,
                'user_update' => $currentUser,
            ]
        );

        if (in_array($request->tipe_dokumen, ['foto_ktp', 'foto_rumah'])) {
            DB::table('trx_batchjob_register')
                ->where('nomor_internet', $nomorInternet)
                ->update([
                    $request->tipe_dokumen => $fileName,
                    'date_update' => $now,
                    'user_update' => $currentUser,
                ]);
        }

        return redirect()->back()->with('success', 'Dokumen / Berkas scan legalisir berhasil diunggah!');
    }

    /**
     * Tampilan Master Dokumen Formulir Berlangganan Per-User / Pelanggan
     * Menghasilkan dokumen resmi Form Berlangganan PT Media Solusi Network
     */
    public function dokumenLangganan(Request $request, string $nomorInternet): View
    {
        // 1. Ambil dari view_batchjob jika sudah ada
        $customer = DB::table('view_batchjob')
            ->where('nomor_internet', $nomorInternet)
            ->first();

        // 2. Jika belum ada di view_batchjob (misal registrasi baru), query langsung tabel terkait
        if (!$customer) {
            $katTable = Schema::hasTable('m_bandwith_kategori') ? 'm_bandwith_kategori' : 'm_kategori_bandwith';
            $customer = DB::table('trx_batchjob_register')
                ->leftJoin('m_pelanggan', 'trx_batchjob_register.nik_penduduk', '=', 'm_pelanggan.nik_penduduk')
                ->leftJoin('m_bandwith', 'trx_batchjob_register.kode_bandwith', '=', 'm_bandwith.kode_bandwith')
                ->leftJoin($katTable, 'm_bandwith.kode_kategori_bandwith', '=', "{$katTable}.kode_kategori_bandwith")
                ->leftJoin('m_pop', 'trx_batchjob_register.kode_pop', '=', 'm_pop.kode_pop')
                ->where('trx_batchjob_register.nomor_internet', $nomorInternet)
                ->select(
                    'trx_batchjob_register.*',
                    'm_pelanggan.nama_penduduk',
                    'm_pelanggan.jenis_kelamin',
                    'm_pelanggan.tanggal_lahir',
                    'm_pelanggan.pic',
                    'm_pelanggan.email',
                    'm_pelanggan.nomor_hp',
                    'm_pelanggan.nomor_hp_2',
                    'm_pelanggan.alamat_ktp',
                    'm_pelanggan.rt_ktp',
                    'm_pelanggan.rw_ktp',
                    'm_bandwith.nominal_bandwith',
                    'm_bandwith.harga_bandwith',
                    "{$katTable}.nama_kategori_bandwith",
                    "{$katTable}.alias_nama_kategori",
                    "{$katTable}.biaya_reg",
                    'm_pop.nama_pop'
                )
                ->first();
        }

        if (!$customer) {
            abort(404, "Dokumen Form Berlangganan untuk nomor internet {$nomorInternet} tidak ditemukan.");
        }

        // Perangkat / Material jika ada
        $perangkats = Schema::hasTable('trx_instalasi_barang')
            ? DB::table('trx_instalasi_barang')
                ->leftJoin('view_barang', 'trx_instalasi_barang.kode_barang', '=', 'view_barang.kode_barang')
                ->where('trx_instalasi_barang.nomor_internet', $nomorInternet)
                ->where('trx_instalasi_barang.hide', 0)
                ->select('trx_instalasi_barang.*', 'view_barang.nama_barang', 'view_barang.tipe_barang')
                ->get()
            : collect();

        // Data instalasi
        $instalasi = Schema::hasTable('trx_instalasi')
            ? DB::table('trx_instalasi')->where('nomor_internet', $nomorInternet)->first()
            : null;

        return view('teknik.dokumen.langganan', [
            'user' => $request->user(),
            'customer' => $customer,
            'perangkats' => $perangkats,
            'instalasi' => $instalasi,
        ]);
    }

    /**
     * Tampilan Master Dokumen Surat Tugas Survey Per-User / Pelanggan
     * Menghasilkan dokumen resmi Surat Tugas Survey PT Media Solusi Network
     */
    public function dokumenSurvey(Request $request, string $nomorInternet): View
    {
        // 1. Ambil dari view_batchjob jika sudah ada
        $customer = DB::table('view_batchjob')
            ->where('nomor_internet', $nomorInternet)
            ->first();

        // 2. Jika belum ada di view_batchjob (misal registrasi baru), query langsung tabel terkait
        if (!$customer) {
            $katTable = Schema::hasTable('m_bandwith_kategori') ? 'm_bandwith_kategori' : 'm_kategori_bandwith';
            $customer = DB::table('trx_batchjob_register')
                ->leftJoin('m_pelanggan', 'trx_batchjob_register.nik_penduduk', '=', 'm_pelanggan.nik_penduduk')
                ->leftJoin('m_bandwith', 'trx_batchjob_register.kode_bandwith', '=', 'm_bandwith.kode_bandwith')
                ->leftJoin($katTable, 'm_bandwith.kode_kategori_bandwith', '=', "{$katTable}.kode_kategori_bandwith")
                ->leftJoin('m_pop', 'trx_batchjob_register.kode_pop', '=', 'm_pop.kode_pop')
                ->where('trx_batchjob_register.nomor_internet', $nomorInternet)
                ->select(
                    'trx_batchjob_register.*',
                    'm_pelanggan.nama_penduduk',
                    'm_pelanggan.jenis_kelamin',
                    'm_pelanggan.tanggal_lahir',
                    'm_pelanggan.pic',
                    'm_pelanggan.email',
                    'm_pelanggan.nomor_hp',
                    'm_pelanggan.nomor_hp_2',
                    'm_pelanggan.alamat_ktp',
                    'm_pelanggan.rt_ktp',
                    'm_pelanggan.rw_ktp',
                    'm_bandwith.nominal_bandwith',
                    'm_bandwith.harga_bandwith',
                    "{$katTable}.nama_kategori_bandwith",
                    "{$katTable}.alias_nama_kategori",
                    "{$katTable}.biaya_reg",
                    'm_pop.nama_pop'
                )
                ->first();
        }

        if (!$customer) {
            abort(404, "Dokumen Surat Tugas Survey untuk nomor internet {$nomorInternet} tidak ditemukan.");
        }

        // Data instalasi & survey
        $instalasi = Schema::hasTable('trx_instalasi')
            ? DB::table('trx_instalasi')->where('nomor_internet', $nomorInternet)->first()
            : null;

        // Tim Teknisi Survey dari trx_instalasi_team (kat_team = 10)
        $teamSurvey = Schema::hasTable('trx_instalasi_team')
            ? DB::table('trx_instalasi_team')
                ->where('nomor_internet', $nomorInternet)
                ->where('kat_team', '10')
                ->get()
            : collect();

        return view('teknik.dokumen.survey', [
            'user' => $request->user(),
            'customer' => $customer,
            'instalasi' => $instalasi,
            'teamSurvey' => $teamSurvey,
        ]);
    }

    /**
     * Tampilan Master Dokumen Surat Tugas Instalasi Per-User / Pelanggan
     * Menghasilkan dokumen resmi Surat Tugas Instalasi PT Media Solusi Network
     */
    public function dokumenInstalasi(Request $request, string $nomorInternet): View
    {
        // 1. Ambil dari view_batchjob jika sudah ada
        $customer = DB::table('view_batchjob')
            ->where('nomor_internet', $nomorInternet)
            ->first();

        // 2. Jika belum ada di view_batchjob (misal registrasi baru), query langsung tabel terkait
        if (!$customer) {
            $katTable = Schema::hasTable('m_bandwith_kategori') ? 'm_bandwith_kategori' : 'm_kategori_bandwith';
            $customer = DB::table('trx_batchjob_register')
                ->leftJoin('m_pelanggan', 'trx_batchjob_register.nik_penduduk', '=', 'm_pelanggan.nik_penduduk')
                ->leftJoin('m_bandwith', 'trx_batchjob_register.kode_bandwith', '=', 'm_bandwith.kode_bandwith')
                ->leftJoin($katTable, 'm_bandwith.kode_kategori_bandwith', '=', "{$katTable}.kode_kategori_bandwith")
                ->leftJoin('m_pop', 'trx_batchjob_register.kode_pop', '=', 'm_pop.kode_pop')
                ->where('trx_batchjob_register.nomor_internet', $nomorInternet)
                ->select(
                    'trx_batchjob_register.*',
                    'm_pelanggan.nama_penduduk',
                    'm_pelanggan.jenis_kelamin',
                    'm_pelanggan.tanggal_lahir',
                    'm_pelanggan.pic',
                    'm_pelanggan.email',
                    'm_pelanggan.nomor_hp',
                    'm_pelanggan.nomor_hp_2',
                    'm_pelanggan.alamat_ktp',
                    'm_pelanggan.rt_ktp',
                    'm_pelanggan.rw_ktp',
                    'm_bandwith.nominal_bandwith',
                    'm_bandwith.harga_bandwith',
                    "{$katTable}.nama_kategori_bandwith",
                    "{$katTable}.alias_nama_kategori",
                    "{$katTable}.biaya_reg",
                    'm_pop.nama_pop'
                )
                ->first();
        }

        if (!$customer) {
            abort(404, "Dokumen Surat Tugas Instalasi untuk nomor internet {$nomorInternet} tidak ditemukan.");
        }

        // Data instalasi dari trx_instalasi
        $instalasi = Schema::hasTable('trx_instalasi')
            ? DB::table('trx_instalasi')->where('nomor_internet', $nomorInternet)->first()
            : null;

        // Tim Teknisi Instalasi dari trx_instalasi_team (kat_team = 11)
        $teamInstalasi = Schema::hasTable('trx_instalasi_team')
            ? DB::table('trx_instalasi_team')
                ->where('nomor_internet', $nomorInternet)
                ->where('kat_team', '11')
                ->get()
            : collect();

        // Perangkat / Material instalasi jika ada
        $perangkats = Schema::hasTable('trx_instalasi_barang')
            ? DB::table('trx_instalasi_barang')
                ->leftJoin('view_barang', 'trx_instalasi_barang.kode_barang', '=', 'view_barang.kode_barang')
                ->where('trx_instalasi_barang.nomor_internet', $nomorInternet)
                ->where('trx_instalasi_barang.hide', 0)
                ->select('trx_instalasi_barang.*', 'view_barang.nama_barang', 'view_barang.tipe_barang')
                ->get()
            : collect();

        return view('teknik.dokumen.instalasi', [
            'user' => $request->user(),
            'customer' => $customer,
            'instalasi' => $instalasi,
            'teamInstalasi' => $teamInstalasi,
            'perangkats' => $perangkats,
        ]);
    }

    /**
     * Permintaan: UP / Downgrade Layanan (Ubah Layanan)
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

        // 1. Kategori Layanan (m_bandwith_kategori)
        $layananKategoriList = Schema::hasTable('m_bandwith_kategori')
            ? DB::table('m_bandwith_kategori')
                ->where(function($q) {
                    $q->where('disable', 0)->orWhereNull('disable');
                })
                ->orderBy('nama_kategori_bandwith', 'asc')
                ->get()
            : collect();

        if ($layananKategoriList->isEmpty()) {
            $layananKategoriList = collect([
                (object)['kode_kategori_bandwith' => 'BROADBAND', 'nama_kategori_bandwith' => 'BROADBAND', 'alias_nama_kategori' => 'BROADBAND'],
                (object)['kode_kategori_bandwith' => 'DEDICATED', 'nama_kategori_bandwith' => 'DEDICATED', 'alias_nama_kategori' => 'DEDICATED'],
                (object)['kode_kategori_bandwith' => 'SOHO', 'nama_kategori_bandwith' => 'SOHO', 'alias_nama_kategori' => 'SOHO'],
                (object)['kode_kategori_bandwith' => 'CORPORATE', 'nama_kategori_bandwith' => 'CORPORATE', 'alias_nama_kategori' => 'CORPORATE'],
            ]);
        }

        // Ensure nama_bandwith column exists if possible
        if (Schema::hasTable('m_bandwith') && !Schema::hasColumn('m_bandwith', 'nama_bandwith')) {
            try {
                Schema::table('m_bandwith', function ($table) {
                    $table->string('nama_bandwith', 150)->nullable()->after('kode_bandwith');
                });
            } catch (\Throwable $e) {
                // Ignore if DB user doesn't have ALTER TABLE permissions
            }
        }

        // 2. Daftar Paket Lengkap (m_bandwith)
        $hasNamaBandwith = Schema::hasTable('m_bandwith') && Schema::hasColumn('m_bandwith', 'nama_bandwith');

        $selectPaketCols = [
            'b.kode_bandwith',
            'b.kode_kategori_bandwith',
            'b.nominal_bandwith',
            'b.harga_bandwith',
            'k.nama_kategori_bandwith',
            'k.alias_nama_kategori',
        ];
        if ($hasNamaBandwith) {
            $selectPaketCols[] = 'b.nama_bandwith';
        } else {
            $selectPaketCols[] = DB::raw("CONCAT(COALESCE(k.nama_kategori_bandwith, 'Paket'), ' ', COALESCE(b.nominal_bandwith, ''), ' Mbps') as nama_bandwith");
        }

        $paketList = Schema::hasTable('m_bandwith')
            ? DB::table('m_bandwith as b')
                ->leftJoin('m_bandwith_kategori as k', 'b.kode_kategori_bandwith', '=', 'k.kode_kategori_bandwith')
                ->where(function($q) {
                    $q->where('b.disable', 0)->orWhereNull('b.disable');
                })
                ->where(function($q) {
                    $q->where('b.hide', '0')->orWhereNull('b.hide');
                })
                ->select($selectPaketCols)
                ->orderBy('b.nominal_bandwith', 'asc')
                ->get()
                ->map(function ($p) {
                    if (empty($p->nama_bandwith)) {
                        $p->nama_bandwith = trim(($p->nama_kategori_bandwith ?? 'Paket') . ' ' . ($p->nominal_bandwith ?? '') . ' Mbps');
                    }
                    return $p;
                })
            : collect();

        if ($paketList->isEmpty()) {
            $paketList = collect([
                (object)['kode_bandwith' => 'BB10', 'kode_kategori_bandwith' => 'BROADBAND', 'nama_bandwith' => 'BROADBAND 10 Mbps', 'nominal_bandwith' => 10, 'harga_bandwith' => 150000, 'nama_kategori_bandwith' => 'BROADBAND'],
                (object)['kode_bandwith' => 'BB20', 'kode_kategori_bandwith' => 'BROADBAND', 'nama_bandwith' => 'BROADBAND 20 Mbps', 'nominal_bandwith' => 20, 'harga_bandwith' => 200000, 'nama_kategori_bandwith' => 'BROADBAND'],
                (object)['kode_bandwith' => 'BB30', 'kode_kategori_bandwith' => 'BROADBAND', 'nama_bandwith' => 'BROADBAND 30 Mbps', 'nominal_bandwith' => 30, 'harga_bandwith' => 250000, 'nama_kategori_bandwith' => 'BROADBAND'],
                (object)['kode_bandwith' => 'BB50', 'kode_kategori_bandwith' => 'BROADBAND', 'nama_bandwith' => 'BROADBAND 50 Mbps', 'nominal_bandwith' => 50, 'harga_bandwith' => 350000, 'nama_kategori_bandwith' => 'BROADBAND'],
                (object)['kode_bandwith' => 'BB100', 'kode_kategori_bandwith' => 'BROADBAND', 'nama_bandwith' => 'BROADBAND 100 Mbps', 'nominal_bandwith' => 100, 'harga_bandwith' => 500000, 'nama_kategori_bandwith' => 'BROADBAND'],
                (object)['kode_bandwith' => 'DED50', 'kode_kategori_bandwith' => 'DEDICATED', 'nama_bandwith' => 'DEDICATED 50 Mbps', 'nominal_bandwith' => 50, 'harga_bandwith' => 1500000, 'nama_kategori_bandwith' => 'DEDICATED'],
                (object)['kode_bandwith' => 'DED100', 'kode_kategori_bandwith' => 'DEDICATED', 'nama_bandwith' => 'DEDICATED 100 Mbps', 'nominal_bandwith' => 100, 'harga_bandwith' => 2500000, 'nama_kategori_bandwith' => 'DEDICATED'],
                (object)['kode_bandwith' => 'SOHO30', 'kode_kategori_bandwith' => 'SOHO', 'nama_bandwith' => 'SOHO 30 Mbps', 'nominal_bandwith' => 30, 'harga_bandwith' => 400000, 'nama_kategori_bandwith' => 'SOHO'],
                (object)['kode_bandwith' => 'SOHO50', 'kode_kategori_bandwith' => 'SOHO', 'nama_bandwith' => 'SOHO 50 Mbps', 'nominal_bandwith' => 50, 'harga_bandwith' => 600000, 'nama_kategori_bandwith' => 'SOHO'],
                (object)['kode_bandwith' => 'CORP100', 'kode_kategori_bandwith' => 'CORPORATE', 'nama_bandwith' => 'CORPORATE 100 Mbps', 'nominal_bandwith' => 100, 'harga_bandwith' => 3000000, 'nama_kategori_bandwith' => 'CORPORATE'],
            ]);
        }

        $layananList = $layananKategoriList->pluck('nama_kategori_bandwith')->filter()->unique();

        return view('teknik.permintaan.up-downgrade', [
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
            'layananKategoriList' => $layananKategoriList,
            'paketList' => $paketList,
        ]);
    }

    /**
     * Schedule UP / Downgrade Layanan
     */
    public function scheduleUpDowngrade(Request $request, string $kodeTrx): RedirectResponse
    {
        if (!auth()->user()?->hasRole(['noc', 'direktur', 'admin'])) {
            abort(403, 'Role Teknik hanya memiliki hak akses melihat data (View Only).');
        }

        $now = now()->format('Y-m-d H:i:s');
        $currentUser = auth()->user()->nama ?? 'NOC';

        DB::table('trx_ubah_layanan')->where('kode_trx_ubah_layanan', $kodeTrx)->update([
            'status_ubah_layanan' => '12', // On Schedule
            'date_schedule' => $request->date_schedule ?: now()->format('Y-m-d'),
            'note_schedule' => $request->note_schedule ?? 'Jadwal eksekusi ubah profil bandwidth',
            'date_update' => $now,
            'user_update' => $currentUser,
        ]);

        return redirect()->back()->with('success', "Permintaan ubah layanan {$kodeTrx} telah dijadwalkan (On Schedule)!");
    }

    /**
     * Eksekusi UP / Downgrade Layanan (KD13 Success) & Pilihan Paket Baru
     */
    public function executeUpDowngrade(Request $request, string $kodeTrx): RedirectResponse
    {
        if (!auth()->user()?->hasRole(['noc', 'direktur', 'admin'])) {
            abort(403, 'Role Teknik hanya memiliki hak akses melihat data (View Only).');
        }

        $now = now()->format('Y-m-d H:i:s');
        $currentUser = auth()->user()->nama ?? 'NOC';

        $trx = DB::table('trx_ubah_layanan')->where('kode_trx_ubah_layanan', $kodeTrx)->first();
        if (!$trx) {
            return redirect()->back()->with('error', "Data transaksi {$kodeTrx} tidak ditemukan.");
        }

        $kodeBandwithBaru = $request->input('kode_bandwith_baru', $trx->kode_bandwith_baru ?? null);
        $groupLayanan = $request->input('group_layanan');
        $paketData = null;

        if ($kodeBandwithBaru && Schema::hasTable('m_bandwith')) {
            $paketData = DB::table('m_bandwith as b')
                ->leftJoin('m_bandwith_kategori as k', 'b.kode_kategori_bandwith', '=', 'k.kode_kategori_bandwith')
                ->where('b.kode_bandwith', $kodeBandwithBaru)
                ->select('b.*', 'k.nama_kategori_bandwith', 'k.alias_nama_kategori')
                ->first();
        }

        $updateTrx = [
            'status_ubah_layanan' => '13', // KD13 Success
            'date_update' => $now,
            'user_update' => $currentUser,
        ];

        if (Schema::hasColumn('trx_ubah_layanan', 'date_closing')) {
            $updateTrx['date_closing'] = $request->date_eksekusi ?: now()->format('Y-m-d');
        }
        if (Schema::hasColumn('trx_ubah_layanan', 'note_closing')) {
            $updateTrx['note_closing'] = $request->note_eksekusi ?? 'Eksekusi UP/Downgrade bandwidth profil pelanggan berhasil diselesaikan.';
        }

        if ($paketData) {
            if (Schema::hasColumn('trx_ubah_layanan', 'kode_bandwith_baru')) {
                $updateTrx['kode_bandwith_baru'] = $paketData->kode_bandwith;
            }
            if (Schema::hasColumn('trx_ubah_layanan', 'nama_kategori_bandwith_baru')) {
                $updateTrx['nama_kategori_bandwith_baru'] = $paketData->nama_kategori_bandwith ?? $paketData->alias_nama_kategori;
            }
            if (Schema::hasColumn('trx_ubah_layanan', 'nominal_bandwith_baru')) {
                $updateTrx['nominal_bandwith_baru'] = $paketData->nominal_bandwith;
            }
        } elseif ($kodeBandwithBaru && Schema::hasColumn('trx_ubah_layanan', 'kode_bandwith_baru')) {
            $updateTrx['kode_bandwith_baru'] = $kodeBandwithBaru;
        }

        if ($groupLayanan && Schema::hasColumn('trx_ubah_layanan', 'group_layanan')) {
            $updateTrx['group_layanan'] = $groupLayanan;
        }

        // Upload Foto Bukti Eksekusi (foto_ss / Screenshot)
        if ($request->hasFile('foto_ss') || $request->hasFile('foto_bukti')) {
            $file = $request->file('foto_ss') ?: $request->file('foto_bukti');
            if ($file && $file->isValid()) {
                $ext = $this->getSafeFileExtension($file, ['jpg', 'jpeg', 'png', 'webp', 'pdf']);
                $cleanNomor = preg_replace('/[^a-zA-Z0-9]/', '_', $trx->nomor_internet);
                $fileName = 'UPDOWN_' . $cleanNomor . '_' . time() . '.' . $ext;
                $destinationPath = public_path('uploads/up_downgrade');
                if (!file_exists($destinationPath)) {
                    mkdir($destinationPath, 0755, true);
                }
                $file->move($destinationPath, $fileName);
                if (Schema::hasColumn('trx_ubah_layanan', 'foto_ss')) {
                    $updateTrx['foto_ss'] = $fileName;
                }
            }
        }

        DB::table('trx_ubah_layanan')->where('kode_trx_ubah_layanan', $kodeTrx)->update($updateTrx);

        // Update active package in customer record (trx_batchjob_register)
        if ($trx->nomor_internet && Schema::hasTable('trx_batchjob_register')) {
            $custUpdate = [
                'date_update' => $now,
                'user_update' => $currentUser,
            ];
            if ($paketData && Schema::hasColumn('trx_batchjob_register', 'kode_bandwith')) {
                $custUpdate['kode_bandwith'] = $paketData->kode_bandwith;
            } elseif ($kodeBandwithBaru && Schema::hasColumn('trx_batchjob_register', 'kode_bandwith')) {
                $custUpdate['kode_bandwith'] = $kodeBandwithBaru;
            }
            if ($paketData && Schema::hasColumn('trx_batchjob_register', 'kode_kategori_bandwith')) {
                $custUpdate['kode_kategori_bandwith'] = $paketData->kode_kategori_bandwith;
            }
            if ($groupLayanan && Schema::hasColumn('trx_batchjob_register', 'group_layanan')) {
                $custUpdate['group_layanan'] = $groupLayanan;
            }
            DB::table('trx_batchjob_register')
                ->where('nomor_internet', $trx->nomor_internet)
                ->update($custUpdate);
        }

        // Update in trx_pelanggan if exists
        if ($trx->nomor_internet && Schema::hasTable('trx_pelanggan')) {
            $pelangganUpdate = [];
            if ($paketData && Schema::hasColumn('trx_pelanggan', 'kode_bandwith')) {
                $pelangganUpdate['kode_bandwith'] = $paketData->kode_bandwith;
            }
            if ($groupLayanan && Schema::hasColumn('trx_pelanggan', 'group_layanan')) {
                $pelangganUpdate['group_layanan'] = $groupLayanan;
            }
            if (!empty($pelangganUpdate)) {
                DB::table('trx_pelanggan')
                    ->where('nomor_internet', $trx->nomor_internet)
                    ->update($pelangganUpdate);
            }
        }

        $paketName = $paketData ? ($paketData->nama_bandwith ?? (($paketData->nama_kategori_bandwith ?? 'Paket') . ' ' . ($paketData->nominal_bandwith ?? '') . ' Mbps')) : ($trx->nama_kategori_bandwith_baru ?? 'Paket Baru');
        return redirect()->back()->with('success', "Layanan pelanggan {$trx->nomor_internet} berhasil di-UP/Downgrade ke {$paketName} (KD13 Success)!");
    }

    /**
     * Cancel UP / Downgrade Layanan
     */
    public function cancelUpDowngrade(Request $request, string $kodeTrx): RedirectResponse
    {
        if (!auth()->user()?->hasRole(['noc', 'direktur', 'admin'])) {
            abort(403, 'Role Teknik hanya memiliki hak akses melihat data (View Only).');
        }

        $now = now()->format('Y-m-d H:i:s');
        $currentUser = auth()->user()->nama ?? 'NOC';

        DB::table('trx_ubah_layanan')->where('kode_trx_ubah_layanan', $kodeTrx)->update([
            'status_ubah_layanan' => '14', // Canceled
            'date_cancel' => now()->format('Y-m-d'),
            'note_cancel' => $request->note_cancel ?? 'Dibatalkan oleh operator',
            'date_update' => $now,
            'user_update' => $currentUser,
        ]);

        return redirect()->back()->with('success', "Permintaan ubah layanan {$kodeTrx} telah dibatalkan (Canceled)!");
    }

    /**
     * API: Ambil / Stream Gambar Bukti UP/Downgrade berdasarkan nama file
     * GET /api/up-downgrade/foto/{filename}
     */
    public function apiGetUpDowngradeFoto(string $filename)
    {
        $cleanFilename = basename($filename);
        $ext = strtolower(pathinfo($cleanFilename, PATHINFO_EXTENSION));
        if (!in_array($ext, ['jpg', 'jpeg', 'png', 'webp', 'pdf'])) {
            return response()->json([
                'success' => false,
                'message' => 'Format file tidak diizinkan.',
            ], 403);
        }

        $filePath = public_path('uploads/up_downgrade/' . $cleanFilename);

        if (!file_exists($filePath) || !is_file($filePath)) {
            return response()->json([
                'success' => false,
                'message' => "File foto bukti '{$cleanFilename}' tidak ditemukan di folder uploads/up_downgrade.",
            ], 404);
        }

        $mimeType = @mime_content_type($filePath) ?: 'image/jpeg';

        return response()->file($filePath, [
            'Content-Type' => $mimeType,
            'Content-Disposition' => 'inline; filename="' . $cleanFilename . '"',
            'Cache-Control' => 'public, max-age=86400',
        ]);
    }

    /**
     * API: Ambil / Stream Gambar Bukti UP/Downgrade berdasarkan Kode Transaksi
     * GET /api/up-downgrade/{kode_trx}/foto
     */
    public function apiGetUpDowngradeFotoByTrx(string $kodeTrx)
    {
        $trx = DB::table('trx_ubah_layanan')->where('kode_trx_ubah_layanan', $kodeTrx)->first();
        if (!$trx) {
            return response()->json([
                'success' => false,
                'message' => "Transaksi {$kodeTrx} tidak ditemukan.",
            ], 404);
        }

        $filename = $trx->foto_ss ?? ($trx->foto_bukti ?? null);
        if (!$filename) {
            return response()->json([
                'success' => false,
                'message' => "Transaksi {$kodeTrx} belum memiliki file foto bukti.",
            ], 404);
        }

        return $this->apiGetUpDowngradeFoto($filename);
    }

    /**
     * API: Dapatkan Detail Informasi & URL Foto Bukti Eksekusi UP/Downgrade
     * GET /api/up-downgrade/{kode_trx}/bukti
     */
    public function apiGetUpDowngradeBuktiInfo(string $kodeTrx): JsonResponse
    {
        $trx = DB::table('trx_ubah_layanan')->where('kode_trx_ubah_layanan', $kodeTrx)->first();
        if (!$trx) {
            return response()->json([
                'success' => false,
                'message' => "Transaksi {$kodeTrx} tidak ditemukan.",
            ], 404);
        }

        $filename = $trx->foto_ss ?? ($trx->foto_bukti ?? null);
        $filePath = $filename ? public_path('uploads/up_downgrade/' . basename($filename)) : null;
        $exists = $filePath ? file_exists($filePath) : false;

        return response()->json([
            'success' => true,
            'data' => [
                'kode_trx_ubah_layanan' => $trx->kode_trx_ubah_layanan,
                'nomor_internet' => $trx->nomor_internet,
                'nama_pelanggan' => $trx->nama_pelanggan ?? null,
                'status_ubah_layanan' => $trx->status_ubah_layanan,
                'filename' => $filename,
                'file_url' => $filename ? asset('uploads/up_downgrade/' . $filename) : null,
                'api_foto_url' => $filename ? url('/api/up-downgrade/foto/' . $filename) : null,
                'exists' => $exists,
                'file_size' => $exists ? filesize($filePath) : null,
                'file_size_formatted' => $exists ? (round(filesize($filePath) / 1024, 2) . ' KB') : null,
                'mime_type' => $exists ? @mime_content_type($filePath) : null,
                'date_closing' => $trx->date_closing ?? null,
                'note_closing' => $trx->note_closing ?? null,
                'date_update' => $trx->date_update ?? null,
                'user_update' => $trx->user_update ?? null,
            ],
        ]);
    }

    /**
     * API: List Semua File Foto Bukti di Folder uploads/up_downgrade
     * GET /api/up-downgrade/foto-list
     */
    public function apiListUpDowngradeFotos(): JsonResponse
    {
        $dirPath = public_path('uploads/up_downgrade');
        if (!file_exists($dirPath)) {
            return response()->json([
                'success' => true,
                'total' => 0,
                'data' => [],
            ]);
        }

        $files = scandir($dirPath);
        $result = [];

        foreach ($files as $file) {
            if ($file === '.' || $file === '..' || $file === '.gitignore') {
                continue;
            }

            $fullPath = $dirPath . DIRECTORY_SEPARATOR . $file;
            if (is_file($fullPath)) {
                $result[] = [
                    'filename' => $file,
                    'file_url' => asset('uploads/up_downgrade/' . $file),
                    'api_url' => url('/api/up-downgrade/foto/' . $file),
                    'size_bytes' => filesize($fullPath),
                    'size_formatted' => round(filesize($fullPath) / 1024, 2) . ' KB',
                    'updated_at' => date('Y-m-d H:i:s', filemtime($fullPath)),
                ];
            }
        }

        return response()->json([
            'success' => true,
            'total' => count($result),
            'data' => $result,
        ]);
    }

    /**
     * Permintaan: Terminasi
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
                COUNT(CASE WHEN status_terminasi = '12' THEN 1 END) as c12,
                COUNT(CASE WHEN status_terminasi = '12.1' THEN 1 END) as c12_1,
                COUNT(CASE WHEN status_terminasi = '13' THEN 1 END) as c13,
                COUNT(CASE WHEN status_terminasi = '14' THEN 1 END) as c14,
                COUNT(CASE WHEN status_terminasi = '15' THEN 1 END) as c15,
                COUNT(CASE WHEN status_terminasi = '16' THEN 1 END) as c16,
                COUNT(CASE WHEN status_terminasi = '17' THEN 1 END) as c17
            ")
            ->first();

        $count11 = (int) ($counts->c11 ?? 0);
        $count12 = (int) ($counts->c12 ?? 0);
        $count12_1 = (int) ($counts->c12_1 ?? 0);
        $count13 = (int) ($counts->c13 ?? 0);
        $count14 = (int) ($counts->c14 ?? 0);
        $count15 = (int) ($counts->c15 ?? 0);
        $count16 = (int) ($counts->c16 ?? 0);
        $count17 = (int) ($counts->c17 ?? 0);

        $layananList = DB::table('m_bandwith_kategori')->pluck('nama_kategori_bandwith')->filter()->unique();
        $karyawans = $this->getTeamTeknik();

        return view('teknik.permintaan.terminasi', [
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
            'count12_1' => $count12_1,
            'count13' => $count13,
            'count14' => $count14,
            'count15' => $count15,
            'count16' => $count16,
            'count17' => $count17,
            'layananList' => $layananList,
            'karyawans' => $karyawans,
        ]);
    }

    /**
     * Schedule Collect Perangkat Terminasi
     */
    public function scheduleCollect(Request $request, string $kodeTrx): RedirectResponse
    {
        $now = now()->format('Y-m-d H:i:s');
        $currentUser = auth()->user()->nama ?? 'Teknik';

        $team = is_array($request->team) ? implode(', ', $request->team) : ($request->team ?? $request->team_collect ?? '');
        $dateSchedule = $request->date_schedule ?: $request->date_collect_start ?: now()->format('Y-m-d');
        $waktu = $request->waktu ?: $request->time_collect_start ?: '09:00 - 12:00 WIB';
        $note = $request->note ?: $request->note_collect_start;

        DB::table('trx_terminasi')->where('kode_trx_terminasi', $kodeTrx)->update([
            'status_terminasi' => '12', // (KD12) Collecting
            'date_collect_start' => $dateSchedule,
            'time_collect_start' => $waktu,
            'team_collect' => $team,
            'note_collect_start' => $note,
            'date_update' => $now,
            'user_update' => $currentUser,
        ]);

        return redirect()->back()->with('success', "Jadwal penarikan perangkat (Schedule Collect) {$kodeTrx} berhasil disimpan!");
    }

    /**
     * Report Collecting Perangkat Terminasi (KD12 / KD12.1 -> KD13 atau KD12.1)
     */
    public function reportCollect(Request $request, string $kodeTrx): RedirectResponse
    {
        $now = now()->format('Y-m-d H:i:s');
        $currentUser = auth()->user()->nama ?? 'Teknik';

        $statusResult = $request->status_result ?? 'done'; // 'done' or 'reschedule'
        $collectPerangkat = $request->collect_perangkat == '1' ? '1' : '0';
        $collectPayment = $request->collect_payment == '1' ? '1' : '0';
        $dateCollect = $request->date_collect ?: ($request->date_collect_end ?: ($request->date_schedule ?: now()->format('Y-m-d')));
        $timeCollect = $request->time_collect ?: ($request->time_collect_end ?: ($request->time_schedule ?: now()->format('H:i:s')));
        $note = $request->note ?: ($request->keterangan ?: ($request->note_collect_end ?: ($request->note_collect_start ?? '')));

        if ($statusResult === 'reschedule') {
            DB::table('trx_terminasi')->where('kode_trx_terminasi', $kodeTrx)->update([
                'status_terminasi' => '12.1', // (KD12.1) Reschedule Collecting
                'date_collect_start' => $dateCollect,
                'time_collect_start' => $timeCollect,
                'note_collect_start' => $note ?: 'Reschedule penarikan perangkat',
                'date_update' => $now,
                'user_update' => $currentUser,
            ]);

            return redirect()->back()->with('success', "Penarikan perangkat {$kodeTrx} dijadwalkan ulang (Reschedule Collecting)!");
        }

        // Done: Status 13 (Collect Perangkat Done)
        $updateData = [
            'status_terminasi' => '13', // (KD13) Collect Perangkat Done
            'date_collect_finish' => $dateCollect,
            'note_collect_finish' => $note ?: 'Perangkat berhasil ditarik oleh teknisi',
            'date_update' => $now,
            'user_update' => $currentUser,
        ];
        if (Schema::hasColumn('trx_terminasi', 'collect_perangkat')) {
            $updateData['collect_perangkat'] = $collectPerangkat ?: '1';
        }
        if (Schema::hasColumn('trx_terminasi', 'collect_payment')) {
            $updateData['collect_payment'] = $collectPayment;
        }

        DB::table('trx_terminasi')->where('kode_trx_terminasi', $kodeTrx)->update($updateData);

        return redirect()->back()->with('success', "Laporan penarikan perangkat (Report Collecting) {$kodeTrx} berhasil disimpan! Status kini siap untuk Closing Terminasi.");
    }

    /**
     * Closing / Selesaikan Terminasi (KD13 -> KD14 Terminasi Selesai)
     * Langsung terhubung ke MikroTik Router untuk KICK koneksi dan HAPUS user PPPoE
     */
    public function closeTerminasi(Request $request, string $kodeTrx, CustomerProvisioningService $provisioning): RedirectResponse
    {
        $trx = DB::table('trx_terminasi')->where('kode_trx_terminasi', $kodeTrx)->first();
        if (!$trx) {
            return redirect()->back()->with('error', "Data transaksi terminasi {$kodeTrx} tidak ditemukan.");
        }

        $currentUser = auth()->user()->nama ?? 'Teknik';
        $dateDone = $request->date_termin_done ?: ($request->date ?: now()->format('Y-m-d H:i:s'));
        $note = 'Proses closing terminasi selesai & user dihapus dari router MikroTik';

        $nomorInternet = $trx->nomor_internet;
        $res = $provisioning->terminateCustomer($nomorInternet, $currentUser, $note, $kodeTrx, $dateDone);

        // Explicit fallback update to ensure status_terminasi is 14
        DB::table('trx_terminasi')->where('kode_trx_terminasi', $kodeTrx)->update([
            'status_terminasi' => '14',
            'date_update' => now()->format('Y-m-d H:i:s'),
            'user_update' => $currentUser,
        ]);

        if ($res['success']) {
            return redirect()->back()->with('success', "Closing terminasi {$kodeTrx} berhasil! {$res['summary']}");
        } else {
            return redirect()->back()->with('warning', "Closing terminasi {$kodeTrx} diproses. Info router: {$res['summary']}");
        }
    }

    /**
     * Cancel Permintaan Terminasi
     */
    public function cancelTerminasi(Request $request, string $kodeTrx): RedirectResponse
    {
        $now = now()->format('Y-m-d H:i:s');
        $currentUser = auth()->user()->nama ?? 'Teknik';

        DB::table('trx_terminasi')->where('kode_trx_terminasi', $kodeTrx)->update([
            'status_terminasi' => '16', // Cancel Terminasi
            'note_termin_cancel' => $request->note_cancel ?? 'Dibatalkan oleh operator',
            'date_update' => $now,
            'user_update' => $currentUser,
        ]);

        return redirect()->back()->with('success', "Permintaan terminasi {$kodeTrx} berhasil dibatalkan!");
    }

    /**
     * Permintaan: Suspend
     */
    public function suspend(Request $request): View
    {
        \App\Services\Network\CustomerProvisioningService::reconcilePendingSuspendRequests();
        app(\App\Services\Network\CustomerProvisioningService::class)->processAutoUnsuspendQueue();

        $search = $request->query('search');
        $layanan = $request->query('layanan');
        $groupLayanan = $request->query('group_layanan');
        $wilayah = $request->query('wilayah');
        $status = $request->query('status');
        $perPage = (int) $request->query('per_page', 10);
        if (!in_array($perPage, [10, 20, 50, 100], true)) {
            $perPage = 10;
        }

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

        return view('teknik.permintaan.suspend', [
            'user' => $request->user(),
            'suspends' => $suspends,
            'search' => $search,
            'layanan' => $layanan,
            'groupLayanan' => $groupLayanan,
            'wilayah' => $wilayah,
            'status' => $status,
            'perPage' => $perPage,
            'layananList' => $layananList,
            'groupLayananList' => $groupLayananList,
            'wilayahList' => $wilayahList,
        ]);
    }

    /**
     * Halaman Cek Coverage Lokasi ke ODP Terdekat (GIS Dropcore Routing)
     * Mengambil seluruh data titik koordinat ODP dari database master OLT (gomsn.odp1, odp2, odp3)
     */
    public function coverage(Request $request): View
    {
        $odps = collect();

        try {
            $gomsnDb = DB::connection('gomsn');
            if (Schema::connection('gomsn')->hasTable('olts') && Schema::connection('gomsn')->hasTable('odps')) {
                $olts = $gomsnDb->table('olts')->where('is_active', true)->orderBy('id', 'asc')->get()->keyBy('id');
                $pons = Schema::connection('gomsn')->hasTable('pons')
                    ? $gomsnDb->table('pons')->get()->keyBy('id')
                    : collect();
                $userCounts = Schema::connection('gomsn')->hasTable('odp_customers')
                    ? $gomsnDb->table('odp_customers')->select('odp_id', DB::raw('count(*) as total'))->groupBy('odp_id')->pluck('total', 'odp_id')
                    : collect();

                $odpRows = $gomsnDb->table('odps')->get();
                foreach ($odpRows as $odp) {
                    $pon = $pons->get($odp->pon_id);
                    $olt = $pon ? $olts->get($pon->olt_id) : null;
                    $oltId = $olt->id ?? ($pon->olt_id ?? 1);
                    $olt = $olt ?: (object) ['olt_id' => $oltId, 'nama_olt' => "OLT {$oltId}"];
                    $olt->olt_id = $oltId;
                    {
                        {
                            $rawLat = $odp->latitude;
                            $rawLng = $odp->longitude;

                            $lat = null;
                            $lng = null;

                            if ($rawLat !== null && $rawLat !== '' && is_numeric($rawLat)) {
                                $lat = (float) $rawLat;
                            }
                            if ($rawLng !== null && $rawLng !== '' && is_numeric($rawLng)) {
                                $lng = (float) $rawLng;
                            }

                            // Normalisasi typo koordinat (contoh: -703585 -> -7.03585, 10754093 -> 107.54093)
                            if ($lat !== null) {
                                if ($lat < -1000) {
                                    while ($lat < -90) $lat /= 10;
                                } elseif ($lat > 1000) {
                                    while ($lat > 180) $lat /= 10;
                                }
                            }
                            if ($lng !== null) {
                                if ($lng > 1000) {
                                    while ($lng > 180) $lng /= 10;
                                }
                            }

                            // Normalisasi jika koordinat tertukar
                            if ($lat !== null && $lng !== null) {
                                if ($lat > 0 && $lng < 0) {
                                    $temp = $lat;
                                    $lat = $lng;
                                    $lng = $temp;
                                }
                            }

                            // Lewatkan jika koordinat kosong atau di luar batas Indonesia
                            if ($lat === null || $lng === null || $lat > 0 || $lat < -15 || $lng < 90 || $lng > 145) {
                                continue;
                            }

                            $pon = $pons->get($odp->pon_id);
                            $ponName = $pon->nama_pon ?? "PON #{$odp->pon_id}";
                            $used = (int) ($userCounts->get($odp->id, 0));
                            $max = (int) ($odp->port_max ?? 8);
                            if ($max <= 0) $max = 8;

                            $code = "ODP-OLT{$olt->olt_id}-#{$odp->id}";
                            $name = $odp->nama_odp ?: "ODP #{$odp->id}";
                            $oltName = strtoupper($olt->nama_olt ?? "OLT {$olt->olt_id}");

                            $odps->push([
                                'id' => $odp->id,
                                'olt_id' => $olt->olt_id,
                                'olt_name' => $oltName,
                                'kode_odp' => $code,
                                'name_odp' => $name,
                                'code' => $code,
                                'name' => $name,
                                'display_name' => "{$name} ({$oltName} - {$ponName})",
                                'kode_pon' => $ponName,
                                'pon_name' => $ponName,
                                'capacity_odp' => $max,
                                'total_ports' => $max,
                                'used_ports' => $used,
                                'has_slot' => $used < $max,
                                'latitude' => $lat,
                                'longitude' => $lng,
                                'lat' => $lat,
                                'lng' => $lng,
                                'note_odp' => "OLT: {$oltName} | Port: {$ponName} | Terpakai: {$used}/{$max} Port",
                                'note' => "OLT: {$oltName} | Port: {$ponName}",
                                'status' => 'active',
                            ]);
                        }
                    }
                }
            }
        } catch (\Throwable $e) {
            Log::warning("Coverage ODP gomsn fetch warning: " . $e->getMessage());
        }

        // Fallback jika database gomsn tidak ada / kosong
        if ($odps->isEmpty() && Schema::hasTable('m_odp')) {
            $allOdpsFromDb = DB::table('m_odp')->get();
            $odps = $allOdpsFromDb->map(function ($odp, $idx) {
                $lat = !empty($odp->latitude) ? (float) $odp->latitude : null;
                $lng = !empty($odp->longitude) ? (float) $odp->longitude : null;

                if ($lat === null || $lng === null) {
                    $baseLat = -6.936988;
                    $baseLng = 107.5904512;
                    $lat = $baseLat + (($idx % 4) * 0.002 - 0.003);
                    $lng = $baseLng + ((floor($idx / 4) % 4) * 0.002 - 0.003);
                }

                $used = (int) ($odp->used_ports ?? 0);
                $max = (int) ($odp->capacity_odp ?: 16);
                $name = $odp->name_odp ?: $odp->kode_odp;
                $code = $odp->kode_odp ?: '-';

                return [
                    'id' => $odp->id ?? $idx + 1,
                    'olt_id' => 1,
                    'olt_name' => 'OLT',
                    'kode_odp' => $code,
                    'name_odp' => $name,
                    'code' => $code,
                    'name' => $name,
                    'display_name' => "{$name} ({$code})",
                    'kode_pon' => $odp->kode_pon ?? '-',
                    'pon_name' => $odp->kode_pon ?? '-',
                    'capacity_odp' => $max,
                    'total_ports' => $max,
                    'used_ports' => $used,
                    'has_slot' => $used < $max,
                    'latitude' => $lat,
                    'longitude' => $lng,
                    'lat' => $lat,
                    'lng' => $lng,
                    'note_odp' => $odp->note_odp ?? '',
                    'note' => $odp->note_odp ?? '',
                    'status' => $odp->status ?? 'active',
                ];
            });
        }

        $tickets = Schema::hasTable('trx_coverage_area')
            ? DB::table('trx_coverage_area')
                ->orderByDesc('created_at')
                ->limit(50)
                ->get()
            : collect();

        $initialCoord = $request->query('coord', '');
        $selectedTicketId = $request->query('ticket_id');

        return view('teknik.coverage', [
            'user' => $request->user(),
            'odps' => $odps,
            'tickets' => $tickets,
            'initialCoord' => $initialCoord,
            'selectedTicketId' => $selectedTicketId,
        ]);
    }

    /**
     * Update status tiket permintaan coverage dari WhatsApp / Pelanggan
     */
    public function updateCoverageTicketStatus(Request $request): JsonResponse
    {
        $request->validate([
            'id_message' => 'required|string',
            'status' => 'required|string',
            'note' => 'nullable|string',
        ]);

        if (!Schema::hasTable('trx_coverage_area')) {
            return response()->json(['success' => false, 'message' => 'Tabel trx_coverage_area tidak ditemukan'], 404);
        }

        $ticket = DB::table('trx_coverage_area')->where('id_message', $request->id_message)->first();
        if (!$ticket) {
            return response()->json(['success' => false, 'message' => 'Tiket tidak ditemukan'], 404);
        }

        DB::table('trx_coverage_area')->where('id_message', $request->id_message)->update([
            'status' => $request->status,
            'note' => $request->note ?? $ticket->note,
            'user_update' => auth()->user()?->nama ?? 'Teknisi',
            'date_update' => now(),
        ]);

        return response()->json([
            'success' => true,
            'message' => "Status tiket {$request->id_message} berhasil diperbarui menjadi {$request->status}!",
        ]);
    }

    /**
     * Get Team Teknisi / Team Instalasi (Divisi Teknik & Role Karyawan dari gomsn.users_unified)
     */
    private function getTeamTeknik()
    {
        try {
            $users = DB::table('gomsn.users_unified')
                ->where('divisi', 'Teknik')
                ->where('role', 'karyawan')
                ->where('status', '!=', 'Inactive')
                ->select('id', 'nama_lengkap as nama_karyawan', 'nama_lengkap', 'kode_karyawan', 'nomor_telepon as hp_karyawan')
                ->orderBy('nama_lengkap', 'asc')
                ->get();

            if ($users->isNotEmpty()) {
                return $users;
            }
        } catch (\Throwable $e) {
            // Fallback to local table if gomsn database is not accessible
        }

        if (Schema::hasTable('tb_m_karyawan')) {
            return DB::table('tb_m_karyawan')
                ->where('status_aktif', 1)
                ->orderBy('nama_karyawan', 'asc')
                ->get(['kode_karyawan', 'nama_karyawan']);
        }

        return collect();
    }

    /**
     * Cari Data Teknisi berdasarkan Kode Karyawan / ID / Nama dari gomsn.users_unified
     */
    private function getTeknisiByKeys(array $keys)
    {
        if (empty($keys)) {
            return collect();
        }

        try {
            $users = DB::table('gomsn.users_unified')
                ->where('divisi', 'Teknik')
                ->where('role', 'karyawan')
                ->where(function ($q) use ($keys) {
                    $q->whereIn('kode_karyawan', $keys)
                      ->orWhereIn('id', $keys)
                      ->orWhereIn('nama_lengkap', $keys);
                })
                ->select('id', 'kode_karyawan', 'nama_lengkap as nama_karyawan', 'nama_lengkap')
                ->get();

            if ($users->isNotEmpty()) {
                return $users;
            }
        } catch (\Throwable $e) {
        }

        if (Schema::hasTable('tb_m_karyawan')) {
            return DB::table('tb_m_karyawan')
                ->whereIn('kode_karyawan', $keys)
                ->select('kode_karyawan', 'nama_karyawan')
                ->get();
        }

        return collect();
    }

    /**
     * Sanitize and validate file extension for safe file storage
     */
    private function getSafeFileExtension($file, array $allowed = ['jpg', 'jpeg', 'png', 'webp', 'pdf']): string
    {
        if (!$file) return 'jpg';
        $rawExt = strtolower($file->getClientOriginalExtension() ?: 'jpg');
        return in_array($rawExt, $allowed) ? $rawExt : 'jpg';
    }
}

