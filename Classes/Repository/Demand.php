<?php

declare(strict_types=1);

/*
 * This file is part of TYPO3 CMS-based extension "lost_found" by b13.
 *
 * It is free software; you can redistribute it and/or modify it under
 * the terms of the GNU General Public License, either version 2
 * of the License, or any later version.
 */

namespace B13\LostFound\Repository;

use Psr\Http\Message\ServerRequestInterface;

final class Demand
{
    public const DEFAULT_LIMIT = 50;
    public const PER_PAGE_OPTIONS = [10, 25, 50, 100];

    public const ALLOWED_ORDER_FIELDS = ['hit_count', 'last_seen', 'first_seen', 'url', 'site_identifier', 'referrer'];
    public const DEFAULT_ORDER_FIELD = 'hit_count';
    public const DEFAULT_ORDER_DIRECTION = 'DESC';

    /** Quick date presets; 'custom' means use dateFrom/dateTo fields directly */
    public const PERIOD_OPTIONS = ['', '24h', '7d', '30d'];

    /** Filter value for entries of requests that matched no site */
    public const WITHOUT_SITE = '#none';

    public const TRAFFIC_TYPE_ALL = '';
    public const TRAFFIC_TYPE_HUMAN = 'human';
    public const TRAFFIC_TYPE_BOT = 'bot';
    public const TRAFFIC_TYPE_OPTIONS = [self::TRAFFIC_TYPE_ALL, self::TRAFFIC_TYPE_HUMAN, self::TRAFFIC_TYPE_BOT];

    public function __construct(
        public readonly string $siteIdentifier = '',
        public readonly string $dateFrom = '',
        public readonly string $dateTo = '',
        /** Quick period preset: '', '24h', '7d', '30d' */
        public readonly string $period = '',
        public readonly string $referrer = '',
        /** Exact URL match — used for referrer drill-down */
        public readonly string $urlFilter = '',
        public readonly bool $groupByReferrer = false,
        /** When true, show only ignored entries; when false, show only active entries */
        public readonly bool $showIgnored = false,
        /** Minimum hits per grouped row; 0 means no minimum */
        public readonly int $minHitCount = 0,
        /** Traffic type filter: '' = all, 'human' = is_bot=0, 'bot' = is_bot=1 */
        public readonly string $trafficType = self::TRAFFIC_TYPE_ALL,
        public readonly string $orderField = self::DEFAULT_ORDER_FIELD,
        public readonly string $orderDirection = self::DEFAULT_ORDER_DIRECTION,
        public readonly int $page = 1,
        public readonly int $perPage = self::DEFAULT_LIMIT,
        /**
         * Site identifiers the current backend user may see; null means no
         * restriction (administrators). Not part of the request state.
         *
         * @var list<string>|null
         */
        public readonly ?array $allowedSiteIdentifiers = null,
    ) {}

    /**
     * @param list<string>|null $allowedSiteIdentifiers
     */
    public function withAllowedSiteIdentifiers(?array $allowedSiteIdentifiers): self
    {
        return new self(
            siteIdentifier: $this->siteIdentifier,
            dateFrom: $this->dateFrom,
            dateTo: $this->dateTo,
            period: $this->period,
            referrer: $this->referrer,
            urlFilter: $this->urlFilter,
            groupByReferrer: $this->groupByReferrer,
            showIgnored: $this->showIgnored,
            minHitCount: $this->minHitCount,
            trafficType: $this->trafficType,
            orderField: $this->orderField,
            orderDirection: $this->orderDirection,
            page: $this->page,
            perPage: $this->perPage,
            allowedSiteIdentifiers: $allowedSiteIdentifiers,
        );
    }

