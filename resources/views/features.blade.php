@extends('layouts.layout')

@section('title', 'SkyBase Features | ISP Management Platform')
@section('meta_description', 'Discover the powerful features of SkyBase, the modern ISP management platform designed for WISPs and fiber providers. Automate billing, manage subscribers, integrate with MikroTik, and scale your network operations.')
@section('meta_keywords', 'ISP management features, WISP software features, MikroTik billing, subscriber management, automated billing, network provisioning')
@section('og_title', 'SkyBase Features | ISP Management Platform')
@section('og_description', 'Discover the powerful features of SkyBase, the modern ISP management platform designed for WISPs and fiber providers.')
@section('og_url', url('/features'))
@section('body_class', 'bg-paper text-slate-950')

@section('content')
    <main>
        <x-marketing-heading title="SkyBase features" intro="Find tools for subscriber accounts, billing, network access, and support.">
            <a class="action-primary" href="{{ route('auth.register') }}">Start a free trial</a>
            <a class="secondary-link" href="{{ route('pricing') }}">Compare plans →</a>
        </x-marketing-heading>

        @php
            $features = [
                'Subscriber Management' => ['Complete customer profiles', 'Service and plan management', 'Account status automation', 'Subscriber activity history', 'Search and filtering tools'],
                'Automated Billing' => ['Automated invoice generation', 'Flexible billing cycles', 'Payment tracking', 'Service suspension automation', 'Usage-based billing support'],
                'MikroTik Integration' => ['PPPoE authentication', 'Hotspot authentication', 'RADIUS integration', 'Automated service activation', 'Device synchronization'],
                'Network Provisioning' => ['Automated service activation', 'Network device provisioning', 'Subscriber bandwidth control', 'Service plan assignment', 'Device automation workflows'],
                'Customer Self-Service Portal' => ['Invoice and payment access', 'Service status monitoring', 'Support ticket creation', 'Account profile management', 'Usage visibility'],
                'Support Ticketing System' => ['Ticket creation and tracking', 'Staff assignment', 'Customer communication threads', 'Status updates', 'Service issue tracking'],
                'Automation & Workflows' => ['Billing-triggered automation', 'Service activation workflows', 'Account suspension rules', 'Scheduled operations', 'Event-based triggers'],
                'Reports & Analytics' => ['Revenue reporting', 'Subscriber growth metrics', 'Service performance insights', 'Operational dashboards', 'Exportable reports'],
            ];
        @endphp

        <div class="mx-auto max-w-6xl px-4 pb-16 sm:px-6 lg:px-8">
            @foreach ($features as $title => $details)
                <section class="grid gap-5 border-b border-rule py-8 md:grid-cols-[1fr_2fr]">
                    <h2 class="text-3xl">{{ $title }}</h2>
                    <ul class="grid list-disc gap-x-8 gap-y-2 pl-5 text-muted marker:text-accent sm:grid-cols-2">
                        @foreach ($details as $detail)
                            <li>{{ $detail }}</li>
                        @endforeach
                    </ul>
                </section>
            @endforeach
            <a class="secondary-link mt-8 inline-block" href="{{ route('guide') }}">Walk through your first subscriber setup →</a>
        </div>
    </main>
@endsection
