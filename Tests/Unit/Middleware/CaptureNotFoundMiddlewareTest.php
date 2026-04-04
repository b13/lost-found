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
use B13\LinkMonitor\DTO\NotFoundEntry;
use B13\LinkMonitor\Middleware\CaptureNotFoundMiddleware;
use B13\LinkMonitor\Storage\DatabaseStorage;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Psr\Http\Server\RequestHandlerInterface;
use TYPO3\CMS\Core\Http\Response;
use TYPO3\CMS\Core\Http\ServerRequest;

final class CaptureNotFoundMiddlewareTest extends TestCase
{
    #[Test]
    public function non404ResponseIsPassedThrough(): void
    {
        $storage = $this->createMock(DatabaseStorage::class);
        $storage->expects(self::never())->method('add');

        $subject = new CaptureNotFoundMiddleware($storage, new BotDetector());

        $handler = $this->createMock(RequestHandlerInterface::class);
        $handler->method('handle')->willReturn(new Response('php://temp', 200));

        $response = $subject->process(new ServerRequest('https://example.com/page'), $handler);

        self::assertSame(200, $response->getStatusCode());
    }

    #[Test]
    public function botRequestIsNotStored(): void
    {
        $storage = $this->createMock(DatabaseStorage::class);
        $storage->expects(self::never())->method('add');

        $subject = new CaptureNotFoundMiddleware($storage, new BotDetector());

        $handler = $this->createMock(RequestHandlerInterface::class);
        $handler->method('handle')->willReturn(new Response('php://temp', 404));

        $request = (new ServerRequest('https://example.com/missing'))
            ->withHeader('User-Agent', 'Googlebot/2.1');

        $subject->process($request, $handler);
    }

    #[Test]
    public function backendUserRequestIsNotStored(): void
    {
        $storage = $this->createMock(DatabaseStorage::class);
        $storage->expects(self::never())->method('add');

        $subject = new CaptureNotFoundMiddleware($storage, new BotDetector());

        $handler = $this->createMock(RequestHandlerInterface::class);
        $handler->method('handle')->willReturn(new Response('php://temp', 404));

        $request = (new ServerRequest('https://example.com/missing'))
            ->withHeader('User-Agent', 'Mozilla/5.0 Chrome/120')
            ->withCookieParams(['be_typo_user' => 'abc123']);

        $subject->process($request, $handler);
    }

    #[Test]
    public function valid404RequestIsStored(): void
    {
        $storage = $this->createMock(DatabaseStorage::class);
        $storage->expects(self::once())->method('add');

        $subject = new CaptureNotFoundMiddleware($storage, new BotDetector());

        $handler = $this->createMock(RequestHandlerInterface::class);
        $handler->method('handle')->willReturn(new Response('php://temp', 404));

        $request = (new ServerRequest('https://example.com/missing-page'))
            ->withHeader('User-Agent', 'Mozilla/5.0 Chrome/120')
            ->withHeader('Referer', 'https://example.com/other-page');

        $subject->process($request, $handler);
    }

    #[Test]
    public function queryStringIsStrippedFromStoredUrl(): void
    {
        $capturedEntry = null;
        $storage = $this->createMock(DatabaseStorage::class);
        $storage->expects(self::once())
            ->method('add')
            ->willReturnCallback(function (NotFoundEntry $entry) use (&$capturedEntry): void {
                $capturedEntry = $entry;
            });

        $subject = new CaptureNotFoundMiddleware($storage, new BotDetector());

        $handler = $this->createMock(RequestHandlerInterface::class);
        $handler->method('handle')->willReturn(new Response('php://temp', 404));

        $request = (new ServerRequest('https://example.com/missing?utm_source=google&ref=twitter'))
            ->withHeader('User-Agent', 'Mozilla/5.0 Chrome/120');

        $subject->process($request, $handler);

        self::assertNotNull($capturedEntry);
        self::assertSame('https://example.com/missing', $capturedEntry->url);
    }

    #[Test]
    public function fragmentIsStrippedFromStoredUrl(): void
    {
        $capturedEntry = null;
        $storage = $this->createMock(DatabaseStorage::class);
        $storage->expects(self::once())
            ->method('add')
            ->willReturnCallback(function (NotFoundEntry $entry) use (&$capturedEntry): void {
                $capturedEntry = $entry;
            });

        $subject = new CaptureNotFoundMiddleware($storage, new BotDetector());

        $handler = $this->createMock(RequestHandlerInterface::class);
        $handler->method('handle')->willReturn(new Response('php://temp', 404));

        $request = (new ServerRequest('https://example.com/missing#section'))
            ->withHeader('User-Agent', 'Mozilla/5.0 Chrome/120');

        $subject->process($request, $handler);

        self::assertNotNull($capturedEntry);
        self::assertSame('https://example.com/missing', $capturedEntry->url);
    }
}
