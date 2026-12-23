<x-layouts.guest title="Confirm email updates">
    <div class="card">
        @if ($subscription->confirmed_at && ! $subscription->unsubscribed_at)
            <p>{{ $subscription->email }} already gets updates about {{ $what }}.</p>
        @elseif ($subscription->unsubscribed_at)
            <p>This address unsubscribed from {{ $what }}. Follow it again from its page to start new updates.</p>
        @else
            <p class="mb-4">Send email updates about {{ $what }} to {{ $subscription->email }}?</p>
            <form method="POST" action="{{ route('subscriptions.confirm', $token) }}">
                @csrf
                <button class="btn-primary">Yes, send me updates</button>
            </form>
            <p class="mt-4 text-sm text-zinc-600 dark:text-zinc-400">If you did not ask for this, close this page. Nothing is sent.</p>
        @endif
    </div>
</x-layouts.guest>
