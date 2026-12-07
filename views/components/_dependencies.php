<?php

use Mitisk\Yii2Admin\assets\UpdateAsset;
use Mitisk\Yii2Admin\components\SelfUpdateService;
use yii\helpers\Html;
use yii\helpers\Json;
use yii\helpers\Url;

/** @var yii\web\View $this */
/** @var array<string, string|null> $packageVersions */
/** @var array<string, string> $packageTypes */
/** @var array<string, bool> $installAvailable */
/** @var bool $canRun */
/** @var bool $canRetryFinish */
/** @var bool $contentEnabled */
/** @var bool $wafSupported */
/** @var bool $wafRunning */
/** @var array<string, mixed> $state */
/** @var string $log */
/** @var string $yiiScript */
/** @var string $phpPath */

UpdateAsset::register($this);

$addons = require __DIR__ . '/../default/_update_addons.php';
$wafMode = SelfUpdateService::MODE_INSTALL_WAF;
$contentMode = SelfUpdateService::MODE_INSTALL_CONTENT;
$s3Mode = SelfUpdateService::MODE_INSTALL_S3;
$xlsxMode = SelfUpdateService::MODE_INSTALL_XLSX;
$storageSettings = ['/admin/settings/index', 'tab' => 'FILE_STORAGE'];
$cards = [
    $wafMode => $addons[$wafMode],
    $contentMode => $addons[$contentMode],
    $s3Mode => [
        'id' => 'component-s3-title',
        'package' => SelfUpdateService::S3_PACKAGE,
        'icon' => 'fa-cloud',
        'title' => 'Хранилище S3',
        'description' => 'AWS SDK для загрузки файлов в Amazon S3 и S3-совместимые хранилища.',
    ],
    $xlsxMode => [
        'id' => 'component-xlsx-title',
        'package' => SelfUpdateService::XLSX_PACKAGE,
        'icon' => 'fa-file-excel',
        'title' => 'Экспорт в XLSX',
        'description' => 'Выгрузка таблиц сущностей в Excel. Экспорт включается в настройках каждой сущности.',
    ],
];
$links = [
    $wafMode => $wafSupported ? ['Открыть защиту', ['/admin/waf/index']] : null,
    $contentMode => $contentEnabled ? ['Открыть страницы', ['/admin/page/index']] : null,
    $s3Mode => ['Настроить S3', $storageSettings],
    $xlsxMode => ['Документация', 'https://github.com/openspout/openspout'],
];
$states = require __DIR__ . '/../default/_update_states.php';
[$statusLabel, $statusTone, $defaultMessage] = $states[$state['status']] ?? $states[SelfUpdateService::STATUS_IDLE];
$isRunning = $statusTone === 'active';
$pending = (bool)$state['finish_pending'];
$stateForClient = array_intersect_key($state, array_fill_keys(['status', 'message', 'mode', 'finish_pending', 'started_at', 'finished_at', 'exit_code'], true));
$stateForClient['label'] = SelfUpdateService::getOperationLabel($state['mode']);
$showList = $state['mode'] === SelfUpdateService::MODE_UPDATE_ALL || str_starts_with($state['mode'], SelfUpdateService::MODE_UPDATE_PACKAGE);

$commands = [];
if (!$canRun) {
    $commands[SelfUpdateService::MODE_UPDATE_ALL] = 'Обновить все зависимости';
}
foreach ($cards as $mode => $card) {
    if (!array_key_exists($card['package'], $packageVersions) && !$installAvailable[$mode]) {
        $commands[$mode] = 'Установить ' . $card['package'];
    }
}
if (!$canRetryFinish) {
    $commands[SelfUpdateService::MODE_RETRY_FINISH] = 'Повторить миграции и завершение';
}
$windows = PHP_OS_FAMILY === 'Windows';
$shellWord = $windows
    ? static fn (string $word): string => "'" . str_replace("'", "''", $word) . "'"
    : static fn (string $word): string => escapeshellarg($word);
$manualCmd = ($windows ? '& ' : '') . $shellWord($phpPath) . ' ' . $shellWord($yiiScript) . ' admin/update';
?>

