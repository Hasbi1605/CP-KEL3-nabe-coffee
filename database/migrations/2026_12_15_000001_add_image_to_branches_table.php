<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('branches', function (Blueprint $table) {
            // Path foto tampak luar cabang, mis. images/branches/kusumanegara.jpg
            // (aset repo) atau unggahan di storage pada masa depan.
            $table->string('image')->nullable()->after('maps_url');
        });
    }

    public function down(): void
    {
        Schema::table('branches', function (Blueprint $table) {
            $table->dropColumn('image');
        });
    }
};
