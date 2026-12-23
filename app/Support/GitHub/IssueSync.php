<?php

namespace App\Support\GitHub;

use App\Enums\Moderation;
use App\Enums\PostStatus;
use App\Models\Comment;
use App\Models\GitHubLink;
use App\Models\GitHubOutboxItem;
use App\Models\Post;
use App\Models\StatusEvent;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Sends FeedBoard changes to a linked GitHub issue: shipped and declined close it,
 * reopening reopens it, and published comments are copied to it. Each change is a row in
 * github_outbox written with the change itself, tried after commit and retried by the
 * scheduler, so a GitHub outage never loses or blocks a status change.
 */
class IssueSync
{
    /** Marks text FeedBoard wrote on GitHub, so the webhook does not copy it back. */
    public const MARKER = '<!-- feedboard:';

    public static function statusChanged(Post $post, PostStatus $from, PostStatus $to, StatusEvent $event): void
    {
        $kind = match (true) {
            $to === PostStatus::Shipped => 'close_completed',
            $to === PostStatus::Declined => 'close_not_planned',
            $to === PostStatus::Open && in_array($from, [PostStatus::Shipped, PostStatus::Declined], true) => 'reopen',
            default => null,
        };
        $link = $kind ? self::link($post) : null;

        if ($link && $link->connection->sync_status) {
            self::queue($link, $kind, $event->getKey(), 'status:'.$event->getKey());
        }
    }

    public static function commentPublished(Comment $comment): void
    {
        if ($comment->fromGitHub() || $comment->github_comment_id) {
            return;
        }
        $link = self::link($comment->post);

        if ($link && $link->connection->mayCopyComments() && $comment->post->isPublic()) {
            self::queue($link, 'comment', $comment->getKey(), 'comment:'.$comment->getKey());
        }
    }

    /** Try the changes that are due, oldest first, in a bounded batch. */
    public static function retryDue(int $limit = 25): int
    {
        $due = GitHubOutboxItem::query()
            ->where(fn ($q) => $q->where('state', GitHubOutboxItem::PENDING)
                ->orWhere(fn ($q) => $q->where('state', GitHubOutboxItem::SENDING)->where('lease_until', '<', now())))
            ->where(fn ($q) => $q->whereNull('next_try_at')->orWhere('next_try_at', '<=', now()))
            ->orderBy('id')->limit($limit)->get();

        foreach ($due as $item) {
            if ($item->state === GitHubOutboxItem::SENDING) {
                $item->forceFill(['state' => GitHubOutboxItem::PENDING])->save();
            }
            self::attempt($item);
        }

        return $due->count();
    }

    public static function attempt(?GitHubOutboxItem $item): ?string
    {
        if (! $item) {
            return null;
        }

        $claimed = GitHubOutboxItem::query()->whereKey($item->getKey())
            ->where('state', GitHubOutboxItem::PENDING)
            ->where(fn ($q) => $q->whereNull('lease_until')->orWhere('lease_until', '<', now()))
            ->update(['state' => GitHubOutboxItem::SENDING, 'lease_until' => now()->addMinutes(2), 'updated_at' => now()]);
        if ($claimed !== 1) {
            return $item->fresh()?->state;
        }
        $item->refresh()->load('link.connection.board', 'link.post');

        try {
            $done = self::perform($item);
            $item->forceFill([
                'state' => $done ? GitHubOutboxItem::DONE : GitHubOutboxItem::CANCELLED,
                'tries' => $item->tries + 1,
                'done_at' => now(),
                'lease_until' => null,
                'last_error' => null,
            ])->save();
            if ($done) {
                $item->link->connection->forceFill(['last_error' => null])->save();
            }

            return $item->state;
        } catch (GitHubException $e) {
            $tries = $item->tries + 1;
            $delays = (array) config('feedboard.github.retry_minutes');
            $giveUp = ! $e->retryable() || $tries > count($delays);
            Log::warning('GitHub sync failed', ['outbox_id' => $item->getKey(), 'kind' => $item->kind, 'status' => $e->status()]);

            $item->forceFill([
                'state' => $giveUp ? GitHubOutboxItem::FAILED : GitHubOutboxItem::PENDING,
                'tries' => $tries,
                'next_try_at' => $giveUp ? null : now()->addMinutes((int) ($delays[$tries - 1] ?? 180)),
                'lease_until' => null,
                'last_error' => $e->getMessage(),
            ])->save();
            $item->link->connection->forceFill(['last_error' => $e->getMessage()])->save();

            return $item->state;
        }
    }

    /** Text FeedBoard posts on GitHub: @-mentions are defused, so a visitor cannot ping people. */
    public static function defuse(string $text): string
    {
        return preg_replace('/@(?=[A-Za-z0-9])/', "@\u{200B}", $text);
    }

    /** Returns false when the change is no longer needed (comment hidden, link removed). */
    private static function perform(GitHubOutboxItem $item): bool
    {
        $link = $item->link;
        if (! $link || ! $link->connection) {
            return false;
        }
        $connection = $link->connection;
        $client = new GitHubClient($connection->token());

        if ($item->kind === 'comment') {
            $comment = Comment::query()->with(['post.board', 'author'])->find($item->subject_id);
            if (! $comment || $comment->moderation !== Moderation::Approved || $comment->github_comment_id
                || ! $comment->post->isPublic() || ! $connection->mayCopyComments()) {
                return false;
            }
            $post = $comment->post;
            $body = '**'.self::defuse($comment->authorName()).'**'.($comment->by_team ? ' (team)' : '')." commented on FeedBoard:\n\n"
                .collect(explode("\n", self::defuse($comment->body)))->map(fn ($line) => '> '.$line)->implode("\n")
                ."\n\n[View the request](".route('posts.show', [$post->board->slug, $post->id]).")\n\n"
                .self::MARKER.'comment:'.$comment->getKey().' -->';
            $created = $client->comment($connection->repository, $link->issue_number, $body);
            $comment->forceFill(['github_comment_id' => $created['id'] ?? null])->save();
        } else {
            if (! $connection->sync_status) {
                return false;
            }
            $state = $item->kind === 'reopen' ? 'open' : 'closed';
            $reason = match ($item->kind) {
                'close_completed' => 'completed',
                'close_not_planned' => 'not_planned',
                default => 'reopened',
            };
            $issue = $client->setIssueState($connection->repository, $link->issue_number, $state, $reason);
            $link->issue_state = $issue['state'] ?? $state;
        }

        $link->last_synced_at = now();
        $link->save();

        return true;
    }

    private static function link(Post $post): ?GitHubLink
    {
        return GitHubLink::query()->with('connection.board')->where('post_id', $post->getKey())->first();
    }

    private static function queue(GitHubLink $link, string $kind, ?int $subjectId, string $dedupe): void
    {
        GitHubOutboxItem::query()->insertOrIgnore([
            'github_link_id' => $link->getKey(),
            'kind' => $kind,
            'subject_id' => $subjectId,
            'dedupe_key' => $dedupe,
            'state' => GitHubOutboxItem::PENDING,
            'next_try_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::afterCommit(fn () => self::attempt(GitHubOutboxItem::query()->where('dedupe_key', $dedupe)->first()));
    }
}
