<?php

namespace App\Support;

use Carbon\CarbonInterface;

class Iso
{
    /**
     * Дата в формате ISO-8601 с миллисекундами в UTC: 2032-01-31T21:59:35.000Z
     */
    public static function date(?CarbonInterface $date): ?string
    {
        return $date?->copy()->utc()->format('Y-m-d\TH:i:s.v\Z');
    }
}
