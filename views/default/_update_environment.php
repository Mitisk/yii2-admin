<?php

use yii\helpers\Html;

/** @var array<int, array{key: string, ok: bool, label: string, hint: string}> $checks */
/** @var bool $windows */

$passed = array_filter($checks, static fn (array $check): bool => $check['ok']);
$failed = array_filter($checks, static fn (array $check): bool => !$check['ok']);
$labels = [
    'os' => 'Фоновый запуск',
    'proc_open' => 'Запуск процессов',
    'php' => 'PHP CLI',
    'composer' => 'Composer',
    'yii' => 'Консольный скрипт Yii',
    'composer_json' => 'Файл composer.json',
    'writable' => 'Запись в vendor и composer.lock',
    'runtime' => 'Запись в runtime',
];
?>

<section class="upd-card upd-surface" aria-labelledby="update-environment">
    <div class="upd-heading">
        <h2 id="update-environment"><i class="fas fa-sliders-h" aria-hidden="true"></i> Окружение</h2>
        <span class="upd-pill" data-tone="<?= $failed === [] ? 'success' : 'neutral' ?>"><?= count($passed) ?> из <?= count($checks) ?></span>
    </div>
    <?php if ($failed !== []) : ?>
        <ul class="upd-checks upd-checks--failed">
            <?php foreach ($failed as $check) : ?>
                <li>
                    <i class="fas fa-exclamation-circle" aria-hidden="true"></i>
                    <div>
                        <strong><?= Html::encode($labels[$check['key']] ?? $check['label']) ?></strong>
                        <p><?= Html::encode($windows && $check['key'] === 'os'
                            ? 'Для запуска из браузера требуется Unix-система.'
                            : $check['hint']) ?></p>
                    </div>
                </li>
            <?php endforeach; ?>
        </ul>
    <?php endif; ?>
    <?php if ($passed !== []) : ?>
        <details class="upd-checks-more">
            <summary>Пройденные проверки <span><?= count($passed) ?></span></summary>
            <ul class="upd-checks">
                <?php foreach ($passed as $check) : ?>
                    <li>
                        <i class="fas fa-check-circle" aria-hidden="true"></i>
                        <span><?= Html::encode($check['label']) ?></span>
                    </li>
                <?php endforeach; ?>
            </ul>
        </details>
    <?php endif; ?>
    <div class="upd-environment-actions">
        <?= Html::a('Настроить пути к PHP и Composer', ['/admin/settings/index', 'tab' => 'GENERAL', '#' => 'update-paths']) ?>
        <?= Html::a('<i class="fas fa-sync-alt" aria-hidden="true"></i> Перепроверить', ['update'], ['class' => 'upd-button upd-button--small']) ?>
    </div>
</section>
