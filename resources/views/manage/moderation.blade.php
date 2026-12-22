<x-layouts.app title="Moderation">
    <section class="card mb-6" aria-labelledby="pending-posts">
        <h2 id="pending-posts" class="mb-4 text-lg font-semibold">{{ trans_choice(':count request waiting|:count requests waiting', $posts->count()) }}</h2>
        @if ($posts->isEmpty())
            <p>Nothing to review.</p>
        @else
            <ul class="divide-y divide-zinc-200 dark:divide-zinc-700">
                @foreach ($posts as $post)
                    <li class="py-4">
                        <p class="text-sm text-zinc-600 dark:text-zinc-400">{{ $post->board->title }} · {{ $post->author?->name ?? 'Former user' }} · {{ $post->created_at->toDayDateTimeString() }} @if ($post->category)· {{ $post->category->name }}@endif</p>
                        <h3 class="font-semibold break-words"><a class="link" href="{{ route('manage.posts.show', [$workspace->slug, $post->id]) }}">#{{ $post->id }} {{ $post->title }}</a></h3>
                        <p class="mt-1 whitespace-pre-line break-words">{{ \Illuminate\Support\Str::limit($post->body, 400) }}</p>
                        <div class="mt-3 flex flex-wrap items-end gap-2">
                            <form method="POST" action="{{ route('manage.posts.update', [$workspace->slug, $post->id]) }}">
                                @csrf @method('PATCH')
                                <input type="hidden" name="action" value="moderate"><input type="hidden" name="moderation" value="approved"><input type="hidden" name="return" value="queue">
                                <button class="btn-primary">Approve<span class="sr-only"> #{{ $post->id }}</span></button>
                            </form>
                            <form method="POST" action="{{ route('manage.posts.update', [$workspace->slug, $post->id]) }}" class="flex flex-wrap items-end gap-2">
                                @csrf @method('PATCH')
                                <input type="hidden" name="action" value="moderate"><input type="hidden" name="moderation" value="hidden"><input type="hidden" name="return" value="queue">
                                <div>
                                    <label for="reason-{{ $post->id }}" class="block text-sm font-medium">Reason for hiding</label>
                                    <input id="reason-{{ $post->id }}" name="reason" required maxlength="500" class="field-input">
                                </div>
                                <button class="btn-secondary">Hide<span class="sr-only"> #{{ $post->id }}</span></button>
                            </form>
                            <a class="btn-secondary" href="{{ route('manage.posts.show', [$workspace->slug, $post->id]) }}#duplicate">Mark as duplicate…</a>
                        </div>
                    </li>
                @endforeach
            </ul>
        @endif
    </section>

    <section class="card" aria-labelledby="pending-comments">
        <h2 id="pending-comments" class="mb-4 text-lg font-semibold">{{ trans_choice(':count comment waiting|:count comments waiting', $comments->count()) }}</h2>
        @if ($comments->isEmpty())
            <p>Nothing to review.</p>
        @else
            <ul class="divide-y divide-zinc-200 dark:divide-zinc-700">
                @foreach ($comments as $comment)
                    <li class="py-4">
                        <p class="text-sm text-zinc-600 dark:text-zinc-400">On <a class="link" href="{{ route('manage.posts.show', [$workspace->slug, $comment->post_id]) }}">#{{ $comment->post_id }} {{ $comment->post->title }}</a> · {{ $comment->author?->name ?? 'Former user' }}</p>
                        <p class="mt-1 whitespace-pre-line break-words">{{ $comment->body }}</p>
                        @include('manage.partials.comment-actions', ['comment' => $comment, 'return' => 'queue'])
                    </li>
                @endforeach
            </ul>
        @endif
    </section>
</x-layouts.app>
