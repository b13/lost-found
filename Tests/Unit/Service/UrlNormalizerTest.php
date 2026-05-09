<?php
declare(strict_types=1);

/*
 * This file is part of TYPO3 CMS-based extension "link_monitor" by b13.
 *
 * It is free software; you can redistribute it and/or modify it under
 * the terms of the GNU General Public License, either version 2
 * of the License, or any later version.
 */

namespace B13\LinkMonitor\Tests\Unit\Service;

use B13\LinkMonitor\Configuration\ExtensionConfiguration;
use B13\LinkMonitor\Service\UrlNormalizer;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use TYPO3\CMS\Core\Configuration\ExtensionConfiguration as CoreExtensionConfiguration;
use TYPO3\CMS\Core\Http\Uri;

final class UrlNormalizerTest extends TestCase
{
    private function makeSubject(array $overrides = []): UrlNormalizer
    {
        $core = $this->createMock(CoreExtensionConfiguration::class);
        $core->method('get')->willReturnCallback(function (string $extKey, ?string $path = null) use ($overrides) {
            return $overrides[$path] ?? null;
        });
        return new UrlNormalizer(new ExtensionConfiguration($core));
    }

    #[Test]
    public function fragmentIsAlwaysStripped(): void
    {
        $subject = $this->makeSubject();
        $uri = new Uri('https://example.com/page#section');

        self::assertSame('https://example.com/page', $subject->normalize($uri));
    }

    #[Test]
    public function utmParametersAreStrippedByDefault(): void
    {
        $subject = $this->makeSubject();
        $uri = new Uri('https://example.com/page?utm_source=google&utm_medium=email');

        self::assertSame('https://example.com/page', $subject->normalize($uri));
    }

    #[Test]
    public function nonStrippedQueryParametersArePreserved(): void
    {
        $subject = $this->makeSubject();
        $uri = new Uri('https://example.com/page?id=42&utm_source=google');

        self::assertSame('https://example.com/page?id=42', $subject->normalize($uri));
    }

    #[Test]
    public function remainingQueryParametersAreSortedAlphabetically(): void
    {
        $subject = $this->makeSubject();
        $uri = new Uri('https://example.com/page?z=1&a=2&m=3');

        self::assertSame('https://example.com/page?a=2&m=3&z=1', $subject->normalize($uri));
    }

    #[Test]
    public function differentUtmCombinationsProduceSameNormalizedUrl(): void
    {
        $subject = $this->makeSubject();
        $a = $subject->normalize(new Uri('https://example.com/p?utm_source=newsletter&id=1'));
        $b = $subject->normalize(new Uri('https://example.com/p?id=1&utm_campaign=spring'));

        self::assertSame($a, $b);
    }

    #[Test]
    public function customStripListReplacesUtmDefault(): void
    {
        $subject = $this->makeSubject([
            'stripQueryParameters' => 'session,trace_id',
        ]);
        $uri = new Uri('https://example.com/p?session=xyz&trace_id=abc&utm_source=g&keep=1');

        // utm_source is no longer in the strip list — preserved
        self::assertSame('https://example.com/p?keep=1&utm_source=g', $subject->normalize($uri));
    }

    #[Test]
    public function emptyQueryStringRemainsEmpty(): void
    {
        $subject = $this->makeSubject();
        $uri = new Uri('https://example.com/page');

        self::assertSame('https://example.com/page', $subject->normalize($uri));
    }

    #[Test]
    public function queryWithOnlyStrippedParametersResolvesToBareUrl(): void
    {
        $subject = $this->makeSubject();
        $uri = new Uri('https://example.com/p?utm_source=x&utm_medium=y&utm_campaign=z');

        self::assertSame('https://example.com/p', $subject->normalize($uri));
    }
}
