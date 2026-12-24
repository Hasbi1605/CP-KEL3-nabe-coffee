<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Menautkan log ke lamaran atau pengajuan (8.4, 8.5). */
    public function up(): void
    {
        Schema::table('notification_logs', function (Blueprint $table) {
            $table->nullableMorphs('subject');
        });
    }

    public function down(): void
    {
        Schema::table('notification_logs', function (Blueprint $table) {
            $table->dropMorphs('subject');
        });
    }
};
