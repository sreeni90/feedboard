@php($subject = $post ? 'this request' : 'this board')
<section id="follow" aria-labelledby="follow-heading" class="card mb-6">
    <h2 id="follow-heading" class="mb-2 text-lg font-semibold">Email updates</h2>
    <p class="mb-3 text-sm text-zinc-600 dark:text-zinc-400">
        {{ $post ? 'Get an email when this request changes status or gets a public reply.' : 'Get an email when a request on this board is published or changes status.' }}
    </p>
    @auth
        @if (! auth()->user()->hasVerifiedEmail())
            <p class="text-sm"><a class="link" href="{{ route('verification.notice') }}">Verify your email address</a> to follow {{ $subject }}.</p>
        @elseif ($following)
            <form method="POST" action="{{ route('subscriptions.destroy', $board->slug) }}" class="flex flex-wrap items-center gap-3">
                @csrf @method('DELETE')
                @if ($post)<input type="hidden" name="post" value="{{ $post->id }}">@endif
                <p class="text-sm">You follow {{ $subject }} at {{ auth()->user()->email }}.</p>
                <button class="btn-secondary">Stop following</button>
            </form>
        @else
            <form method="POST" action="{{ route('subscriptions.store', $board->slug) }}">
                @csrf
                @if ($post)<input type="hidden" name="post" value="{{ $post->id }}">@endif
                <button class="btn-secondary">Follow {{ $subject }}</button>
            </form>
        @endif
    @else
        <form method="POST" action="{{ route('subscriptions.store', $board->slug) }}" class="flex flex-wrap items-end gap-2">
            @csrf
            @if ($post)<input type="hidden" name="post" value="{{ $post->id }}">@endif
            <div class="min-w-0 flex-1">
                <label for="follow-email" class="block text-sm font-medium">Your email</label>
                <input id="follow-email" name="email" type="email" required maxlength="254" autocomplete="email" value="{{ old('email') }}" class="field-input" @error('email') aria-invalid="true" aria-describedby="follow-email-error" @enderror>
            </div>
            <button class="btn-secondary">Email me updates</button>
            @error('email')<p id="follow-email-error" role="alert" class="w-full text-sm text-red-700 dark:text-red-300">{{ $message }}</p>@enderror
            <p class="w-full text-sm text-zinc-600 dark:text-zinc-400">We send a link to confirm first. Every email has a one-click unsubscribe link.</p>
        </form>
    @endauth
</section>
