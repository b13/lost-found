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
            ],
            [
                'url' => ParameterType::STRING,
                'referrer' => ParameterType::STRING,
                'user_agent' => ParameterType::STRING,
                'site_identifier' => ParameterType::STRING,
                'tstamp' => ParameterType::INTEGER,
            ]
        );
    }

    public function findRecent(int $limit = 100, ?string $siteIdentifier = null): array
    {
        $qb = $this->connectionPool->getQueryBuilderForTable(self::TABLE_NAME);
        $qb->select('*')
            ->from(self::TABLE_NAME)
            ->orderBy('tstamp', 'DESC')
            ->setMaxResults($limit);

        if ($siteIdentifier !== null) {
            $qb->where(
                $qb->expr()->eq('site_identifier', $qb->createNamedParameter($siteIdentifier))
            );
        }

        return $qb->executeQuery()->fetchAllAssociative();
    }

    public function deleteOlderThan(int $timestamp): int
    {
        $connection = $this->connectionPool->getConnectionForTable(self::TABLE_NAME);
        return (int)$connection->delete(
            self::TABLE_NAME,
            ['tstamp < ' . $timestamp],
        );
    }

    public function countByUrl(?string $siteIdentifier = null, int $since = 0): array
    {
        $qb = $this->connectionPool->getQueryBuilderForTable(self::TABLE_NAME);
        $qb->selectLiteral('url, COUNT(*) AS hits')
            ->from(self::TABLE_NAME)
            ->groupBy('url')
            ->orderBy('hits', 'DESC');

        if ($siteIdentifier !== null) {
            $qb->andWhere(
                $qb->expr()->eq('site_identifier', $qb->createNamedParameter($siteIdentifier))
            );
        }

        if ($since > 0) {
            $qb->andWhere(
                $qb->expr()->gte('tstamp', $qb->createNamedParameter($since, ParameterType::INTEGER))
            );
        }

        return $qb->executeQuery()->fetchAllAssociative();
    }
}
