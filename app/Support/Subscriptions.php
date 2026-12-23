<?php

namespace App\Support;

use App\Enums\Moderation;
use App\Mail\SubscriptionConfirmMail;
use App\Mail\SubscriptionUpdateMail;
use App\Models\Board;
use App\Models\Comment;
use App\Models\Delivery;
use App\Models\Post;
use App\Models\StatusEvent;
use App\Models\Subscription;
use App\Models\User;
use Illuminate\Contracts\Mail\Mailable;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

use function Illuminate\Support\defer;

/**
 * Email subscriptions with double opt-in. A visitor's address gets a confirmation link and
 * nothing else until it is used. A signed-in account with a verified address that follows
 * with that address is confirmed at once. Every update email carries a one-click
 * unsubscribe link and the List-Unsubscribe headers.
 *
 * Updates go through the outbox: one delivery row per follower and event, written in the
 * same transaction as the change and sent by the scheduler. Each email is rebuilt when it is
 * sent, so a follower who unsubscribed or lost access to a private board gets nothing.
 */
class Subscriptions
{
    /** Minutes before a pending address can be sent another confirmation link. */
    public const RESEND_AFTER_MINUTES = 10;

    /** Days an unconfirmed subscription is kept. */
    public const PENDING_DAYS = 7;

    /** A signed-in account follows with its own verified address: no confirmation email needed. */
    public static function follow(User $user, Board $board, ?Post $post): Subscription
    {
        $subscription = self::findOrNew($board, $post, $user->email);
        $subscription->user_id ??= $user->getKey();
        $subscription->confirmed_at = now();
        $subscription->unsubscribed_at = null;
        if (! $subscription->exists) {
            $subscription->issueToken();
        }

        return self::save($subscription, fn () => self::follow($user, $board, $post));
    }

    public static function unfollow(User $user, Board $board, ?Post $post): void
    {
        Subscription::query()
            ->where('target', Subscription::targetFor($board, $post))
            ->where('email', User::normalizeEmail($user->email))
            ->whereNull('unsubscribed_at')
            ->update(['unsubscribed_at' => now(), 'updated_at' => now()]);
    }

    /**
     * A visitor asks to follow with an email address. Sends a confirmation link unless the
     * address already follows or was sent one a few minutes ago. The caller tells the visitor
     * the same thing in every case, so the form never reveals who follows what.
     */
    public static function request(Board $board, ?Post $post, string $email): Subscription
    {
        $subscription = self::findOrNew($board, $post, $email);

        if ($subscription->exists && $subscription->isActive()) {
            return $subscription;
        }
        if ($subscription->exists && $subscription->unsubscribed_at === null
            && $subscription->confirmation_sent_at?->gt(now()->subMinutes(self::RESEND_AFTER_MINUTES))) {
            return $subscription;
        }

        $subscription->confirmed_at = null;
        $subscription->unsubscribed_at = null;
        $subscription->confirmation_sent_at = now();
        $subscription->issueToken();

        return DB::transaction(function () use ($subscription, $board, $post, $email) {
            $subscription = self::save($subscription, fn () => self::request($board, $post, $email));
            // A new key per confirmation link: the newest email carries the only working token.
            $key = 'subscription_confirm:'.$subscription->getKey().':'.substr($subscription->token_hash, 0, 16);
            Outbox::sendAfterCommit(Outbox::record($board->workspace, $key, $subscription->email, 'subscription_confirm', $subscription));

            return $subscription;
        });
    }

    public static function confirm(Subscription $subscription): void
    {
        if ($subscription->confirmed_at === null) {
            $subscription->forceFill(['confirmed_at' => now(), 'unsubscribed_at' => null])->save();
        }
    }

    public static function unsubscribe(Subscription $subscription): void
    {
        if ($subscription->unsubscribed_at === null) {
            $subscription->forceFill(['unsubscribed_at' => now()])->save();
        }
    }

    /** Stop every subscription of this address on this installation. Returns how many were stopped. */
    public static function unsubscribeEverywhere(string $email): int
    {
        return Subscription::query()->where('email', User::normalizeEmail($email))->whereNull('unsubscribed_at')
            ->update(['unsubscribed_at' => now(), 'updated_at' => now()]);
    }

    /** A request moved to a new status: tell the request's followers and the board's. */
    public static function statusChanged(StatusEvent $event, Post $post, ?User $actor): int
    {
        return self::fanOut($post->board, $post, 'status', $event, $actor, includeBoard: true);
    }

    /** A reply was published on a request: tell the request's followers. */
    public static function commentPublished(Comment $comment, Post $post, ?User $actor): int
    {
        if (! $post->isPublic()) {
            return 0;
        }

        return self::fanOut($post->board, $post, 'comment', $comment, $actor, includeBoard: false, author: $comment->author);
    }

    /** A new request was approved: tell the board's followers. */
    public static function postApproved(Post $post, ?User $actor): int
    {
        return self::fanOut($post->board, null, 'post', $post, $actor, includeBoard: true, author: $post->author);
    }

    /** Rebuild an outbox email from the current state, or null when it should no longer go out. */
    public static function build(Delivery $delivery): ?Mailable
    {
        return match ($delivery->kind) {
            'subscription_confirm' => self::buildConfirmation($delivery),
            'subscription' => self::buildUpdate($delivery),
            default => null,
        };
    }

    /** Delete confirmation requests nobody used. */
    public static function purgePending(): int
    {
        return Subscription::query()->whereNull('confirmed_at')->where('created_at', '<', now()->subDays(self::PENDING_DAYS))->delete();
    }

