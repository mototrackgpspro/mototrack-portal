<?php

namespace Tobuli\Helpers\Payments;

/**
 * MotoTrack: which payment methods are switched on and which one is the default, for the website and the mobile
 * apps. Set on Admin > Billing > Payment gateways (the MotoTrack box at the top of the page).
 *
 *   settings('payments.gateways.<gateway>')  1 = on, 0 = off (the switch of each gateway)
 *   settings('payments.default_gateway')     the method shown first and already chosen
 */
class PaymentOptions
{
    // The methods the mobile apps can pay with today. A method reaches the apps only when it is listed here AND on.
    const APP_METHODS = [
        'dgepay' => 'DGePay',
    ];

    /** Is this gateway switched on? DGePay counts as on until its switch is saved, like before the switch existed. */
    public static function isSwitchedOn(string $gateway): bool
    {
        $value = settings('payments.gateways.' . $gateway);

        if ($value === null && $gateway === 'dgepay') {
            return true;
        }

        return !empty($value);
    }

    /** Every gateway that is visible (config/payments.php) and switched on, the default first. */
    public static function enabled(): array
    {
        $list = [];
        foreach (config('payments') as $gateway => $config) {
            if (!empty($config['visible']) && self::isSwitchedOn($gateway)) {
                $list[] = $gateway;
            }
        }

        return self::defaultFirst($list);
    }

    public static function isEnabled(string $gateway): bool
    {
        return in_array($gateway, self::enabled(), true);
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
    public static function forApp(): array
    {
        $methods = [];
        foreach (self::enabled() as $gateway) {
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
