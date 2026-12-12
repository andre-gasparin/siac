<?php

namespace App\Features\Reports\Support;

class UserAgentParser
{
    /**
     * @return array{device_type: string, browser: ?string, os: ?string}
     */
    public static function parse(?string $userAgent): array
    {
        $ua = trim((string) $userAgent);

        if ($ua === '') {
            return [
                'device_type' => 'unknown',
                'browser' => null,
                'os' => null,
            ];
        }

        if (self::isBot($ua)) {
            return [
                'device_type' => 'bot',
                'browser' => self::detectBotName($ua),
                'os' => null,
            ];
        }

        return [
            'device_type' => self::detectDeviceType($ua),
            'browser' => self::detectBrowser($ua),
            'os' => self::detectOs($ua),
        ];
    }

    private static function isBot(string $ua): bool
    {
        return preg_match(
            '/(bot|crawl|spider|slurp|mediapartners|facebookexternalhit|whatsapp|telegrambot|slackbot|discordbot|linkedinbot|skypeuripreview|googleimageproxy|bingpreview|applebot|headlesschrome|curl\/|wget\/|python-requests|go-http-client|postmanruntime|outlook-ios|ms-office|proofpoint|mimecast|barracuda|safelinks)/i',
            $ua,
        ) === 1;
    }

    private static function detectBotName(string $ua): string
    {
        return match (true) {
            stripos($ua, 'GoogleImageProxy') !== false => 'Google Proxy',
            stripos($ua, 'WhatsApp') !== false => 'WhatsApp Preview',
            stripos($ua, 'Slackbot') !== false => 'Slackbot',
            stripos($ua, 'TelegramBot') !== false => 'Telegram',
            stripos($ua, 'Discordbot') !== false => 'Discord',
            stripos($ua, 'LinkedInBot') !== false => 'LinkedIn',
            stripos($ua, 'facebookexternalhit') !== false => 'Facebook Preview',
            stripos($ua, 'SafeLinks') !== false || stripos($ua, 'ms-office') !== false => 'Microsoft Preview',
            stripos($ua, 'Proofpoint') !== false => 'Proofpoint',
            stripos($ua, 'Mimecast') !== false => 'Mimecast',
            stripos($ua, 'curl/') !== false => 'cURL',
            stripos($ua, 'HeadlessChrome') !== false => 'Headless Chrome',
            default => 'Bot / Pré-visualização',
        };
    }

    private static function detectDeviceType(string $ua): string
    {
        if (preg_match('/(ipad|tablet|playbook|silk|kindle)/i', $ua) === 1) {
            return 'tablet';
        }

        if (stripos($ua, 'Android') !== false && stripos($ua, 'Mobile') === false) {
            return 'tablet';
        }

        if (preg_match('/(mobi|iphone|ipod|android.*mobile|windows phone|blackberry|opera mini|iemobile)/i', $ua) === 1) {
            return 'mobile';
        }

        return 'desktop';
    }

    private static function detectBrowser(string $ua): ?string
    {
        return match (true) {
            preg_match('/Edg(?:A|iOS)?\//i', $ua) === 1 => 'Edge',
            preg_match('/OPR\/|Opera/i', $ua) === 1 => 'Opera',
            preg_match('/SamsungBrowser\//i', $ua) === 1 => 'Samsung Internet',
            preg_match('/Firefox\/|FxiOS\//i', $ua) === 1 => 'Firefox',
            preg_match('/CriOS\/|Chrome\//i', $ua) === 1 && stripos($ua, 'Chromium') === false => 'Chrome',
            stripos($ua, 'Chromium') !== false => 'Chromium',
            stripos($ua, 'Safari') !== false && stripos($ua, 'Chrome') === false => 'Safari',
            preg_match('/MSIE|Trident\//i', $ua) === 1 => 'Internet Explorer',
            default => null,
        };
    }

    private static function detectOs(string $ua): ?string
    {
        return match (true) {
            preg_match('/iPhone|iPad|iPod/i', $ua) === 1 => 'iOS',
            stripos($ua, 'Android') !== false => 'Android',
            stripos($ua, 'Windows Phone') !== false => 'Windows Phone',
            stripos($ua, 'Windows') !== false => 'Windows',
            stripos($ua, 'CrOS') !== false => 'ChromeOS',
            preg_match('/Mac OS X|Macintosh/i', $ua) === 1 => 'macOS',
            stripos($ua, 'Linux') !== false => 'Linux',
            default => null,
        };
    }
}
