<?php
/**
 * Editor partial for the component update form (step 2) — tabs and canvas.
 *
 * @category View
 * @package  Mitisk\Yii2Admin
 * @author   Mitisk <admin@example.com>
 * @license  MIT https://opensource.org/licenses/MIT
 * @link     https://github.com/mitisk/yii2-admin
 *
 * @var \yii\web\View                                $this
 * @var \Mitisk\Yii2Admin\models\AdminModel          $model
 * @var \Mitisk\Yii2Admin\models\AdminModelInfo|null $info
 * @var \yii\widgets\ActiveForm                      $form
 * @var string                                       $host
 * @var array                                        $allColumnsNames
 * @var array                                        $effectiveLabels
 * @var array                                        $dropdownItems
 * @var array                                        $requiredColumns
 *
 * @php 8.0
 */

use Mitisk\Yii2Admin\assets\TrumbowygAsset;
use yii\helpers\ArrayHelper;
use yii\helpers\Html;

TrumbowygAsset::register($this);

// Лейблы из холста (высший приоритет для Grid-колонок)
$canvasLabels = [];
if ($model->data) {
    foreach (json_decode($model->data, true) ?: [] as $item) {
        if (!empty($item['name']) && !empty($item['label'])) {
            $canvasLabels[$item['name']] = $item['label'];
        }
    }
}
?>

<?php /* Заголовок страницы */ ?>
<div class="comp-page-header wg-box mb-16">
    <div>
        <div class="body-title-2" style="color:#64748b;font-size:13px;margin-bottom:2px;">Компонент</div>
        <h4><?php echo Html::encode($model->name) ?></h4>
    </div>
    <button class="tf-button js-check-to-save" type="submit">
        <i class="fas fa-save me-1"></i> Сохранить
    </button>
</div>

<?php /* Вкладки */ ?>
<ul class="nav comp-nav-tabs" id="compTabs" role="tablist">
    <li class="nav-item" role="presentation">
        <button class="nav-link" id="tab-general-btn" data-bs-toggle="tab"
                data-bs-target="#tab-general" type="button" role="tab">
            <i class="fas fa-cog me-1"></i> Основные
        </button>
    </li>
    <li class="nav-item" role="presentation">
        <button class="nav-link" id="tab-grid-btn" data-bs-toggle="tab"
                data-bs-target="#tab-grid" type="button" role="tab">
            <i class="fas fa-table me-1"></i> Таблица (Grid)
        </button>
    </li>
    <li class="nav-item" role="presentation">
        <button class="nav-link" id="tab-links-btn" data-bs-toggle="tab"
                data-bs-target="#tab-links" type="button" role="tab">
            <i class="fas fa-link me-1"></i> Ссылки
        </button>
    </li>
    <li class="nav-item" role="presentation">
        <button class="nav-link active" id="tab-canvas-btn" data-bs-toggle="tab"
                data-bs-target="#tab-canvas" type="button" role="tab">
            <i class="fas fa-paint-brush me-1"></i> Визуальный холст
        </button>
    </li>
    <li class="nav-item" role="presentation">
        <button class="nav-link" id="tab-instruction-btn" data-bs-toggle="tab"
                data-bs-target="#tab-instruction" type="button" role="tab">
            <i class="fas fa-book-open me-1"></i> Инструкция
        </button>
    </li>
    <?php
    // Проверка и экспорт считаются по сохранённому состоянию компонента
    $doctorReport = \Mitisk\Yii2Admin\components\ComponentDoctor::check($model);
    $doctorErrors = \Mitisk\Yii2Admin\components\ComponentDoctor::problemCount($doctorReport, 'error');
    $doctorWarnings = \Mitisk\Yii2Admin\components\ComponentDoctor::problemCount($doctorReport, 'warning');
    $doctorPlural = static function (int $n, string $one, string $few, string $many): string {
        $mod10 = $n % 10;
        $mod100 = $n % 100;
        if ($mod10 === 1 && $mod100 !== 11) {
            return $n . ' ' . $one;
        }
        return $n . ' ' . ($mod10 >= 2 && $mod10 <= 4 && ($mod100 < 12 || $mod100 > 14) ? $few : $many);
    };
    ?>
    <li class="nav-item" role="presentation">
        <button class="nav-link" id="tab-doctor-btn" data-bs-toggle="tab"
                data-bs-target="#tab-doctor" type="button" role="tab">
            <i class="fas fa-stethoscope me-1"></i> Проверка
            <?php if ($doctorErrors > 0) : ?>
                <span class="cd-count cd-count--error" title="Ошибок: <?= $doctorErrors ?>"><?= $doctorErrors ?></span>
            <?php elseif ($doctorWarnings > 0) : ?>
                <span class="cd-count cd-count--warning" title="Замечаний: <?= $doctorWarnings ?>"><?= $doctorWarnings ?></span>
            <?php else : ?>
                <span class="cd-count cd-count--ok" title="Замечаний нет"><i class="fas fa-check"></i></span>
            <?php endif; ?>
        </button>
    </li>
    <li class="nav-item" role="presentation">
        <button class="nav-link" id="tab-export-btn" data-bs-toggle="tab"
                data-bs-target="#tab-export" type="button" role="tab">
            <i class="fas fa-file-code me-1"></i> Миграция
        </button>
    </li>
