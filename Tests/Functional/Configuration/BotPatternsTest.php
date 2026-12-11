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

use B13\LostFound\BotDetector\BotDetector;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Core\Configuration\ExtensionConfiguration as CoreExtensionConfiguration;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

/**
 * The defaults of ext_conf_template.txt, as TYPO3 writes them into the
 * system configuration, lead to the built-in bot pattern list.
 */
final class BotPatternsTest extends FunctionalTestCase
{
    protected array $testExtensionsToLoad = ['typo3conf/ext/lost_found'];

    protected function setUp(): void
    {
        parent::setUp();
        unset($GLOBALS['TYPO3_CONF_VARS']['EXTENSIONS']['lost_found']);
        $this->get(CoreExtensionConfiguration::class)->synchronizeExtConfTemplateWithLocalConfiguration('lost_found');
    }

    #[Test]
    public function theTemplateDefaultLeavesThePatternsEmpty(): void
    {
        self::assertSame('', $this->get(CoreExtensionConfiguration::class)->get('lost_found', 'botPatterns'));
    }

    public static function botUserAgents(): array
    {
        return [
            'curl' => ['curl/8.4.0'],
            'python-requests' => ['python-requests/2.31.0'],
            'wget' => ['Wget/1.21.4'],
            'Lighthouse' => ['Mozilla/5.0 (Linux; Android 11) Chrome-Lighthouse'],
            'Googlebot' => ['Mozilla/5.0 (compatible; Googlebot/2.1; +http://www.google.com/bot.html)'],
        ];
    }

    #[Test]
    #[DataProvider('botUserAgents')]
    public function theDefaultsDetectCommonBots(string $userAgent): void
    {
        self::assertTrue($this->get(BotDetector::class)->isBot($userAgent));
    }

    #[Test]
    public function theDefaultsTreatABrowserAsHuman(): void
    {
        self::assertFalse($this->get(BotDetector::class)->isBot(
            'Mozilla/5.0 (Macintosh; Intel Mac OS X 14_5) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/17.5 Safari/605.1.15'
        ));
    }
}
