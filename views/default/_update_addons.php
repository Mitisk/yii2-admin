<?php

use Mitisk\Yii2Admin\components\SelfUpdateService;

/** @var bool $contentEnabled */
/** @var bool $wafSupported */
/** @var bool $wafRunning */

return [
    SelfUpdateService::MODE_INSTALL_CONTENT => [
        'id' => 'update-content-title',
        'package' => SelfUpdateService::CONTENT_PACKAGE,
        'icon' => 'fa-file-alt',
        'title' => 'Страницы и текстовые блоки',
        'description' => 'Редакторы страниц и текстовых блоков в разделе «Контент». Можно использовать их без публичных страниц. Установка сохраняет существующие данные.',
        'note' => $contentEnabled ? null : 'Раздел отключён в конфиге модуля <code>admin</code> параметром <code>enableContent</code>.',
        'button' => 'Установить пакет контента',
        'docsLabel' => 'Документация модуля',
        'docsUrl' => 'https://github.com/Mitisk/yii2-admin-content#readme',
    ],
    SelfUpdateService::MODE_INSTALL_WAF => [
        'id' => 'update-waf-title',
        'package' => SelfUpdateService::WAF_PACKAGE,
        'icon' => 'fa-shield-alt',
        'title' => 'Защита сайта (WAF)',
        'description' => 'Фильтрует запросы до запуска Yii. Правила, блокировки и журнал доступны в разделе «Защита».',
        'note' => $wafRunning
            ? 'WAF подключён к сайту.'
            : 'Для запуска подключите WAF в <code>web/index.php</code> после автозагрузчика Composer и до Yii.',
        'button' => 'Установить WAF',
        'docsLabel' => 'Инструкция по подключению',
        'docsUrl' => 'https://github.com/Mitisk/yii2-lightweight-waf#установка',
        'settings' => $wafSupported ? ['/admin/waf/index'] : null,
    ],
];
