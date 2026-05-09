<?php
declare(strict_types=1);

use B13\LinkMonitor\Controller\NotFoundLogController;

return [
    // Top-level module group: registers in v13 (where it doesn't exist).
    // In v14 the redirects core extension may register the same group; TYPO3 merges
    // duplicate group definitions, so this is harmless.
    'link_management' => [
        'labels' => 'LLL:EXT:link_monitor/Resources/Private/Language/locallang_modules.xlf',
        'iconIdentifier' => 'module-link-management',
        'position' => ['after' => 'site'],
    ],
    'link_monitor_log' => [
        'parent' => 'link_management',
        'access' => 'user',
        'path' => '/module/link-management/link-monitor',
        'iconIdentifier' => 'module-link-monitor',
        'labels' => 'LLL:EXT:link_monitor/Resources/Private/Language/locallang_be.xlf',
        'routes' => [
            '_default' => [
                'target' => NotFoundLogController::class . '::handleRequest',
            ],
        ],
    ],
];
