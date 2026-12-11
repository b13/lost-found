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

use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\ParameterType;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\Database\Query\QueryBuilder;

class NotFoundRepository
{
    public const TABLE_NAME = 'tx_lostfound_entry';

    public function __construct(
        protected readonly ConnectionPool $connectionPool,
    ) {}

    /**
     * Grouped list for display — paginated.
     *
     * Without groupByReferrer: GROUP BY url + site — adds referrer_count and last_referrer columns.
     * With groupByReferrer:    GROUP BY url + site + referrer.
     */
    public function findByDemandGrouped(Demand $demand): array
    {
        $qb = $this->buildGroupedQuery($demand);
        $qb->setFirstResult($demand->getOffset())
            ->setMaxResults($demand->perPage);
        $this->applyGroupedOrder($qb, $demand);
        return $qb->executeQuery()->fetchAllAssociative();
    }

    /**
     * Top-N grouped 404 URLs for the dashboard widget.
     * Returns rows with: url, site_identifier, hit_count, last_seen.
     *
     * @return array<int, array{url: string, site_identifier: string, hit_count: int, last_seen: int}>
     */
    public function findTopUrls(int $limit, int $thresholdHits, int $sinceTimestamp): array
    {
        $qb = $this->connectionPool->getQueryBuilderForTable(self::TABLE_NAME);
        $qb->selectLiteral(
            'url',
            'site_identifier',
            'SUM(hits) AS hit_count',
            'MAX(tstamp) AS last_seen'
        )
            ->from(self::TABLE_NAME)
            ->where(
                $qb->expr()->eq('status', $qb->createNamedParameter(0, ParameterType::INTEGER))
            )
            ->andWhere(
                $qb->expr()->eq('is_bot', $qb->createNamedParameter(0, ParameterType::INTEGER))
            )
            ->groupBy('url', 'site_identifier')
            ->orderBy('hit_count', 'DESC')
            ->addOrderBy('last_seen', 'DESC')
            ->setMaxResults(max(1, $limit));

        if ($sinceTimestamp > 0) {
            $qb->andWhere(
                $qb->expr()->gte('tstamp', $qb->createNamedParameter($sinceTimestamp, ParameterType::INTEGER))
            );
        }
        if ($thresholdHits > 1) {
            $qb->having($qb->expr()->gte('hit_count', $qb->createNamedParameter($thresholdHits, ParameterType::INTEGER)));
        }

        $rows = $qb->executeQuery()->fetchAllAssociative();
        return array_map(static fn(array $row): array => [
            'url' => (string)$row['url'],
            'site_identifier' => (string)$row['site_identifier'],
            'hit_count' => (int)$row['hit_count'],
            'last_seen' => (int)$row['last_seen'],
        ], $rows);
    }

    /**
     * Same as findByDemandGrouped but without pagination — for CSV export.
     */
    public function findAllByDemandGrouped(Demand $demand): array
    {
        $qb = $this->buildGroupedQuery($demand);
        $this->applyGroupedOrder($qb, $demand);
        return $qb->executeQuery()->fetchAllAssociative();
    }

    /**
     * Counts distinct grouped rows (URL groups or URL+referrer groups) matching the demand.
     */
    public function countUrlsByDemand(Demand $demand): int
    {
        $innerQb = $this->buildGroupedQuery($demand);
        $innerQb->selectLiteral('1');

        $connection = $this->connectionPool->getConnectionForTable(self::TABLE_NAME);
        $result = $connection->executeQuery(
            'SELECT COUNT(*) FROM (' . $innerQb->getSQL() . ') AS grp_count',
            $innerQb->getParameters(),
            $innerQb->getParameterTypes()
        );
        return (int)$result->fetchOne();
    }

