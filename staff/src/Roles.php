<?php

namespace Staff;

use Tobuli\Entities\User;

/**
 * The two staff roles added by this module (stored in users.group_id like the built-in roles).
 */
class Roles
{
    const REGIONAL_HEAD = 7;
    const SALES = 8;

    public static function isStaff($user): bool
    {
        return $user instanceof User && in_array((int) $user->group_id, [self::REGIONAL_HEAD, self::SALES], true);
    }

    public static function isRegionalHead($user): bool
    {
        return $user instanceof User && (int) $user->group_id === self::REGIONAL_HEAD;
    }

    public static function isSales($user): bool
    {
        return $user instanceof User && (int) $user->group_id === self::SALES;
    }

    public static function label($user): string
    {
        if (self::isRegionalHead($user)) return 'Regional Head';
        if (self::isSales($user)) return 'Sales';

        return '';
    }
}
