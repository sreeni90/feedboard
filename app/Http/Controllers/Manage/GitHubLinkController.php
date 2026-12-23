<?php

namespace App\Http\Controllers\Manage;

use App\Enums\Moderation;
use App\Http\Controllers\Controller;
use App\Models\Board;
use App\Models\GitHubLink;
use App\Models\Post;
use App\Support\ActivityLogger;
use App\Support\CurrentWorkspace;
use App\Support\GitHub\GitHubClient;
use App\Support\GitHub\GitHubException;
use App\Support\GitHub\IssueSync;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/** Link a request to an existing GitHub issue, or open a new issue from it. */
class GitHubLinkController extends Controller
{
    public function store(Request $request, CurrentWorkspace $current, string $post): RedirectResponse
    {
        $this->authorize('manageFeedback', $current->workspace);
        $post = $this->find($current, $post);
        $connection = $post->board->githubConnection;
        if (! $connection) {
            throw ValidationException::withMessages(['issue' => 'Connect this board to GitHub first.']);
        }
        if ($post->githubLink()->exists()) {
            throw ValidationException::withMessages(['issue' => 'This request is already linked. Unlink it first.']);
        }

        $data = $request->validate([
            'action' => ['required', 'in:link,create'],
            'issue' => ['required_if:action,link', 'nullable', 'integer', 'min:1', 'max:999999999'],
        ], ['issue.required_if' => 'Enter the issue number.'], ['issue' => 'issue number']);

        $client = new GitHubClient($connection->token());

        try {
            if ($data['action'] === 'create') {
                if ($post->moderation !== Moderation::Approved) {
                    throw ValidationException::withMessages(['issue' => 'Approve the request before opening a GitHub issue from it.']);
                }
                if ($post->board->isPrivate() && ! $connection->repository_private) {
                    throw ValidationException::withMessages(['issue' => 'This board is private and '.$connection->repository.' is public, so FeedBoard will not copy the request there.']);
                }
                $issue = $client->createIssue(
                    $connection->repository,
                    Str::limit(Str::squish($post->title), 250, ''),
                    IssueSync::defuse($post->body)."\n\n---\nFrom FeedBoard: ".route('posts.show', [$post->board->slug, $post->id])."\n\n".IssueSync::MARKER.'post:'.$post->id.' -->',
                );
            } else {
                $issue = $client->issue($connection->repository, (int) $data['issue']);
                if (isset($issue['pull_request'])) {
                    throw ValidationException::withMessages(['issue' => '#'.$data['issue'].' is a pull request. Link an issue.']);
                }
            }
        } catch (GitHubException $e) {
            throw ValidationException::withMessages(['issue' => $e->getMessage()]);
        }

        try {
            $link = GitHubLink::query()->create([
                'post_id' => $post->id,
                'github_connection_id' => $connection->id,
                'issue_number' => (int) $issue['number'],
                'issue_url' => $this->issueUrl($issue, $connection->repository),
                'issue_title' => Str::limit((string) ($issue['title'] ?? ''), 250, ''),
                'issue_state' => ($issue['state'] ?? 'open') === 'closed' ? 'closed' : 'open',
                'last_synced_at' => now(),
                'created_by' => $request->user()->getKey(),
            ]);
        } catch (UniqueConstraintViolationException) {
            $other = GitHubLink::query()->where('github_connection_id', $connection->id)->where('issue_number', (int) $issue['number'])->value('post_id');
            throw ValidationException::withMessages(['issue' => 'Issue #'.$issue['number'].' is already linked to request #'.$other.'.']);
        }

        ActivityLogger::record($current->workspace, $request->user(), 'post.github_linked', $post, ['name' => $connection->repository.'#'.$link->issue_number]);

        return redirect()->to(route('manage.posts.show', [$current->workspace->slug, $post->id]).'#github')
            ->with('status', ($data['action'] === 'create' ? 'Opened' : 'Linked').' issue #'.$link->issue_number.'.')->setStatusCode(303);
    }

    public function destroy(Request $request, CurrentWorkspace $current, string $post): RedirectResponse
    {
        $this->authorize('manageFeedback', $current->workspace);
        $post = $this->find($current, $post);
        $link = $post->githubLink ?? abort(404);
        $link->delete();
        ActivityLogger::record($current->workspace, $request->user(), 'post.github_unlinked', $post, ['kind' => 'manual']);

        return redirect()->to(route('manage.posts.show', [$current->workspace->slug, $post->id]).'#github')
            ->with('status', 'Unlinked. The issue on GitHub is unchanged.')->setStatusCode(303);
    }

    /** Only an https link on the configured GitHub host is stored; anything else is rebuilt. */
    private function issueUrl(array $issue, string $repository): string
    {
        $url = (string) ($issue['html_url'] ?? '');
        $api = parse_url((string) config('feedboard.github.api_url'), PHP_URL_HOST);
        $web = $api === 'api.github.com' ? 'github.com' : $api;

        if (str_starts_with($url, 'https://'.$web.'/')) {
            return Str::limit($url, 250, '');
        }

        return 'https://'.$web.'/'.$repository.'/issues/'.(int) $issue['number'];
    }

    private function find(CurrentWorkspace $current, string $post): Post
    {
        $boards = Board::query()->where('workspace_id', $current->workspace->id)->pluck('id');

        return Post::query()->with('board.githubConnection')->whereIn('board_id', $boards)->whereKey((int) $post)->firstOrFail();
    }
}
