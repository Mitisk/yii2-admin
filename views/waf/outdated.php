<?php

use Mitisk\Yii2Admin\assets\WafAsset;

/** @var yii\web\View $this */
WafAsset::register($this);
?>

<div class="waf">
    <div class="waf-alert">
        <i class="fas fa-exclamation-circle" aria-hidden="true"></i>
        <div>
            <strong>Обновите WAF до версии 2.1 или новее</strong>
            <p>Текущая версия использует настройки из <code>web/index.php</code>.</p>
            <code class="waf-code-line">composer update mitisk/yii2-lightweight-waf</code>
        </div>
    </div>
</div>
