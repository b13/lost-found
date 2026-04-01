<?php
declare(strict_types=1);

namespace B13\LinkMonitor\Tests\Unit\Repository;

use B13\LinkMonitor\Repository\Demand;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class DemandTest extends TestCase
{
    #[Test]
    public function offsetIsCalculatedFromPage(): void
    {
        $demand = new Demand(page: 3, limit: 50);
        self::assertSame(100, $demand->getOffset());
    }

    #[Test]
    public function firstPageHasZeroOffset(): void
    {
        $demand = new Demand(page: 1, limit: 50);
        self::assertSame(0, $demand->getOffset());
    }

    #[Test]
    public function emptyDateFromReturnsZero(): void
    {
        $demand = new Demand(dateFrom: '');
        self::assertSame(0, $demand->getDateFromTimestamp());
    }

    #[Test]
    public function validDateFromIsConverted(): void
    {
        $demand = new Demand(dateFrom: '2025-01-15');
        $ts = $demand->getDateFromTimestamp();
        self::assertSame('2025-01-15', date('Y-m-d', $ts));
    }

    #[Test]
    public function validDateToIsConvertedToEndOfDay(): void
    {
        $demand = new Demand(dateTo: '2025-01-15');
        $ts = $demand->getDateToTimestamp();
        self::assertSame('2025-01-15 23:59:59', date('Y-m-d H:i:s', $ts));
    }

    #[Test]
    public function fromRequestExtractsParameters(): void
    {
        $request = new \TYPO3\CMS\Core\Http\ServerRequest('https://example.com/');
        $request = $request->withQueryParams([
            'siteIdentifier' => 'my-site',
            'dateFrom' => '2025-01-01',
            'page' => '2',
        ]);
        $demand = Demand::fromRequest($request);
        self::assertSame('my-site', $demand->siteIdentifier);
        self::assertSame('2025-01-01', $demand->dateFrom);
        self::assertSame(2, $demand->page);
    }

    #[Test]
    public function pageIsMinimumOne(): void
    {
        $request = new \TYPO3\CMS\Core\Http\ServerRequest('https://example.com/');
        $request = $request->withQueryParams(['page' => '-5']);
        $demand = Demand::fromRequest($request);
        self::assertSame(1, $demand->page);
    }
}
