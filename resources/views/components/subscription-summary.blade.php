@props(['service', 'status', 'name', 'code', 'planName', 'hasPlan', 'nextBill'])

<div class="flex items-start justify-between gap-3">
    <p class="text-sm font-semibold text-teal-700">{{ $service }}</p>
    <span @class(['rounded-full px-2.5 py-1 text-xs font-semibold capitalize', 'bg-emerald-50 text-emerald-800' => $status === 'active', 'bg-slate-100 text-slate-700' => $status !== 'active'])>{{ $status }}</span>
</div>
<h3 class="mt-3 break-words text-xl font-bold text-slate-950">{{ $name ?: $code }}</h3>
<p class="mt-1 break-words text-sm text-slate-600">{{ $planName ?? $code }}</p>
@if($name && $name !== $code && $hasPlan)
    <p class="mt-1 text-xs text-slate-500">{{ $code }}</p>
@endif
@if($nextBill)
    <p class="mt-3 text-sm text-slate-600">Next bill {{ $nextBill }}</p>
@endif