</ul>

<div class="tab-content comp-tab-content" id="compTabContent">

    <?php /* ─── TAB: Основные ─────────────────────────────── */ ?>
    <div class="tab-pane fade" id="tab-general" role="tabpanel">

        <div class="wg-box mb-20">
            <h4>Базовые настройки</h4>

            <div class="row" style="flex-wrap:wrap;gap:0;">
                <fieldset class="col-md-6 name pe-md-2 mb-20">
<?php
echo $form->field($model, 'name')
    ->textInput(['maxlength' => 255])
    ->label('Название <span class="tf-color-1">*</span>');
?>
                </fieldset>
                <fieldset class="col-md-6 name ps-md-2 mb-20">
<?php
$tpl = '{label}<div class="input-group">{prefix}{input}{copy}</div>{error}';
$pfx = '<span class="input-group-text" style="font-size:13px;padding-right:0;">'
    . Html::encode($host) . '/admin/</span>';
$cpy = '<div class="box-coppy"><div class="coppy-content" style="display:none">'
    . Html::encode($host) . '/admin/' . Html::encode($model->alias)
    . '</div><i class="icon-copy button-coppy"></i></div>';
echo $form->field(
    $model,
    'alias',
    [
        'template'     => $tpl,
        'parts'        => ['{prefix}' => $pfx, '{copy}' => $cpy],
        'labelOptions' => ['class' => 'body-title mb-10'],
    ]
)->textInput(
    [
        'maxlength' => 255,
        'class'     => 'form-control',
        'style'     => 'padding-left:2px',
    ]
)->label('URL-адрес (Slug)');
?>
                </fieldset>
            </div>

            <fieldset class="name">
<?php
echo $form->field($model, 'model_class')
    ->textInput(
        [
            'maxlength'   => 255,
            'placeholder' => 'Например: app\models\Product',
        ]
    )
    ->label('Путь к классу модели (Namespace)')
    ->hint(
        'Укажите полный путь к Active Record классу,'
        . ' который будет управлять данными.'
    );
?>
            </fieldset>

            <fieldset class="name">
<?php
echo $form->field($model, 'file_path')
    ->textInput(
        [
            'maxlength'   => 255,
            'placeholder' => 'Например: /web/items/',
        ]
    )
    ->label('Путь для файлов на сервере')
    ->hint(
        '<i class="fas fa-info-circle me-1"></i>'
        . 'Если указан — файлы этого компонента будут'
        . ' сохраняться и отдаваться по этому пути'
        . ' вместо глобального хранилища (S3/FTP).'
    );
