<?php
declare(strict_types=1);

/*
 * This file is part of TYPO3 CMS-based extension "link_monitor" by b13.
 *
 * It is free software; you can redistribute it and/or modify it under
 * the terms of the GNU General Public License, either version 2
 * of the License, or any later version.
 */

namespace B13\LinkMonitor\Controller;

use B13\LinkMonitor\Repository\Demand;
use B13\LinkMonitor\Repository\NotFoundRepository;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use TYPO3\CMS\Backend\Attribute\AsController;
use TYPO3\CMS\Backend\Routing\UriBuilder;
use TYPO3\CMS\Backend\Template\Components\ButtonBar;
use TYPO3\CMS\Backend\Template\ModuleTemplate;
use TYPO3\CMS\Backend\Template\ModuleTemplateFactory;
use TYPO3\CMS\Core\Imaging\IconFactory;
use TYPO3\CMS\Core\Imaging\IconSize;
use TYPO3\CMS\Core\Localization\LanguageService;

#[AsController]
final class NotFoundLogController
{
    public function __construct(
        private readonly NotFoundRepository $repository,
        private readonly ModuleTemplateFactory $moduleTemplateFactory,
        private readonly IconFactory $iconFactory,
        private readonly UriBuilder $uriBuilder,
    ) {}

    public function handleRequest(ServerRequestInterface $request): ResponseInterface
    {
        if ($request->getMethod() === 'POST') {
            return $this->handlePostAction($request);
        }

        $view = $this->moduleTemplateFactory->create($request);
        $demand = Demand::fromRequest($request);

        $entries = $this->repository->findByDemandGrouped($demand);
        $totalUrls = $this->repository->countUrlsByDemand($demand);
        $totalHits = $this->repository->countByDemand($demand);
        $sites = $this->repository->findDistinctSiteIdentifiers();

        $view->setTitle(
            $this->getLanguageService()->sL('LLL:EXT:link_monitor/Resources/Private/Language/locallang_be.xlf:module.title')
        );

        $moduleUrl = (string)$this->uriBuilder->buildUriFromRoute('site_link_monitor');
        $requestUri = $request->getAttribute('normalizedParams')->getRequestUri();

        $this->registerDocHeaderButtons($view, $requestUri);

        $pagination = $this->buildPagination($demand, $totalUrls, $moduleUrl);
        $sortHeaders = $this->buildSortHeaders($demand, $moduleUrl);

        $view->assignMultiple([
            'entries' => $entries,
            'demand' => $demand,
            'sites' => $sites,
            'pagination' => $pagination,
            'sortHeaders' => $sortHeaders,
            'totalUrls' => $totalUrls,
            'totalHits' => $totalHits,
            'moduleUrl' => $moduleUrl,
            'requestUri' => $requestUri,
        ]);

        return $view->renderResponse('NotFoundLog/Index');
    }

    private function handlePostAction(ServerRequestInterface $request): ResponseInterface
    {
        $body = $request->getParsedBody() ?? [];
        $action = (string)($body['action'] ?? '');
        $returnUrl = (string)($body['returnUrl'] ?? '');

        if ($action === 'deleteSelectedUrls') {
            $urls = array_filter((array)($body['selectedUrls'] ?? []));
            if ($urls !== []) {
                $this->repository->deleteByUrls($urls);
            }
        } elseif ($action === 'deleteAll') {
            $siteIdentifier = (string)($body['siteIdentifier'] ?? '');
            $this->repository->deleteAll($siteIdentifier !== '' ? $siteIdentifier : null);
        }

        return new \TYPO3\CMS\Core\Http\RedirectResponse($returnUrl ?: '/typo3/module/site/link-monitor');
    }

    private function buildPagination(Demand $demand, int $totalUrls, string $moduleUrl): array
    {
        $numberOfPages = max(1, (int)ceil($totalUrls / $demand->limit));
        $endRecord = min($demand->getOffset() + $demand->limit, $totalUrls);

        $baseParams = $demand->getFilterParams() + [
            'orderField' => $demand->orderField,
            'orderDirection' => $demand->orderDirection,
        ];

        $pagination = [
            'current' => $demand->page,
            'numberOfPages' => $numberOfPages,
            'hasLessPages' => $demand->page > 1,
            'hasMorePages' => $demand->page < $numberOfPages,
            'startRecord' => $totalUrls > 0 ? $demand->getOffset() + 1 : 0,
            'endRecord' => $endRecord,
        ];
        if ($demand->page < $numberOfPages) {
            $pagination['nextPageUrl'] = $moduleUrl . '&' . http_build_query($baseParams + ['page' => $demand->page + 1]);
        }
        if ($demand->page > 1) {
            $pagination['previousPageUrl'] = $moduleUrl . '&' . http_build_query($baseParams + ['page' => $demand->page - 1]);
        }
        return $pagination;
    }

    /**
     * Builds sort header URLs for each sortable column.
     * Clicking the same column toggles ASC/DESC; clicking a new column defaults to DESC.
     */
    private function buildSortHeaders(Demand $demand, string $moduleUrl): array
    {
        $filterParams = $demand->getFilterParams();
        $headers = [];

        foreach (Demand::ALLOWED_ORDER_FIELDS as $field) {
            $isActive = $demand->orderField === $field;
            if ($isActive) {
                $nextDirection = $demand->orderDirection === 'DESC' ? 'ASC' : 'DESC';
            } else {
                $nextDirection = 'DESC'; // default when switching to a new column
            }
            $headers[$field] = [
                'url' => $moduleUrl . '&' . http_build_query($filterParams + [
                    'orderField' => $field,
                    'orderDirection' => $nextDirection,
                ]),
                'isActive' => $isActive,
                'direction' => $demand->orderDirection,
            ];
        }

        return $headers;
    }

    private function registerDocHeaderButtons(ModuleTemplate $view, string $requestUri): void
    {
        $languageService = $this->getLanguageService();
        $buttonBar = $view->getDocHeaderComponent()->getButtonBar();

        $reloadButton = $buttonBar->makeLinkButton()
            ->setHref($requestUri)
            ->setTitle($languageService->sL('LLL:EXT:core/Resources/Private/Language/locallang_core.xlf:labels.reload'))
            ->setIcon($this->iconFactory->getIcon('actions-refresh', IconSize::SMALL));
        $buttonBar->addButton($reloadButton, ButtonBar::BUTTON_POSITION_RIGHT);

        $shortcutButton = $buttonBar->makeShortcutButton()
            ->setRouteIdentifier('site_link_monitor')
            ->setDisplayName($languageService->sL('LLL:EXT:link_monitor/Resources/Private/Language/locallang_be.xlf:module.title'));
        $buttonBar->addButton($shortcutButton, ButtonBar::BUTTON_POSITION_RIGHT);
    }

    private function getLanguageService(): LanguageService
    {
        return $GLOBALS['LANG'];
    }
}
