<?php
declare(strict_types=1);

use TYPO3\CMS\Core\Imaging\IconProvider\SvgIconProvider;

return [
    'module-link-monitor' => [
        'provider' => SvgIconProvider::class,
        'source' => 'EXT:link_monitor/Resources/Public/Icons/Extension.svg',
    ],
    'module-link-management' => [
        'provider' => SvgIconProvider::class,
        'source' => 'EXT:link_monitor/Resources/Public/Icons/LinkManagement.svg',
    ],
];
