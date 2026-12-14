<?php

$EM_CONF[$_EXTKEY] = [
    'title' => 'Lost & Found',
    'description' => 'Track and triage 404 errors in TYPO3: capture, filter, and clean up broken URLs in a backend module.',
    'category' => 'misc',
    'author' => 'b13 GmbH',
    'author_email' => 'typo3@b13.com',
    'author_company' => 'b13 GmbH',
    'state' => 'stable',
    'version' => '1.0.0',
    'constraints' => [
        'depends' => ['typo3' => '13.4.0-14.99.99'],
        'conflicts' => [],
        'suggests' => [],
    ],
];
