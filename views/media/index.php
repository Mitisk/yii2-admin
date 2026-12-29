<?php

use Mitisk\Yii2Admin\assets\MediaLibraryAsset;
use Mitisk\Yii2Admin\components\MediaLibrary;
use yii\helpers\Html;
use yii\helpers\Json;
use yii\helpers\Url;

/** @var yii\web\View $this */
/** @var bool $manage */

$this->title = 'Медиабиблиотека';
$this->params['breadcrumbs'][] = $this->title;
MediaLibraryAsset::register($this);
$urls = [];
foreach (['browse', 'folder', 'remove-folder', 'move', 'upload'] as $action) {
    $urls[$action] = Url::to([$action]);
}
$limit = MediaLibrary::sizeLimit();
?>
<div id="media-library" data-urls="<?= Html::encode(Json::encode($urls)) ?>" data-limit="<?= $limit ?>">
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
            <input id="ml-file" type="file" multiple hidden accept="<?= '.' . implode(',.', array_keys(MediaLibrary::FORMATS)) ?>">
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
        </aside>
        <section class="ml-main" aria-label="Файлы">
            <div class="ml-row">
                <strong id="ml-title">Все файлы</strong>
                <span id="ml-count" role="status"></span>
                <?php if ($manage): ?>
                    <button id="ml-edit" class="ml-icon" title="Изменить папку" aria-label="Изменить папку" hidden><i class="icon-edit-2"></i></button>
                <?php endif ?>
            </div>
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
                <small class="ml-hint">JPG, PNG, GIF, WebP, PDF, MP3, MP4 и WebM · до <?= Html::encode(Yii::$app->formatter->asShortSize($limit)) ?> на файл</small>
                <div id="ml-drop" hidden><i class="icon-upload-cloud"></i>Отпустите файлы для загрузки</div>
            <?php endif ?>
        </section>
    </div>

    <?php if ($manage): ?>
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
        <dl></dl>
        <?php if ($manage): ?>
            <label>Папка<select id="ml-move" aria-label="Папка"></select></label>
        <?php endif ?>
        <div class="ml-row">
            <button class="ml-primary" id="ml-copy"><i class="icon-copy"></i>Скопировать ссылку</button>
            <a id="ml-open" target="_blank" rel="noopener noreferrer" aria-label="Открыть файл" title="Открыть файл"><i class="icon-external-link"></i></a>
        </div>
        <div role="status"></div>
    </dialog>
</div>
