<x-layouts.app title="Boards">
    <div class="mb-6 flex flex-wrap items-center gap-3">
        <a href="{{ route('manage.boards.create', $workspace->slug) }}" class="btn-primary">New board</a>
        <p class="text-sm text-zinc-600 dark:text-zinc-400">
            Answered within 7 days (last 90 days): <strong>{{ $response['answered'] }} of {{ $response['total'] }}</strong> approved requests got a public status note or team reply.
        </p>
    </div>
    <section class="card" aria-labelledby="boards-heading">
        <h2 id="boards-heading" class="mb-4 text-lg font-semibold">Boards in this workspace</h2>
        @if ($boards->isEmpty())
            <p>No boards yet. Create one to start collecting requests.</p>
        @else
            <ul class="divide-y divide-zinc-200 dark:divide-zinc-700">
                @foreach ($boards as $board)
                    <li class="flex flex-wrap items-center gap-3 py-3">
                        <div class="min-w-0 flex-1">
                            <a class="link break-words" href="{{ route('manage.boards.edit', [$workspace->slug, $board->id]) }}">{{ $board->title }}</a>
                            <p class="text-sm text-zinc-600 dark:text-zinc-400">/b/{{ $board->slug }} · {{ $board->enabled ? 'Public' : 'Disabled' }} · {{ $board->public_count }} public · {{ $board->pending_count }} waiting for review</p>
                        </div>
                        @if ($board->enabled)
                            <a class="btn-secondary" href="{{ route('boards.show', $board->slug) }}">View public board</a>
                        @endif
                    </li>
                @endforeach
            </ul>
        @endif
    </section>
</x-layouts.app>
