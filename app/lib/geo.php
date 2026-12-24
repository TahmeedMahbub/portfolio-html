<?php
/**
 * IP geolocation with a database cache (an_ip_cache).
 *
 * GEO_PROVIDER: ip-api (default, free, no key, HTTP only) | ipwhois (free, HTTPS)
 *               | ipinfo (HTTPS, needs GEO_IPINFO_TOKEN) | none
 *
 * Successful lookups are cached for GEO_CACHE_DAYS; failures are cached for
 * an hour so an outage or rate limit never slows down every request.
 * The cache is keyed by an HMAC of the IP, so it holds no raw addresses.
 */

declare(strict_types=1);

/**
 * @return array<string,mixed>|null normalised geo record, or null if unavailable
 */
function geo_lookup(string $ip): ?array
{
    $provider = strtolower((string) config('GEO_PROVIDER', 'ip-api'));
    if ($provider === 'none' || $provider === '' || !is_public_ip($ip)) {
        return null;
    }

    $key = hash_hmac('sha256', 'geo|' . $ip, app_secret());
    $cacheDays = max(1, config_int('GEO_CACHE_DAYS', 30));

    $row = db_one('SELECT ok, data, fetched_at FROM an_ip_cache WHERE ip_hash = ?', [$key]);
    if ($row !== null) {
        $age = time() - (int) strtotime((string) $row['fetched_at']);
        if ((int) $row['ok'] === 1 && $age < $cacheDays * 86400) {
            $data = json_decode((string) $row['data'], true);
            return is_array($data) ? $data : null;
        }
        if ((int) $row['ok'] === 0 && $age < 3600) {
            return null; // recent failure: don't hammer the provider
        }
    }

    $data = null;
    $error = null;
    try {
        $data = geo_fetch($provider, $ip);
    } catch (Throwable $e) {
        $error = $e->getMessage();
    }

    if ($data === null) {
        app_log('warning', 'Geo lookup failed', ['provider' => $provider, 'error' => $error]);
        db_exec(
            'REPLACE INTO an_ip_cache (ip_hash, ok, data, fetched_at) VALUES (?, 0, NULL, ?)',
            [$key, now()]
        );
        return null;
    }

    db_exec(
        'REPLACE INTO an_ip_cache (ip_hash, ok, data, fetched_at) VALUES (?, 1, ?, ?)',
        [$key, json_encode($data, JSON_UNESCAPED_UNICODE), now()]
    );
    return $data;
}

