<?php

declare(strict_types=1);

/*
 * This file is part of TYPO3 CMS-based extension "lost_found" by b13.
 *
 * It is free software; you can redistribute it and/or modify it under
 * the terms of the GNU General Public License, either version 2
 * of the License, or any later version.
 */

namespace B13\LostFound\Tests\Unit\Repository;

use B13\LostFound\Repository\Demand;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use TYPO3\CMS\Core\Http\ServerRequest;

final class DemandTest extends TestCase
{
    #[Test]
    public function offsetIsCalculatedFromPage(): void
    {
        $demand = new Demand(page: 3, perPage: 50);
        self::assertSame(100, $demand->getOffset());
    }

    #[Test]
    public function firstPageHasZeroOffset(): void
    {
        $demand = new Demand(page: 1, perPage: 50);
        self::assertSame(0, $demand->getOffset());
    }

    #[Test]
    public function emptyDateFromReturnsZero(): void
    {
        $demand = new Demand(dateFrom: '');
        self::assertSame(0, $demand->getDateFromTimestamp());
    }

    #[Test]
    public function emptyDateToReturnsZero(): void
    {
        $demand = new Demand(dateTo: '');
        self::assertSame(0, $demand->getDateToTimestamp());
    }

    #[Test]
    public function validDateFromIsConvertedToStartOfDay(): void
    {
        $demand = new Demand(dateFrom: '2025-01-15');
        self::assertSame('2025-01-15', date('Y-m-d', $demand->getDateFromTimestamp()));
        self::assertSame('00:00:00', date('H:i:s', $demand->getDateFromTimestamp()));
    }

    #[Test]
    public function validDateToIsConvertedToEndOfDay(): void
    {
        $demand = new Demand(dateTo: '2025-01-15');
        self::assertSame('2025-01-15 23:59:59', date('Y-m-d H:i:s', $demand->getDateToTimestamp()));
    }

    #[Test]
    public function fromRequestWithNoParamsUsesDefaults(): void
    {
        $request = new ServerRequest('https://example.com/');
        $demand = Demand::fromRequest($request);

        self::assertSame('', $demand->siteIdentifier);
        self::assertSame('', $demand->dateFrom);
        self::assertSame('', $demand->dateTo);
        self::assertSame('', $demand->referrer);
        self::assertSame('', $demand->urlFilter);
        self::assertSame(1, $demand->page);
        self::assertSame(Demand::DEFAULT_LIMIT, $demand->perPage);
        self::assertSame(Demand::DEFAULT_ORDER_FIELD, $demand->orderField);
        self::assertSame(Demand::DEFAULT_ORDER_DIRECTION, $demand->orderDirection);
    }

