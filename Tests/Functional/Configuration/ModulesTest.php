<?php

declare(strict_types=1);

/*
 * This file is part of TYPO3 CMS-based extension "lost_found" by b13.
 *
 * It is free software; you can redistribute it and/or modify it under
 * the terms of the GNU General Public License, either version 2
 * of the License, or any later version.
 */

namespace B13\LostFound\Tests\Functional\Configuration;

use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Backend\Module\ModuleRegistry;
use TYPO3\CMS\Core\Imaging\IconRegistry;
use TYPO3\CMS\Core\Information\Typo3Version;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

final class ModulesTest extends FunctionalTestCase
{
    protected array $testExtensionsToLoad = ['typo3conf/ext/lost_found'];

    #[Test]
    public function theModuleGroupOfTheCoreIsNotReplaced(): void
    {
        $group = $this->get(ModuleRegistry::class)->getModule('link_management');
        $coreProvidesGroup = version_compare((new Typo3Version())->getVersion(), '14.1.0', '>=');

        self::assertSame($coreProvidesGroup ? 'module-urls' : 'module-lost-found', $group->getIconIdentifier());
        self::assertSame($coreProvidesGroup ? 'site' : '', $group->getParentIdentifier());
        self::assertTrue($group->hasSubModule('lost_found_log'));
    }

    #[Test]
    public function allRegisteredIconsExist(): void
    {
        $iconRegistry = $this->get(IconRegistry::class);
        foreach (array_keys(require __DIR__ . '/../../../Configuration/Icons.php') as $identifier) {
            $source = $iconRegistry->getIconConfigurationByIdentifier($identifier)['options']['source'];
            self::assertFileExists(GeneralUtility::getFileAbsFileName($source));
        }
    }
}
