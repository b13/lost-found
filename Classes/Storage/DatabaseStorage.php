<?php

declare(strict_types=1);

/*
 * This file is part of TYPO3 CMS-based extension "lost_found" by b13.
 *
 * It is free software; you can redistribute it and/or modify it under
 * the terms of the GNU General Public License, either version 2
 * of the License, or any later version.
 */

namespace B13\LostFound\Storage;

use B13\LostFound\DTO\NotFoundEntry;
use B13\LostFound\Repository\EntrySelection;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\ParameterType;
use TYPO3\CMS\Core\Database\ConnectionPool;

class DatabaseStorage
{
    public const TABLE_NAME = 'tx_lostfound_entry';

    public function __construct(
        protected readonly ConnectionPool $connectionPool,
    ) {}

    /**
     * Records one 404 hit.
     *
     * Hits for the same URL, site, referrer, traffic type and stored user agent within
     * $aggregationWindowSeconds are combined in one row: the first hit inserts
     * the row, every further hit in the window increments its "hits" column.
     * This keeps the number of rows (and index updates) small during 404
     * spikes without losing any hit.
     *
     * A new row of a URL that is ignored on its site is stored as ignored too,
     * so an ignored URL stays out of the list until it is restored.
     *
     * @return bool true if a new row was inserted, false if an existing row was incremented
     */
    public function record(NotFoundEntry $entry, int $aggregationWindowSeconds): bool
    {
        if ($aggregationWindowSeconds > 0) {
            $uid = $this->findAggregationRow($entry, $entry->tstamp - $aggregationWindowSeconds);
            if ($uid !== null) {
                $qb = $this->connectionPool->getQueryBuilderForTable(self::TABLE_NAME);
                $qb->update(self::TABLE_NAME)
                    ->set('hits', $qb->quoteIdentifier('hits') . ' + 1', false)
                    ->where($qb->expr()->eq('uid', $qb->createNamedParameter($uid, ParameterType::INTEGER)))
                    ->executeStatement();
                return false;
            }
        }
        $this->add($entry, $this->isIgnored($entry->url, $entry->siteIdentifier) ? 1 : 0);
        return true;
    }

    /**
     * @param int $status 0 = open, 1 = ignored
     */
    public function add(NotFoundEntry $entry, int $status = 0): void
    {
        $connection = $this->connectionPool->getConnectionForTable(self::TABLE_NAME);
        $connection->insert(
            self::TABLE_NAME,
            [
                'url' => $entry->url,
                'referrer' => $entry->referrer,
                'user_agent' => $entry->userAgent,
                'user_agent_category' => $entry->userAgentCategory,
                'is_bot' => $entry->isBot ? 1 : 0,
                'site_identifier' => $entry->siteIdentifier,
                'tstamp' => $entry->tstamp,
                'hits' => 1,
                'status' => $status,
            ],
            [
                'url' => ParameterType::STRING,
                'referrer' => ParameterType::STRING,
                'user_agent' => ParameterType::STRING,
                'user_agent_category' => ParameterType::INTEGER,
                'is_bot' => ParameterType::INTEGER,
                'site_identifier' => ParameterType::STRING,
                'tstamp' => ParameterType::INTEGER,
                'hits' => ParameterType::INTEGER,
                'status' => ParameterType::INTEGER,
            ]
        );
    }

    /**
     * @param list<string> $urls
     * @param list<string>|null $allowedSiteIdentifiers
     */
    private function setStatusByUrls(array $urls, int $status, ?array $allowedSiteIdentifiers): void
    {
        if ($urls === [] || $allowedSiteIdentifiers === []) {
            return;
        }
        $qb = $this->connectionPool->getQueryBuilderForTable(self::TABLE_NAME);
        $qb->update(self::TABLE_NAME)
            ->set('status', $status)
            ->where(
                $qb->expr()->in('url', $qb->createNamedParameter($urls, ArrayParameterType::STRING))
            );
        if ($allowedSiteIdentifiers !== null) {
            $qb->andWhere(
                $qb->expr()->in(
                    'site_identifier',
                    $qb->createNamedParameter($allowedSiteIdentifiers, ArrayParameterType::STRING)
                )
            );
        }
        $qb->executeStatement();
    }

