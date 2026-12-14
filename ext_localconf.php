<?php

declare(strict_types=1);

/*
 * This file is part of TYPO3 CMS-based extension "lost_found" by b13.
 *
 * It is free software; you can redistribute it and/or modify it under
 * the terms of the GNU General Public License, either version 2
 * of the License, or any later version.
 */

defined('TYPO3') or die();

// Scheduler task: deletes 404 entries older than the configured retention period.
// Compatible with TYPO3 v13 (legacy AbstractTask) and v14 (legacy API still supported).
$GLOBALS['TYPO3_CONF_VARS']['SC_OPTIONS']['scheduler']['tasks'][\B13\LostFound\Task\CleanUpNotFoundEntriesTask::class] = [
    'extension' => 'lost_found',
    'title' => 'LLL:EXT:lost_found/Resources/Private/Language/locallang_be.xlf:task.cleanup.title',
    'description' => 'LLL:EXT:lost_found/Resources/Private/Language/locallang_be.xlf:task.cleanup.description',
    'additionalFields' => '',
];
