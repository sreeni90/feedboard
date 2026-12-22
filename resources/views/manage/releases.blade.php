<x-layouts.app title="Releases">
    @if ($boards->isEmpty())
        <div class="card"><p>Create a board first.</p></div>
    @else
        @if ($boards->count() > 1)
            <form method="GET" class="mb-4 flex flex-wrap items-end gap-2">
                <div>
                    <label for="board-pick" class="block text-sm font-medium">Board</label>
                    <select id="board-pick" name="board" class="field-input">
                        @foreach ($boards as $item)<option value="{{ $item->id }}" @selected($item->id === $board->id)>{{ $item->title }}</option>@endforeach
                    </select>
                </div>
                <button class="btn-secondary">Show</button>
            </form>
        @endif

        <form method="POST" action="{{ route('manage.releases.store', $workspace->slug) }}" class="card mb-6">
            @csrf
            <input type="hidden" name="board_id" value="{{ $board->id }}">
            <h2 class="mb-3 text-lg font-semibold">Publish a release on {{ $board->title }}</h2>
            <x-field name="title" label="Title" required maxlength="160" />
            <x-field name="published_on" label="Release date" type="date" :value="now()->toDateString()" />
            <div class="mb-4">
                <label for="field-body" class="block text-sm font-medium">Summary</label>
                <textarea id="field-body" name="body" rows="5" required maxlength="10000" class="field-input">{{ old('body') }}</textarea>
                @error('body')<p role="alert" class="mt-1 text-sm text-red-700 dark:text-red-300">{{ $message }}</p>@enderror
            </div>
            <fieldset class="mb-4">
                <legend class="text-sm font-medium">Shipped requests to include</legend>
                @if ($errors->has('post_ids') || $errors->has('post_ids.*'))
                    <div role="alert" class="mt-2 rounded-md border border-red-300 bg-red-50 p-3 text-sm text-red-900 dark:border-red-700 dark:bg-red-950 dark:text-red-100">
                        <ul class="list-disc pl-5">@foreach ($errors->get('post_ids*') as $messages)@foreach ((array) $messages as $m)<li>{{ $m }}</li>@endforeach @endforeach</ul>
                    </div>
                @endif
                @if ($shipped->isEmpty())
                    <p class="mt-2 text-sm">No shipped, public requests on this board yet. Move a request to Shipped first.</p>
                @else
                    <ul class="mt-2 grid gap-2">
                        @foreach ($shipped as $post)
                            <li class="flex items-center gap-2">
                                <input id="post-{{ $post->id }}" type="checkbox" name="post_ids[]" value="{{ $post->id }}" class="h-5 w-5" @checked(in_array($post->id, old('post_ids', [])))>
                                <label for="post-{{ $post->id }}" class="break-words">#{{ $post->id }} {{ $post->title }} @if ($post->changelogs_count)<span class="text-sm text-zinc-600 dark:text-zinc-400">(already in {{ $post->changelogs_count }})</span>@endif</label>
                            </li>
                        @endforeach
                    </ul>
                @endif
            </fieldset>
            <button class="btn-primary">Publish release</button>
        </form>

        <section class="card" aria-labelledby="published-heading">
            <h2 id="published-heading" class="mb-3 text-lg font-semibold">Published</h2>
            @if ($releases->isEmpty())
                <p>No releases yet.</p>
            @else
                <ul class="divide-y divide-zinc-200 dark:divide-zinc-700">
                    @foreach ($releases as $release)
                        <li class="py-3">
                            <a class="link break-words" href="{{ route('boards.release', [$release->board->slug, $release->slug]) }}">{{ $release->title }}</a>
                            <p class="text-sm text-zinc-600 dark:text-zinc-400">{{ $release->board->title }} · {{ $release->published_on->toFormattedDateString() }} · {{ trans_choice(':count request|:count requests', $release->posts_count) }}</p>
                        </li>
                    @endforeach
                </ul>
            @endif
        </section>
    @endif
</x-layouts.app>
