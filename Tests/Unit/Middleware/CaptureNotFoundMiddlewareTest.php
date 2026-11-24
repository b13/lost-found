<?php
declare(strict_types=1);

/*
 * This file is part of TYPO3 CMS-based extension "link_monitor" by b13.
 *
 * It is free software; you can redistribute it and/or modify it under
 * the terms of the GNU General Public License, either version 2
 * of the License, or any later version.
 */

namespace B13\LinkMonitor\Tests\Unit\Middleware;

use B13\LinkMonitor\BotDetector\BotDetector;
use B13\LinkMonitor\Configuration\ExtensionConfiguration;
use B13\LinkMonitor\DTO\NotFoundEntry;
use B13\LinkMonitor\Event\NotFoundCapturedEvent;
use B13\LinkMonitor\Middleware\CaptureNotFoundMiddleware;
use B13\LinkMonitor\Service\UrlNormalizer;
use B13\LinkMonitor\Storage\DatabaseStorage;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Psr\EventDispatcher\EventDispatcherInterface;
use Psr\Http\Server\RequestHandlerInterface;
use TYPO3\CMS\Core\Cache\Backend\NullBackend;
use TYPO3\CMS\Core\Cache\CacheManager;
use TYPO3\CMS\Core\Cache\Frontend\VariableFrontend;
use TYPO3\CMS\Core\Configuration\ExtensionConfiguration as CoreExtensionConfiguration;
use TYPO3\CMS\Core\Http\Response;
use TYPO3\CMS\Core\Http\ServerRequest;

final class CaptureNotFoundMiddlewareTest extends TestCase
{
    private function makeConfig(array $overrides = []): ExtensionConfiguration
    {
        $core = $this->createMock(CoreExtensionConfiguration::class);
        $core->method('get')->willReturnCallback(function (string $extKey, ?string $path = null) use ($overrides) {
            return $overrides[$path] ?? null;
        });
        return new ExtensionConfiguration($core);
    }

    private function makeSubject(
        DatabaseStorage $storage,
        ?EventDispatcherInterface $dispatcher = null,
        array $configOverrides = [],
    ): CaptureNotFoundMiddleware {
        $dispatcher ??= $this->createMock(EventDispatcherInterface::class);

        // Real in-memory cache so rate-limiting logic can run without file I/O
        $cache = new VariableFrontend('link_monitor_rate_limit', new NullBackend('test'));
        $cacheManager = $this->createMock(CacheManager::class);
        $cacheManager->method('getCache')->willReturn($cache);

        $config = $this->makeConfig($configOverrides);

        return new CaptureNotFoundMiddleware(
            $storage,
            new BotDetector($config),
            new UrlNormalizer($config),
            $dispatcher,
            $cacheManager,
            $config,
        );
    }

    #[Test]
    public function non404ResponseIsPassedThrough(): void
    {
        $storage = $this->createMock(DatabaseStorage::class);
        $storage->expects(self::never())->method('add');

        $subject = $this->makeSubject($storage);

        $handler = $this->createMock(RequestHandlerInterface::class);
        $handler->method('handle')->willReturn(new Response('php://temp', 200));

        $response = $subject->process(new ServerRequest('https://example.com/page'), $handler);

        self::assertSame(200, $response->getStatusCode());
    }

    #[Test]
    public function botRequestIsNotStoredInExcludeMode(): void
    {
        $storage = $this->createMock(DatabaseStorage::class);
        $storage->expects(self::never())->method('add');

        $subject = $this->makeSubject($storage, configOverrides: ['botHandling' => 'exclude']);

        $handler = $this->createMock(RequestHandlerInterface::class);
        $handler->method('handle')->willReturn(new Response('php://temp', 404));

        $request = (new ServerRequest('https://example.com/missing'))
            ->withHeader('User-Agent', 'Googlebot/2.1');

        $subject->process($request, $handler);
    }

    #[Test]
    public function botRequestIsStoredWithFlagInClassifyMode(): void
    {
        $captured = null;
        $storage = $this->createMock(DatabaseStorage::class);
        $storage->expects(self::once())
            ->method('add')
            ->willReturnCallback(function (NotFoundEntry $entry) use (&$captured): void {
                $captured = $entry;
            });

        $subject = $this->makeSubject($storage, configOverrides: ['botHandling' => 'classify']);

        $handler = $this->createMock(RequestHandlerInterface::class);
        $handler->method('handle')->willReturn(new Response('php://temp', 404));

        $request = (new ServerRequest('https://example.com/missing'))
            ->withHeader('User-Agent', 'Googlebot/2.1');

        $subject->process($request, $handler);

        self::assertNotNull($captured);
        self::assertTrue($captured->isBot);
        self::assertSame(NotFoundEntry::CATEGORY_BOT, $captured->userAgentCategory);
    }

    #[Test]
    public function backendUserRequestIsNotStored(): void
    {
        $storage = $this->createMock(DatabaseStorage::class);
        $storage->expects(self::never())->method('add');

        $subject = $this->makeSubject($storage);

        $handler = $this->createMock(RequestHandlerInterface::class);
        $handler->method('handle')->willReturn(new Response('php://temp', 404));

        $request = (new ServerRequest('https://example.com/missing'))
            ->withHeader('User-Agent', 'Mozilla/5.0 Chrome/120')
            ->withCookieParams(['be_typo_user' => 'abc123']);

        $subject->process($request, $handler);
    }

