<?php

namespace App\Http\Controllers\CustomerPortal;

use App\Http\Controllers\Controller;
use App\Http\Requests\CustomerPortal\ChangeSubscriptionPasswordRequest;
use App\Models\Subscription;
use App\Services\CustomerPortalSubscriptionPasswords;
use App\Services\Monitoring\RrdToolService;
use App\Support\CustomerPortalSettings;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Throwable;

class SubscriptionController extends Controller
{
    public function __construct(private CustomerPortalSubscriptionPasswords $passwords) {}

    public function index(Request $request): View
    {
        $customer = $request->user('customer');
        $subscriptions = $customer
            ->subscriptions()
            ->with(['plan', 'router'])
            ->latest()
            ->get();

        return view('customer.subscriptions.index', [
            'subscriptions' => $subscriptions,
            'passwordSubscriptionIds' => $this->passwords->eligibleSubscriptions($customer)->modelKeys(),
            'showBilling' => CustomerPortalSettings::showsBilling($request->user('customer')->tenant_id),
        ]);
    }

    public function show(Request $request, int $subscription): View
    {
        $subscription = $this->ownedSubscription($request, $subscription);
        $showBilling = CustomerPortalSettings::showsBilling($request->user('customer')->tenant_id);
        $subscription->load(['plan', 'accessPoint']);

        if ($showBilling) {
            $subscription->load(['invoices' => fn ($query) => $query->latest('issue_date')->limit(5)]);
        }

        $canResetPppoePassword = $this->passwords->eligibleSubscriptions($request->user('customer'), $subscription->id)->isNotEmpty();

        return view('customer.subscriptions.show', compact('subscription', 'showBilling', 'canResetPppoePassword'));
    }

    public function showPppoePasswordForm(Request $request, int $subscription): RedirectResponse
    {
        $subscription = $this->ownedSubscription($request, $subscription);

        return redirect(route('customer.subscriptions.show', $subscription).'#connection-password');
    }

    public function resetPppoePassword(ChangeSubscriptionPasswordRequest $request, int $subscription): RedirectResponse
    {
        $ownedSubscription = $this->ownedSubscription($request, $subscription);

        try {
            $ownedSubscription->getConnection()->transaction(function () use ($request, $subscription): void {
                $subscription = $this->ownedSubscription($request, $subscription, lock: true);

                abort_unless($this->passwords->eligibleSubscriptions($request->user('customer'), $subscription->id)->isNotEmpty(), 403, 'PPPoE password reset is unavailable for this subscription.');

                $subscription->update(['pppoe_password' => $request->validated('password')]);

                activity('subscription')
                    ->performedOn($subscription)
                    ->causedBy($request->user('customer'))
                    ->event('pppoe_password_reset')
                    ->tap(function ($activity) use ($subscription): void {
                        $activity->tenant_id = $subscription->tenant_id;
                    })
                    ->log('Customer reset the PPPoE password');
            });
        } catch (HttpExceptionInterface $exception) {
            throw $exception;
        } catch (Throwable) {
            report(new \RuntimeException('Customer PPPoE password reset failed for subscription '.$subscription));
            abort(503, 'The PPPoE password could not be reset. Please try again later.');
        }

        return redirect(route('customer.subscriptions.show', $ownedSubscription).'#connection-password', 303)
            ->with('connection_password_changed', true);
    }

    public function bandwidthHistory(Request $request, int $subscription, RrdToolService $rrdTool): JsonResponse
    {
        $subscription = $this->ownedSubscription($request, $subscription);
        $range = in_array($request->query('range'), ['1h', '6h', '24h', '7d', '30d'], true)
            ? (string) $request->query('range')
            : '24h';

        try {
            $result = $rrdTool->subscriptionBandwidthChartData($subscription, $range);
        } catch (Throwable) {
            $result = ['chartData' => [], 'hasData' => false];
        }

        return response()->json([...$result, 'range' => $range]);
    }

    private function ownedSubscription(Request $request, int $subscription, bool $lock = false): Subscription
    {
        return $request->user('customer')
            ->subscriptions()
            ->where('subscriptions.tenant_id', $request->user('customer')->tenant_id)
            ->whereKey($subscription)
            ->when($lock, fn ($query) => $query->lockForUpdate())
            ->firstOrFail();
    }
}
