<?php
declare(strict_types=1);

/*
 * This file is part of TYPO3 CMS-based extension "link_monitor" by b13.
 *
 * It is free software; you can redistribute it and/or modify it under
 * the terms of the GNU General Public License, either version 2
 * of the License, or any later version.
 */

namespace B13\LinkMonitor\Repository;

use Psr\Http\Message\ServerRequestInterface;

final class Demand
{
    public const DEFAULT_LIMIT = 50;

    public function __construct(
        public readonly string $siteIdentifier = '',
        public readonly string $dateFrom = '',
        public readonly string $dateTo = '',
        public readonly int $page = 1,
        public readonly int $limit = self::DEFAULT_LIMIT,
    ) {}

    public static function fromRequest(ServerRequestInterface $request): self
    {
        $params = $request->getQueryParams();
        $page = max(1, (int)($params['page'] ?? 1));
        return new self(
            siteIdentifier: (string)($params['siteIdentifier'] ?? ''),
            dateFrom: (string)($params['dateFrom'] ?? ''),
            dateTo: (string)($params['dateTo'] ?? ''),
            page: $page,
            limit: self::DEFAULT_LIMIT,
        );
    }

    public function getOffset(): int
    {
        return ($this->page - 1) * $this->limit;
    }

    public function getDateFromTimestamp(): int
    {
        if ($this->dateFrom === '') {
            return 0;
        }
        $dt = \DateTimeImmutable::createFromFormat('Y-m-d', $this->dateFrom);
        return $dt !== false ? $dt->setTime(0, 0)->getTimestamp() : 0;
    }

    public function getDateToTimestamp(): int
    {
        if ($this->dateTo === '') {
            return 0;
        }
        $dt = \DateTimeImmutable::createFromFormat('Y-m-d', $this->dateTo);
        return $dt !== false ? $dt->setTime(23, 59, 59)->getTimestamp() : 0;
    }
}
