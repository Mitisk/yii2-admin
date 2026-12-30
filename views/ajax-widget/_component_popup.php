<?php
/** @var \Mitisk\Yii2Admin\models\AdminModel[] $components */
/** @var string|null $current */
use yii\helpers\Html;
?>
<div class="modal fade db-modal" id="component-picker-modal" tabindex="-1" aria-labelledby="db-picker-title" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="db-picker-title">Раздел на главной</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Закрыть"></button>
            </div>
            <div class="modal-body">
                <?php if ($components): ?>
                    <p class="db-modal__hint">Выберите список записей для главной страницы.</p>
                    <div class="db-sections">
                        <?php foreach ($components as $component): ?>
                            <label>
                                <?= Html::radio('alias', $component->alias === $current, ['value' => $component->alias]) ?>
                                <?= Html::encode($component->name) ?>
                            </label>
                        <?php endforeach; ?>
                    </div>
                <?php else: ?>
                    <p class="db-modal__hint">Нет доступных разделов.</p>
                <?php endif; ?>
            </div>
            <div class="modal-footer">
                <button type="button" class="db-action" data-bs-dismiss="modal">Отмена</button>
                <?php if ($components): ?>
                    <button type="button" class="db-action db-action--primary" id="component-picker-apply">Закрепить</button>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>
