<?php

namespace App\Enums;

enum ShippingStatus: string
{
    case DalamProses = 'dalam_proses';
    case Terkirim = 'terkirim';
    case Return = 'return';
    case Bermasalah = 'bermasalah';
    case ProsesCair = 'proses_cair';

    /**
     * @return array<int, string>
     */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}

