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
            $table->index(['branch_id', 'reservation_date', 'status'], 'reservations_branch_date_status_idx');
            $table->index(['capacity_slot_id', 'status'], 'reservations_slot_status_idx');
            $table->index(['status', 'created_at'], 'reservations_status_created_idx');
        });

        Schema::table('menus', function (Blueprint $table) {
            $table->index(['branch_id', 'is_available', 'category'], 'menus_branch_available_category_idx');
        });
    }

    public function down(): void
    {
        Schema::table('menus', function (Blueprint $table) {
            $table->dropIndex('menus_branch_available_category_idx');
        });

        Schema::table('reservations', function (Blueprint $table) {
            $table->dropIndex('reservations_status_created_idx');
            $table->dropIndex('reservations_slot_status_idx');
            $table->dropIndex('reservations_branch_date_status_idx');
        });

        Schema::table('promotions', function (Blueprint $table) {
            $table->dropIndex('promotions_active_window_idx');
        });

        Schema::table('customers', function (Blueprint $table) {
            $table->dropIndex('customers_phone_idx');
        });
    }
};