?>
            </fieldset>
        </div>

        <?php if ($allColumnsNames) : ?>

        <div class="wg-box mb-20">
            <h4>Настройка администрирования</h4>

            <div class="flex gap10 mb-20">
                <?php echo Html::activeCheckbox($model, 'can_create', ['class' => 'total-checkbox']) ?>
                <label for="<?php echo Html::getInputId($model, 'can_create') ?>" class="body-text">
                    Показывать кнопку «Добавить»
                </label>
            </div>

            <div class="flex gap10 mb-24">
                <?php echo Html::activeCheckbox($model, 'non_encode', ['class' => 'total-checkbox']) ?>
                <label for="<?php echo Html::getInputId($model, 'non_encode') ?>" class="body-text">
                    Разрешить HTML-код в ячейках
                </label>
            </div>

            <fieldset class="select">
            <?php
            echo $form->field($model, 'admin_label')
                ->dropDownList($dropdownItems, ['class' => 'tom-select'])
                ->label('Основной заголовок записи');
            ?>
            </fieldset>
            <div class="block-warning type-main w-full">
                <i class="icon-alert-octagon"></i>
                <div class="body-title-2">Это поле, которое будет ссылкой на редактирование или отображаться в Select2 при связях.</div>
            </div>
        </div>

        <?php endif; ?>
    </div>
    <?php /* ─── /TAB: Основные ───────────────────────────── */ ?>

    <?php /* ─── TAB: Таблица (Grid) ──────────────────────── */ ?>
    <div class="tab-pane fade" id="tab-grid" role="tabpanel">

        <?php if ($allColumnsNames) : ?>

        <?php if ($model->hasAttribute('can_export')) : ?>
            <div class="wg-box mb-20">
                <h4>Экспорт</h4>
                <?= $form->field($model, 'can_export', ['template' => "{input}\n{hint}\n{error}"])
                    ->checkbox()->hint('Выгружает видимые колонки всех записей по текущим фильтрам.') ?>
                <?php if (!\Mitisk\Yii2Admin\core\components\XlsxExporter::isAvailable()) : ?>
                    <?= Html::a('Установить библиотеку OpenSpout', ['/admin/components/index', '#' => 'component-xlsx-title']) ?>
                <?php endif; ?>
            </div>
        <?php endif; ?>

        <?php if ($model->hasAttribute('search_fields') && $modelInstance instanceof \yii\db\ActiveRecord) : ?>
            <?php
            $searchFields = $model->getSearchFields();
            $this->registerJs(<<<'JS'
                (() => {
                    const box = document.getElementById('component-search-fields');
                    const refresh = () => {
                        const count = Array.from(box.querySelectorAll('select')).filter(field => field.value).length;
                        box.querySelector('[data-search-count]').textContent = count ? 'выбрано полей ' + count : 'все поля';
                    };
                    box.addEventListener('change', refresh);
                    refresh();
                })();
            JS);
            ?>
            <details id="component-search-fields" class="wg-box mb-20" <?= $model->hasErrors('search_fields') ? 'open' : '' ?>>
                <summary class="body-title">Поиск по записям · <span data-search-count aria-live="polite"></span></summary>
                <p class="body-text mt-10 mb-10">Выберите режим для каждого нужного поля. Если оставить все поля пустыми, поиск по подстроке охватит все столбцы. Эти же правила действуют при экспорте.</p>
                <?= \yii\helpers\Html::error($model, 'search_fields') ?>
                <div class="row">
                    <?php foreach (array_intersect_key($dropdownItems, $modelInstance::getTableSchema()->columns) as $name => $label) : ?>
                        <div class="col-md-6 mb-15">
                            <?= \yii\helpers\Html::label(\yii\helpers\Html::encode($label), 'search-field-' . $name, ['class' => 'body-title mb-10']) ?>
                            <?= \yii\helpers\Html::dropDownList($model->formName() . '[search_fields][' . $name . ']',
                                $searchFields[$name] ?? '', ['' => 'Не выбрано'] + $model::SEARCH_MODES,
                                ['id' => 'search-field-' . $name, 'class' => 'tom-select']) ?>
                        </div>
                    <?php endforeach; ?>
                </div>
            </details>
        <?php endif ?>

        <?php if ($model->hasAttribute('default_page_size')) : ?>
            <div class="wg-box mb-20">
                <h4>Пагинация</h4>
                <div class="col-md-6">
                    <?= $form->field($model, 'default_page_size')->dropDownList(
                        \Mitisk\Yii2Admin\core\components\ListPageSize::OPTIONS,
                        ['class' => 'tom-select']
                    )->hint('Используется, пока пользователь не выберет свой размер страницы в списке.') ?>
                </div>
            </div>
        <?php endif ?>

        <div class="wg-box mb-20">
            <h4>Сортировка по умолчанию</h4>
            <div class="row" style="flex-wrap:wrap;">
                <fieldset class="select flex-grow col-md-6 pe-md-2">
                    <label class="body-title mb-10">По какому полю сортировать</label>
                    <?php
                    echo $form->field(
                        $model,
                        'default_sort_attribute',
                        ['template' => '{input}{error}']
                    )->dropDownList(
                        ArrayHelper::merge(
                            ['' => '--- По умолчанию (PK) ---'],
                            $dropdownItems
                        ),
                        ['class' => 'tom-select']
                    );
                    ?>
                </fieldset>
                <fieldset class="select flex-grow col-md-6 ps-md-2">
                    <label class="body-title mb-10">Направление</label>
                    <?php
                    echo $form->field(
                        $model,
                        'default_sort_direction',
                        ['template' => '{input}{error}']
                    )->dropDownList(
                        [
                            SORT_ASC  => 'По возрастанию (А → Я / 0 → 9)',
                            SORT_DESC => 'По убыванию (Я → А / 9 → 0)',
                        ],
                        ['class' => 'tom-select']
                    );
                    ?>
                </fieldset>
            </div>
            <div class="block-warning type-main w-full mt-10">
                <i class="icon-alert-octagon"></i>
                <div class="body-title-2">Если поле не выбрано, сортировка будет по Первичному ключу (ID) по убыванию.</div>
            </div>
        </div>

        <div class="wg-box mb-20">
            <h4>
                <i class="fas fa-columns text-secondary me-2"></i>Колонки таблицы
            </h4>
            <div class="grid-column-list js-gc-sortable">
                <?php foreach ((array)$model->list as $key => $columnData) : ?>
                    <?php if (!ArrayHelper::getValue($columnData, 'name')) : ?>
                        <?php continue; ?>
                    <?php endif; ?>
                    <?php
                    $isLinkSlot = is_string($key)
                        && strncmp($key, 'admin_link_', 11) === 0;
                    ?>
                    <?php if ($isLinkSlot) : ?>
                        <?php echo $this->render(
                            '_list_item_link_slot',
                            [
                                'model'      => $model,
                                'column'     => $key,
                                'columnData' => $columnData,
                            ]
                        ) ?>
                        <?php continue; ?>
                    <?php endif; ?>
                    <?php
                    $label = $canvasLabels[$key]
                        ?? $effectiveLabels[$key]
                        ?? ArrayHelper::getValue($columnData, 'name');
                    echo $this->render(
                        '_list_item',
                        [
                            'model'           => $model,
                            'column'          => $key,
                            'columnData'      => $columnData,
                            'requiredColumns' => $requiredColumns,
                            'name'            => $label,
                        ]
                    );
                    ?>
                <?php endforeach; ?>
            </div>
            <button type="button"
                    class="tf-button style-2 mt-10 js-link-slot-add">
                <i class="icon-plus"></i> Добавить колонку для ссылок
            </button>
        </div>

        <div class="wg-box mb-20" id="link-slots-box">
            <h4>
                <i class="fas fa-link text-secondary me-2"></i>Пул ссылок
            </h4>
            <p class="body-text" style="font-size:13px;color:#64748b;">
                Перетаскивайте ссылки из пула ниже в drop-зону нужного слота
                в списке колонок выше. Слоты участвуют в общей сортировке
                колонок таблицы наравне с остальными полями.
            </p>
            <div id="links-pool" class="links-pool"></div>
        </div>

        <?php endif; ?>
    </div>
    <?php /* ─── /TAB: Таблица (Grid) ────────────────────── */ ?>

    <?php /* ─── TAB: Ссылки ──────────────────────────────── */ ?>
    <?php require __DIR__ . '/_update_links.php' ?>
    <?php /* ─── /TAB: Ссылки ─────────────────────────────── */ ?>

    <?php /* ─── TAB: Визуальный холст ───────────────────── */ ?>
    <div class="tab-pane fade show active" id="tab-canvas" role="tabpanel">

        <?php if ($allColumnsNames) : ?>
        <div class="canvas-layout">

            <?php /* Сайдбар с доступными полями */ ?>
            <div class="canvas-sidebar">
                <h6 style="font-weight:700;margin-bottom:6px;">
                    <i class="fas fa-database text-secondary me-1"></i> Поля модели
                </h6>
                <p class="body-text" style="font-size:13px;color:#64748b;margin-bottom:10px;line-height:1.3;">
                    Каждое поле можно использовать один раз. Перетащите на холст.
                </p>
                <div id="canvas-available-fields" class="canvas-fields-list"></div>

                <?php if (!empty($allPublicAttributesForJs)) : ?>
                <div class="canvas-section-title">Публичные свойства</div>
                <p class="body-text" style="font-size:13px;color:#64748b;margin-bottom:10px;line-height:1.3;">
                    Виртуальные атрибуты модели.
                </p>
                <div id="canvas-public-fields" class="canvas-fields-list"></div>
                <?php endif; ?>

                <div class="canvas-section-title">
                    <i class="fas fa-link me-1"></i> Ссылки-кнопки
                </div>
                <p class="body-text" style="font-size:13px;color:#64748b;margin-bottom:10px;line-height:1.3;">
                    Перетащите, чтобы разместить кнопку в форме.
                    Добавляйте новые во вкладке «Ссылки».
                </p>
                <div id="canvas-link-fields" class="canvas-fields-list"></div>

                <div class="canvas-section-title">Оформление и макет</div>
                <p class="body-text" style="font-size:13px;color:#64748b;margin-bottom:10px;line-height:1.3;">
                    Визуальные блоки, можно использовать многократно.
                </p>
                <div id="canvas-content-fields" class="canvas-fields-list">
                    <div class="canvas-field-pill" data-type="header" data-is-content="true">
                        <i class="fas fa-grip-vertical drag-icon"></i>
                        <span><i class="fas fa-heading text-secondary me-1"></i> Заголовок</span>
                    </div>
                    <div class="canvas-field-pill" data-type="paragraph" data-is-content="true">
                        <i class="fas fa-grip-vertical drag-icon"></i>
                        <span><i class="fas fa-align-left text-secondary me-1"></i> Абзац текста</span>
                    </div>
                    <div class="canvas-field-pill" data-type="divider" data-is-content="true">
                        <i class="fas fa-grip-vertical drag-icon"></i>
                        <span><i class="fas fa-minus text-secondary me-1"></i> Разделитель (HR)</span>
                    </div>
                </div>
            </div>

            <?php /* Основная область холста */ ?>
            <div>
                <div class="canvas-head mb-16">
                    <div class="canvas-head__text">
                        <div class="body-title" style="font-size:16px;">Холст формы редактирования</div>
                        <div class="body-text" style="font-size:13px;color:#64748b;">
                            Кликните поле — откроются настройки ширины и параметров
                        </div>
                    </div>
                    <div class="canvas-head__tools">
                        <button type="button" class="tf-button style-2" onclick="canvasAutoBuild()">
                            <i class="fas fa-magic me-1"></i> Собрать автоматически
                        </button>
                        <button type="button" class="tf-button style-2" onclick="canvasPreview()">
                            <i class="fas fa-eye me-1"></i> Предпросмотр
                        </button>
                        <button type="button" class="tf-button style-2" onclick="canvasClear()">
                            <i class="fas fa-trash-alt me-1"></i> Очистить
                        </button>
                    </div>
                </div>

                <div id="form-canvas" class="canvas-drop-area">
                    <div class="canvas-empty-state" id="canvas-empty">
                        <i class="fas fa-layer-group"></i>
                        <div class="body-title" style="font-size:16px;">Холст пуст</div>
                        <div class="body-text" style="font-size:14px;">Перетащите поля из колонки слева</div>
                    </div>
                </div>
            </div>

        </div>
        <?php else: ?>
        <div class="wg-box mb-20">
            <div class="block-warning type-main w-full">
                <i class="icon-alert-octagon"></i>
                <div class="body-title-2">Сначала укажите класс модели на вкладке «Основные» и сохраните.</div>
            </div>
        </div>
        <?php endif; ?>

        <?php echo $form->field($model, 'data')->hiddenInput()->label(false) ?>
    </div>
    <?php /* ─── /TAB: Визуальный холст ─────────────────── */ ?>

    <?php /* ─── TAB: Инструкция ──────────────────────────── */ ?>
    <div class="tab-pane fade" id="tab-instruction" role="tabpanel">
        <div class="wg-box mb-20">
            <h4>
                <i class="fas fa-book-open text-secondary me-2"></i>
                Инструкция для контент-менеджеров
            </h4>
            <p class="body-text mb-20" style="font-size:14px;color:#64748b;">
                Напишите здесь инструкции, правила заполнения или особенности
                работы с этой сущностью. Они будут отображаться для
                пользователей над списком записей.
            </p>
            <fieldset class="name">
                <label class="body-title mb-10">
                    Текст инструкции
                    <span class="body-text">(поддерживается HTML)</span>
                </label>
                <textarea id="instruction-content"
                          name="AdminModelInfo[content]"
                          rows="12" class="form-control"
                          placeholder="Например: При добавлении новости..."
                ><?php
                    echo Html::encode($info->content ?? '');
                ?></textarea>
            </fieldset>
        </div>
    </div>
    <?php /* ─── /TAB: Инструкция ─────────────────────────── */ ?>

    <?php /* ─── TAB: Проверка ─────────────────────────────── */ ?>
    <div class="tab-pane fade" id="tab-doctor" role="tabpanel">
        <div class="wg-box cd-box">
            <div class="cd-head">
                <div>
                    <h5>Проверка компонента</h5>
                    <div class="body-text">Настройки раздела сверены с моделью <code><?= Html::encode((string)$model->model_class) ?></code>. Проверяется сохранённое состояние: после правок нажмите «Сохранить».</div>
                </div>
                <div class="cd-summary">
                    <span class="cd-pill cd-pill--error<?= $doctorErrors ? '' : ' is-zero' ?>"><?= $doctorPlural($doctorErrors, 'ошибка', 'ошибки', 'ошибок') ?></span>
                    <span class="cd-pill cd-pill--warning<?= $doctorWarnings ? '' : ' is-zero' ?>"><?= $doctorPlural($doctorWarnings, 'замечание', 'замечания', 'замечаний') ?></span>
                </div>
            </div>
            <ul class="cd-list">
                <?php foreach ($doctorReport as $finding) : ?>
                    <li class="cd-item cd-item--<?= $finding['level'] ?>">
                        <span class="cd-item__mark" aria-hidden="true">
                            <i class="fas <?= $finding['level'] === 'error' ? 'fa-times' : ($finding['level'] === 'warning' ? 'fa-exclamation' : 'fa-check') ?>"></i>
                        </span>
                        <div>
                            <div class="cd-item__title"><?= Html::encode($finding['title']) ?></div>
                            <div class="cd-item__text"><?= Html::encode($finding['text']) ?></div>
                        </div>
                    </li>
                <?php endforeach; ?>
            </ul>
        </div>
    </div>
    <?php /* ─── /TAB: Проверка ────────────────────────────── */ ?>

    <?php /* ─── TAB: Миграция ─────────────────────────────── */ ?>
    <div class="tab-pane fade" id="tab-export" role="tabpanel">
        <div class="wg-box cd-box">
            <div class="cd-head">
                <div>
                    <h5>Миграция с настройками раздела</h5>
                    <div class="body-text">Раздел настроен в редакторе — перенесите его на другие окружения миграцией. Сохраните код в папку <code>migrations/</code> проекта под именем класса и выполните <code>php yii migrate</code>. В коде — сохранённое состояние компонента.</div>
                </div>
                <button type="button" class="tf-button style-1" id="cd-copy" data-done="Скопировано">
                    <i class="fas fa-copy me-1"></i> <span>Скопировать</span>
                </button>
            </div>
            <textarea class="cd-code" id="cd-code" readonly spellcheck="false" rows="24" aria-label="Код миграции"><?= Html::encode(\Mitisk\Yii2Admin\components\ComponentExporter::migration($model)) ?></textarea>
        </div>
    </div>
    <?php /* ─── /TAB: Миграция ────────────────────────────── */ ?>

