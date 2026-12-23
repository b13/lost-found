<?php

declare(strict_types=1);

use B13\LostFound\Controller\NotFoundLogController;
use TYPO3\CMS\Core\Information\Typo3Version;

$modules = [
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

// The core provides the module group since v14.1. Definitions with the same
// identifier replace each other, so only register it for older versions.
if (version_compare((new Typo3Version())->getVersion(), '14.1.0', '<')) {
    $modules['link_management'] = [
        'labels' => 'LLL:EXT:lost_found/Resources/Private/Language/locallang_modules.xlf',
        'iconIdentifier' => 'module-lost-found',
        'position' => ['after' => 'site'],
    ];
}

return $modules;
