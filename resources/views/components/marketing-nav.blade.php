@props(['navigationLinks'])

<nav
    x-data="{ mobileMenuOpen: false }"
    x-on:keydown.escape.window="mobileMenuOpen = false"
    class="relative z-50 border-b border-b-rule bg-paper"
    aria-label="Primary navigation"
>
    <div class="mx-auto max-w-6xl px-4 sm:px-6 lg:px-8">
        <div class="flex min-h-16 items-center justify-between gap-5">
            <a href="{{ route('home') }}" class="flex items-center focus:outline-none focus:ring-2 focus:ring-accent focus:ring-offset-4" aria-label="SkyBase Cloud home">
                <img src="{{ asset('assets/images/logo/logo-black.png') }}" width="300" height="75" class="h-9 w-auto" alt="SkyBase Cloud">
            </a>

            <div class="hidden items-center gap-7 lg:flex">
                @foreach($navigationLinks as $navigationLink)
                    <a
                        href="{{ $navigationLink['url'] }}"
                        @class([
                            'border-b-2 py-2 text-sm font-semibold transition focus:outline-none focus:ring-2 focus:ring-accent focus:ring-offset-4 motion-reduce:transition-none',
                            'border-accent text-ink' => $navigationLink['active'],
                            'border-transparent text-muted hover:text-accent' => ! $navigationLink['active'],
                        ])
                    >
                        {{ $navigationLink['label'] }}
                    </a>
                @endforeach
            </div>

            <div class="flex items-center gap-2">
                <a href="{{ auth()->check() ? route('home') : route('auth.login') }}" class="hidden px-3 py-2.5 text-sm font-semibold text-muted transition hover:text-accent focus:outline-none focus:ring-2 focus:ring-accent focus:ring-offset-2 lg:inline-flex motion-reduce:transition-none">{{ auth()->check() ? 'Workspace' : 'Log in' }}</a>
                <a href="{{ route('auth.register') }}" class="action-primary text-sm">Try SkyBase</a>
                <button
                    type="button"
                    class="inline-flex h-11 w-11 items-center justify-center rounded-xl border border-[#17211f]/15 bg-white text-ink transition hover:border-[#17211f]/30 focus:outline-none focus:ring-2 focus:ring-accent focus:ring-offset-2 lg:hidden motion-reduce:transition-none"
                    x-on:click="mobileMenuOpen = ! mobileMenuOpen"
                    x-bind:aria-expanded="mobileMenuOpen.toString()"
                    aria-controls="mobile-navigation"
                    aria-label="Toggle navigation menu"
                >
                    <svg x-show="! mobileMenuOpen" xmlns="http://www.w3.org/2000/svg" class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.9" aria-hidden="true">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M4 7h16M4 12h16M4 17h16" />
                    </svg>
                    <svg x-show="mobileMenuOpen" x-cloak xmlns="http://www.w3.org/2000/svg" class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.9" aria-hidden="true">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M6 6l12 12M18 6 6 18" />
                    </svg>
                </button>
            </div>
        </div>

        <div
            id="mobile-navigation"
            x-show="mobileMenuOpen"
            x-cloak
            x-transition:enter="transition ease-out duration-200"
            x-transition:enter-start="opacity-0 -translate-y-2"
            x-transition:enter-end="opacity-100 translate-y-0"
            x-transition:leave="transition ease-in duration-150"
            x-transition:leave-start="opacity-100 translate-y-0"
            x-transition:leave-end="opacity-0 -translate-y-2"
            x-on:click.outside="mobileMenuOpen = false"
            class="pb-4 lg:hidden"
        >
            <div class="rounded-xl border border-[#17211f]/15 bg-white p-3">
                <div class="grid gap-1">
                    @foreach($navigationLinks as $navigationLink)
                        <a
                            x-on:click="mobileMenuOpen = false"
                            href="{{ $navigationLink['url'] }}"
                            @class([
                                'rounded-lg px-4 py-3 text-sm font-semibold transition focus:outline-none focus:ring-2 focus:ring-accent motion-reduce:transition-none',
                                'bg-brand text-white' => $navigationLink['active'],
                                'text-muted hover:bg-paper hover:text-accent' => ! $navigationLink['active'],
                            ])
                        >
                            {{ $navigationLink['label'] }}
                        </a>
                    @endforeach
                </div>
                <div class="mt-3 grid grid-cols-2 gap-3 border-t border-[#17211f]/10 pt-3">
                    <a x-on:click="mobileMenuOpen = false" href="{{ auth()->check() ? route('home') : route('auth.login') }}" class="inline-flex items-center justify-center rounded-xl border border-[#17211f]/15 px-4 py-3 text-sm font-semibold text-ink">{{ auth()->check() ? 'Workspace' : 'Log in' }}</a>
                    <a x-on:click="mobileMenuOpen = false" href="{{ route('auth.register') }}" class="action-primary text-sm">Try SkyBase</a>
                </div>
            </div>
        </div>
    </div>
</nav>
