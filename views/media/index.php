<?php

use Mitisk\Yii2Admin\assets\MediaLibraryAsset;
use Mitisk\Yii2Admin\components\MediaLibrary;
use Mitisk\Yii2Admin\components\MediaOperations;
use Mitisk\Yii2Admin\components\UploadPolicy;
use Mitisk\Yii2Admin\components\FileStorage;
use yii\helpers\Html;
use yii\helpers\Json;
use yii\helpers\Url;

/** @var yii\web\View $this */
/** @var bool $manage */

$picker = $picker ?? false;
if (!$picker) {
    $this->title = 'Медиабиблиотека';
    $this->params['breadcrumbs'][] = $this->title;
}
MediaLibraryAsset::register($this);
$outputs = array_intersect(UploadPolicy::FORMATS, MediaLibrary::IMAGE_TYPES);
$outputs = array_intersect_key($outputs, array_flip(UploadPolicy::extensions()));
$canEdit = $manage && $outputs;
if ($canEdit) {
    \Mitisk\Yii2Admin\assets\MediaEditorAsset::register($this);
}
$urls = [];
foreach (['browse', 'stats', 'folder', 'remove-folder', 'move', 'upload', 'usage', 'delete', 'source', 'image-copy', 'batch', 'scan', 'replace'] as $action) {
    $urls[$action] = Url::to(['/admin/media/' . $action]);
}
$limit = MediaLibrary::sizeLimit();
$extensions = UploadPolicy::extensions();
$maxCount = UploadPolicy::countLimit();
$storage = Yii::createObject(FileStorage::class);
?>
<div id="media-library" data-urls="<?= Html::encode(Json::encode($urls)) ?>" data-limit="<?= $limit ?>" data-max-count="<?= $maxCount ?>">
    <div class="ml-toolbar">
        <label class="ml-search">
            <i class="icon-search"></i>
            <input id="ml-search" type="search" placeholder="Поиск по имени файла" aria-label="Поиск по имени файла" maxlength="150">
        </label>
        <button id="ml-toggle" aria-expanded="false" aria-controls="ml-filters">
            <i class="icon-sliders"></i> Фильтры <span id="ml-filter-count" hidden></span>
        </button>
        <div class="ml-switch" role="group" aria-label="Вид файлов">
            <button data-mode="grid" title="Плитка" aria-label="Плитка"><i class="icon-grid"></i></button>
            <button data-mode="list" title="Список" aria-label="Список"><i class="icon-list"></i></button>
        </div>
        <?php if ($manage): ?>
            <input id="ml-file" type="file" multiple hidden accept="<?= '.' . implode(',.', $extensions) ?>">
            <button class="ml-primary" id="ml-upload"><i class="icon-upload"></i> Загрузить</button>
        <?php endif ?>
    </div>
    <div id="ml-filters" hidden>
        <label>Тип файла
            <select id="ml-type" aria-label="Тип файла">
                <option value="">Все типы</option><option value="image">Изображения</option>
                <option value="video">Видео</option><option value="audio">Аудио</option>
                <option value="document">Документы и другие</option>
            </select>
        </label>
        <label>Загружен с<input id="ml-from" type="date"></label>
        <label>По<input id="ml-to" type="date"></label>
        <?php if ($manage): ?>
            <label class="ml-review">Проверка
                <select id="ml-review" aria-label="Проверка файлов">
                    <option value="">Все файлы</option>
                    <option value="duplicates">Дубликаты</option>
                    <option value="unused">Без привязок</option>
                </select>
            </label>
        <?php endif ?>
        <button class="ml-plain" id="ml-reset">Сбросить</button>
    </div>

    <div class="ml-layout">
        <aside class="ml-side">
            <div class="ml-row">
                <strong>Папки</strong>
                <?php if ($manage): ?>
                    <button class="ml-icon" id="ml-add" title="Создать папку" aria-label="Создать папку"><i class="icon-folder-plus"></i></button>
                <?php endif ?>
            </div>
            <nav id="ml-folders" aria-label="Папки медиабиблиотеки"></nav>
            <div class="ml-storage" title="Хранилище для новых файлов">
                <i class="icon-database"></i>
                <?= Html::encode($storage->label()) ?>
                <?php if (!$picker && $manage): ?>
                    <button class="ml-icon" id="ml-stats" title="Статистика хранилищ" aria-label="Статистика хранилищ" aria-haspopup="dialog"><i class="icon-pie-chart"></i></button>
                <?php endif ?>
                <?php if (!$picker && Yii::$app->user->can('admin')): ?>
                    <a href="<?= Html::encode(Url::to(['/admin/settings/index', 'tab' => 'FILE_STORAGE'])) ?>" aria-label="Настройки хранилища" title="Настройки хранилища"><i class="icon-settings"></i></a>
                <?php endif ?>
            </div>
        </aside>
        <section class="ml-main" aria-label="Файлы">
            <div class="ml-row">
                <strong id="ml-title">Все файлы</strong>
                <span id="ml-count" role="status"></span>
                <?php if ($manage): ?>
                    <button id="ml-edit" class="ml-icon" title="Изменить папку" aria-label="Изменить папку" hidden><i class="icon-edit-2"></i></button>
                    <button id="ml-select" class="ml-plain" aria-pressed="false"><i class="icon-check-square"></i><span>Выбрать</span></button>
                <?php endif ?>
            </div>
            <?php if ($manage): ?>
                <div id="ml-check" role="status" hidden></div>
                <div id="ml-batch" data-limit="<?= MediaOperations::BATCH_SIZE ?>" hidden>
                    <span id="ml-selected" role="status"></span>
                    <button id="ml-select-page" class="ml-plain">Вся страница</button>
                    <button id="ml-clear" class="ml-plain">Снять выбор</button>
                    <button id="ml-transfer"><i class="icon-folder"></i>Переместить</button>
                    <button id="ml-restore-selected" hidden><i class="icon-rotate-ccw"></i>Восстановить</button>
                    <button id="ml-discard"><i class="icon-trash-2"></i>В корзину</button>
                </div>
                <div id="ml-report" role="status" hidden></div>
            <?php endif ?>
            <div id="ml-progress" role="status" hidden></div>
            <div id="ml-alert" role="alert" hidden></div>
            <div id="ml-items"></div>
            <div id="ml-empty" hidden>
                <i class="icon-upload-cloud"></i>
                <strong></strong>
                <span></span>
                <button class="ml-plain" hidden></button>
            </div>
            <div class="ml-row" id="ml-pager" hidden>
                <button id="ml-prev" aria-label="Назад"><i class="icon-chevron-left"></i></button>
                <span></span>
                <button id="ml-next" aria-label="Вперёд"><i class="icon-chevron-right"></i></button>
            </div>
            <?php if ($manage): ?>
                <small class="ml-hint"><?= Html::encode(strtoupper(implode(', ', $extensions))) ?> · до <?= Html::encode(Yii::$app->formatter->asShortSize($limit)) ?> на файл · за раз до <?= $maxCount ?> шт.</small>
                <div id="ml-drop" hidden><i class="icon-upload-cloud"></i>Отпустите файлы для загрузки</div>
            <?php endif ?>
        </section>
    </div>

    <?php if ($manage): ?>
        <?php if (!$picker): ?>
            <dialog id="ml-stats-dialog" aria-labelledby="ml-stats-title">
                <div class="ml-row"><strong id="ml-stats-title">Статистика хранилищ</strong>
                    <button class="ml-icon" data-close aria-label="Закрыть"><i class="icon-x"></i></button>
                </div>
                <div id="ml-summary" role="status"></div>
                <button id="ml-duplicates" hidden>Показать дубликаты</button>
            </dialog>
        <?php endif ?>
        <dialog id="ml-transfer-dialog" aria-labelledby="ml-transfer-title">
            <form>
                <div class="ml-row"><strong id="ml-transfer-title">Переместить файлы</strong>
                    <button type="button" class="ml-icon" data-close aria-label="Закрыть"><i class="icon-x"></i></button>
                </div>
                <label>Папка<select id="ml-destination" aria-label="Папка назначения"></select></label>
                <div role="alert"></div>
                <div class="ml-row">
                    <button type="button" data-close>Отмена</button>
                    <button class="ml-primary" type="submit">Переместить</button>
                </div>
            </form>
        </dialog>
        <dialog id="ml-folder-dialog" aria-labelledby="ml-folder-title">
            <form>
                <div class="ml-row"><strong id="ml-folder-title"></strong>
                    <button type="button" class="ml-icon" data-close aria-label="Закрыть"><i class="icon-x"></i></button>
                </div>
                <label>Название<input id="ml-name" required maxlength="80" autocomplete="off" autofocus></label>
                <p hidden>Файлы останутся в библиотеке и перейдут в раздел «Без папки».</p>
                <div role="alert"></div>
                <div class="ml-row">
                    <button type="button" class="ml-plain" id="ml-remove">Удалить папку</button>
                    <button class="ml-primary" type="submit">Сохранить</button>
                </div>
            </form>
        </dialog>
    <?php endif ?>
    <dialog id="ml-detail" aria-label="Сведения о файле">
        <div class="ml-row"><strong>Сведения о файле</strong>
            <button class="ml-icon" data-close aria-label="Закрыть"><i class="icon-x"></i></button>
        </div>
        <div id="ml-preview"></div>
        <strong id="ml-filename"></strong>
        <?php if ($canEdit): ?>
            <button type="button" class="ml-plain" id="ml-edit-image" hidden><i class="icon-edit-3"></i>Редактировать изображение</button>
        <?php endif ?>
        <dl></dl>
        <div id="ml-usage" aria-live="polite"></div>
        <?php if ($manage): ?>
            <label>Папка<select id="ml-move" aria-label="Папка"></select></label>
        <?php endif ?>
        <div class="ml-row">
            <button class="ml-primary" id="ml-copy"><i class="icon-copy"></i>Скопировать ссылку</button>
            <a id="ml-open" target="_blank" rel="noopener noreferrer" aria-label="Открыть файл" title="Открыть файл"><i class="icon-external-link"></i></a>
        </div>
        <div role="status"></div>
        <?php if ($manage): ?>
            <input id="ml-replacement" type="file" hidden>
            <div class="ml-row ml-file-actions">
                <button class="ml-plain" id="ml-replace" hidden><i class="icon-refresh-cw"></i>Заменить файл</button>
                <button class="ml-plain" id="ml-restore" hidden><i class="icon-rotate-ccw"></i>Восстановить</button>
                <button class="ml-plain" id="ml-delete" hidden><i class="icon-trash-2"></i>В корзину</button>
            </div>
        <?php endif ?>
    </dialog>
    <?php if ($canEdit): ?>
        <?= $this->renderFile(__DIR__ . '/_editor.php', ['outputs' => array_unique($outputs)]) ?>
    <?php endif ?>
</div>
