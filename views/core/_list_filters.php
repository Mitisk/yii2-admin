<?php
use yii\helpers\Html;

$values = $formName === '' ? $model->listQuery : ($model->listQuery[$formName] ?? []);
$chips = [];
foreach ($views->labels as $key => $label) {
    $value = $values[$key] ?? null;
    if ($key === 'search' || $value === null || $value === '' || $value === []) {
        continue;
    }
    $remove = $filterRoute;
    unset($remove['_df_op'][$key]);
    if (isset($filterRoute['_df_op'][$key])) {
        $label .= ' ' . $filterRoute['_df_op'][$key];
    }
    if ($formName === '') {
        unset($remove[$key]);
    } else {
        unset($remove[$formName][$key]);
    }
    if (is_scalar($value)) {
        $value = $actions['field:' . $key]['values'][$value] ?? $value;
    } else {
        $value = implode(', ', array_filter((array)$value, 'is_scalar'));
    }
    $chips[] = Html::a(Html::encode($label . ' · ' . $value) . ' <span aria-hidden="true">×</span>', $remove,
        ['class' => 'rl-chip', 'aria-label' => 'Убрать фильтр «' . $label . '»']);
}
?>
<button type="button" class="rl-btn js-toggle-filters" title="Фильтры по колонкам"
        aria-label="Фильтры по колонкам<?= $chips ? ', активно ' . count($chips) : '' ?>">
    <i class="icon-sliders" aria-hidden="true"></i><span>Фильтры</span>
    <?php if ($chips) : ?><span class="rl-filter-count"><?= count($chips) ?></span><?php endif; ?>
</button>
<?php if ($chips) : ?>
    <div class="rl-tools rl-chips">
        <?= implode('', $chips) ?>
        <?php if (count($chips) > 1 || (is_string($searchText) && $searchText !== '')) : ?>
            <?= Html::a('Сбросить всё', ['index', 'page-alias' => $model->component->alias,
                'preset' => $views->id, 'per-page' => $model->listQuery['per-page']], ['class' => 'rl-reset']) ?>
        <?php endif; ?>
    </div>
<?php endif ?>
