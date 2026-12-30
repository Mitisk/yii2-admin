<?php
/** @var $this yii\web\View */
/** @var $userComponent string */
/** @var $userComponentModel \Mitisk\Yii2Admin\core\models\AdminModel|null */

// Регистрируем PJAX до первого выбора раздела. Заголовок и действия открываются обычными ссылками.
\yii\widgets\Pjax::begin([
    'id' => 'dashboard-component-pjax',
    'linkSelector' => '#dashboard-component-pjax .pagination-wrapper a, #dashboard-component-pjax .modern-table th a',
    'timeout' => 8000,
    'enablePushState' => false,
]);
?>
<?php if ($userComponent): ?>
    <section class="wg-box db-panel db-records">
        <div class="db-box-head">
            <h2><i class="icon-list" aria-hidden="true"></i><?= \yii\helpers\Html::a(\yii\helpers\Html::encode($userComponentModel->getComponentName()
                . (isset($presetName) ? ' · ' . $presetName : '')),
                ['/admin/core/index', 'page-alias' => $userComponentModel->component->alias] + $userComponentModel->listQuery) ?>
                <i class="icon-arrow-up-right" aria-hidden="true"></i></h2>
            <button type="button" class="db-icon dashboard-add-center-widget-section" aria-label="Сменить раздел" title="Сменить раздел" aria-haspopup="dialog">
                <i class="icon-sliders" aria-hidden="true"></i>
            </button>
        </div>
        <?= $userComponent ?>
    </section>
<?php else: ?>
    <button type="button" class="db-empty dashboard-add-center-widget-section">
        <span class="db-add__icon" aria-hidden="true"><i class="icon-plus"></i></span>
        <span class="db-empty__title">Вывести раздел на главную</span>
        <span class="db-empty__text">Список записей любого раздела админки — например, новые заявки — будет здесь под рукой.</span>
    </button>
<?php endif; ?>
<?php \yii\widgets\Pjax::end(); ?>
