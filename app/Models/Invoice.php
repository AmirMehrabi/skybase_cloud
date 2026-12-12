<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use App\Models\Concerns\BelongsToUserGroup;
use App\Models\Concerns\LogsTenantActivity;
use App\Models\Scopes\TenantScope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

class Invoice extends Model
{
    use BelongsToTenant;
    use BelongsToUserGroup;
    use HasFactory, LogsTenantActivity, SoftDeletes;

    private const OUTSTANDING_STATUSES = ['issued', 'partially_paid', 'overdue'];

    protected $fillable = [
        'tenant_id',
        'customer_id',
        'subscription_id',
        'reference_subscription_id',
        'submission_key',
        'type',
        'invoice_number',
        'billing_period_start',
        'billing_period_end',
        'issue_date',
        'due_date',
        'grace_ends_at',
        'subtotal',
        'discount_total',
        'tax_total',
        'total',
        'paid_amount',
        'balance_due',
        'status',
        'notes',
        'sent_at',
        'sent_by',
        'reminder_requested_at',
    ];

    protected function casts(): array
    {
        return [
            'billing_period_start' => 'date',
            'billing_period_end' => 'date',
            'issue_date' => 'date',
            'sent_at' => 'datetime',
            'reminder_requested_at' => 'datetime',
            'due_date' => 'date',
            'grace_ends_at' => 'date',
            'subtotal' => 'decimal:2',
            'discount_total' => 'decimal:2',
            'tax_total' => 'decimal:2',
            'total' => 'decimal:2',
            'paid_amount' => 'decimal:2',
            'balance_due' => 'decimal:2',
        ];
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function subscription(): BelongsTo
    {
        return $this->belongsTo(Subscription::class);
    }

    public function sentBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'sent_by')->where('users.tenant_id', tenant_id());
    }

    public function referenceSubscription(): BelongsTo
    {
        return $this->belongsTo(Subscription::class, 'reference_subscription_id');
    }

    public function isOneTime(): bool
    {
        return $this->type === 'one_time';
    }

    public function billingDescription(): string
    {
        if ($this->isOneTime()) {
            return 'One-time';
        }

        return $this->billing_period_start?->format('M j, Y').' - '.$this->billing_period_end?->format('M j, Y');
    }

    public function items(): HasMany
    {
        return $this->hasMany(InvoiceItem::class);
    }

    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class);
    }

    public function scopeOutstanding(Builder $query): Builder
    {
        return $query->whereIn('status', self::OUTSTANDING_STATUSES)
            ->where('balance_due', '>', 0);
    }

    public function isOutstanding(): bool
    {
        return in_array($this->status, self::OUTSTANDING_STATUSES, true) && (float) $this->balance_due > 0;
    }

    public function scopePastPaymentDeadline(Builder $query, string $date): Builder
    {
        return $query->where(function (Builder $query) use ($date): void {
            $query->whereDate('grace_ends_at', '<', $date)
                ->orWhere(fn (Builder $query) => $query->whereNull('grace_ends_at')->whereDate('due_date', '<', $date));
        });
    }

    public function scopeOverdue(Builder $query): Builder
    {
        return $query->outstanding()->whereDate('due_date', '<', self::billingToday()->toDateString());
    }

    public static function billingToday(): Carbon
    {
        return today(tenant()?->timezone ?: config('app.timezone'));
    }

    public function recalculateTotals(): void
    {
        $subtotal = (float) $this->items()->sum('subtotal');
        $taxTotal = (float) $this->items()->sum('tax_amount');
        $total = (float) $this->items()->sum('total');
        $balanceDue = max(0, $total - (float) $this->paid_amount);

        $pastDue = $this->due_date && $this->due_date->toDateString() < self::billingToday()->toDateString();
        $status = $this->status;

        if ($status === 'void') {
            $balanceDue = 0;
        } elseif ($balanceDue <= 0) {
            $status = 'paid';
        } elseif ($pastDue) {
            $status = 'overdue';
        } elseif ((float) $this->paid_amount > 0) {
            $status = 'partially_paid';
        } elseif ($status === 'overdue') {
            $status = 'issued';
        }

        $this->update([
            'subtotal' => $subtotal,
            'tax_total' => $taxTotal,
            'total' => $total,
            'balance_due' => $balanceDue,
            'status' => $status,
        ]);
    }

    protected static function booted(): void
    {
        static::addGlobalScope('tenant', TenantScope::apply(...));
    }
}