    private static function buildConfirmation(Delivery $delivery): ?Mailable
    {
        $subscription = Subscription::query()->with(['board', 'post'])->find($delivery->subject_id);
        if (! $subscription || $subscription->confirmed_at || $subscription->unsubscribed_at || ! str_ends_with($delivery->event_key, substr($subscription->token_hash, 0, 16))) {
            return null;
        }
        if (! self::targetStillVisible($subscription)) {
            return null;
        }

        return new SubscriptionConfirmMail($subscription);
    }

    private static function buildUpdate(Delivery $delivery): ?Mailable
    {
        $subscription = Subscription::query()->with('board')->find($delivery->subscription_id);
        if (! $subscription || ! $subscription->isActive() || ! BoardAccess::emailCanView($subscription->board, $subscription->email)) {
            return null;
        }

        [$kind, $post, $detail] = match ($delivery->subject_type) {
            'StatusEvent' => self::statusPayload($delivery->subject_id),
            'Comment' => self::commentPayload($delivery->subject_id),
            'Post' => ['post', Post::query()->with('board')->find($delivery->subject_id), null],
            default => [null, null, null],
        };

        if (! $kind || ! $post || ! $post->isPublic() || (int) $post->board_id !== (int) $subscription->board_id) {
            return null;
        }

        return new SubscriptionUpdateMail($subscription, $kind, $post, $detail);
    }

    private static function statusPayload(?int $id): array
    {
        $event = StatusEvent::query()->find($id);

        return $event && $event->public ? ['status', Post::query()->with('board')->find($event->post_id), $event] : [null, null, null];
    }

    private static function commentPayload(?int $id): array
    {
        $comment = Comment::query()->find($id);

        return $comment && $comment->moderation === Moderation::Approved
            ? ['comment', Post::query()->with('board')->find($comment->post_id), $comment]
            : [null, null, null];
    }

    private static function targetStillVisible(Subscription $subscription): bool
    {
        if (! $subscription->board || ! $subscription->board->enabled) {
            return false;
        }
        if ($subscription->post_id && ! $subscription->post?->isPublic()) {
            return false;
        }

        return BoardAccess::emailCanView($subscription->board, $subscription->email);
    }

    /**
     * One delivery row per follower for this event. An address that follows both the request
     * and the board gets one email. The person who made the change is left out.
     */
    private static function fanOut(Board $board, ?Post $post, string $kind, object $subject, ?User $actor, bool $includeBoard, ?User $author = null): int
    {
        $targets = array_filter([
            $post ? Subscription::targetFor($board, $post) : null,
            $includeBoard ? Subscription::targetFor($board, null) : null,
        ]);

        $skip = array_filter([$actor?->email, $kind !== 'status' ? $author?->email : null]);
        $skip = array_map(fn ($e) => User::normalizeEmail($e), $skip);

        $count = 0;
        $keys = [];
        Subscription::query()->active()->whereIn('target', $targets)
            ->when($skip, fn ($q) => $q->whereNotIn('email', $skip))
            ->orderBy('id')
            ->select(['id', 'email', 'post_id'])
            ->chunkById(500, function (Collection $chunk) use ($board, $kind, $subject, &$count, &$seen, &$keys) {
                $seen ??= [];
                $now = now();
                $rows = [];
                foreach ($chunk->sortByDesc(fn ($s) => $s->post_id ? 1 : 0) as $subscription) {
                    if (isset($seen[$subscription->email])) {
                        continue;
                    }
                    $seen[$subscription->email] = true;
                    $rows[] = [
                        'workspace_id' => $board->workspace_id,
                        'event_key' => 'subscription:'.$kind.':'.$subject->getKey().':'.substr(hash('sha256', $subscription->email), 0, 24),
                        'recipient' => $subscription->email,
                        'kind' => 'subscription',
                        'subject_type' => class_basename($subject),
                        'subject_id' => $subject->getKey(),
                        'subscription_id' => $subscription->id,
                        'state' => Delivery::PENDING,
                        'next_try_at' => $now,
                        'created_at' => $now,
                        'updated_at' => $now,
                    ];
                }
                $count += Delivery::query()->insertOrIgnore($rows);
                array_push($keys, ...array_column($rows, 'event_key'));
            });

        // A few emails go out right after the response, so hosts without cron still send them.
        // Larger batches are left to the scheduler (deliveries:retry), which sends in bounded batches.
        if ($count > 0 && $count <= (int) config('feedboard.subscriptions.send_inline_up_to')) {
            DB::afterCommit(fn () => defer(fn () => Delivery::query()->whereIn('event_key', $keys)->orderBy('id')->get()
                ->each(fn (Delivery $delivery) => Outbox::attempt($delivery))));
        }

        return $count;
    }

    private static function findOrNew(Board $board, ?Post $post, string $email): Subscription
    {
        $target = Subscription::targetFor($board, $post);
        $email = User::normalizeEmail($email);

        return Subscription::query()->where('target', $target)->where('email', $email)->first()
            ?? new Subscription(['board_id' => $board->getKey(), 'post_id' => $post?->getKey(), 'target' => $target, 'email' => $email]);
    }

    /** Save, and if a concurrent request created the same row first, run the action again on it. */
    private static function save(Subscription $subscription, callable $retry): Subscription
    {
        try {
            $subscription->save();

            return $subscription;
        } catch (UniqueConstraintViolationException) {
            return $retry();
        }
    }
}
