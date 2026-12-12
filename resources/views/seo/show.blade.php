@extends('layouts.layout')

@section('title', $page['title'])
@section('meta_description', $page['meta_description'])
@section('og_title', $page['title'])
@section('og_description', $page['meta_description'])
@section('og_url', route($page['route']))
@section('body_class', 'bg-paper text-ink')

@section('content')
    <main>
        <section class="border-b border-[#17211f]/10 bg-paper">
            <div class="mx-auto grid max-w-6xl gap-12 px-4 py-16 sm:px-6 sm:py-20 lg:grid-cols-[0.9fr_1.1fr] lg:items-center lg:px-8 lg:py-24">
                <div>
                    <p class="text-sm font-semibold uppercase tracking-wider text-accent">{{ $page['eyebrow'] }}</p>
                    <h1 class="mt-5 text-5xl font-bold leading-[1.02] tracking-[-0.05em] sm:text-6xl">
                        {{ $page['headline'] }}
                    </h1>
                    <p class="mt-7 max-w-2xl text-lg leading-8 text-muted">{{ $page['intro'] }}</p>

                    <div class="mt-9 flex flex-col gap-3 sm:flex-row">
                        <a href="{{ route('home') }}#guided-setup" class="action-primary">
                            Book a guided setup
                            <span class="ml-2" aria-hidden="true">→</span>
                        </a>
                        <a href="{{ route('pricing') }}" class="inline-flex items-center justify-center rounded-xl border border-brand/20 bg-white px-6 py-3.5 font-semibold text-brand transition hover:border-brand/40 focus:outline-none focus:ring-2 focus:ring-brand-focus focus:ring-offset-2 motion-reduce:transition-none">
                            See pricing
                        </a>
                    </div>
                    <p class="mt-4 text-sm font-medium text-muted">Free for up to 40 subscribers.</p>
                </div>

                <dl class="border-t border-rule">
                    @foreach ($page['highlights'] as $highlight)
                        <div class="border-b border-rule py-4">
                            <dt class="font-semibold">{{ $highlight['title'] }}</dt>
                            <dd class="mt-1 leading-7 text-muted">{{ $highlight['copy'] }}</dd>
                        </div>
                    @endforeach
                </dl>
            </div>
        </section>

        <section class="border-b border-[#17211f]/10">
            <div class="mx-auto grid max-w-6xl gap-10 px-4 py-16 sm:px-6 sm:py-20 lg:grid-cols-[0.75fr_1.25fr] lg:px-8 lg:py-24">
                <div>
                    <p class="text-sm font-semibold uppercase tracking-wider text-accent">Overview</p>
                    <h2 class="mt-4 text-4xl font-bold tracking-[-0.035em] sm:text-5xl">{{ $page['summary_title'] }}</h2>
                </div>
                <p class="text-lg leading-8 text-muted lg:pt-9">{{ $page['summary'] }}</p>
            </div>
        </section>

        <section class="border-b border-[#17211f]/10 bg-brand text-white">
            <div class="mx-auto max-w-6xl px-4 py-16 sm:px-6 sm:py-20 lg:px-8 lg:py-24">
                <p class="text-sm font-semibold uppercase tracking-wider text-blue-200">A connected workflow</p>
                <h2 class="mt-4 max-w-3xl text-4xl font-bold tracking-[-0.035em] sm:text-5xl">{{ $page['workflow_title'] }}</h2>

                <div class="mt-12 grid gap-px overflow-hidden rounded-xl border border-white/15 bg-white/15 lg:grid-cols-3">
                    @foreach($page['workflow'] as $workflowStep)
                        <article class="bg-brand p-6 sm:p-8">
                            <p class="text-sm font-semibold text-blue-200">{{ $workflowStep['number'] }}</p>
                            <h3 class="mt-5 text-2xl font-semibold">{{ $workflowStep['title'] }}</h3>
                            <p class="mt-4 leading-7 text-teal-50/70">{{ $workflowStep['copy'] }}</p>
                        </article>
                    @endforeach
                </div>
            </div>
        </section>

        <section class="border-b border-[#17211f]/10 bg-paper">
            <div class="mx-auto max-w-6xl px-4 py-16 sm:px-6 sm:py-20 lg:px-8 lg:py-24">
                <div class="max-w-3xl">
                    <p class="text-sm font-semibold uppercase tracking-wider text-accent">Common questions</p>
                    <h2 class="mt-4 text-4xl font-bold tracking-[-0.035em] sm:text-5xl">Common questions</h2>
                </div>

                <div class="mt-12 divide-y divide-[#17211f]/10 border-y border-[#17211f]/10">
                    @foreach($page['faqs'] as $faq)
                        <article class="grid gap-3 py-7 md:grid-cols-[0.8fr_1.2fr]">
                            <h3 class="text-xl font-semibold">{{ $faq['question'] }}</h3>
                            <p class="leading-7 text-muted">{{ $faq['answer'] }}</p>
                        </article>
                    @endforeach
                </div>
            </div>
        </section>

        <section>
            <div class="mx-auto grid max-w-6xl gap-10 px-4 py-16 sm:px-6 sm:py-20 lg:grid-cols-[0.85fr_1.15fr] lg:px-8 lg:py-24">
                <div>
                    <p class="text-sm font-semibold uppercase tracking-wider text-accent">Explore SkyBase</p>
                    <h2 class="mt-4 text-4xl font-bold tracking-[-0.035em]">Keep looking. Make a good decision.</h2>
                    <p class="mt-5 leading-7 text-muted">See how the customer, business, and network parts of the platform work together.</p>
                </div>

                <div class="divide-y divide-[#17211f]/10 border-y border-[#17211f]/10">
                    @foreach($relatedPages as $relatedPage)
                        <a href="{{ route($relatedPage['route']) }}" class="group block py-6 focus:outline-none focus:ring-2 focus:ring-brand-focus focus:ring-offset-4">
                            <p class="text-sm font-semibold uppercase tracking-[0.16em] text-accent">{{ $relatedPage['eyebrow'] }}</p>
                            <p class="mt-2 flex items-center justify-between gap-5 text-xl font-semibold">
                                <span>{{ $relatedPage['headline'] }}</span>
                                <span class="transition group-hover:translate-x-1 motion-reduce:transition-none" aria-hidden="true">→</span>
                            </p>
                        </a>
                    @endforeach
                    <a href="{{ route('features') }}" class="group block py-6 focus:outline-none focus:ring-2 focus:ring-brand-focus focus:ring-offset-4">
                        <p class="text-sm font-semibold uppercase tracking-[0.16em] text-accent">All features</p>
                        <p class="mt-2 flex items-center justify-between gap-5 text-xl font-semibold">
                            <span>Explore the complete SkyBase feature set.</span>
                            <span class="transition group-hover:translate-x-1 motion-reduce:transition-none" aria-hidden="true">→</span>
                        </p>
                    </a>
                </div>
            </div>
        </section>
    </main>
@endsection
