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
use B13\LinkMonitor\Configuration\ExtensionConfiguration;
use B13\LinkMonitor\DTO\NotFoundEntry;
use B13\LinkMonitor\Event\NotFoundCapturedEvent;
use B13\LinkMonitor\Service\UrlNormalizer;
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
    public function __construct(
        private readonly DatabaseStorage $storage,
        private readonly BotDetector $botDetector,
        private readonly UrlNormalizer $urlNormalizer,
        private readonly EventDispatcherInterface $eventDispatcher,
        private readonly CacheManager $cacheManager,
        private readonly ExtensionConfiguration $config,
    ) {}

    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        $response = $handler->handle($request);

        if ($response->getStatusCode() !== 404) {
            return $response;
        }

        // Skip backend users — broken links visible only to admins are not editor-facing 404s
        if (isset($request->getCookieParams()['be_typo_user'])) {
            return $response;
        }

        $userAgent = $request->getHeaderLine('User-Agent');
        $isBot = $this->botDetector->isBot($userAgent);

        // Bot exclude mode: drop bot traffic entirely (matches legacy behavior).
        // Bot classify mode: record but flag — lets editors filter human vs bot.
        if ($isBot && $this->config->getBotHandling() === ExtensionConfiguration::BOT_HANDLING_EXCLUDE) {
            return $response;
        }

        $site = $request->getAttribute('site');
        $siteIdentifier = $site instanceof SiteInterface ? $site->getIdentifier() : '';

        $url = $this->urlNormalizer->normalize($request->getUri());

        $cacheKey = 'rl_' . sha1($siteIdentifier . '|' . $url);
        try {
            $cache = $this->cacheManager->getCache('link_monitor_rate_limit');
            if ($cache->has($cacheKey)) {
                return $response;
            }
            $cache->set($cacheKey, 1, [], $this->config->getRateLimitSeconds());
        } catch (\TYPO3\CMS\Core\Cache\Exception\NoSuchCacheException) {
            // Cache not yet configured (e.g. during install); proceed without rate limiting
        }

        $entry = new NotFoundEntry(
            url: $url,
            referrer: $this->config->getStoreFullReferrer()
                ? $request->getHeaderLine('Referer')
                : $this->reduceReferrer($request->getHeaderLine('Referer')),
            // The classification below is all the module needs; the raw header is opt-in.
            userAgent: $this->config->getStoreUserAgent() ? $userAgent : '',
            siteIdentifier: $siteIdentifier,
            tstamp: time(),
            isBot: $isBot,
            userAgentCategory: $isBot ? NotFoundEntry::CATEGORY_BOT : NotFoundEntry::CATEGORY_HUMAN,
        );

        $this->storage->add($entry);
        $this->eventDispatcher->dispatch(new NotFoundCapturedEvent($entry));

        return $response;
    }

    /**
     * Keeps scheme, host, port and path of a referrer and drops query string,
     * fragment and credentials, which may carry search terms or session data.
     */
    private function reduceReferrer(string $referrer): string
    {
        if ($referrer === '') {
            return '';
        }
        $parts = parse_url($referrer);
        if ($parts === false || !isset($parts['host'])) {
            return '';
        }
        return ($parts['scheme'] ?? 'https') . '://' . $parts['host']
            . (isset($parts['port']) ? ':' . $parts['port'] : '')
            . ($parts['path'] ?? '/');
    }
}