/** @return array<string,mixed>|null */
function geo_fetch(string $provider, string $ip): ?array
{
    $timeout = max(1, config_int('GEO_TIMEOUT', 3));

    if ($provider === 'ipinfo') {
        $token = (string) config('GEO_IPINFO_TOKEN', '');
        $raw = http_get('https://ipinfo.io/' . rawurlencode($ip) . '/json' . ($token !== '' ? '?token=' . rawurlencode($token) : ''), $timeout);
        $d = $raw === null ? null : json_decode($raw, true);
        if (!is_array($d) || isset($d['error']) || empty($d['country'])) {
            throw new RuntimeException('ipinfo: ' . substr((string) $raw, 0, 200));
        }
        $loc = explode(',', (string) ($d['loc'] ?? ''));
        $asn = null;
        $isp = $d['org'] ?? null;
        if ($isp && preg_match('/^(AS\d+)\s+(.*)$/', (string) $isp, $m)) {
            $asn = $m[1];
            $isp = $m[2];
        }
        return geo_normalise([
            'country' => geo_country_name((string) $d['country']), 'country_code' => $d['country'],
            'region' => $d['region'] ?? null, 'city' => $d['city'] ?? null, 'zip' => $d['postal'] ?? null,
            'lat' => $loc[0] ?? null, 'lon' => $loc[1] ?? null, 'timezone' => $d['timezone'] ?? null,
            'isp' => $isp, 'org' => $isp, 'asn' => $asn, 'hostname' => $d['hostname'] ?? null,
            'is_mobile' => null, 'is_proxy' => isset($d['privacy']['proxy']) ? ($d['privacy']['proxy'] || !empty($d['privacy']['vpn'])) : null,
            'is_hosting' => $d['privacy']['hosting'] ?? null,
        ]);
    }

    if ($provider === 'ipwhois') {
        $raw = http_get('https://ipwho.is/' . rawurlencode($ip), $timeout);
        $d = $raw === null ? null : json_decode($raw, true);
        if (!is_array($d) || empty($d['success'])) {
            throw new RuntimeException('ipwhois: ' . substr((string) $raw, 0, 200));
        }
        return geo_normalise([
            'country' => $d['country'] ?? null, 'country_code' => $d['country_code'] ?? null,
            'region' => $d['region'] ?? null, 'city' => $d['city'] ?? null, 'zip' => $d['postal'] ?? null,
            'lat' => $d['latitude'] ?? null, 'lon' => $d['longitude'] ?? null,
            'timezone' => $d['timezone']['id'] ?? null,
            'isp' => $d['connection']['isp'] ?? null, 'org' => $d['connection']['org'] ?? null,
            'asn' => isset($d['connection']['asn']) ? 'AS' . $d['connection']['asn'] : null,
            'hostname' => null, 'is_mobile' => null, 'is_proxy' => null, 'is_hosting' => null,
        ]);
    }

    // Default: ip-api.com (free tier is HTTP only, 45 requests/minute).
    $fields = 'status,message,country,countryCode,regionName,city,zip,lat,lon,timezone,isp,org,as,reverse,mobile,proxy,hosting';
    $raw = http_get('http://ip-api.com/json/' . rawurlencode($ip) . '?fields=' . $fields, $timeout);
    $d = $raw === null ? null : json_decode($raw, true);
    if (!is_array($d) || ($d['status'] ?? '') !== 'success') {
        throw new RuntimeException('ip-api: ' . substr((string) $raw, 0, 200));
    }
    $asn = null;
    if (!empty($d['as']) && preg_match('/^(AS\d+)/', (string) $d['as'], $m)) {
        $asn = $m[1];
    }
    return geo_normalise([
        'country' => $d['country'] ?? null, 'country_code' => $d['countryCode'] ?? null,
        'region' => $d['regionName'] ?? null, 'city' => $d['city'] ?? null, 'zip' => $d['zip'] ?? null,
        'lat' => $d['lat'] ?? null, 'lon' => $d['lon'] ?? null, 'timezone' => $d['timezone'] ?? null,
        'isp' => $d['isp'] ?? null, 'org' => $d['org'] ?? null, 'asn' => $asn,
        'hostname' => $d['reverse'] ?? null, 'is_mobile' => $d['mobile'] ?? null,
        'is_proxy' => $d['proxy'] ?? null, 'is_hosting' => $d['hosting'] ?? null,
    ]);
}

/** @return array<string,mixed> */
function geo_normalise(array $g): array
{
    return [
        'country'      => clip($g['country'] ?? null, 100),
        'country_code' => ($cc = clip($g['country_code'] ?? null, 2)) ? strtoupper($cc) : null,
        'region'       => clip($g['region'] ?? null, 100),
        'city'         => clip($g['city'] ?? null, 100),
        'zip'          => clip($g['zip'] ?? null, 20),
        'lat'          => num($g['lat'] ?? null, -90, 90, true),
        'lon'          => num($g['lon'] ?? null, -180, 180, true),
        'timezone'     => clip($g['timezone'] ?? null, 64),
        'isp'          => clip($g['isp'] ?? null, 191),
        'org'          => clip($g['org'] ?? null, 191),
        'asn'          => clip($g['asn'] ?? null, 32),
        'hostname'     => clip($g['hostname'] ?? null, 255),
        'is_mobile'    => flag($g['is_mobile'] ?? null),
        'is_proxy'     => flag($g['is_proxy'] ?? null),
        'is_hosting'   => flag($g['is_hosting'] ?? null),
    ];
}

function geo_country_name(string $code): string
{
    if (class_exists('Locale')) {
        $name = Locale::getDisplayRegion('-' . $code, 'en');
        if ($name !== '' && $name !== $code) {
            return $name;
        }
    }
    return $code;
}

function http_get(string $url, int $timeout): ?string
{
    if (function_exists('curl_init')) {
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT        => $timeout,
            CURLOPT_CONNECTTIMEOUT => $timeout,
            CURLOPT_USERAGENT      => 'portfolio-analytics/1.0',
            CURLOPT_FOLLOWLOCATION => false,
        ]);
        $res = curl_exec($ch);
        $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        if (!is_string($res) || $code >= 500 || $code === 429) {
            return null;
        }
        return $res;
    }
    $ctx = stream_context_create(['http' => ['timeout' => $timeout, 'ignore_errors' => true]]);
    $res = @file_get_contents($url, false, $ctx);
    return is_string($res) ? $res : null;
}
