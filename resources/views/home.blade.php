@extends('layouts.layout')

@section('title', 'ISP & WISP CRM Software for MikroTik Networks | SkyBase')
@section('meta_description', 'Run your MikroTik ISP with subscriber management, billing, RADIUS, and support in one CRM. Start a 14-day trial or use SkyBase free for up to 40 subscribers.')
@section('og_title', 'ISP & WISP CRM Software for MikroTik Networks | SkyBase')
@section('og_description', 'Manage internet subscriptions, MikroTik access, invoices, and support tickets. Free for up to 40 subscribers.')
@section('og_url', url('/'))
@section('body_class', 'bg-paper text-ink')

@section('content')
    <main>
        <section class="mx-auto grid max-w-6xl items-center gap-10 px-5 py-12 sm:px-8 lg:grid-cols-[1.15fr_1fr] lg:py-20">
            <div>
                <h1 class="home-title">Running an ISP is complicated enough.</h1>
                <p class="mt-6 max-w-lg text-lg leading-8 text-muted">SkyBase is subscriber management and billing software for MikroTik ISPs. Connect a household, send the monthly bill, and handle support calls from one customer record.</p>
                <div class="mt-7 flex flex-wrap items-center gap-5">
                    <a href="{{ route('auth.register') }}" class="action-primary">Start my 14-day trial</a>
                    <a href="#demo" class="secondary-link">Try the demo</a>
                </div>
                <p class="mt-4 text-sm text-muted">No credit card required. Free for up to 40 subscribers.</p>
            </div>

            <aside class="rounded-3xl bg-blue-50 p-4 sm:p-8" aria-label="Example subscriber account">
                <p class="mb-4 text-sm font-semibold text-brand">Example subscriber · Jamie Lee</p>
                <div class="rounded-2xl border border-rule bg-white p-5 sm:p-6">
                    <x-subscription-summary service="Home internet" status="active" name="14 Pine Street" code="SUB-1042" plan-name="Home 50 Mbps" :has-plan="true" next-bill="May 1" />
                    <dl class="mt-5 divide-y divide-rule border-t border-rule text-sm">
                        <div class="flex items-center justify-between gap-3 py-4">
                            <dt>April invoice · $35</dt>
                            <dd><x-ui.badge status="paid">Paid</x-ui.badge></dd>
                        </div>
                        <div class="flex items-center justify-between gap-3 pt-4">
                            <dt>PPPoE session</dt>
                            <dd><x-ui.badge status="offline">Offline</x-ui.badge></dd>
                        </div>
                    </dl>
                </div>
            </aside>
        </section>

        <section class="mx-auto max-w-6xl border-t border-rule px-5 py-10 sm:px-8">
            <h2 class="text-2xl sm:text-3xl">How many windows do you open to answer one call?</h2>
            <p class="mt-4 max-w-3xl text-lg leading-8 text-muted">Jamie paid yesterday and still can’t get online. The receipt is in a spreadsheet. The session is in RouterOS. The installer’s notes are in a group chat.</p>
            <p class="mt-3 max-w-3xl text-lg leading-8 text-muted">In SkyBase, open Jamie’s account. The bill is paid, the plan is active, and the connection is offline. Now you know where to start.</p>
        </section>

        <x-marketing-demo />

        <section class="mx-auto max-w-6xl px-5 py-14 sm:px-8">
            <h2 class="text-3xl sm:text-4xl">Keep the network you know.</h2>
            <div class="mt-8 grid gap-8 md:grid-cols-3">
                <article>
                    <h3 class="text-xl">Connect your routers</h3>
                    <p class="my-3 leading-7 text-muted">Manage PPPoE and Hotspot service on MikroTik. Use RADIUS to check who connected and when.</p>
                    <a class="secondary-link" href="{{ route('seo.mikrotik-isp-software') }}">Explore MikroTik access →</a>
                </article>
                <article>
                    <h3 class="text-xl">Follow the money</h3>
                    <p class="my-3 leading-7 text-muted">Generate recurring invoices, record payments, and see which accounts still have a balance.</p>
                    <a class="secondary-link" href="{{ route('seo.isp-billing-software') }}">Explore ISP billing →</a>
                </article>
                <article>
                    <h3 class="text-xl">Send the right person</h3>
                    <p class="my-3 leading-7 text-muted">Give technicians the service address, ticket history, and notes from the last visit.</p>
                    <a class="secondary-link" href="{{ route('seo.wisp-crm') }}">Explore WISP CRM →</a>
                </article>
            </div>
        </section>

        <section class="border-t border-rule">
            <div class="mx-auto grid max-w-6xl gap-6 px-5 py-14 sm:px-8 md:grid-cols-2">
                <div>
                    <h2 class="text-3xl">Already have a billing system?</h2>
                    <p class="mt-4 leading-7 text-muted">Start with one sample export. We’ll review your subscriber records, plans, and balances with you, identify what can transfer, and flag anything that needs manual work.</p>
                    <p class="my-4 leading-7 text-muted">Test a subscription and check the first invoice before moving more accounts.</p>
                    <a class="secondary-link" href="#guided-setup">Discuss my migration →</a>
                </div>
                <div class="space-y-4 md:ps-10">
                    <h3 class="text-xl">Plan your switch</h3>
                    <a class="secondary-link block" href="{{ route('guides.isp-software-migration') }}">ISP migration checklist</a>
                    <a class="secondary-link block" href="{{ route('guides.mikrotik-billing') }}">MikroTik billing checklist</a>
                    <p class="flex flex-wrap gap-3">Compare with
                        @foreach (['Splynx', 'Sonar', 'Powercode', 'Visp'] as $competitor)
                            <a class="secondary-link" href="{{ route('alternatives.'.strtolower($competitor)) }}">{{ $competitor }}</a>
                        @endforeach
                    </p>
                </div>
            </div>
        </section>

        <section aria-label="Customer testimonial" class="bg-brand px-5 py-12 text-white sm:py-16">
            <div class="mx-auto max-w-3xl text-center">
                <blockquote>
                    <p class="text-xl font-medium leading-relaxed sm:text-2xl">“Since adopting SkyBase, we've had complete peace of mind. Their system is reliable and their support is always available, responsive and personalised to our needs. Truly exceptional service!”</p>
                    <footer class="mt-6 text-sm text-blue-100">Makhado T <span class="mx-2">·</span> Operations Director, Ultech Solutions</footer>
                </blockquote>
            </div>
        </section>

        <section id="pricing" class="mx-auto max-w-4xl px-5 py-14 sm:px-8">
            <h2 class="text-3xl sm:text-4xl">What will SkyBase cost your ISP?</h2>
            <p class="mt-4 leading-7 text-muted">Choose our managed cloud service or host SkyBase on your own infrastructure.</p>
            <table class="my-6 w-full text-left text-sm sm:text-base">
                <thead><tr><th class="py-3">Cloud plan</th><th>Subscribers</th><th class="text-right">Monthly price</th></tr></thead>
                <tbody>
                    @foreach (['free', 'starter', 'growth'] as $key)
                        @php($plan = config('skybase_billing.packages.'.$key))
                        <tr class="border-t border-rule">
                            <th scope="row" class="py-4">{{ $plan['name'] }}</th>
                            <td>Up to {{ $plan['subscriber_limit'] }}</td>
                            <td class="text-right">{{ $key === 'free' ? 'Free forever' : '$'.number_format($plan['monthly_price_minor'] / 100, 0) }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
            <a class="secondary-link" href="{{ route('pricing') }}">Compare cloud and self-hosted plans →</a>
        </section>

        <section id="about" aria-labelledby="founder-heading" class="bg-slate-100 px-4 py-12 sm:py-20">
            <article class="founder-letter mx-auto max-w-2xl px-6 py-9 sm:px-16 sm:py-14">
                <h2 id="founder-heading" class="border-b border-slate-300 pb-5 text-sm font-bold text-brand">A note from the founder</h2>
                <div class="mt-7 space-y-5 font-serif text-lg leading-relaxed sm:text-xl">
                    <p>Dear ISP owner,</p>
                    <p>When a customer calls about a connection, the last thing you want to say is, “Hang on, let me ask billing.”</p>
                    <p>That’s why I wanted the invoice, the internet plan, and the last support ticket within reach of whoever picks up the phone.</p>
                    <p>If you’d like to try SkyBase with me, bring one job that takes too long today. We’ll walk through it together.</p>
                    <p>All the best,</p>
                </div>
                <footer class="mt-2">
                    <svg role="img" aria-label="Abbie" viewBox="0 0 174 72" class="h-16 w-40 text-brand" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round">
                        <path d="M5 56 Q14 64 34 31 C49 7 55 2 52 16 L42 55 Q41 62 52 47 M13 43 Q31 38 62 35"/>
                        <path d="M49 51 C63 38 83 2 73 7 C66 10 54 46 55 53 C63 31 79 31 69 47 Q56 61 59 49 Q69 56 84 32 C105 -5 92 0 83 22 Q76 39 75 52 C84 30 100 30 89 45 Q76 60 79 48 Q90 54 103 34 C95 53 102 53 114 40 C133 22 107 29 111 45 Q114 56 142 35 M106 24 l2 -3"/>
                        <path d="M29 66 Q87 51 166 53 Q143 54 123 61" stroke-width="1.5"/>
                    </svg>
                    <p class="mt-2 text-sm text-muted">Abbie Barlowe · Founder, SkyBase</p>
                </footer>
            </article>
        </section>

        <section class="border-b border-[#17211f]/10 bg-paper">
            <div class="mx-auto max-w-6xl px-4 py-16 sm:px-6 sm:py-20 lg:px-8">
                <h2 class="text-3xl font-bold tracking-tight sm:text-4xl">Before you start</h2>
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
                    <h2 class="mt-4 text-4xl font-bold tracking-[-0.035em] sm:text-5xl">Give SkyBase one afternoon.</h2>
                    <p class="mt-5 text-lg leading-8 text-muted">Add a subscriber, connect a router, and check the first invoice. Follow the <a class="secondary-link" href="{{ route('guide') }}">setup guide</a> or use this form to arrange a walkthrough with Abbie.</p>
                    <p class="mt-6"><a href="{{ route('auth.register') }}" class="action-primary">Start my 14-day trial</a></p>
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
