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
     *
     * @return list<array<string, mixed>>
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
     * @param list<string>|null $allowedSiteIdentifiers null means no restriction
     * @return list<array{url: string, site_identifier: string, hit_count: int, last_seen: int}>
     */
    public function findTopUrls(int $limit, int $thresholdHits, int $sinceTimestamp, ?array $allowedSiteIdentifiers = null): array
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
        $this->applySiteScope($qb, $allowedSiteIdentifiers);

        if ($sinceTimestamp > 0) {
            $qb->andWhere(
                $qb->expr()->gte('tstamp', $qb->createNamedParameter($sinceTimestamp, ParameterType::INTEGER))
            );
        }
        if ($thresholdHits > 1) {
            // PostgreSQL does not accept output aliases in HAVING, so the aggregate is repeated.
            $qb->having('SUM(' . $qb->quoteIdentifier('hits') . ') >= ' . $qb->createNamedParameter($thresholdHits, ParameterType::INTEGER));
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
     *
     * @return list<array<string, mixed>>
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
        if ($demand->minHitCount > 0) {
            // Only the hits of the groups the list shows count.
            $innerQb = $this->buildGroupedQuery($demand);
            $innerQb->selectLiteral('SUM(' . $innerQb->quoteIdentifier('hits') . ') AS group_hits');
            $connection = $this->connectionPool->getConnectionForTable(self::TABLE_NAME);
            return (int)$connection->executeQuery(
                'SELECT SUM(group_hits) FROM (' . $innerQb->getSQL() . ') AS grp_hits',
                $innerQb->getParameters(),
                $innerQb->getParameterTypes()
            )->fetchOne();
        }
        $qb = $this->connectionPool->getQueryBuilderForTable(self::TABLE_NAME);
        $qb->selectLiteral('SUM(hits)')->from(self::TABLE_NAME);
        $this->applyFilters($qb, $demand);
        return (int)$qb->executeQuery()->fetchOne();
    }

    /**
     * @param list<string>|null $allowedSiteIdentifiers null means no restriction
     * @return list<string>
     */
    public function findDistinctSiteIdentifiers(?array $allowedSiteIdentifiers = null): array
    {
        $qb = $this->connectionPool->getQueryBuilderForTable(self::TABLE_NAME);
        $qb->selectLiteral('DISTINCT site_identifier')
            ->from(self::TABLE_NAME)
            ->orderBy('site_identifier', 'ASC');
        $this->applySiteScope($qb, $allowedSiteIdentifiers);
        return array_map('strval', $qb->executeQuery()->fetchFirstColumn());
    }

    /**
     * Deletes all entries of the selected URLs on their sites.
     *
     * @param list<string>|null $allowedSiteIdentifiers null means no restriction
     */
    public function deleteSelection(EntrySelection $selection, ?array $allowedSiteIdentifiers = null): void
    {
        $selection = $selection->restrictedTo($allowedSiteIdentifiers);
        if ($selection->isEmpty()) {
            return;
        }
        $qb = $this->connectionPool->getQueryBuilderForTable(self::TABLE_NAME);
        $qb->delete(self::TABLE_NAME);
        $selection->applyTo($qb);
        $qb->executeStatement();
    }

    /**
     * Deletes all entries whose URL exactly matches one of the given values.
     * Used when deleting grouped rows (removes all individual hits for that URL).
     *
     * @param list<string> $urls
     * @param list<string>|null $allowedSiteIdentifiers null means no restriction
     */
    public function deleteByUrls(array $urls, ?array $allowedSiteIdentifiers = null): void
    {
        if ($urls === []) {
            return;
        }
        $qb = $this->connectionPool->getQueryBuilderForTable(self::TABLE_NAME);
        $qb->delete(self::TABLE_NAME)
            ->where(
                $qb->expr()->in('url', $qb->createNamedParameter($urls, ArrayParameterType::STRING))
            );
        $this->applySiteScope($qb, $allowedSiteIdentifiers);
        $qb->executeStatement();
    }

    /**
     * Deletes all entries, or all entries of one site.
     *
     * @param string|null $siteIdentifier null for all sites, '' for entries without site
     * @param list<string>|null $allowedSiteIdentifiers null means no restriction
     */
    public function deleteAll(?string $siteIdentifier = null, ?array $allowedSiteIdentifiers = null): void
    {
        if ($siteIdentifier === null && $allowedSiteIdentifiers === null) {
            $this->connectionPool->getConnectionForTable(self::TABLE_NAME)->truncate(self::TABLE_NAME);
            return;
        }
        $qb = $this->connectionPool->getQueryBuilderForTable(self::TABLE_NAME);
        $qb->delete(self::TABLE_NAME);
        if ($siteIdentifier !== null) {
            $qb->andWhere(
                $qb->expr()->eq('site_identifier', $qb->createNamedParameter($siteIdentifier))
            );
        }
        $this->applySiteScope($qb, $allowedSiteIdentifiers);
        $qb->executeStatement();
    }

    /**
     * Restricts a query to the given site identifiers. null means no
     * restriction, an empty list matches nothing.
     *
     * @param list<string>|null $allowedSiteIdentifiers
     */
    private function applySiteScope(QueryBuilder $qb, ?array $allowedSiteIdentifiers): void
    {
        if ($allowedSiteIdentifiers === null) {
            return;
        }
        if ($allowedSiteIdentifiers === []) {
            $qb->andWhere('1 = 0');
            return;
        }
        $qb->andWhere(
            $qb->expr()->in(
                'site_identifier',
                $qb->createNamedParameter($allowedSiteIdentifiers, ArrayParameterType::STRING)
            )
        );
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
            // PostgreSQL does not accept output aliases in HAVING, so the aggregate is repeated.
            $qb->having(
                'SUM(' . $qb->quoteIdentifier('hits') . ') >= '
                . $qb->createNamedParameter($demand->minHitCount, ParameterType::INTEGER)
            );
        }

        return $qb;
    }

    private function applyFilters(QueryBuilder $qb, Demand $demand): void
    {
        $this->applySiteScope($qb, $demand->allowedSiteIdentifiers);

        // Status filter: default shows active (0), showIgnored shows ignored (1)
        $qb->andWhere(
            $qb->expr()->eq('status', $qb->createNamedParameter($demand->showIgnored ? 1 : 0, ParameterType::INTEGER))
        );

        $siteIdentifier = Demand::siteConditionOf($demand->siteIdentifier);
        if ($siteIdentifier !== null) {
            $qb->andWhere(
                $qb->expr()->eq('site_identifier', $qb->createNamedParameter($siteIdentifier))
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
                $qb->expr()->like('referrer', $qb->createNamedParameter('%' . $qb->escapeLikeWildcards($demand->referrer) . '%'))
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
