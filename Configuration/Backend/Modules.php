<?php
declare(strict_types=1);

use B13\LinkMonitor\Controller\NotFoundLogController;

return [
    'site_link_monitor' => [
        'parent' => 'site',
        'position' => ['after' => 'site_redirects'],
        'access' => 'user',
        'path' => '/module/site/link-monitor',
        'iconIdentifier' => 'module-link-monitor',
        'labels' => 'LLL:EXT:link_monitor/Resources/Private/Language/locallang_be.xlf',
        'routes' => [
            '_default' => [
                'target' => NotFoundLogController::class . '::handleRequest',
            ],
        ],
    ],
];
