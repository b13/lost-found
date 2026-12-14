<?php

declare(strict_types=1);

use B13\LostFound\Controller\NotFoundLogController;

return [
    // Top-level module group: registers in v13 (where it doesn't exist).
    // In v14 the redirects core extension may register the same group; TYPO3 merges
    // duplicate group definitions, so this is harmless.
    'link_management' => [
        'labels' => 'LLL:EXT:lost_found/Resources/Private/Language/locallang_modules.xlf',
        'iconIdentifier' => 'module-link-management',
        'position' => ['after' => 'site'],
    ],
    'lost_found_log' => [
        'parent' => 'link_management',
        'access' => 'user',
        'path' => '/module/link-management/lost-found',
        'iconIdentifier' => 'module-lost-found',
        'labels' => 'LLL:EXT:lost_found/Resources/Private/Language/locallang_be.xlf',
        'routes' => [
            '_default' => [
                'target' => NotFoundLogController::class . '::handleRequest',
            ],
        ],
    ],
];
