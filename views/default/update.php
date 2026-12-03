<?php

use Mitisk\Yii2Admin\assets\UpdateAsset;
use Mitisk\Yii2Admin\components\SelfUpdateService;
use yii\helpers\Html;
use yii\helpers\Json;
use yii\helpers\Url;

/** @var yii\web\View $this */
/** @var string[] $packages */
/** @var array<string, string|null> $packageVersions */
/** @var string $currentVersion */
/** @var string|null $latestVersion */
/** @var bool $hasNewVersion */
/** @var string|null $constraint */
/** @var bool|null $constraintAllows */
/** @var array<int, array{key: string, ok: bool, label: string, hint: string}> $checks */
/** @var bool $canRun */
/** @var bool $canPreview */
/** @var bool $canRetryFinish */
/** @var bool $contentEnabled */
/** @var array<string, bool> $installAvailable */
/** @var bool $wafSupported */
/** @var bool $wafRunning */
/** @var array<string, mixed> $state */
/** @var string $log */
/** @var string $yiiScript */
/** @var string $phpPath */

UpdateAsset::register($this);
$this->title = 'Обновление админки';
$this->params['breadcrumbs'][] = $this->title;

$states = [
    SelfUpdateService::STATUS_IDLE => ['Ожидание запуска', 'neutral', ''],
    SelfUpdateService::STATUS_STARTING => ['Запуск', 'active', 'Подключаюсь к фоновому процессу.'],
    SelfUpdateService::STATUS_RUNNING => ['Выполняется', 'active', 'Ход операции виден в журнале.'],
    SelfUpdateService::STATUS_FINISHED => ['Завершено', 'success', 'Операция завершена.'],
    SelfUpdateService::STATUS_FAILED => ['Ошибка', 'danger', 'Подробности в журнале операции.'],
];
$modes = [
    SelfUpdateService::MODE_UPDATE => 'Обновление пакетов',
    SelfUpdateService::MODE_PREVIEW => 'Проверка обновления',
    SelfUpdateService::MODE_RETRY_FINISH => 'Повтор завершения',
    SelfUpdateService::MODE_INSTALL_CONTENT => 'Установка пакета контента',
    SelfUpdateService::MODE_INSTALL_WAF => 'Установка WAF',
];
[$statusLabel, $statusTone, $defaultMessage] = $states[$state['status']] ?? $states[SelfUpdateService::STATUS_IDLE];
$isRunning = $statusTone === 'active';
$pending = (bool)$state['finish_pending'];
$showLog = $log !== '';
$windows = PHP_OS_FAMILY === 'Windows';
$shellWord = $windows
    ? static fn (string $word): string => "'" . str_replace("'", "''", $word) . "'"
    : static fn (string $word): string => escapeshellarg($word);
$yiiCommand = ($windows ? '& ' : '') . $shellWord($phpPath) . ' ' . $shellWord($yiiScript);
$manualCmd = $yiiCommand . ' admin/update';
$addons = [
    SelfUpdateService::MODE_INSTALL_CONTENT => [
        'id' => 'update-content-title',
        'package' => SelfUpdateService::CONTENT_PACKAGE,
        'icon' => 'fa-file-alt',
        'title' => 'Страницы и текстовые блоки',
        'description' => 'Редакторы страниц и текстовых блоков в разделе «Контент». Можно использовать их без публичных страниц. Установка сохраняет существующие данные.',
        'note' => $contentEnabled ? null : 'Раздел отключён в конфиге модуля <code>admin</code> параметром <code>enableContent</code>.',
        'button' => 'Установить пакет контента',
        'docsLabel' => 'Документация модуля',
        'docsUrl' => 'https://github.com/Mitisk/yii2-admin-content#readme',
    ],
    SelfUpdateService::MODE_INSTALL_WAF => [
        'id' => 'update-waf-title',
        'package' => SelfUpdateService::WAF_PACKAGE,
        'icon' => 'fa-shield-alt',
        'title' => 'Защита сайта (WAF)',
        'description' => 'Фильтрует запросы до запуска Yii. Правила, блокировки и журнал доступны в разделе «Защита».',
        'note' => $wafRunning
            ? 'WAF подключён к сайту.'
            : 'Для запуска подключите WAF в <code>web/index.php</code> после автозагрузчика Composer и до Yii.',
        'button' => 'Установить WAF',
        'docsLabel' => 'Инструкция по подключению',
        'docsUrl' => 'https://github.com/Mitisk/yii2-lightweight-waf#установка',
        'settings' => $wafSupported ? ['/admin/waf/index'] : null,
    ],
];
$commands = [
    ['Проверить обновление', $manualCmd . ' --mode=preview', false],
    ['Обновить пакеты', $manualCmd, false],
    ['Проверить окружение', $yiiCommand . ' admin/update/check', false],
    ['Повторить миграции и завершение', $manualCmd . ' --mode=retry-finish', true],
];
foreach ($addons as $mode => $addon) {
    if (!array_key_exists($addon['package'], $packageVersions)) {
        $commands[] = [$addon['button'], $manualCmd . ' --mode=' . $mode, false];
    }
}
$stateForClient = array_intersect_key($state, array_fill_keys(['status', 'message', 'mode', 'finish_pending', 'started_at', 'finished_at', 'exit_code'], true));
$versionTone = $hasNewVersion ? 'active' : ($latestVersion ? 'success' : 'neutral');
$versionLabel = $hasNewVersion ? 'Доступен новый релиз' : ($latestVersion ? 'Версия актуальна' : 'Версия на GitHub недоступна');
?>

