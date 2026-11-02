<?php

namespace App\ErpApi\Support;

/**
 * Reads the values the ERP needs from a device / position "other" XML (Traccar attributes).
 */
class DeviceData
{
    /** "<info><ignition>true</ignition>...</info>" -> lower-case key => value */
    public static function params($xml): array
    {
        if (empty($xml) || !is_string($xml)) {
            return [];
        }

        try {
            $list = parseXMLToArray($xml);
        } catch (\Throwable $e) {
            return [];
        }

        return is_array($list) ? array_change_key_case($list, CASE_LOWER) : [];
    }

    public static function bool($value): ?bool
    {
        if ($value === null || $value === '') {
            return null;
        }

        $v = strtolower(trim((string)$value));

        if (in_array($v, ['true', '1', 'on', 'yes'], true)) {
            return true;
        }
        if (in_array($v, ['false', '0', 'off', 'no'], true)) {
            return false;
        }

        return null;
    }

    /** ignition / ACC from a raw "other" xml string (used for every track point) */
    public static function ignitionFromXml($xml): ?bool
    {
        if (!is_string($xml) || $xml === '') {
            return null;
        }

        if (preg_match('/<(?:ignition|acc)>\s*([^<\s]+)\s*</i', $xml, $m)) {
            return self::bool($m[1]);
        }

        return null;
    }

    public static function ignition(array $p): ?bool
    {
        foreach (['ignition', 'acc'] as $k) {
            if (array_key_exists($k, $p) && ($b = self::bool($p[$k])) !== null) {
                return $b;
            }
        }

        return null;
    }

    /** vehicle battery connected to the tracker: true / false, null when the tracker does not say */
    public static function externalPower(array $p): ?bool
    {
        if (isset($p['alarm'])) {
            $alarm = strtolower((string)$p['alarm']);

            if (strpos($alarm, 'powerrestored') !== false) {
                return true;
            }
            if (strpos($alarm, 'powercut') !== false || strpos($alarm, 'powerdisconnected') !== false) {
                return false;
            }
        }

        if (array_key_exists('charge', $p) && ($b = self::bool($p['charge'])) !== null) {
            return $b;
        }

        if (isset($p['power']) && is_numeric($p['power'])) {
            return (float)$p['power'] >= 6;   // vehicle voltage
        }

        return null;
    }

    public static function backupBatteryPct(array $p): ?int
    {
        if (isset($p['batterylevel']) && is_numeric($p['batterylevel'])) {
            return (int)max(0, min(100, round((float)$p['batterylevel'])));
        }

        return null;
    }

    public static function satellites(array $p): ?int
    {
        return (isset($p['sat']) && is_numeric($p['sat'])) ? (int)$p['sat'] : null;
    }

    public static function odometerKm(array $p): ?float
    {
        return (isset($p['totaldistance']) && is_numeric($p['totaldistance']))
            ? round(((float)$p['totaldistance']) / 1000, 2)
            : null;
    }
}
