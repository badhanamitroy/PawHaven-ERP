<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('adoption_inquiries', function (Blueprint $table): void {
            $table->id();
            $table->string('inquiry_number', 32)->unique();
            $table->foreignId('pet_listing_id')
                ->constrained('pet_listings')
                ->restrictOnDelete();
            $table->foreignId('applicant_user_id')
                ->constrained('users')
                ->restrictOnDelete();
            $table->string('status', 24)->default('pending');
            $table->string('applicant_phone', 30)->nullable();
            $table->string('applicant_city', 100)->nullable();
            $table->string('applicant_address', 500)->nullable();
            $table->timestamp('last_message_at')->nullable();
            $table->timestamps();

            $table->index(['pet_listing_id', 'status']);
            $table->index(['applicant_user_id', 'status']);
            $table->index(['status', 'last_message_at']);
        });

        Schema::create('adoption_inquiry_messages', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('adoption_inquiry_id')
                ->constrained('adoption_inquiries')
                ->restrictOnDelete();
            $table->foreignId('sender_user_id')
                ->constrained('users')
                ->restrictOnDelete();
            $table->text('body');
            $table->timestamps();

            $table->index(['adoption_inquiry_id', 'created_at']);
            $table->index(['sender_user_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('adoption_inquiry_messages');
        Schema::dropIfExists('adoption_inquiries');
    }
};
