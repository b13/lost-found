<?php
declare(strict_types=1);

/*
 * This file is part of TYPO3 CMS-based extension "link_monitor" by b13.
 *
 * It is free software; you can redistribute it and/or modify it under
 * the terms of the GNU General Public License, either version 2
 * of the License, or any later version.
 */

namespace B13\LinkMonitor\Tests\Unit\Command;

use B13\LinkMonitor\Command\CleanUpNotFoundEntriesCommand;
use B13\LinkMonitor\Storage\DatabaseStorage;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Tester\CommandTester;

final class CleanUpNotFoundEntriesCommandTest extends TestCase
{
    #[Test]
    public function commandSucceedsAndReportsDeletionCount(): void
    {
        $storage = $this->createMock(DatabaseStorage::class);
        $storage->expects(self::once())
            ->method('deleteOlderThan')
            ->willReturn(42);

        $tester = new CommandTester(new CleanUpNotFoundEntriesCommand($storage));
        $tester->execute([]);

        self::assertSame(0, $tester->getStatusCode());
        self::assertStringContainsString('42', $tester->getDisplay());
    }

    #[Test]
    public function commandReportsNothingWhenNoEntriesDeleted(): void
    {
        $storage = $this->createMock(DatabaseStorage::class);
        $storage->method('deleteOlderThan')->willReturn(0);

        $tester = new CommandTester(new CleanUpNotFoundEntriesCommand($storage));
        $tester->execute([]);

        self::assertSame(0, $tester->getStatusCode());
        self::assertStringContainsString('nothing to delete', strtolower($tester->getDisplay()));
    }

    #[Test]
    public function dryRunDoesNotCallStorage(): void
    {
        $storage = $this->createMock(DatabaseStorage::class);
        $storage->expects(self::never())->method('deleteOlderThan');

        $tester = new CommandTester(new CleanUpNotFoundEntriesCommand($storage));
        $tester->execute(['--dry-run' => true]);

        self::assertSame(0, $tester->getStatusCode());
        self::assertStringContainsString('DRY RUN', $tester->getDisplay());
    }

    #[Test]
    public function customRetentionDaysIsPassedThroughToStorage(): void
    {
        $storage = $this->createMock(DatabaseStorage::class);
        $storage->expects(self::once())
            ->method('deleteOlderThan')
            ->with(self::callback(function (int $cutoff): bool {
                // Cutoff should be approximately 30 days ago
                $expectedCutoff = (new \DateTimeImmutable('-30 days midnight'))->getTimestamp();
                return abs($cutoff - $expectedCutoff) < 5;
            }))
            ->willReturn(0);

        $tester = new CommandTester(new CleanUpNotFoundEntriesCommand($storage));
        $tester->execute(['--retention-days' => 30]);

        self::assertSame(0, $tester->getStatusCode());
    }

    #[Test]
    public function zeroRetentionDaysReturnsFailure(): void
    {
        $storage = $this->createMock(DatabaseStorage::class);
        $storage->expects(self::never())->method('deleteOlderThan');

        $tester = new CommandTester(new CleanUpNotFoundEntriesCommand($storage));
        $tester->execute(['--retention-days' => 0]);

        self::assertSame(1, $tester->getStatusCode());
    }
}
