<?php

namespace App\Jobs;

use App\Models\Router;
use App\Services\Monitoring\RouterHealthCollector;
use App\Services\TenantContext;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class RecheckRouterHealth implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $uniqueFor = 60;

    public int $timeout = 35;

    public function __construct(public string $tenantId, public int $routerId) {}

    public function uniqueId(): string
    {
        return "{$this->tenantId}:{$this->routerId}";
    }

    public function handle(RouterHealthCollector $collector, TenantContext $tenancy): void
    {
        $tenancy->run($this->tenantId, function () use ($collector): void {
            $router = Router::query()->where('tenant_id', $this->tenantId)
                ->where('enable_monitoring', true)->find($this->routerId);

            if ($router) {
                $collector->collect($router, forceCoa: true);
            }
        });
    }
}
