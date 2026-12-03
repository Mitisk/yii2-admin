<?php

use Mitisk\Yii2Admin\assets\SeoAsset;
use Mitisk\Yii2Admin\models\SeoRule;
use Mitisk\Yii2Admin\widgets\ActionColumn;
use Mitisk\Yii2Admin\widgets\GridView;
use yii\grid\GridView as YiiGridView;
use yii\helpers\Html;
use yii\helpers\StringHelper;
use yii\helpers\Url;

/** @var yii\web\View $this */
/** @var SeoRule $searchModel */
/** @var yii\data\ActiveDataProvider $dataProvider */
/** @var string $inspectInput */
/** @var string|null $inspectUrl */
/** @var bool $hasInspection */
/** @var list<array<string, mixed>> $matches */
/** @var bool $hasMoreMatches */

SeoAsset::register($this);
$this->title = $this->params['pageHeaderText'] = 'SEO-правила';
$this->params['breadcrumbs'][] = $this->title;
?>

<div class="seo-page" data-seo-rules data-toggle-url="<?= Html::encode(Url::to(['toggle'])) ?>"<?= $inspectUrl !== null ? ' data-checked-url' : '' ?>>
    <section class="seo-inspector seo-card" aria-labelledby="seo-inspect-heading">
        <div class="seo-section-heading">
            <div class="seo-heading-icon"><i class="icon-search" aria-hidden="true"></i></div>
            <div>
                <h2 id="seo-inspect-heading">Проверить URL</h2>
                <p>Посмотрите, какое правило сработает и какие активные правила тоже совпали.</p>
            </div>
        </div>

        <?= Html::beginForm(Url::current(['inspect' => null, 'page' => null]), 'get', ['class' => 'seo-inspect-form']) ?>
            <div class="seo-inspect-field">
                <?= Html::label('Путь или полный URL', 'seo-inspect-url') ?>
                <?= Html::textInput('inspect', $inspectInput, [
                    'id' => 'seo-inspect-url',
                    'placeholder' => '/catalog/shoes?size=42',
                    'autocomplete' => 'off',
                    'spellcheck' => 'false',
                    'maxlength' => 2048,
                    'required' => true,
                    'aria-invalid' => $hasInspection && $inspectUrl === null ? 'true' : null,
                    'aria-describedby' => $hasInspection && $inspectUrl === null ? 'seo-inspect-error' : null,
                ]) ?>
            </div>
            <?= Html::submitButton('Проверить', ['class' => 'seo-button seo-button--primary']) ?>
        <?= Html::endForm() ?>

        <?php if (!Yii::$app->has('seo')) : ?>
            <p class="seo-note">Чтобы правила применялись на сайте, подключите компонент <code>seo</code> в веб-конфиге и вызовите его в шаблоне.
                <?= Html::a('Инструкция по подключению', 'https://github.com/Mitisk/yii2-admin#seo-правила-seorulecontroller') ?></p>
        <?php endif; ?>

        <?php if ($hasInspection && $inspectUrl === null) : ?>
            <p class="seo-feedback seo-feedback--error" id="seo-inspect-error">Укажите путь, начинающийся с <code>/</code>, или полный HTTP-адрес. Пробелы в URL должны быть закодированы.</p>
        <?php elseif ($inspectUrl !== null) : ?>
            <?= $this->render('_inspection', ['url' => $inspectUrl, 'matches' => $matches, 'hasMoreMatches' => $hasMoreMatches]) ?>
        <?php endif; ?>
    </section>

    <section class="seo-card seo-rules" aria-labelledby="seo-rules-heading">
        <div class="seo-list-heading">
            <div>
                <h2 id="seo-rules-heading">Правила сайта</h2>
                <p>При совпадении выбирается правило с наибольшим приоритетом.</p>
            </div>
            <?= Html::a('<i class="icon-plus" aria-hidden="true"></i> Добавить правило', ['create'], ['class' => 'seo-button seo-button--primary']) ?>
        </div>
        <p class="seo-feedback seo-feedback--error" data-seo-feedback role="status" hidden></p>

        <?= GridView::widget([
            'dataProvider' => $dataProvider,
            'filterModel' => $searchModel,
            'filterPosition' => YiiGridView::FILTER_POS_BODY,
            'collapsibleFilters' => false,
            'tableOptions' => ['class' => 'seo-table'],
            'summary' => 'Правила с {begin} по {end} из {totalCount}',
            'emptyText' => 'Подходящих правил нет.',
            'columns' => [
                [
                    'attribute' => 'pattern',
                    'label' => 'Шаблон URL',
                    'format' => 'raw',
                    'filterInputOptions' => ['placeholder' => 'Найти шаблон', 'aria-label' => 'Поиск по шаблону'],
                    'value' => static function (SeoRule $rule): string {
                        $pattern = (string)$rule->pattern;
                        $code = Html::tag('code', Html::encode($pattern), ['class' => 'seo-pattern']);
                        $path = rtrim(ltrim(trim($pattern, '#/~@iu'), '^'), '$');
                        if (!preg_match('#^/(?!/)[\w/-]+$#u', $path)) {
                            return $code;
                        }
                        return $code . Html::a('<i class="icon-external-link" aria-hidden="true"></i>', $path, [
                            'target' => '_blank', 'rel' => 'noopener', 'class' => 'seo-path-link',
                            'title' => 'Открыть страницу', 'aria-label' => 'Открыть страницу ' . $path,
                        ]);
                    },
                ],
                [
                    'attribute' => 'title',
                    'label' => 'Мета-теги',
                    'format' => 'raw',
                    'filterInputOptions' => ['placeholder' => 'Найти заголовок', 'aria-label' => 'Поиск по заголовку'],
                    'value' => static function (SeoRule $rule): string {
                        $title = $rule->title ?: 'Без заголовка';
                        $description = $rule->description ? StringHelper::truncate($rule->description, 110) : '';
                        return Html::tag('strong', Html::encode($title), ['class' => 'seo-rule-title'])
                            . ($description !== '' ? Html::tag('span', Html::encode($description), ['class' => 'seo-rule-description']) : '');
                    },
                ],
                [
                    'attribute' => 'priority',
                    'format' => 'raw',
                    'value' => static fn(SeoRule $rule): string => Html::tag('span', (string)(int)$rule->priority, ['class' => 'seo-priority']),
                ],
                [
                    'attribute' => 'is_active',
                    'label' => 'Статус',
                    'format' => 'raw',
                    'filter' => [1 => 'Активные', 0 => 'Выключенные'],
                    'filterInputOptions' => ['prompt' => 'Все статусы', 'aria-label' => 'Фильтр по статусу'],
                    'value' => static fn(SeoRule $rule): string => Html::button($rule->is_active ? 'Активно' : 'Выключено', [
                        'class' => 'seo-status',
                        'data-seo-toggle' => $rule->id,
                        'aria-pressed' => $rule->is_active ? 'true' : 'false',
                        'title' => 'Переключить активность правила',
                    ]),
                ],
                ['class' => ActionColumn::class, 'template' => '{update} {delete}'],
            ],
        ]) ?>
    </section>
</div>