    private function isIgnored(string $url, string $siteIdentifier): bool
    {
        $qb = $this->connectionPool->getQueryBuilderForTable(self::TABLE_NAME);
        $uid = $qb->select('uid')
            ->from(self::TABLE_NAME)
            ->where(
                $qb->expr()->eq('url', $qb->createNamedParameter($url)),
                $qb->expr()->eq('site_identifier', $qb->createNamedParameter($siteIdentifier)),
                $qb->expr()->eq('status', $qb->createNamedParameter(1, ParameterType::INTEGER)),
            )
            ->setMaxResults(1)
            ->executeQuery()
            ->fetchOne();
        return $uid !== false;
    }

    private function findAggregationRow(NotFoundEntry $entry, int $since): ?int
    {
        $qb = $this->connectionPool->getQueryBuilderForTable(self::TABLE_NAME);
        $uid = $qb->select('uid')
            ->from(self::TABLE_NAME)
            ->where(
                $qb->expr()->eq('url', $qb->createNamedParameter($entry->url)),
                $qb->expr()->eq('site_identifier', $qb->createNamedParameter($entry->siteIdentifier)),
                $qb->expr()->eq('referrer', $qb->createNamedParameter($entry->referrer)),
                $qb->expr()->eq('is_bot', $qb->createNamedParameter($entry->isBot ? 1 : 0, ParameterType::INTEGER)),
                // Empty unless storeUserAgent is on; then each user agent keeps its own row.
                $qb->expr()->eq('user_agent', $qb->createNamedParameter($entry->userAgent)),
                $qb->expr()->gt('tstamp', $qb->createNamedParameter($since, ParameterType::INTEGER)),
            )
            ->orderBy('uid', 'DESC')
            ->setMaxResults(1)
            ->executeQuery()
            ->fetchOne();
        return $uid === false ? null : (int)$uid;
    }

    /**
     * Ignores the selected URLs on their sites.
     *
     * @param list<string>|null $allowedSiteIdentifiers null means no restriction
     */
    public function ignoreSelection(EntrySelection $selection, ?array $allowedSiteIdentifiers = null): void
    {
        $this->setStatusBySelection($selection->restrictedTo($allowedSiteIdentifiers), 1);
    }

    /**
     * Restores the selected URLs on their sites.
     *
     * @param list<string>|null $allowedSiteIdentifiers null means no restriction
     */
    public function restoreSelection(EntrySelection $selection, ?array $allowedSiteIdentifiers = null): void
    {
        $this->setStatusBySelection($selection->restrictedTo($allowedSiteIdentifiers), 0);
    }

    private function setStatusBySelection(EntrySelection $selection, int $status): void
    {
        if ($selection->isEmpty()) {
            return;
        }
        $qb = $this->connectionPool->getQueryBuilderForTable(self::TABLE_NAME);
        $qb->update(self::TABLE_NAME)->set('status', $status);
        $selection->applyTo($qb);
        $qb->executeStatement();
    }

    /**
     * @param list<string> $urls
     * @param list<string>|null $allowedSiteIdentifiers null means no restriction
     */
    public function ignoreByUrls(array $urls, ?array $allowedSiteIdentifiers = null): void
    {
        $this->setStatusByUrls($urls, 1, $allowedSiteIdentifiers);
    }

    /**
     * @param list<string> $urls
     * @param list<string>|null $allowedSiteIdentifiers null means no restriction
     */
    public function restoreByUrls(array $urls, ?array $allowedSiteIdentifiers = null): void
    {
        $this->setStatusByUrls($urls, 0, $allowedSiteIdentifiers);
    }

    public function deleteOlderThan(int $timestamp, bool $includeIgnored = true): int
    {
        $qb = $this->connectionPool->getQueryBuilderForTable(self::TABLE_NAME);
        $qb->delete(self::TABLE_NAME)
            ->where($qb->expr()->lt('tstamp', $qb->createNamedParameter($timestamp, ParameterType::INTEGER)));

        if (!$includeIgnored) {
            $qb->andWhere(
                $qb->expr()->neq('status', $qb->createNamedParameter(1, ParameterType::INTEGER))
            );
        }

        return (int)$qb->executeStatement();
    }

    public function countOlderThan(int $timestamp, bool $includeIgnored = true): int
    {
        $qb = $this->connectionPool->getQueryBuilderForTable(self::TABLE_NAME);
        $qb->count('uid')
            ->from(self::TABLE_NAME)
            ->where($qb->expr()->lt('tstamp', $qb->createNamedParameter($timestamp, ParameterType::INTEGER)));

        if (!$includeIgnored) {
            $qb->andWhere(
                $qb->expr()->neq('status', $qb->createNamedParameter(1, ParameterType::INTEGER))
            );
        }

        return (int)$qb->executeQuery()->fetchOne();
    }
}
