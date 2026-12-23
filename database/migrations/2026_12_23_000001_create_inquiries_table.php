<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Pengajuan Partnership dan Proposal dari website (8.5).
     */
    public function up(): void
    {
        Schema::create('inquiries', function (Blueprint $table) {
            $table->id();
            $table->string('code', 20)->unique();
            $table->string('type', 20);                       // partnership | proposal
            $table->string('status', 20)->default('new');
            $table->string('name', 120);
            $table->string('organization', 150);
            $table->string('whatsapp', 20);
            $table->string('email', 150);
            $table->string('category', 60);
            $table->text('message');
            // Khusus proposal acara.
            $table->string('event_name', 150)->nullable();
            $table->date('event_date')->nullable();
            $table->unsignedSmallInteger('guests')->nullable();
            $table->json('facilities')->nullable();
            $table->foreignId('branch_id')->nullable()->constrained()->nullOnDelete();
            $table->string('attachment')->nullable();         // path di disk privat
            $table->text('note')->nullable();                 // catatan internal admin
            $table->timestamps();

            $table->index(['type', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('inquiries');
    }
};
