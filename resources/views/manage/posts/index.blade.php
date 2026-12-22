<x-layouts.app title="Requests">
    <form method="GET" class="card mb-6 grid gap-3 sm:grid-cols-[1fr_auto_auto_auto] sm:items-end">
        <div>
            <label for="q" class="block text-sm font-medium">Title contains</label>
            <input id="q" name="q" type="search" value="{{ request('q') }}" maxlength="100" class="field-input">
        </div>
        <div>
            <label for="moderation" class="block text-sm font-medium">Moderation</label>
            <select id="moderation" name="moderation" class="field-input">
                <option value="">Any</option>
                @foreach (\App\Enums\Moderation::cases() as $case)
                    <option value="{{ $case->value }}" @selected(request('moderation') === $case->value)>{{ $case->label() }}</option>
                @endforeach
            </select>
        </div>
        <div>
            <label for="status" class="block text-sm font-medium">Status</label>
            <select id="status" name="status" class="field-input">
                <option value="">Any</option>
                @foreach (\App\Enums\PostStatus::cases() as $case)
                    <option value="{{ $case->value }}" @selected(request('status') === $case->value)>{{ $case->label() }}</option>
                @endforeach
            </select>
        </div>
        <button class="btn-secondary">Filter</button>
    </form>
    <section class="card">
        @if ($posts->isEmpty())
            <p>No requests match.</p>
        @else
            <ul class="divide-y divide-zinc-200 dark:divide-zinc-700">
                @foreach ($posts as $post)
                    <li class="flex flex-wrap items-center gap-3 py-3">
                        <div class="min-w-0 flex-1">
                            <a class="link break-words" href="{{ route('manage.posts.show', [$workspace->slug, $post->id]) }}">#{{ $post->id }} {{ $post->title }}</a>
                            <p class="text-sm text-zinc-600 dark:text-zinc-400">{{ $post->board->title }} · {{ $post->moderation->label() }} · {{ trans_choice(':count vote|:count votes', $post->votes_count) }} @if ($post->duplicate_of)· duplicate of #{{ $post->duplicate_of }}@endif</p>
                        </div>
                        <x-status-badge :status="$post->status" />
                    </li>
                @endforeach
            </ul>
            <div class="mt-4">{{ $posts->links() }}</div>
        @endif
    </section>
</x-layouts.app>
