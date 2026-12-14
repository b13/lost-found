<?php

declare(strict_types=1);

/*
 * This file is part of TYPO3 CMS-based extension "lost_found" by b13.
 *
 * It is free software; you can redistribute it and/or modify it under
 * the terms of the GNU General Public License, either version 2
 * of the License, or any later version.
 */

namespace B13\LostFound\Event;

use B13\LostFound\DTO\NotFoundEntry;

/**
 * Dispatched when a 404 creates a new open row in the database.
 *
 * Listeners can use this event to send notifications, trigger integrations,
 * or implement custom alerting logic. The event is NOT dispatched for hits
 * that are added to an existing row within the aggregation window
 * (rateLimitSeconds), so it fires about once per URL and window. Hits on a
 * URL that is ignored on its site do not dispatch it either. Two hits
 * that arrive at the same moment can each create a row and dispatch it.
 */
final class NotFoundCapturedEvent
{
    public function __construct(
        public readonly NotFoundEntry $entry,
    ) {}
}
