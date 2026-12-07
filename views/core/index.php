<?php
use yii\helpers\Html;
use Mitisk\Yii2Admin\widgets\GridView;
use Mitisk\Yii2Admin\core\components\XlsxExporter;
use yii\helpers\Url;

use Mitisk\Yii2Admin\models\AdminModelInfo;

/* @var $this yii\web\View */
/* @var $model \Mitisk\Yii2Admin\core\models\AdminModel */
/* @var $dataProvider \yii\data\ActiveDataProvider */

$this->title = $model->getComponentName();
$this->params['breadcrumbs'][] = $this->title;
$this->params['recordCount'] = $dataProvider->getTotalCount();
$formName = $model->getModel()->formName();
$filterRoute = $model->getUrls('index');
unset($filterRoute['page']);
$searchRoute = $filterRoute;
if ($formName === '') {
    $searchName = 'search';
    $searchText = $searchRoute['search'] ?? '';
    unset($searchRoute['search']);
} else {
    $searchName = $formName . '[search]';
    $searchText = $searchRoute[$formName]['search'] ?? '';
    unset($searchRoute[$formName]['search']);
}
?>
<div class="wg-box mb-20" data-model-class="<?= htmlspecialchars($model->getModelName()) ?>">
    <div class="flex items-center justify-between gap10 flex-wrap">
        <div class="wg-filter flex-grow">
            <?= Html::beginForm($searchRoute, 'get', ['class' => 'form-search']) ?>
                <fieldset class="name">
                    <?= Html::textInput($searchName, is_string($searchText) ? $searchText : '', [
                        'placeholder' => 'Поиск...',
                        'aria-label' => 'Поиск по записям',
                    ]) ?>
                </fieldset>
                <div class="button-submit">
                    <button class="" type="submit"><i class="icon-search"></i></button>
                </div>
            <?= Html::endForm() ?>
            <button type="button" class="tf-button js-toggle-filters" title="Фильтры по колонкам">
                <i class="icon-sliders"></i>
            </button>
        </div>

        <?php if ($model->canCreate()) : ?>
            <?= Html::a("<i class=\"icon-plus\"></i> Добавить", $model->getUrls('create'), ['class' => 'tf-button style-1 w208']) ?>
        <?php endif; ?>

        <?php if ($model->canExport()) : ?>
            <?php if (XlsxExporter::isAvailable()) : ?>
                <?= Html::a('<i class="fas fa-file-excel" aria-hidden="true"></i> Экспорт в XLSX', $model->getUrls('export'), ['class' => 'tf-button']) ?>
            <?php elseif (Yii::$app->user->can('superAdminRole')) : ?>
                <?= Html::a('<i class="fas fa-file-excel" aria-hidden="true"></i> Подключить экспорт XLSX', [
                    '/admin/components/index', '#' => 'component-xlsx-title',
                ], ['class' => 'tf-button', 'title' => 'Установить библиотеку OpenSpout']) ?>
            <?php endif; ?>
        <?php endif; ?>

        <?php if ($model->hasSettings()) : ?>
            <?= Html::a("<i class=\"icon-settings\"></i>", ['/admin/settings/', 'modelName' => $model->getModelName()], ['class' => 'tf-button']) ?>
        <?php endif; ?>


        <?php
        $modelName = $model->getModelName();
        $infoExists = AdminModelInfo::find()->where(['model_class' => $modelName])->exists();
        $isSuperAdmin = Yii::$app->user->can('superAdminRole');

        if ($isSuperAdmin || $infoExists) {
            $infoUrl = ['instruction']; // Relative to current controller, i.e., admin/alias/instruction

            $infoClass = $infoExists
                ? 'tf-button js-show-info-modal'
                : 'tf-button'; // Opens in new page/full page mode if not exists (edit mode)

            if (!$infoExists && $isSuperAdmin) {
                 // Force edit mode for initial creation
                 $infoUrl = ['instruction', 'edit' => 1];
            }

            echo Html::a("<i class=\"icon-info\"></i>", $infoUrl, ['class' => $infoClass, 'style' => 'margin-left: 10px;', 'title' => 'Информация']);
        }
        ?>

        <button type="button" class="tf-button style-2 tf-danger js-batch-delete-btn d-none" style="margin-left: 10px;">
            <i class="icon-trash-2"></i>
        </button>
    </div>


</div>

<?= GridView::widget([
    'dataProvider' => $dataProvider,
    'filterModel' => $model->getModel(),
    'filterUrl' => $filterRoute,
    'layout' => '{items}',
    'columns' => $model->getGridColumns(),
]) ?>

<?= $this->render('_pagination', ['model' => $model, 'dataProvider' => $dataProvider, 'filterRoute' => $filterRoute]) ?>

<div class="modal fade" id="batchDeleteModal" tabindex="-1" aria-hidden="true"
     data-batch-delete-url="<?= Html::encode(Url::to($model->getUrls('batch-delete'))) ?>">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">Удалить выбранные элементы:</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <!-- IDs will be injected here -->
            </div>
            <div class="modal-footer">
                <button type="button" class="tf-button style-2 tf-info" data-bs-dismiss="modal">Отмена</button>
                <button type="button" class="tf-button style-2 tf-danger js-confirm-batch-delete"><i class="icon-trash-2"></i> Удалить</button>
            </div>
        </div>
    </div>
</div>

<div class="modal fade" id="infoModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-lg">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">Информация</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body" id="infoModalBody">
                <div class="d-flex justify-content-center p-20">
                    <div class="spinner-border text-primary" role="status">
                        <span class="visually-hidden">Loading...</span>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<?php
$this->registerJs(<<<JS
    $(document).on('click', '.js-show-info-modal', function(e) {
        e.preventDefault();
        var url = $(this).attr('href');
        var modal = new bootstrap.Modal(document.getElementById('infoModal'));
        modal.show();
        $('#infoModalBody').load(url);
    });
JS
);
?>
