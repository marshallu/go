<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>{{ isset($title) ? $title . ' — GoMarshall' : 'GoMarshall' }}</title>
    <link rel="preconnect" href="https://fonts.bunny.net">
    <link href="https://fonts.bunny.net/css?family=inter:400,500,600,700|jetbrains-mono:400,500&display=swap" rel="stylesheet" />
    @vite('resources/css/app.css')
    @livewireStyles
    @fluxAppearance
</head>
<body class="min-h-screen font-sans bg-zinc-50 text-zinc-900 antialiased dark:bg-zinc-950 dark:text-zinc-100">
    <flux:header container sticky class="border-t-[3px] border-t-[#00B140] border-b border-zinc-200/80 bg-white/90 backdrop-blur-md dark:border-zinc-800 dark:bg-zinc-900/90">
        <a href="{{ route('urls.create') }}" class="flex items-center gap-3 mr-6 group focus:outline-hidden">
            <x-marshall-logo class="h-7 w-auto shrink-0 transition-transform duration-150 group-hover:scale-[1.03]" />
            <div class="flex items-baseline gap-2">
                <span class="text-base font-bold tracking-tight text-zinc-900 dark:text-white">
                    Go<span class="text-[#008A32] dark:text-[#22d363]">Marshall</span>
                </span>
                <span class="hidden sm:inline-block rounded-md bg-zinc-100 px-1.5 py-0.5 font-mono text-[11px] font-medium text-zinc-500 dark:bg-zinc-800 dark:text-zinc-400">
                    go.marshall.edu
                </span>
            </div>
        </a>

        <flux:navbar class="-mb-px hidden md:flex">
            <flux:navbar.item
                href="{{ route('urls.create') }}"
                icon="link"
                :current="request()->routeIs('urls.create')"
            >
                Shorten URL
            </flux:navbar.item>
            <flux:navbar.item
                href="{{ route('urls.index') }}"
                icon="squares-2x2"
                :current="request()->routeIs('urls.index')"
            >
                @can('super-admin')
                    All Links
                @else
                    My Links
                @endcan
            </flux:navbar.item>
        </flux:navbar>

        <flux:spacer />

        <div class="flex items-center gap-2 sm:gap-3">
            <flux:tooltip content="Toggle light / dark mode">
                <flux:button
                    x-data
                    x-on:click="$flux.dark = ! $flux.dark"
                    variant="subtle"
                    square
                    size="sm"
                    aria-label="Toggle color mode"
                >
                    <flux:icon.sun variant="mini" class="hidden dark:block" />
                    <flux:icon.moon variant="mini" class="block dark:hidden" />
                </flux:button>
            </flux:tooltip>

            @auth
                <div class="hidden sm:flex items-center gap-2.5 pl-2 border-l border-zinc-200 dark:border-zinc-800">
                    <div class="flex size-7 items-center justify-center rounded-full bg-emerald-100 text-xs font-semibold text-emerald-800 dark:bg-emerald-500/20 dark:text-emerald-300">
                        {{ collect(explode(' ', auth()->user()->name ?: auth()->user()->email))->filter()->take(2)->map(fn ($part) => strtoupper(substr($part, 0, 1)))->implode('') }}
                    </div>
                    <div class="hidden lg:flex flex-col leading-tight">
                        <div class="flex items-center gap-1.5">
                            <span class="text-xs font-medium text-zinc-800 dark:text-zinc-100">{{ auth()->user()->name }}</span>
                            @can('super-admin')
                                <flux:badge size="sm" color="green">Admin</flux:badge>
                            @endcan
                        </div>
                        <span class="text-[11px] text-zinc-500 dark:text-zinc-400">{{ auth()->user()->email }}</span>
                    </div>
                </div>
            @endauth
        </div>
    </flux:header>

    <flux:main container class="py-6 sm:py-8 pb-20">
        <nav class="mb-6 grid grid-cols-2 gap-1.5 rounded-xl border border-zinc-200/80 bg-white p-1 shadow-xs md:hidden dark:border-zinc-800 dark:bg-zinc-900">
            <a
                href="{{ route('urls.create') }}"
                @class([
                    'flex items-center justify-center gap-1.5 rounded-lg px-3 py-2 text-xs font-medium transition-colors',
                    'bg-emerald-50 text-[#008A32] dark:bg-emerald-500/15 dark:text-[#22d363]' => request()->routeIs('urls.create'),
                    'text-zinc-600 hover:text-zinc-900 dark:text-zinc-400 dark:hover:text-white' => ! request()->routeIs('urls.create'),
                ])
            >
                <flux:icon.link variant="micro" />
                Shorten URL
            </a>
            <a
                href="{{ route('urls.index') }}"
                @class([
                    'flex items-center justify-center gap-1.5 rounded-lg px-3 py-2 text-xs font-medium transition-colors',
                    'bg-emerald-50 text-[#008A32] dark:bg-emerald-500/15 dark:text-[#22d363]' => request()->routeIs('urls.index'),
                    'text-zinc-600 hover:text-zinc-900 dark:text-zinc-400 dark:hover:text-white' => ! request()->routeIs('urls.index'),
                ])
            >
                <flux:icon.squares-2x2 variant="micro" />
                @can('super-admin')
                    All Links
                @else
                    My Links
                @endcan
            </a>
        </nav>

        {{ $slot }}
    </flux:main>

    <flux:footer container class="border-t border-zinc-200/70 bg-white/60 dark:border-zinc-800/80 dark:bg-zinc-900/40">
        <div class="flex flex-col items-center justify-between gap-2 text-xs text-zinc-500 sm:flex-row dark:text-zinc-400">
            <span>Marshall University &middot; GoMarshall Link Shortener &amp; QR Generator</span>
            <span class="font-mono text-[11px] text-zinc-400 dark:text-zinc-500">{{ parse_url(config('app.url'), PHP_URL_HOST) ?: 'go.marshall.edu' }}</span>
        </div>
    </flux:footer>

    @persist('toast')
        <flux:toast />
    @endpersist

    @fluxScripts
    @livewireScripts
</body>
</html>
