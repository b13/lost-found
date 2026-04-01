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

class NotFoundRepository
{
    public const TABLE_NAME = 'tx_link_monitor_entry';

    public function __construct(
        protected readonly ConnectionPool $connectionPool,
    ) {}

    public function findByDemand(Demand $demand): array
    {
        $qb = $this->connectionPool->getQueryBuilderForTable(self::TABLE_NAME);
        $qb->select('*')
            ->from(self::TABLE_NAME)
            ->orderBy('tstamp', 'DESC')
            ->setFirstResult($demand->getOffset())
            ->setMaxResults($demand->limit);

        $this->applyFilters($qb, $demand);

        return $qb->executeQuery()->fetchAllAssociative();
    }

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

    public function deleteByUids(array $uids): void
    {
        if ($uids === []) {
            return;
        }
        $connection = $this->connectionPool->getConnectionForTable(self::TABLE_NAME);
        $qb = $connection->createQueryBuilder();
        $qb->delete(self::TABLE_NAME)
            ->where(
                $qb->expr()->in(
                    'uid',
                    array_map('intval', $uids)
                )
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

    private function applyFilters(\TYPO3\CMS\Core\Database\Query\QueryBuilder $qb, Demand $demand): void
    {
        if ($demand->siteIdentifier !== '') {
            $qb->andWhere(
                $qb->expr()->eq('site_identifier', $qb->createNamedParameter($demand->siteIdentifier))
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
}
