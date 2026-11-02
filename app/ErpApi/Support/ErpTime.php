<?php

namespace App\ErpApi\Support;

use DateTime;
use DateTimeZone;
use InvalidArgumentException;

/**
 * Time rules of the ERP API: every time in and out is UTC, ISO 8601, e.g. 2026-11-01T08:30:00Z.
 * MotoTrack stores all GPS times in Bangladesh time (server timezone Asia/Dhaka).
 */
class ErpTime
{
    const LOCAL = 'Asia/Dhaka';
    const ISO   = 'Y-m-d\TH:i:s\Z';

    /** database value (Bangladesh time) -> "2026-11-01T08:30:00Z", null when empty */
    public static function out($value): ?string
    {
        if (empty($value) || substr((string)$value, 0, 4) === '0000') {
            return null;
        }

        try {
            $d = new DateTime((string)$value, new DateTimeZone(self::LOCAL));
        } catch (\Throwable $e) {
            return null;
        }

        return $d->setTimezone(new DateTimeZone('UTC'))->format(self::ISO);
    }

    /** unix seconds -> ISO UTC */
    public static function fromTimestamp(int $ts): string
    {
        return gmdate(self::ISO, $ts);
    }

    /** database value (Bangladesh time) -> unix seconds, null when empty */
    public static function stamp($value): ?int
    {
        if (empty($value) || substr((string)$value, 0, 4) === '0000') {
            return null;
        }

        $ts = strtotime((string)$value);

        return $ts ?: null;
    }

    /**
     * Request parameter (ISO 8601, with Z or an offset; no zone = UTC) -> unix seconds.
     * @throws InvalidArgumentException
     */
    public static function parse(?string $value): int
    {
        $value = trim((string)$value);

        if (!preg_match('/^\d{4}-\d{2}-\d{2}([T ]\d{2}:\d{2}(:\d{2}(\.\d+)?)?)?(Z|[+-]\d{2}:?\d{2})?$/i', $value)) {
            throw new InvalidArgumentException('Use ISO 8601, for example 2026-11-01T08:30:00Z');
        }

        try {
            $d = new DateTime($value, new DateTimeZone('UTC'));
        } catch (\Throwable $e) {
            throw new InvalidArgumentException('Use ISO 8601, for example 2026-11-01T08:30:00Z');
        }

        return $d->getTimestamp();
    }

    /** unix seconds -> database value (Bangladesh time) */
    public static function toDb(int $ts): string
    {
        $d = new DateTime('@' . $ts);

        return $d->setTimezone(new DateTimeZone(self::LOCAL))->format('Y-m-d H:i:s');
    }
}
