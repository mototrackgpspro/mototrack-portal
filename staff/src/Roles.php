<?php

namespace Staff;

use Tobuli\Entities\User;

/**
 * The staff roles of this module (National now works in the normal admin portal like a Manager over all regions, so it is not confined to /staff) (stored in users.group_id like the built-in roles).
 */
class Roles
{
    const REGIONAL_HEAD = 7;
    const SALES = 8;
    /** National: like a Regional Head but for every region, and read-only (cannot edit vehicles). */
    const NATIONAL = 9;

    public static function isStaff($user): bool
    {
        return $user instanceof User && in_array((int) $user->group_id, [self::REGIONAL_HEAD, self::SALES], true);
    }

    /** Regional Head or National: the "head" pages (customers, vehicles, payments, reports). */
    public static function isRegionalHead($user): bool
    {
        return $user instanceof User && in_array((int) $user->group_id, [self::REGIONAL_HEAD, self::NATIONAL], true);
    }

    public static function isNational($user): bool
    {
        return $user instanceof User && (int) $user->group_id === self::NATIONAL;
    }

    /** Only a real Regional Head may change vehicle icon / plate. */
    public static function canEdit($user): bool
    {
        return $user instanceof User && (int) $user->group_id === self::REGIONAL_HEAD;
    }

    public static function isSales($user): bool
    {
        return $user instanceof User && (int) $user->group_id === self::SALES;
    }

    public static function label($user): string
    {
        if (self::isNational($user)) return 'National';
        if (self::isRegionalHead($user)) return 'Regional Head';
        if (self::isSales($user)) return 'Sales';

        return '';
    }
}
