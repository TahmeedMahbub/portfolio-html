<?php
/**
 * Traffic-source classification ("channel" + a readable source name).
 *
 * Channels: direct, organic, social, referral, email, paid, campaign
 */

declare(strict_types=1);

/**
 * @param array<string,?string> $utm  keys: source, medium, campaign, ref
 * @return array{channel:string,source:?string}
 */
function classify_source(?string $refHost, array $utm, ?string $inApp, string $ownHost): array
{
    $host = $refHost ? strtolower((string) preg_replace('/^www\./i', '', $refHost)) : null;
    if ($host !== null && $ownHost !== '' && ($host === strtolower($ownHost) || substr($host, -strlen('.' . $ownHost)) === '.' . strtolower($ownHost))) {
        $host = null; // internal navigation is not a source
    }

    $medium = strtolower((string) ($utm['medium'] ?? ''));
    $usource = strtolower((string) ($utm['source'] ?? ''));
    $ref = (string) ($utm['ref'] ?? '');

    $known = known_source($host ?? '') ?? known_source($usource) ?? known_source(strtolower($ref));
    $name = $known['name'] ?? ($utm['source'] ?? ($ref !== '' ? $ref : ($host ?? ($inApp ?: null))));

    if (preg_match('/^(cpc|ppc|paid|paidsearch|paid_social|display|banner|cpm)$/', $medium)) {
        return ['channel' => 'paid', 'source' => $name];
    }
    if ($medium === 'email' || $medium === 'newsletter') {
        return ['channel' => 'email', 'source' => $name];
    }
    if ($medium === 'social' || $medium === 'social-network' || $medium === 'sm') {
        return ['channel' => 'social', 'source' => $name];
    }
    if ($known !== null) {
        return ['channel' => $known['channel'], 'source' => $known['name']];
    }
    if ($usource !== '' || $ref !== '') {
        return ['channel' => 'campaign', 'source' => $name];
    }
    if ($host !== null) {
        return ['channel' => 'referral', 'source' => $host];
    }
    if ($inApp) {
        // In-app browsers often strip the referrer; the app is the source.
        return ['channel' => 'social', 'source' => $inApp];
    }
    return ['channel' => 'direct', 'source' => null];
}

/** @return array{channel:string,name:string}|null */
function known_source(string $s): ?array
{
    if ($s === '') {
        return null;
    }
    $rules = [
        // pattern => [channel, name]  (first match wins)
        '/(^|\.)mail\.google\.com$|(^|\.)outlook\.(live|office)\.com$|^gmail$/' => ['email', 'Webmail'],
        '/(^|\.)google\.[a-z.]+$|^google$/'           => ['organic', 'Google'],
        '/(^|\.)bing\.com$|^bing$/'                   => ['organic', 'Bing'],
        '/(^|\.)duckduckgo\.com$|^duckduckgo$/'       => ['organic', 'DuckDuckGo'],
        '/(^|\.)search\.yahoo\.com$|^yahoo$/'         => ['organic', 'Yahoo'],
        '/(^|\.)yandex\.[a-z.]+$|^yandex$/'           => ['organic', 'Yandex'],
        '/(^|\.)baidu\.com$/'                         => ['organic', 'Baidu'],
        '/(^|\.)ecosia\.org$/'                        => ['organic', 'Ecosia'],
        '/(^|\.)search\.brave\.com$/'                 => ['organic', 'Brave Search'],
        '/(^|\.)(chatgpt\.com|openai\.com)$|^chatgpt$/' => ['referral', 'ChatGPT'],
        '/(^|\.)perplexity\.ai$/'                     => ['referral', 'Perplexity'],
        '/(^|\.)linkedin\.com$|^lnkd\.in$|^linkedin$/' => ['social', 'LinkedIn'],
        '/(^|\.)facebook\.com$|^fb\.me$|^l\.facebook\.com$|^facebook$|^fb$/' => ['social', 'Facebook'],
        '/(^|\.)instagram\.com$|^instagram$|^ig$/'    => ['social', 'Instagram'],
        '/^t\.co$|(^|\.)twitter\.com$|^x\.com$|^twitter$|^x$/' => ['social', 'Twitter/X'],
        '/(^|\.)reddit\.com$|^reddit$/'               => ['social', 'Reddit'],
        '/(^|\.)youtube\.com$|^youtu\.be$|^youtube$/' => ['social', 'YouTube'],
        '/(^|\.)github\.com$|^github$/'               => ['social', 'GitHub'],
        '/(^|\.)whatsapp\.com$|^wa\.me$|^whatsapp$/'  => ['social', 'WhatsApp'],
        '/(^|\.)t\.me$|(^|\.)telegram\.org$|^telegram$/' => ['social', 'Telegram'],
        '/(^|\.)messenger\.com$|^messenger$/'         => ['social', 'Messenger'],
        '/(^|\.)discord\.com$|^discord$/'             => ['social', 'Discord'],
        '/(^|\.)slack\.com$|^slack$/'                 => ['social', 'Slack'],
    ];
    foreach ($rules as $re => $info) {
        if (preg_match($re, $s)) {
            return ['channel' => $info[0], 'name' => $info[1]];
        }
    }
    return null;
}
