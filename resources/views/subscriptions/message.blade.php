<x-layouts.guest :title="$title">
    <div class="card">
        <p>{{ $message }}</p>
        <p class="mt-4"><a class="link" href="{{ route('home') }}">Go to the feedback boards</a></p>
    </div>
</x-layouts.guest>
