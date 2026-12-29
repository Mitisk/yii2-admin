<?php

use yii\helpers\Html;
use yii\helpers\Url;

?>
<dialog id="global-search" aria-label="Поиск по админке"
        data-url="<?= Html::encode(Url::to(['/admin/ajax/global-search'])) ?>"
        data-user="<?= Html::encode((string)Yii::$app->user->id) ?>">
    <div class="gs-bar">
        <i class="icon-search" aria-hidden="true"></i>
        <input type="text" role="combobox" aria-expanded="true" aria-controls="gs-results" aria-autocomplete="list"
               autocomplete="off" spellcheck="false" maxlength="100" autofocus enterkeyhint="go"
               placeholder="Раздел, запись или пользователь" aria-label="Поиск по админке">
        <button type="button" aria-label="Закрыть поиск"><i class="icon-x" aria-hidden="true"></i></button>
    </div>
    <div id="gs-results" role="listbox" aria-label="Результаты поиска"></div>
    <div class="gs-status" role="status"></div>
    <div class="gs-help" aria-hidden="true">
        <span><kbd>↑</kbd><kbd>↓</kbd> Выбрать</span>
        <span><kbd>Enter</kbd> Открыть</span>
        <span><kbd>Esc</kbd> Закрыть</span>
        <span>По ID <kbd>#123</kbd></span>
    </div>
</dialog>
