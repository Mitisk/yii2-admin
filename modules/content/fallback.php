<?php

declare(strict_types=1);

use Composer\Autoload\ClassLoader;
use Mitisk\Yii2AdminContent\Module;

// Действующие проекты могут перейти на отдельный пакет в удобный момент.
// Если он установлен, все классы контента загружает его автолоадер Composer.
if (!class_exists(Module::class)) {
    $loader = new ClassLoader();
    $loader->addPsr4('Mitisk\\Yii2AdminContent\\', __DIR__ . '/src/');
    $loader->addPsr4('Mitisk\\Yii2Admin\\', __DIR__ . '/legacy/');
    $loader->register();
}
