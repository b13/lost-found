<?php

declare(strict_types=1);

/*
 * This file is part of TYPO3 CMS-based extension "lost_found" by b13.
 *
 * It is free software; you can redistribute it and/or modify it under
 * the terms of the GNU General Public License, either version 2
 * of the License, or any later version.
 */

namespace B13\LostFound\Configuration;

use TYPO3\CMS\Core\Configuration\Exception\ExtensionConfigurationExtensionNotConfiguredException;
use TYPO3\CMS\Core\Configuration\Exception\ExtensionConfigurationPathDoesNotExistException;
use TYPO3\CMS\Core\Configuration\ExtensionConfiguration as CoreExtensionConfiguration;

/**
 * Typed wrapper around TYPO3's ExtensionConfiguration for the lost_found extension.
 * Centralizes defaults so a fresh install works without LocalConfiguration entries.
 */
final class ExtensionConfiguration
{
    public const BOT_HANDLING_CLASSIFY = 'classify';
    public const BOT_HANDLING_EXCLUDE = 'exclude';

    public const TIMEFRAME_24H = '24h';
    public const TIMEFRAME_7D = '7d';

    public const DEFAULT_RETENTION_DAYS = 30;
    public const DEFAULT_RATE_LIMIT_SECONDS = 60;
    public const DEFAULT_STRIP_QUERY_PARAMETERS = 'utm_source,utm_medium,utm_campaign,utm_term,utm_content,gclid,fbclid';
    public const DEFAULT_BOT_HANDLING = self::BOT_HANDLING_CLASSIFY;
    public const DEFAULT_DASHBOARD_THRESHOLD = 5;
    public const DEFAULT_DASHBOARD_TIMEFRAME = self::TIMEFRAME_7D;
    public const DEFAULT_CLEANUP_IGNORED_ENTRIES = false;
    public const DEFAULT_STORE_USER_AGENT = false;
    public const DEFAULT_STORE_FULL_REFERRER = false;

    public const DEFAULT_BOT_PATTERNS = [
        'bot', 'crawl', 'spider', 'slurp', 'mediapartners',
        'fetcher', 'lighthouse', 'pingdom', 'monitor', 'checker',
        'wget', 'curl', 'scrapy', 'python-requests', 'go-http-client',
        'facebookexternalhit', 'twitterbot', 'linkedinbot',
    ];

    public function __construct(
        private readonly CoreExtensionConfiguration $coreConfig,
    ) {}

    public function getRetentionDays(): int
    {
        $value = (int)$this->get('retentionDays', self::DEFAULT_RETENTION_DAYS);
        return $value > 0 ? $value : self::DEFAULT_RETENTION_DAYS;
    }

    public function getRateLimitSeconds(): int
    {
        $value = (int)$this->get('rateLimitSeconds', self::DEFAULT_RATE_LIMIT_SECONDS);
        return $value > 0 ? $value : self::DEFAULT_RATE_LIMIT_SECONDS;
    }

    /** @return list<string> */
    public function getStripQueryParameters(): array
    {
        $raw = (string)$this->get('stripQueryParameters', self::DEFAULT_STRIP_QUERY_PARAMETERS);
        return $this->splitList($raw, ',');
    }

    /** @return list<string> */
    public function getBotPatterns(): array
    {
        $raw = (string)$this->get('botPatterns', '');
        $patterns = $this->splitList($raw, "\n");
        // Before 1.0.0 the field defaulted to a multi-line value, of which TYPO3
        // stored only the first line, "bot". Treat that leftover as empty.
        if ($patterns === [] || $patterns === ['bot']) {
            return self::DEFAULT_BOT_PATTERNS;
        }
        return $patterns;
    }

    public function getBotHandling(): string
    {
        $value = (string)$this->get('botHandling', self::DEFAULT_BOT_HANDLING);
        return in_array($value, [self::BOT_HANDLING_CLASSIFY, self::BOT_HANDLING_EXCLUDE], true)
            ? $value
            : self::DEFAULT_BOT_HANDLING;
    }

    public function getDashboardWidgetThreshold(): int
    {
        $value = (int)$this->get('dashboardWidgetThreshold', self::DEFAULT_DASHBOARD_THRESHOLD);
        return $value > 0 ? $value : self::DEFAULT_DASHBOARD_THRESHOLD;
    }

    public function getDashboardWidgetTimeframe(): string
    {
        $value = (string)$this->get('dashboardWidgetTimeframe', self::DEFAULT_DASHBOARD_TIMEFRAME);
        return in_array($value, [self::TIMEFRAME_24H, self::TIMEFRAME_7D], true)
            ? $value
            : self::DEFAULT_DASHBOARD_TIMEFRAME;
    }

    public function getCleanupIgnoredEntries(): bool
    {
        return (bool)$this->get('cleanupIgnoredEntries', self::DEFAULT_CLEANUP_IGNORED_ENTRIES);
    }

    /**
     * Whether the raw User-Agent header is persisted. Off by default: the bot
     * classification is stored separately and is all the module needs.
     */
    public function getStoreUserAgent(): bool
    {
        return (bool)$this->get('storeUserAgent', self::DEFAULT_STORE_USER_AGENT);
    }

    /**
     * Whether the referrer is persisted including query string and fragment.
     * Off by default: only scheme, host and path are kept.
     */
    public function getStoreFullReferrer(): bool
    {
        return (bool)$this->get('storeFullReferrer', self::DEFAULT_STORE_FULL_REFERRER);
    }

    private function get(string $path, mixed $default): mixed
    {
        try {
            $value = $this->coreConfig->get('lost_found', $path);
            return $value !== null ? $value : $default;
        } catch (ExtensionConfigurationExtensionNotConfiguredException | ExtensionConfigurationPathDoesNotExistException) {
            return $default;
        }
    }

    /**
     * Splits a delimited list, trims whitespace, and filters empty entries.
     *
     * @param non-empty-string $delimiter
     * @return list<string>
     */
    private function splitList(string $raw, string $delimiter): array
    {
        if ($raw === '') {
            return [];
        }
        $parts = array_map('trim', explode($delimiter, $raw));
        return array_values(array_filter($parts, static fn(string $v): bool => $v !== ''));
    }
}
