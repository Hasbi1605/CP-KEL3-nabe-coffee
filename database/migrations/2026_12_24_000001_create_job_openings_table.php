<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('job_openings', function (Blueprint $table): void {
            $table->id();
            // Kosong berarti lowongan untuk semua cabang; hanya Owner yang mengelolanya.
            $table->foreignId('branch_id')->nullable()->constrained()->nullOnDelete();
            $table->string('title', 100);
            $table->string('slug', 160)->unique();
            $table->string('type', 30);
            $table->string('summary', 200);
            $table->text('description');
            $table->date('closes_at')->nullable();
            $table->string('status', 20)->default('draft')->index();
            $table->json('questions');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('job_openings');
    }
};
