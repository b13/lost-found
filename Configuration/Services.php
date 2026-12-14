<?php

declare(strict_types=1);

/*
 * This file is part of TYPO3 CMS-based extension "lost_found" by b13.
 *
 * It is free software; you can redistribute it and/or modify it under
 * the terms of the GNU General Public License, either version 2
 * of the License, or any later version.
 */

use B13\LostFound\Widget\Top404UrlsWidget;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use TYPO3\CMS\Dashboard\Widgets\WidgetInterface;

return static function (ContainerConfigurator $configurator): void {
    // The dashboard is optional. Without it the widget class cannot be loaded,
    // and registering it would break the whole container.
    if (!interface_exists(WidgetInterface::class)) {
        return;
    }

    $configurator->services()
        ->set(Top404UrlsWidget::class)
        ->autowire()
        ->arg('$options', ['limit' => 10])
        ->tag('dashboard.widget', [
            'identifier' => 'lostfound_top404',
            'groupNames' => 'typo3',
            'title' => 'LLL:EXT:lost_found/Resources/Private/Language/locallang_be.xlf:widget.top404.title',
            'description' => 'LLL:EXT:lost_found/Resources/Private/Language/locallang_be.xlf:widget.top404.description',
            'iconIdentifier' => 'module-lost-found',
            'height' => 'medium',
            'width' => 'medium',
        ]);
};
