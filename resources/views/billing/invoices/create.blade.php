@extends('layouts.admin')

@section('title', 'Create One-time Invoice')

@section('content')
<div class="mx-auto max-w-4xl space-y-6"
     x-data="createInvoice"
     data-duplicate="{{ json_encode($duplicate ?? null, JSON_THROW_ON_ERROR) }}"
     data-options="{{ route('billing.invoices.customer-options') }}"
     data-review="{{ route('billing.invoices.review') }}"
     data-store="{{ route('billing.invoices.store') }}"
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
                    <x-ui.input.text name="customer-search" type="search" label="Find customer"
                        placeholder="Search by name or customer code" x-model="search" @input.debounce.300ms="loadCustomers" />
                    <x-ui.input.select name="customer_id" label="Customer" placeholder="Select a customer" required x-model="form.customer_id" @change="loadSubscriptions">
                        <template x-for="customer in customers" :key="customer.id">
                            <option :value="customer.id" x-text="customer.name + ' (' + customer.customer_code + ')'"></option>
                        </template>
                    </x-ui.input.select>
                    <x-ui.input.select name="reference_subscription_id" label="Subscription reference (optional)" placeholder="No subscription reference"
                        x-model="form.reference_subscription_id" x-bind:disabled="!form.customer_id">
                        <template x-for="subscription in subscriptions" :key="subscription.id">
                            <option :value="subscription.id" x-text="subscription.subscription_code"></option>
                        </template>
                    </x-ui.input.select>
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
