<?php

$finder = PhpCsFixer\Finder::create()
    ->exclude('.Build')
    ->in(__DIR__ . '/Classes')
    ->in(__DIR__ . '/Configuration')
    ->in(__DIR__ . '/Tests')
    ->append([__DIR__ . '/ext_emconf.php', __DIR__ . '/ext_localconf.php']);

return \TYPO3\CodingStandards\CsFixerConfig::create()
    ->setFinder($finder)
    ->setUsingCache(false);
