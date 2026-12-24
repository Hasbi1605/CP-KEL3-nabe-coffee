<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Nama pemesan per reservasi, alasan batal, tidak datang, dan nasib uang yang sudah masuk (5.2, 5.3). */
    public function up(): void
    {
        Schema::table('reservations', function (Blueprint $table) {
            $table->string('contact_name')->nullable();
            $table->string('contact_email')->nullable();
            $table->string('cancel_reason', 200)->nullable();
            $table->timestamp('no_show_at')->nullable();
        });

        Schema::table('payments', function (Blueprint $table) {
            $table->string('refund_status', 20)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('reservations', function (Blueprint $table) {
            $table->dropColumn(['contact_name', 'contact_email', 'cancel_reason', 'no_show_at']);
        });

        Schema::table('payments', function (Blueprint $table) {
            $table->dropColumn('refund_status');
        });
    }
};
