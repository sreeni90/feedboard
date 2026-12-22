<?php

namespace App\Enums;

enum Moderation: string
{
    case Pending = 'pending';
    case Approved = 'approved';
    case Hidden = 'hidden';

    public function label(): string
    {
        return ucfirst($this->value);
    }

    /** Pending items are approved or hidden; a published item can be hidden and a hidden one restored. */
    public function canBecome(self $to): bool
    {
        return match ($this) {
            self::Pending => $to !== self::Pending,
            self::Approved => $to === self::Hidden,
            self::Hidden => $to === self::Approved,
        };
    }
}
