<?php

declare(strict_types=1);

/*
 * This file is part of TYPO3 CMS-based extension "lost_found" by b13.
 *
 * It is free software; you can redistribute it and/or modify it under
 * the terms of the GNU General Public License, either version 2
 * of the License, or any later version.
 */

namespace B13\LostFound\Controller;

use B13\LostFound\Export\CsvExport;
use B13\LostFound\Repository\Demand;
use B13\LostFound\Repository\EntrySelection;
use B13\LostFound\Repository\NotFoundRepository;
use B13\LostFound\Security\SiteAccess;
use B13\LostFound\Storage\DatabaseStorage;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use TYPO3\CMS\Backend\Attribute\AsController;
use TYPO3\CMS\Backend\Routing\UriBuilder;
use TYPO3\CMS\Backend\Template\Components\ButtonBar;
use TYPO3\CMS\Backend\Template\ModuleTemplate;
use TYPO3\CMS\Backend\Template\ModuleTemplateFactory;
use TYPO3\CMS\Core\Authentication\BackendUserAuthentication;
use TYPO3\CMS\Core\Http\RedirectResponse;
use TYPO3\CMS\Core\Http\Response;
use TYPO3\CMS\Core\Imaging\IconFactory;
use TYPO3\CMS\Core\Imaging\IconSize;
use TYPO3\CMS\Core\Information\Typo3Version;
use TYPO3\CMS\Core\Localization\LanguageService;

#[AsController]
final class NotFoundLogController
{
    private const MODULE_IDENTIFIER = 'lost_found_log';

    public function __construct(
        private readonly NotFoundRepository $repository,
        private readonly DatabaseStorage $storage,
        private readonly ModuleTemplateFactory $moduleTemplateFactory,
        private readonly IconFactory $iconFactory,
        private readonly UriBuilder $uriBuilder,
        private readonly SiteAccess $siteAccess,
        private readonly CsvExport $csvExport,
    ) {}

    public function handleRequest(ServerRequestInterface $request): ResponseInterface
    {
        // The backend routing already enforces module access for this route,
        // including POST requests and the CSV export. Checked here again so the
        // write actions never depend on how the controller is reached.
        $backendUser = $this->getBackendUser();
        if ($backendUser === null || !$backendUser->check('modules', self::MODULE_IDENTIFIER)) {
            return new Response('php://temp', 403);
        }

        if ($request->getMethod() === 'POST') {
            return $this->handlePostAction($request);
        }

        $params = $request->getQueryParams();
        if (($params['action'] ?? '') === 'exportCsv') {
            return $this->handleExportCsv($request);
        }

        $demand = $this->createDemand($request);
        $moduleUrl = (string)$this->uriBuilder->buildUriFromRoute(self::MODULE_IDENTIFIER);
        $requestUri = $request->getAttribute('normalizedParams')->getRequestUri();

        $entries = $this->repository->findByDemandGrouped($demand);
        $totalUrls = $this->repository->countUrlsByDemand($demand);
        $totalHits = $this->repository->countByDemand($demand);
        $sites = $this->repository->findDistinctSiteIdentifiers($demand->allowedSiteIdentifiers);

        // Enrich rows with referrer drill-down URL when not grouping by referrer
        if (!$demand->groupByReferrer) {
            foreach ($entries as &$entry) {
                if ((int)($entry['referrer_count'] ?? 0) > 1) {
                    $entry['referrerDetailUrl'] = $moduleUrl . '&' . http_build_query(
                        array_merge($demand->getStateParams(), [
                            'groupByReferrer' => '1',
                            'urlFilter' => $entry['url'],
                            'page' => 1,
                        ])
                    );
                }
            }
            unset($entry);
        }

        $view = $this->moduleTemplateFactory->create($request);
        $view->setTitle(
            $this->getLanguageService()->sL('LLL:EXT:lost_found/Resources/Private/Language/locallang_be.xlf:module.title')
        );

        $this->registerDocHeaderButtons($view, $requestUri);

        $view->assignMultiple([
            'entries' => $entries,
            'demand' => $demand,
            'sites' => $sites,
            'totalUrls' => $totalUrls,
            'totalHits' => $totalHits,
            'pagination' => $this->buildPagination($demand, $totalUrls, $moduleUrl),
            'sortHeaders' => $this->buildSortHeaders($demand, $moduleUrl),
            'toggleGroupByReferrerUrl' => $this->buildToggleGroupByReferrerUrl($demand, $moduleUrl),
            'toggleShowIgnoredUrl' => $this->buildToggleShowIgnoredUrl($demand, $moduleUrl),
            'clearUrlFilterUrl' => $this->buildClearUrlFilterUrl($demand, $moduleUrl),
            'exportUrl' => $this->buildExportUrl($demand, $moduleUrl),
            'periodPresets' => $this->buildPeriodPresets($demand, $moduleUrl),
            'perPageOptions' => Demand::PER_PAGE_OPTIONS,
            'moduleUrl' => $moduleUrl,
            'requestUri' => $requestUri,
        ]);

        return $view->renderResponse('NotFoundLog/Index');
    }

