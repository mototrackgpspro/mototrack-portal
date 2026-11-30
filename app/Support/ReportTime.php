<?php namespace App\Support;

/**
 * MotoTrack: date and time handling of the reports.
 *
 * Positions and events are stored in Bangladesh time and PHP runs on Asia/Dhaka, so a selected date and time is
 * compared exactly as it is: the account's time zone offset must not be added a second time (the same rule as the
 * Alert and Trip reports). Only on a UTC server the account's offset is used.
 */
class ReportTime
{
    public static function isLocal(): bool
    {
        return date_default_timezone_get() !== 'UTC';
    }

    /** selected date and time -> the value to compare with the stored time */
    public static function from($value, $format = 'Y-m-d H:i:s')
    {
        return self::isLocal() ? date($format, strtotime($value)) : \Formatter::time()->reverse($value, $format);
    }

    /** stored date and time -> the value to show */
    public static function show($value, $format = 'Y-m-d H:i:s')
    {
        return self::isLocal() ? date($format, strtotime($value)) : \Formatter::time()->convert($value, $format);
    }

    /**
     * A time-of-day window (for example 06:00 - 12:00) applies to every day of the range. The first and last date
     * and time are limited by the query itself; this also limits the days in between. $from / $to are "H:i".
     */
    public static function dailyWindow($query, string $from, string $to)
    {
        if (!self::isLocal() || ($from === '00:00' && $to === '23:59')) {
            return $query;
        }

        return $query
            ->whereRaw('TIME(time) >= ?', [$from . ':00'])
            ->whereRaw('TIME(time) <= ?', [$to . ($to === '23:59' ? ':59' : ':00')]);
    }
}
