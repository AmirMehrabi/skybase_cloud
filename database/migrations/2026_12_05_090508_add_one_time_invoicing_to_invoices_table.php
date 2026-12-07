<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('invoices', function (Blueprint $table): void {
            $table->date('billing_period_start')->nullable()->change();
            $table->date('billing_period_end')->nullable()->change();
            $table->string('type')->default('subscription');
            $table->foreignId('reference_subscription_id')->nullable()->constrained('subscriptions')->nullOnDelete();
            $table->uuid('submission_key')->nullable();
            $table->unique(['tenant_id', 'submission_key']);
        });
    }

    public function down(): void
    {
        if (DB::table('invoices')->where('type', 'one_time')->exists()) {
            throw new RuntimeException('The one-time invoice migration cannot be rolled back while one-time invoices exist.');
        }

        Schema::table('invoices', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('reference_subscription_id');
            $table->dropUnique(['tenant_id', 'submission_key']);
            $table->dropColumn(['type', 'submission_key']);
            $table->date('billing_period_start')->nullable(false)->change();
            $table->date('billing_period_end')->nullable(false)->change();
        });
    }
};