    #[Test]
    public function valid404RequestIsStoredAsHuman(): void
    {
        $captured = null;
        $storage = $this->createMock(DatabaseStorage::class);
        $storage->expects(self::once())
            ->method('add')
            ->willReturnCallback(function (NotFoundEntry $entry) use (&$captured): void {
                $captured = $entry;
            });

        $subject = $this->makeSubject($storage);

        $handler = $this->createMock(RequestHandlerInterface::class);
        $handler->method('handle')->willReturn(new Response('php://temp', 404));

        $request = (new ServerRequest('https://example.com/missing-page'))
            ->withHeader('User-Agent', 'Mozilla/5.0 Chrome/120')
            ->withHeader('Referer', 'https://example.com/other-page');

        $subject->process($request, $handler);

        self::assertNotNull($captured);
        self::assertFalse($captured->isBot);
        self::assertSame(NotFoundEntry::CATEGORY_HUMAN, $captured->userAgentCategory);
    }

    #[Test]
    public function valid404RequestDispatchesEvent(): void
    {
        $storage = $this->createMock(DatabaseStorage::class);
        $storage->method('add');

        $dispatcher = $this->createMock(EventDispatcherInterface::class);
        $dispatcher->expects(self::once())
            ->method('dispatch')
            ->with(self::isInstanceOf(NotFoundCapturedEvent::class));

        $subject = $this->makeSubject($storage, $dispatcher);

        $handler = $this->createMock(RequestHandlerInterface::class);
        $handler->method('handle')->willReturn(new Response('php://temp', 404));

        $request = (new ServerRequest('https://example.com/missing-page'))
            ->withHeader('User-Agent', 'Mozilla/5.0 Chrome/120');

        $subject->process($request, $handler);
    }

    #[Test]
    public function utmParametersAreStrippedFromStoredUrl(): void
    {
        $captured = null;
        $storage = $this->createMock(DatabaseStorage::class);
        $storage->expects(self::once())
            ->method('add')
            ->willReturnCallback(function (NotFoundEntry $entry) use (&$captured): void {
                $captured = $entry;
            });

        $subject = $this->makeSubject($storage);

        $handler = $this->createMock(RequestHandlerInterface::class);
        $handler->method('handle')->willReturn(new Response('php://temp', 404));

        $request = (new ServerRequest('https://example.com/missing?utm_source=google&ref=twitter'))
            ->withHeader('User-Agent', 'Mozilla/5.0 Chrome/120');

        $subject->process($request, $handler);

        self::assertNotNull($captured);
        self::assertSame('https://example.com/missing?ref=twitter', $captured->url);
    }

    #[Test]
    public function fragmentIsStrippedFromStoredUrl(): void
    {
        $captured = null;
        $storage = $this->createMock(DatabaseStorage::class);
        $storage->expects(self::once())
            ->method('add')
            ->willReturnCallback(function (NotFoundEntry $entry) use (&$captured): void {
                $captured = $entry;
            });

        $subject = $this->makeSubject($storage);

        $handler = $this->createMock(RequestHandlerInterface::class);
        $handler->method('handle')->willReturn(new Response('php://temp', 404));

        $request = (new ServerRequest('https://example.com/missing#section'))
            ->withHeader('User-Agent', 'Mozilla/5.0 Chrome/120');

        $subject->process($request, $handler);

        self::assertNotNull($captured);
        self::assertSame('https://example.com/missing', $captured->url);
    }

    private function captureEntry(ServerRequest $request, array $configOverrides = []): NotFoundEntry
    {
        $captured = null;
        $storage = $this->createMock(DatabaseStorage::class);
        $storage->expects(self::once())
            ->method('add')
            ->willReturnCallback(function (NotFoundEntry $entry) use (&$captured): void {
                $captured = $entry;
            });

        $handler = $this->createMock(RequestHandlerInterface::class);
        $handler->method('handle')->willReturn(new Response('php://temp', 404));

        $this->makeSubject($storage, configOverrides: $configOverrides)->process($request, $handler);

        self::assertNotNull($captured);
        return $captured;
    }

    #[Test]
    public function rawUserAgentIsNotStoredByDefault(): void
    {
        $entry = $this->captureEntry(
            (new ServerRequest('https://example.com/missing'))->withHeader('User-Agent', 'Googlebot/2.1')
        );

        self::assertSame('', $entry->userAgent);
        self::assertTrue($entry->isBot);
    }

    #[Test]
    public function rawUserAgentIsStoredWhenEnabled(): void
    {
        $entry = $this->captureEntry(
            (new ServerRequest('https://example.com/missing'))->withHeader('User-Agent', 'Mozilla/5.0 Chrome/120'),
            ['storeUserAgent' => '1'],
        );

        self::assertSame('Mozilla/5.0 Chrome/120', $entry->userAgent);
    }

    #[Test]
    public function referrerIsReducedToSchemeHostAndPathByDefault(): void
    {
        $entry = $this->captureEntry(
            (new ServerRequest('https://example.com/missing'))
                ->withHeader('User-Agent', 'Mozilla/5.0 Chrome/120')
                ->withHeader('Referer', 'https://user:secret@search.example.org:8443/results?q=jane+doe#top')
        );

        self::assertSame('https://search.example.org:8443/results', $entry->referrer);
    }

    #[Test]
    public function referrerWithoutHostIsDropped(): void
    {
        $entry = $this->captureEntry(
            (new ServerRequest('https://example.com/missing'))
                ->withHeader('User-Agent', 'Mozilla/5.0 Chrome/120')
                ->withHeader('Referer', 'not a url')
        );

        self::assertSame('', $entry->referrer);
    }

    #[Test]
    public function fullReferrerIsStoredWhenEnabled(): void
    {
        $entry = $this->captureEntry(
            (new ServerRequest('https://example.com/missing'))
                ->withHeader('User-Agent', 'Mozilla/5.0 Chrome/120')
                ->withHeader('Referer', 'https://example.com/search?q=test'),
            ['storeFullReferrer' => '1'],
        );

        self::assertSame('https://example.com/search?q=test', $entry->referrer);
    }
}
