<?php

declare(strict_types=1);

/*
 * This file is part of TYPO3 CMS-based extension "lost_found" by b13.
 *
 * It is free software; you can redistribute it and/or modify it under
 * the terms of the GNU General Public License, either version 2
 * of the License, or any later version.
 */

namespace B13\LostFound\Repository;

use Doctrine\DBAL\ArrayParameterType;
use TYPO3\CMS\Core\Database\Query\QueryBuilder;

/**
 * The rows an editor selected in the module: URLs per site.
 *
 * A row of the module is one URL on one site, so ignore, restore and delete
 * act on exactly that pair and never on the same URL of another site.
 *
 * The form sends the selection as selectedEntries[s:<site>][] = <url>. The
 * "s:" prefix keeps the key a string, also for entries without a site.
 */
final class EntrySelection
{
    private const KEY_PREFIX = 's:';

    /**
     * @param array<string, list<string>> $urlsBySite
     */
    private function __construct(
        private readonly array $urlsBySite,
    ) {}

    /**
     * @param array<string, list<string>> $urlsBySite site identifier => URLs
     */
    public static function fromArray(array $urlsBySite): self
    {
        $selection = [];
        foreach ($urlsBySite as $site => $urls) {
            $urls = array_values(array_unique(array_filter(
                array_map('strval', $urls),
                static fn(string $url): bool => $url !== ''
            )));
            if ($urls !== []) {
                $selection[(string)$site] = $urls;
            }
        }
        return new self($selection);
    }

    public static function fromFormValue(mixed $value): self
    {
        $urlsBySite = [];
        foreach (is_array($value) ? $value : [] as $key => $urls) {
            $key = (string)$key;
            if (!str_starts_with($key, self::KEY_PREFIX) || !is_array($urls)) {
                continue;
            }
            $urlsBySite[substr($key, strlen(self::KEY_PREFIX))] = array_values(array_filter($urls, 'is_string'));
        }
        return self::fromArray($urlsBySite);
    }

    /**
     * Drops the sites the user may not access. null means no restriction.
     *
     * @param list<string>|null $allowedSiteIdentifiers
     */
    public function restrictedTo(?array $allowedSiteIdentifiers): self
    {
        if ($allowedSiteIdentifiers === null) {
            return $this;
        }
        return new self(array_intersect_key($this->urlsBySite, array_flip($allowedSiteIdentifiers)));
    }

    public function isEmpty(): bool
    {
        return $this->urlsBySite === [];
    }

    /**
     * @return array<string, list<string>>
     */
    public function toArray(): array
    {
        return $this->urlsBySite;
    }

    /**
     * Limits a query to the selected URL and site pairs. Call only when the
     * selection is not empty.
     */
    public function applyTo(QueryBuilder $qb): void
    {
        $constraints = [];
        foreach ($this->urlsBySite as $site => $urls) {
            $constraints[] = $qb->expr()->and(
                $qb->expr()->eq('site_identifier', $qb->createNamedParameter((string)$site)),
                $qb->expr()->in('url', $qb->createNamedParameter($urls, ArrayParameterType::STRING))
            );
        }
        $qb->andWhere($qb->expr()->or(...$constraints));
    }
}
