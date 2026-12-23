<x-layouts.public title="Feedback boards">
    <p class="mb-6 text-zinc-700 dark:text-zinc-300">Search existing requests, vote for the ones you need and follow what ships.</p>
    @if ($boards->isEmpty())
        <div class="card"><p>No public boards yet.</p></div>
    @else
        <ul class="grid gap-4 sm:grid-cols-2">
            @foreach ($boards as $board)
                <li class="card">
                    <h2 class="text-lg font-semibold break-words"><a class="link" href="{{ route('boards.show', $board->slug) }}">{{ $board->title }}</a>
                        @if ($board->isPrivate())<span class="ml-1 rounded bg-zinc-200 px-1.5 py-0.5 align-middle text-xs font-medium text-zinc-800 dark:bg-zinc-700 dark:text-zinc-100">Private</span>@endif
                    </h2>
                    @if ($board->description)
                        <p class="mt-1 text-sm text-zinc-600 dark:text-zinc-400 break-words">{{ \Illuminate\Support\Str::limit($board->description, 160) }}</p>
                    @endif
                    <p class="mt-2 text-sm">{{ trans_choice(':count request|:count requests', $board->posts_count) }}</p>
                </li>
            @endforeach
        </ul>
    @endif
    @guest
        <p class="mt-6 text-sm"><a class="link" href="{{ route('login') }}">Sign in</a> to post requests, comment and vote.</p>
    @endguest
</x-layouts.public>
