<?php

namespace App\Enums;

enum PostStatus: string
{
    case Open = 'open';
    case Planned = 'planned';
    case InProgress = 'in_progress';
    case Shipped = 'shipped';
    case Declined = 'declined';

    public function label(): string
    {
        return match ($this) {
            self::InProgress => 'In progress',
            default => ucfirst($this->value),
        };
    }

    /** Position on the delivery path. Declined sits off the path. */
    private function step(): int
    {
        return match ($this) {
            self::Open => 0,
            self::Planned => 1,
            self::InProgress => 2,
            self::Shipped => 3,
            self::Declined => -1,
        };
    }

    /**
     * Requests advance from open towards shipped. A manager may decline an
     * unshipped request or reopen a declined or shipped one; both need a
     * public explanation.
     */
    public function canBecome(self $to): bool
    {
        if ($to === $this) {
            return false;
        }

        return match (true) {
            $to === self::Declined => $this !== self::Shipped,
            $this === self::Declined => $to === self::Open,
            $this === self::Shipped => $to === self::Open,
            default => $to->step() > $this->step(),
        };
    }

    public function needsExplanation(self $from): bool
    {
        return $this === self::Declined || ($this === self::Open && $from !== self::Open);
    }

    /** @return list<self> */
    public static function roadmap(): array
    {
        return [self::Planned, self::InProgress, self::Shipped];
    }
}
