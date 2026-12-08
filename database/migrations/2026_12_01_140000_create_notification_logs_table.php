<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * Fondasi minimal untuk tugas 7.3. Tabel ini sebenarnya milik tugas 7.1
     * (PIC Integrasi), tetapi 7.1 belum masuk main saat 7.3 dikerjakan, jadi
     * tabel dibuat di sini agar setiap pengiriman WhatsApp tercatat dengan
     * retry dan log (PRD BR-8). Kolom mengikuti kebutuhan issue #39:
     * tujuan, channel, status, retry, dan error terakhir.
     */
    public function up(): void
    {
        Schema::create('notification_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('reservation_id')->nullable()->constrained()->nullOnDelete();
            $table->string('kind'); // jenis pengiriman: eticket / reminder
            $table->string('recipient'); // nomor tujuan, sudah dinormalisasi (62xxx)
            $table->string('channel')->default('whatsapp');
            $table->string('status')->default('queued'); // NotificationStatus
            $table->unsignedInteger('attempts')->default(0); // jumlah percobaan kirim
            $table->text('last_error')->nullable(); // error terakhir dari gateway
            $table->text('message')->nullable(); // isi pesan yang dikirim
            $table->text('payload')->nullable(); // respons gateway (JSON)
            $table->text('fallback_url')->nullable(); // tautan wa.me bila gateway gagal/mati
            $table->timestamp('sent_at')->nullable();
            $table->timestamps();

            $table->index(['reservation_id', 'kind']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('notification_logs');
    }
};