    private function handlePostAction(ServerRequestInterface $request): ResponseInterface
    {
        $body = $request->getParsedBody();
        $body = is_array($body) ? $body : [];
        $action = (string)($body['action'] ?? '');

        // Filter form uses PRG: build redirect URL via UriBuilder (preserves route + token)
        if ($action === 'applyFilter') {
            $filterParams = array_filter([
                'siteIdentifier' => (string)($body['siteIdentifier'] ?? ''),
                'referrer' => (string)($body['referrer'] ?? ''),
                'dateFrom' => (string)($body['dateFrom'] ?? ''),
                'dateTo' => (string)($body['dateTo'] ?? ''),
                'period' => (string)($body['period'] ?? ''),
                'minHitCount' => (string)($body['minHitCount'] ?? ''),
                'trafficType' => (string)($body['trafficType'] ?? ''),
                'orderField' => (string)($body['orderField'] ?? Demand::DEFAULT_ORDER_FIELD),
                'orderDirection' => (string)($body['orderDirection'] ?? Demand::DEFAULT_ORDER_DIRECTION),
                'perPage' => (string)($body['perPage'] ?? ''),
                'groupByReferrer' => (string)($body['groupByReferrer'] ?? ''),
                'showIgnored' => (string)($body['showIgnored'] ?? ''),
                'urlFilter' => (string)($body['urlFilter'] ?? ''),
            ]);
            $redirectUrl = $this->uriBuilder->buildUriFromRoute(self::MODULE_IDENTIFIER, $filterParams);
            return new RedirectResponse((string)$redirectUrl);
        }

        $returnUrl = $this->sanitizeReturnUrl((string)($body['returnUrl'] ?? ''));
        $allowedSites = $this->siteAccess->getAllowedSiteIdentifiers($this->getBackendUser());
        $selection = EntrySelection::fromFormValue($body['selectedEntries'] ?? []);

        if ($action === 'ignoreSelectedUrls') {
            $this->storage->ignoreSelection($selection, $allowedSites);
        } elseif ($action === 'restoreSelectedUrls') {
            $this->storage->restoreSelection($selection, $allowedSites);
        } elseif ($action === 'deleteSelectedUrls') {
            $this->repository->deleteSelection($selection, $allowedSites);
        } elseif ($action === 'deleteAll') {
            $siteIdentifier = (string)($body['siteIdentifier'] ?? '');
            $this->repository->deleteAll($siteIdentifier !== '' ? $siteIdentifier : null, $allowedSites);
        }

        return new RedirectResponse($returnUrl ?: (string)$this->uriBuilder->buildUriFromRoute(self::MODULE_IDENTIFIER));
    }

