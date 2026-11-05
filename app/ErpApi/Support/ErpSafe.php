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

    /** published Cloudflare ranges (https://www.cloudflare.com/ips/) */
    const CLOUDFLARE_RANGES = [
        '173.245.48.0/20', '103.21.244.0/22', '103.22.200.0/22', '103.31.4.0/22', '141.101.64.0/18',
        '108.162.192.0/18', '190.93.240.0/20', '188.114.96.0/20', '197.234.240.0/22', '198.41.128.0/17',
        '162.158.0.0/15', '104.16.0.0/13', '104.24.0.0/14', '172.64.0.0/13', '131.0.72.0/22',
        '2400:cb00::/32', '2606:4700::/32', '2803:f800::/32', '2405:b500::/32', '2405:8100::/32',
        '2a06:98c0::/29', '2c0f:f248::/32',
    ];

    /**
     * The caller's real address for rate limits. $request->ip() cannot be used: the app trusts every proxy, so a caller
     * can send any X-Forwarded-For and get a new "address" on every request. Here: the connecting address, and
     * CF-Connecting-IP only when the request really came from Cloudflare.
     */
    public static function clientIp(\Illuminate\Http\Request $request): string
    {
        $remote = (string)$request->server('REMOTE_ADDR');
        $cf     = (string)$request->header('CF-Connecting-IP');

        if ($cf !== '' && filter_var($cf, FILTER_VALIDATE_IP) && self::inRanges($remote, self::CLOUDFLARE_RANGES)) {
            return $cf;
        }

        return $remote;
    }

    public static function inRanges(string $ip, array $ranges): bool
    {
        $ipBin = @inet_pton($ip);

        if ($ipBin === false) {
            return false;
        }

        foreach ($ranges as $range) {
            list($subnet, $bits) = explode('/', $range, 2) + [1 => null];
            $netBin = @inet_pton($subnet);

            if ($netBin === false || strlen($ipBin) !== strlen($netBin)) {
                continue;
            }

            $bits  = $bits === null ? strlen($netBin) * 8 : (int)$bits;
            $bytes = intdiv($bits, 8);
            $rest  = $bits % 8;

            if ($bytes && substr($ipBin, 0, $bytes) !== substr($netBin, 0, $bytes)) {
                continue;
            }

            if ($rest) {
                $mask = (0xFF << (8 - $rest)) & 0xFF;

                if ((ord($ipBin[$bytes]) & $mask) !== (ord($netBin[$bytes]) & $mask)) {
                    continue;
                }
            }

            return true;
        }

        return false;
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
