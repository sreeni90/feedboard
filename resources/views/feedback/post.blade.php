<x-layouts.public :board="$board" :title="$post->title">
    <article class="card mb-6">
        <p class="mb-3 flex flex-wrap items-center gap-2 text-sm text-zinc-600 dark:text-zinc-400">
            <x-status-badge :status="$post->status" />
            @if ($post->category)<span>{{ $post->category->name }}</span>@endif
            <span>by {{ $post->author?->name ?? 'Former user' }}</span>
            <span>{{ $post->created_at->toFormattedDateString() }}</span>
        </p>
        @if ($canonical)
            <p class="mb-3 rounded-md border border-sky-300 bg-sky-50 p-3 text-sm text-sky-900 dark:border-sky-700 dark:bg-sky-950 dark:text-sky-100">
                This request is a duplicate of <a class="link" href="{{ route('posts.show', [$canonical->board->slug, $canonical->id]) }}">{{ $canonical->title }}</a>. Votes here are counted separately.
            </p>
        @endif
        <div class="whitespace-pre-line break-words">{{ $post->body }}</div>

        <div class="mt-4 flex flex-wrap items-center gap-3">
            <p class="text-lg font-semibold" id="vote-total">{{ trans_choice(':count vote|:count votes', $votes) }}</p>
            @auth
                @if (auth()->user()->hasVerifiedEmail())
                    <form method="POST" action="{{ route($hasVoted ? 'votes.destroy' : 'votes.update', $post->id) }}">
                        @csrf
                        @method($hasVoted ? 'DELETE' : 'PUT')
                        <button class="{{ $hasVoted ? 'btn-secondary' : 'btn-primary' }}" aria-pressed="{{ $hasVoted ? 'true' : 'false' }}">{{ $hasVoted ? 'Remove my vote' : 'Vote for this' }}</button>
                    </form>
                @endif
            @else
                <a class="link" href="{{ route('login') }}">Sign in to vote</a>
            @endauth
        </div>
    </article>

    @include('feedback.partials.follow', ['board' => $board, 'post' => $post, 'following' => $following])

    @if ($releases->isNotEmpty())
        <section aria-labelledby="released-heading" class="card mb-6">
            <h2 id="released-heading" class="mb-2 text-lg font-semibold">Released in</h2>
            <ul class="list-disc pl-5">
                @foreach ($releases as $release)
                    <li><a class="link" href="{{ route('boards.release', [$board->slug, $release->slug]) }}">{{ $release->title }}</a> · {{ $release->published_on->toFormattedDateString() }}</li>
                @endforeach
            </ul>
        </section>
    @endif

    @if ($updates->isNotEmpty())
        <section aria-labelledby="updates-heading" class="card mb-6">
            <h2 id="updates-heading" class="mb-2 text-lg font-semibold">Updates from the team</h2>
            <ol class="grid gap-3">
                @foreach ($updates as $event)
                    <li>
                        <p class="text-sm text-zinc-600 dark:text-zinc-400">{{ $event->changed_at->toFormattedDateString() }}: moved to <x-status-badge :status="$event->new_status" /></p>
                        @if ($event->explanation)<p class="mt-1 whitespace-pre-line break-words">{{ $event->explanation }}</p>@endif
                    </li>
                @endforeach
            </ol>
        </section>
    @endif

    <section aria-labelledby="comments-heading" class="card">
        <h2 id="comments-heading" class="mb-3 text-lg font-semibold">{{ trans_choice(':count comment|:count comments', $comments->count()) }}</h2>
        @if ($comments->isNotEmpty())
            <ul class="mb-6 divide-y divide-zinc-200 dark:divide-zinc-700">
                @foreach ($comments as $comment)
                    <li class="py-3">
                        <p class="text-sm font-semibold">{{ $comment->authorName() }}
                            @if ($comment->by_team)<span class="ml-1 rounded bg-indigo-100 px-1.5 py-0.5 text-xs text-indigo-900 dark:bg-indigo-900 dark:text-indigo-100">Team</span>@endif
                            <span class="font-normal text-zinc-600 dark:text-zinc-400">· {{ $comment->created_at->toFormattedDateString() }}</span>
                        </p>
                        <p class="mt-1 whitespace-pre-line break-words">{{ $comment->body }}</p>
                    </li>
                @endforeach
            </ul>
        @endif
        @auth
            @if (auth()->user()->hasVerifiedEmail())
                <form method="POST" action="{{ route('comments.store', $post->id) }}">
                    @csrf
                    <input type="hidden" name="submission_key" value="{{ $submissionKey }}">
                    <label for="comment-body" class="block text-sm font-medium">Add a comment</label>
                    <textarea id="comment-body" name="body" rows="3" required maxlength="3000" class="field-input" @error('body') aria-invalid="true" aria-describedby="comment-body-error" @enderror>{{ old('body') }}</textarea>
                    @error('body')<p id="comment-body-error" role="alert" class="mt-1 text-sm text-red-700 dark:text-red-300">{{ $message }}</p>@enderror
                    <p class="mt-1 text-sm text-zinc-600 dark:text-zinc-400">Comments appear after review.</p>
                    <button class="btn-secondary mt-3">Post comment</button>
                </form>
            @endif
        @else
            <p><a class="link" href="{{ route('login') }}">Sign in</a> to comment.</p>
        @endauth
    </section>
</x-layouts.public>