</div>
<?php /* ─── /tab-content ─────────────────────────────── */ ?>
<?php
// Кнопка «Скопировать» на вкладке «Миграция»
$this->registerJs(<<<'JS'
(function () {
    var button = document.getElementById('cd-copy');
    var code = document.getElementById('cd-code');
    if (!button || !code) { return; }
    button.addEventListener('click', function () {
        var label = button.querySelector('span');
        var text = label.textContent;
        var done = function () {
            label.textContent = button.getAttribute('data-done');
            setTimeout(function () { label.textContent = text; }, 1500);
        };
        if (navigator.clipboard && navigator.clipboard.writeText) {
            navigator.clipboard.writeText(code.value).then(done, function () { code.select(); });
        } else {
            code.select();
            try { document.execCommand('copy'); done(); } catch (e) {}
        }
    });
})();
JS);
?>

<?php
$this->registerJs(
    "
    // Grid columns sortable: init on items so each row is a movable element
    var \$gcItems = \$('.js-gc-sortable .list-draggable');
    if (\$gcItems.length && typeof \$gcItems.arrangeable === 'function') {
        \$gcItems.arrangeable({ dragSelector: '.drag-area' });
    }
    "
);
?>

<?php
$this->registerJs(
    "
    if (document.getElementById('instruction-content')) {
        \$('#instruction-content').trumbowyg({
            lang: 'ru',
            autogrow: true,
            btns: [
                ['undo', 'redo'],
                ['removeformat'],
                ['justifyLeft', 'justifyCenter', 'justifyRight', 'justifyFull'],
                ['unorderedList', 'orderedList'],
                ['strong', 'em', 'del'],
                ['link', 'insertImage'],
                ['formatting'],
                ['horizontalRule'],
                ['viewHTML'],
                ['fullscreen']
            ]
        });
    }
    "
);
?>

