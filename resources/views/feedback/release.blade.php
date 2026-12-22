<x-layouts.public :board="$board" :title="$entry['title']">
    <article class="card">
        <p class="mb-3 text-sm text-zinc-600 dark:text-zinc-400">Published <time datetime="{{ $entry['date'] }}">{{ \Illuminate\Support\Carbon::parse($entry['date'])->toFormattedDateString() }}</time></p>
        <div class="whitespace-pre-line break-words">{{ $entry['body'] }}</div>
        @if (! empty($entry['posts']))
            <h2 class="mb-2 mt-6 text-lg font-semibold">Requests in this release</h2>
            <ul class="list-disc pl-5">
                @foreach ($entry['posts'] as $item)
                    <li><a class="link break-words" href="{{ route('posts.show', [$board->slug, $item['id']]) }}">{{ $item['title'] }}</a></li>
                @endforeach
            </ul>
        @endif
    </article>
</x-layouts.public>
