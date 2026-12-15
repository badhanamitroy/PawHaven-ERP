<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('company_settings', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('company_id')
                ->constrained('companies')
                ->restrictOnDelete();
            $table->string('key', 120);
            $table->text('value')->nullable();
            $table->string('group', 50)->default('general')->index();
            $table->timestamps();

            $table->unique(['company_id', 'key'], 'company_settings_company_key_unique');
            $table->index(['company_id', 'group'], 'company_settings_company_group_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('company_settings');
    }
};
