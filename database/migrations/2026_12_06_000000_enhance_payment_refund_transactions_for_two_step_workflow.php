<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('payment_refund_transactions', function (Blueprint $table): void {
            $table->string('refund_method', 32)->nullable()->after('currency');
            $table->string('external_reference', 120)->nullable()->after('refund_method');
            $table->foreignId('completed_by_user_id')->nullable()->after('approval_note')->constrained('users')->restrictOnDelete();
            $table->text('completion_note')->nullable()->after('completed_by_user_id');
            $table->foreignId('rejected_by_user_id')->nullable()->after('refunded_at')->constrained('users')->restrictOnDelete();
            $table->timestamp('rejected_at')->nullable()->after('rejected_by_user_id');
            $table->text('rejection_note')->nullable()->after('rejected_at');
            $table->index(['status', 'created_at'], 'payment_refunds_status_created_index');
        });
    }

    public function down(): void
    {
        Schema::table('payment_refund_transactions', function (Blueprint $table): void {
            $table->dropIndex('payment_refunds_status_created_index');
            $table->dropConstrainedForeignId('rejected_by_user_id');
            $table->dropConstrainedForeignId('completed_by_user_id');
            $table->dropColumn([
                'refund_method',
                'external_reference',
                'completion_note',
                'rejected_at',
                'rejection_note',
            ]);
        });
    }
};
