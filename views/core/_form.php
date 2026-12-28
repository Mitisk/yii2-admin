<?php
use yii\helpers\Html;
use yii\widgets\ActiveForm;

/* @var $this yii\web\View */
/* @var $model \Mitisk\Yii2Admin\core\models\AdminModel */
?>

<?php
$formModel = $model->getModel();

$form = ActiveForm::begin([
    'id' => 'admin-record-form',
    'fieldConfig' => [
        'template' => "{label}\n{input}\n{error}",
        'labelOptions' => ['class' => 'body-title mb-10'],
        'inputOptions' => ['class' => ''],
        'errorOptions' => ['class' => 'col-lg-7 invalid-feedback']
    ],
    'options' => [
        'class' => 'row',
        'data-record-form' => '1',
        'style' => 'row-gap: 25px',
        'enctype' => 'multipart/form-data'
    ]
]) ?>

<?php
foreach ($model->getFormFields() as $value) {
    echo $value;
}
?>

<div class="bot">
    <div class="list-box-value mb-10">
        <div>
            <?= Html::submitButton($formModel->isNewRecord
                ? "Добавить"
                : "Обновить", [
                'class' => $formModel->isNewRecord
                    ? 'tf-button w208'
                    : 'tf-button w208'
            ]) ?>
        </div>
        <div>
            <?= !$formModel->isNewRecord && $model->canDelete() ? Html::a('Удалить', $model->getUrls('delete'), [
                'class' => 'tf-button tf-button-danger w208',
                'data-confirm' => 'Вы уверены, что хотите удалить этот элемент?',
                'data-method' => 'post',
            ]) : '' ?>
        </div>
    </div>
</div>
<?php ActiveForm::end() ?>
<?php
$this->registerJs(<<<'JS'
(() => {
    const form = document.querySelector('form[data-record-form]');
    if (!form) return;
    const state = () => JSON.stringify(Array.from(new FormData(form), ([key, value]) =>
        [key, value instanceof File ? [value.name, value.size, value.lastModified] : value]));
    const original = state();
    const warn = event => {
        if (original === state()) return;
        event.preventDefault();
        event.returnValue = '';
    };
    window.addEventListener('beforeunload', warn);
    $(form).on('beforeSubmit', () => window.removeEventListener('beforeunload', warn));
    form.addEventListener('submit', event => {
        if (!event.defaultPrevented) window.removeEventListener('beforeunload', warn);
    });
    window.addEventListener('pageshow', () => window.addEventListener('beforeunload', warn));
})();
JS);
?>
