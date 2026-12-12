@extends('layouts.admin')

@section('title', 'Create One-time Invoice')

@section('content')
<div class="mx-auto max-w-4xl space-y-6"
     x-data="createInvoice"
     data-duplicate="{{ json_encode($duplicate ?? null, JSON_THROW_ON_ERROR) }}"
     data-customers="{{ json_encode($customerOptions ?? [], JSON_THROW_ON_ERROR) }}"
     data-options="{{ route('billing.invoices.customer-options', [], false) }}"
     data-review="{{ route('billing.invoices.review', [], false) }}"
     data-store="{{ route('billing.invoices.store', [], false) }}"
     data-due-date="{{ $dueDate }}"
     data-submission-key="{{ $submissionKey }}"
     data-csrf="{{ csrf_token() }}"
     x-cloak>
    <div class="flex flex-wrap items-center justify-between gap-4">
        <h1 class="text-2xl font-bold text-gray-900">Create One-time Invoice</h1>
        <a href="{{ route('billing.invoices.index') }}" class="text-sm font-medium text-blue-700">Back to invoices</a>
    </div>

    @isset($duplicate)
        <p class="text-sm text-gray-600">Copying {{ $duplicate['source'] }} into a new one-time invoice. Review the charges before issuing.</p>
        @if($duplicate['has_discounts'])
            <p class="text-sm text-amber-800">The source invoice has discounts. Adjust copied unit prices before issuing if the same discount should apply.</p>
        @endif
    @endisset

    <ul x-show="errors.length" role="alert" class="space-y-1 rounded-lg bg-red-50 p-4 text-sm text-red-800">
        <template x-for="(error, index) in errors" :key="index">
            <li x-text="error"></li>
        </template>
    </ul>

    <form @submit.prevent="submit" class="rounded-xl border border-gray-200 bg-white p-6">
        <fieldset :disabled="busy" class="space-y-6">
            <div x-show="!review" class="space-y-6">
                <div class="grid gap-4 sm:grid-cols-2">
                    <x-input.searchable-picker name="invoice-customer" label="Customer" selection="customerName" placeholder="Select a customer">
                        <x-ui.input.text type="search" aria-label="Search customers" placeholder="Search by name or customer code"
                            x-ref="search" x-model="search" @input.debounce.300ms="loadCustomers()" @keydown.enter.prevent="$event.preventDefault()" />
                        <div class="max-h-56 overflow-y-auto" :aria-busy="loadingCustomers">
                            <template x-for="customer in customers" :key="customer.id">
                                <button type="button" @click="chooseCustomer(customer); $dispatch('picker-selected')"
                                    class="block w-full rounded-md px-3 py-2 text-left text-sm hover:bg-gray-50 focus:bg-blue-50">
                                    <span x-text="customer.name"></span>
                                    <span class="ml-1 text-gray-500" x-text="customer.customer_code"></span>
                                </button>
                            </template>
                            <p x-show="loadingCustomers" class="px-3 py-2 text-sm text-gray-500" role="status">Searching customers…</p>
                            <p x-show="!loadingCustomers && customers.length === 0" class="px-3 py-2 text-sm text-gray-500" role="status">No customers found.</p>
                            <button type="button" x-show="customerLookupFailed" @click="loadCustomers()" class="px-3 py-2 text-sm text-blue-700">Retry customer search</button>
                        </div>
                    </x-input.searchable-picker>
                    <x-input.searchable-picker name="invoice-subscription" label="Subscription reference (optional)" selection="subscriptionCode"
                        placeholder="No subscription reference" disabled="!form.customer_id">
                        <x-ui.input.text type="search" aria-label="Search subscriptions" placeholder="Search subscription codes"
                            x-ref="search" x-model="subscriptionSearch" @keydown.enter.prevent="$event.preventDefault()" />
                        <div class="max-h-56 overflow-y-auto" :aria-busy="loadingSubscriptions">
                            <button type="button" @click="form.reference_subscription_id = ''; $dispatch('picker-selected')"
                                class="block w-full rounded-md px-3 py-2 text-left text-sm hover:bg-gray-50 focus:bg-blue-50">No subscription reference</button>
                            <template x-for="subscription in filteredSubscriptions" :key="subscription.id">
                                <button type="button" @click="form.reference_subscription_id = String(subscription.id); $dispatch('picker-selected')"
                                    class="block w-full rounded-md px-3 py-2 text-left text-sm hover:bg-gray-50 focus:bg-blue-50" x-text="subscription.subscription_code"></button>
                            </template>
                            <p x-show="loadingSubscriptions" class="px-3 py-2 text-sm text-gray-500" role="status">Loading subscriptions…</p>
                            <p x-show="!loadingSubscriptions && !subscriptionLookupFailed && filteredSubscriptions.length === 0"
                                class="px-3 py-2 text-sm text-gray-500" role="status">No matching subscriptions.</p>
                            <button type="button" x-show="subscriptionLookupFailed" @click="loadSubscriptions()" class="px-3 py-2 text-sm text-blue-700">Retry subscription lookup</button>
                        </div>
                    </x-input.searchable-picker>
                    <x-ui.input.text name="due_date" type="date" label="Due date" x-model="form.due_date" required />
                </div>

                <div class="space-y-3">
                    <h2 class="font-semibold text-gray-900">Line items</h2>
                    <template x-for="(item, index) in form.items" :key="item.key">
                        <div class="grid items-end gap-3 rounded-lg border border-gray-200 p-3 sm:grid-cols-[minmax(0,1fr)_6rem_8rem_auto]">
                            <x-ui.input.text label="Description" x-bind:id="'description-' + item.key" x-model="item.description" maxlength="255" required />
                            <x-ui.input.text label="Quantity" x-bind:id="'quantity-' + item.key" type="number" x-model="item.quantity" min="1" step="1" required />
                            <x-ui.input.text label="Unit price" x-bind:id="'price-' + item.key" type="number" x-model="item.unit_price" min="0" step="0.01" required />
                            <button type="button" class="px-2 py-2.5 text-sm text-red-700 disabled:opacity-40"
                                    :disabled="form.items.length === 1" @click="form.items.splice(index, 1)">Remove</button>
                        </div>
                    </template>
                    <button type="button" @click="addItem" :disabled="form.items.length >= 100"
                            class="text-sm font-medium text-blue-700 disabled:opacity-40">Add line item</button>
                </div>
                <x-input.textarea name="notes" label="Customer-facing note (optional)" x-model="form.notes" />
            </div>

            <template x-if="review">
                <div class="space-y-4">
                    <h2 class="text-lg font-semibold">Review invoice</h2>
                    <p class="text-sm text-gray-600">
                        <span x-text="customerName"></span> · Issued <span x-text="review.issue_date"></span> · Due <span x-text="review.due_date"></span>
                    </p>
                    <p x-show="subscriptionCode" class="text-sm text-gray-600" x-text="subscriptionCode"></p>
                    <ul class="divide-y divide-gray-200">
                        <template x-for="(item, index) in review.items" :key="index">
                            <li class="flex justify-between gap-4 py-2 text-sm">
                                <span><span x-text="item.quantity"></span> × <span x-text="item.description"></span></span>
                                <span x-text="money(item.subtotal)"></span>
                            </li>
                        </template>
                    </ul>
                    <dl class="space-y-1 text-right text-sm">
                        <div><dt class="inline">Subtotal</dt> <dd class="inline" x-text="money(review.subtotal)"></dd></div>
                        <div><dt class="inline" x-text="review.tax_label"></dt> <dd class="inline" x-text="money(review.tax_total)"></dd></div>
                        <div class="font-semibold"><dt class="inline">Total</dt> <dd class="inline" x-text="money(review.total)"></dd></div>
                    </dl>
                    <p x-show="form.notes" class="whitespace-pre-wrap text-sm text-gray-600" x-text="form.notes"></p>
                </div>
            </template>

            <div class="flex justify-end gap-4">
                <button x-show="review" type="button" @click="review = null" class="text-sm font-medium text-blue-700">Edit details</button>
                <button type="submit" class="rounded-lg bg-blue-700 px-4 py-2 text-sm font-semibold text-white disabled:opacity-60"
                        x-text="review ? 'Issue invoice' : 'Review invoice'"></button>
            </div>
        </fieldset>
    </form>
</div>

@push('scripts')
<script nonce="{{ \Illuminate\Support\Facades\Vite::cspNonce() }}" src="{{ asset('js/billing/invoices-create.js') }}?v={{ filemtime(public_path('js/billing/invoices-create.js')) }}"></script>
@endpush
@endsection