    private function handleExportCsv(ServerRequestInterface $request): ResponseInterface
    {
        $demand = $this->createDemand($request);
        $output = $this->csvExport->render(
            $this->repository->findAllByDemandGrouped($demand),
            $demand->groupByReferrer
        );

        $filename = 'lost-found-' . date('Y-m-d') . '.csv';
        $response = new Response();
        $response->getBody()->write($output);
        return $response
            ->withHeader('Content-Type', 'text/csv; charset=UTF-8')
            ->withHeader('Content-Disposition', 'attachment; filename="' . $filename . '"')
            ->withHeader('Cache-Control', 'no-cache');
    }

    /**
     * Builds period preset links: All / 24h / 7d / 30d.
     *
     * @return list<array{value: string, labelKey: string, isActive: bool, url: string}>
     */
    private function buildPeriodPresets(Demand $demand, string $moduleUrl): array
    {
        $presets = [];
        $base = $demand->getStateParams();
        unset($base['period'], $base['dateFrom'], $base['dateTo']);

        foreach (['' => 'filter.period.all', '24h' => 'filter.period.24h', '7d' => 'filter.period.7d', '30d' => 'filter.period.30d'] as $value => $labelKey) {
            $params = $base;
            if ($value !== '') {
                $params['period'] = $value;
            }
            unset($params['page']);
            $presets[] = [
                'value' => $value,
                'labelKey' => $labelKey,
                'isActive' => $demand->period === $value,
                'url' => $moduleUrl . '&' . http_build_query($params),
            ];
        }

        return $presets;
    }

    /**
     * @return array<string, int|bool|string>
     */
    private function buildPagination(Demand $demand, int $totalUrls, string $moduleUrl): array
    {
        $numberOfPages = max(1, (int)ceil($totalUrls / $demand->perPage));
        $endRecord = min($demand->getOffset() + $demand->perPage, $totalUrls);

        $base = $demand->getStateParams();

        return [
            'current' => $demand->page,
            'numberOfPages' => $numberOfPages,
            'hasLessPages' => $demand->page > 1,
            'hasMorePages' => $demand->page < $numberOfPages,
            'startRecord' => $totalUrls > 0 ? $demand->getOffset() + 1 : 0,
            'endRecord' => $endRecord,
            'firstPageUrl' => $moduleUrl . '&' . http_build_query(array_merge($base, ['page' => 1])),
            'previousPageUrl' => $demand->page > 1
                ? $moduleUrl . '&' . http_build_query(array_merge($base, ['page' => $demand->page - 1]))
                : '',
            'nextPageUrl' => $demand->page < $numberOfPages
                ? $moduleUrl . '&' . http_build_query(array_merge($base, ['page' => $demand->page + 1]))
                : '',
            'lastPageUrl' => $moduleUrl . '&' . http_build_query(array_merge($base, ['page' => $numberOfPages])),
            'currentPageUrl' => $moduleUrl . '&' . http_build_query(array_merge($base, ['page' => $demand->page])),
        ];
    }

    /**
     * @return array<string, array{url: string, isActive: bool, isActiveAsc: bool, isActiveDesc: bool}>
     */
    private function buildSortHeaders(Demand $demand, string $moduleUrl): array
    {
        $fields = ['site_identifier', 'url', 'hit_count', 'first_seen', 'last_seen'];
        if ($demand->groupByReferrer) {
            array_splice($fields, 2, 0, ['referrer']);
        }

        $headers = [];
        foreach ($fields as $field) {
            $isActive = $demand->orderField === $field;
            $nextDirection = ($isActive && $demand->orderDirection === 'DESC') ? 'ASC' : 'DESC';

            $headers[$field] = [
                'url' => $moduleUrl . '&' . http_build_query(
                    array_merge($demand->getStateParams(), [
                        'orderField' => $field,
                        'orderDirection' => $nextDirection,
                        'page' => 1,
                    ])
                ),
                'isActive' => $isActive,
                'isActiveAsc' => $isActive && $demand->orderDirection === 'ASC',
                'isActiveDesc' => $isActive && $demand->orderDirection === 'DESC',
            ];
        }

        return $headers;
    }

