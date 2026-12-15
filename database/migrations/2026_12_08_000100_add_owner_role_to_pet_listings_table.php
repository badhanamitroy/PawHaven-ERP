<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('pet_listings', function (Blueprint $table): void {
            $table->string('owner_role', 20)->default('seller')->after('seller_id');
            $table->index('owner_role');
            $table->index(['owner_role', 'status']);
        });
    }

    public function down(): void
    {
        Schema::table('pet_listings', function (Blueprint $table): void {
            $table->dropIndex(['owner_role', 'status']);
            $table->dropIndex(['owner_role']);
            $table->dropColumn('owner_role');
        });
    }
};
