<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('in_app_notifications', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('recipient_user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('company_id')->nullable()->constrained('companies')->nullOnDelete();
            $table->foreignId('branch_id')->nullable()->constrained('branches')->nullOnDelete();
            $table->string('category', 40);
            $table->string('type', 80);
            $table->string('severity', 16)->default('info');
            $table->string('title', 160);
            $table->string('body', 400);
            $table->string('action_url', 500)->nullable();
            $table->json('meta')->nullable();
            $table->string('dedupe_key', 120)->nullable();
            $table->timestamp('read_at')->nullable();
            $table->timestamps();

            $table->index(['recipient_user_id', 'read_at', 'created_at'], 'ian_recipient_read_created_idx');
            $table->index(['recipient_user_id', 'category', 'created_at'], 'ian_recipient_cat_created_idx');
            $table->unique(['recipient_user_id', 'dedupe_key'], 'ian_recipient_dedupe_uq');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('in_app_notifications');
    }
};
