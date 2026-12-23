<x-layouts.app :title="$board->exists ? 'Board: '.$board->title : 'New board'">
    <form method="POST" action="{{ $board->exists ? route('manage.boards.update', [$workspace->slug, $board->id]) : route('manage.boards.store', $workspace->slug) }}" class="card mb-6 max-w-2xl">
        @csrf
        @if ($board->exists) @method('PUT') @endif
        <x-field name="title" label="Title" :value="$board->title" required maxlength="120" />
        <x-field name="slug" label="Board address" :value="$board->slug" maxlength="64" help="Letters, numbers and dashes. The board lives at /b/your-address. Leave empty to use the title." />
        <div class="mb-4">
            <label for="field-description" class="block text-sm font-medium">Description</label>
            <textarea id="field-description" name="description" rows="3" maxlength="2000" class="field-input">{{ old('description', $board->description) }}</textarea>
        </div>
        <fieldset class="mb-4">
            <legend class="block text-sm font-medium">Who can see this board</legend>
            @foreach ([\App\Models\Board::PUBLIC => ['Public', 'Anyone can read approved requests, the roadmap and the changelog.'], \App\Models\Board::PRIVATE => ['Private', 'Only members of this workspace and the people you add below. Everyone else gets "not found".']] as $value => [$label, $help])
                <div class="mt-2 flex items-start gap-2">
                    <input id="visibility-{{ $value }}" name="visibility" type="radio" value="{{ $value }}" class="mt-1 h-5 w-5" aria-describedby="visibility-{{ $value }}-help" @checked(old('visibility', $board->visibility ?? 'public') === $value)>
                    <div>
                        <label for="visibility-{{ $value }}" class="text-sm font-medium">{{ $label }}</label>
                        <p id="visibility-{{ $value }}-help" class="text-sm text-zinc-600 dark:text-zinc-400">{{ $help }}</p>
                    </div>
                </div>
            @endforeach
            @error('visibility')<p role="alert" class="mt-1 text-sm text-red-700 dark:text-red-300">{{ $message }}</p>@enderror
        </fieldset>
        <div class="mb-4 flex items-center gap-2">
            <input type="hidden" name="enabled" value="0">
            <input id="field-enabled" name="enabled" type="checkbox" value="1" class="h-5 w-5" @checked(old('enabled', $board->enabled))>
            <label for="field-enabled" class="text-sm font-medium">Open: the board is live for the people who can see it</label>
        </div>
        <button class="btn-primary">{{ $board->exists ? 'Save board' : 'Create board' }}</button>
    </form>

    @if ($board->exists)
        <section class="card mb-6 max-w-2xl" aria-labelledby="categories-heading">
            <h2 id="categories-heading" class="mb-3 text-lg font-semibold">Categories</h2>
            @if ($board->categories->isNotEmpty())
                <ul class="mb-4 divide-y divide-zinc-200 dark:divide-zinc-700">
                    @foreach ($board->categories as $category)
                        <li class="flex items-center gap-3 py-2">
                            <span class="flex-1 break-words">{{ $category->name }}</span>
                            <form method="POST" action="{{ route('manage.categories.destroy', [$workspace->slug, $board->id, $category->id]) }}">
                                @csrf @method('DELETE')
                                <button class="btn-secondary">Remove<span class="sr-only"> {{ $category->name }}</span></button>
                            </form>
                        </li>
                    @endforeach
                </ul>
            @endif
            <form method="POST" action="{{ route('manage.categories.store', [$workspace->slug, $board->id]) }}" class="flex flex-wrap items-end gap-2">
                @csrf
                <div class="flex-1">
                    <x-field name="name" label="New category" maxlength="80" required />
                </div>
                <button class="btn-secondary mb-4">Add category</button>
            </form>
        </section>

        @include('manage.boards.access')
        @include('manage.boards.github')
    @endif
</x-layouts.app>
