<x-layouts.public :board="$board" title="Changelog">
    @if (empty($entries))
        <div class="card"><p>No releases published yet.</p></div>
    @else
        <ol class="grid gap-4">
            @foreach ($entries as $entry)
                <li class="card">
                    <p class="text-sm text-zinc-600 dark:text-zinc-400"><time datetime="{{ $entry['date'] }}">{{ \Illuminate\Support\Carbon::parse($entry['date'])->toFormattedDateString() }}</time></p>
                    <h2 class="text-lg font-semibold break-words"><a class="link" href="{{ route('boards.release', [$board->slug, $entry['slug']]) }}">{{ $entry['title'] }}</a></h2>
                    <p class="mt-1 whitespace-pre-line break-words">{{ \Illuminate\Support\Str::limit($entry['body'], 400) }}</p>
                </li>
            @endforeach
        </ol>
    @endif
</x-layouts.public>
