<?php

/*
 * The middleware inspects the response on its way out. It needs the site
 * attribute (set by the site resolver) on its request, and it must wrap the
 * page resolver and everything after it, where TYPO3 creates 404 responses.
 */

return [
    'frontend' => [
        'b13/lost-found/capture-not-found' => [
            'target' => \B13\LostFound\Middleware\CaptureNotFoundMiddleware::class,
            'after' => [
                'typo3/cms-frontend/site',
                'typo3/cms-frontend/backend-user-authentication',
            ],
            'before' => [
                'typo3/cms-frontend/page-resolver',
            ],
        ],
    ],
];
