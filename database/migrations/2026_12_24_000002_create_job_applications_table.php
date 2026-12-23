<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('job_applications', function (Blueprint $table): void {
            $table->id();
            $table->string('code', 20)->unique();
            $table->foreignId('job_opening_id')->constrained()->restrictOnDelete();
            $table->string('status', 20)->default('new');
            $table->string('name', 120);
            $table->string('whatsapp', 20);
            $table->string('email', 150);
            $table->string('cv');
            // Salinan pertanyaan beserta jawabannya, supaya tetap terbaca bila formulirnya diubah.
            $table->json('answers');
            $table->text('note')->nullable();
            $table->timestamps();

            $table->index(['job_opening_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('job_applications');
    }
};
