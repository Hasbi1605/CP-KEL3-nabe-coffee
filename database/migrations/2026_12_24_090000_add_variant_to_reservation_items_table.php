<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Ukuran atau pilihan yang dipesan, mis. "Ice Large". Kosong untuk menu dengan satu harga.
     */
    public function up(): void
    {
        Schema::table('reservation_items', function (Blueprint $table) {
            $table->string('variant', 100)->default('')->after('menu_id');
        });

        // Indeks baru dibuat lebih dulu karena foreign key reservation_id di MySQL menumpang indeks lama.
        Schema::table('reservation_items', function (Blueprint $table) {
            $table->unique(['reservation_id', 'menu_id', 'variant']);
        });
        Schema::table('reservation_items', function (Blueprint $table) {
            $table->dropUnique(['reservation_id', 'menu_id']);
        });
    }

    public function down(): void
    {
        // Tidak unik: satu reservasi bisa sudah berisi dua ukuran dari menu yang sama.
        Schema::table('reservation_items', function (Blueprint $table) {
            $table->index(['reservation_id', 'menu_id']);
        });
        Schema::table('reservation_items', function (Blueprint $table) {
            $table->dropUnique(['reservation_id', 'menu_id', 'variant']);
        });
        Schema::table('reservation_items', function (Blueprint $table) {
            $table->dropColumn('variant');
        });
    }
};
