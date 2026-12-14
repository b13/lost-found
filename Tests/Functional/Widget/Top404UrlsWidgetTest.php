<?php

declare(strict_types=1);

/*
 * This file is part of TYPO3 CMS-based extension "lost_found" by b13.
 *
 * It is free software; you can redistribute it and/or modify it under
 * the terms of the GNU General Public License, either version 2
 * of the License, or any later version.
 */

namespace B13\LostFound\Tests\Functional\Widget;

use B13\LostFound\Configuration\ExtensionConfiguration;
use B13\LostFound\Repository\NotFoundRepository;
use B13\LostFound\Security\SiteAccess;
use B13\LostFound\Widget\Top404UrlsWidget;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Backend\Routing\UriBuilder;
use TYPO3\CMS\Backend\View\BackendViewFactory;
use TYPO3\CMS\Core\Core\SystemEnvironmentBuilder;
use TYPO3\CMS\Core\Http\NormalizedParams;
use TYPO3\CMS\Core\Http\ServerRequest;
use TYPO3\CMS\Core\Localization\LanguageServiceFactory;
use TYPO3\CMS\Dashboard\Widgets\WidgetConfigurationInterface;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

/**
 * Renders the widget the way the dashboard does and checks its content.
 */
#[Group('dashboard')]
final class Top404UrlsWidgetTest extends FunctionalTestCase
{
    protected array $coreExtensionsToLoad = ['dashboard'];
    protected array $testExtensionsToLoad = ['typo3conf/ext/lost_found'];

    protected function setUp(): void
    {
        parent::setUp();
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/be_users.csv');
        $backendUser = $this->setUpBackendUser(1);
        $GLOBALS['LANG'] = $this->get(LanguageServiceFactory::class)->createFromUserPreferences($backendUser);
        $connection = $this->getConnectionPool()->getConnectionForTable(NotFoundRepository::TABLE_NAME);
        $connection->insert(NotFoundRepository::TABLE_NAME, [
            'url' => 'https://example.com/often-missing', 'site_identifier' => 'main', 'tstamp' => time(), 'hits' => 9,
        ]);
        $connection->insert(NotFoundRepository::TABLE_NAME, [
            'url' => 'https://example.com/rarely-missing', 'site_identifier' => 'main', 'tstamp' => time(), 'hits' => 2,
        ]);
    }

    private function render(): string
    {
        $request = (new ServerRequest('https://example.com/typo3/module/dashboard'))
            ->withAttribute('applicationType', SystemEnvironmentBuilder::REQUESTTYPE_BE);
        $request = $request->withAttribute('normalizedParams', NormalizedParams::createFromRequest($request));
        $GLOBALS['TYPO3_REQUEST'] = $request;

        $widget = new Top404UrlsWidget(
            $this->createMock(WidgetConfigurationInterface::class),
            $this->get(NotFoundRepository::class),
            $this->get(ExtensionConfiguration::class),
            $this->get(BackendViewFactory::class),
            $this->get(UriBuilder::class),
            $this->get(SiteAccess::class),
            ['limit' => 10],
        );
        $widget->setRequest($request);
        return $widget->renderWidgetContent();
    }

    #[Test]
    public function widgetIsRegisteredWithTheDashboard(): void
    {
        $widgets = $this->get(\TYPO3\CMS\Dashboard\WidgetRegistry::class)->getAllWidgets();

        self::assertArrayHasKey('lostfound_top404', $widgets);
        self::assertSame(Top404UrlsWidget::class, $widgets['lostfound_top404']->getServiceName());
    }

    #[Test]
    public function widgetListsUrlsAboveTheThreshold(): void
    {
        $html = $this->render();

        self::assertStringContainsString('https://example.com/often-missing', $html);
        self::assertStringNotContainsString('https://example.com/rarely-missing', $html);
        self::assertStringContainsString('9', $html);
    }
}
