<x-layouts.app :title="'#'.$post->id.' '.$post->title">
    <div class="grid gap-6 lg:grid-cols-[2fr_1fr]">
        <div class="grid gap-6">
            <article class="card">
                <p class="mb-3 flex flex-wrap items-center gap-2 text-sm text-zinc-600 dark:text-zinc-400">
                    <span>{{ $post->board->title }}</span>
                    <span>· {{ $post->moderation->label() }}</span>
                    <x-status-badge :status="$post->status" />
                    <span>· {{ trans_choice(':count vote|:count votes', $votes) }}</span>
                    <span>· {{ trans_choice(':count follower|:count followers', $followers) }}</span>
                    <span>· {{ $post->author?->name ?? 'Former user' }}</span>
                </p>
                @if ($post->hidden_reason)
                    <p class="mb-3 text-sm">Hidden because: {{ $post->hidden_reason }}</p>
                @endif
                <div class="whitespace-pre-line break-words">{{ $post->body }}</div>
                @if ($post->isPublic())
                    <p class="mt-4"><a class="link" href="{{ route('posts.show', [$post->board->slug, $post->id]) }}">Open the public page</a></p>
                @endif
            </article>

            <section class="card" aria-labelledby="comments-heading">
                <h2 id="comments-heading" class="mb-3 text-lg font-semibold">Comments</h2>
                @forelse ($comments as $comment)
                    <div class="border-b border-zinc-200 py-3 last:border-0 dark:border-zinc-700">
                        <p class="text-sm font-semibold">{{ $comment->authorName() }} <span class="font-normal text-zinc-600 dark:text-zinc-400">· {{ $comment->moderation->label() }}@if ($comment->by_team) · Team @endif</span></p>
                        <p class="mt-1 whitespace-pre-line break-words">{{ $comment->body }}</p>
                        @include('manage.partials.comment-actions', ['comment' => $comment, 'return' => 'post'])
                    </div>
                @empty
                    <p>No comments.</p>
                @endforelse
            </section>

            <section class="card" aria-labelledby="history-heading">
                <h2 id="history-heading" class="mb-3 text-lg font-semibold">History</h2>
                @if ($post->statusEvents->isEmpty())
                    <p>No changes yet.</p>
                @else
                    <ol class="grid gap-2 text-sm">
                        @foreach ($post->statusEvents->sortBy('id') as $event)
                            <li>
                                <span class="text-zinc-600 dark:text-zinc-400">{{ $event->changed_at->toDayDateTimeString() }}</span>
                                · {{ $event->actor?->name ?? 'Former member' }} changed {{ $event->kind }}
                                from <strong>{{ $event->old_status ?? 'none' }}</strong> to <strong>{{ $event->new_status ?? 'none' }}</strong>
                                @if ($event->explanation)<span class="block break-words">“{{ $event->explanation }}”{{ $event->public ? ' (public)' : ' (internal)' }}</span>@endif
                            </li>
                        @endforeach
                    </ol>
                @endif
            </section>
        </div>

        <aside class="grid content-start gap-6">
            <section class="card" aria-labelledby="moderate-heading">
                <h2 id="moderate-heading" class="mb-3 text-lg font-semibold">Moderation</h2>
                @foreach (\App\Enums\Moderation::cases() as $to)
                    @if ($post->moderation->canBecome($to))
                        <form method="POST" action="{{ route('manage.posts.update', [$workspace->slug, $post->id]) }}" class="mb-3">
                            @csrf @method('PATCH')
                            <input type="hidden" name="action" value="moderate"><input type="hidden" name="moderation" value="{{ $to->value }}">
                            @if ($to === \App\Enums\Moderation::Hidden)
                                <label for="hide-reason" class="block text-sm font-medium">Reason for hiding</label>
                                <input id="hide-reason" name="reason" required maxlength="500" class="field-input mb-2">
                            @endif
                            <button class="{{ $to === \App\Enums\Moderation::Approved ? 'btn-primary' : 'btn-secondary' }}">{{ $to === \App\Enums\Moderation::Approved ? 'Approve' : 'Hide' }}</button>
                        </form>
                    @endif
                @endforeach
                @error('moderation')<p role="alert" class="text-sm text-red-700 dark:text-red-300">{{ $message }}</p>@enderror
                @error('reason')<p role="alert" class="text-sm text-red-700 dark:text-red-300">{{ $message }}</p>@enderror
            </section>

            <section class="card" aria-labelledby="status-heading">
                <h2 id="status-heading" class="mb-3 text-lg font-semibold">Status</h2>
                @php($next = collect(\App\Enums\PostStatus::cases())->filter(fn ($s) => $post->status->canBecome($s)))
                @if ($post->moderation !== \App\Enums\Moderation::Approved)
                    <p class="text-sm">Approve the request before changing its status.</p>
                @elseif ($next->isNotEmpty())
                    <form method="POST" action="{{ route('manage.posts.update', [$workspace->slug, $post->id]) }}">
                        @csrf @method('PATCH')
                        <input type="hidden" name="action" value="status">
                        <label for="new-status" class="block text-sm font-medium">Move to</label>
                        <select id="new-status" name="status" class="field-input">
                            @foreach ($next as $status)<option value="{{ $status->value }}">{{ $status->label() }}</option>@endforeach
                        </select>
                        <label for="explanation" class="mt-2 block text-sm font-medium">Public explanation</label>
                        <textarea id="explanation" name="explanation" rows="3" maxlength="1000" class="field-input" aria-describedby="explanation-help">{{ old('explanation') }}</textarea>
                        <p id="explanation-help" class="mt-1 text-sm text-zinc-600 dark:text-zinc-400">Shown on the public request. Required to decline or reopen.</p>
                        <button class="btn-primary mt-3">Change status</button>
                    </form>
                @endif
                @error('status')<p role="alert" class="mt-2 text-sm text-red-700 dark:text-red-300">{{ $message }}</p>@enderror
                @error('explanation')<p role="alert" class="mt-2 text-sm text-red-700 dark:text-red-300">{{ $message }}</p>@enderror
            </section>

            @include('manage.posts.github')

            <section class="card" aria-labelledby="duplicate-heading" id="duplicate">
                <h2 id="duplicate-heading" class="mb-3 text-lg font-semibold">Duplicate</h2>
                @if ($post->canonical)
                    <p class="mb-3 text-sm">Duplicate of <a class="link" href="{{ route('manage.posts.show', [$workspace->slug, $post->canonical->id]) }}">#{{ $post->canonical->id }} {{ $post->canonical->title }}</a>. Votes are not moved.</p>
                @endif
                @if ($duplicates->isNotEmpty())
                    <p class="mb-3 text-sm">Duplicates of this request: @foreach ($duplicates as $d)<a class="link" href="{{ route('manage.posts.show', [$workspace->slug, $d->id]) }}">#{{ $d->id }}</a>@if (! $loop->last), @endif @endforeach</p>
                @endif
                <form method="POST" action="{{ route('manage.posts.update', [$workspace->slug, $post->id]) }}">
                    @csrf @method('PATCH')
                    <input type="hidden" name="action" value="duplicate">
                    <label for="duplicate-of" class="block text-sm font-medium">Canonical request</label>
                    <select id="duplicate-of" name="duplicate_of" class="field-input">
                        <option value="">Not a duplicate</option>
                        @foreach ($candidates as $candidate)
                            <option value="{{ $candidate->id }}" @selected((int) $post->duplicate_of === $candidate->id)>#{{ $candidate->id }} {{ \Illuminate\Support\Str::limit($candidate->title, 60) }} ({{ $candidate->moderation->value }})</option>
                        @endforeach
                    </select>
                    @error('duplicate_of')<p role="alert" class="mt-1 text-sm text-red-700 dark:text-red-300">{{ $message }}</p>@enderror
                    <button class="btn-secondary mt-3">Save duplicate link</button>
                </form>
            </section>
        </aside>
    </div>
</x-layouts.app>
