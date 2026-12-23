@php($connection = $post->board->githubConnection)
<section class="card" aria-labelledby="github-heading" id="github">
    <h2 id="github-heading" class="mb-3 text-lg font-semibold">GitHub issue</h2>
    @if (! $connection)
        <p class="text-sm">Connect this board to a repository in the <a class="link" href="{{ route('manage.boards.edit', [$workspace->slug, $post->board_id]) }}#github">board settings</a> to link issues.</p>
    @elseif ($post->githubLink)
        @php($link = $post->githubLink)
        <p class="mb-2 text-sm"><a class="link" href="{{ $link->issue_url }}" rel="noopener noreferrer" target="_blank">{{ $connection->repository }}#{{ $link->issue_number }}</a> · {{ $link->issue_state }}</p>
        @if ($link->issue_title)<p class="mb-2 text-sm break-words">{{ $link->issue_title }}</p>@endif
        <p class="mb-3 text-sm text-zinc-600 dark:text-zinc-400">Last synced {{ $link->last_synced_at?->diffForHumans() ?? 'never' }}.</p>
        <form method="POST" action="{{ route('manage.github.unlink', [$workspace->slug, $post->id]) }}">
            @csrf @method('DELETE')
            <button class="btn-secondary">Unlink</button>
        </form>
    @else
        <form method="POST" action="{{ route('manage.github.link', [$workspace->slug, $post->id]) }}" class="mb-3">
            @csrf
            <input type="hidden" name="action" value="link">
            <label for="issue-number" class="block text-sm font-medium">Issue number in {{ $connection->repository }}</label>
            <input id="issue-number" name="issue" type="number" min="1" inputmode="numeric" class="field-input" value="{{ old('issue') }}" @error('issue') aria-invalid="true" aria-describedby="issue-error" @enderror>
            <button class="btn-secondary mt-2">Link issue</button>
        </form>
        @if ($post->moderation === \App\Enums\Moderation::Approved && ! ($post->board->isPrivate() && ! $connection->repository_private))
            <form method="POST" action="{{ route('manage.github.link', [$workspace->slug, $post->id]) }}">
                @csrf
                <input type="hidden" name="action" value="create">
                <button class="btn-secondary">Open a new issue from this request</button>
            </form>
        @endif
        @error('issue')<p id="issue-error" role="alert" class="mt-2 text-sm text-red-700 dark:text-red-300">{{ $message }}</p>@enderror
    @endif
</section>
