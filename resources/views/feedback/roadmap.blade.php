<x-layouts.public :board="$board" title="Roadmap">
    <div class="grid gap-4 md:grid-cols-3">
        @foreach (\App\Enums\PostStatus::roadmap() as $status)
            <section class="card" aria-labelledby="col-{{ $status->value }}">
                <h2 id="col-{{ $status->value }}" class="mb-3 flex items-center gap-2 text-lg font-semibold"><x-status-badge :status="$status" /> <span class="text-sm font-normal">{{ count($columns[$status->value]) }}</span></h2>
                @if (empty($columns[$status->value]))
                    <p class="text-sm text-zinc-600 dark:text-zinc-400">Nothing here yet.</p>
                @else
                    <ul class="grid gap-2">
                        @foreach ($columns[$status->value] as $item)
                            <li class="rounded-md border border-zinc-200 p-3 dark:border-zinc-700">
                                <a class="link break-words" href="{{ route('posts.show', [$board->slug, $item['id']]) }}">{{ $item['title'] }}</a>
                                @if ($item['release'])
                                    <p class="mt-1 text-sm">Released in <a class="link" href="{{ route('boards.release', [$board->slug, $item['release']['slug']]) }}">{{ $item['release']['title'] }}</a> · {{ $item['release']['date'] }}</p>
                                @endif
                            </li>
                        @endforeach
                    </ul>
                @endif
            </section>
        @endforeach
    </div>
</x-layouts.public>
