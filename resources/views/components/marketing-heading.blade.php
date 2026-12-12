@props(['title', 'intro'])

<header class="bg-[#f4f8fc]">
    <div class="mx-auto max-w-6xl px-4 py-12 sm:px-6 sm:py-16 lg:px-8">
        <h1 class="page-title">{{ $title }}</h1>
        <p class="mt-5 max-w-2xl text-lg leading-relaxed text-muted">{{ $intro }}</p>
        @if ($slot->isNotEmpty())
            <div class="mt-6 flex flex-wrap items-center gap-6">{{ $slot }}</div>
        @endif
    </div>
</header>
