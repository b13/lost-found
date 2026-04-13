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
use B13\LinkMonitor\Event\NotFoundCapturedEvent;
use B13\LinkMonitor\Storage\DatabaseStorage;
use Psr\EventDispatcher\EventDispatcherInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;
use TYPO3\CMS\Core\Cache\CacheManager;
use TYPO3\CMS\Core\Site\Entity\SiteInterface;

final class CaptureNotFoundMiddleware implements MiddlewareInterface
{
    /** Minimum seconds between two INSERTs for the same URL + site combination */
    private const RATE_LIMIT_TTL = 60;

    public function __construct(
        private readonly DatabaseStorage $storage,
        private readonly BotDetector $botDetector,
        private readonly EventDispatcherInterface $eventDispatcher,
        private readonly CacheManager $cacheManager,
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
        $url = (string)$uri;

        // Rate limiting: at most 1 INSERT per URL+site per RATE_LIMIT_TTL seconds
        $cacheKey = 'rl_' . sha1($siteIdentifier . '|' . $url);
        try {
            $cache = $this->cacheManager->getCache('link_monitor_rate_limit');
            if ($cache->has($cacheKey)) {
                return $response;
            }
            $cache->set($cacheKey, 1, [], self::RATE_LIMIT_TTL);
        } catch (\TYPO3\CMS\Core\Cache\Exception\NoSuchCacheException) {
            // Cache not yet configured (e.g. during install); proceed without rate limiting
        }

        $entry = new NotFoundEntry(
            url: $url,
            referrer: $request->getHeaderLine('Referer'),
            userAgent: $userAgent,
            siteIdentifier: $siteIdentifier,
            tstamp: time(),
        );

        $this->storage->add($entry);
        $this->eventDispatcher->dispatch(new NotFoundCapturedEvent($entry));

        return $response;
    }
}
