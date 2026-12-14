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
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

final class NotFoundRepositoryTest extends FunctionalTestCase
{
    protected array $testExtensionsToLoad = ['typo3conf/ext/lost_found'];

    private NotFoundRepository $subject;

    protected function setUp(): void
    {
        parent::setUp();
        $this->subject = $this->get(NotFoundRepository::class);
    }

    // -----------------------------------------------------------------------
    // Helpers
    // -----------------------------------------------------------------------

    private function insertRow(array $override = []): void
    {
        $connection = $this->getConnectionPool()->getConnectionForTable(NotFoundRepository::TABLE_NAME);
        $connection->insert(
            NotFoundRepository::TABLE_NAME,
            array_merge([
                'url'             => 'https://example.com/missing',
                'referrer'        => 'https://example.com/',
                'user_agent'      => 'Mozilla/5.0',
                'site_identifier' => 'main',
                'tstamp'          => time(),
            ], $override)
        );
    }

    // -----------------------------------------------------------------------
    // findByDemandGrouped / countUrlsByDemand
    // -----------------------------------------------------------------------

    #[\PHPUnit\Framework\Attributes\Test]
    public function emptyTableReturnsNoRows(): void
    {
        $rows = $this->subject->findByDemandGrouped(new Demand());
        self::assertSame([], $rows);
    }

    #[\PHPUnit\Framework\Attributes\Test]
    public function multipleHitsForSameUrlAreGrouped(): void
    {
        $this->insertRow();
        $this->insertRow();
        $this->insertRow(['url' => 'https://example.com/other']);

        $rows = $this->subject->findByDemandGrouped(new Demand());

        self::assertCount(2, $rows);

        $byUrl = array_column($rows, null, 'url');
        self::assertSame(2, (int)$byUrl['https://example.com/missing']['hit_count']);
        self::assertSame(1, (int)$byUrl['https://example.com/other']['hit_count']);
    }

    #[\PHPUnit\Framework\Attributes\Test]
    public function countUrlsByDemandMatchesGroupedRowCount(): void
    {
        $this->insertRow(['url' => 'https://example.com/a']);
        $this->insertRow(['url' => 'https://example.com/a']);
        $this->insertRow(['url' => 'https://example.com/b']);

        $demand = new Demand();
        self::assertSame(2, $this->subject->countUrlsByDemand($demand));
        self::assertCount(2, $this->subject->findByDemandGrouped($demand));
    }

    #[\PHPUnit\Framework\Attributes\Test]
    public function groupByReferrerSplitsRowsPerReferrer(): void
    {
        $this->insertRow(['referrer' => 'https://google.com/']);
        $this->insertRow(['referrer' => 'https://twitter.com/']);

        $demand = new Demand(groupByReferrer: true);
        $rows = $this->subject->findByDemandGrouped($demand);

        self::assertCount(2, $rows);
    }

    // -----------------------------------------------------------------------
    // Filters
    // -----------------------------------------------------------------------

    #[\PHPUnit\Framework\Attributes\Test]
    public function siteIdentifierFilterLimitsResults(): void
    {
        $this->insertRow(['site_identifier' => 'main']);
        $this->insertRow(['site_identifier' => 'other']);

        $rows = $this->subject->findByDemandGrouped(new Demand(siteIdentifier: 'main'));

        self::assertCount(1, $rows);
        self::assertSame('main', $rows[0]['site_identifier']);
    }

    #[\PHPUnit\Framework\Attributes\Test]
    public function urlFilterMatchesExactUrl(): void
    {
        $this->insertRow(['url' => 'https://example.com/target']);
        $this->insertRow(['url' => 'https://example.com/other']);

        $rows = $this->subject->findByDemandGrouped(new Demand(urlFilter: 'https://example.com/target'));

        self::assertCount(1, $rows);
        self::assertSame('https://example.com/target', $rows[0]['url']);
    }

    #[\PHPUnit\Framework\Attributes\Test]
    public function referrerFilterUsesLikeMatch(): void
    {
        $this->insertRow(['referrer' => 'https://google.com/search?q=test']);
        $this->insertRow(['referrer' => 'https://example.com/']);

        $rows = $this->subject->findByDemandGrouped(new Demand(referrer: 'google.com'));

        self::assertCount(1, $rows);
    }

    #[\PHPUnit\Framework\Attributes\Test]
    public function dateFromFilterExcludesOlderEntries(): void
    {
        $old = (new \DateTimeImmutable('2024-01-01 12:00:00'))->getTimestamp();
        $new = (new \DateTimeImmutable('2025-06-01 12:00:00'))->getTimestamp();

        $this->insertRow(['tstamp' => $old, 'url' => 'https://example.com/old']);
        $this->insertRow(['tstamp' => $new, 'url' => 'https://example.com/new']);

        $rows = $this->subject->findByDemandGrouped(new Demand(dateFrom: '2025-01-01'));

        self::assertCount(1, $rows);
        self::assertSame('https://example.com/new', $rows[0]['url']);
    }