<?= Html::beginTag('section', [
    'class' => 'admin-update upd-dependencies wg-box mb-30',
    'aria-labelledby' => 'component-dependencies-title',
    'data-update' => true,
    'data-start-url' => Url::to(['/admin/default/update-start']),
    'data-status-url' => Url::to(['/admin/default/update-status']),
    'data-state' => Json::encode($stateForClient),
    'data-states' => Json::encode($states),
    'data-time-zone' => Yii::$app->timeZone,
]) ?>
    <header class="upd-dep-heading">
        <h2 id="component-dependencies-title">Зависимости</h2>
        <a class="upd-dep-link" href="<?= Url::to(['/admin/default/update', '#' => 'update-environment']) ?>">
            <i class="fas fa-sliders-h" aria-hidden="true"></i> Окружение Composer
        </a>
    </header>

    <div class="upd-dep-cards">
        <?php foreach ($cards as $mode => $card) :
            $package = $card['package'];
            $installed = array_key_exists($package, $packageVersions);
            $version = $packageVersions[$package] ?? null;
            $link = $links[$mode]; ?>
            <article class="upd-surface upd-dep-card" aria-labelledby="<?= Html::encode($card['id']) ?>" data-dependency="<?= Html::encode($mode) ?>">
                <div class="upd-dep-card-top">
                    <span class="upd-release-icon" aria-hidden="true"><i class="fas <?= Html::encode($card['icon']) ?>"></i></span>
                    <?php if ($installed) : ?>
                        <span class="upd-pill" data-tone="success" aria-label="<?= Html::encode($version ? 'Установлен, версия ' . $version : 'Установлен') ?>">
                            <i class="fas fa-check" aria-hidden="true"></i> <?= Html::encode($version ?? 'Установлен') ?>
                        </span>
                    <?php else : ?>
                        <span class="upd-pill" data-tone="neutral">Доступен</span>
                    <?php endif; ?>
                </div>
                <div>
                    <h3 id="<?= Html::encode($card['id']) ?>"><?= Html::encode($card['title']) ?></h3>
                    <code><?= Html::encode($package) ?></code>
                </div>
                <p class="upd-muted"><?= Html::encode($card['description']) ?></p>
                <div class="upd-actions">
                    <?php if ($installed) : ?>
                        <?php if ($link !== null) : ?>
                            <?= Html::a(Html::encode($link[0]), $link[1], ['class' => 'upd-button']) ?>
                        <?php endif; ?>
                        <?php if (isset($addons[$mode]) && ($link === null || ($mode === $wafMode && !$wafRunning))) : ?>
                            <?= Html::button('Как подключить', [
                                'class' => 'upd-button',
                                'data-update-guide' => $mode,
                                'aria-haspopup' => 'dialog',
                            ]) ?>
                        <?php endif; ?>
                    <?php elseif ($installAvailable[$mode]) : ?>
                        <?= Html::button('<i class="fas fa-plus" aria-hidden="true"></i> Установить', [
                            'class' => 'upd-button upd-button--primary',
                            'data-update-mode' => $mode,
                            'data-available' => '1',
                            'disabled' => $isRunning,
                            'aria-label' => 'Установить ' . $package,
                        ]) ?>
                    <?php else : ?>
                        <a class="upd-button" href="#dependency-command-<?= Html::encode($mode) ?>" data-update-cli>
                            <i class="fas fa-terminal" aria-hidden="true"></i> Команда установки
                        </a>
                    <?php endif; ?>
                </div>
            </article>
        <?php endforeach; ?>
    </div>

    <details class="upd-surface upd-dep-details" <?= $showList ? 'open' : '' ?>>
        <summary>
            <i class="fas fa-cubes" aria-hidden="true"></i> Все пакеты Composer
            <span class="upd-pill" data-tone="neutral"><?= count($packageVersions) ?></span>
        </summary>
        <div class="upd-dep-body">
            <div class="upd-dep-tools">
                <?php if ($packageVersions !== []) : ?>
                    <label class="upd-dep-search" for="dependency-search">
                        <i class="fas fa-search" aria-hidden="true"></i>
                        <input id="dependency-search" type="search" placeholder="Поиск по пакету или версии" aria-label="Найти пакет Composer" data-package-search>
                    </label>
                <?php endif; ?>
                <?php if ($canRun) : ?>
                    <?= Html::button('<i class="fas fa-sync-alt" aria-hidden="true"></i> Обновить все', [
                        'class' => 'upd-button upd-button--primary',
                        'data-update-mode' => SelfUpdateService::MODE_UPDATE_ALL,
                        'data-available' => '1',
                        'disabled' => $isRunning,
                    ]) ?>
                <?php else : ?>
                    <a class="upd-button" href="#dependency-command-update-all" data-update-cli>Команда обновления</a>
                <?php endif; ?>
            </div>
            <?php if ($packageVersions === []) : ?>
                <p class="upd-muted">Composer не сообщил об установленных пакетах.</p>
            <?php else : ?>
                <div class="upd-dep-table-wrap" tabindex="0" role="region" aria-label="Установленные пакеты">
                    <table class="upd-dep-table">
                        <thead>
                            <tr>
                                <th scope="col">Пакет</th>
                                <th scope="col">Версия</th>
                                <?php if ($canRun) : ?><th scope="col" class="upd-dep-action" aria-label="Действия"></th><?php endif; ?>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($packageVersions as $package => $version) : ?>
                                <tr data-package-row="<?= Html::encode($package . ' ' . ($version ?? '')) ?>">
                                    <th scope="row">
                                        <code><?= Html::encode($package) ?></code>
                                        <small><?= Html::encode($packageTypes[$package] ?? 'Транзитивная') ?></small>
                                    </th>
                                    <td><span class="upd-pill" data-tone="neutral"><?= Html::encode($version ?? '—') ?></span></td>
                                    <?php if ($canRun) : ?>
                                        <td class="upd-dep-action"><?= Html::button('<i class="fas fa-arrow-up" aria-hidden="true"></i> Обновить', [
                                            'class' => 'upd-button upd-button--small',
                                            'data-update-mode' => SelfUpdateService::MODE_UPDATE_PACKAGE . $package,
                                            'data-available' => '1',
                                            'disabled' => $isRunning,
                                            'aria-label' => 'Обновить ' . $package,
                                        ]) ?></td>
                                    <?php endif; ?>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
                <p class="upd-muted" data-package-empty role="status" hidden>Пакеты не найдены.</p>
            <?php endif; ?>
        </div>
    </details>

    <details class="upd-surface upd-dep-details" id="update-log-box" data-update-log-panel <?= $isRunning || $pending ? 'open' : '' ?>>
        <summary>
            <i class="fas fa-terminal" aria-hidden="true"></i> Журнал Composer
            <span class="upd-pill" data-tone="<?= $statusTone ?>" data-update-operation role="status"><?= Html::encode($statusLabel) ?></span>
        </summary>
        <div class="upd-dep-body">
            <p class="upd-muted" data-update-message aria-live="polite"><?= Html::encode($state['message'] ?: $defaultMessage) ?></p>
            <?= Html::button('Повторить миграции и завершение', [
                'class' => 'upd-button',
                'data-update-mode' => SelfUpdateService::MODE_RETRY_FINISH,
                'data-available' => (int)$canRetryFinish,
                'hidden' => !$pending || !$canRetryFinish,
                'disabled' => $isRunning || !$pending || !$canRetryFinish,
            ]) ?>
            <?php if (!$canRetryFinish) : ?>
                <a class="upd-button" href="#dependency-command-retry-finish" data-update-cli data-update-retry-command <?= $pending ? '' : 'hidden' ?>>Команда завершения</a>
            <?php endif; ?>
            <?= $this->render('/default/_update_log', [
                'state' => $state,
                'log' => $log,
                'isRunning' => $isRunning,
                'emptyMessage' => 'Здесь появится вывод Composer.',
            ]) ?>
        </div>
    </details>

    <?php if ($commands !== []) : ?>
        <details class="upd-surface upd-dep-details" id="update-cli">
            <summary><i class="fas fa-terminal" aria-hidden="true"></i> Команды для сервера</summary>
            <div class="upd-dep-body">
                <?php foreach ($commands as $mode => $label) : ?>
                    <div class="upd-command" id="dependency-command-<?= Html::encode($mode) ?>">
                        <div class="upd-command-heading">
                            <strong><?= Html::encode($label) ?></strong>
                            <button class="upd-button upd-button--small" type="button" data-update-copy="dependency-code-<?= Html::encode($mode) ?>">
                                <i class="far fa-copy" aria-hidden="true"></i><span>Копировать</span>
                            </button>
                        </div>
                        <pre class="upd-command-code" id="dependency-code-<?= Html::encode($mode) ?>"><?= Html::encode($manualCmd . ' --mode=' . $mode) ?></pre>
                    </div>
                <?php endforeach; ?>
            </div>
        </details>
    <?php endif; ?>

    <?= $this->render('/default/_update_install_guides', compact('addons', 'packageVersions', 'contentEnabled', 'wafRunning')) ?>
<?= Html::endTag('section') ?>
