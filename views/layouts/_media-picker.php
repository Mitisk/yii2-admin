<?php

use Mitisk\Yii2Admin\assets\MediaPickerAsset;
use Mitisk\Yii2Admin\assets\TrumbowygAsset;
use Mitisk\Yii2Admin\components\MediaLibrary;

// Оформление штатных окон нужно всем редакторам, включая редакторы без доступа к файлам.
if (isset($this->assetBundles[TrumbowygAsset::class])) {
    MediaPickerAsset::register($this);
}
if (!isset($this->assetBundles[MediaPickerAsset::class]) || !MediaLibrary::canView()) {
    return;
}
?>
<dialog id="media-picker" aria-labelledby="mp-heading">
    <div class="mp-header">
        <strong id="mp-heading">Медиабиблиотека</strong>
        <button type="button" class="mp-close" aria-label="Закрыть"><i class="icon-x"></i></button>
    </div>
    <?= $this->renderFile(dirname(__DIR__) . '/media/index.php', ['manage' => false, 'picker' => true]) ?>
    <div class="mp-footer">
        <span role="status" id="mp-count"></span>
        <button type="button" class="mp-close">Отмена</button>
        <button type="button" id="mp-apply">Выбрать</button>
    </div>
</dialog>
