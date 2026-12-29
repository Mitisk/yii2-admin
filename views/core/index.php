<?php
use yii\helpers\Html;
use Mitisk\Yii2Admin\widgets\GridView;
use Mitisk\Yii2Admin\core\components\XlsxExporter;
use Mitisk\Yii2Admin\core\components\ListColumns;
use Mitisk\Yii2Admin\core\components\BatchEditor;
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
$canExport = $model->canExport();
$hasInstruction = AdminModelInfo::hasInstruction($model->getModelName());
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
    <div class="rl-main">
        <?php if ($views->views) : ?>
            <details class="rl-picker">
                <summary class="rl-btn" title="<?= Html::encode($active['name'] ?? 'Все записи') ?>"
                         aria-label="Представления, выбрано «<?= Html::encode($active['name'] ?? 'Все записи') ?>»">
                    <i class="fa-regular fa-bookmark" aria-hidden="true"></i>
                    <span><?= Html::encode($active['name'] ?? 'Все записи') ?></span>
                    <i class="icon-chevron-down" aria-hidden="true"></i>
                </summary>
                <nav class="rl-menu rl-tabs" aria-label="Представления">
                    <?php foreach ([0 => ['name' => 'Все записи']] + $views->views as $id => $item) : ?>
                        <?= Html::a((!empty($item['shared']) ? '<i class="icon-users" title="Общее"></i>' : '')
                            . Html::encode($item['name']) . ($id && $views->defaultId === (int)$id ? '<i class="icon-star" title="По умолчанию"></i>' : ''),
                            ['index', 'page-alias' => $model->component->alias, 'preset' => $id],
                            ['class' => 'rl-tab', 'aria-current' => $views->id === (int)$id ? 'page' : null]) ?>
                    <?php endforeach; ?>
                </nav>
            </details>
        <?php endif; ?>
        <?= Html::beginForm($searchRoute, 'get', ['class' => 'form-search', 'role' => 'search']) ?>
            <button type="submit" class="rl-submit" aria-label="Найти"><i class="icon-search"></i></button>
            <?= Html::textInput($searchName, is_string($searchText) ? $searchText : '', [
                'placeholder' => 'Поиск', 'aria-label' => 'Поиск по записям',
            ]) ?>
            <?php if (is_string($searchText) && $searchText !== '') : ?>
                <?= Html::a('<i class="icon-x" aria-hidden="true"></i>', $searchRoute, [
                    'class' => 'rl-clear', 'title' => 'Очистить поиск', 'aria-label' => 'Очистить поиск',
                ]) ?>
            <?php endif; ?>
        <?= Html::endForm() ?>
        <?php include __DIR__ . '/_list_filters.php'; ?>
        <?php if ($model->canCreate()) : ?>
            <?= Html::a('<i class="icon-plus" aria-hidden="true"></i><span>Добавить</span>',
                $model->getUrls('create'), ['class' => 'rl-btn rl-add', 'aria-label' => 'Добавить', 'title' => 'Добавить']) ?>
        <?php endif; ?>
        <?php if ($hasInstruction) : ?>
            <?= Html::a('<i class="icon-info" aria-hidden="true"></i>', ['instruction'], [
                'class' => 'rl-btn rl-info', 'title' => 'Инструкция', 'aria-label' => 'Инструкция',
                'data-bs-toggle' => 'modal', 'data-bs-target' => '#infoModal', 'aria-haspopup' => 'dialog',
            ]) ?>
        <?php endif; ?>
        <details class="rl-more">
            <summary class="rl-btn" aria-label="Ещё действия" title="Ещё действия">
                <i class="fa-solid fa-ellipsis" aria-hidden="true"></i>
            </summary>
            <div class="rl-menu">
                <button type="button" class="rl-btn" data-bs-toggle="modal" data-bs-target="#rl-columns"><i class="fas fa-columns"></i> Колонки</button>
                <button type="button" class="rl-btn" data-bs-toggle="modal" data-bs-target="#rl-save"><i class="fa-regular fa-bookmark"></i> Сохранить вид</button>
                <button type="button" class="rl-btn" data-bs-toggle="modal" data-bs-target="#rl-views"><i class="icon-sliders"></i> Управление видом</button>
                <?php if ($canExport && XlsxExporter::isAvailable()) : ?>
                    <?= Html::a('<i class="fas fa-file-excel"></i> Экспорт в XLSX', $model->getUrls('export'), ['class' => 'rl-btn']) ?>
                <?php elseif ($canExport && Yii::$app->user->can('superAdminRole')) : ?>
                    <?= Html::a('<i class="fas fa-file-excel"></i> Подключить экспорт XLSX', [
                        '/admin/components/index', '#' => 'component-xlsx-title',
                    ], ['class' => 'rl-btn', 'title' => 'Установить библиотеку OpenSpout']) ?>
                <?php endif; ?>
                <?php if ($model->hasSettings()) : ?>
                    <?= Html::a('<i class="icon-settings"></i> Настройки раздела', ['/admin/settings/', 'modelName' => $model->getModelName()], ['class' => 'rl-btn']) ?>
                <?php endif; ?>
                <?php if (!$hasInstruction && Yii::$app->user->can('superAdminRole')) : ?>
                    <?= Html::a('<i class="icon-info"></i> Добавить инструкцию', ['instruction', 'edit' => 1], ['class' => 'rl-btn']) ?>
                <?php endif; ?>
            </div>
        </details>
    </div>
</div>

<?php include __DIR__ . '/_list_settings.php'; ?>
<?php include __DIR__ . '/_list_batch.php'; ?>
<?= GridView::widget([
    'dataProvider' => $dataProvider,
    'filterModel' => $model->getModel(),
    'expandActiveFilters' => false,
    'filterUrl' => $filterRoute,
    'layout' => '{items}',
    'columns' => $columns,
]) ?>

<?= $this->render('_pagination', ['model' => $model, 'dataProvider' => $dataProvider, 'filterRoute' => $filterRoute]) ?>
</div>

<?php if ($hasInstruction) : ?>
<div class="modal fade" id="infoModal" tabindex="-1" aria-labelledby="infoModalTitle" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-lg">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="infoModalTitle">Инструкция</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Закрыть"></button>
            </div>
            <div class="modal-body" id="infoModalBody">
                <div class="d-flex justify-content-center p-20">
                    <div class="spinner-border text-primary" role="status">
                        <span class="visually-hidden">Загрузка…</span>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<?php endif; ?>
