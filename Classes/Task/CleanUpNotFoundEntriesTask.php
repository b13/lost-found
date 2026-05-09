<?php
declare(strict_types=1);

/*
 * This file is part of TYPO3 CMS-based extension "link_monitor" by b13.
 *
 * It is free software; you can redistribute it and/or modify it under
 * the terms of the GNU General Public License, either version 2
 * of the License, or any later version.
 */

namespace B13\LinkMonitor\Task;

use B13\LinkMonitor\Configuration\ExtensionConfiguration;
use B13\LinkMonitor\Service\CleanupService;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\CMS\Scheduler\Task\AbstractTask;

/**
 * Scheduler task for periodic cleanup of old 404 entries.
 *
 * Reads retention settings from extension configuration so editors can manage
 * data retention without writing CLI commands.
 */
final class CleanUpNotFoundEntriesTask extends AbstractTask
{
    public function execute(): bool
    {
        $service = GeneralUtility::makeInstance(CleanupService::class);
        $config = GeneralUtility::makeInstance(ExtensionConfiguration::class);

        $service->run(
            $config->getRetentionDays(),
            false,
            $config->getCleanupIgnoredEntries(),
        );

        return true;
    }
}