    /**
     * Counts all individual hits (for the "N hits total" summary line).
     */
    public function countByDemand(Demand $demand): int
    {
        $qb = $this->connectionPool->getQueryBuilderForTable(self::TABLE_NAME);
        $qb->selectLiteral('SUM(hits)')->from(self::TABLE_NAME);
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
     * Deletes all entries whose URL exactly matches one of the given values.
     * Used when deleting grouped rows (removes all individual hits for that URL).
     */
    public function deleteByUrls(array $urls): void
    {
        if ($urls === []) {
            return;
        }
        $qb = $this->connectionPool->getQueryBuilderForTable(self::TABLE_NAME);
        $qb->delete(self::TABLE_NAME)
            ->where(
                $qb->expr()->in('url', $qb->createNamedParameter($urls, ArrayParameterType::STRING))
            )
            ->executeStatement();
    }

    public function deleteAll(?string $siteIdentifier = null): void
    {
        $connection = $this->connectionPool->getConnectionForTable(self::TABLE_NAME);
        if ($siteIdentifier !== null && $siteIdentifier !== '') {
            $connection->delete(
                self::TABLE_NAME,
                ['site_identifier' => $siteIdentifier],
                ['site_identifier' => ParameterType::STRING]
            );
        } else {
            $connection->truncate(self::TABLE_NAME);
        }
    }

    private function buildGroupedQuery(Demand $demand): QueryBuilder
    {
        $qb = $this->connectionPool->getQueryBuilderForTable(self::TABLE_NAME);

        if ($demand->groupByReferrer) {
            $qb->selectLiteral(
                'url',
                'site_identifier',
                'referrer',
                'SUM(hits) AS hit_count',
                'MAX(tstamp) AS last_seen',
                'MIN(tstamp) AS first_seen'
            )
                ->from(self::TABLE_NAME)
                ->groupBy('url', 'site_identifier', 'referrer');
        } else {
            $qb->selectLiteral(
                'url',
                'site_identifier',
                'SUM(hits) AS hit_count',
                'MAX(tstamp) AS last_seen',
                'MIN(tstamp) AS first_seen',
                'COUNT(DISTINCT referrer) AS referrer_count',
                // single referrer value for display when count=1
                'MAX(referrer) AS last_referrer'
            )
                ->from(self::TABLE_NAME)
                ->groupBy('url', 'site_identifier');
        }

        $this->applyFilters($qb, $demand);

        if ($demand->minHitCount > 0) {
            $qb->having(
                $qb->expr()->gte('hit_count', $qb->createNamedParameter($demand->minHitCount, ParameterType::INTEGER))
            );
        }

        return $qb;
    }

    private function applyFilters(QueryBuilder $qb, Demand $demand): void
    {
        // Status filter: default shows active (0), showIgnored shows ignored (1)
        $qb->andWhere(
            $qb->expr()->eq('status', $qb->createNamedParameter($demand->showIgnored ? 1 : 0, ParameterType::INTEGER))
        );

        if ($demand->siteIdentifier !== '') {
            $qb->andWhere(
                $qb->expr()->eq('site_identifier', $qb->createNamedParameter($demand->siteIdentifier))
            );
        }
        if ($demand->trafficType === Demand::TRAFFIC_TYPE_HUMAN) {
            $qb->andWhere(
                $qb->expr()->eq('is_bot', $qb->createNamedParameter(0, ParameterType::INTEGER))
            );
        } elseif ($demand->trafficType === Demand::TRAFFIC_TYPE_BOT) {
            $qb->andWhere(
                $qb->expr()->eq('is_bot', $qb->createNamedParameter(1, ParameterType::INTEGER))
            );
        }
        if ($demand->urlFilter !== '') {
            $qb->andWhere(
                $qb->expr()->eq('url', $qb->createNamedParameter($demand->urlFilter))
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
        $allowedFields = ['hit_count', 'last_seen', 'first_seen', 'url', 'site_identifier'];
        if ($demand->groupByReferrer) {
            $allowedFields[] = 'referrer';
        }

        $orderField = in_array($demand->orderField, $allowedFields, true)
            ? $demand->orderField
            : 'hit_count';

        $qb->orderBy($orderField, $demand->orderDirection);

        // Stable secondary sort
        if ($orderField !== 'hit_count') {
            $qb->addOrderBy('hit_count', 'DESC');
        }
    }
}
