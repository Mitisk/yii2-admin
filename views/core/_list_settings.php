<?php
use yii\helpers\Html;
use Mitisk\Yii2Admin\core\components\ListColumns;

/** @var \Mitisk\Yii2Admin\core\components\ListViews $views */
$dialog = static function (string $id, string $title, string $size = ''): void { ?>
    <div class="modal fade rl-modal" id="<?= $id ?>" tabindex="-1" aria-labelledby="<?= $id ?>-title" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable <?= $size ?>">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 id="<?= $id ?>-title"><?= Html::encode($title) ?></h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Закрыть"></button>
                </div>
<?php };
$nameField = static function (?array $item) use ($views): void { ?>
    <label class="rl-field">Название
        <?= Html::textInput('name', $item['name'] ?? '', ['maxlength' => 80, 'required' => true,
            'pattern' => '.*\S.*', 'placeholder' => 'Например, «На проверке»']) ?>
    </label>
    <?php if ($views->canShare()) : ?>
        <label class="rl-check"><?= Html::checkbox('shared', !empty($item['shared'])) ?> Общее для всех, у кого есть доступ к разделу</label>
    <?php endif ?>
<?php };
$dialog('rl-save', 'Сохранить представление'); ?>
<div class="modal-body">
    <?= Html::beginForm($settingsUrl, 'post', ['class' => 'rl-stack']) ?>
    <p>Сохранятся применённые фильтры, поиск, сортировка, размер страницы и настройки колонок.</p>
    <?php $nameField(null); ?>
    <button class="tf-button" name="operation" value="create">Сохранить</button>
    <?= Html::endForm() ?>
</div></div></div></div>

<?php $dialog('rl-views', $active['name'] ?? 'Все записи'); ?>
<div class="modal-body rl-stack">
    <?php if ($views->owned()) : ?>
        <?= Html::beginForm($settingsUrl, 'post', ['class' => 'rl-stack']) ?>
        <?php $nameField($active); ?>
        <div class="rl-tools">
            <button class="rl-btn" name="operation" value="rename">Изменить название и доступ</button>
            <button class="rl-btn rl-accent" name="operation" value="update" data-ask="Заменить фильтры и колонки этого представления текущими настройками?">Обновить вид</button>
        </div>
        <?= Html::endForm() ?>
    <?php elseif ($active) : ?>
        <p>Общее представление. Изменения колонок видны только вам. Сохраните копию, чтобы изменить фильтры.</p>
    <?php endif ?>
    <?= Html::beginForm($settingsUrl, 'post', ['class' => 'rl-stack']) ?>
    <?php if ($views->id === $views->defaultId) : ?>
        <p><i class="icon-star"></i> Открывается по умолчанию</p>
    <?php else : ?>
        <button class="rl-btn" name="operation" value="default"><i class="icon-star"></i> Сделать основным для меня</button>
    <?php endif ?>
    <button class="rl-btn" name="operation" value="dashboard" data-ask="Заменить виджет раздела на вашей главной странице?"><i class="icon-home"></i> Вывести на главную</button>
    <?php if ($views->owned()) : ?>
        <button class="rl-btn rl-danger" name="operation" value="delete" data-ask="Удалить представление? Сами записи сохранятся."><i class="icon-trash-2"></i> Удалить представление</button>
    <?php endif ?>
    <?= Html::endForm() ?>
</div></div></div></div>

<?php $dialog('rl-columns', 'Настройки таблицы', 'modal-lg'); ?>
<div class="modal-body">
    <?= Html::beginForm($settingsUrl, 'post', ['id' => 'rl-layout', 'class' => 'rl-stack']) ?>
    <p>Настройки действуют только для вас в этом представлении. Перетащите колонку за маркер или используйте стрелки. Закреплённые колонки идут первыми.</p>
    <p>Ширину можно менять прямо в таблице. Потяните за правый край заголовка или дважды щёлкните по нему для автоматической ширины.</p>
    <div class="rl-tools">
        <label class="rl-check"><?= Html::checkbox('layout[compact]', $views->layout['compact'], ['uncheck' => 0]) ?> Компактные строки</label>
        <label class="rl-check"><?= Html::checkbox('layout[cards]', $views->layout['cards'], ['uncheck' => 0]) ?> Карточки на телефоне</label>
    </div>
    <div class="rl-column-list">
    <?php foreach ($views->layout['columns'] as $name => $config) :
        $label = $views->labels[$name];
        $key = 'layout[columns][' . $name . ']'; ?>
        <div class="rl-column">
            <span class="rl-grip" aria-hidden="true"><i class="fas fa-grip-vertical"></i></span>
            <label class="rl-check">
                <?= Html::hiddenInput($key . '[hidden]', '1') ?>
                <?= Html::checkbox($key . '[hidden]', !$config['hidden'], ['value' => '0', 'class' => 'rl-visible']) ?>
                <?= Html::encode($label) ?>
            </label>
            <label class="rl-width">
                <?= Html::input('number', $key . '[width]', $config['width'] ?: null,
                    ['min' => ListColumns::MIN_WIDTH, 'max' => ListColumns::MAX_WIDTH, 'placeholder' => 'Авто', 'aria-label' => 'Ширина в пикселях — ' . $label]) ?> px
            </label>
            <label class="rl-pin" title="Закрепить слева">
                <?= Html::checkbox($key . '[pinned]', $config['pinned'], ['aria-label' => 'Закрепить — ' . $label]) ?>
                <i class="fas fa-thumbtack"></i>
            </label>
            <div class="rl-move">
                <button type="button" class="rl-btn" data-move="up" aria-label="Выше"><i class="icon-chevron-up"></i></button>
                <button type="button" class="rl-btn" data-move="down" aria-label="Ниже"><i class="icon-chevron-down"></i></button>
            </div>
        </div>
    <?php endforeach ?>
    </div>
    <p role="alert" hidden class="rl-error">Оставьте хотя бы одну видимую колонку.</p>
    <?= Html::endForm() ?>
</div>
<div class="modal-footer">
    <button class="rl-btn" form="rl-layout" name="operation" value="reset" formnovalidate>Сбросить</button>
    <button class="tf-button" form="rl-layout" name="operation" value="layout">Применить</button>
</div></div></div></div>
