@extends('layouts.layout')

@section('title', 'ISP & WISP CRM Software for MikroTik Networks | SkyBase')
@section('meta_description', 'Run your MikroTik ISP with subscriber management, billing, RADIUS, and support in one CRM. Start a 14-day trial or use SkyBase free for up to 40 subscribers.')
@section('og_title', 'ISP & WISP CRM Software for MikroTik Networks | SkyBase')
@section('og_description', 'Straightforward cloud operations for small and growing MikroTik ISPs, with a free plan and direct founder support.')
@section('og_url', url('/'))
@section('body_class', 'bg-paper text-ink')

@php
    $capabilities = [
        [
            'title' => 'Manage subscribers',
            'copy' => 'See contact details, service status, and support history on one record.',
            'route' => 'seo.isp-crm',
            'link' => 'Explore ISP CRM',
        ],
        [
            'title' => 'Connect MikroTik routers',
            'copy' => 'Set up RADIUS authentication and check active sessions.',
            'route' => 'seo.mikrotik-isp-software',
            'link' => 'Explore MikroTik ISP software',
        ],
        [
            'title' => 'Track invoices and payments',
            'copy' => 'Create invoices, record payments, and see who still owes you.',
            'route' => 'seo.isp-billing-software',
            'link' => 'Explore ISP billing',
        ],
        [
            'title' => 'Monitor your network',
            'copy' => 'See router health, bandwidth, sites, alerts, and IP pool utilization without changing tools.',
        ],
        [
            'title' => 'Plan support visits',
            'copy' => 'Assign tickets and schedule installations at the subscriber’s address.',
            'route' => 'seo.wisp-crm',
            'link' => 'Explore WISP CRM',
        ],
        [
            'title' => 'Give customers access',
            'copy' => 'Give customers a clear place to see service, invoices, notifications, and support requests.',
        ],
    ];

    $pricingPlans = [
        ['name' => 'Free', 'price' => '$0', 'limit' => 'Up to 40 subscribers', 'note' => 'Free forever'],
        ['name' => 'Starter', 'price' => '$69', 'limit' => 'Up to 150 subscribers', 'note' => 'For growing ISPs'],
        ['name' => 'Growth', 'price' => '$129', 'limit' => 'Up to 300 subscribers', 'note' => 'For scaling ISPs'],
    ];
@endphp

