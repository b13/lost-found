<?php
declare(strict_types=1);

/*
 * This file is part of TYPO3 CMS-based extension "link_monitor" by b13.
 *
 * It is free software; you can redistribute it and/or modify it under
 * the terms of the GNU General Public License, either version 2
 * of the License, or any later version.
 */

namespace B13\LinkMonitor\Tests\Unit\Service;

use B13\LinkMonitor\Service\CleanupService;
use B13\LinkMonitor\Storage\DatabaseStorage;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class CleanupServiceTest extends TestCase
{
    #[Test]
    public function dryRunCallsCountAndNotDelete(): void
    {
        $storage = $this->createMock(DatabaseStorage::class);
        $storage->expects(self::once())->method('countOlderThan')->willReturn(7);
        $storage->expects(self::never())->method('deleteOlderThan');

        $count = (new CleanupService($storage))->run(30, true, false);

        self::assertSame(7, $count);
    }

    #[Test]
    public function realRunCallsDeleteAndNotCount(): void
    {
        $storage = $this->createMock(DatabaseStorage::class);
        $storage->expects(self::never())->method('countOlderThan');
        $storage->expects(self::once())->method('deleteOlderThan')->willReturn(3);

        $count = (new CleanupService($storage))->run(30, false, false);

        self::assertSame(3, $count);
    }

    #[Test]
    public function includeIgnoredFlagIsForwardedToStorage(): void
    {
        $storage = $this->createMock(DatabaseStorage::class);
        $storage->expects(self::once())
            ->method('deleteOlderThan')
            ->with(self::anything(), true)
            ->willReturn(0);

        (new CleanupService($storage))->run(30, false, true);
    }

    #[Test]
    public function negativeRetentionDaysThrows(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        (new CleanupService($this->createMock(DatabaseStorage::class)))->run(0, false, false);
    }

    #[Test]
    public function computeCutoffReturnsTimestampNDaysAgo(): void
    {
        $cutoff = (new CleanupService($this->createMock(DatabaseStorage::class)))->computeCutoff(30);
        $expected = (new \DateTimeImmutable('-30 days midnight'))->getTimestamp();

        self::assertEqualsWithDelta($expected, $cutoff, 5);
    }
}
