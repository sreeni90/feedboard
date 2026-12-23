<x-layouts.public :board="$board" :title="$board->title">
    @if ($board->description)
        <p class="mb-6 text-zinc-700 dark:text-zinc-300 break-words">{{ $board->description }}</p>
    @endif

    <form method="GET" action="{{ route('boards.show', $board->slug) }}" class="card mb-6 grid gap-3 sm:grid-cols-[1fr_auto_auto_auto] sm:items-end" role="search">
        <div>
            <label for="q" class="block text-sm font-medium">Search requests</label>
            <input id="q" name="q" type="search" value="{{ $search }}" maxlength="100" class="field-input">
        </div>
        <div>
            <label for="sort" class="block text-sm font-medium">Sort</label>
            <select id="sort" name="sort" class="field-input">
                <option value="newest" @selected($sort === 'newest')>Newest</option>
                <option value="votes" @selected($sort === 'votes')>Most votes</option>
            </select>
        </div>
        @if ($categories->isNotEmpty())
            <div>
                <label for="category" class="block text-sm font-medium">Category</label>
                <select id="category" name="category" class="field-input">
                    <option value="">All</option>
                    @foreach ($categories as $item)
                        <option value="{{ $item->slug }}" @selected($category?->id === $item->id)>{{ $item->name }}</option>
                    @endforeach
                </select>
            </div>
        @endif
        <button class="btn-secondary">Apply</button>
    </form>

    <section aria-labelledby="requests-heading" class="mb-8">
        <h2 id="requests-heading" class="mb-3 text-lg font-semibold">
            {{ $search !== '' || $category ? trans_choice(':count matching request|:count matching requests', $posts->total()) : trans_choice(':count request|:count requests', $total) }}
        </h2>
        @if ($posts->isEmpty())
            <div class="card"><p>{{ $search !== '' ? 'Nothing matches that search. You can post it as a new request below.' : 'No requests yet. Be the first to post one.' }}</p></div>
        @else
            <ul class="grid gap-3">
                @foreach ($posts as $post)
                    <li class="card flex gap-4">
                        <div class="w-16 shrink-0 text-center">
                            <p class="text-xl font-semibold" aria-label="{{ trans_choice(':count vote|:count votes', $post->votes_count) }}">{{ $post->votes_count }}</p>
                            @auth
                                @if (auth()->user()->hasVerifiedEmail())
                                    <form method="POST" action="{{ route(isset($voted[$post->id]) ? 'votes.destroy' : 'votes.update', $post->id) }}">
                                        @csrf
                                        @method(isset($voted[$post->id]) ? 'DELETE' : 'PUT')
                                        <input type="hidden" name="return" value="board">
                                        <button class="btn-secondary mt-1 w-full px-2" aria-pressed="{{ isset($voted[$post->id]) ? 'true' : 'false' }}">
                                            {{ isset($voted[$post->id]) ? 'Voted' : 'Vote' }}<span class="sr-only"> for {{ $post->title }}</span>
                                        </button>
                                    </form>
                                @endif
                            @endauth
                        </div>
                        <div class="min-w-0 flex-1">
                            <h3 class="font-semibold break-words"><a class="link" href="{{ route('posts.show', [$board->slug, $post->id]) }}">{{ $post->title }}</a></h3>
                            <p class="mt-1 text-sm text-zinc-700 dark:text-zinc-300 break-words">{{ \Illuminate\Support\Str::limit($post->body, 180) }}</p>
                            <p class="mt-2 flex flex-wrap items-center gap-2 text-sm text-zinc-600 dark:text-zinc-400">
                                <x-status-badge :status="$post->status" />
                                @if ($post->category)<span>{{ $post->category->name }}</span>@endif
                                <span>by {{ $post->author?->name ?? 'Former user' }}</span>
                            </p>
                        </div>
                    </li>
                @endforeach
            </ul>
            <div class="mt-4">{{ $posts->links() }}</div>
        @endif
    </section>

    @include('feedback.partials.follow', ['board' => $board, 'post' => null, 'following' => $following])

    <section aria-labelledby="new-heading" class="card">
        <h2 id="new-heading" class="mb-3 text-lg font-semibold">Post a request</h2>
        @auth
            @if (auth()->user()->hasVerifiedEmail())
                <p class="mb-4 text-sm text-zinc-600 dark:text-zinc-400">Search first: a vote on an existing request counts for more than a duplicate. New requests appear after a manager approves them.</p>
                <form method="POST" action="{{ route('posts.store', $board->slug) }}">
                    @csrf
                    <input type="hidden" name="submission_key" value="{{ old('submission_key', $submissionKey) }}">
                    <x-field name="title" label="Title" required maxlength="160" />
                    <div class="mb-4">
                        <label for="field-body" class="block text-sm font-medium">Describe what you need and why</label>
                        <textarea id="field-body" name="body" rows="5" required maxlength="5000" class="field-input" @error('body') aria-invalid="true" aria-describedby="field-body-error" @enderror>{{ old('body') }}</textarea>
                        @error('body')<p id="field-body-error" role="alert" class="mt-1 text-sm text-red-700 dark:text-red-300">{{ $message }}</p>@enderror
                    </div>
                    @if ($categories->isNotEmpty())
                        <div class="mb-4">
                            <label for="field-category" class="block text-sm font-medium">Category</label>
                            <select id="field-category" name="category_id" class="field-input">
                                <option value="">None</option>
                                @foreach ($categories as $item)
                                    <option value="{{ $item->id }}" @selected((int) old('category_id') === $item->id)>{{ $item->name }}</option>
                                @endforeach
                            </select>
                            @error('category_id')<p role="alert" class="mt-1 text-sm text-red-700 dark:text-red-300">{{ $message }}</p>@enderror
                        </div>
                    @endif
                    <div class="mb-4 flex items-center gap-2">
                        <input type="hidden" name="follow" value="0">
                        <input id="field-follow" name="follow" type="checkbox" value="1" class="h-5 w-5" @checked(old('follow', true))>
                        <label for="field-follow" class="text-sm">Email me at {{ auth()->user()->email }} when this request is answered or changes status</label>
                    </div>
                    <button class="btn-primary">Submit for review</button>
                </form>
            @else
                <p><a class="link" href="{{ route('verification.notice') }}">Verify your email address</a> to post, comment and vote.</p>
            @endif
        @else
            <p><a class="link" href="{{ route('login') }}">Sign in</a> to post, comment and vote.</p>
        @endauth
    </section>
</x-layouts.public>
