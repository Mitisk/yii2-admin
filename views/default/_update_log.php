<?php

use Mitisk\Yii2Admin\components\SelfUpdateService;
use yii\helpers\Html;

/** @var array<string, mixed> $state */
/** @var string $log */
/** @var bool $isRunning */
/** @var string $emptyMessage */

$showLog = $log !== '';
?>
<div class="upd-heading">
    <h2 id="update-log-title"><i class="fas fa-stream" aria-hidden="true"></i>
        <span data-update-log-title><?= $state['status'] === SelfUpdateService::STATUS_IDLE
            ? 'Журнал операции'
            : Html::encode(SelfUpdateService::getOperationLabel($state['mode'])) ?></span>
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
    <span data-default-text="<?= Html::encode($emptyMessage) ?>"><?= $isRunning ? 'Ожидаем вывод процесса…' : Html::encode($emptyMessage) ?></span>
</div>
