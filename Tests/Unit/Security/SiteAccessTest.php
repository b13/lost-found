<?php

declare(strict_types=1);

/*
 * This file is part of TYPO3 CMS-based extension "lost_found" by b13.
 *
 * It is free software; you can redistribute it and/or modify it under
 * the terms of the GNU General Public License, either version 2
 * of the License, or any later version.
 */

namespace B13\LostFound\Tests\Unit\Security;

use B13\LostFound\Security\SiteAccess;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use TYPO3\CMS\Core\Authentication\BackendUserAuthentication;
use TYPO3\CMS\Core\Site\Entity\Site;
use TYPO3\CMS\Core\Site\SiteFinder;

final class SiteAccessTest extends TestCase
{
    private function makeSubject(): SiteAccess
    {
        $siteFinder = $this->createMock(SiteFinder::class);
        $siteFinder->method('getAllSites')->willReturn([
            'main' => new Site('main', 1, ['base' => 'https://main.example/']),
            'other' => new Site('other', 2, ['base' => 'https://other.example/']),
        ]);
        return new SiteAccess($siteFinder);
    }

    #[Test]
    public function noBackendUserSeesNothing(): void
    {
        self::assertSame([], $this->makeSubject()->getAllowedSiteIdentifiers(null));
    }

    #[Test]
    public function adminIsNotRestricted(): void
    {
        $user = $this->createMock(BackendUserAuthentication::class);
        $user->method('isAdmin')->willReturn(true);

        self::assertNull($this->makeSubject()->getAllowedSiteIdentifiers($user));
    }

    #[Test]
    public function editorSeesSitesWhoseRootPageIsInAWebMount(): void
    {
        $user = $this->createMock(BackendUserAuthentication::class);
        $user->method('isAdmin')->willReturn(false);
        $user->method('isInWebMount')->willReturnCallback(
            static fn(int $pageId): ?int => $pageId === 2 ? 2 : null
        );

        self::assertSame(['other'], $this->makeSubject()->getAllowedSiteIdentifiers($user));
    }
}
