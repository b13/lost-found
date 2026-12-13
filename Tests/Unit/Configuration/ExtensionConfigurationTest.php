<?php

declare(strict_types=1);

/*
 * This file is part of TYPO3 CMS-based extension "lost_found" by b13.
 *
 * It is free software; you can redistribute it and/or modify it under
 * the terms of the GNU General Public License, either version 2
 * of the License, or any later version.
 */

namespace B13\LostFound\Tests\Unit\Configuration;

use B13\LostFound\Configuration\ExtensionConfiguration;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use TYPO3\CMS\Core\Configuration\Exception\ExtensionConfigurationPathDoesNotExistException;
use TYPO3\CMS\Core\Configuration\ExtensionConfiguration as CoreExtensionConfiguration;

final class ExtensionConfigurationTest extends TestCase
{
    private function makeSubject(array $overrides = []): ExtensionConfiguration
    {
        $core = $this->createMock(CoreExtensionConfiguration::class);
        $core->method('get')->willReturnCallback(function (string $extKey, ?string $path = null) use ($overrides) {
            return $overrides[$path] ?? null;
        });
        return new ExtensionConfiguration($core);
    }

    #[Test]
    public function defaultsAreReturnedWhenConfigurationIsEmpty(): void
    {
        $subject = $this->makeSubject([]);

        self::assertSame(30, $subject->getRetentionDays());
        self::assertSame(60, $subject->getRateLimitSeconds());
        self::assertSame(5, $subject->getDashboardWidgetThreshold());
        self::assertSame('7d', $subject->getDashboardWidgetTimeframe());
        self::assertSame('classify', $subject->getBotHandling());
        self::assertFalse($subject->getCleanupIgnoredEntries());
        self::assertFalse($subject->getStoreUserAgent());
        self::assertFalse($subject->getStoreFullReferrer());
    }

    #[Test]
    public function customValuesAreReturnedWhenSet(): void
    {
        $subject = $this->makeSubject([
            'retentionDays' => '60',
            'rateLimitSeconds' => '120',
            'dashboardWidgetThreshold' => '10',
            'dashboardWidgetTimeframe' => '24h',
            'botHandling' => 'exclude',
            'cleanupIgnoredEntries' => '1',
            'storeUserAgent' => '1',
            'storeFullReferrer' => '1',
        ]);

        self::assertSame(60, $subject->getRetentionDays());
        self::assertSame(120, $subject->getRateLimitSeconds());
        self::assertSame(10, $subject->getDashboardWidgetThreshold());
        self::assertSame('24h', $subject->getDashboardWidgetTimeframe());
        self::assertSame('exclude', $subject->getBotHandling());
        self::assertTrue($subject->getCleanupIgnoredEntries());
        self::assertTrue($subject->getStoreUserAgent());
        self::assertTrue($subject->getStoreFullReferrer());
    }

    #[Test]
    public function invalidValuesFallBackToDefaults(): void
    {
        $subject = $this->makeSubject([
            'retentionDays' => '0',
            'rateLimitSeconds' => '-5',
            'botHandling' => 'invalid',
            'dashboardWidgetTimeframe' => 'forever',
        ]);

        self::assertSame(30, $subject->getRetentionDays());
        self::assertSame(60, $subject->getRateLimitSeconds());
        self::assertSame('classify', $subject->getBotHandling());
        self::assertSame('7d', $subject->getDashboardWidgetTimeframe());
    }

    #[Test]
    public function stripQueryParametersAreSplitTrimmedAndFiltered(): void
    {
        $subject = $this->makeSubject([
            'stripQueryParameters' => 'utm_source , utm_medium,, foo,bar ',
        ]);

        self::assertSame(
            ['utm_source', 'utm_medium', 'foo', 'bar'],
            $subject->getStripQueryParameters()
        );
    }

    #[Test]
    public function stripQueryParametersFallsBackToDefaultListWhenUnset(): void
    {
        $subject = $this->makeSubject([]);

        self::assertContains('utm_source', $subject->getStripQueryParameters());
        self::assertContains('utm_campaign', $subject->getStripQueryParameters());
    }

    #[Test]
    public function botPatternsAreSplitOnNewlines(): void
    {
        $subject = $this->makeSubject([
            'botPatterns' => "Googlebot\n\nBingbot\n   spider  ",
        ]);

        self::assertSame(['Googlebot', 'Bingbot', 'spider'], $subject->getBotPatterns());
    }

    #[Test]
    public function botPatternsFallBackToDefaultsWhenEmpty(): void
    {
        $subject = $this->makeSubject(['botPatterns' => '']);

        $patterns = $subject->getBotPatterns();
        self::assertContains('bot', $patterns);
        self::assertContains('crawl', $patterns);
    }

    #[Test]
    public function aLeftoverBotOnlyValueFallsBackToDefaults(): void
    {
        $subject = $this->makeSubject(['botPatterns' => 'bot']);

        self::assertSame(ExtensionConfiguration::DEFAULT_BOT_PATTERNS, $subject->getBotPatterns());
    }

    #[Test]
    public function pathDoesNotExistExceptionFallsBackToDefault(): void
    {
        $core = $this->createMock(CoreExtensionConfiguration::class);
        $core->method('get')->willThrowException(
            new ExtensionConfigurationPathDoesNotExistException('not configured', 1715251200)
        );

        $subject = new ExtensionConfiguration($core);

        self::assertSame(30, $subject->getRetentionDays());
    }
}
