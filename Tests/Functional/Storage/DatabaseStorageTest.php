<?php

declare(strict_types=1);

/*
 * This file is part of TYPO3 CMS-based extension "lost_found" by b13.
 *
 * It is free software; you can redistribute it and/or modify it under
 * the terms of the GNU General Public License, either version 2
 * of the License, or any later version.
 */

namespace B13\LostFound\Tests\Functional\Storage;

use B13\LostFound\DTO\NotFoundEntry;
use B13\LostFound\Storage\DatabaseStorage;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

final class DatabaseStorageTest extends FunctionalTestCase
{
    protected array $testExtensionsToLoad = ['typo3conf/ext/lost_found'];

    private DatabaseStorage $subject;

    protected function setUp(): void
    {
        parent::setUp();
        $this->subject = $this->get(DatabaseStorage::class);
    }

    private function entry(array $override = []): NotFoundEntry
    {
        return new NotFoundEntry(
            url: $override['url'] ?? 'https://example.com/missing',
            referrer: $override['referrer'] ?? 'https://example.com/',
            userAgent: $override['userAgent'] ?? '',
            siteIdentifier: $override['site'] ?? 'main',
            tstamp: $override['tstamp'] ?? 1_700_000_000,
            isBot: $override['isBot'] ?? false,
        );
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function rows(): array
    {
        return $this->getConnectionPool()->getConnectionForTable(DatabaseStorage::TABLE_NAME)
            ->select(['*'], DatabaseStorage::TABLE_NAME, [], [], ['uid' => 'ASC'])
            ->fetchAllAssociative();
    }

    #[Test]
    public function firstHitInsertsARow(): void
    {
        self::assertTrue($this->subject->record($this->entry(), 60));

        $rows = $this->rows();
        self::assertCount(1, $rows);
        self::assertSame(1, (int)$rows[0]['hits']);
    }

    #[Test]
    public function furtherHitsWithinTheWindowIncrementTheRow(): void
    {
        self::assertTrue($this->subject->record($this->entry(), 60));
        self::assertFalse($this->subject->record($this->entry(['tstamp' => 1_700_000_030]), 60));
        self::assertFalse($this->subject->record($this->entry(['tstamp' => 1_700_000_059]), 60));

        $rows = $this->rows();
        self::assertCount(1, $rows);
        self::assertSame(3, (int)$rows[0]['hits']);
        self::assertSame(1_700_000_000, (int)$rows[0]['tstamp']);
    }

    #[Test]
    public function aHitAfterTheWindowStartsANewRow(): void
    {
        $this->subject->record($this->entry(), 60);
        self::assertTrue($this->subject->record($this->entry(['tstamp' => 1_700_000_060]), 60));

        self::assertCount(2, $this->rows());
    }

    #[Test]
    public function differentReferrerSiteOrTrafficTypeAreKeptApart(): void
    {
        $this->subject->record($this->entry(), 60);
        $this->subject->record($this->entry(['referrer' => 'https://other.example/']), 60);
        $this->subject->record($this->entry(['site' => 'other']), 60);
        $this->subject->record($this->entry(['isBot' => true]), 60);
        $this->subject->record($this->entry(['url' => 'https://example.com/else']), 60);

        self::assertCount(5, $this->rows());
    }

    #[Test]
    public function storedUserAgentsAreKeptApart(): void
    {
        $this->subject->record($this->entry(['userAgent' => 'Mozilla/5.0 Firefox']), 60);
        $this->subject->record($this->entry(['userAgent' => 'Mozilla/5.0 Chrome']), 60);
        $this->subject->record($this->entry(['userAgent' => 'Mozilla/5.0 Chrome']), 60);

        self::assertSame(
            ['Mozilla/5.0 Firefox' => 1, 'Mozilla/5.0 Chrome' => 2],
            array_map('intval', array_column($this->rows(), 'hits', 'user_agent'))
        );
    }

    #[Test]
    public function aWindowOfZeroAlwaysInserts(): void
    {
        $this->subject->record($this->entry(), 0);
        $this->subject->record($this->entry(), 0);

        self::assertCount(2, $this->rows());
    }

    #[Test]
    public function aNewRowOfAnIgnoredUrlIsIgnoredToo(): void
    {
        $this->subject->record($this->entry(), 60);
        $this->subject->ignoreByUrls(['https://example.com/missing']);

        self::assertFalse($this->subject->record($this->entry(['tstamp' => 1_700_000_070, 'referrer' => 'https://other.example/']), 60));
        self::assertTrue($this->subject->record($this->entry(['tstamp' => 1_700_000_070, 'site' => 'other']), 60));

        $rows = $this->rows();
        self::assertCount(3, $rows);
        self::assertSame([1, 1, 0], array_map(static fn(array $row): int => (int)$row['status'], $rows));
    }

    #[Test]
    public function anIgnoredRowTakesTheTimeOfAHitWithinTheWindow(): void
    {
        $this->subject->record($this->entry(), 60);
        $this->subject->record($this->entry(['url' => 'https://example.com/open']), 60);
        $this->subject->ignoreByUrls(['https://example.com/missing']);

        $this->subject->record($this->entry(['tstamp' => 1_700_000_030]), 60);
        $this->subject->record($this->entry(['tstamp' => 1_700_000_030, 'url' => 'https://example.com/open']), 60);

        $tstamps = array_map('intval', array_column($this->rows(), 'tstamp', 'url'));
        self::assertSame(1_700_000_030, $tstamps['https://example.com/missing']);
        self::assertSame(1_700_000_000, $tstamps['https://example.com/open']);
    }

    #[Test]
    public function anIgnoredUrlKeepsItsRowsHoweverOftenItIsHit(): void
    {
        $this->subject->record($this->entry(), 60);
        $this->subject->ignoreByUrls(['https://example.com/missing']);

        for ($hour = 1; $hour <= 24; $hour++) {
            self::assertFalse($this->subject->record($this->entry(['tstamp' => 1_700_000_000 + $hour * 3600]), 60));
        }

        $rows = $this->rows();
        self::assertCount(1, $rows);
        self::assertSame(1, (int)$rows[0]['status']);
        self::assertSame(25, (int)$rows[0]['hits']);
        self::assertSame(1_700_000_000 + 24 * 3600, (int)$rows[0]['tstamp']);
    }

    #[Test]
    public function aRestoredUrlRecordsOpenRowsAgain(): void
    {
        $this->subject->record($this->entry(), 60);
        $this->subject->ignoreByUrls(['https://example.com/missing']);
        $this->subject->restoreByUrls(['https://example.com/missing']);

        $this->subject->record($this->entry(['tstamp' => 1_700_000_060]), 60);

        self::assertSame([0, 0], array_map(static fn(array $row): int => (int)$row['status'], $this->rows()));
    }

    #[Test]
    public function ignoreAndRestoreAreLimitedToAllowedSites(): void
    {
        $this->subject->add($this->entry(['site' => 'main']));
        $this->subject->add($this->entry(['site' => 'other']));

        $this->subject->ignoreByUrls(['https://example.com/missing'], ['main']);
        $status = array_column($this->rows(), 'status', 'site_identifier');
        self::assertSame(1, (int)$status['main']);
        self::assertSame(0, (int)$status['other']);

        $this->subject->ignoreByUrls(['https://example.com/missing'], []);
        self::assertSame(0, (int)array_column($this->rows(), 'status', 'site_identifier')['other']);

        $this->subject->ignoreByUrls(['https://example.com/missing'], null);
        $this->subject->restoreByUrls(['https://example.com/missing'], ['other']);
        $status = array_column($this->rows(), 'status', 'site_identifier');
        self::assertSame(1, (int)$status['main']);
        self::assertSame(0, (int)$status['other']);
    }
}
