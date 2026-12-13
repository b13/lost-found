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

final class NotFoundRepositoryFiltersTest extends FunctionalTestCase
{
    protected array $testExtensionsToLoad = ['typo3conf/ext/lost_found'];

    private NotFoundRepository $subject;

    protected function setUp(): void
    {
        parent::setUp();
        $this->subject = $this->get(NotFoundRepository::class);
    }

    private function insertRow(array $override = []): void
    {
        $connection = $this->getConnectionPool()->getConnectionForTable(NotFoundRepository::TABLE_NAME);
        $connection->insert(
            NotFoundRepository::TABLE_NAME,
            array_merge([
                'url'                 => 'https://example.com/missing',
                'referrer'            => 'https://example.com/',
                'user_agent'          => 'Mozilla/5.0',
                'user_agent_category' => 1,
                'is_bot'              => 0,
                'site_identifier'     => 'main',
                'tstamp'              => time(),
                'status'              => 0,
            ], $override)
        );
    }

    #[\PHPUnit\Framework\Attributes\Test]
    public function referrerFilterTreatsWildcardsAsText(): void
    {
        $this->insertRow(['referrer' => 'https://example.com/100%_off']);
        $this->insertRow(['url' => 'https://example.com/other', 'referrer' => 'https://example.com/1000-off']);

        self::assertCount(1, $this->subject->findByDemandGrouped(new Demand(referrer: '100%_off')));
        self::assertCount(1, $this->subject->findByDemandGrouped(new Demand(referrer: '%')));
    }

    // -----------------------------------------------------------------------
    // minHitCount filter
    // -----------------------------------------------------------------------

    #[\PHPUnit\Framework\Attributes\Test]
    public function minHitCountFiltersGroupsBelowThreshold(): void
    {
        $this->insertRow(['url' => 'https://example.com/popular']);
        $this->insertRow(['url' => 'https://example.com/popular']);
        $this->insertRow(['url' => 'https://example.com/popular']);
        $this->insertRow(['url' => 'https://example.com/rare']);

        $rows = $this->subject->findByDemandGrouped(new Demand(minHitCount: 2));

        self::assertCount(1, $rows);
        self::assertSame('https://example.com/popular', $rows[0]['url']);
    }

    #[\PHPUnit\Framework\Attributes\Test]
    public function minHitCountZeroIncludesAllGroups(): void
    {
        $this->insertRow(['url' => 'https://example.com/a']);
        $this->insertRow(['url' => 'https://example.com/b']);

        $rows = $this->subject->findByDemandGrouped(new Demand(minHitCount: 0));

        self::assertCount(2, $rows);
    }

    // -----------------------------------------------------------------------
    // trafficType filter
    // -----------------------------------------------------------------------

    #[\PHPUnit\Framework\Attributes\Test]
    public function humansOnlyTrafficTypeExcludesBots(): void
    {
        $this->insertRow(['url' => 'https://example.com/h', 'is_bot' => 0]);
        $this->insertRow(['url' => 'https://example.com/b', 'is_bot' => 1]);

        $rows = $this->subject->findByDemandGrouped(new Demand(trafficType: Demand::TRAFFIC_TYPE_HUMAN));

        self::assertCount(1, $rows);
        self::assertSame('https://example.com/h', $rows[0]['url']);
    }

    #[\PHPUnit\Framework\Attributes\Test]
    public function botsOnlyTrafficTypeExcludesHumans(): void
    {
        $this->insertRow(['url' => 'https://example.com/h', 'is_bot' => 0]);
        $this->insertRow(['url' => 'https://example.com/b', 'is_bot' => 1]);

        $rows = $this->subject->findByDemandGrouped(new Demand(trafficType: Demand::TRAFFIC_TYPE_BOT));

        self::assertCount(1, $rows);
        self::assertSame('https://example.com/b', $rows[0]['url']);
    }

    #[\PHPUnit\Framework\Attributes\Test]
    public function trafficTypeAllReturnsBoth(): void
    {
        $this->insertRow(['url' => 'https://example.com/h', 'is_bot' => 0]);
        $this->insertRow(['url' => 'https://example.com/b', 'is_bot' => 1]);

        $rows = $this->subject->findByDemandGrouped(new Demand(trafficType: Demand::TRAFFIC_TYPE_ALL));

        self::assertCount(2, $rows);
    }

    // -----------------------------------------------------------------------
    // findTopUrls (dashboard widget)
    // -----------------------------------------------------------------------

