<?php
declare(strict_types=1);

/*
 * This file is part of TYPO3 CMS-based extension "link_monitor" by b13.
 *
 * It is free software; you can redistribute it and/or modify it under
 * the terms of the GNU General Public License, either version 2
 * of the License, or any later version.
 */

namespace B13\LinkMonitor\Storage;

use B13\LinkMonitor\DTO\NotFoundEntry;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\ParameterType;
use TYPO3\CMS\Core\Database\ConnectionPool;

class DatabaseStorage
{
    public const TABLE_NAME = 'tx_link_monitor_entry';

    public function __construct(
        protected readonly ConnectionPool $connectionPool,
    ) {}

    public function add(NotFoundEntry $entry): void
    {
        $connection = $this->connectionPool->getConnectionForTable(self::TABLE_NAME);
        $connection->insert(
            self::TABLE_NAME,
            [
                'url' => $entry->url,
                'referrer' => $entry->referrer,
                'user_agent' => $entry->userAgent,
                'site_identifier' => $entry->siteIdentifier,
                'tstamp' => $entry->tstamp,
                'status' => 0,
            ],
            [
                'url' => ParameterType::STRING,
                'referrer' => ParameterType::STRING,
                'user_agent' => ParameterType::STRING,
                'site_identifier' => ParameterType::STRING,
                'tstamp' => ParameterType::INTEGER,
                'status' => ParameterType::INTEGER,
            ]
        );
    }

    public function ignoreByUrls(array $urls): void
    {
        if ($urls === []) {
            return;
        }
        $qb = $this->connectionPool->getQueryBuilderForTable(self::TABLE_NAME);
        $qb->update(self::TABLE_NAME)
            ->set('status', 1)
            ->where(
                $qb->expr()->in('url', $qb->createNamedParameter($urls, ArrayParameterType::STRING))
            )
            ->executeStatement();
    }

    public function restoreByUrls(array $urls): void
    {
        if ($urls === []) {
            return;
        }
        $qb = $this->connectionPool->getQueryBuilderForTable(self::TABLE_NAME);
        $qb->update(self::TABLE_NAME)
            ->set('status', 0)
            ->where(
                $qb->expr()->in('url', $qb->createNamedParameter($urls, ArrayParameterType::STRING))
            )
            ->executeStatement();
    }

    public function deleteOlderThan(int $timestamp): int
    {
        $qb = $this->connectionPool->getQueryBuilderForTable(self::TABLE_NAME);
        return (int)$qb->delete(self::TABLE_NAME)
            ->where($qb->expr()->lt('tstamp', $qb->createNamedParameter($timestamp, ParameterType::INTEGER)))
            ->executeStatement();
    }
}
