<?php
declare(strict_types=1);

/*
 * This file is part of TYPO3 CMS-based extension "link_monitor" by b13.
 *
 * It is free software; you can redistribute it and/or modify it under
 * the terms of the GNU General Public License, either version 2
 * of the License, or any later version.
 */

namespace B13\LinkMonitor\Middleware;

use B13\LinkMonitor\BotDetector\BotDetector;
use B13\LinkMonitor\DTO\NotFoundEntry;
use B13\LinkMonitor\Storage\DatabaseStorage;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;
use TYPO3\CMS\Core\Site\Entity\SiteInterface;

final readonly class CaptureNotFoundMiddleware implements MiddlewareInterface
{
    public function __construct(
        private DatabaseStorage $storage,
        private BotDetector $botDetector,
    ) {}

    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        $response = $handler->handle($request);

        if ($response->getStatusCode() !== 404) {
            return $response;
        }

        $userAgent = $request->getHeaderLine('User-Agent');
        if ($this->botDetector->isBot($userAgent)) {
            return $response;
        }

        // Skip backend users
        if (isset($request->getCookieParams()['be_typo_user'])) {
            return $response;
        }

        $site = $request->getAttribute('site');
        $siteIdentifier = $site instanceof SiteInterface ? $site->getIdentifier() : '';

        // Strip query string and fragment — TYPO3 routing is path-based, so
        // /missing?utm_source=google and /missing?ref=twitter are the same broken URL.
        $uri = $request->getUri()->withQuery('')->withFragment('');

        $entry = new NotFoundEntry(
            url: (string)$uri,
            referrer: $request->getHeaderLine('Referer'),
            userAgent: $userAgent,
            siteIdentifier: $siteIdentifier,
            tstamp: time(),
        );

        $this->storage->add($entry);

        return $response;
    }
}
