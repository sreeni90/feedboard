<?php

namespace App\Http\Controllers\Manage;

use App\Actions\Feedback\ChangeStatus;
use App\Actions\Feedback\MarkDuplicate;
use App\Actions\Feedback\ModeratePost;
use App\Enums\Moderation;
use App\Enums\PostStatus;
use App\Http\Controllers\Controller;
use App\Models\Board;
use App\Models\Comment;
use App\Models\Post;
use App\Support\CurrentWorkspace;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class PostController extends Controller
{
    /** The review queue: pending requests and comments across this workspace's boards. */
    public function queue(CurrentWorkspace $current): View
    {
        $this->authorize('manageFeedback', $current->workspace);
        $boardIds = $this->boardIds($current);

        return view('manage.moderation', [
            'workspace' => $current->workspace,
            'posts' => Post::query()->whereIn('board_id', $boardIds)->where('moderation', Moderation::Pending->value)->with(['board', 'author:id,name,email', 'category'])->orderBy('id')->get(),
            'comments' => Comment::query()->where('moderation', Moderation::Pending->value)
                ->whereHas('post', fn ($q) => $q->whereIn('board_id', $boardIds))
                ->with(['post.board', 'author:id,name,email'])->orderBy('id')->get(),
        ]);
    }

    public function index(Request $request, CurrentWorkspace $current): View
    {
        $this->authorize('manageFeedback', $current->workspace);
        $request->validate([
            'moderation' => ['nullable', Rule::enum(Moderation::class)],
            'status' => ['nullable', Rule::enum(PostStatus::class)],
            'q' => ['nullable', 'string', 'max:100'],
        ]);

        $posts = Post::query()->whereIn('board_id', $this->boardIds($current))
            ->with('board')->withCount('votes')
            ->when($request->query('moderation'), fn ($q, $v) => $q->where('moderation', $v))
            ->when($request->query('status'), fn ($q, $v) => $q->where('status', $v))
            ->when($request->query('q'), fn ($q, $v) => $q->where('title', 'like', '%'.addcslashes($v, '\\%_').'%'))
            ->orderByDesc('id')->paginate(30)->withQueryString();

        return view('manage.posts.index', ['workspace' => $current->workspace, 'posts' => $posts]);
    }

    public function show(CurrentWorkspace $current, string $post): View
    {
        $this->authorize('manageFeedback', $current->workspace);
        $post = $this->find($current, $post)->load(['board.githubConnection', 'author:id,name,email', 'category', 'canonical', 'statusEvents.actor:id,name', 'githubLink']);

        return view('manage.posts.show', [
            'workspace' => $current->workspace,
            'post' => $post,
            'votes' => $post->votes()->count(),
            'comments' => $post->comments()->with('author:id,name')->orderBy('id')->get(),
            'candidates' => $post->board->posts()->whereKeyNot($post->id)->orderByDesc('id')->limit(200)->get(['id', 'title', 'moderation']),
            'duplicates' => Post::query()->where('duplicate_of', $post->id)->get(['id', 'title']),
            'followers' => $post->subscriptions()->active()->count(),
        ]);
    }

    /** PATCH /w/{ws}/posts/{id}: moderate, change status or set the duplicate link. Every change is recorded. */
    public function update(Request $request, CurrentWorkspace $current, string $post, ModeratePost $moderate, ChangeStatus $status, MarkDuplicate $duplicate): RedirectResponse
    {
        $this->authorize('manageFeedback', $current->workspace);
        $post = $this->find($current, $post);

        $data = $request->validate([
            'action' => ['required', 'in:moderate,status,duplicate'],
            'moderation' => ['required_if:action,moderate', 'nullable', Rule::enum(Moderation::class)],
            'reason' => ['nullable', 'string', 'max:500'],
            'status' => ['required_if:action,status', 'nullable', Rule::enum(PostStatus::class)],
            'explanation' => ['nullable', 'string', 'max:1000'],
            'duplicate_of' => ['nullable', 'integer'],
        ]);

        switch ($data['action']) {
            case 'moderate':
                $to = Moderation::from($data['moderation']);
                $moderate->handle($request->user(), $post, $to, $data['reason'] ?? null);
                $message = 'Request '.$to->value.'.';
                break;
            case 'status':
                $to = PostStatus::from($data['status']);
                $status->handle($request->user(), $post, $to, $data['explanation'] ?? null);
                $message = 'Status changed to '.$to->label().'.';
                break;
            default:
                $target = isset($data['duplicate_of']) ? (int) $data['duplicate_of'] : null;
                $duplicate->handle($request->user(), $post, $target);
                $message = $target ? 'Marked as a duplicate. Votes stay where they were cast.' : 'Duplicate link removed.';
        }

        $target = $request->input('return') === 'queue'
            ? route('manage.moderation', $current->workspace->slug)
            : route('manage.posts.show', [$current->workspace->slug, $post->id]);

        return redirect()->to($target)->with('status', $message)->setStatusCode(303);
    }

    private function boardIds(CurrentWorkspace $current): array
    {
        return Board::query()->where('workspace_id', $current->workspace->id)->pluck('id')->all();
    }

    /** Posts on another workspace's board are a 404. */
    private function find(CurrentWorkspace $current, string $post): Post
    {
        return Post::query()->whereIn('board_id', $this->boardIds($current))->whereKey((int) $post)->firstOrFail();
    }
}
