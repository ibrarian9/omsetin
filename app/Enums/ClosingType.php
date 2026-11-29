<?php

namespace App\Enums;

enum ClosingType: string
{
    case NewOrder = 'O';
    case FollowUp = 'F';
    case Repeat = 'R';
    case FollowUpDb = 'F_DB';
    case RepeatDb = 'R_DB';

    /**
     * @return array<int, string>
     */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}

