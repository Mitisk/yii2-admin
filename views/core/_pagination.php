<?php

use Mitisk\Yii2Admin\core\components\ListPageSize;
use yii\helpers\Html;

/** @var \yii\web\View $this */
/** @var \Mitisk\Yii2Admin\core\models\AdminModel $model */
/** @var \yii\data\ActiveDataProvider $dataProvider */
/** @var array $filterRoute */

$pagination = $dataProvider->getPagination();
$page = $pagination->getPage() + 1;
$pageSize = $pagination->getPageSize();
$sizeOptions = ListPageSize::OPTIONS;
$sizeAttributes = ['id' => 'crud-page-size'];
if (!isset($sizeOptions[$pageSize])) {
    $sizeOptions = [$pageSize => $pageSize] + $sizeOptions;
    $sizeAttributes['options'][$pageSize]['disabled'] = true;
}
$pageCount = $pagination->getPageCount();
$total = $dataProvider->getTotalCount();
$count = $dataProvider->getCount();
$format = static fn(int $value): string => number_format($value, 0, ',', "\u{00a0}");
$summary = $count === 0
    ? '0 записей'
    : $format($pagination->getOffset() + 1) . '–' . $format($pagination->getOffset() + $count) . ' из ' . $format($total);

$pageLink = static function (int $number, string $label, string $description) use ($filterRoute): string {
    return Html::a($label, $filterRoute + ['page' => $number], [
        'class' => 'crud-pagination__link',
        'aria-label' => $description,
    ]);
};

$numberWindow = min(max(2, $page - 1), $pageCount - 3);
$pageNumbers = $pageCount > 7 ? [1, ...range($numberWindow, $numberWindow + 2), $pageCount] : range(1, max(1, $pageCount));

$canonical = \yii\helpers\Json::htmlEncode(\yii\helpers\Url::to($filterRoute));
$this->registerJs(<<<JS
    document.getElementById('crud-page-size').addEventListener('change', function () {
        this.form.requestSubmit();
    });
    const listUrl = new URL($canonical, window.location.href);
    listUrl.searchParams.set('per-page', $pageSize);
    if ($page > 1 || new URL(window.location.href).searchParams.has('page')) {
        listUrl.searchParams.set('page', $page);
    }
    if (listUrl.href !== window.location.href) {
        window.history.replaceState(window.history.state, '', listUrl);
    }
JS);
?>

<div class="crud-pagination">
    <span class="crud-pagination__summary"><?= Html::encode($summary) ?></span>

    <?php if ($pageCount > 1) : ?>
        <nav class="crud-pagination__nav" aria-label="Страницы списка">
            <?php $previousIcon = '<i class="icon-chevron-left" aria-hidden="true"></i>' ?>
            <?= $page > 1 ? $pageLink($page - 1, $previousIcon, 'Предыдущая страница')
                : Html::tag('span', $previousIcon, ['class' => 'crud-pagination__link is-disabled']) ?>
            <div class="crud-pagination__numbers">
                <?php $previousNumber = 0 ?>
                <?php foreach ($pageNumbers as $number) : ?>
                    <?php if ($number - $previousNumber === 2) : ?>
                        <?= $pageLink($number - 1, (string) ($number - 1), 'Страница ' . ($number - 1)) ?>
                    <?php elseif ($number - $previousNumber > 2) : ?>
                        <span class="crud-pagination__gap" aria-hidden="true">…</span>
                    <?php endif ?>
                    <?php if ($number === $page) : ?>
                        <span class="crud-pagination__link is-current" aria-current="page"><?= $number ?></span>
                    <?php else : ?>
                        <?= $pageLink($number, (string) $number, 'Страница ' . $number) ?>
                    <?php endif ?>
                    <?php $previousNumber = $number ?>
                <?php endforeach ?>
            </div>
            <span class="crud-pagination__compact" aria-current="page"><?= $page ?> из <?= $pageCount ?></span>
            <?php $nextIcon = '<i class="icon-chevron-right" aria-hidden="true"></i>' ?>
            <?= $page < $pageCount ? $pageLink($page + 1, $nextIcon, 'Следующая страница')
                : Html::tag('span', $nextIcon, ['class' => 'crud-pagination__link is-disabled']) ?>
        </nav>
    <?php endif ?>

    <div class="crud-pagination__controls">
        <?php if ($pageCount > 7) : ?>
            <?= Html::beginForm($filterRoute, 'get', ['class' => 'crud-pagination__form']) ?>
                <?= Html::label('Страница', 'crud-page-number') ?>
                <?= Html::input('number', 'page', $page, [
                    'id' => 'crud-page-number', 'min' => 1, 'max' => $pageCount, 'required' => true,
                ]) ?>
                <?= Html::submitButton('Перейти', ['class' => 'crud-pagination__link']) ?>
            <?= Html::endForm() ?>
        <?php endif ?>

        <?= Html::beginForm($model->getUrls('page-size'), 'post', ['class' => 'crud-pagination__form']) ?>
            <?= Html::label('На странице', 'crud-page-size') ?>
            <?= Html::dropDownList('per-page', $pageSize, $sizeOptions, $sizeAttributes) ?>
            <noscript><?= Html::submitButton('Применить', ['class' => 'crud-pagination__link']) ?></noscript>
        <?= Html::endForm() ?>
    </div>
</div>
