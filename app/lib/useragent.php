<?php
/**
 * User-Agent parsing and bot detection. Dependency-free and intentionally
 * small: it covers the browsers/OSes that matter for a portfolio audience.
 */

declare(strict_types=1);

/**
 * @return array{browser:?string,browser_version:?string,os:?string,os_version:?string,
 *               device_type:string,device_model:?string,in_app:?string,is_bot:int,bot_reason:?string}
 */
function parse_ua(string $ua): array
{
    $out = [
        'browser' => null, 'browser_version' => null,
        'os' => null, 'os_version' => null,
        'device_type' => 'desktop', 'device_model' => null,
        'in_app' => null, 'is_bot' => 0, 'bot_reason' => null,
    ];

    $browsers = [
        '#EdgA?/([\d.]+)|EdgiOS/([\d.]+)#'      => 'Edge',
        '#OPR/([\d.]+)|OPiOS/([\d.]+)#'         => 'Opera',
        '#SamsungBrowser/([\d.]+)#'             => 'Samsung Internet',
        '#YaBrowser/([\d.]+)#'                  => 'Yandex',
        '#UCBrowser/([\d.]+)#'                  => 'UC Browser',
        '#Vivaldi/([\d.]+)#'                    => 'Vivaldi',
        '#Brave/([\d.]+)#'                      => 'Brave',
        '#DuckDuckGo/([\d.]+)#'                 => 'DuckDuckGo',
        '#Firefox/([\d.]+)|FxiOS/([\d.]+)#'     => 'Firefox',
        '#CriOS/([\d.]+)#'                      => 'Chrome',
        '#Chrome/([\d.]+)#'                     => 'Chrome',
        '#Version/([\d.]+).*Safari/#'           => 'Safari',
        '#MSIE ([\d.]+)|Trident/.*rv:([\d.]+)#' => 'Internet Explorer',
    ];
    foreach ($browsers as $re => $name) {
        if (preg_match($re, $ua, $m)) {
            $out['browser'] = $name;
            for ($i = count($m) - 1; $i >= 1; $i--) {
                if ($m[$i] !== '') {
                    $out['browser_version'] = clip($m[$i], 32);
                    break;
                }
            }
            break;
        }
    }

    if (preg_match('#Windows NT ([\d.]+)#', $ua, $m)) {
        $map = ['10.0' => '10/11', '6.3' => '8.1', '6.2' => '8', '6.1' => '7', '6.0' => 'Vista', '5.1' => 'XP'];
        $out['os'] = 'Windows';
        $out['os_version'] = $map[$m[1]] ?? $m[1];
    } elseif (preg_match('#iPad.*?OS ([\d_]+)#', $ua, $m)) {
        $out['os'] = 'iPadOS';
        $out['os_version'] = str_replace('_', '.', $m[1]);
    } elseif (preg_match('#(?:iPhone|iPod).*?OS ([\d_]+)#', $ua, $m)) {
        $out['os'] = 'iOS';
        $out['os_version'] = str_replace('_', '.', $m[1]);
    } elseif (preg_match('#Android ([\d.]+)#', $ua, $m)) {
        $out['os'] = 'Android';
        $out['os_version'] = $m[1];
    } elseif (preg_match('#Mac OS X ([\d_.]+)#', $ua, $m)) {
        $out['os'] = 'macOS';
        $out['os_version'] = str_replace('_', '.', $m[1]);
    } elseif (strpos($ua, 'CrOS') !== false) {
        $out['os'] = 'ChromeOS';
    } elseif (stripos($ua, 'Linux') !== false) {
        $out['os'] = 'Linux';
    }

    if (preg_match('#iPad|Tablet|PlayBook|Android(?!.*Mobile)#i', $ua)) {
        $out['device_type'] = 'tablet';
    } elseif (preg_match('#Mobi|iPhone|iPod|Android|Windows Phone|BlackBerry|Opera Mini#i', $ua)) {
        $out['device_type'] = 'mobile';
    }

    if (preg_match('#\b(iPhone|iPad|iPod)\b#', $ua, $m)) {
        $out['device_model'] = $m[1];
    } elseif (preg_match('#Android [\d.]+; (?:[a-z]{2}[-_][a-z]{2}; )?([^;)]+?)(?: Build/|\))#i', $ua, $m)) {
        $model = trim($m[1]);
        if ($model !== 'K' && $model !== 'wv') {
            $out['device_model'] = clip($model, 100);
        }
    }

    $apps = [
        'LinkedInApp' => 'LinkedIn', 'FBAN' => 'Facebook', 'FBAV' => 'Facebook', 'FB_IAB' => 'Facebook',
        'Instagram' => 'Instagram', 'Twitter' => 'Twitter/X', 'Snapchat' => 'Snapchat', 'Line/' => 'LINE',
        'GSA/' => 'Google App', 'Telegram' => 'Telegram', 'MicroMessenger' => 'WeChat', 'Messenger' => 'Messenger',
        'WhatsApp' => 'WhatsApp',
    ];
    foreach ($apps as $needle => $name) {
        if (strpos($ua, $needle) !== false) {
            $out['in_app'] = $name;
            break;
        }
    }

    if ($out['browser'] === null && strpos($ua, 'AppleWebKit') !== false && $out['device_type'] !== 'desktop') {
        $out['browser'] = 'WebView';
    }

    $reason = bot_reason_from_ua($ua);
    if ($reason !== null) {
        $out['is_bot'] = 1;
        $out['bot_reason'] = $reason;
    }

    return $out;
}

/** Returns a short reason when the UA looks automated, else null. */
function bot_reason_from_ua(string $ua): ?string
{
    if (trim($ua) === '') {
        return 'empty user-agent';
    }
    if (preg_match('#(bot|crawl|spider|slurp|mediapartners|facebookexternalhit|embedly|preview|headless|lighthouse|pagespeed|gtmetrix|pingdom|uptime|monitor|python|curl|wget|httpclient|okhttp|java/|go-http|node-fetch|axios|phantom|selenium|puppeteer|playwright|scrapy|whatsapp/|discord|slack|telegrambot)#i', $ua, $m)) {
        return 'user-agent: ' . strtolower($m[1]);
    }
    return null;
}
