<?php
declare(strict_types=1);

/*
 * This file is part of TYPO3 CMS-based extension "link_monitor" by b13.
 *
 * It is free software; you can redistribute it and/or modify it under
 * the terms of the GNU General Public License, either version 2
 * of the License, or any later version.
 */

namespace B13\LinkMonitor\DTO;

final class NotFoundEntry
{
    public function __construct(
        public readonly string $url,
        public readonly string $referrer,
        public readonly string $userAgent,
        public readonly string $siteIdentifier,
        public readonly int $tstamp,
    ) {}
}
