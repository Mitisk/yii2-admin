<?php
use yii\helpers\Html;

$values = $formName === '' ? $model->listQuery : ($model->listQuery[$formName] ?? []);
$chips = [];
foreach (['search' => 'Поиск'] + $views->labels as $key => $label) {
    $value = $values[$key] ?? null;
    if ($value === null || $value === '' || $value === []) {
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
if ($chips) : ?>
    <div class="rl-tools rl-chips">
        <?= implode('', $chips) ?>
        <?= Html::a('Сбросить фильтры', ['index', 'page-alias' => $model->component->alias,
            'preset' => $views->id, 'per-page' => $model->listQuery['per-page']], ['class' => 'rl-reset']) ?>
    </div>
<?php endif ?>
