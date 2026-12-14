<?php

declare(strict_types=1);

/*
 * This file is part of TYPO3 CMS-based extension "lost_found" by b13.
 *
 * It is free software; you can redistribute it and/or modify it under
 * the terms of the GNU General Public License, either version 2
 * of the License, or any later version.
 */

namespace B13\LostFound\Widget;

use B13\LostFound\Configuration\ExtensionConfiguration;
use B13\LostFound\Repository\NotFoundRepository;
use B13\LostFound\Security\SiteAccess;
use Psr\Http\Message\ServerRequestInterface;
use TYPO3\CMS\Backend\Routing\UriBuilder;
use TYPO3\CMS\Backend\View\BackendViewFactory;
use TYPO3\CMS\Core\Authentication\BackendUserAuthentication;
use TYPO3\CMS\Dashboard\Widgets\RequestAwareWidgetInterface;
use TYPO3\CMS\Dashboard\Widgets\WidgetConfigurationInterface;
use TYPO3\CMS\Dashboard\Widgets\WidgetInterface;

/**
 * Dashboard widget showing the top 404 URLs above a configurable threshold.
 * Honors `dashboardWidgetThreshold` and `dashboardWidgetTimeframe` from extension configuration.
 */
final class Top404UrlsWidget implements WidgetInterface, RequestAwareWidgetInterface
{
    private const DEFAULT_LIMIT = 10;

    private ?ServerRequestInterface $request = null;

    public function __construct(
        private readonly WidgetConfigurationInterface $configuration,
        private readonly NotFoundRepository $repository,
        private readonly ExtensionConfiguration $extensionConfiguration,
        private readonly BackendViewFactory $backendViewFactory,
        private readonly UriBuilder $uriBuilder,
        private readonly SiteAccess $siteAccess,
        /** @var array<string, mixed> */
        private readonly array $options = [],
    ) {}

    public function setRequest(ServerRequestInterface $request): void
    {
        $this->request = $request;
    }

    public function renderWidgetContent(): string
    {
        $limit = (int)($this->options['limit'] ?? self::DEFAULT_LIMIT);
        $threshold = $this->extensionConfiguration->getDashboardWidgetThreshold();
        $timeframe = $this->extensionConfiguration->getDashboardWidgetTimeframe();
        $sinceTimestamp = $this->resolveSinceTimestamp($timeframe);

        $entries = $this->findTopUrls($limit, $threshold, $sinceTimestamp);

        $view = $this->backendViewFactory->create(
            $this->request ?? $this->createSyntheticRequest(),
            ['b13/lost-found']
        );
        $view->assignMultiple([
            'entries' => $entries,
            'threshold' => $threshold,
            'timeframe' => $timeframe,
            'configuration' => $this->configuration,
            'options' => $this->options,
            'moduleUrl' => (string)$this->uriBuilder->buildUriFromRoute('lost_found_log'),
        ]);

        return $view->render('Widget/Top404Urls');
    }

    /**
     * @return array{entries: list<array{url: string, site_identifier: string, hit_count: int, last_seen: int}>, threshold: int, timeframe: string}
     */
    public function getEventData(): array
    {
        $limit = (int)($this->options['limit'] ?? self::DEFAULT_LIMIT);
        $threshold = $this->extensionConfiguration->getDashboardWidgetThreshold();
        $timeframe = $this->extensionConfiguration->getDashboardWidgetTimeframe();
        $sinceTimestamp = $this->resolveSinceTimestamp($timeframe);

        return [
            'entries' => $this->findTopUrls($limit, $threshold, $sinceTimestamp),
            'threshold' => $threshold,
            'timeframe' => $timeframe,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function getOptions(): array
    {
        return $this->options;
    }

    /**
     * @return list<array{url: string, site_identifier: string, hit_count: int, last_seen: int}>
     */
    private function findTopUrls(int $limit, int $threshold, int $sinceTimestamp): array
    {
        $backendUser = $GLOBALS['BE_USER'] ?? null;
        return $this->repository->findTopUrls(
            $limit,
            $threshold,
            $sinceTimestamp,
            $this->siteAccess->getAllowedSiteIdentifiers(
                $backendUser instanceof BackendUserAuthentication ? $backendUser : null
            )
        );
    }

    private function resolveSinceTimestamp(string $timeframe): int
    {
        return match ($timeframe) {
            ExtensionConfiguration::TIMEFRAME_24H => (new \DateTimeImmutable('-24 hours'))->getTimestamp(),
            ExtensionConfiguration::TIMEFRAME_7D => (new \DateTimeImmutable('-7 days midnight'))->getTimestamp(),
            default => 0,
        };
    }

    private function createSyntheticRequest(): ServerRequestInterface
    {
        // Fallback when widget is rendered outside an HTTP context (e.g. tests).
        // In normal Dashboard usage, setRequest() is called first.
        return $GLOBALS['TYPO3_REQUEST']
            ?? new \TYPO3\CMS\Core\Http\ServerRequest();
    }
}
