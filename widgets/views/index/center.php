<?php
/** @var $this yii\web\View */

\Mitisk\Yii2Admin\assets\TrumbowygAsset::register($this);
?>
<div class="db-center">
    <?= yii\helpers\Html::csrfMetaTags() ?>
    <div class="db-pinned">
        <?= \Mitisk\Yii2Admin\widgets\IndexCenterComponentWidget::widget() ?>
    </div>
    <section class="wg-box db-panel db-notes">
        <div class="db-box-head">
            <h2><i class="icon-edit-3" aria-hidden="true"></i>Заметки</h2>
            <button type="button" class="db-icon db-expand" title="Развернуть заметки" aria-label="Развернуть заметки" aria-pressed="false">
                <i class="icon-maximize-2" aria-hidden="true"></i>
            </button>
        </div>
        <textarea id="text-meta" placeholder="Напишите заметку…" aria-label="Личные заметки"></textarea>
        <div class="db-notes__state">
            <span class="db-private"><i class="icon-lock" aria-hidden="true"></i>Только вы</span>
            <span class="db-notes__status" id="note-status" aria-live="polite">Автосохранение</span>
            <button type="button" id="btn-save" class="db-action" hidden>Сохранить</button>
        </div>
    </section>
</div>
