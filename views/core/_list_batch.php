<?php
use Mitisk\Yii2Admin\core\components\XlsxExporter;
use yii\helpers\Html;
use yii\helpers\Url;

$export = $model->canExport() && XlsxExporter::isAvailable();
?>
<div class="rl-batch rl-tools" hidden data-batch-delete-url="<?= Html::encode(Url::to($model->getUrls('batch-delete'))) ?>"
     data-select-url="<?= Html::encode(Url::to($model->getUrls('selection'))) ?>">
    <strong aria-live="polite">Выбрано <span data-count>0</span></strong>
    <button class="rl-btn" type="button" data-select-all>Выбрать все <?= (int)$dataProvider->getTotalCount() ?></button>
    <?php if ($actions) : ?>
        <button class="rl-btn rl-accent" type="button" data-bs-toggle="modal" data-bs-target="#rl-batch-modal"><i class="icon-edit-3"></i> Изменить</button>
    <?php endif ?>
    <?php if ($export) : ?>
        <button class="rl-btn" type="button" data-export>Экспорт выбранных</button>
    <?php endif ?>
    <?php if ($model->canDelete()) : ?>
        <button type="button" class="rl-btn rl-danger" data-delete><i class="icon-trash-2"></i> Удалить</button>
    <?php endif ?>
    <button type="button" class="rl-btn" data-clear>Снять выбор</button>
    <span role="alert" class="rl-error"></span>
</div>
<?php $dialog('rl-batch-modal', 'Изменить выбранные записи'); ?>
<div class="modal-body">
    <?= Html::beginForm($model->getUrls('batch'), 'post', ['id' => 'rl-batch-form', 'class' => 'rl-stack']) ?>
    <?= Html::hiddenInput('selection', '') ?>
    <p>Действие затронет все выбранные записи, включая другие страницы. Всего <strong data-count>0</strong>.</p>
    <div class="rl-field">
        <label for="rl-operation">Действие</label>
        <select id="rl-operation" name="operation" required>
            <option value="">Выберите действие</option>
            <?php foreach ($actions as $key => $action) : ?>
                <option value="<?= Html::encode($key) ?>"><?= Html::encode($action['label']) ?></option>
            <?php endforeach ?>
        </select>
    </div>
    <?php foreach ($actions as $key => $action) : ?>
        <?php if ($action['kind'] === 'choice') : ?>
            <div class="rl-field" hidden data-field="<?= Html::encode($key) ?>">
                <label for="<?= Html::encode('batch-' . $action['attribute']) ?>">Новое значение</label>
                <?= Html::dropDownList('value', null, $action['values'], [
                    'id' => 'batch-' . $action['attribute'],
                    'prompt' => 'Выберите значение', 'required' => true, 'disabled' => true,
                ]) ?>
            </div>
        <?php elseif ($action['kind'] === 'user') : ?>
            <div class="rl-field" hidden data-field="<?= Html::encode($key) ?>">
                <label for="<?= Html::encode('batch-' . $action['attribute']) ?>">Пользователь</label>
                <select id="<?= Html::encode('batch-' . $action['attribute']) ?>" name="value" disabled required
                    data-user-url="<?= Html::encode(Url::to(['/admin/ajax/user-search'])) ?>"></select>
            </div>
        <?php endif ?>
    <?php endforeach ?>
    <button type="submit" class="tf-button">Применить к выбранным</button>
    <?= Html::endForm() ?>
</div></div></div></div>
