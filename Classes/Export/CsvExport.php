<?php

declare(strict_types=1);

/*
 * This file is part of TYPO3 CMS-based extension "lost_found" by b13.
 *
 * It is free software; you can redistribute it and/or modify it under
 * the terms of the GNU General Public License, either version 2
 * of the License, or any later version.
 */

namespace B13\LostFound\Export;

/**
 * Renders grouped 404 entries as a semicolon-separated CSV file for Excel.
 *
 * URL, site and referrer come from visitor requests. A value that starts with
 * a character a spreadsheet treats as the start of a formula is prefixed with
 * an apostrophe, so it is shown as text and never evaluated.
 */
final class CsvExport
{
    private const BOM = "\xEF\xBB\xBF";
    private const DELIMITER = ';';
    private const LINE_END = "\r\n";
    private const FORMULA_PREFIXES = ['=', '+', '-', '@', "\t", "\r"];

    /**
     * @param iterable<array<string, mixed>> $entries
     */
    public function render(iterable $entries, bool $groupByReferrer): string
    {
        $header = $groupByReferrer
            ? ['URL', 'Site', 'Referrer', 'Hits', 'First seen', 'Last seen']
            : ['URL', 'Site', 'Hits', 'Distinct referrers', 'First seen', 'Last seen'];
        $output = self::BOM . $this->line($header);

        foreach ($entries as $entry) {
            $row = [
                $this->text((string)($entry['url'] ?? '')),
                $this->text((string)($entry['site_identifier'] ?? '')),
            ];
            if ($groupByReferrer) {
                $row[] = $this->text((string)($entry['referrer'] ?? ''));
            }
            $row[] = (string)(int)($entry['hit_count'] ?? 0);
            if (!$groupByReferrer) {
                $row[] = (string)(int)($entry['referrer_count'] ?? 0);
            }
            $row[] = date('d.m.Y H:i', (int)($entry['first_seen'] ?? 0));
            $row[] = date('d.m.Y H:i', (int)($entry['last_seen'] ?? 0));
            $output .= $this->line($row);
        }

        return $output;
    }

    /**
     * Quotes a text value and neutralizes spreadsheet formulas.
     */
    public function text(string $value): string
    {
        if ($value !== '' && in_array($value[0], self::FORMULA_PREFIXES, true)) {
            $value = "'" . $value;
        }
        return '"' . str_replace('"', '""', $value) . '"';
    }

    /**
     * @param list<string> $fields
     */
    private function line(array $fields): string
    {
        return implode(self::DELIMITER, $fields) . self::LINE_END;
    }
}
