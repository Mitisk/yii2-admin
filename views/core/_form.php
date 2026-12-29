<?php

use Mitisk\Yii2Admin\assets\RecordFormAsset;
use Mitisk\Yii2Admin\core\components\RecordEditor;
use yii\helpers\Html;
use yii\widgets\ActiveForm;

/* @var $this yii\web\View */
/* @var $model \Mitisk\Yii2Admin\core\models\AdminModel */

RecordFormAsset::register($this);
$record = $model->getModel();
$errors = $record->getFirstErrors();
$canStay = $model->canUpdate();
$editor = new RecordEditor($model);
$fields = $editor->fields();
$copy = $record->isNewRecord && Yii::$app->request->get('copy') !== null;
$draft = Yii::$app->request->isGet ? $editor->readDraft() : [];
$version = $record->isNewRecord ? null : RecordEditor::version($record);
$submitted = Yii::$app->request->post('_recordVersion', $version);
$conflict = $version !== null && $submitted !== $version;
$form = ActiveForm::begin([
    'id' => 'admin-record-form',
    'options' => [
        'class' => 'row record-form',
        'data-record-form' => '1',
        'data-draft-fields' => $fields,
        'enctype' => 'multipart/form-data',
    ],
]);
?>
<?php if ($version !== null) : ?>
    <?= Html::hiddenInput('_recordVersion', is_string($submitted) ? $submitted : '') ?>
<?php endif; ?>
<?php if ($draft) : ?>
    <div class="rf-notice" data-draft="<?= Html::encode(\yii\helpers\Json::encode($draft)) ?>">
        <span><?= $editor->draftOutdated($version)
            ? 'Запись изменилась после создания черновика. Перед сохранением сравните значения.'
            : 'Есть черновик. Восстановить изменённые поля?' ?></span>
        <button type="button" class="rf-btn" data-restore>Восстановить</button>
        <button type="button" class="rf-btn" data-discard>Удалить черновик</button>
    </div>
<?php elseif ($copy) : ?>
    <div class="rf-notice">Скопированы текстовые и числовые поля. Проверьте остальные значения перед сохранением.</div>
<?php endif; ?>
<?php if ($errors) : ?>
    <div class="rf-errors" role="alert" tabindex="-1">
        <strong>Проверьте данные</strong>
        <ul>
            <?php foreach ($errors as $name => $message) : ?>
                <li data-record-error="<?= Html::encode($name) ?>"><?= Html::encode($message) ?></li>
            <?php endforeach; ?>
        </ul>
        <?php if ($conflict) : ?>
            <?= Html::a('Посмотреть актуальную версию в новой вкладке', $model->getUrls('update'), [
                'target' => '_blank', 'rel' => 'noopener',
            ]) ?>
        <?php endif; ?>
    </div>
<?php endif; ?>

<?php foreach ($model->getFormFields() as $field) {
    echo $field;
} ?>

<?php
$canCreate = $model->canCreate();
$canDelete = !$record->isNewRecord && $model->canDelete();
$canCopy = !$record->isNewRecord && $fields && $canCreate && $model->canView();
$stay = $canStay ? Html::submitButton('Сохранить и продолжить <kbd>Ctrl+S</kbd>', [
    'class' => 'rf-btn rf-stay', 'name' => '_recordNext', 'value' => 'stay',
]) : '';
?>
<div class="rf-bar" role="group" aria-label="Действия с записью">
    <div class="rf-panel">
        <div class="rf-status" role="status" aria-atomic="true" data-state="idle">
            <i class="fa-regular <?= $record->isNewRecord ? 'fa-file-lines' : 'fa-circle-check' ?>" aria-hidden="true"></i>
            <span><?= $copy ? 'Копия записи' : ($record->isNewRecord ? 'Новая запись' : 'Без изменений') ?></span>
        </div>
        <div class="rf-actions">
            <button type="submit" class="rf-btn rf-save" name="_recordNext" value="list"
                    title="Сохранить и вернуться к списку">
                <i class="fa-solid fa-check" aria-hidden="true"></i> Сохранить
            </button>
            <?= $stay ?>
            <details class="rf-more">
                <summary class="rf-btn" aria-label="Ещё действия" title="Ещё действия">
                    <i class="fa-solid fa-ellipsis" aria-hidden="true"></i>
                </summary>
                <div class="rf-menu">
                    <?= $stay ?>
                    <?php if ($canCreate) : ?>
                        <button type="submit" class="rf-btn" name="_recordNext" value="new">
                            <i class="fa-solid fa-plus" aria-hidden="true"></i> Сохранить и создать ещё
                        </button>
                    <?php endif; ?>
                    <?php if ($canCopy) : ?>
                        <?= Html::a('<i class="fa-regular fa-copy" aria-hidden="true"></i> Дублировать',
                            $model->getUrls('create') + ['copy' => $record->id], [
                                'class' => 'rf-btn rf-copy', 'title' => 'Дублировать сохранённую запись',
                                'target' => '_blank', 'rel' => 'noopener', 'aria-label' => 'Дублировать сохранённую запись',
                            ]) ?>
                    <?php endif; ?>
                    <?php if ($canDelete) : ?>
                        <?= Html::a('<i class="fa-regular fa-trash-can" aria-hidden="true"></i> Удалить',
                            $model->getUrls('delete'), [
                                'class' => 'rf-btn rf-delete',
                                'aria-label' => 'Удалить запись',
                                'data-confirm' => 'Вы уверены, что хотите удалить этот элемент?',
                                'data-method' => 'post',
                            ]) ?>
                    <?php endif; ?>
                </div>
            </details>
        </div>
    </div>
</div>
<?php ActiveForm::end() ?>
