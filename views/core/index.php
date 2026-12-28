<?php
use yii\helpers\Html;
use Mitisk\Yii2Admin\widgets\GridView;
use Mitisk\Yii2Admin\core\components\XlsxExporter;
use Mitisk\Yii2Admin\core\components\ListColumns;
use Mitisk\Yii2Admin\core\components\BatchEditor;
use yii\helpers\Url;

use Mitisk\Yii2Admin\models\AdminModelInfo;

/* @var $this yii\web\View */
/* @var $model \Mitisk\Yii2Admin\core\models\AdminModel */
/* @var $dataProvider \yii\data\ActiveDataProvider */
/* @var $views \Mitisk\Yii2Admin\core\components\ListViews */

\Mitisk\Yii2Admin\assets\RecordListAsset::register($this);
$columns = ListColumns::apply($views->columns, $views->layout);
$model->preloadRows($dataProvider->getModels());
$selectable = in_array(\yii\grid\CheckboxColumn::class, array_column($columns, 'class'), true);
$actions = $selectable ? BatchEditor::actions($model, $views->labels) : [];
$settingsUrl = $model->getUrls('list-settings');
$active = $views->views[$views->id] ?? null;
$identity = [(int)Yii::$app->user->id, $model->component->id, array_diff_key($model->listQuery, array_flip(['page', 'per-page', 'sort']))];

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
<div class="record-list <?= $views->layout['compact'] ? 'rl-compact' : '' ?> <?= $views->layout['cards'] ? 'rl-cards' : '' ?>"
     data-selection-key="<?= hash('sha256', \yii\helpers\Json::encode($identity)) ?>"
     data-total="<?= (int)$dataProvider->getTotalCount() ?>">
<div class="wg-box rl-toolbar mb-20" data-model-class="<?= Html::encode($model->getModelName()) ?>">
    <div class="rl-top">
        <nav class="rl-tabs" aria-label="Представления">
            <?php foreach ([0 => ['name' => 'Все записи']] + $views->views as $id => $item) : ?>
                <?= Html::a((!empty($item['shared']) ? '<i class="icon-users" title="Общее"></i> ' : '')
                    . Html::encode($item['name']) . ($id && $views->defaultId === (int)$id ? ' <i class="icon-star" title="По умолчанию"></i>' : ''),
                    ['index', 'page-alias' => $model->component->alias, 'preset' => $id],
                    ['class' => 'rl-tab', 'aria-current' => $views->id === (int)$id ? 'page' : null]) ?>
            <?php endforeach; ?>
        </nav>
        <div class="rl-tools">
            <button type="button" class="rl-btn rl-accent" data-bs-toggle="modal" data-bs-target="#rl-save"><i class="icon-plus"></i> Сохранить вид</button>
            <button type="button" class="rl-btn" data-bs-toggle="modal" data-bs-target="#rl-views" aria-label="Управление представлением" title="Управление представлением"><i class="fas fa-ellipsis-h"></i></button>
        </div>
    </div>
    <div class="rl-tools rl-main">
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
            <button type="button" class="rl-btn js-toggle-filters" title="Фильтры по колонкам">
                <i class="icon-sliders"></i> Фильтры
            </button>
            <button type="button" class="rl-btn" data-bs-toggle="modal" data-bs-target="#rl-columns"><i class="fas fa-columns"></i> Колонки</button>
        </div>

        <?php if ($model->canCreate()) : ?>
            <?= Html::a("<i class=\"icon-plus\"></i> Добавить", $model->getUrls('create'), ['class' => 'tf-button']) ?>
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

    </div>
    <?php include __DIR__ . '/_list_filters.php'; ?>
</div>

<?php include __DIR__ . '/_list_settings.php'; ?>
<?php include __DIR__ . '/_list_batch.php'; ?>
<?= GridView::widget([
    'dataProvider' => $dataProvider,
    'filterModel' => $model->getModel(),
    'filterUrl' => $filterRoute,
    'layout' => '{items}',
    'columns' => $columns,
]) ?>

<?= $this->render('_pagination', ['model' => $model, 'dataProvider' => $dataProvider, 'filterRoute' => $filterRoute]) ?>
</div>

<?php /* Инструкция раздела открывается отдельно от настроек таблицы. */ ?>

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
