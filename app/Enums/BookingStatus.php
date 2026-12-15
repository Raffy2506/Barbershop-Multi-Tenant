<?php

namespace App\Enums;

enum BookingStatus: string
{
    case Pending = 'pending';
    case Confirmed = 'confirmed';
    case CheckedIn = 'checked_in';
    case InProgress = 'in_progress';
    case Completed = 'completed';
    case Cancelled = 'cancelled';
    case Expired = 'expired';
    case NoShow = 'no_show';

    /** @return list<string> */
    public static function blocking(): array
    {
        return ['pending', 'confirmed', 'checked_in', 'in_progress', 'completed', 'no_show'];
    }
}
