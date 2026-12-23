@props(['title' => null, 'board' => null])
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="referrer" content="strict-origin-when-cross-origin">
    @if ($board?->isPrivate())
        <meta name="robots" content="noindex, nofollow">
    @endif
    <title>{{ $title ? $title.' · ' : '' }}{{ $board ? $board->title.' · ' : '' }}{{ config('app.name') }}</title>
    <x-theme-script />
    <x-assets />
</head>
<body class="min-h-screen bg-zinc-50 text-zinc-900 antialiased dark:bg-zinc-900 dark:text-zinc-100">
    <a href="#main" class="sr-only focus:not-sr-only focus:absolute focus:left-2 focus:top-2 focus:z-50 focus:rounded focus:bg-white focus:px-3 focus:py-2 focus:text-zinc-900">Skip to main content</a>
    <header class="border-b border-zinc-200 bg-white dark:border-zinc-700 dark:bg-zinc-800">
        <div class="mx-auto flex max-w-4xl flex-wrap items-center gap-3 px-4 py-3">
            <a href="{{ route('home') }}" class="mr-auto font-semibold">{{ config('app.name') }}</a>
            <nav aria-label="Account" class="flex items-center gap-4 text-sm">
                @auth
                    <a href="{{ route('dashboard') }}" class="hover:underline">Dashboard</a>
                    <form method="POST" action="{{ route('logout') }}">@csrf<button class="hover:underline">Sign out</button></form>
                @else
                    <a href="{{ route('login') }}" class="hover:underline">Sign in</a>
                    @if (app(\App\Support\Settings::class)->registrationMode() === 'open')
                        <a href="{{ route('register') }}" class="hover:underline">Create an account</a>
                    @endif
                @endauth
            </nav>
        </div>
        @if ($board)
            <div class="mx-auto max-w-4xl px-4 pb-3">
                @if ($board->isPrivate())
                    <p class="mb-2 text-sm text-zinc-600 dark:text-zinc-400">Private board: only the team and invited people can see it.</p>
                @endif
                <nav aria-label="Board" class="flex flex-wrap gap-1 text-sm">
                    @foreach ([['Requests', route('boards.show', $board->slug), request()->routeIs('boards.show', 'posts.show')], ['Roadmap', route('boards.roadmap', $board->slug), request()->routeIs('boards.roadmap')], ['Changelog', route('boards.changelog', $board->slug), request()->routeIs('boards.changelog', 'boards.release')]] as [$label, $href, $active])
                        <a href="{{ $href }}" class="rounded px-3 py-2 {{ $active ? 'bg-zinc-100 font-semibold dark:bg-zinc-700' : 'hover:bg-zinc-50 dark:hover:bg-zinc-700' }}" @if ($active) aria-current="page" @endif>{{ $label }}</a>
                    @endforeach
                </nav>
            </div>
        @endif
    </header>
    <main id="main" class="mx-auto max-w-4xl px-4 py-6">
        @if ($title)
            <h1 class="mb-4 text-2xl font-semibold break-words">{{ $title }}</h1>
        @endif
        <x-status />
        {{ $slot }}
    </main>
</body>
</html>
