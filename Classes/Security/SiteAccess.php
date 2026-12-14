<?php

declare(strict_types=1);

/*
 * This file is part of TYPO3 CMS-based extension "lost_found" by b13.
 *
 * It is free software; you can redistribute it and/or modify it under
 * the terms of the GNU General Public License, either version 2
 * of the License, or any later version.
 */

namespace B13\LostFound\Security;

use TYPO3\CMS\Core\Authentication\BackendUserAuthentication;
use TYPO3\CMS\Core\Site\SiteFinder;

/**
 * Decides which sites' 404 entries a backend user may see and change.
 *
 * Administrators see everything, including entries without a site. Other
 * users see the entries of every site whose root page is inside one of
 * their web mounts.
 */
final class SiteAccess
{
    public function __construct(
        private readonly SiteFinder $siteFinder,
    ) {}

    /**
     * @return list<string>|null null means no restriction
     */
    public function getAllowedSiteIdentifiers(?BackendUserAuthentication $backendUser): ?array
    {
        if ($backendUser === null) {
            return [];
        }
        if ($backendUser->isAdmin()) {
            return null;
        }
        $identifiers = [];
        foreach ($this->siteFinder->getAllSites() as $site) {
            if ($backendUser->isInWebMount($site->getRootPageId()) !== null) {
                $identifiers[] = $site->getIdentifier();
            }
        }
        return $identifiers;
    }
}
