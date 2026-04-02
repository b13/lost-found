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
        // Handle bulk-delete POST action before rendering
        if ($request->getMethod() === 'POST') {
            return $this->handlePostAction($request);
        }

        $view = $this->moduleTemplateFactory->create($request);
        $demand = Demand::fromRequest($request);

        $entries = $this->repository->findByDemand($demand);
        $total = $this->repository->countByDemand($demand);
        $sites = $this->repository->findDistinctSiteIdentifiers();

        $view->setTitle(
            $this->getLanguageService()->sL('LLL:EXT:link_monitor/Resources/Private/Language/locallang_be.xlf:module.title')
        );

        $moduleUrl = (string)$this->uriBuilder->buildUriFromRoute('site_link_monitor');
        $requestUri = $request->getAttribute('normalizedParams')->getRequestUri();

        $this->registerDocHeaderButtons($view, $requestUri);

        $pagination = $this->buildPagination($demand, $total, $moduleUrl);

        $view->assignMultiple([
            'entries' => $entries,
            'demand' => $demand,
            'sites' => $sites,
            'pagination' => $pagination,
            'total' => $total,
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

        if ($action === 'deleteSelected') {
            $uids = array_map('intval', (array)($body['selected'] ?? []));
            if ($uids !== []) {
                $this->repository->deleteByUids($uids);
            }
        } elseif ($action === 'deleteAll') {
            $siteIdentifier = (string)($body['siteIdentifier'] ?? '');
            $this->repository->deleteAll($siteIdentifier !== '' ? $siteIdentifier : null);
        }

        return new \TYPO3\CMS\Core\Http\RedirectResponse($returnUrl ?: '/typo3/module/site/link-monitor');
    }

    private function buildPagination(Demand $demand, int $total, string $moduleUrl): array
    {
        $numberOfPages = (int)ceil($total / $demand->limit);
        $endRecord = min($demand->getOffset() + $demand->limit, $total);

        $filterParams = array_filter([
            'siteIdentifier' => $demand->siteIdentifier,
            'dateFrom' => $demand->dateFrom,
            'dateTo' => $demand->dateTo,
        ]);

        $pagination = [
            'current' => $demand->page,
            'numberOfPages' => $numberOfPages,
            'hasLessPages' => $demand->page > 1,
            'hasMorePages' => $demand->page < $numberOfPages,
            'startRecord' => $total > 0 ? $demand->getOffset() + 1 : 0,
            'endRecord' => $endRecord,
        ];
        if ($demand->page < $numberOfPages) {
            $pagination['nextPageUrl'] = $moduleUrl . '&' . http_build_query($filterParams + ['page' => $demand->page + 1]);
        }
        if ($demand->page > 1) {
            $pagination['previousPageUrl'] = $moduleUrl . '&' . http_build_query($filterParams + ['page' => $demand->page - 1]);
        }
        return $pagination;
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
