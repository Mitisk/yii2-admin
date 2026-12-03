<?php

use Mitisk\Yii2Admin\assets\SeoAsset;
use yii\helpers\Html;
use yii\widgets\ActiveForm;

/** @var yii\web\View $this */
/** @var Mitisk\Yii2Admin\models\SeoRule $model */

SeoAsset::register($this);
$form = ActiveForm::begin([
    'id' => 'seo-rule-form',
    'options' => ['class' => 'seo-page seo-editor', 'data-seo-editor' => true],
    'fieldConfig' => [
        'template' => "{label}\n{input}\n{hint}\n{error}",
        'options' => ['class' => 'seo-field'],
        'hintOptions' => ['class' => 'seo-field-hint'],
        'errorOptions' => ['class' => 'seo-field-error'],
    ],
]);
?>

<div class="seo-editor-layout">
    <div class="seo-editor-fields">
        <section class="seo-card" aria-labelledby="seo-target-heading">
            <h2 id="seo-target-heading">Область действия</h2>
            <?= $form->field($model, 'pattern')->textInput([
                'maxlength' => true, 'placeholder' => '^/catalog/.* или #^/news/\d+#',
                'spellcheck' => 'false', 'class' => 'form-control seo-pattern-input', 'dir' => 'ltr',
            ])->hint('Регулярное выражение для пути и параметров URL. Пример для одной страницы <code>^/about$</code>.') ?>

            <div class="seo-field-pair">
                <?= $form->field($model, 'priority')->input('number')
                    ->hint('Побеждает больший приоритет. При равенстве применяется правило с меньшим ID.') ?>
                <?= $form->field($model, 'is_active', ['options' => ['class' => 'seo-field seo-active-field']])->checkbox() ?>
            </div>
        </section>

        <section class="seo-card" aria-labelledby="seo-tags-heading">
            <h2 id="seo-tags-heading">Мета-теги поиска</h2>
            <?= $form->field($model, 'title')->textInput([
                'maxlength' => true, 'placeholder' => '{category_name} — каталог', 'data-seo-field' => 'title',
            ])->hint('Код сайта может подставлять значения переменных вида <code>{category_name}</code>.') ?>
            <?= $form->field($model, 'description')->textarea(['rows' => 3, 'data-seo-field' => 'description']) ?>
            <?= $form->field($model, 'keywords')->textInput(['maxlength' => true]) ?>
            <?= $form->field($model, 'robots')->textInput([
                'maxlength' => true, 'placeholder' => 'index, follow', 'data-seo-field' => 'robots',
            ]) ?>
            <div class="seo-robots-options" aria-label="Быстрые значения Robots">
                <?= Html::button('Разрешить индексацию', ['class' => 'seo-button seo-button--small', 'data-seo-robots' => 'index, follow']) ?>
                <?= Html::button('Закрыть от индексации', ['class' => 'seo-button seo-button--small', 'data-seo-robots' => 'noindex, follow']) ?>
            </div>
        </section>

        <section class="seo-card" aria-labelledby="seo-og-heading">
            <h2 id="seo-og-heading">Open Graph</h2>
            <p class="seo-note">Пустые OG-заголовок и описание берутся из мета-тегов поиска.</p>
            <?= $form->field($model, 'og_title')->textInput(['maxlength' => true, 'data-seo-field' => 'og-title']) ?>
            <?= $form->field($model, 'og_description')->textarea(['rows' => 3, 'data-seo-field' => 'og-description']) ?>
            <?= $form->field($model, 'og_image')->textInput([
                'maxlength' => true, 'placeholder' => 'https://example.com/image.jpg',
                'data-seo-field' => 'og-image', 'inputmode' => 'url', 'dir' => 'ltr',
            ]) ?>
        </section>
    </div>

    <aside class="seo-preview" aria-labelledby="seo-preview-heading">
        <section class="seo-card">
            <h2 id="seo-preview-heading">Предпросмотр</h2>
            <div class="seo-preview-group">
                <h3>Поисковый сниппет</h3>
                <div class="seo-preview-box seo-search-preview">
                    <span class="seo-preview-url"><?= Html::encode(Yii::$app->request->hostName) ?></span>
                    <strong data-seo-text="title"><?= Html::encode($model->title ?: 'Заголовок страницы') ?></strong>
                    <p data-seo-text="description"><?= Html::encode($model->description ?: 'Здесь появится описание.') ?></p>
                </div>
                <div class="seo-preview-meta">
                    <span>Title <strong data-seo-count="title"><?= mb_strlen((string)$model->title) ?></strong> симв.</span>
                    <span>Description <strong data-seo-count="description"><?= mb_strlen((string)$model->description) ?></strong> симв.</span>
                </div>
                <p class="seo-feedback" data-seo-noindex <?= preg_match('/\bnoindex\b/i', (string)$model->robots) ? '' : 'hidden' ?>>Правило задаёт <code>noindex</code> для этого URL.</p>
            </div>

            <div class="seo-preview-group">
                <h3>Карточка ссылки</h3>
                <div class="seo-preview-box seo-share-preview">
                    <span class="seo-preview-url"><?= Html::encode(Yii::$app->request->hostName) ?></span>
                    <strong data-seo-text="og-title"><?= Html::encode($model->og_title ?: ($model->title ?: 'Заголовок ссылки')) ?></strong>
                    <p data-seo-text="og-description"><?= Html::encode($model->og_description ?: ($model->description ?: 'Здесь появится описание ссылки.')) ?></p>
                </div>
                <p class="seo-preview-meta" data-seo-image <?= $model->og_image ? '' : 'hidden' ?>>Изображение <code><?= Html::encode($model->og_image) ?></code></p>
            </div>
        </section>
    </aside>
</div>

<div class="seo-editor-actions">
    <?= Html::submitButton('Сохранить правило', ['class' => 'seo-button seo-button--primary']) ?>
    <?= Html::a('К списку', ['index'], ['class' => 'seo-button']) ?>
</div>

<?php ActiveForm::end(); ?>