    private function buildToggleGroupByReferrerUrl(Demand $demand, string $moduleUrl): string
    {
        $params = $demand->getStateParams();
        if ($demand->groupByReferrer) {
            unset($params['groupByReferrer'], $params['urlFilter']);
        } else {
            $params['groupByReferrer'] = '1';
        }
        unset($params['page']);
        return $moduleUrl . '&' . http_build_query($params);
    }

    private function buildToggleShowIgnoredUrl(Demand $demand, string $moduleUrl): string
    {
        $params = $demand->getStateParams();
        if ($demand->showIgnored) {
            unset($params['showIgnored']);
        } else {
            $params['showIgnored'] = '1';
        }
        unset($params['page']);
        return $moduleUrl . '&' . http_build_query($params);
    }

    private function buildClearUrlFilterUrl(Demand $demand, string $moduleUrl): string
    {
        $params = $demand->getStateParams();
        unset($params['urlFilter'], $params['page']);
        return $moduleUrl . '&' . http_build_query($params);
    }

    private function buildExportUrl(Demand $demand, string $moduleUrl): string
    {
        return $moduleUrl . '&' . http_build_query(
            array_merge($demand->getStateParams(), ['action' => 'exportCsv'])
        );
    }

    private function registerDocHeaderButtons(ModuleTemplate $view, string $requestUri): void
    {
        $languageService = $this->getLanguageService();
        $buttonBar = $view->getDocHeaderComponent()->getButtonBar();

        // TYPO3 v14 adds a reload button to every module on its own.
        if ((new Typo3Version())->getMajorVersion() < 14) {
            $reloadButton = $buttonBar->makeLinkButton()
                ->setHref($requestUri)
                ->setTitle($languageService->sL('LLL:EXT:core/Resources/Private/Language/locallang_core.xlf:labels.reload'))
                ->setIcon($this->iconFactory->getIcon('actions-refresh', IconSize::SMALL));
            $buttonBar->addButton($reloadButton, ButtonBar::BUTTON_POSITION_RIGHT);
        }

        $displayName = $languageService->sL('LLL:EXT:lost_found/Resources/Private/Language/locallang_be.xlf:module.title');
        $docHeader = $view->getDocHeaderComponent();
        // TYPO3 v14 builds the shortcut button itself from a context; the
        // method does not exist in v13, which PHPStan cannot see on v14.
        if (method_exists($docHeader, 'setShortcutContext')) { // @phpstan-ignore function.alreadyNarrowedType
            $docHeader->setShortcutContext(self::MODULE_IDENTIFIER, $displayName);
            return;
        }
        $shortcutButton = $buttonBar->makeShortcutButton()
            ->setRouteIdentifier(self::MODULE_IDENTIFIER)
            ->setDisplayName($displayName);
        $buttonBar->addButton($shortcutButton, ButtonBar::BUTTON_POSITION_RIGHT);
    }

    /**
     * Only redirects back into this module: a relative URL with the module's
     * path. Anything else falls back to the module's default URL.
     */
    private function sanitizeReturnUrl(string $returnUrl): string
    {
        if ($returnUrl === '') {
            return '';
        }
        $parts = parse_url($returnUrl);
        $modulePath = parse_url((string)$this->uriBuilder->buildUriFromRoute(self::MODULE_IDENTIFIER), PHP_URL_PATH);
        if ($parts === false || isset($parts['scheme']) || isset($parts['host'])
            || ($parts['path'] ?? '') !== $modulePath
        ) {
            return '';
        }
        return $returnUrl;
    }

    private function createDemand(ServerRequestInterface $request): Demand
    {
        return Demand::fromRequest($request)->withAllowedSiteIdentifiers(
            $this->siteAccess->getAllowedSiteIdentifiers($this->getBackendUser())
        );
    }

    private function getBackendUser(): ?BackendUserAuthentication
    {
        $backendUser = $GLOBALS['BE_USER'] ?? null;
        return $backendUser instanceof BackendUserAuthentication ? $backendUser : null;
    }

    private function getLanguageService(): LanguageService
    {
        return $GLOBALS['LANG'];
    }
}
