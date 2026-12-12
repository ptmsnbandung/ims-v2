<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('tb_wa_quick_replies')) {
            Schema::create('tb_wa_quick_replies', function (Blueprint $table) {
                $table->id();
                $table->string('shortcut', 50)->unique();
                $table->string('title', 120);
                $table->text('message');
                $table->timestamps();
            });

            DB::table('tb_wa_quick_replies')->insert([
                [
                    'shortcut'   => 'halo',
                    'title'      => 'Salam Pembuka',
                    'message'    => "Halo *{nama}*, selamat datang di layanan pelanggan *PT Media Solusi Network*. Ada yang bisa kami bantu hari ini?",
                    'created_at' => now(),
                    'updated_at' => now(),
                ],
                [
                    'shortcut'   => 'rek',
                    'title'      => 'Info Rekening Pembayaran',
                    'message'    => "Halo *{nama}*, untuk pembayaran tagihan internet dapat ditransfer ke rekening resmi *BCA PT Media Solusi Network*. Setelah transfer, mohon kirimkan foto bukti transfernya di chat ini ya.",
                    'created_at' => now(),
                    'updated_at' => now(),
                ],
                [
                    'shortcut'   => 'lunas',
                    'title'      => 'Konfirmasi Pembayaran Diterima',
                    'message'    => "Terima kasih *{nama}*, bukti pembayaran Anda sudah kami terima dan sedang kami verifikasi di sistem.",
                    'created_at' => now(),
                    'updated_at' => now(),
                ],
                [
                    'shortcut'   => 'teknis',
                    'title'      => 'Eskalasi Tim Teknis',
                    'message'    => "Baik *{nama}*, kendala jaringan Anda sedang kami teruskan ke tim NOC / Teknis untuk segera dilakukan pengecekan. Mohon ditunggu ya.",
                    'created_at' => now(),
                    'updated_at' => now(),
                ],
            ]);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('tb_wa_quick_replies');
    }
};