    public static function fromRequest(ServerRequestInterface $request): self
    {
        $params = $request->getQueryParams();
        $page = max(1, (int)($params['page'] ?? 1));

        $orderField = (string)($params['orderField'] ?? self::DEFAULT_ORDER_FIELD);
        $orderDirection = strtoupper((string)($params['orderDirection'] ?? self::DEFAULT_ORDER_DIRECTION));
        $perPage = (int)($params['perPage'] ?? self::DEFAULT_LIMIT);
        $period = (string)($params['period'] ?? '');
        $trafficType = (string)($params['trafficType'] ?? self::TRAFFIC_TYPE_ALL);
        $minHitCount = max(0, (int)($params['minHitCount'] ?? 0));

        if (!in_array($orderField, self::ALLOWED_ORDER_FIELDS, true)) {
            $orderField = self::DEFAULT_ORDER_FIELD;
        }
        if (!in_array($orderDirection, ['ASC', 'DESC'], true)) {
            $orderDirection = self::DEFAULT_ORDER_DIRECTION;
        }
        if (!in_array($perPage, self::PER_PAGE_OPTIONS, true)) {
            $perPage = self::DEFAULT_LIMIT;
        }
        if (!in_array($period, self::PERIOD_OPTIONS, true)) {
            $period = '';
        }
        if (!in_array($trafficType, self::TRAFFIC_TYPE_OPTIONS, true)) {
            $trafficType = self::TRAFFIC_TYPE_ALL;
        }

        return new self(
            siteIdentifier: (string)($params['siteIdentifier'] ?? ''),
            dateFrom: (string)($params['dateFrom'] ?? ''),
            dateTo: (string)($params['dateTo'] ?? ''),
            period: $period,
            referrer: (string)($params['referrer'] ?? ''),
            urlFilter: (string)($params['urlFilter'] ?? ''),
            groupByReferrer: !empty($params['groupByReferrer']),
            showIgnored: !empty($params['showIgnored']),
            minHitCount: $minHitCount,
            trafficType: $trafficType,
            orderField: $orderField,
            orderDirection: $orderDirection,
            page: $page,
            perPage: $perPage,
        );
    }

    public function getOffset(): int
    {
        return ($this->page - 1) * $this->perPage;
    }

    public function getDateFromTimestamp(): int
    {
        if ($this->period !== '') {
            return match ($this->period) {
                '24h' => (new \DateTimeImmutable('-24 hours'))->getTimestamp(),
                '7d'  => (new \DateTimeImmutable('-7 days midnight'))->getTimestamp(),
                '30d' => (new \DateTimeImmutable('-30 days midnight'))->getTimestamp(),
                default => 0,
            };
        }
        if ($this->dateFrom === '') {
            return 0;
        }
        $dt = \DateTimeImmutable::createFromFormat('Y-m-d', $this->dateFrom);
        return $dt !== false ? $dt->setTime(0, 0)->getTimestamp() : 0;
    }

    public function getDateToTimestamp(): int
    {
        // Period presets have no upper bound (always "until now")
        if ($this->period !== '') {
            return 0;
        }
        if ($this->dateTo === '') {
            return 0;
        }
        $dt = \DateTimeImmutable::createFromFormat('Y-m-d', $this->dateTo);
        return $dt !== false ? $dt->setTime(23, 59, 59)->getTimestamp() : 0;
    }

    /**
     * Turns the value of the site filter into the stored site identifier:
     * null for all sites, '' for entries without site.
     */
    public static function siteConditionOf(string $siteFilter): ?string
    {
        return match ($siteFilter) {
            '' => null,
            self::WITHOUT_SITE => '',
            default => $siteFilter,
        };
    }

    public function hasActiveFilter(): bool
    {
        return $this->siteIdentifier !== ''
            || $this->period !== ''
            || $this->dateFrom !== ''
            || $this->dateTo !== ''
            || $this->referrer !== ''
            || $this->urlFilter !== ''
            || $this->minHitCount > 0
            || $this->trafficType !== self::TRAFFIC_TYPE_ALL;
    }

    /**
     * Returns all state params for building pagination/sort URLs (excludes 'page').
     * Only includes non-default values to keep URLs clean.
     *
     * @return array<string, string|int>
     */
    public function getStateParams(): array
    {
        $params = [
            'orderField' => $this->orderField,
            'orderDirection' => $this->orderDirection,
        ];
        if ($this->siteIdentifier !== '') {
            $params['siteIdentifier'] = $this->siteIdentifier;
        }
        if ($this->period !== '') {
            $params['period'] = $this->period;
        } else {
            if ($this->dateFrom !== '') {
                $params['dateFrom'] = $this->dateFrom;
            }
            if ($this->dateTo !== '') {
                $params['dateTo'] = $this->dateTo;
            }
        }
        if ($this->referrer !== '') {
            $params['referrer'] = $this->referrer;
        }
        if ($this->urlFilter !== '') {
            $params['urlFilter'] = $this->urlFilter;
        }
        if ($this->groupByReferrer) {
            $params['groupByReferrer'] = '1';
        }
        if ($this->showIgnored) {
            $params['showIgnored'] = '1';
        }
        if ($this->minHitCount > 0) {
            $params['minHitCount'] = (string)$this->minHitCount;
        }
        if ($this->trafficType !== self::TRAFFIC_TYPE_ALL) {
            $params['trafficType'] = $this->trafficType;
        }
        if ($this->perPage !== self::DEFAULT_LIMIT) {
            $params['perPage'] = $this->perPage;
        }
        return $params;
    }
}
