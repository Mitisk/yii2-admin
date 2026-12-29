<?php
use Mitisk\Yii2Admin\components\UploadPolicy;
use yii\helpers\Html;

/* @var $this yii\web\View */
/** @var $field \Mitisk\Yii2Admin\fields\FileField  */
/** @var $model \Mitisk\Yii2Admin\core\models\AdminModel  */
/** @var $fieldId string  */
/** @var $files string  */

\Mitisk\Yii2Admin\assets\FieldFileAsset::register($this);
if ($canPick || $linked) {
    \Mitisk\Yii2Admin\assets\MediaPickerAsset::register($this);
}
$extensions = UploadPolicy::extensions();
$limit = $field->multiple ? UploadPolicy::countLimit() + count(json_decode($files, true) ?: []) : 1;
?>

    <div class="body-title mb-10">
        <?= $field->label ?>
        <?php if ($field->required) { ?><span class="tf-color-1">*</span><?php } ?>
    </div>

    <input type="file" class="<?= $field->multiple ? "fileuploader-multiple" : "fileuploader-single" ?>"
           accept="<?= '.' . implode(',.', $extensions) ?>"
           data-fileuploader-extensions="<?= implode(',', $extensions) ?>"
           data-fileuploader-limit="<?= $limit ?>"
           data-fileuploader-fileMaxSize="<?= ceil(UploadPolicy::sizeLimit() / 1048576) ?>"
           name="<?= \yii\helpers\Html::getInputName($model->getModel(), $field->name) ?>"
           data-fileuploader-files="<?= Html::encode($files) ?>">

<?php if ($canPick || $linked): ?>
    <div class="mp-field" data-linked="<?= Html::encode(\yii\helpers\Json::encode($linked)) ?>"
         data-multiple="<?= filter_var($field->multiple, FILTER_VALIDATE_BOOLEAN) ? '1' : '0' ?>">
        <?php if (!filter_var($field->readonly, FILTER_VALIDATE_BOOLEAN)): ?>
            <?= Html::hiddenInput('MediaSelection[' . $field->name . '][]', '', ['class' => 'mp-marker', 'disabled' => true]) ?>
        <?php endif ?>
        <?php if ($canPick): ?>
            <button type="button" class="mp-open"><i class="icon-image"></i> Выбрать из медиабиблиотеки</button>
        <?php endif ?>
        <div class="mp-attached"></div>
    </div>
<?php endif ?>
<?= $this->render('_help_block', ['field' => $field]) ?>
