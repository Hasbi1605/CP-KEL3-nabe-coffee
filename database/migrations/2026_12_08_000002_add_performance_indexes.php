<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('customers', function (Blueprint $table) {
            $table->index('phone', 'customers_phone_idx');
        });

        Schema::table('promotions', function (Blueprint $table) {
            $table->index(['starts_at', 'ends_at'], 'promotions_active_window_idx');
        });

        Schema::table('reservations', function (Blueprint $table) {
            if (Schema::hasIndex('reservations', 'reservations_branch_id_rollback_idx')) {
                $table->dropIndex('reservations_branch_id_rollback_idx');
            }
            if (Schema::hasIndex('reservations', 'reservations_slot_id_rollback_idx')) {
                $table->dropIndex('reservations_slot_id_rollback_idx');
            }

            $table->index(['branch_id', 'reservation_date', 'status'], 'reservations_branch_date_status_idx');
            $table->index(['capacity_slot_id', 'status'], 'reservations_slot_status_idx');
            $table->index(['status', 'created_at'], 'reservations_status_created_idx');
        });

        Schema::table('menus', function (Blueprint $table) {
            // Hilangkan indeks sementara dari down() bila rollback parsial
            // pernah dijalankan agar up() dapat diulang tanpa bentrok nama.
            if (Schema::hasIndex('menus', 'menus_branch_id_rollback_idx')) {
                $table->dropIndex('menus_branch_id_rollback_idx');
            }

            $table->index(['branch_id', 'is_available', 'category'], 'menus_branch_available_category_idx');
        });
    }

    public function down(): void
    {
        // MySQL menolak menghapus indeks yang masih menopang foreign key
        // menus.branch_id (error 1553). Buat indeks pengganti satu kolom
        // terlebih dahulu agar FK tetap tertopang, baru hapus indeks
        // komposit; rollback keseluruhan akan menghapus tabel sesudahnya.
        Schema::table('menus', function (Blueprint $table) {
            $table->index('branch_id', 'menus_branch_id_rollback_idx');
        });

        Schema::table('menus', function (Blueprint $table) {
            $table->dropIndex('menus_branch_available_category_idx');
            $table->dropIndex('menus_branch_id_rollback_idx');
        });

        Schema::table('reservations', function (Blueprint $table) {
            // Indeks pengganti agar FK branch_id/capacity_slot_id tetap
            // tertopang saat indeks komposit dihapus (MySQL error 1553).
            $table->index('branch_id', 'reservations_branch_id_rollback_idx');
            $table->index('capacity_slot_id', 'reservations_slot_id_rollback_idx');
        });

        Schema::table('reservations', function (Blueprint $table) {
            $table->dropIndex('reservations_status_created_idx');
            $table->dropIndex('reservations_slot_status_idx');
            $table->dropIndex('reservations_branch_date_status_idx');
            $table->dropIndex('reservations_branch_id_rollback_idx');
            $table->dropIndex('reservations_slot_id_rollback_idx');
        });

        Schema::table('promotions', function (Blueprint $table) {
            $table->dropIndex('promotions_active_window_idx');
        });

        Schema::table('customers', function (Blueprint $table) {
            $table->dropIndex('customers_phone_idx');
        });
    }
};
