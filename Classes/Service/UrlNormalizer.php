<?php
declare(strict_types=1);

/*
 * This file is part of TYPO3 CMS-based extension "link_monitor" by b13.
 *
 * It is free software; you can redistribute it and/or modify it under
 * the terms of the GNU General Public License, either version 2
 * of the License, or any later version.
 */

namespace B13\LinkMonitor\Service;

use B13\LinkMonitor\Configuration\ExtensionConfiguration;
use Psr\Http\Message\UriInterface;

/**
 * Normalizes URLs before storage so logically identical URLs deduplicate correctly:
 *   - strips fragment
 *   - strips configured query parameters (UTM tracking by default)
 *   - sorts remaining query parameters alphabetically
 */
final class UrlNormalizer
{
    public function __construct(
        private readonly ExtensionConfiguration $config,
    ) {}

    public function normalize(UriInterface $uri): string
    {
        $stripParams = $this->config->getStripQueryParameters();
        $normalizedQuery = $this->normalizeQuery($uri->getQuery(), $stripParams);

        return (string)$uri
            ->withQuery($normalizedQuery)
            ->withFragment('');
    }

    /**
     * @param list<string> $stripParams
     */
    private function normalizeQuery(string $query, array $stripParams): string
    {
        if ($query === '') {
            return '';
        }

        parse_str($query, $params);
        if ($params === []) {
            return '';
        }

        $stripLookup = array_flip($stripParams);
        $filtered = array_diff_key($params, $stripLookup);
        if ($filtered === []) {
            return '';
        }

        ksort($filtered);
        return http_build_query($filtered);
    }
}