    #[\PHPUnit\Framework\Attributes\Test]
    public function dateToFilterExcludesNewerEntries(): void
    {
        $old = (new \DateTimeImmutable('2024-01-01 12:00:00'))->getTimestamp();
        $new = (new \DateTimeImmutable('2025-06-01 12:00:00'))->getTimestamp();

        $this->insertRow(['tstamp' => $old, 'url' => 'https://example.com/old']);
        $this->insertRow(['tstamp' => $new, 'url' => 'https://example.com/new']);

        $rows = $this->subject->findByDemandGrouped(new Demand(dateTo: '2024-12-31'));

        self::assertCount(1, $rows);
        self::assertSame('https://example.com/old', $rows[0]['url']);
    }

    // -----------------------------------------------------------------------
    // deleteByUrls / deleteAll
    // -----------------------------------------------------------------------

    #[\PHPUnit\Framework\Attributes\Test]
    public function deleteByUrlsRemovesAllHitsForMatchingUrls(): void
    {
        $this->insertRow(['url' => 'https://example.com/gone']);
        $this->insertRow(['url' => 'https://example.com/gone']);
        $this->insertRow(['url' => 'https://example.com/keep']);

        $this->subject->deleteByUrls(['https://example.com/gone']);

        $rows = $this->subject->findByDemandGrouped(new Demand());
        self::assertCount(1, $rows);
        self::assertSame('https://example.com/keep', $rows[0]['url']);
    }

    #[\PHPUnit\Framework\Attributes\Test]
    public function deleteByUrlsWithEmptyArrayDoesNothing(): void
    {
        $this->insertRow();

        $this->subject->deleteByUrls([]);

        self::assertCount(1, $this->subject->findByDemandGrouped(new Demand()));
    }

    #[\PHPUnit\Framework\Attributes\Test]
    public function deleteAllRemovesEveryRow(): void
    {
        $this->insertRow(['url' => 'https://example.com/a']);
        $this->insertRow(['url' => 'https://example.com/b']);

        $this->subject->deleteAll();

        self::assertSame([], $this->subject->findByDemandGrouped(new Demand()));
    }

    #[\PHPUnit\Framework\Attributes\Test]
    public function deleteAllWithSiteIdentifierOnlyRemovesThatSite(): void
    {
        $this->insertRow(['site_identifier' => 'main']);
        $this->insertRow(['site_identifier' => 'other', 'url' => 'https://example.com/other']);

        $this->subject->deleteAll('main');

        $rows = $this->subject->findByDemandGrouped(new Demand());
        self::assertCount(1, $rows);
        self::assertSame('other', $rows[0]['site_identifier']);
    }

    #[\PHPUnit\Framework\Attributes\Test]
    public function entriesWithoutSiteCanBeFilteredAndDeleted(): void
    {
        $this->insertRow(['site_identifier' => 'main']);
        $this->insertRow(['site_identifier' => '', 'url' => 'https://example.com/nosite']);

        self::assertSame(['', 'main'], $this->subject->findDistinctSiteIdentifiers());
        $rows = $this->subject->findByDemandGrouped(new Demand(siteIdentifier: Demand::WITHOUT_SITE));
        self::assertSame(['https://example.com/nosite'], array_column($rows, 'url'));

        $this->subject->deleteAll(Demand::siteConditionOf(Demand::WITHOUT_SITE));

        $rows = $this->subject->findByDemandGrouped(new Demand());
        self::assertSame(['main'], array_column($rows, 'site_identifier'));
    }

    // -----------------------------------------------------------------------
    // DatabaseStorage::deleteOlderThan (via ConnectionPool — same DB)
    // -----------------------------------------------------------------------

    #[\PHPUnit\Framework\Attributes\Test]
    public function deleteOlderThanRemovesOnlyExpiredRows(): void
    {
        $storage = $this->get(\B13\LostFound\Storage\DatabaseStorage::class);

        $old = (new \DateTimeImmutable('-100 days'))->getTimestamp();
        $new = (new \DateTimeImmutable('-1 day'))->getTimestamp();

        $this->insertRow(['tstamp' => $old, 'url' => 'https://example.com/old']);
        $this->insertRow(['tstamp' => $new, 'url' => 'https://example.com/new']);

        $cutoff = (new \DateTimeImmutable('-30 days'))->getTimestamp();
        $deleted = $storage->deleteOlderThan($cutoff);

        self::assertSame(1, $deleted);

        $rows = $this->subject->findByDemandGrouped(new Demand());
        self::assertCount(1, $rows);
        self::assertSame('https://example.com/new', $rows[0]['url']);
    }
}
