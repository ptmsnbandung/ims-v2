<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('tb_wa_messages')) {
            Schema::create('tb_wa_messages', function (Blueprint $table) {
                $table->id();
                $table->string('wa_number', 30)->index();
                $table->string('contact_name', 150)->nullable();
                $table->string('direction', 15)->index(); // inbound, outbound
                $table->string('message_type', 30)->default('text');
                $table->text('body')->nullable();
                $table->string('media_url', 500)->nullable();
                $table->string('meta_message_id', 150)->nullable()->unique();
                $table->string('status', 30)->default('received'); // received, sent, delivered, read, failed
                $table->tinyInteger('is_read')->default(0)->index();
                $table->string('sent_by', 100)->nullable();
                $table->timestamp('message_at')->nullable()->index();
                $table->timestamps();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('tb_wa_messages');
    }
};
