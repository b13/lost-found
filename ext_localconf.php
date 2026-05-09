<?php
declare(strict_types=1);

/*
 * This file is part of TYPO3 CMS-based extension "link_monitor" by b13.
 *
 * It is free software; you can redistribute it and/or modify it under
 * the terms of the GNU General Public License, either version 2
 * of the License, or any later version.
 */

defined('TYPO3') or die();

// Rate-limiting cache: prevents more than one INSERT per unique URL per configured TTL.
// Uses SimpleFileBackend so the limit persists across requests without a DB query.
$GLOBALS['TYPO3_CONF_VARS']['SYS']['caching']['cacheConfigurations']['link_monitor_rate_limit'] ??= [
    'frontend' => \TYPO3\CMS\Core\Cache\Frontend\VariableFrontend::class,
    'backend' => \TYPO3\CMS\Core\Cache\Backend\SimpleFileBackend::class,
];

// Scheduler task: deletes 404 entries older than the configured retention period.
// Compatible with TYPO3 v13 (legacy AbstractTask) and v14 (legacy API still supported).
$GLOBALS['TYPO3_CONF_VARS']['SC_OPTIONS']['scheduler']['tasks'][\B13\LinkMonitor\Task\CleanUpNotFoundEntriesTask::class] = [
    'extension' => 'link_monitor',
    'title' => 'LLL:EXT:link_monitor/Resources/Private/Language/locallang_be.xlf:task.cleanup.title',
    'description' => 'LLL:EXT:link_monitor/Resources/Private/Language/locallang_be.xlf:task.cleanup.description',
    'additionalFields' => '',
];
