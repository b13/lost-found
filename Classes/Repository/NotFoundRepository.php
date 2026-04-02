<?php
declare(strict_types=1);

/*
 * This file is part of TYPO3 CMS-based extension "link_monitor" by b13.
 *
 * It is free software; you can redistribute it and/or modify it under
 * the terms of the GNU General Public License, either version 2
 * of the License, or any later version.
 */

namespace B13\LinkMonitor\Repository;

use Doctrine\DBAL\ParameterType;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\Database\Query\QueryBuilder;

class NotFoundRepository
{
    public const TABLE_NAME = 'tx_link_monitor_entry';

    public function __construct(
        protected readonly ConnectionPool $connectionPool,
    ) {}

    /**
     * Returns rows grouped by (url, site_identifier) with hit_count, last_seen, first_seen.
     * Ordered and paginated according to the Demand.
     */
    public function findByDemandGrouped(Demand $demand): array
    {
        $qb = $this->connectionPool->getQueryBuilderForTable(self::TABLE_NAME);
        $qb->selectLiteral(
            'url',
            'site_identifier',
            'COUNT(*) AS hit_count',
            'MAX(tstamp) AS last_seen',
            'MIN(tstamp) AS first_seen'
        )
            ->from(self::TABLE_NAME)
            ->groupBy('url', 'site_identifier')
            ->setFirstResult($demand->getOffset())
            ->setMaxResults($demand->limit);

        $this->applyFilters($qb, $demand);
        $this->applyGroupedOrder($qb, $demand);

        return $qb->executeQuery()->fetchAllAssociative();
    }

    /**
     * Counts distinct (url, site_identifier) combinations matching the demand filters.
     */
    public function countUrlsByDemand(Demand $demand): int
    {
        // Use a subquery via native SQL: COUNT(*) FROM (SELECT … GROUP BY) AS sub
        $innerQb = $this->connectionPool->getQueryBuilderForTable(self::TABLE_NAME);
        $innerQb->selectLiteral('1')
            ->from(self::TABLE_NAME)
            ->groupBy('url', 'site_identifier');
        $this->applyFilters($innerQb, $demand);

        $connection = $this->connectionPool->getConnectionForTable(self::TABLE_NAME);
        $innerSql = $innerQb->getSQL();
        $result = $connection->executeQuery(
            'SELECT COUNT(*) FROM (' . $innerSql . ') AS grp_count',
            $innerQb->getParameters(),
            $innerQb->getParameterTypes()
        );
        return (int)$result->fetchOne();
    }

    /**
     * Counts all individual entries (for the "X hits total" summary).
     */
    public function countByDemand(Demand $demand): int
    {
        $qb = $this->connectionPool->getQueryBuilderForTable(self::TABLE_NAME);
        $qb->count('uid')->from(self::TABLE_NAME);
        $this->applyFilters($qb, $demand);
        return (int)$qb->executeQuery()->fetchOne();
    }

    public function findDistinctSiteIdentifiers(): array
    {
        $qb = $this->connectionPool->getQueryBuilderForTable(self::TABLE_NAME);
        return $qb
            ->selectLiteral('DISTINCT site_identifier')
            ->from(self::TABLE_NAME)
            ->orderBy('site_identifier', 'ASC')
            ->executeQuery()
            ->fetchFirstColumn();
    }

    /**
     * Deletes all entries for the given URL values (used when deleting grouped rows).
     */
    public function deleteByUrls(array $urls): void
    {
        if ($urls === []) {
            return;
        }
        $qb = $this->connectionPool->getQueryBuilderForTable(self::TABLE_NAME);
        $qb->delete(self::TABLE_NAME)
            ->where(
                $qb->expr()->in('url', $qb->createNamedParameter($urls, \Doctrine\DBAL\ArrayParameterType::STRING))
            )
            ->executeStatement();
    }

    public function deleteByUids(array $uids): void
    {
        if ($uids === []) {
            return;
        }
        $qb = $this->connectionPool->getQueryBuilderForTable(self::TABLE_NAME);
        $qb->delete(self::TABLE_NAME)
            ->where(
                $qb->expr()->in('uid', array_map('intval', $uids))
            )
            ->executeStatement();
    }

    public function deleteAll(?string $siteIdentifier = null): void
    {
        $connection = $this->connectionPool->getConnectionForTable(self::TABLE_NAME);
        if ($siteIdentifier !== null && $siteIdentifier !== '') {
            $connection->delete(self::TABLE_NAME, ['site_identifier' => $siteIdentifier], ['site_identifier' => ParameterType::STRING]);
        } else {
            $connection->truncate(self::TABLE_NAME);
        }
    }

    private function applyFilters(QueryBuilder $qb, Demand $demand): void
    {
        if ($demand->siteIdentifier !== '') {
            $qb->andWhere(
                $qb->expr()->eq('site_identifier', $qb->createNamedParameter($demand->siteIdentifier))
            );
        }
        if ($demand->referrer !== '') {
            $qb->andWhere(
                $qb->expr()->like('referrer', $qb->createNamedParameter('%' . $demand->referrer . '%'))
            );
        }
        $dateFrom = $demand->getDateFromTimestamp();
        if ($dateFrom > 0) {
            $qb->andWhere(
                $qb->expr()->gte('tstamp', $qb->createNamedParameter($dateFrom, ParameterType::INTEGER))
            );
        }
        $dateTo = $demand->getDateToTimestamp();
        if ($dateTo > 0) {
            $qb->andWhere(
                $qb->expr()->lte('tstamp', $qb->createNamedParameter($dateTo, ParameterType::INTEGER))
            );
        }
    }

    private function applyGroupedOrder(QueryBuilder $qb, Demand $demand): void
    {
        // Map demand orderField to the actual SQL alias used in GROUP BY query
        $fieldMap = [
            'hit_count' => 'hit_count',
            'last_seen' => 'last_seen',
            'url' => 'url',
        ];
        $orderField = $fieldMap[$demand->orderField] ?? 'hit_count';
        $qb->orderBy($orderField, $demand->orderDirection);
        // Secondary sort for stable ordering
        if ($orderField !== 'last_seen') {
            $qb->addOrderBy('last_seen', 'DESC');
        }
    }
}
