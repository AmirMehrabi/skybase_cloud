@extends('layouts.layout')

@section('title', $page['title'])
@section('meta_description', $page['meta_description'])
@section('meta_keywords', $page['meta_keywords'])
@section('og_title', $page['title'])
@section('og_description', $page['meta_description'])
@section('og_url', route($page['route']))
@section('body_class', 'bg-paper text-slate-950')

@php
    $whatsappUrl = 'https://wa.me/33758351473?text='.rawurlencode('Hi SkyBase, I am comparing SkyBase with '.$page['competitor'].'.');
@endphp

@section('content')
    <section class="relative isolate overflow-hidden bg-paper text-ink">
        <div class="mx-auto grid max-w-6xl gap-10 px-4 py-16 sm:px-6 sm:py-20 lg:grid-cols-[0.96fr_1.04fr] lg:px-8 lg:py-24">
            <div class="flex flex-col justify-center">
                <p class="text-sm font-bold uppercase tracking-wider text-accent">{{ $page['eyebrow'] }}</p>
                <h1 class="mt-5 max-w-4xl text-5xl font-bold tracking-[-0.05em] sm:text-6xl">
                    {{ $page['headline'] }}
                </h1>
                <p class="mt-6 max-w-2xl text-lg leading-8 text-muted">
                    {{ $page['intro'] }}
                </p>

                <div class="mt-8 flex flex-col gap-3 sm:flex-row">
                    <a href="{{ route('auth.register') }}" class="action-primary">
                        Start Free
                    </a>
                    <a href="{{ route('pricing') }}" class="secondary-link self-center">
                        View Pricing
                    </a>
                </div>
            </div>

            <aside class="border-t border-rule py-4">
                <h2 class="text-2xl">SkyBase and {{ $page['competitor'] }}</h2>
                <dl class="mt-3">
                    @foreach ($page['cards'] as $card)
                        <div class="border-t border-rule py-3">
                            <dt class="text-sm text-muted">{{ $card['label'] }}</dt>
                            <dd><strong>{{ $card['value'] }}</strong> · {{ $card['note'] }}</dd>
                        </div>
                    @endforeach
                </dl>
                <p class="mt-4 text-sm text-muted">Public pricing checked on {{ $page['checked_at'] }}. Confirm current pricing with {{ $page['competitor'] }}.</p>
            </aside>
        </div>
    </section>

    <section class="bg-white py-16 sm:py-20">
        <div class="mx-auto max-w-6xl px-4 sm:px-6 lg:px-8">
            <div class="grid gap-8 lg:grid-cols-[0.78fr_1.22fr] lg:items-start">
                <div>
                    <p class="text-sm font-bold uppercase tracking-wider text-accent">Decision guide</p>
                    <h2 class="mt-4 text-4xl font-bold tracking-tight text-slate-950">Start with the jobs you need to do.</h2>
                    <p class="mt-5 text-lg leading-8 text-slate-600">Make a list of the work your team does every week. Then check the network, billing, and integration requirements that cannot be left behind.</p>
                </div>

                <div class="grid gap-4 sm:grid-cols-2">
                    <div class="rounded-xl border border-emerald-200 bg-emerald-50 p-6">
                        <p class="text-sm font-bold uppercase tracking-wider text-emerald-700">SkyBase fits</p>
                        <p class="mt-4 text-xl font-bold text-slate-950">{{ $page['best_for_skybase'] }}</p>
                    </div>
                    <div class="rounded-xl border border-slate-200 bg-paper p-6">
                        <p class="text-sm font-bold uppercase tracking-wider text-slate-600">{{ $page['competitor'] }} fits</p>
                        <p class="mt-4 text-xl font-bold text-slate-950">{{ $page['best_for_competitor'] }}</p>
                    </div>
                </div>
            </div>
        </div>
    </section>

    <section class="bg-paper py-16 sm:py-20">
        <div class="mx-auto max-w-6xl px-4 sm:px-6 lg:px-8">
            <div class="mb-10 flex flex-col justify-between gap-5 md:flex-row md:items-end">
                <div>
                    <p class="text-sm font-bold uppercase tracking-wider text-emerald-700">Side-by-side comparison</p>
                    <h2 class="mt-4 text-4xl font-bold tracking-tight text-slate-950">SkyBase vs {{ $page['competitor'] }}</h2>
                </div>
                <p class="max-w-xl text-base leading-7 text-slate-600">{{ $page['pricing_note'] }}</p>
            </div>

            <div class="overflow-hidden rounded-xl border border-slate-950/10 bg-white">
                <div class="overflow-x-auto">
                    <table class="w-full min-w-[760px]">
                        <thead>
                            <tr class="border-b border-slate-950/10 bg-brand text-white">
                                <th scope="col" class="px-6 py-4 text-left text-sm font-bold">Area</th>
                                <th scope="col" class="px-6 py-4 text-left text-sm font-bold">SkyBase</th>
                                <th scope="col" class="px-6 py-4 text-left text-sm font-bold">{{ $page['competitor'] }}</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach($page['rows'] as $row)
                                <tr class="border-b border-slate-950/10 {{ $loop->even ? 'bg-[#f6f8fb]' : 'bg-white' }}">
                                    <td class="px-6 py-5 text-sm font-bold text-slate-950">{{ $row['feature'] }}</td>
                                    <td class="px-6 py-5 text-sm leading-6 text-slate-700">{{ $row['skybase'] }}</td>
                                    <td class="px-6 py-5 text-sm leading-6 text-slate-700">{{ $row['competitor'] }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>

            <div class="mt-5 rounded-xl border border-amber-200 bg-amber-50 px-5 py-4 text-sm leading-6 text-amber-900">
                {{ $page['competitor'] }} pricing and feature descriptions can change. The comparison above summarizes public information checked on {{ $page['checked_at'] }} and links to the source page:
                <a href="{{ $page['source_url'] }}" target="_blank" rel="noopener" class="font-bold underline decoration-amber-700/40 underline-offset-4">{{ $page['source_label'] }}</a>.
            </div>
        </div>
    </section>

    @isset($page['price_examples'])
        <section class="bg-white py-16 sm:py-20">
            <div class="mx-auto max-w-6xl px-4 sm:px-6 lg:px-8">
                <h2 class="text-3xl font-bold tracking-tight">Put the same subscriber count on both quotes.</h2>
                <div class="mt-8 overflow-x-auto">
                    <table class="w-full min-w-[480px] text-left">
                        <caption class="sr-only">Published monthly cloud pricing examples in USD</caption>
                        <thead><tr class="border-b border-slate-300"><th scope="col" class="p-4">Subscribers</th><th scope="col" class="p-4">SkyBase Cloud</th><th scope="col" class="p-4">{{ $page['competitor'] }}</th></tr></thead>
                        <tbody>
                            @foreach($page['price_examples'] as $example)
                                <tr class="border-b border-slate-200"><th scope="row" class="p-4">{{ $example['subscribers'] }}</th><td class="p-4">{{ $example['skybase'] }}</td><td class="p-4">{{ $example['competitor'] }}</td></tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
                <p class="mt-5 text-sm leading-7 text-slate-600">{{ $page['pricing_basis'] }} Checked {{ $page['checked_at'] }}. <a href="{{ $page['source_url'] }}" class="font-semibold underline">See the {{ $page['competitor'] }} source</a> and <a href="{{ route('pricing') }}" class="font-semibold underline">SkyBase pricing</a>.</p>
            </div>
        </section>
    @endisset

    <section class="bg-paper py-16 sm:py-20">
        <div class="mx-auto max-w-6xl px-4 sm:px-6 lg:px-8">
            <h2 class="text-3xl font-bold tracking-tight">Before moving, check what needs to come with you.</h2>
            <p class="mt-5 max-w-3xl text-lg leading-8 text-slate-600">Customers and subscriptions are a start. Opening balances, unpaid invoices, network access, payment integrations, and historical records need their own checks. Agree on a sample import, reconciliation, and rollback plan before a live cutover.</p>
            <div class="mt-6 flex flex-col gap-4 sm:flex-row">
                <a href="{{ route('guides.isp-software-migration') }}" class="font-semibold text-teal-800 underline underline-offset-4">Read the migration checklist</a>
                <a href="{{ route('guides.choosing-isp-crm') }}" class="font-semibold text-teal-800 underline underline-offset-4">Bring five jobs to your demo</a>
            </div>
            <p class="mt-5 text-sm leading-7 text-slate-600">This comparison is written by SkyBase. Competitor information comes from the linked public source. Confirm availability, costs, and requirements with each vendor.</p>
        </div>
    </section>

    <section class="bg-white py-16 sm:py-20">
        <div class="mx-auto grid max-w-6xl gap-8 px-4 sm:px-6 lg:grid-cols-[0.95fr_1.05fr] lg:px-8 lg:items-center">
            <div class="rounded-xl bg-[#102f34] p-8 text-white sm:p-10">
                <p class="text-sm font-bold uppercase tracking-wider text-blue-200">Pricing fit</p>
                <h2 class="mt-4 text-4xl font-bold tracking-tight">Try it with the work you already know.</h2>
                <p class="mt-5 text-lg leading-8 text-teal-50/80">SkyBase starts with a free cloud plan for up to 40 subscribers. Paid plans begin at $69/month and include cloud hosting, automatic updates, and core ISP management workflows.</p>
            </div>

            <div class="grid gap-4 sm:grid-cols-2">
                @foreach(['No setup fees', 'Cancel anytime', 'Cloud hosting included', 'MikroTik-first workflows'] as $highlight)
                    <div class="rounded-xl border border-slate-950/10 bg-[#f6f8fb] p-6">
                        <span class="flex h-10 w-10 items-center justify-center rounded-full bg-emerald-100 text-lg font-bold text-emerald-700">&check;</span>
                        <p class="mt-4 text-lg font-bold text-slate-950">{{ $highlight }}</p>
                    </div>
                @endforeach
            </div>
        </div>
    </section>

    <section class="bg-paper py-16 sm:py-20">
        <div class="mx-auto max-w-6xl px-4 sm:px-6 lg:px-8">
            <div class="mb-10 max-w-3xl">
                <p class="text-sm font-bold uppercase tracking-wider text-accent">FAQ</p>
                <h2 class="mt-4 text-4xl font-bold tracking-tight text-slate-950">Questions about SkyBase as a {{ $page['competitor'] }} alternative</h2>
            </div>

            <div class="grid gap-5 lg:grid-cols-3">
                @foreach($page['faqs'] as $faq)
                    <div class="rounded-xl border border-slate-950/10 bg-white p-6 shadow-sm">
                        <h3 class="text-lg font-bold text-slate-950">{{ $faq['question'] }}</h3>
                        <p class="mt-3 text-sm leading-6 text-slate-600">{{ $faq['answer'] }}</p>
                    </div>
                @endforeach
            </div>
        </div>
    </section>

    <section class="bg-brand py-16 text-white sm:py-20">
        <div class="mx-auto max-w-5xl px-4 text-center sm:px-6 lg:px-8">
            <p class="text-sm font-bold uppercase tracking-wider text-blue-200">Compare with your own setup</p>
            <h2 class="mt-4 text-4xl font-bold tracking-tight sm:text-5xl">See whether SkyBase is the right fit before you switch.</h2>
            <p class="mx-auto mt-5 max-w-2xl text-lg leading-8 text-teal-50/80">Share your customer count, routers, Radius setup, and current billing process. We will check the requirements and agree on what needs testing before you decide.</p>
            <div class="mt-8 flex flex-col justify-center gap-3 sm:flex-row">
                <a href="{{ route('auth.register') }}" class="action-primary">Start Free</a>
                <a href="{{ $whatsappUrl }}" target="_blank" rel="noopener" class="inline-flex items-center justify-center rounded-full border border-white/20 bg-white/10 px-8 py-4 text-base font-bold text-white transition hover:bg-white hover:text-slate-950">Message WhatsApp</a>
            </div>
        </div>
    </section>
@endsection
