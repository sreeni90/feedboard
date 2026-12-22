<div class="mt-3 flex flex-wrap items-end gap-2">
    @if ($comment->moderation !== \App\Enums\Moderation::Approved)
        <form method="POST" action="{{ route('manage.comments.update', [$workspace->slug, $comment->id]) }}">
            @csrf @method('PATCH')
            <input type="hidden" name="moderation" value="approved"><input type="hidden" name="return" value="{{ $return }}">
            <button class="btn-primary">Approve<span class="sr-only"> comment {{ $comment->id }}</span></button>
        </form>
    @endif
    @if ($comment->moderation !== \App\Enums\Moderation::Hidden)
        <form method="POST" action="{{ route('manage.comments.update', [$workspace->slug, $comment->id]) }}" class="flex flex-wrap items-end gap-2">
            @csrf @method('PATCH')
            <input type="hidden" name="moderation" value="hidden"><input type="hidden" name="return" value="{{ $return }}">
            <div>
                <label for="comment-reason-{{ $comment->id }}" class="block text-sm font-medium">Reason for hiding</label>
                <input id="comment-reason-{{ $comment->id }}" name="reason" required maxlength="500" class="field-input">
            </div>
            <button class="btn-secondary">Hide<span class="sr-only"> comment {{ $comment->id }}</span></button>
        </form>
    @endif
</div>