<?php /* Панель свойств (fixed, вне сетки форм) */ ?>
<div id="canvas-props-panel" class="canvas-props-panel">
    <div class="canvas-props-header">
        <h5 style="margin:0;font-weight:700;font-size:15px;">
            <i class="fas fa-sliders-h me-2 text-secondary"></i>Настройки поля
        </h5>
        <button type="button" class="btn-close" onclick="canvasCloseProps()"></button>
    </div>
    <div class="canvas-props-body">
        <input type="hidden" id="prop-id">

        <?php /* Ширина — общее для всех */ ?>
        <div class="prop-section">
            <h6><i class="fas fa-columns me-2"></i>Ширина в строке</h6>
            <select class="form-select form-select-sm" id="prop-width" onchange="canvasUpdateField()">
                <option value="100">100% (вся ширина)</option>
                <option value="50">50% (2 колонки)</option>
                <option value="33">33% (3 колонки)</option>
                <option value="25">25% (4 колонки)</option>
            </select>
        </div>

        <?php /* Настройки поля БД */ ?>
        <div id="props-db-group">
            <div class="mb-16">
                <label class="body-title mb-10" id="prop-db-name-label" style="font-size:12px;color:#64748b;text-transform:uppercase;">
                    Системное имя
                </label>
                <input type="text" class="form-control form-control-sm bg-light" id="prop-db-name" readonly>
            </div>

            <div class="mb-16">
                <label class="body-title mb-10">Лейбл (заголовок) <span class="tf-color-1">*</span></label>
                <input type="text" class="form-control form-control-sm" id="prop-label" oninput="canvasUpdateField()">
            </div>

            <div class="mb-16">
                <label class="body-title mb-10">Подсказка (Hint)</label>
                <input type="text" class="form-control form-control-sm" id="prop-hint"
                       placeholder="Отобразится под полем" oninput="canvasUpdateField()">
            </div>

            <div class="mb-16">
                <label class="body-title mb-10">Тип поля</label>
                <select class="form-select form-select-sm" id="prop-type"
                        onchange="canvasUpdateField(); canvasToggleSelectOpts();">
                    <option value="text">🔤 Строка</option>
                    <option value="textarea">📝 Текст</option>
                    <option value="html">📄 HTML-редактор</option>
                    <option value="visual">🎨 Визуальный редактор</option>
                    <option value="json">🧩 JSON-редактор</option>
                    <option value="select">📋 Выпадающий список</option>
                    <option value="file">🖼 Файл / Изображение</option>
                    <option value="image">✂️ Изображение с кадрированием</option>
                    <option value="date">📅 Дата / Время</option>
                    <option value="posted">✅ Чекбокс</option>
                    <option value="number">🔢 Число</option>
                    <option value="email">✉️ Email</option>
                    <option value="url">🔗 URL</option>
                    <option value="phone">📞 Телефон</option>
                    <option value="slug">🏷 Slug (ЧПУ)</option>
                    <option value="icon">⭐ Иконка</option>
                    <option value="hidden">🔒 Скрытое поле</option>
                    <option value="user">👤 Пользователь (User ID)</option>
                </select>
            </div>

            <div id="props-select-group" class="prop-section" style="display:none;background:#fffbeb;border-color:#fde68a;">
                <h6 style="color:#92400e;">Настройки Select</h6>
                <div class="mb-10">
                    <div class="flex gap10 mb-10">
                        <input class="total-checkbox" type="checkbox" id="prop-sel-multiple" onchange="canvasUpdateField()">
                        <label for="prop-sel-multiple" class="body-text">Множественный выбор</label>
                    </div>
                </div>
                <div class="mb-10">
                    <label class="body-title mb-10" style="font-size:12px;">Источник данных</label>
                    <select class="form-select form-select-sm mb-8" id="prop-sel-source-type" onchange="canvasToggleSelectOpts(); canvasUpdateField();">
                        <option value="method">Статический метод модели</option>
                        <option value="entity">Связь (ActiveQuery)</option>
                        <option value="enum">Перечисление (PHP enum)</option>
                    </select>
                    <select class="form-select form-select-sm" id="prop-sel-source-val" onchange="canvasUpdateField()">
                        <option value="">--- выберите метод ---</option>
                    </select>
                    <input type="text" class="form-control form-control-sm" id="prop-sel-source-enum"
                           placeholder="app\enums\Status" style="display:none;" onchange="canvasUpdateField()"
                           title="Полное имя backed enum: значение — value варианта, подпись — label() или имя варианта">
                </div>
                <div>
                    <label class="body-title mb-10" style="font-size:12px;">Метод для сохранения</label>
                    <select class="form-select form-select-sm" id="prop-sel-save-method" onchange="canvasUpdateField()">
                        <option value="">--- не нужен ---</option>
                    </select>
                </div>
            </div>

            <div class="flex gap10 mb-14">
                <input class="total-checkbox" type="checkbox" id="prop-required" onchange="canvasUpdateField()">
                <label for="prop-required" class="body-text">Обязательное поле (Required)</label>
            </div>
            <div class="flex gap10 mb-14">
                <input class="total-checkbox" type="checkbox" id="prop-readonly" onchange="canvasUpdateField()">
                <label for="prop-readonly" class="body-text">Только для чтения (Readonly)</label>
            </div>

            <div id="props-date-group" class="prop-section mb-14"
                 style="display:none;background:#f0fdf4;border-color:#86efac;">
                <h6 style="color:#166534;">
                    <i class="fas fa-clock me-2"></i>Настройки даты
                </h6>
                <div class="flex gap10">
                    <input class="total-checkbox" type="checkbox"
                           id="prop-with-time" onchange="canvasUpdateField()">
                    <label for="prop-with-time" class="body-text">
                        Показывать время (withTime)
                    </label>
                </div>
            </div>

            <div id="props-file-group" class="prop-section mb-14"
                 style="display:none;background:#eff6ff;border-color:#93c5fd;">
                <h6 style="color:#1e40af;">
                    <i class="fas fa-images me-2"></i>Настройки файла
                </h6>
                <div class="flex gap10">
                    <input class="total-checkbox" type="checkbox"
                           id="prop-file-multiple" onchange="canvasUpdateField()">
                    <label for="prop-file-multiple" class="body-text">
                        Множественная загрузка
                    </label>
                </div>
            </div>

            <div id="props-image-group" class="prop-section mb-14"
                 style="display:none;background:#eff6ff;border-color:#93c5fd;">
                <h6 style="color:#1e40af;">
                    <i class="fas fa-crop me-2"></i>Настройки изображения
                </h6>
                <label class="body-title mb-10" style="font-size:12px;">Формат кадрирования</label>
                <select class="form-select form-select-sm" id="prop-image-aspect"
                        onchange="canvasUpdateField()">
                    <option value="">Любой (свободное + пресеты в окне)</option>
                    <option value="1">Квадрат 1:1</option>
                    <option value="4/3">4:3</option>
                    <option value="3/2">3:2</option>
                    <option value="16/9">16:9</option>
                    <option value="3/4">Портрет 3:4</option>
                    <option value="2/3">Портрет 2:3</option>
                    <option value="9/16">Портрет 9:16</option>
                </select>
            </div>

            <div class="prop-section">
                <h6><i class="fas fa-users me-2"></i>Видимость (Роли)</h6>
                <p class="body-text" style="font-size:13px;margin-bottom:10px;">
                    Если ничего не выбрано — поле видно всем.
                </p>
                <div class="canvas-roles-grid" id="canvas-roles-grid"></div>
            </div>
        </div>

        <?php /* Настройки контентных блоков */ ?>
        <div id="props-content-group" style="display:none;">
            <div id="props-content-header-opts" class="mb-16">
                <label class="body-title mb-10">Тип заголовка</label>
                <select class="form-select form-select-sm" id="prop-content-tag" onchange="canvasUpdateField()">
                    <option value="h2">H2 (секция)</option>
                    <option value="h3">H3 (подсекция)</option>
                    <option value="h4">H4</option>
                    <option value="h1">H1 (главный)</option>
                </select>
            </div>
            <div id="props-content-text-opts" class="mb-16">
                <label class="body-title mb-10">Текст элемента</label>
                <textarea class="form-control form-control-sm" id="prop-content-text"
                          rows="3" oninput="canvasUpdateField()"></textarea>
            </div>
            <div id="props-content-divider-note" class="block-warning type-main w-full" style="display:none;">
                <i class="icon-alert-octagon"></i>
                <div class="body-title-2">Разделитель не имеет текстовых настроек. Выберите только ширину выше.</div>
            </div>
        </div>
    </div>
    <div class="canvas-props-footer">
        <button type="button" class="tf-button w-100" onclick="canvasCloseProps()">Готово</button>
    </div>
</div>

<?php /* Модалка предпросмотра формы */ ?>
<div class="modal fade" id="canvas-preview-modal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-fullscreen">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">
                    <i class="fas fa-eye me-2 text-secondary"></i>Предпросмотр формы
                </h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"
                        aria-label="Закрыть"></button>
            </div>
            <div class="modal-body" id="canvas-preview-body"></div>
        </div>
    </div>
</div>

<div class="bot">
    <div></div>
    <button class="tf-button w208 js-check-to-save" type="submit">Сохранить</button>
</div>
