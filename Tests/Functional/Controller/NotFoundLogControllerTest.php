<?php

declare(strict_types=1);

/*
 * This file is part of TYPO3 CMS-based extension "lost_found" by b13.
 *
 * It is free software; you can redistribute it and/or modify it under
 * the terms of the GNU General Public License, either version 2
 * of the License, or any later version.
 */

namespace B13\LostFound\Tests\Functional\Controller;

use B13\LostFound\Controller\NotFoundLogController;
use B13\LostFound\Storage\DatabaseStorage;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Backend\Module\ModuleProvider;
use TYPO3\CMS\Backend\Routing\Router;
use TYPO3\CMS\Core\Cache\CacheManager;
use TYPO3\CMS\Core\Core\SystemEnvironmentBuilder;
use TYPO3\CMS\Core\Http\NormalizedParams;
use TYPO3\CMS\Core\Http\ServerRequest;
use TYPO3\CMS\Core\Localization\LanguageServiceFactory;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

/**
 * Write actions and the CSV export require module access and only touch
 * entries of sites the backend user has access to.
 */
final class NotFoundLogControllerTest extends FunctionalTestCase
{
    protected array $testExtensionsToLoad = ['typo3conf/ext/lost_found'];

    protected function setUp(): void
    {
        parent::setUp();
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/pages.csv');
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/be_users.csv');
        $this->writeSite('main', 1, 'https://example.com/');
        $this->writeSite('other', 10, 'https://other.example/');
        $this->get(CacheManager::class)->getCache('core')->flush();
        $this->get(CacheManager::class)->getCache('runtime')->flush();

        foreach (['main' => 'https://example.com/missing', 'other' => 'https://other.example/missing', '' => 'https://unknown.example/missing'] as $site => $url) {
            $this->getConnectionPool()->getConnectionForTable(DatabaseStorage::TABLE_NAME)->insert(
                DatabaseStorage::TABLE_NAME,
                ['url' => $url, 'site_identifier' => $site, 'tstamp' => time(), 'hits' => 1]
            );
        }
    }

    private function writeSite(string $identifier, int $rootPageId, string $base): void
    {
        $path = $this->instancePath . '/typo3conf/sites/' . $identifier;
        if (!is_dir($path)) {
            mkdir($path, 0777, true);
        }
        file_put_contents($path . '/config.yaml', implode("\n", [
            'rootPageId: ' . $rootPageId,
            "base: '" . $base . "'",
            'languages:',
            '  - languageId: 0',
            '    title: English',
            '    locale: en_US.UTF-8',
            "    base: '/'",
            '',
        ]));
    }

    /**
     * A GET request that carries the route and module, as the backend
     * dispatcher adds them, so the module view can be rendered.
     */
    private function moduleRequest(array $queryParams = []): ServerRequest
    {
        $GLOBALS['LANG'] = $this->get(LanguageServiceFactory::class)->createFromUserPreferences($GLOBALS['BE_USER']);
        return $this->request('GET', $queryParams)
            ->withAttribute('route', $this->get(Router::class)->getRoute('lost_found_log'))
            ->withAttribute('module', $this->get(ModuleProvider::class)->getModule('lost_found_log'));
    }

    private function request(string $method, array $queryParams = [], array $body = []): ServerRequest
    {
        $request = (new ServerRequest('https://example.com/typo3/module/link-management/lost-found', $method))
            ->withQueryParams($queryParams)
            ->withAttribute('applicationType', SystemEnvironmentBuilder::REQUESTTYPE_BE);
        $request = $request->withAttribute('normalizedParams', NormalizedParams::createFromRequest($request));
        if ($body !== []) {
            $request = $request->withParsedBody($body);
        }
        return $request;
    }

    /**
     * @return list<string>
     */
    private function remainingSites(): array
    {
        $sites = $this->getConnectionPool()->getConnectionForTable(DatabaseStorage::TABLE_NAME)
            ->select(['site_identifier'], DatabaseStorage::TABLE_NAME)
            ->fetchFirstColumn();
        sort($sites);
        return $sites;
    }

    /**
     * @return array<string, int>
     */
    private function statusBySite(): array
    {
        $rows = $this->getConnectionPool()->getConnectionForTable(DatabaseStorage::TABLE_NAME)
            ->select(['site_identifier', 'status'], DatabaseStorage::TABLE_NAME)
            ->fetchAllAssociative();
        $status = array_map('intval', array_column($rows, 'status', 'site_identifier'));
        ksort($status);
        return $status;
    }

    #[Test]
    public function aUserWithoutModuleAccessIsRejected(): void
    {
        $this->setUpBackendUser(3);

        $response = $this->get(NotFoundLogController::class)->handleRequest(
            $this->request('POST', body: ['action' => 'deleteAll'])
        );

        self::assertSame(403, $response->getStatusCode());
        self::assertCount(3, $this->remainingSites());
    }

    #[Test]
    public function aUserWithoutModuleAccessCannotExport(): void
    {
        $this->setUpBackendUser(3);

        $response = $this->get(NotFoundLogController::class)->handleRequest(
            $this->request('GET', ['action' => 'exportCsv'])
        );

        self::assertSame(403, $response->getStatusCode());
    }

