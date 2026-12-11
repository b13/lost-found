<?php

declare(strict_types=1);

/*
 * This file is part of TYPO3 CMS-based extension "lost_found" by b13.
 *
 * It is free software; you can redistribute it and/or modify it under
 * the terms of the GNU General Public License, either version 2
 * of the License, or any later version.
 */

namespace B13\LostFound\Tests\Unit\Export;

use B13\LostFound\Export\CsvExport;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class CsvExportTest extends TestCase
{
    public static function formulaValuesProvider(): \Generator
    {
        yield 'equals' => ['=HYPERLINK("https://evil.example")', '"\'=HYPERLINK(""https://evil.example"")"'];
        yield 'plus' => ['+1+1', '"\'+1+1"'];
        yield 'minus' => ['-2+3', '"\'-2+3"'];
        yield 'at' => ['@SUM(A1)', '"\'@SUM(A1)"'];
        yield 'tab' => ["\t=1", "\"'\t=1\""];
        yield 'carriage return' => ["\r=1", "\"'\r=1\""];
    }

    #[Test]
    #[DataProvider('formulaValuesProvider')]
    public function valuesStartingWithFormulaCharactersArePrefixed(string $value, string $expected): void
    {
        self::assertSame($expected, (new CsvExport())->text($value));
    }

    #[Test]
    public function regularValuesAreOnlyQuoted(): void
    {
        $subject = new CsvExport();
        self::assertSame('"https://example.com/a=b"', $subject->text('https://example.com/a=b'));
        self::assertSame('"say ""hi"""', $subject->text('say "hi"'));
        self::assertSame('""', $subject->text(''));
    }

    #[Test]
    public function allVisitorControlledColumnsAreNeutralized(): void
    {
        $csv = (new CsvExport())->render([[
            'url' => '=cmd|"/c calc"!A1',
            'site_identifier' => '+main',
            'referrer' => '@evil',
            'hit_count' => 3,
            'first_seen' => 0,
            'last_seen' => 0,
        ]], true);

        $lines = explode("\r\n", $csv);
        self::assertStringStartsWith("\xEF\xBB\xBFURL;Site;Referrer;Hits", $lines[0]);
        self::assertStringStartsWith('"\'=cmd|""/c calc""!A1";"\'+main";"\'@evil";3;', $lines[1]);
    }

    #[Test]
    public function urlListHasDistinctReferrerColumn(): void
    {
        $csv = (new CsvExport())->render([[
            'url' => 'https://example.com/missing',
            'site_identifier' => 'main',
            'hit_count' => '12',
            'referrer_count' => '4',
            'first_seen' => 0,
            'last_seen' => 0,
        ]], false);

        $lines = explode("\r\n", $csv);
        self::assertStringContainsString('URL;Site;Hits;Distinct referrers', $lines[0]);
        self::assertStringStartsWith('"https://example.com/missing";"main";12;4;', $lines[1]);
    }
}
