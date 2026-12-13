<?php

declare(strict_types=1);

/*
 * This file is part of TYPO3 CMS-based extension "lost_found" by b13.
 *
 * It is free software; you can redistribute it and/or modify it under
 * the terms of the GNU General Public License, either version 2
 * of the License, or any later version.
 */

namespace B13\LostFound\Middleware;

use B13\LostFound\BotDetector\BotDetector;
use B13\LostFound\Configuration\ExtensionConfiguration;
use B13\LostFound\DTO\NotFoundEntry;
use B13\LostFound\Event\NotFoundCapturedEvent;
use B13\LostFound\Service\UrlNormalizer;
use B13\LostFound\Storage\DatabaseStorage;
use Doctrine\DBAL\Exception as DbalException;
use Psr\EventDispatcher\EventDispatcherInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;
use Psr\Log\LoggerAwareInterface;
use Psr\Log\LoggerAwareTrait;
use TYPO3\CMS\Core\Context\Context;
use TYPO3\CMS\Core\Site\Entity\Site;

final class CaptureNotFoundMiddleware implements MiddlewareInterface, LoggerAwareInterface
{
    use LoggerAwareTrait;

    /** Column lengths of tx_lostfound_entry */
    private const MAX_URL_LENGTH = 2048;
    private const MAX_USER_AGENT_LENGTH = 512;

    public function __construct(
        private readonly DatabaseStorage $storage,
        private readonly BotDetector $botDetector,
        private readonly UrlNormalizer $urlNormalizer,
        private readonly EventDispatcherInterface $eventDispatcher,
        private readonly Context $context,
        private readonly ExtensionConfiguration $config,
    ) {}

    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        $response = $handler->handle($request);

        if ($response->getStatusCode() !== 404) {
            return $response;
        }

        // Requests of logged-in backend users are not recorded: editors who
        // preview hidden pages or follow links in the backend are not visitors.
        if ($this->context->getPropertyFromAspect('backend.user', 'isLoggedIn', false)) {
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
        // A request outside every site carries a NullSite, whose identifier is "#NULL".
        $siteIdentifier = $site instanceof Site ? $site->getIdentifier() : '';

        $url = mb_substr($this->urlNormalizer->normalize($request->getUri()), 0, self::MAX_URL_LENGTH);
        $referrer = $this->config->getStoreFullReferrer()
            ? $request->getHeaderLine('Referer')
            : $this->reduceReferrer($request->getHeaderLine('Referer'));

        $entry = new NotFoundEntry(
            url: $url,
            referrer: mb_substr($referrer, 0, self::MAX_URL_LENGTH),
            // The classification below is all the module needs; the raw header is opt-in.
            userAgent: $this->config->getStoreUserAgent() ? mb_substr($userAgent, 0, self::MAX_USER_AGENT_LENGTH) : '',
            siteIdentifier: $siteIdentifier,
            tstamp: time(),
            isBot: $isBot,
            userAgentCategory: $isBot ? NotFoundEntry::CATEGORY_BOT : NotFoundEntry::CATEGORY_HUMAN,
        );

        // Every hit is counted. Within the aggregation window, repeated hits are
        // added to the existing row, and only a new row dispatches the event.
        // A failure to record must never turn the 404 page into an error page.
        try {
            $isNewRow = $this->storage->record($entry, $this->config->getRateLimitSeconds());
        } catch (DbalException $e) {
            $this->logger?->error('Could not record 404 hit: {message}', ['message' => $e->getMessage()]);
            return $response;
        }
        if ($isNewRow) {
            $this->eventDispatcher->dispatch(new NotFoundCapturedEvent($entry));
        }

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
