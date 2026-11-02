<?php

namespace App\ErpApi\Support;

/**
 * Safety rules of the ERP API: what text an ERP may store and which webhook addresses are allowed.
 */
class ErpSafe
{
    /**
     * Text an ERP may write (plate number, device name): letters of any language, digits, space and . , - _ / ( ) # & ' + :
     * Anything else (< > " ` ; { } \ $ = control characters ...) is refused, so no script or markup can be stored.
     *
     * @throws ErpApiException
     */
    public static function text($value, string $field, int $max = 100): string
    {
        if (!is_scalar($value) || is_bool($value)) {
            throw new ErpApiException('INVALID_PARAMETER', "{$field} must be text.", 422);
        }

        $value = trim(preg_replace('/\s+/u', ' ', (string)$value));

        if ($value !== '' && !preg_match('/^[\p{L}\p{N}\p{M} .,\-_\/()#&\'+:]+$/u', $value)) {
            throw new ErpApiException(
                'INVALID_PARAMETER',
                "{$field} may only contain letters, digits, spaces and . , - _ / ( ) # & ' + :",
                422
            );
        }

        if (mb_strlen($value) > $max) {
            throw new ErpApiException('INVALID_PARAMETER', "{$field} can be at most {$max} characters.", 422);
        }

        return $value;
    }

    /** an IMEI / identifier taken from a request: short, plain characters only */
    public static function imei($value): string
    {
        if (!is_scalar($value) || is_bool($value)) {
            throw new ErpApiException('INVALID_PARAMETER', 'imei must be text.', 422);
        }

        $value = trim((string)$value);

        if ($value === '') {
            throw new ErpApiException('INVALID_PARAMETER', 'imei is required.', 422);
        }

        if (!preg_match('/^[A-Za-z0-9_\-]{1,40}$/', $value)) {
            throw new ErpApiException('INVALID_PARAMETER', 'imei has characters that are not allowed.', 422);
        }

        return $value;
    }

    /**
     * A webhook address must be https, on a normal port, without a login in the URL, and must point to the public
     * internet (never to this server, a private network or a cloud metadata address).
     *
     * @return string|null null when the address is fine, otherwise the reason
     */
    public static function webhookProblem(string $url): ?string
    {
        return self::resolveWebhook($url)['error'];
    }

    /**
     * @return array{error:?string, host:?string, port:int, ip:?string}
     */
    public static function resolveWebhook(string $url): array
    {
        $fail = function ($m) {
            return ['error' => $m, 'host' => null, 'port' => 443, 'ip' => null];
        };

        $p = parse_url($url);

        if (!$p || strtolower($p['scheme'] ?? '') !== 'https' || empty($p['host'])) {
            return $fail('The webhook address must start with https://');
        }
        if (isset($p['user']) || isset($p['pass'])) {
            return $fail('The webhook address cannot contain a user name or password.');
        }

        $port = (int)($p['port'] ?? 443);
        if (!in_array($port, [443, 8443], true)) {
            return $fail('The webhook address must use port 443 (or 8443).');
        }

        $host = strtolower(trim($p['host'], '[]'));

        if ($host === 'localhost' || substr($host, -10) === '.localhost' || substr($host, -9) === '.internal' || substr($host, -6) === '.local') {
            return $fail('The webhook address cannot point to this server or a private network.');
        }

        $ips = [];
        if (filter_var($host, FILTER_VALIDATE_IP)) {
            $ips = [$host];
        } else {
            foreach (@dns_get_record($host, DNS_A | DNS_AAAA) ?: [] as $r) {
                $ips[] = $r['ip'] ?? ($r['ipv6'] ?? null);
            }
            $ips = array_values(array_filter($ips));
        }

        if (!$ips) {
            return $fail('The webhook host name does not resolve.');
        }

        foreach ($ips as $ip) {
            if (!filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
                return $fail('The webhook address points to a private or reserved network, which is not allowed.');
            }
        }

        return ['error' => null, 'host' => $host, 'port' => $port, 'ip' => $ips[0]];
    }
}
