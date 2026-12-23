<section id="access" class="card mb-6 max-w-2xl" aria-labelledby="access-heading">
    <h2 id="access-heading" class="mb-2 text-lg font-semibold">People outside the workspace</h2>
    <p class="mb-3 text-sm text-zinc-600 dark:text-zinc-400">
        @if ($board->isPrivate())
            They can read this private board, vote and comment after signing in with the address you add. We email each person when you add them.
        @else
            This board is public, so everyone can read it. The people listed here keep access if you make it private.
        @endif
        Members of {{ $workspace->name }} always have access.
    </p>
    @if ($board->viewers->isNotEmpty())
        <ul class="mb-4 divide-y divide-zinc-200 dark:divide-zinc-700">
            @foreach ($board->viewers as $viewer)
                <li class="flex items-center gap-3 py-2">
                    <span class="flex-1 break-all">{{ $viewer->email }}</span>
                    <form method="POST" action="{{ route('manage.viewers.destroy', [$workspace->slug, $board->id, $viewer->id]) }}">
                        @csrf @method('DELETE')
                        <button class="btn-secondary">Remove<span class="sr-only"> {{ $viewer->email }}</span></button>
                    </form>
                </li>
            @endforeach
        </ul>
    @endif
    <form method="POST" action="{{ route('manage.viewers.store', [$workspace->slug, $board->id]) }}">
        @csrf
        <label for="viewer-emails" class="block text-sm font-medium">Add people by email</label>
        @php($viewerErrors = collect($errors->get('email_list*'))->flatten())
        <textarea id="viewer-emails" name="emails" rows="2" class="field-input" @if ($viewerErrors->isNotEmpty()) aria-invalid="true" aria-describedby="viewer-emails-error viewer-emails-help" @else aria-describedby="viewer-emails-help" @endif>{{ old('emails') }}</textarea>
        @if ($viewerErrors->isNotEmpty())
            <div id="viewer-emails-error" role="alert" class="mt-1 text-sm text-red-700 dark:text-red-300">
                @foreach ($viewerErrors as $message)<p class="break-words">{{ $message }}</p>@endforeach
            </div>
        @endif
        <p id="viewer-emails-help" class="mt-1 text-sm text-zinc-600 dark:text-zinc-400">One address per line or separated by commas, up to 50 at a time.</p>
        <button class="btn-secondary mt-3">Add people</button>
    </form>
    <p class="mt-4 text-sm">Email followers: {{ trans_choice(':count follows the board|:count follow the board', $followers['board']) }}, {{ trans_choice(':count follows a request|:count follow requests', $followers['posts']) }}.</p>
</section>
