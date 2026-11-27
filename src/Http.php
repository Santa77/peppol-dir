<?php

declare(strict_types=1);

namespace Santa77\PeppolDir;

use RuntimeException;

/** @internal */
final class Http
{
    public static function host(string $url, bool $allowQuery = true): string
    {
        $parts = parse_url($url);
        $host = strtolower($parts['host'] ?? '');
        if (strtolower($parts['scheme'] ?? '') !== 'https'
            || !preg_match('/\A(?=.{1,253}\z)(?:[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z][a-z0-9-]*\z/', $host)
            || ($parts['port'] ?? 443) !== 443
            || isset($parts['user']) || isset($parts['pass']) || isset($parts['fragment'])
            || (!$allowQuery && isset($parts['query']))
            || preg_match('/[\x00-\x20\x7f]/', $url) || str_contains($url, chr(92))) {
            throw new RuntimeException('Expected a public HTTPS URL on port 443.');
        }
        return $host;
    }

    public static function get(string $url): array
    {
        $host = self::host($url);
        $addresses = array_filter(gethostbynamel($host . '.') ?: [], static fn (string $ip): bool =>
            filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4 | FILTER_FLAG_GLOBAL_RANGE) !== false
        );
        if ($addresses === []) {
            throw new RuntimeException('Lookup host has no public IPv4 address.');
        }

        $body = '';
        $location = null;
        $curl = curl_init($url);
        curl_setopt_array($curl, [
            CURLOPT_PROTOCOLS => CURLPROTO_HTTPS,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_PROXY => '',
            CURLOPT_RESOLVE => [$host . ':443:' . implode(',', array_unique($addresses))],
            CURLOPT_CONNECTTIMEOUT_MS => 2000,
            CURLOPT_TIMEOUT_MS => 5000,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
            CURLOPT_USERAGENT => 'santa77-peppol-dir/0.1',
            CURLOPT_HTTPHEADER => [
                'Accept: ' . (in_array($host, ['cloudflare-dns.com', 'dns.google'], true)
                    ? 'application/dns-json'
                    : 'application/json, application/xml, text/xml'),
            ],
            CURLOPT_HEADERFUNCTION => static function ($curl, string $line) use (&$location): int {
                if (str_starts_with($line, 'HTTP/')) {
                    $location = null;
                } elseif (stripos($line, 'Location:') === 0) {
                    $location = trim(substr($line, 9));
                }
                return strlen($line);
            },
            CURLOPT_WRITEFUNCTION => static function ($curl, string $chunk) use (&$body): int {
                if (strlen($body) + strlen($chunk) > 2_097_152) {
                    return 0;
                }
                $body .= $chunk;
                return strlen($chunk);
            },
        ]);
        try {
            if (curl_exec($curl) === false) {
                throw new RuntimeException('HTTPS request failed: ' . curl_error($curl));
            }
            return [(int) curl_getinfo($curl, CURLINFO_RESPONSE_CODE), $body, $location];
        } finally {
            unset($curl);
        }
    }
}
