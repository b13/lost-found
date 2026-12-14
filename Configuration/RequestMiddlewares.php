<?php

return [
    'frontend' => [
        'b13/lost-found/capture-not-found' => [
            'target' => \B13\LostFound\Middleware\CaptureNotFoundMiddleware::class,
            'before' => [
                'typo3/cms-frontend/page-resolver',
            ],
        ],
    ],
];
