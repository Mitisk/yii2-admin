<?php
use Mitisk\Yii2Admin\components\MediaLibrary;
use yii\helpers\Html;

/** @var array $outputs */
?>
<dialog id="me-dialog" aria-labelledby="me-title" data-pixels="<?= MediaLibrary::IMAGE_MAX_PIXELS ?>">
    <header>
        <div><strong id="me-title">Редактор изображений</strong><small id="me-source"></small></div>
        <button type="button" class="ml-icon" id="me-close" aria-label="Закрыть"><i class="icon-x"></i></button>
    </header>
    <div class="me-layout">
        <div class="me-workspace">
            <div class="me-tools">
                <div class="me-transform">
                    <?php foreach ([
                        'left' => ['rotate-ccw', 'Повернуть влево'],
                        'right' => ['rotate-cw', 'Повернуть вправо'],
                        'horizontal' => ['columns', 'Отразить по горизонтали'],
                        'vertical' => ['columns', 'Отразить по вертикали'],
                    ] as $key => [$icon, $label]): ?>
                        <button type="button" data-transform="<?= $key ?>" title="<?= $label ?>" aria-label="<?= $label ?>"><i class="icon-<?= $icon ?>"></i></button>
                    <?php endforeach ?>
                </div>
                <button type="button" id="me-preview" aria-pressed="false"><i class="icon-eye"></i><span>Результат</span></button>
            </div>
            <div id="me-stage">
                <div id="me-canvas"></div>
                <img id="me-result" alt="Предпросмотр результата" hidden>
                <span id="me-loading" role="status">Загрузка…</span>
            </div>
            <div class="me-tools">
                <button type="button" id="me-reset"><i class="icon-rotate-ccw"></i>Сбросить</button>
                <button type="button" id="me-original" hidden>Вернуть оригинал</button>
            </div>
        </div>
        <div class="me-options">
            <section>
                <strong>Пропорции кадра</strong>
                <div id="me-ratios" role="group" aria-label="Пропорции кадра">
                    <?php foreach (['Свободно', '1:1', '4:3', '3:2', '16:9', '9:16'] as $ratio): ?>
                        <button type="button" data-ratio="<?= $ratio ?>" aria-pressed="false"><?= $ratio ?></button>
                    <?php endforeach ?>
                </div>
            </section>
            <section>
                <strong>Размер, пикс.</strong>
                <div class="me-dims">
                    <label>Ширина<input id="me-width" type="number" min="1" max="<?= MediaLibrary::IMAGE_MAX_SIDE ?>" required></label>
                    <button id="me-lock" type="button" aria-label="Сохранять пропорции" aria-pressed="true" title="Сохранять пропорции"><i class="icon-link"></i></button>
                    <label>Высота<input id="me-height" type="number" min="1" max="<?= MediaLibrary::IMAGE_MAX_SIDE ?>" required></label>
                </div>
            </section>
            <section>
                <strong>Формат</strong>
                <div id="me-formats" role="group" aria-label="Формат файла">
                    <?php foreach ($outputs as $extension => $mime): ?>
                        <button type="button" data-ext="<?= Html::encode($extension) ?>" data-mime="<?= Html::encode($mime) ?>"><?= $mime === 'image/webp' ? 'WebP' : strtoupper(substr($mime, 6)) ?></button>
                    <?php endforeach ?>
                </div>
                <label id="me-quality-label">Качество <output for="me-quality"></output>
                    <input type="range" min="1" max="100" value="85" id="me-quality">
                </label>
                <small id="me-hint"></small>
            </section>
            <section class="me-summary">
                <strong id="me-output"></strong>
                <small id="me-size" aria-live="polite"></small>
            </section>
        </div>
    </div>
    <footer>
        <div><span id="me-message" role="alert"></span><small>Исходный файл и его ссылки сохранятся.</small></div>
        <button type="button" id="me-save" class="ml-primary" disabled><i class="icon-save"></i>Сохранить копию</button>
    </footer>
</dialog>
