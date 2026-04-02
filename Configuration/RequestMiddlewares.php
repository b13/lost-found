<?php
return [
    'frontend' => [
        'b13/link-monitor/capture-not-found' => [
            'target' => \B13\LinkMonitor\Middleware\CaptureNotFoundMiddleware::class,
            'before' => [
                'typo3/cms-frontend/page-resolver',
            ],
        ],
    ],
];
