<?php

declare(strict_types=1);

/*
 * This file is part of TYPO3 CMS-based extension "lost_found" by b13.
 *
 * It is free software; you can redistribute it and/or modify it under
 * the terms of the GNU General Public License, either version 2
 * of the License, or any later version.
 */

namespace B13\LostFound\Tests\Functional\Middleware;

use B13\LostFound\Storage\DatabaseStorage;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Core\Cache\CacheManager;
use TYPO3\CMS\Core\Http\MiddlewareStackResolver;
use TYPO3\TestingFramework\Core\Functional\Framework\Frontend\InternalRequest;
use TYPO3\TestingFramework\Core\Functional\Framework\Frontend\InternalRequestContext;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

/**
 * Sends real frontend requests through the middleware stack of the installed
 * TYPO3 version and checks what ends up in the database.
 */
final class CaptureNotFoundMiddlewareTest extends FunctionalTestCase
{
    protected array $testExtensionsToLoad = ['typo3conf/ext/lost_found'];

    protected function setUp(): void
    {
        parent::setUp();
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/pages.csv');
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/be_users.csv');
        $this->writeSiteConfiguration();
        $this->setUpFrontendRootPage(1, ['EXT:lost_found/Tests/Functional/Fixtures/setup.typoscript']);
    }

    private function writeSiteConfiguration(): void
    {
        $path = $this->instancePath . '/typo3conf/sites/main';
        if (!is_dir($path)) {
            mkdir($path, 0777, true);
        }
        file_put_contents($path . '/config.yaml', implode("\n", [
            'rootPageId: 1',
            "base: 'https://example.com/'",
            'languages:',
            '  - languageId: 0',
            '    title: English',
            '    locale: en_US.UTF-8',
            "    base: '/'",
            '',
        ]));
        $this->get(CacheManager::class)->getCache('core')->flush();
        $this->get(CacheManager::class)->getCache('runtime')->flush();
    }

    private function request(string $url, ?InternalRequestContext $context = null, array $headers = []): int
    {
        $request = new InternalRequest($url);
        foreach ($headers as $name => $value) {
            $request = $request->withAddedHeader($name, $value);
        }
        return $this->executeFrontendSubRequest($request, $context)->getStatusCode();
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function rows(): array
    {
        return $this->getConnectionPool()->getConnectionForTable(DatabaseStorage::TABLE_NAME)
            ->select(['*'], DatabaseStorage::TABLE_NAME, [], [], ['uid' => 'ASC'])
            ->fetchAllAssociative();
    }

    #[Test]
    public function middlewareRunsAfterSiteAndBackendUserAndBeforePageResolver(): void
    {
        // The resolver lists the stack innermost first (an array in TYPO3 v13,
        // an ArrayObject in v14); reverse it into the order in which a request
        // passes through the middlewares.
        $stack = array_reverse(array_keys(iterator_to_array($this->get(MiddlewareStackResolver::class)->resolve('frontend'))));
        $position = array_search('b13/lost-found/capture-not-found', $stack, true);

        self::assertNotFalse($position);
        self::assertGreaterThan(array_search('typo3/cms-frontend/site', $stack, true), $position);
        self::assertGreaterThan(array_search('typo3/cms-frontend/backend-user-authentication', $stack, true), $position);
        self::assertLessThan(array_search('typo3/cms-frontend/page-resolver', $stack, true), $position);
    }

    #[Test]
    public function aMissingPageIsRecordedWithItsSite(): void
    {
        self::assertSame(404, $this->request('https://example.com/does-not-exist', headers: [
            'User-Agent' => 'Mozilla/5.0 Firefox/130',
            'Referer' => 'https://search.example.org/results?q=secret',
        ]));

        $rows = $this->rows();
        self::assertCount(1, $rows);
        self::assertSame('https://example.com/does-not-exist', $rows[0]['url']);
        self::assertSame('main', $rows[0]['site_identifier']);
        self::assertSame('https://search.example.org/results', $rows[0]['referrer']);
        self::assertSame(0, (int)$rows[0]['is_bot']);
        self::assertSame(1, (int)$rows[0]['hits']);
    }

    #[Test]
    public function repeatedHitsAreCountedInOneRow(): void
    {
        for ($i = 0; $i < 3; $i++) {
            $this->request('https://example.com/does-not-exist', headers: ['User-Agent' => 'Mozilla/5.0']);
        }

        $rows = $this->rows();
        self::assertCount(1, $rows);
        self::assertSame(3, (int)$rows[0]['hits']);
    }

    #[Test]
    public function anExistingPageIsNotRecorded(): void
    {
        self::assertSame(200, $this->request('https://example.com/existing'));

        self::assertSame([], $this->rows());
    }

    #[Test]
    public function aLoggedInBackendUserIsNotRecorded(): void
    {
        $context = (new InternalRequestContext())->withBackendUserId(1);

        self::assertSame(404, $this->request('https://example.com/does-not-exist', $context));

        self::assertSame([], $this->rows());
    }

    #[Test]
    public function aBackendUserCookieWithoutSessionIsRecorded(): void
    {
        $this->request('https://example.com/does-not-exist', headers: ['Cookie' => 'be_typo_user=invalid']);

        self::assertCount(1, $this->rows());
    }
}
