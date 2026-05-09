<?php
declare(strict_types=1);

/*
 * This file is part of TYPO3 CMS-based extension "link_monitor" by b13.
 *
 * It is free software; you can redistribute it and/or modify it under
 * the terms of the GNU General Public License, either version 2
 * of the License, or any later version.
 */

namespace B13\LinkMonitor\BotDetector;

use B13\LinkMonitor\Configuration\ExtensionConfiguration;

/**
 * Substring-based bot detection over a configurable user-agent pattern list.
 * Empty user-agents are treated as bots — legitimate browsers always send one.
 */
final class BotDetector
{
    public function __construct(
        private readonly ExtensionConfiguration $config,
    ) {}

    public function isBot(string $userAgent): bool
    {
        if ($userAgent === '') {
            return true;
        }
        $uaLower = strtolower($userAgent);
        foreach ($this->config->getBotPatterns() as $pattern) {
            if ($pattern !== '' && str_contains($uaLower, strtolower($pattern))) {
                return true;
            }
        }
        return false;
    }
}
