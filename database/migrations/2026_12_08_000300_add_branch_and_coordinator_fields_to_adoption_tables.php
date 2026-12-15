<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('pet_listings', function (Blueprint $table): void {
            $table->foreignId('company_id')
                ->nullable()
                ->after('owner_role')
                ->constrained('companies')
                ->nullOnDelete();
            $table->foreignId('branch_id')
                ->nullable()
                ->after('company_id')
                ->constrained('branches')
                ->nullOnDelete();

            $table->index(['branch_id', 'status']);
        });

        Schema::table('adoption_inquiries', function (Blueprint $table): void {
            $table->foreignId('company_id')
                ->nullable()
                ->after('pet_listing_id')
                ->constrained('companies')
                ->nullOnDelete();
            $table->foreignId('branch_id')
                ->nullable()
                ->after('company_id')
                ->constrained('branches')
                ->nullOnDelete();
            $table->foreignId('assigned_coordinator_id')
                ->nullable()
                ->after('applicant_user_id')
                ->constrained('users')
                ->nullOnDelete();

            $table->string('recommended_outcome', 24)->nullable()->after('status');
            $table->text('recommendation_note')->nullable()->after('recommended_outcome');
            $table->foreignId('recommended_by_id')
                ->nullable()
                ->after('recommendation_note')
                ->constrained('users')
                ->nullOnDelete();
            $table->timestamp('recommended_at')->nullable()->after('recommended_by_id');

            $table->foreignId('decided_by_id')
                ->nullable()
                ->after('recommended_at')
                ->constrained('users')
                ->nullOnDelete();
            $table->timestamp('decided_at')->nullable()->after('decided_by_id');
            $table->text('decision_note')->nullable()->after('decided_at');

            $table->timestamp('owner_withdrawal_requested_at')->nullable()->after('decision_note');
            $table->text('owner_withdrawal_note')->nullable()->after('owner_withdrawal_requested_at');

            $table->index(['branch_id', 'status']);
            $table->index(['assigned_coordinator_id', 'status']);
        });

        Schema::table('adoption_inquiry_messages', function (Blueprint $table): void {
            $table->string('channel', 20)->default('legacy')->after('sender_user_id');
            $table->string('sender_role', 24)->default('system')->after('channel');
            $table->foreignId('relayed_from_message_id')
                ->nullable()
                ->after('sender_role')
                ->constrained('adoption_inquiry_messages')
                ->nullOnDelete();

            $table->index(['adoption_inquiry_id', 'channel', 'created_at'], 'aim_inquiry_channel_created_idx');
        });
    }

    public function down(): void
    {
        Schema::table('adoption_inquiry_messages', function (Blueprint $table): void {
            $table->dropIndex('aim_inquiry_channel_created_idx');
            $table->dropConstrainedForeignId('relayed_from_message_id');
            $table->dropColumn(['channel', 'sender_role']);
        });

        Schema::table('adoption_inquiries', function (Blueprint $table): void {
            $table->dropIndex(['assigned_coordinator_id', 'status']);
            $table->dropIndex(['branch_id', 'status']);
            $table->dropConstrainedForeignId('decided_by_id');
            $table->dropConstrainedForeignId('recommended_by_id');
            $table->dropConstrainedForeignId('assigned_coordinator_id');
            $table->dropConstrainedForeignId('branch_id');
            $table->dropConstrainedForeignId('company_id');
            $table->dropColumn([
                'recommended_outcome',
                'recommendation_note',
                'recommended_at',
                'decided_at',
                'decision_note',
                'owner_withdrawal_requested_at',
                'owner_withdrawal_note',
            ]);
        });

        Schema::table('pet_listings', function (Blueprint $table): void {
            $table->dropIndex(['branch_id', 'status']);
            $table->dropConstrainedForeignId('branch_id');
            $table->dropConstrainedForeignId('company_id');
        });
    }
};
