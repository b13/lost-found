<?php
declare(strict_types=1);

/*
 * This file is part of TYPO3 CMS-based extension "link_monitor" by b13.
 *
 * It is free software; you can redistribute it and/or modify it under
 * the terms of the GNU General Public License, either version 2
 * of the License, or any later version.
 */

namespace B13\LinkMonitor\Event;

use B13\LinkMonitor\DTO\NotFoundEntry;

/**
 * Dispatched after a 404 entry has been persisted to the database.
 *
 * Listeners can use this event to send notifications, trigger integrations,
 * or implement custom alerting logic. The event is NOT dispatched for
 * rate-limited requests (i.e. when the same URL was already recorded within
 * the last 60 seconds).
 */
final class NotFoundCapturedEvent
{
    public function __construct(
        public readonly NotFoundEntry $entry,
    ) {}
}
