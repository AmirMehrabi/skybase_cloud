<?php

namespace App\Http\Controllers;

use App\Http\Requests\Subscription\DnsQueriesRequest;
use App\Models\ActivityLog;
use App\Models\Subscription;
use App\Services\IpdrClient;
use Carbon\CarbonImmutable;
use Illuminate\Http\Client\RequestException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Throwable;

class SubscriptionDnsQueriesController extends Controller
{
    public function __invoke(DnsQueriesRequest $request, Subscription $subscription, IpdrClient $client): JsonResponse|RedirectResponse
    {
        abort_unless($client->dnsQueriesEnabledFor((string) tenant_id()), 404);
        abort_unless((string) $subscription->tenant_id === (string) tenant_id(), 403);

        if (! $request->expectsJson()) {
            return redirect()->route('subscriptions.show', ['subscription' => $subscription, 'tab' => 'dns-queries']);
        }

        $filters = $request->validated();
        $now = CarbonImmutable::now('UTC');
        $to = isset($filters['to']) ? CarbonImmutable::parse($filters['to'])->utc() : $now;
        $from = isset($filters['from']) ? CarbonImmutable::parse($filters['from'])->utc()->max($now->subDays(7)) : $to->subDay();
        if ($from >= $to) {
            return $this->respond(['message' => 'Choose a time range within the last seven days.'], 422);
        }
        $filters = ['from' => $from->toISOString(), 'to' => $to->toISOString(), 'page' => $filters['page'] ?? 1];
        ActivityLog::create([
            'tenant_id' => $subscription->tenant_id,
            'user_id' => $request->user()->id,
            'action' => 'subscription.dns_queries_viewed',
            'model_type' => Subscription::class,
            'model_id' => $subscription->id,
            'new_values' => $filters,
            'ip_address' => $request->ip(),
            'user_agent' => $request->userAgent(),
        ]);

        try {
            return $this->respond($client->dnsQueries((string) $subscription->tenant_id, ['subscription_id' => (string) $subscription->id] + $filters));
        } catch (Throwable $exception) {
            if ($exception instanceof RequestException && $exception->response->status() === 422) {
                return $this->respond(['message' => 'Choose a time range within the last seven days.'], 422);
            }
            report($exception);

            return $this->respond(['message' => 'DNS query history is temporarily unavailable.'], 503);
        }
    }

    private function respond(array $data, int $status = 200): JsonResponse
    {
        return response()->json($data, $status)->header('Cache-Control', 'private, no-store');
    }
}
