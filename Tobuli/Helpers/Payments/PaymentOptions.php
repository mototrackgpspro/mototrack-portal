<?php

namespace Tobuli\Helpers\Payments;

/**
 * MotoTrack: which payment methods are switched on and which one is the default, for the website and the mobile
 * apps. Set on Admin > Billing > Payment gateways (the MotoTrack box at the top of the page).
 *
 *   settings('payments.gateways.<gateway>')  1 = on, 0 = off (the switch of each gateway)
 *   settings('payments.default_gateway')     the method shown first and already chosen
 *   settings('payments.bkash' / 'payments.nagad')  merchant keys (the secret ones encrypted, see protect())
 *
 * bKash in sandbox is offered only to the test accounts (the "Test accounts" box, or BKASH_SANDBOX_USERS in .env): sandbox money is not real, but
 * the renewal is.
 */
class PaymentOptions
{
    // The methods of the MotoTrack box on the admin page
    const METHODS = [
        'dgepay' => 'DGePay',
        'bkash'  => 'bKash',
        'nagad'  => 'Nagad',
    ];

    // Methods whose payment is built. Nagad only has its settings for now: customers never see it,
    // even when switched on. When a checkout is built, add it here (and to config/payments.php for the website).
    const READY = ['dgepay', 'bkash'];

    // The merchant fields kept for each method; the secret ones are never shown again on the admin page
    const CREDENTIALS = [
        'bkash' => [
            'app_key'    => ['label' => 'App key', 'secret' => false],
            'app_secret' => ['label' => 'App secret', 'secret' => true],
            'username'   => ['label' => 'Username', 'secret' => false],
            'password'   => ['label' => 'Password', 'secret' => true],
        ],
        'nagad' => [
            'merchant_id'     => ['label' => 'Merchant ID', 'secret' => false],
            'merchant_number' => ['label' => 'Merchant number', 'secret' => false],
            'public_key'      => ['label' => 'Nagad public key', 'secret' => false],
            'private_key'     => ['label' => 'Merchant private key', 'secret' => true],
        ],
    ];

    public static function isReady(string $gateway): bool
    {
        return in_array($gateway, self::READY, true) || !isset(self::METHODS[$gateway]);
    }
    // The methods the mobile apps can pay with today. A method reaches the apps only when it is listed here AND on.
    const APP_METHODS = [
        'dgepay' => 'DGePay',
        'bkash'  => 'bKash',
    ];

    const PROTECTED_PREFIX = 'enc:';

    /** Encrypt a secret before it is saved in the settings. */
    public static function protect(string $value): string
    {
        return $value === '' ? '' : self::PROTECTED_PREFIX . \Illuminate\Support\Facades\Crypt::encryptString($value);
    }

    /** The plain value of a saved setting (also of one saved before secrets were encrypted). '' when unreadable. */
    public static function reveal($value): string
    {
        $value = (string) $value;

        if (strpos($value, self::PROTECTED_PREFIX) !== 0) {
            return $value;
        }

        try {
            return \Illuminate\Support\Facades\Crypt::decryptString(substr($value, strlen(self::PROTECTED_PREFIX)));
        } catch (\Throwable $e) {
            \Log::error('PaymentOptions: a saved key cannot be read. Was it saved by a server with another APP_KEY?');

            return '';
        }
    }

    public static function isBkashTester($userId): bool
    {
        return $userId && in_array((int) $userId, self::bkashTesters(), true);
    }

    /** User ids: the ones saved on the admin page and the ones in BKASH_SANDBOX_USERS (.env). */
    public static function bkashTesters(): array
    {
        $saved = (array) settings('payments.bkash');

        return array_values(array_unique(array_map('intval', array_merge(
            (array) config('bkash.sandbox_users'),
            (array) ($saved['testers'] ?? [])
        ))));
    }

