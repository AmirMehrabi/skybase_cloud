<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('router_monitoring_states', function (Blueprint $table): void {
            $table->json('checks')->nullable();
        });

        Schema::table('notification_incidents', function (Blueprint $table): void {
            $table->string('kind', 24)->default('reachability');
            $table->string('reason')->nullable();
            $table->index(['tenant_id', 'router_id', 'kind', 'status'], 'notification_incident_router_check_index');
        });
    }

    public function down(): void
    {
        Schema::table('notification_incidents', function (Blueprint $table): void {
            $table->dropIndex('notification_incident_router_check_index');
            $table->dropColumn(['kind', 'reason']);
        });

        Schema::table('router_monitoring_states', function (Blueprint $table): void {
            $table->dropColumn('checks');
        });
    }
};
