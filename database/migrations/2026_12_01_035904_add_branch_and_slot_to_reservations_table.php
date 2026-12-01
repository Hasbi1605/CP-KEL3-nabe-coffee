<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('reservations', function (Blueprint $table) {
            $table->foreignId('branch_id')->after('customer_id')->constrained()->cascadeOnDelete();
            $table->foreignId('capacity_slot_id')->after('branch_id')->constrained()->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('reservations', function (Blueprint $table) {
            $table->dropConstrainedForeignId('capacity_slot_id');
            $table->dropConstrainedForeignId('branch_id');
        });
    }
};
