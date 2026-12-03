<?php

use Mitisk\Yii2Admin\components\MenuHelper;
use yii\helpers\Html;
use yii\helpers\Url;

$items = MenuHelper::build([
    ['href' => Url::to(['/admin/content-block/index']), 'text' => 'Текстовые блоки', 'icon' => 'icon-file-text'],
    ['href' => Url::to(['/admin/page/index']), 'text' => 'Страницы', 'icon' => 'icon-file'],
]);
?>
<div class="center-item">
    <div class="center-heading">Контент</div>
    <ul class="menu-list">
        <?php foreach ($items as $item): ?>
            <li class="menu-item <?= $item['_active'] ? 'active' : '' ?>">
                <a href="<?= Html::encode($item['href']) ?>">
                    <div class="icon"><i class="<?= Html::encode($item['icon']) ?>"></i></div>
                    <div class="text"><?= Html::encode($item['text']) ?></div>
                </a>
            </li>
        <?php endforeach; ?>
    </ul>
</div>