    /**
     * The users typed in the "Test accounts" box, one per line or comma: user id, login (email / username) or phone.
     *
     * @return array ['ids' => int[], 'unknown' => string[]] unknown: nobody found, or more than one user
     */
    public static function findTesters(string $text): array
    {
        $ids = [];
        $unknown = [];

        foreach (array_filter(array_map('trim', preg_split('/[\r\n,]+/', $text))) as $entry) {
            // a mobile number is compared by its last 10 digits (01..., 8801..., +880 1...)
            $isPhone = preg_match('/(1[3-9]\d{8})$/', preg_replace('/[\s\-]+/', '', $entry), $phone);

            $found = \Tobuli\Entities\User::where(function ($query) use ($entry, $isPhone, $phone) {
                $query->where('email', $entry)->orWhere('username', $entry);
                if ($isPhone) {
                    $query->orWhere('phone_number', 'like', '%' . $phone[1]);
                } elseif (ctype_digit($entry)) {
                    $query->orWhere('id', (int) $entry);
                }
            })->limit(2)->pluck('id');

            if ($found->count() === 1) {
                $ids[] = (int) $found->first();
            } else {
                $unknown[] = $entry;
            }
        }

        return ['ids' => array_values(array_unique($ids)), 'unknown' => $unknown];
    }

    /**
     * Is bKash shown to this user (when it is switched on)?
     * Sandbox: to the test accounts, also before bKash accepted the keys. Never to others: sandbox money is not real.
     * Live: to everyone, once bKash accepted the keys. Before that every payment would fail for the customers.
     */
    public static function isBkashOpenFor($user): bool
    {
        $client = Bkash\BkashClient::fromSettings();

        return $client->isSandbox()
            ? $client->isConfigured() && self::isBkashTester($user->id ?? null)
            : $client->isVerified();
    }

    /** Is this gateway switched on? DGePay counts as on until its switch is saved, like before the switch existed. */
    public static function isSwitchedOn(string $gateway): bool
    {
        $value = settings('payments.gateways.' . $gateway);

        if ($value === null && $gateway === 'dgepay') {
            return true;
        }

        return !empty($value);
    }

    /**
     * Every gateway that is visible (config/payments.php) and switched on, the default first.
     *
     * @param \Tobuli\Entities\User|null $user who wants to pay (only matters for bKash in sandbox)
     */
    public static function enabled($user = null): array
    {
        $list = [];
        foreach (config('payments') as $gateway => $config) {
            if (!empty($config['visible']) && self::isSwitchedOn($gateway) && self::isReady($gateway)
                && ($gateway !== 'bkash' || self::isBkashOpenFor($user))) {
                $list[] = $gateway;
            }
        }

        return self::defaultFirst($list);
    }

    public static function isEnabled(string $gateway, $user = null): bool
    {
        return in_array($gateway, self::enabled($user), true);
    }

    /** The default chosen by the admin when it is on, otherwise the first method that is on (null when none is). */
    public static function defaultGateway(): ?string
    {
        $list = self::enabled();

        return $list[0] ?? null;
    }

    /**
     * What the mobile apps get in GET /api/app-settings:
     * { enabled: bool, default: 'dgepay'|null, methods: [{ key: 'dgepay', name: 'DGePay' }] } (default first)
     */
    public static function forApp($user = null): array
    {
        $methods = [];
        foreach (self::enabled($user) as $gateway) {
            if (isset(self::APP_METHODS[$gateway])) {
                $methods[] = ['key' => $gateway, 'name' => self::APP_METHODS[$gateway]];
            }
        }

        return [
            'enabled' => count($methods) > 0,
            'default' => $methods[0]['key'] ?? null,
            'methods' => $methods,
        ];
    }

    private static function defaultFirst(array $list): array
    {
        $default = settings('payments.default_gateway');
        if ($default && in_array($default, $list, true)) {
            $list = array_merge([$default], array_values(array_diff($list, [$default])));
        }

        return array_values($list);
    }
}
