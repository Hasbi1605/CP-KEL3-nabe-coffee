<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('promotions', function (Blueprint $table) {
            $table->string('kind', 20)->default('info')->after('title'); // info | bundle | discount
            $table->unsignedInteger('price')->nullable();                // harga satu paket
            $table->string('discount_type', 10)->nullable();             // percent | amount
            $table->unsignedInteger('discount_value')->nullable();
            $table->string('applies_to', 20)->nullable();                // all | kategori menu | menus
            // Isi paket atau menu yang didiskon. Memakai nama karena tiap cabang punya baris menu sendiri.
            $table->json('items')->nullable();
        });

        Schema::table('reservation_items', function (Blueprint $table) {
            $table->unsignedInteger('discount')->default(0)->after('unit_price');
            $table->foreignId('promotion_id')->nullable()->constrained()->nullOnDelete();
            $table->string('promotion_title')->nullable();
            $table->unsignedInteger('bundle_quantity')->nullable(); // terisi kalau baris ini bagian dari paket
        });

        // Menu yang sama kini bisa dipesan satuan sekaligus di dalam paket.
        Schema::table('reservation_items', function (Blueprint $table) {
            $table->index(['reservation_id', 'menu_id'], 'reservation_items_order_index');
        });
        Schema::table('reservation_items', function (Blueprint $table) {
            $table->dropUnique(['reservation_id', 'menu_id', 'variant']);
        });
    }

    public function down(): void
    {
        // Nama indeks lama dikembalikan tanpa syarat unik, karena baris paket bisa mengulang menu yang sama.
        Schema::table('reservation_items', function (Blueprint $table) {
            $table->index(['reservation_id', 'menu_id', 'variant'], 'reservation_items_reservation_id_menu_id_variant_unique');
        });
        Schema::table('reservation_items', function (Blueprint $table) {
            $table->dropIndex('reservation_items_order_index');
        });
        Schema::table('reservation_items', function (Blueprint $table) {
            $table->dropConstrainedForeignId('promotion_id');
            $table->dropColumn(['discount', 'promotion_title', 'bundle_quantity']);
        });
        Schema::table('promotions', function (Blueprint $table) {
            $table->dropColumn(['kind', 'price', 'discount_type', 'discount_value', 'applies_to', 'items']);
        });
    }
};
