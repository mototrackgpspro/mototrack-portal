<?php

namespace Tobuli\Helpers\SMS;

use Illuminate\Support\Collection;

/**
 * MotoTrack: who gets a customer SMS (expiry reminders, expired notice, payment confirmation).
 *
 * Only customer accounts. Staff accounts are attached to many / all devices so they can see them -
 * they must not get the customers' SMS:
 *   admin (group 1), manager / reseller (3), operator (5), supervisor (6).
 * Accounts without a phone number are skipped, and one phone number gets the SMS only once.
 */
class CustomerSmsRecipients
{
    const STAFF_GROUPS = [1, 3, 5, 6];

    public static function isCustomer($user): bool
    {
        if (! $user || in_array((int) $user->group_id, self::STAFF_GROUPS, true)) {
            return false;
        }

        // MotoTrack: billing / expiry / payment SMS and push go only to the main account, never sub-accounts
        if (method_exists($user, 'isSubAccount') && $user->isSubAccount()) {
            return false;
        }

        return true;
    }

    /** Customer users of a device that have a phone number (unique by number). */
    public static function forDevice($device): Collection
    {
        if (! $device) {
            return collect();
        }

        $users = $device->relationLoaded('users') ? $device->users : $device->users()->get();

        return self::filter($users);
    }

    /** All customer users of a device (unique by user id), even without a phone number (e.g. for FCM push). */
    public static function customersForDevice($device): Collection
    {
        if (! $device) {
            return collect();
        }

        $users = $device->relationLoaded('users') ? $device->users : $device->users()->get();

        return collect($users)
            ->filter(function ($user) {
                return self::isCustomer($user);
            })
            ->unique('id')
            ->values();
    }

    public static function filter($users): Collection
    {
        $seen = [];

        return collect($users)->filter(function ($user) use (&$seen) {
            if (! self::isCustomer($user)) {
                return false;
            }

            $phone = trim((string) $user->phone_number);
            if ($phone === '') {
                return false;
            }

            $key = substr(preg_replace('/\D+/', '', $phone), -10);
            if (isset($seen[$key])) {
                return false;
            }
            $seen[$key] = true;

            return true;
        })->values();
    }
}
