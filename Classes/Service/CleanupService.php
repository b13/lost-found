<?php
declare(strict_types=1);

/*
 * This file is part of TYPO3 CMS-based extension "link_monitor" by b13.
 *
 * It is free software; you can redistribute it and/or modify it under
 * the terms of the GNU General Public License, either version 2
 * of the License, or any later version.
 */

namespace B13\LinkMonitor\Service;

use B13\LinkMonitor\Storage\DatabaseStorage;

/**
 * Shared cleanup logic used by both the CLI command and the Scheduler task.
 * Computes a retention cutoff and deletes entries with tstamp older than it.
 */
final class CleanupService
{
    public function __construct(
        private readonly DatabaseStorage $storage,
    ) {}

    /**
     * Delete entries older than $retentionDays.
     * Returns the number of rows that would be (or were) deleted.
     */
    public function run(int $retentionDays, bool $dryRun, bool $includeIgnored): int
    {
        if ($retentionDays < 1) {
            throw new \InvalidArgumentException('Retention days must be at least 1', 1715251200);
        }

        $cutoff = $this->computeCutoff($retentionDays);

        if ($dryRun) {
            return $this->storage->countOlderThan($cutoff, $includeIgnored);
        }

        return $this->storage->deleteOlderThan($cutoff, $includeIgnored);
    }

    public function computeCutoff(int $retentionDays): int
    {
        return (new \DateTimeImmutable())
            ->modify(sprintf('-%d days', $retentionDays))
            ->setTime(0, 0, 0)
            ->getTimestamp();
    }
}