    #[Test]
    public function anEditorDeletesOnlyEntriesOfAccessibleSites(): void
    {
        $this->setUpBackendUser(2);

        $response = $this->get(NotFoundLogController::class)->handleRequest(
            $this->request('POST', body: ['action' => 'deleteAll'])
        );

        self::assertSame(302, $response->getStatusCode());
        self::assertSame(['', 'other'], $this->remainingSites());
    }

    #[Test]
    public function anEditorCannotDeleteASiteWithoutAccess(): void
    {
        $this->setUpBackendUser(2);

        $this->get(NotFoundLogController::class)->handleRequest(
            $this->request('POST', body: ['action' => 'deleteAll', 'siteIdentifier' => 'other'])
        );

        self::assertCount(3, $this->remainingSites());
    }

    #[Test]
    public function anEditorIgnoresOnlyEntriesOfAccessibleSites(): void
    {
        $this->setUpBackendUser(2);

        $this->get(NotFoundLogController::class)->handleRequest(
            $this->request('POST', body: [
                'action' => 'ignoreSelectedUrls',
                'selectedEntries' => [
                    's:main' => ['https://example.com/missing'],
                    's:other' => ['https://other.example/missing'],
                ],
            ])
        );

        self::assertSame(['' => 0, 'main' => 1, 'other' => 0], $this->statusBySite());
    }

    #[Test]
    public function ignoreAndDeleteActOnTheSelectedSiteOnly(): void
    {
        $this->setUpBackendUser(1);
        $connection = $this->getConnectionPool()->getConnectionForTable(DatabaseStorage::TABLE_NAME);
        $connection->insert(
            DatabaseStorage::TABLE_NAME,
            ['url' => 'https://example.com/missing', 'site_identifier' => 'other', 'tstamp' => time(), 'hits' => 1]
        );
        $controller = $this->get(NotFoundLogController::class);

        $controller->handleRequest($this->request('POST', body: [
            'action' => 'ignoreSelectedUrls',
            'selectedEntries' => ['s:main' => ['https://example.com/missing']],
        ]));
        $status = $connection->select(['site_identifier', 'status'], DatabaseStorage::TABLE_NAME, ['url' => 'https://example.com/missing'])
            ->fetchAllKeyValue();
        self::assertSame(1, (int)$status['main']);
        self::assertSame(0, (int)$status['other']);

        $controller->handleRequest($this->request('POST', body: [
            'action' => 'deleteSelectedUrls',
            'selectedEntries' => ['s:' => ['https://unknown.example/missing'], 's:other' => ['https://example.com/missing']],
        ]));
        self::assertSame(
            [['main', 'https://example.com/missing'], ['other', 'https://other.example/missing']],
            array_map(
                static fn(array $row): array => [$row['site_identifier'], $row['url']],
                $connection->select(['site_identifier', 'url'], DatabaseStorage::TABLE_NAME, [], [], ['site_identifier' => 'ASC', 'url' => 'ASC'])->fetchAllAssociative()
            )
        );
    }

    #[Test]
    public function anEditorExportsOnlyEntriesOfAccessibleSites(): void
    {
        $this->setUpBackendUser(2);

        $csv = (string)$this->get(NotFoundLogController::class)->handleRequest(
            $this->request('GET', ['action' => 'exportCsv'])
        )->getBody();

        self::assertStringContainsString('https://example.com/missing', $csv);
        self::assertStringNotContainsString('https://other.example/missing', $csv);
        self::assertStringNotContainsString('https://unknown.example/missing', $csv);
    }

    #[Test]
    public function deleteAllIsOfferedInTheListButNotForASingleUrl(): void
    {
        $this->setUpBackendUser(1);
        $controller = $this->get(NotFoundLogController::class);

        $list = (string)$controller->handleRequest($this->moduleRequest())->getBody();
        self::assertStringContainsString('value="deleteAll"', $list);
        self::assertStringContainsString('name="selectedEntries[s:main][]" value="https://example.com/missing"', $list);

        $singleUrl = (string)$controller->handleRequest(
            $this->moduleRequest(['urlFilter' => 'https://example.com/missing', 'groupByReferrer' => '1'])
        )->getBody();
        self::assertStringContainsString('https://example.com/missing', $singleUrl);
        self::assertStringNotContainsString('value="deleteAll"', $singleUrl);
    }

    #[Test]
    public function anAdminDeletesEverything(): void
    {
        $this->setUpBackendUser(1);

        $this->get(NotFoundLogController::class)->handleRequest(
            $this->request('POST', body: ['action' => 'deleteAll'])
        );

        self::assertSame([], $this->remainingSites());
    }

    #[Test]
    public function anExternalReturnUrlIsNotFollowed(): void
    {
        $this->setUpBackendUser(1);

        $response = $this->get(NotFoundLogController::class)->handleRequest(
            $this->request('POST', body: ['action' => 'ignoreSelectedUrls', 'returnUrl' => 'https://evil.example/'])
        );

        self::assertStringNotContainsString('evil.example', $response->getHeaderLine('Location'));
    }

    #[Test]
    public function aReturnUrlIntoTheModuleIsFollowed(): void
    {
        $this->setUpBackendUser(1);
        $returnUrl = '/typo3/module/link-management/lost-found?token=abc&page=2';

        $response = $this->get(NotFoundLogController::class)->handleRequest(
            $this->request('POST', body: ['action' => 'ignoreSelectedUrls', 'returnUrl' => $returnUrl])
        );

        self::assertSame($returnUrl, $response->getHeaderLine('Location'));
    }
}
