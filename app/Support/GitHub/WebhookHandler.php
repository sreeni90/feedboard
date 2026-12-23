<?php

namespace App\Support\GitHub;

use App\Actions\Feedback\ChangeStatus;
use App\Enums\Moderation;
use App\Enums\PostStatus;
use App\Models\Comment;
use App\Models\GitHubConnection;
use App\Models\GitHubLink;
use App\Support\ActivityLogger;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Applies one signed GitHub event to the linked request. Closing an issue as completed
 * ships the request, closing it as not planned declines it, reopening it reopens the
 * request. New issue comments wait in the moderation queue: nothing from GitHub is
 * published on a board without a manager's approval.
 */
class WebhookHandler
{
    public function __construct(private ChangeStatus $changeStatus) {}

    public function handle(GitHubConnection $connection, string $event, array $payload): string
    {
        if ($event === 'ping') {
            return 'pong';
        }

        $repository = (string) data_get($payload, 'repository.full_name');
        if (strcasecmp($repository, $connection->repository) !== 0) {
            return 'ignored_repository';
        }

        $number = (int) data_get($payload, 'issue.number');
        $link = $number > 0 ? $connection->links()->with('post.board.workspace')->where('issue_number', $number)->first() : null;

        return match ($event) {
            'issues' => $link ? $this->issue($connection, $link, (string) data_get($payload, 'action'), $payload) : 'ignored_unlinked',
            'issue_comment' => $link ? $this->comment($connection, $link, (string) data_get($payload, 'action'), $payload) : 'ignored_unlinked',
            default => 'ignored_event',
        };
    }

    private function issue(GitHubConnection $connection, GitHubLink $link, string $action, array $payload): string
    {
        $link->forceFill([
            'issue_title' => Str::limit((string) data_get($payload, 'issue.title', $link->issue_title), 250, ''),
            'issue_state' => data_get($payload, 'issue.state') === 'closed' ? 'closed' : 'open',
            'last_synced_at' => now(),
        ]);

        if (in_array($action, ['deleted', 'transferred'], true)) {
            $post = $link->post;
            $link->delete();
            ActivityLogger::record($post->board->workspace, null, 'post.github_unlinked', $post, ['kind' => $action]);

            return 'unlinked';
        }
        $link->save();

        if (! in_array($action, ['closed', 'reopened'], true)) {
            return 'issue_updated';
        }
        if (! $connection->sync_status) {
            return 'ignored_status_off';
        }

        $post = $link->post;
        if ($post->moderation !== Moderation::Approved) {
            return 'ignored_post_not_published';
        }

        if ($action === 'closed') {
            $notPlanned = data_get($payload, 'issue.state_reason') === 'not_planned';
            $to = $notPlanned ? PostStatus::Declined : PostStatus::Shipped;
            $explanation = $notPlanned ? 'Closed on GitHub as not planned.' : null;
        } else {
            if (! in_array($post->status, [PostStatus::Shipped, PostStatus::Declined], true)) {
                return 'unchanged';
            }
            $to = PostStatus::Open;
            $explanation = 'Reopened on GitHub.';
        }

        if ($post->status === $to) {
            return 'unchanged';
        }
        if (! $post->status->canBecome($to)) {
            return 'status_not_allowed';
        }

        try {
            $this->changeStatus->handle(null, $post, $to, $explanation, 'github');
        } catch (ValidationException) {
            return 'status_not_allowed';
        }

        return 'status_'.$to->value;
    }

    private function comment(GitHubConnection $connection, GitHubLink $link, string $action, array $payload): string
    {
        if ($action !== 'created') {
            return 'ignored_action';
        }
        if (! $connection->sync_comments) {
            return 'ignored_comments_off';
        }

        $body = (string) data_get($payload, 'comment.body', '');
        $id = (int) data_get($payload, 'comment.id');
        if (str_contains($body, IssueSync::MARKER)) {
            return 'own_comment';
        }
        if (data_get($payload, 'comment.user.type') === 'Bot' || $id <= 0 || trim($body) === '') {
            return 'ignored_comment';
        }

        $login = preg_replace('/[^A-Za-z0-9-]/', '', (string) data_get($payload, 'comment.user.login', '')) ?: 'unknown';

        try {
            Comment::query()->create([
                'post_id' => $link->post_id,
                'author_id' => null,
                'body' => Str::limit($body, 2990, ' […]'),
                'moderation' => Moderation::Pending,
                'by_team' => false,
                'source' => 'github',
                'github_comment_id' => $id,
                'github_author' => substr($login, 0, 39),
            ]);
        } catch (UniqueConstraintViolationException) {
            return 'duplicate';
        }

        return 'comment_queued';
    }
}