@section('content')
    <main>
        <section class="border-b border-[#17211f]/10 bg-paper">
            <div class="mx-auto grid max-w-6xl items-center gap-10 px-4 py-12 sm:px-6 lg:grid-cols-2 lg:px-8 lg:py-20">
                <div>
                    <p class="text-sm font-bold text-accent">ISP and WISP CRM for MikroTik operators</p>
                    <h1 class="home-title mt-4">Your ISP, in one place.</h1>
                    <p class="mt-5 max-w-lg text-lg leading-8 text-muted">Manage subscribers, track payments, and check MikroTik connections from the same account.</p>
                    <div class="mt-7 flex flex-wrap items-center gap-5">
                        <a href="{{ route('auth.register') }}" class="action-primary">Start my 14-day trial</a>
                        <a href="#guided-setup" class="secondary-link">Book a guided setup</a>
                    </div>
                    <p class="mt-4 text-sm text-muted">No credit card required. Free for up to 40 subscribers.</p>
                </div>

                <aside class="subscriber-art" aria-label="Example subscriber account">
                    <div class="subscriber-pass">
                        <p class="flex items-center justify-between gap-4 text-xs font-bold text-muted">
                            Example subscriber <span class="rounded-full bg-[#def5e9] px-3 py-1 text-[#205d44]">Active</span>
                        </p>
                        <p class="my-5 flex items-center gap-3 text-xl font-bold"><span class="pass-avatar" aria-hidden="true">JL</span> Jamie Lee</p>
                        <dl class="divide-y divide-rule border-t border-rule text-sm">
                            <div class="flex justify-between gap-3 py-3"><dt class="text-muted">Service</dt><dd class="font-bold">Home wireless</dd></div>
                            <div class="flex justify-between gap-3 py-3"><dt class="text-muted">Latest invoice</dt><dd class="font-bold">Paid</dd></div>
                            <div class="flex justify-between gap-3 pt-3"><dt class="text-muted">Connection</dt><dd class="font-bold">PPPoE</dd></div>
                        </dl>
                    </div>
                </aside>
            </div>
        </section>

        <section class="border-b border-[#17211f]/10">
            <div class="mx-auto max-w-6xl px-4 py-16 sm:px-6 sm:py-20 lg:px-8 lg:py-24">
                <div class="max-w-2xl">
                    <p class="text-sm font-semibold uppercase tracking-wider text-accent">Inside SkyBase</p>
                    <h2 class="mt-4 text-4xl font-bold tracking-[-0.035em] sm:text-5xl">What do you need to do?</h2>
                </div>

                <div class="task-gallery mt-9 grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
                    @foreach($capabilities as $capability)
                        <article class="space-y-3 rounded-2xl p-6">
                            <h3 class="text-2xl font-semibold">{{ $capability['title'] }}</h3>
                            <div>
                                <p class="leading-7 text-muted">{{ $capability['copy'] }}</p>
                                @isset($capability['route'])
                                    <a href="{{ route($capability['route']) }}" class="mt-3 inline-flex font-semibold text-accent underline underline-offset-4">{{ $capability['link'] }} →</a>
                                @endisset
                            </div>
                        </article>
                    @endforeach
                </div>
            </div>
        </section>

        <section class="border-b border-[#17211f]/10">
            <div class="mx-auto max-w-6xl px-4 py-16 sm:px-6 sm:py-20 lg:px-8">
                <h2 class="text-3xl font-bold tracking-tight sm:text-4xl">Set up your first subscriber</h2>
                <ol class="mt-8 grid gap-8 md:grid-cols-3">
                    <li><h3 class="text-xl font-semibold">1. Create the customer</h3><p class="mt-3 leading-7 text-muted">Record contact details and the service location, then add a subscription with the agreed plan and billing settings.</p></li>
                    <li><h3 class="text-xl font-semibold">2. Connect the service</h3><p class="mt-3 leading-7 text-muted">Associate the subscription with its router and network settings. Check authentication and service access before handing over to the customer.</p></li>
                    <li><h3 class="text-xl font-semibold">3. Manage billing and support</h3><p class="mt-3 leading-7 text-muted">Follow invoices, payments, and tickets from the customer record so the next person can pick up the work.</p></li>
                </ol>
                <p class="mt-8"><a href="{{ route('guide') }}" class="font-semibold text-accent underline underline-offset-4">Follow the first subscription guide →</a></p>
                <p class="mt-4"><a href="{{ route('guides.mikrotik-billing') }}" class="font-semibold text-accent underline underline-offset-4">Read the MikroTik billing checklist →</a></p>
            </div>
        </section>

        <section id="about" class="bg-brand text-white">
            <div class="mx-auto grid max-w-6xl gap-12 px-4 py-16 sm:px-6 sm:py-20 lg:grid-cols-2 lg:px-8 lg:py-24">
                <article>
                    <p class="text-sm font-semibold uppercase tracking-wider text-blue-200">A note from the founder</p>
                    <div class="mt-6 space-y-5 text-lg leading-8 text-teal-50/80">
                        <p>Dear ISP owner,</p>
                        <p>You should not have to become a full-time systems administrator just to run a reliable internet business. SkyBase exists to make the daily work clearer—and to give you a direct path to the person building it.</p>
                        <p>Bring your current workflow and the parts slowing you down. We will look at them together and find a practical first step.</p>
                    </div>
                    <p class="mt-8 text-xl font-semibold">Abbie Barlowe</p>
                    <p class="mt-1 text-sm text-teal-50/60">Founder, SkyBase Cloud</p>
                </article>

                <blockquote class="border-l border-white/20 pl-6 sm:pl-8">
                    <p class="text-3xl font-semibold leading-tight tracking-[-0.03em]">“Since adopting SkyBase, we've had complete peace of mind. Their system is reliable and their support is always available, responsive and personalised to our needs. Truly exceptional service!”</p>
                    <footer class="mt-7 text-sm text-teal-50/65">Makhado T <span class="mx-2">·</span> Operations Director, Ultech Solutions</footer>
                </blockquote>
            </div>
        </section>

        <section id="pricing" class="border-b border-[#17211f]/10 bg-paper">
            <div class="mx-auto max-w-6xl px-4 py-16 sm:px-6 sm:py-20 lg:px-8 lg:py-24">
                <div class="flex flex-col justify-between gap-6 md:flex-row md:items-end">
                    <div>
                        <p class="text-sm font-semibold uppercase tracking-wider text-accent">Simple cloud pricing</p>
                        <h2 class="mt-4 max-w-3xl text-4xl font-bold tracking-[-0.035em] sm:text-5xl">ISP CRM pricing — free for up to 40 subscribers</h2>
                    </div>
                    <a href="{{ route('pricing') }}" class="font-semibold text-accent underline decoration-brand-focus/30 underline-offset-4 transition hover:decoration-brand-focus focus:outline-none focus:ring-2 focus:ring-brand-focus focus:ring-offset-4 motion-reduce:transition-none">See every plan →</a>
                </div>

                <div class="mt-12 grid border-y border-[#17211f]/10 md:grid-cols-3 md:divide-x md:divide-[#17211f]/10">
                    @foreach($pricingPlans as $pricingPlan)
                        <article class="border-t border-[#17211f]/10 py-8 first:border-t-0 md:border-t-0 md:px-8 md:first:pl-0 md:last:pr-0">
                            <p class="text-xl font-semibold">{{ $pricingPlan['name'] }}</p>
                            <p class="mt-5 text-5xl font-bold">{{ $pricingPlan['price'] }}<span class="text-sm font-medium text-muted">/month</span></p>
                            <p class="mt-4 text-muted">{{ $pricingPlan['limit'] }}. {{ $pricingPlan['note'] }}.</p>
                        </article>
                    @endforeach
                </div>
            </div>
        </section>

        <section class="border-b border-[#17211f]/10 bg-paper">
            <div class="mx-auto max-w-6xl px-4 py-16 sm:px-6 sm:py-20 lg:px-8">
                <h2 class="text-3xl font-bold tracking-tight sm:text-4xl">Common questions about SkyBase ISP CRM</h2>
                <div class="mt-8 divide-y divide-[#17211f]/10">
                    <details class="py-5"><summary class="cursor-pointer font-bold">What is an ISP CRM?</summary><p class="mt-3 max-w-2xl leading-7 text-muted">It keeps subscriber details, internet plans, invoices, and support tickets together.</p></details>
                    <details class="py-5"><summary class="cursor-pointer font-bold">Is SkyBase suitable for a wireless ISP?</summary><p class="mt-3 max-w-2xl leading-7 text-muted">Yes. Track service locations, installations, and support tickets for your wireless subscribers. <a href="{{ route('seo.wisp-management-software') }}" class="font-semibold text-accent underline underline-offset-4">See WISP management workflows.</a></p></details>
                    <details class="py-5"><summary class="cursor-pointer font-bold">How does SkyBase work with MikroTik and RADIUS?</summary><p class="mt-3 max-w-2xl leading-7 text-muted">Link a subscription to a MikroTik router. RADIUS controls access and records session activity.</p></details>
                    <details class="py-5"><summary class="cursor-pointer font-bold">How do the 14-day trial and Free plan differ?</summary><p class="mt-3 max-w-2xl leading-7 text-muted">Try SkyBase for 14 days without a credit card. The Free plan lets you manage up to 40 subscribers with no monthly fee. <a href="{{ route('pricing') }}" class="font-semibold text-accent underline underline-offset-4">Compare plan features and limits.</a></p></details>
                    <details class="py-5"><summary class="cursor-pointer font-bold">Can I move existing subscribers to SkyBase?</summary><p class="mt-3 max-w-2xl leading-7 text-muted">Bring a sample export to guided setup. We’ll review your records, balances, and network settings together. <a href="{{ route('guides.isp-software-migration') }}" class="font-semibold text-accent underline underline-offset-4">Use the ISP migration checklist.</a></p></details>
                    <details class="py-5"><summary class="cursor-pointer font-bold">Will my payment provider and currency work?</summary><p class="mt-3 max-w-2xl leading-7 text-muted">Tell us your payment provider and currency during guided setup. We’ll check compatibility before you choose a plan.</p></details>
                </div>
            </div>
        </section>

        <section id="guided-setup">
            <div class="mx-auto grid max-w-6xl gap-12 px-4 py-16 sm:px-6 sm:py-20 lg:grid-cols-[0.72fr_1.28fr] lg:px-8 lg:py-24">
                <div>
                    <p class="text-sm font-semibold uppercase tracking-wider text-accent">Book a guided setup</p>
                    <h2 class="mt-4 text-4xl font-bold tracking-[-0.035em] sm:text-5xl">Walk through your setup.</h2>
                    <p class="mt-5 text-lg leading-8 text-muted">Tell the founder how you handle billing and network access. See how those tasks work in SkyBase.</p>
                </div>

                <div class="rounded-xl border border-[#17211f]/15 bg-paper p-5 sm:p-8">
                    @if (session('demo_request_success'))
                        <div class="mb-6 rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm font-semibold text-emerald-800" role="status">
                            {{ session('demo_request_success') }}
                        </div>
                    @endif

                    <form action="{{ route('demo-requests.store') }}" method="POST">
                        @csrf
                        <input type="hidden" name="requested_plan" value="Guided setup from homepage">
                        <input type="hidden" name="source_page" value="home">
                        <input type="hidden" name="form_token" value="{{ Illuminate\Support\Facades\Crypt::encryptString(hash('sha256', session()->getId()).'|'.now()->timestamp) }}">
                        <div class="absolute -left-[10000px]" aria-hidden="true"><x-ui.input.text name="website" label="" tabindex="-1" autocomplete="off" /></div>

                        <div class="grid gap-5 sm:grid-cols-2">
                            <x-ui.input.text name="business_name" label="Business name" :value="old('business_name')" error="{{ $errors->demoRequest->first('business_name') }}" placeholder="Your business" required class="h-12 rounded-xl border-[#17211f]/20 px-4 text-base shadow-none focus:border-brand-focus focus:ring-brand-focus" />
                            <x-ui.input.text name="contact_name" label="Your name" :value="old('contact_name')" error="{{ $errors->demoRequest->first('contact_name') }}" placeholder="Your name" required class="h-12 rounded-xl border-[#17211f]/20 px-4 text-base shadow-none focus:border-brand-focus focus:ring-brand-focus" />
                            <x-ui.input.text name="email" type="email" label="Work email" :value="old('email')" error="{{ $errors->demoRequest->first('email') }}" placeholder="you@business.com" required class="h-12 rounded-xl border-[#17211f]/20 px-4 text-base shadow-none focus:border-brand-focus focus:ring-brand-focus" />
                            <x-ui.input.text name="phone" type="tel" label="Phone number" :value="old('phone')" error="{{ $errors->demoRequest->first('phone') }}" placeholder="+33 7 58 35 14 73" required class="h-12 rounded-xl border-[#17211f]/20 px-4 text-base shadow-none focus:border-brand-focus focus:ring-brand-focus" />
                            <x-ui.input.text name="country" label="Country" :value="old('country')" error="{{ $errors->demoRequest->first('country') }}" placeholder="Where you operate" required class="h-12 rounded-xl border-[#17211f]/20 px-4 text-base shadow-none focus:border-brand-focus focus:ring-brand-focus" />
                            <div class="sm:col-span-2">
                                <x-ui.input.text name="customer_count" type="number" label="Approximate subscribers" :value="old('customer_count')" error="{{ $errors->demoRequest->first('customer_count') }}" placeholder="For example, 120" min="1" required class="h-12 rounded-xl border-[#17211f]/20 px-4 text-base shadow-none focus:border-brand-focus focus:ring-brand-focus" />
                            </div>
                            <div class="sm:col-span-2">
                                <x-ui.input.textarea name="message" label="What would you like to make easier? (optional)" :value="old('message')" error="{{ $errors->demoRequest->first('message') }}" placeholder="A sentence or two is plenty." rows="3" class="rounded-xl border-[#17211f]/20 px-4 py-3 text-base shadow-none focus:border-brand-focus focus:ring-brand-focus" />
                            </div>
                        </div>

                <x-turnstile error-bag="demoRequest" action="demo_request" />

                        <div class="mt-6 flex flex-col gap-4 border-t border-[#17211f]/10 pt-6 sm:flex-row sm:items-center sm:justify-between">
                            <p class="max-w-xs text-sm leading-6 text-muted">We’ll use your contact details only to arrange the setup.</p>
                            <button type="submit" class="action-primary">Book my guided setup</button>
                        </div>
                    </form>
                </div>
            </div>
        </section>
    </main>
@endsection
