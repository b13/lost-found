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
use B13\LinkMonitor\Configuration\ExtensionConfiguration;
use B13\LinkMonitor\Service\CleanupService;
use B13\LinkMonitor\Storage\DatabaseStorage;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Tester\CommandTester;
use TYPO3\CMS\Core\Configuration\ExtensionConfiguration as CoreExtensionConfiguration;

final class CleanUpNotFoundEntriesCommandTest extends TestCase
{
    private function makeConfig(array $overrides = []): ExtensionConfiguration
    {
        $core = $this->createMock(CoreExtensionConfiguration::class);
        $core->method('get')->willReturnCallback(function (string $extKey, ?string $path = null) use ($overrides) {
            return $overrides[$path] ?? null;
        });
        return new ExtensionConfiguration($core);
    }

    /**
     * Helper: build a command wired with a real CleanupService over a mocked DatabaseStorage.
     * Returns [CommandTester, DatabaseStorage mock] so tests can assert on storage interactions.
     */
    private function makeCommand(array $configOverrides = []): array
    {
        $storage = $this->createMock(DatabaseStorage::class);
        $service = new CleanupService($storage);
        $command = new CleanUpNotFoundEntriesCommand($service, $this->makeConfig($configOverrides));
        return [new CommandTester($command), $storage];
    }

    #[Test]
    public function commandSucceedsAndReportsDeletionCount(): void
    {
        [$tester, $storage] = $this->makeCommand();
        $storage->expects(self::once())
            ->method('deleteOlderThan')
            ->willReturn(42);

        $tester->execute([]);

        self::assertSame(0, $tester->getStatusCode());
        self::assertStringContainsString('42', $tester->getDisplay());
    }

    #[Test]
    public function commandReportsNothingWhenNoEntriesDeleted(): void
    {
        [$tester, $storage] = $this->makeCommand();
        $storage->method('deleteOlderThan')->willReturn(0);

        $tester->execute([]);

        self::assertSame(0, $tester->getStatusCode());
        self::assertStringContainsString('nothing to delete', strtolower($tester->getDisplay()));
    }

    #[Test]
    public function dryRunCallsCountAndNotDelete(): void
    {
        [$tester, $storage] = $this->makeCommand();
        $storage->expects(self::once())->method('countOlderThan')->willReturn(7);
        $storage->expects(self::never())->method('deleteOlderThan');

        $tester->execute(['--dry-run' => true]);

        self::assertSame(0, $tester->getStatusCode());
        self::assertStringContainsString('DRY RUN', $tester->getDisplay());
        self::assertStringContainsString('7', $tester->getDisplay());
    }

    #[Test]
    public function customRetentionDaysProducesExpectedCutoff(): void
    {
        [$tester, $storage] = $this->makeCommand();
        $storage->expects(self::once())
            ->method('deleteOlderThan')
            ->with(self::callback(function (int $cutoff): bool {
                $expected = (new \DateTimeImmutable('-15 days midnight'))->getTimestamp();
                return abs($cutoff - $expected) < 5;
            }))
            ->willReturn(0);

        $tester->execute(['--retention-days' => 15]);

        self::assertSame(0, $tester->getStatusCode());
    }

    #[Test]
    public function retentionDefaultsToExtensionConfiguration(): void
    {
        [$tester, $storage] = $this->makeCommand(['retentionDays' => 45]);
        $storage->expects(self::once())
            ->method('deleteOlderThan')
            ->with(self::callback(function (int $cutoff): bool {
                $expected = (new \DateTimeImmutable('-45 days midnight'))->getTimestamp();
                return abs($cutoff - $expected) < 5;
            }))
            ->willReturn(0);

        $tester->execute([]);

        self::assertSame(0, $tester->getStatusCode());
    }

    #[Test]
    public function zeroRetentionDaysReturnsFailure(): void
    {
        [$tester, $storage] = $this->makeCommand();
        $storage->expects(self::never())->method('deleteOlderThan');

        $tester->execute(['--retention-days' => 0]);

        self::assertSame(1, $tester->getStatusCode());
    }

    #[Test]
    public function includeIgnoredFlagIsForwardedToStorage(): void
    {
        [$tester, $storage] = $this->makeCommand();
        $storage->expects(self::once())
            ->method('deleteOlderThan')
            ->with(self::anything(), true)
            ->willReturn(0);

        $tester->execute(['--include-ignored' => true]);

        self::assertSame(0, $tester->getStatusCode());
    }

    #[Test]
    public function cleanupIgnoredEntriesConfigDefaultsIncludeIgnored(): void
    {
        [$tester, $storage] = $this->makeCommand(['cleanupIgnoredEntries' => '1']);
        $storage->expects(self::once())
            ->method('deleteOlderThan')
            ->with(self::anything(), true)
            ->willReturn(0);

        $tester->execute([]);

        self::assertSame(0, $tester->getStatusCode());
    }
}
