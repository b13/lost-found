<?php

declare(strict_types=1);

/*
 * This file is part of TYPO3 CMS-based extension "lost_found" by b13.
 *
 * It is free software; you can redistribute it and/or modify it under
 * the terms of the GNU General Public License, either version 2
 * of the License, or any later version.
 */

namespace B13\LostFound\Tests\Functional\Repository;

use B13\LostFound\Repository\Demand;
use B13\LostFound\Repository\NotFoundRepository;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

/**
 * Hit counts sum the "hits" column, and every query honors the list of
 * sites the backend user may access.
 */
final class NotFoundRepositoryScopeTest extends FunctionalTestCase
{
    protected array $testExtensionsToLoad = ['typo3conf/ext/lost_found'];

    private NotFoundRepository $subject;

    protected function setUp(): void
    {
        parent::setUp();
        $this->subject = $this->get(NotFoundRepository::class);
        $this->insertRow(['site_identifier' => 'main', 'hits' => 5]);
        $this->insertRow(['site_identifier' => 'main', 'hits' => 2, 'referrer' => 'https://other.example/']);
        $this->insertRow(['site_identifier' => 'other', 'hits' => 7]);
        $this->insertRow(['site_identifier' => '', 'hits' => 1]);
    }

    private function insertRow(array $override): void
    {
        $this->getConnectionPool()->getConnectionForTable(NotFoundRepository::TABLE_NAME)->insert(
            NotFoundRepository::TABLE_NAME,
            array_merge([
                'url' => 'https://example.com/missing',
                'referrer' => 'https://example.com/',
                'site_identifier' => 'main',
                'tstamp' => time(),
                'hits' => 1,
            ], $override)
        );
    }

    private function remainingSites(): array
    {
        $sites = $this->getConnectionPool()->getConnectionForTable(NotFoundRepository::TABLE_NAME)
            ->select(['site_identifier'], NotFoundRepository::TABLE_NAME)
            ->fetchFirstColumn();
        sort($sites);
        return $sites;
    }

    #[Test]
    public function hitCountsSumTheHitsColumn(): void
    {
        $rows = array_column($this->subject->findByDemandGrouped(new Demand()), 'hit_count', 'site_identifier');

        self::assertSame(7, (int)$rows['main']);
        self::assertSame(7, (int)$rows['other']);
        self::assertSame(15, $this->subject->countByDemand(new Demand()));
    }

    #[Test]
    public function minHitCountFilterUsesSummedHits(): void
    {
        $rows = $this->subject->findByDemandGrouped(new Demand(minHitCount: 6));

        self::assertEqualsCanonicalizing(['main', 'other'], array_column($rows, 'site_identifier'));
    }

    #[Test]
    public function countHitsHonorsTheMinHitCountFilter(): void
    {
        self::assertSame(15, $this->subject->countByDemand(new Demand()));
        self::assertSame(14, $this->subject->countByDemand(new Demand(minHitCount: 6)));
        self::assertSame(12, $this->subject->countByDemand(new Demand(groupByReferrer: true, minHitCount: 5)));
    }

    #[Test]
    public function countUrlsHonorsTheMinHitCountFilter(): void
    {
        self::assertSame(3, $this->subject->countUrlsByDemand(new Demand()));
        self::assertSame(2, $this->subject->countUrlsByDemand(new Demand(minHitCount: 6)));
        self::assertSame(2, $this->subject->countUrlsByDemand(new Demand(groupByReferrer: true, minHitCount: 5)));
    }

    #[Test]
    public function restrictedDemandOnlyReturnsAllowedSites(): void
    {
        $demand = (new Demand())->withAllowedSiteIdentifiers(['main']);

        self::assertSame(['main'], array_column($this->subject->findByDemandGrouped($demand), 'site_identifier'));
        self::assertSame(['main'], array_column($this->subject->findAllByDemandGrouped($demand), 'site_identifier'));
        self::assertSame(1, $this->subject->countUrlsByDemand($demand));
        self::assertSame(7, $this->subject->countByDemand($demand));
    }

    #[Test]
    public function aSiteFilterOutsideTheAllowedSitesReturnsNothing(): void
    {
        $demand = (new Demand(siteIdentifier: 'other'))->withAllowedSiteIdentifiers(['main']);

        self::assertSame([], $this->subject->findByDemandGrouped($demand));
    }

    #[Test]
    public function anEmptyListOfAllowedSitesReturnsNothing(): void
    {
        $demand = (new Demand())->withAllowedSiteIdentifiers([]);

        self::assertSame([], $this->subject->findByDemandGrouped($demand));
        self::assertSame(0, $this->subject->countByDemand($demand));
        self::assertSame([], $this->subject->findDistinctSiteIdentifiers([]));
    }

    #[Test]
    public function distinctSitesAreLimitedToAllowedSites(): void
    {
        self::assertSame(['', 'main', 'other'], $this->subject->findDistinctSiteIdentifiers());
        self::assertSame(['other'], $this->subject->findDistinctSiteIdentifiers(['other']));
    }

    #[Test]
    public function topUrlsAreLimitedToAllowedSites(): void
    {
        $rows = $this->subject->findTopUrls(10, 1, 0, ['other']);

        self::assertCount(1, $rows);
        self::assertSame('other', $rows[0]['site_identifier']);
        self::assertSame(7, $rows[0]['hit_count']);
    }

    #[Test]
    public function deleteByUrlsOnlyDeletesInAllowedSites(): void
    {
        $this->subject->deleteByUrls(['https://example.com/missing'], ['main']);

        self::assertSame(['', 'other'], $this->remainingSites());
    }

    #[Test]
    public function deleteAllWithoutSiteOnlyDeletesAllowedSites(): void
    {
        $this->subject->deleteAll(null, ['other']);

        self::assertSame(['', 'main', 'main'], $this->remainingSites());
    }

    #[Test]
    public function deleteAllForASiteOutsideTheAllowedSitesDeletesNothing(): void
    {
        $this->subject->deleteAll('other', ['main']);

        self::assertCount(4, $this->remainingSites());
    }

    #[Test]
    public function deleteAllWithEmptyAllowedSitesDeletesNothing(): void
    {
        $this->subject->deleteAll(null, []);

        self::assertCount(4, $this->remainingSites());
    }
}
