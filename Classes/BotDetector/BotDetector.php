<?php
declare(strict_types=1);

/*
 * This file is part of TYPO3 CMS-based extension "link_monitor" by b13.
 *
 * It is free software; you can redistribute it and/or modify it under
 * the terms of the GNU General Public License, either version 2
 * of the License, or any later version.
 */

namespace B13\LinkMonitor\BotDetector;

/**
 * Basic bot detection based on known user agent patterns.
 * For advanced/manageable filter lists, use link_monitor_pro.
 */
final class BotDetector
{
    /**
     * Known bot patterns — covers the vast majority of automated traffic.
     * Intentionally kept simple and fast.
     */
    private const BOT_PATTERNS = [
        'bot', 'crawl', 'spider', 'slurp', 'mediapartners',
        'fetcher', 'lighthouse', 'pingdom', 'monitor', 'checker',
        'wget', 'curl', 'scrapy', 'python-requests', 'go-http-client',
        'facebookexternalhit', 'twitterbot', 'linkedinbot',
    ];

    public function isBot(string $userAgent): bool
    {
        if ($userAgent === '') {
            return true;
        }
        $uaLower = strtolower($userAgent);
        foreach (self::BOT_PATTERNS as $pattern) {
            if (str_contains($uaLower, $pattern)) {
                return true;
            }
        }
        return false;
    }
}