<noscript><style>#preload { display: none !important; }</style></noscript>
<?= Html::beginTag('div', [
    'class' => 'admin-update',
    'data-update' => true,
    'data-start-url' => Url::to(['update-start']),
    'data-status-url' => Url::to(['update-status']),
    'data-state' => Json::encode($stateForClient),
    'data-states' => Json::encode($states),
    'data-modes' => Json::encode($modes),
    'data-time-zone' => Yii::$app->timeZone,
]) ?>
    <section class="upd-release upd-surface" aria-label="Версии админки">
        <div class="upd-release-main">
            <span class="upd-release-icon" aria-hidden="true"><i class="fas fa-cloud-download-alt"></i></span>
            <div class="upd-versions">
                <div>
                    <div class="upd-caption">Установленная версия</div>
                    <strong>v<?= Html::encode($currentVersion) ?></strong>
                </div>
                <i class="fas fa-arrow-right upd-version-arrow" aria-hidden="true"></i>
                <div>
                    <div class="upd-caption">Последний релиз на GitHub</div>
                    <strong><?= $latestVersion ? 'v' . Html::encode($latestVersion) : '—' ?></strong>
                </div>
            </div>
        </div>
        <span class="upd-pill" data-tone="<?= $versionTone ?>"><?= Html::encode($versionLabel) ?></span>
        <?php if ($constraintAllows === false) : ?>
            <p class="upd-release-note">
                <i class="fas fa-exclamation-circle" aria-hidden="true"></i>
                Для релиза v<?= Html::encode($latestVersion) ?> нужно изменить ограничение
                <code><?= Html::encode($constraint) ?></code> в <code>composer.json</code>.
            </p>
        <?php endif; ?>
    </section>

    <div class="upd-grid">
        <div class="upd-main">
            <section class="upd-card upd-surface">
                <h2>Запуск обновления</h2>
                <?php if ($windows) : ?>
                    <p class="upd-muted">На Windows обновление и проверка плана запускаются из PowerShell.</p>
                <?php elseif (!$canRun) : ?>
                    <p class="upd-muted">Проверьте окружение для фонового обновления или выполните команду на сервере.</p>
                <?php else : ?>
                    <p class="upd-muted">Предпросмотр покажет версии пакетов, которые выберет Composer.</p>
                <?php endif; ?>
                <div class="upd-actions">
                    <?= Html::button('<i class="fas fa-arrow-up" aria-hidden="true"></i> Обновить сейчас', [
                        'class' => 'upd-button' . ($canRun ? ' upd-button--primary' : ''),
                        'data-update-mode' => SelfUpdateService::MODE_UPDATE,
                        'data-available' => (int)$canRun,
                        'disabled' => !$canRun || $isRunning,
                    ]) ?>
                    <?= Html::button('<i class="fas fa-search" aria-hidden="true"></i> Проверить обновление', [
                        'class' => 'upd-button' . ($canPreview && !$canRun ? ' upd-button--primary' : ''),
                        'data-update-mode' => SelfUpdateService::MODE_PREVIEW,
                        'data-available' => (int)$canPreview,
                        'disabled' => !$canPreview || $isRunning,
                    ]) ?>
                    <?= Html::button('Повторить миграции и завершение', [
                        'class' => 'upd-button',
                        'data-update-mode' => SelfUpdateService::MODE_RETRY_FINISH,
                        'data-available' => (int)$canRetryFinish,
                        'hidden' => !$pending,
                        'disabled' => !$pending || !$canRetryFinish || $isRunning,
                    ]) ?>
                    <a class="upd-button<?= !$canRun && !$canPreview ? ' upd-button--primary' : '' ?>" href="#update-cli" data-update-cli>
                        <i class="fas fa-terminal" aria-hidden="true"></i> Команды
                    </a>
                </div>

                <div class="upd-operation" role="status" aria-live="polite">
                    <span class="upd-pill" data-tone="<?= $statusTone ?>" data-update-operation><?= Html::encode($statusLabel) ?></span>
                    <span data-update-message><?= Html::encode($state['message'] ?: $defaultMessage) ?></span>
                </div>
            </section>

            <div class="upd-addons">
                <?php foreach ($addons as $mode => $addon) :
                    $installed = array_key_exists($addon['package'], $packageVersions);
                    $available = $installAvailable[$mode]; ?>
                    <section class="upd-card upd-surface upd-addon" aria-labelledby="<?= Html::encode($addon['id']) ?>">
                        <div class="upd-heading">
                            <h2 id="<?= Html::encode($addon['id']) ?>"><i class="fas <?= Html::encode($addon['icon']) ?>" aria-hidden="true"></i> <?= Html::encode($addon['title']) ?></h2>
                            <?php if ($installed) : ?>
                                <span class="upd-pill" data-tone="success">Пакет установлен</span>
                            <?php endif; ?>
                        </div>
                        <p class="upd-muted"><?= Html::encode($addon['description']) ?></p>
                        <?php if ($addon['note'] !== null) : ?>
                            <p class="upd-muted"><?= $addon['note'] ?></p>
                        <?php endif; ?>
                        <?php if (!$installed && !$available && !$windows && $canRun) : ?>
                            <p class="upd-muted">Для установки пакета нужен доступ на запись в <code>composer.json</code>.</p>
                        <?php endif; ?>
                        <div class="upd-actions">
                            <?php if ($available) : ?>
                                <?= Html::button('<i class="fas fa-plus" aria-hidden="true"></i> ' . Html::encode($addon['button']), [
                                    'class' => 'upd-button',
                                    'data-update-mode' => $mode,
                                    'data-available' => '1',
                                    'disabled' => $isRunning,
                                ]) ?>
                            <?php elseif (!$installed) : ?>
                                <a class="upd-button" href="#update-cli" data-update-cli>
                                    <i class="fas fa-terminal" aria-hidden="true"></i> Команда установки
                                </a>
                            <?php else : ?>
                                <?= Html::button('Что дальше', [
                                    'class' => 'upd-button',
                                    'data-update-guide' => $mode,
                                    'aria-haspopup' => 'dialog',
                                ]) ?>
                                <?php if (!empty($addon['settings'])) : ?>
                                    <?= Html::a('Открыть «Защиту»', $addon['settings'], ['class' => 'upd-button']) ?>
                                <?php endif; ?>
                            <?php endif; ?>
                            <?= Html::a($addon['docsLabel'], $addon['docsUrl']) ?>
                        </div>
                    </section>
                <?php endforeach; ?>
            </div>

            <section class="upd-card upd-surface" id="update-log-box" aria-labelledby="update-log-title">
                <div class="upd-heading">
                    <h2 id="update-log-title"><i class="fas fa-stream" aria-hidden="true"></i>
                        <span data-update-log-title><?= $state['status'] === SelfUpdateService::STATUS_IDLE
                            ? 'Журнал операции'
                            : Html::encode($modes[$state['mode']] ?? 'Журнал операции') ?></span>
                    </h2>
                    <div class="upd-actions">
                        <button class="upd-button upd-button--small" type="button" data-update-log-end hidden>К концу</button>
                        <button class="upd-button upd-button--small" type="button" data-update-copy="update-log" data-update-log-copy <?= $showLog ? '' : 'hidden' ?>>
                            <i class="far fa-copy" aria-hidden="true"></i><span>Копировать</span>
                        </button>
                    </div>
                </div>
                <div class="upd-log-meta">
                    <?php foreach (['started_at' => 'Начало', 'finished_at' => 'Завершение'] as $key => $label) :
                        $timestamp = (int)($state[$key] ?? 0); ?>
                        <span data-update-time="<?= $key ?>" <?= $timestamp ? '' : 'hidden' ?>><?= $label ?>
                            <time<?= $timestamp ? ' datetime="' . date(DATE_ATOM, $timestamp) . '"' : '' ?>><?= $timestamp ? date('d.m.Y H:i:s', $timestamp) : '' ?></time>
                        </span>
                    <?php endforeach; ?>
                    <span data-update-exit <?= $state['exit_code'] === null ? 'hidden' : '' ?>>
                        Код завершения <strong><?= $state['exit_code'] === null ? '' : (int)$state['exit_code'] ?></strong>
                    </span>
                </div>
                <pre id="update-log" class="upd-log" tabindex="0" aria-label="Вывод операции" <?= $showLog ? '' : 'hidden' ?>><?= Html::encode($log) ?></pre>
                <div class="upd-empty" data-update-log-empty aria-live="polite" <?= $showLog ? 'hidden' : '' ?>>
                    <i class="fas fa-terminal" aria-hidden="true"></i>
                    <?php $emptyMessage = $canPreview ? 'Здесь появится вывод запуска из админки.' : 'Вывод ручного запуска доступен в терминале.'; ?>
                    <span data-default-text="<?= Html::encode($emptyMessage) ?>"><?= $isRunning ? 'Ожидаем вывод процесса…' : $emptyMessage ?></span>
                </div>
            </section>
        </div>

        <aside class="upd-side">
            <section class="upd-card upd-surface">
                <h2><i class="fas fa-cubes" aria-hidden="true"></i> Пакеты Composer</h2>
                <ul class="upd-packages">
                    <?php foreach ($packages as $package) : ?>
                        <li>
                            <code><?= Html::encode($package) ?></code>
                            <?php if (!empty($packageVersions[$package])) : ?>
                                <span class="upd-pill" data-tone="neutral"><?= Html::encode($packageVersions[$package]) ?></span>
                            <?php endif; ?>
                        </li>
                    <?php endforeach; ?>
                </ul>
                <?php if ($constraint !== null) : ?>
                    <p class="upd-muted upd-constraint">Ограничение админки <code><?= Html::encode($constraint) ?></code></p>
                <?php endif; ?>
            </section>
            <?= $this->render('_update_environment', ['checks' => $checks, 'windows' => $windows]) ?>
        </aside>
        <details class="upd-card upd-surface upd-cli" id="update-cli" <?= !$canRun && !$canPreview ? 'open' : '' ?>>
            <summary><i class="fas fa-terminal" aria-hidden="true"></i> Команды для сервера
                <?php if ($windows) : ?><span class="upd-pill" data-tone="neutral">PowerShell</span><?php endif; ?>
            </summary>
            <div class="upd-cli-body">
                <div class="upd-command-list">
                    <?php foreach ($commands as $index => [$label, $command, $retryOnly]) : ?>
                        <div class="upd-command" <?= $retryOnly ? 'data-update-retry-command' : '' ?> <?= $retryOnly && !$pending ? 'hidden' : '' ?>>
                            <div class="upd-command-heading">
                                <strong><?= $label ?></strong>
                                <button type="button" class="upd-button upd-button--small" data-update-copy="update-cmd-<?= $index ?>">
                                    <i class="far fa-copy" aria-hidden="true"></i><span>Копировать</span>
                                </button>
                            </div>
                            <pre class="upd-command-code" id="update-cmd-<?= $index ?>"><?= Html::encode($command) ?></pre>
                        </div>
                    <?php endforeach; ?>
                </div>
                <?php if (!$windows) : ?>
                    <details class="upd-cron">
                        <summary>Автообновление по cron</summary>
                        <div class="upd-command">
                            <div class="upd-command-heading">
                                <strong>Каждый день в 04:00</strong>
                                <button type="button" class="upd-button upd-button--small" data-update-copy="update-cmd-cron">
                                    <i class="far fa-copy" aria-hidden="true"></i><span>Копировать</span>
                                </button>
                            </div>
                            <pre class="upd-command-code" id="update-cmd-cron"><?= Html::encode(
                                '0 4 * * * ' . $manualCmd . ' >> ' . $shellWord(dirname($yiiScript) . '/runtime/admin-update.log') . ' 2>&1'
                            ) ?></pre>
                        </div>
                    </details>
                <?php endif; ?>
            </div>
        </details>
    </div>
    <?= $this->render('_update_install_guides', [
        'addons' => $addons,
        'packageVersions' => $packageVersions,
        'contentEnabled' => $contentEnabled,
        'wafRunning' => $wafRunning,
    ]) ?>
<?= Html::endTag('div') ?>
