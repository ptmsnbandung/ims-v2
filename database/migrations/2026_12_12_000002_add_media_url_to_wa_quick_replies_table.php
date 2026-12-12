<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('tb_wa_quick_replies') && !Schema::hasColumn('tb_wa_quick_replies', 'media_url')) {
            Schema::table('tb_wa_quick_replies', function (Blueprint $table) {
                $table->string('media_url', 500)->nullable()->after('message');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('tb_wa_quick_replies') && Schema::hasColumn('tb_wa_quick_replies', 'media_url')) {
            Schema::table('tb_wa_quick_replies', function (Blueprint $table) {
                $table->dropColumn('media_url');
            });
        }
    }
};