    #[\PHPUnit\Framework\Attributes\Test]
    public function findTopUrlsReturnsHighestHitCountFirst(): void
    {
        $this->insertRow(['url' => 'https://example.com/a']);
        $this->insertRow(['url' => 'https://example.com/b']);
        $this->insertRow(['url' => 'https://example.com/b']);
        $this->insertRow(['url' => 'https://example.com/c']);
        $this->insertRow(['url' => 'https://example.com/c']);
        $this->insertRow(['url' => 'https://example.com/c']);

        $rows = $this->subject->findTopUrls(10, 1, 0);

        self::assertCount(3, $rows);
        self::assertSame('https://example.com/c', $rows[0]['url']);
        self::assertSame(3, $rows[0]['hit_count']);
        self::assertSame('https://example.com/b', $rows[1]['url']);
        self::assertSame('https://example.com/a', $rows[2]['url']);
    }

    #[\PHPUnit\Framework\Attributes\Test]
    public function findTopUrlsHonorsThreshold(): void
    {
        $this->insertRow(['url' => 'https://example.com/popular']);
        $this->insertRow(['url' => 'https://example.com/popular']);
        $this->insertRow(['url' => 'https://example.com/popular']);
        $this->insertRow(['url' => 'https://example.com/popular']);
        $this->insertRow(['url' => 'https://example.com/popular']);
        $this->insertRow(['url' => 'https://example.com/rare']);

        // threshold=5 → only "popular" (5 hits) qualifies; "rare" (1 hit) drops out
        $rows = $this->subject->findTopUrls(10, 5, 0);

        self::assertCount(1, $rows);
        self::assertSame('https://example.com/popular', $rows[0]['url']);
    }

    #[\PHPUnit\Framework\Attributes\Test]
    public function findTopUrlsExcludesBotsAndIgnoredEntries(): void
    {
        $this->insertRow(['url' => 'https://example.com/h', 'is_bot' => 0, 'status' => 0]);
        $this->insertRow(['url' => 'https://example.com/b', 'is_bot' => 1, 'status' => 0]);
        $this->insertRow(['url' => 'https://example.com/i', 'is_bot' => 0, 'status' => 1]);

        $rows = $this->subject->findTopUrls(10, 1, 0);

        self::assertCount(1, $rows);
        self::assertSame('https://example.com/h', $rows[0]['url']);
    }

    #[\PHPUnit\Framework\Attributes\Test]
    public function findTopUrlsHonorsSinceTimestamp(): void
    {
        $old = (new \DateTimeImmutable('-30 days'))->getTimestamp();
        $now = time();

        $this->insertRow(['url' => 'https://example.com/old', 'tstamp' => $old]);
        $this->insertRow(['url' => 'https://example.com/now', 'tstamp' => $now]);

        $cutoff = (new \DateTimeImmutable('-7 days'))->getTimestamp();
        $rows = $this->subject->findTopUrls(10, 1, $cutoff);

        self::assertCount(1, $rows);
        self::assertSame('https://example.com/now', $rows[0]['url']);
    }

    #[\PHPUnit\Framework\Attributes\Test]
    public function findTopUrlsLimitCapsResultCount(): void
    {
        for ($i = 0; $i < 15; $i++) {
            $this->insertRow(['url' => 'https://example.com/u' . $i]);
        }

        $rows = $this->subject->findTopUrls(5, 1, 0);

        self::assertCount(5, $rows);
    }

    // -----------------------------------------------------------------------
    // DatabaseStorage::countOlderThan / cleanup with includeIgnored
    // -----------------------------------------------------------------------

    #[\PHPUnit\Framework\Attributes\Test]
    public function countOlderThanCountsCorrectly(): void
    {
        $storage = $this->get(\B13\LostFound\Storage\DatabaseStorage::class);

        $old = (new \DateTimeImmutable('-100 days'))->getTimestamp();
        $new = (new \DateTimeImmutable('-1 day'))->getTimestamp();

        $this->insertRow(['url' => 'https://example.com/old1', 'tstamp' => $old]);
        $this->insertRow(['url' => 'https://example.com/old2', 'tstamp' => $old]);
        $this->insertRow(['url' => 'https://example.com/new', 'tstamp' => $new]);

        $cutoff = (new \DateTimeImmutable('-30 days'))->getTimestamp();
        self::assertSame(2, $storage->countOlderThan($cutoff));
    }

    #[\PHPUnit\Framework\Attributes\Test]
    public function deleteOlderThanRespectsIncludeIgnoredFalse(): void
    {
        $storage = $this->get(\B13\LostFound\Storage\DatabaseStorage::class);

        $old = (new \DateTimeImmutable('-100 days'))->getTimestamp();
        $this->insertRow(['url' => 'https://example.com/active', 'tstamp' => $old, 'status' => 0]);
        $this->insertRow(['url' => 'https://example.com/ignored', 'tstamp' => $old, 'status' => 1]);

        $cutoff = (new \DateTimeImmutable('-30 days'))->getTimestamp();
        $deleted = $storage->deleteOlderThan($cutoff, includeIgnored: false);

        self::assertSame(1, $deleted);

        $rows = $this->subject->findByDemandGrouped(new Demand(showIgnored: true));
        self::assertCount(1, $rows);
        self::assertSame('https://example.com/ignored', $rows[0]['url']);
    }
}
