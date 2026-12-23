<?php

namespace App\Support;

use App\Models\Board;
use App\Models\BoardViewer;
use App\Models\Membership;
use App\Models\User;

/**
 * Who may read a board. Public boards are open to everyone. A private board is open to
 * active members of its workspace and to the verified email addresses on its viewer list.
 * Every public route, the vote endpoint, notifications and GitHub copies go through here.
 */
class BoardAccess
{
    public static function canView(?User $user, Board $board): bool
    {
        if (! $board->enabled) {
            return false;
        }
        if (! $board->isPrivate()) {
            return true;
        }
        if (! $user) {
            return false;
        }

        if ($user->activeMembershipFor((int) $board->workspace_id)) {
            return true;
        }

        return $user->hasVerifiedEmail()
            && BoardViewer::query()->where('board_id', $board->getKey())->where('email', User::normalizeEmail($user->email))->exists();
    }

    /** Ids of every enabled board this person may read. */
    public static function visibleBoardIds(?User $user): array
    {
        return self::visibleBoardsQuery($user)->pluck('id')->all();
    }

    public static function visibleBoardsQuery(?User $user)
    {
        return Board::query()->enabled()->where(function ($q) use ($user) {
            $q->where('visibility', Board::PUBLIC);

            if ($user) {
                $q->orWhereIn('workspace_id', Membership::query()->select('workspace_id')->where('user_id', $user->getKey())->active());

                if ($user->hasVerifiedEmail()) {
                    $q->orWhereIn('id', BoardViewer::query()->select('board_id')->where('email', User::normalizeEmail($user->email)));
                }
            }
        });
    }

    /**
     * Whether an email address may receive news from this board. Checked when each email
     * is built, so a person removed from a private board gets nothing more.
     */
    public static function emailCanView(Board $board, string $email): bool
    {
        if (! $board->enabled) {
            return false;
        }
        if (! $board->isPrivate()) {
            return true;
        }

        $email = User::normalizeEmail($email);

        $member = User::query()->where('email', $email)
            ->whereIn('id', Membership::query()->select('user_id')->where('workspace_id', $board->workspace_id)->active())
            ->exists();

        return $member || BoardViewer::query()->where('board_id', $board->getKey())->where('email', $email)->exists();
    }
}