    #[Test]
    public function fromRequestExtractsParameters(): void
    {
        $request = (new ServerRequest('https://example.com/'))
            ->withQueryParams([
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
        $request = (new ServerRequest('https://example.com/'))
            ->withQueryParams(['page' => '-5']);

        self::assertSame(1, Demand::fromRequest($request)->page);
    }

    #[Test]
    public function invalidOrderFieldFallsBackToDefault(): void
    {
        $request = (new ServerRequest('https://example.com/'))
            ->withQueryParams(['orderField' => 'injected_field; DROP TABLE']);

        self::assertSame(Demand::DEFAULT_ORDER_FIELD, Demand::fromRequest($request)->orderField);
    }

    #[Test]
    public function invalidOrderDirectionFallsBackToDefault(): void
    {
        $request = (new ServerRequest('https://example.com/'))
            ->withQueryParams(['orderDirection' => 'SIDEWAYS']);

        self::assertSame(Demand::DEFAULT_ORDER_DIRECTION, Demand::fromRequest($request)->orderDirection);
    }

    #[Test]
    public function invalidPerPageFallsBackToDefault(): void
    {
        $request = (new ServerRequest('https://example.com/'))
            ->withQueryParams(['perPage' => '999']);

        self::assertSame(Demand::DEFAULT_LIMIT, Demand::fromRequest($request)->perPage);
    }

    #[Test]
    public function hasActiveFilterReturnsFalseForEmptyDemand(): void
    {
        self::assertFalse((new Demand())->hasActiveFilter());
    }

    public static function activeFilterProvider(): array
    {
        return [
            'siteIdentifier' => [new Demand(siteIdentifier: 'main')],
            'dateFrom'       => [new Demand(dateFrom: '2025-01-01')],
            'dateTo'         => [new Demand(dateTo: '2025-12-31')],
            'period'         => [new Demand(period: '7d')],
            'referrer'       => [new Demand(referrer: 'example.com')],
            'urlFilter'      => [new Demand(urlFilter: 'https://example.com/missing')],
            'minHitCount'    => [new Demand(minHitCount: 5)],
            'trafficType'    => [new Demand(trafficType: Demand::TRAFFIC_TYPE_HUMAN)],
        ];
    }

    #[Test]
    public function negativeMinHitCountIsClampedToZero(): void
    {
        $request = (new ServerRequest('https://example.com/'))
            ->withQueryParams(['minHitCount' => '-7']);

        self::assertSame(0, Demand::fromRequest($request)->minHitCount);
    }

    #[Test]
    public function invalidTrafficTypeFallsBackToAll(): void
    {
        $request = (new ServerRequest('https://example.com/'))
            ->withQueryParams(['trafficType' => 'aliens']);

        self::assertSame(Demand::TRAFFIC_TYPE_ALL, Demand::fromRequest($request)->trafficType);
    }

    #[Test]
    public function getStateParamsIncludesMinHitCountAndTrafficTypeWhenSet(): void
    {
        $demand = new Demand(minHitCount: 5, trafficType: Demand::TRAFFIC_TYPE_HUMAN);
        $params = $demand->getStateParams();

        self::assertSame('5', $params['minHitCount']);
        self::assertSame(Demand::TRAFFIC_TYPE_HUMAN, $params['trafficType']);
    }

    #[Test]
    #[DataProvider('activeFilterProvider')]
    public function hasActiveFilterReturnsTrueWhenAnyFilterIsSet(Demand $demand): void
    {
        self::assertTrue($demand->hasActiveFilter());
    }

    #[Test]
    public function periodPresetReturnsNonZeroFromTimestamp(): void
    {
        foreach (['24h', '7d', '30d'] as $period) {
            $demand = new Demand(period: $period);
            self::assertGreaterThan(0, $demand->getDateFromTimestamp(), "Period $period should yield non-zero timestamp");
            self::assertSame(0, $demand->getDateToTimestamp(), "Period $period should have no upper bound");
        }
    }

    #[Test]
    public function invalidPeriodFallsBackToEmpty(): void
    {
        $request = (new ServerRequest('https://example.com/'))
            ->withQueryParams(['period' => 'invalid']);

        self::assertSame('', Demand::fromRequest($request)->period);
    }

    #[Test]
    public function getStateParamsOmitsDefaultValues(): void
    {
        $demand = new Demand(
            orderField: Demand::DEFAULT_ORDER_FIELD,
            orderDirection: Demand::DEFAULT_ORDER_DIRECTION,
        );
        $params = $demand->getStateParams();

        self::assertArrayNotHasKey('siteIdentifier', $params);
        self::assertArrayNotHasKey('perPage', $params);
        self::assertArrayNotHasKey('groupByReferrer', $params);
        self::assertArrayHasKey('orderField', $params);
        self::assertArrayHasKey('orderDirection', $params);
    }

    #[Test]
    public function siteFilterValueMapsToTheStoredSiteIdentifier(): void
    {
        self::assertNull(Demand::siteConditionOf(''));
        self::assertSame('', Demand::siteConditionOf(Demand::WITHOUT_SITE));
        self::assertSame('main', Demand::siteConditionOf('main'));
    }
}
