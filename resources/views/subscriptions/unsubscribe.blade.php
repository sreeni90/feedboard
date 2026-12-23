<x-layouts.guest title="Email updates">
    <div class="card">
        @if ($subscription->unsubscribed_at)
            <p role="status" class="mb-4">{{ $subscription->email }} no longer gets updates about {{ $what }}.</p>
            <form method="POST" action="{{ route('unsubscribe.everywhere', $token) }}">
                @csrf
                <button class="btn-secondary">Stop all other update emails to this address</button>
            </form>
        @else
            <p class="mb-4">Stop email updates about {{ $what }} to {{ $subscription->email }}?</p>
            <form method="POST" action="{{ route('unsubscribe.store', $token) }}">
                @csrf
                <button class="btn-primary">Unsubscribe</button>
            </form>
        @endif
    </div>
</x-layouts.guest>
