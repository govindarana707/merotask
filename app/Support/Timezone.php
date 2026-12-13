<?php

declare(strict_types=1);

namespace App\Support;

use DateTimeImmutable;
use DateTimeZone;

final class Timezone
{
    public static function toKathmandu(?string $utcTimestamp): ?DateTimeImmutable
    {
        if ($utcTimestamp === null) {
            return null;
        }

        $utc = new DateTimeZone('UTC');
        $timestamp = new DateTimeImmutable($utcTimestamp, $utc);

        return $timestamp->setTimezone(new DateTimeZone('Asia/Kathmandu'));
    }
}
