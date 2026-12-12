@php
    $isHomePage = request()->is('/');
    $canonicalUrl = rtrim(config('app.url'), '/').($isHomePage ? '' : '/'.request()->path());
    $isFeaturesPage = request()->is('features');
    $isPricingPage = request()->is('pricing');
    $isContactPage = request()->is('contact');
    $isChangelogPage = request()->is('changelog');

    $navigationLinks = [
        ['label' => 'Features', 'url' => url('/features'), 'active' => $isFeaturesPage],
        ['label' => 'Pricing', 'url' => url('/pricing'), 'active' => $isPricingPage],
        ['label' => 'API Docs', 'url' => route('api-docs'), 'active' => request()->routeIs('api-docs')],
        ['label' => 'Guide', 'url' => route('guide'), 'active' => request()->routeIs('guide')],
        ['label' => 'Changelog', 'url' => route('changelog'), 'active' => $isChangelogPage],
        ['label' => 'Contact', 'url' => route('contact.show'), 'active' => $isContactPage],
    ];
@endphp
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="description" content="@yield('meta_description', 'SkyBase Cloud - Cloud operations for MikroTik ISPs.')">
    <meta name="author" content="SkyBase Cloud">

    <meta property="og:title" content="@yield('og_title', 'SkyBase Cloud')">
    <meta property="og:description" content="@yield('og_description', 'SkyBase Cloud - Cloud operations for MikroTik ISPs.')">
    <meta property="og:type" content="website">
    <meta property="og:url" content="{{ $canonicalUrl }}">
    <meta property="og:image" content="@yield('og_image', asset('assets/images/logo/logo-black-big.png'))">
    <meta property="og:site_name" content="SkyBase Cloud">

    <link rel="canonical" href="{{ $canonicalUrl }}">

    <title>@yield('title', 'SkyBase Cloud')</title>

    <link rel="preload" href="{{ Vite::asset('resources/css/fonts/manrope-latin.woff2') }}" as="font" type="font/woff2" crossorigin>

    <style>
        [x-cloak] {
            display: none !important;
        }
    </style>

    @vite(['resources/css/marketing.css', 'resources/js/marketing.js'])
    @stack('styles')
</head>
<body data-marketing-page="{{ request()->route()?->getName() }}" data-lead-submitted="{{ session('demo_request_success') ? 'guided_setup' : (session('contact_success') ? 'contact' : '') }}" class="@yield('body_class', 'bg-[#fffdf8] text-[#17211f]')">
    <x-marketing-nav :navigation-links="$navigationLinks" />

    @yield('content')

    <x-marketing-footer />

    @stack('scripts')
</body>
</html>
