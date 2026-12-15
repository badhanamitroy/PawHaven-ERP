<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('adoption_case_assignments', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('adoption_inquiry_id')
                ->constrained('adoption_inquiries')
                ->restrictOnDelete();
            $table->foreignId('previous_coordinator_id')
                ->nullable()
                ->constrained('users')
                ->nullOnDelete();
            $table->foreignId('new_coordinator_id')
                ->nullable()
                ->constrained('users')
                ->nullOnDelete();
            $table->foreignId('assigned_by_user_id')
                ->nullable()
                ->constrained('users')
                ->nullOnDelete();
            $table->text('reason')->nullable();
            $table->timestamps();

            $table->index(['adoption_inquiry_id', 'created_at']);
        });

        Schema::create('adoption_case_notes', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('adoption_inquiry_id')
                ->constrained('adoption_inquiries')
                ->restrictOnDelete();
            $table->foreignId('author_user_id')
                ->constrained('users')
                ->restrictOnDelete();
            $table->text('body');
            $table->timestamps();

            $table->index(['adoption_inquiry_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('adoption_case_notes');
        Schema::dropIfExists('adoption_case_assignments');
    }
};
