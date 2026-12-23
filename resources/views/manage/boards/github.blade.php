@php($connection = $board->githubConnection)
<section id="github" class="card max-w-2xl" aria-labelledby="github-heading">
    <h2 id="github-heading" class="mb-2 text-lg font-semibold">GitHub</h2>
    <p class="mb-3 text-sm text-zinc-600 dark:text-zinc-400">
        Link requests to issues in one repository. Closing an issue as completed ships the request, closing it as not planned declines it, and reopening it reopens the request. Issue comments arrive in your review queue. Published replies here are copied to the issue.
    </p>

    @if (session('github_secret'))
        <div class="mb-4 rounded-md border border-amber-400 bg-amber-50 p-3 text-sm text-amber-950 dark:border-amber-600 dark:bg-amber-950 dark:text-amber-100" role="status">
            <p class="font-semibold">Webhook secret, shown only now</p>
            <p class="mt-1 break-all font-mono">{{ session('github_secret') }}</p>
            <p class="mt-1">On GitHub open the repository's Settings, then Webhooks, then Add webhook. Use the address below, content type application/json, this secret, and the events Issues and Issue comments.</p>
        </div>
    @endif

    @if ($connection)
        <dl class="mb-4 grid gap-1 text-sm">
            <div><dt class="inline font-medium">Repository:</dt> <dd class="inline">{{ $connection->repository }} ({{ $connection->repository_private ? 'private' : 'public' }})</dd></div>
            <div><dt class="inline font-medium">Token:</dt> <dd class="inline">saved, ending in {{ $connection->token_hint }}</dd></div>
            <div><dt class="inline font-medium">Webhook address:</dt> <dd class="inline break-all font-mono">{{ $connection->webhookUrl() }}</dd></div>
            <div><dt class="inline font-medium">Last event from GitHub:</dt> <dd class="inline">{{ $connection->last_event_at?->diffForHumans() ?? 'none yet' }}</dd></div>
            <div><dt class="inline font-medium">Linked requests:</dt> <dd class="inline">{{ $connection->links()->count() }}</dd></div>
        </dl>
        @if ($connection->last_error)
            <p role="alert" class="mb-4 rounded-md border border-red-300 bg-red-50 p-3 text-sm text-red-900 dark:border-red-700 dark:bg-red-950 dark:text-red-100">Last problem: {{ $connection->last_error }} FeedBoard tries again for a few hours.</p>
        @endif
        @if ($board->isPrivate() && ! $connection->repository_private)
            <p class="mb-4 text-sm">This board is private and the repository is public, so replies are not copied to GitHub and no issues are opened from here.</p>
        @endif
    @endif

    <form method="POST" action="{{ route('manage.github.update', [$workspace->slug, $board->id]) }}">
        @csrf @method('PUT')
        <x-field name="repository" label="Repository (owner/name)" :value="$connection?->repository" maxlength="140" required placeholder="acme/app" />
        <div class="mb-4">
            <label for="github-token" class="block text-sm font-medium">{{ $connection ? 'Replace the access token' : 'Access token' }}</label>
            <input id="github-token" name="token" type="password" autocomplete="off" maxlength="255" class="field-input" aria-describedby="github-token-help" @error('token') aria-invalid="true" @enderror @unless($connection) required @endunless>
            <p id="github-token-help" class="mt-1 text-sm text-zinc-600 dark:text-zinc-400">A fine-grained personal access token limited to this repository, with read and write access to Issues. It is stored encrypted and never shown again.</p>
            @error('token')<p role="alert" class="mt-1 text-sm text-red-700 dark:text-red-300">{{ $message }}</p>@enderror
        </div>
        <div class="mb-2 flex items-center gap-2">
            <input type="hidden" name="sync_status" value="0">
            <input id="sync-status" name="sync_status" type="checkbox" value="1" class="h-5 w-5" @checked(old('sync_status', $connection?->sync_status ?? true))>
            <label for="sync-status" class="text-sm">Sync status with the issue (open, closed)</label>
        </div>
        <div class="mb-4 flex items-center gap-2">
            <input type="hidden" name="sync_comments" value="0">
            <input id="sync-comments" name="sync_comments" type="checkbox" value="1" class="h-5 w-5" @checked(old('sync_comments', $connection?->sync_comments ?? true))>
            <label for="sync-comments" class="text-sm">Sync comments both ways</label>
        </div>
        <button class="btn-primary">{{ $connection ? 'Save GitHub settings' : 'Connect GitHub' }}</button>
    </form>

    @if ($connection)
        <div class="mt-4 flex flex-wrap gap-2">
            <form method="POST" action="{{ route('manage.github.secret', [$workspace->slug, $board->id]) }}">
                @csrf
                <button class="btn-secondary">Make a new webhook secret</button>
            </form>
            <form method="POST" action="{{ route('manage.github.destroy', [$workspace->slug, $board->id]) }}">
                @csrf @method('DELETE')
                <button class="btn-secondary">Disconnect GitHub</button>
            </form>
        </div>
    @endif
</section>
