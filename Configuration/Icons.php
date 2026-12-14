<?php

declare(strict_types=1);

use TYPO3\CMS\Core\Imaging\IconProvider\SvgIconProvider;

return [
    'module-lost-found' => [
        'provider' => SvgIconProvider::class,
        'source' => 'EXT:lost_found/Resources/Public/Icons/Extension.svg',
    ],
    'module-link-management' => [
        'provider' => SvgIconProvider::class,
        'source' => 'EXT:lost_found/Resources/Public/Icons/LinkManagement.svg',
    ],
];
