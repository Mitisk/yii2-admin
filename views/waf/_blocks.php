<?php

use yii\helpers\Html;

/** @var \Mitisk\Waf\Config $config */
/** @var bool $bulk */
/** @var array<int, array<string, mixed>> $blocks */
/** @var int $blocksTotal */
/** @var int $blocksMatched */
/** @var int $blocksPage */
/** @var int $blocksPages */
/** @var array<string, string> $blockReasons */
/** @var array{blockIp: string, blockReason: string} $blockFilter */
/** @var bool $blockFilterActive */

$query = array_filter($blockFilter, static fn (string $value): bool => $value !== '');
$returnQuery = $blocksPage > 1 ? $query + ['blocksPage' => $blocksPage] : $query;
$when = static fn (int $time): string => date('d.m.Y H:i', $time);
?>

<div class="waf-surface waf-card waf-controls">
    <div class="waf-card-heading">
        <h2>Список блокировок</h2>
        <?php if ($blockFilterActive) : ?>
            <span class="waf-muted">Найдено: <?= $blocksMatched ?> из <?= $blocksTotal ?></span>
        <?php endif; ?>
    </div>

    <?= Html::beginForm(['index', '#' => 'waf-tabs'], 'get', ['class' => 'waf-filter']) ?>
        <?= Html::hiddenInput('tab', 'blocks') ?>
        <label class="waf-field">
            <span>IP или сеть</span>
            <?= Html::textInput('blockIp', $blockFilter['blockIp'], ['placeholder' => '203.0.113.5', 'maxlength' => 64]) ?>
        </label>
        <label class="waf-field">
            <span>Причина</span>
            <?= Html::dropDownList('blockReason', $blockFilter['blockReason'], $blockReasons, ['prompt' => 'Все причины']) ?>
        </label>
        <div class="waf-button-group">
            <button type="submit" class="waf-button waf-button--primary"><i class="fas fa-search" aria-hidden="true"></i> Найти</button>
            <?php if ($blockFilterActive) : ?>
                <?= Html::a('Сбросить', ['index', 'tab' => 'blocks', '#' => 'waf-tabs'], ['class' => 'waf-button']) ?>
            <?php endif; ?>
        </div>
    <?= Html::endForm() ?>

    <div class="waf-block-options">
        <details class="waf-disclosure">
            <summary><i class="fas fa-plus" aria-hidden="true"></i> Заблокировать IP</summary>
            <div class="waf-disclosure-body">
                <?= Html::beginForm(['block'] + $returnQuery, 'post', ['class' => 'waf-filter waf-manual']) ?>
                    <label class="waf-field"><span>IP-адрес</span><input type="text" name="ip" required maxlength="45" placeholder="203.0.113.5"></label>
                    <label class="waf-field"><span>Срок, ч</span><input type="number" name="hours" value="24" min="0" step="any"
                        aria-describedby="waf-manual-hint"><small id="waf-manual-hint">0 — бессрочно.</small></label>
                    <label class="waf-field"><span>Причина</span><input type="text" name="note" maxlength="200" placeholder="Необязательно"></label>
                    <button type="submit" class="waf-button waf-button--danger">Заблокировать</button>
                <?= Html::endForm() ?>
            </div>
        </details>
        <?php if ($bulk && $blocksTotal > 0) : ?>
            <details class="waf-disclosure">
                <summary>Снять все блокировки</summary>
                <div class="waf-disclosure-body">
                    <?= Html::beginForm(['unblock-all'] + $returnQuery, 'post', [
                        'class' => 'waf-bulk-form',
                        'data-waf-confirm' => 'Снять блокировки со всех адресов? Фильтры списка не ограничивают эту операцию.',
                    ]) ?>
                        <p class="waf-muted">Действие применяется ко всему списку. Ручные блокировки можно оставить.</p>
                        <label class="waf-check"><input type="checkbox" name="manual" value="1"><span>Снять и ручные блокировки</span></label>
                        <button type="submit" class="waf-button waf-button--danger">Снять блокировки</button>
                    <?= Html::endForm() ?>
                </div>
            </details>
        <?php endif; ?>
    </div>

    <?php if ($config->permanentBlock) : ?>
        <p class="waf-muted waf-permanent-note"><i class="fas fa-info-circle" aria-hidden="true"></i>
            Бессрочные блокировки не снимаются сами. <?= $bulk && $config->maxBlocks > 0
                ? 'При достижении лимита старые автоматические записи удаляются.'
                : 'Список будет расти, пока блокировки не снимут вручную.' ?>
        </p>
    <?php endif; ?>
</div>

<?php if ($blocks === []) : ?>
    <div class="waf-surface waf-empty">
        <i class="fas fa-shield-alt" aria-hidden="true"></i>
        <strong><?= $blockFilterActive ? 'Блокировки по фильтру не найдены' : 'Сейчас никто не заблокирован' ?></strong>
        <?php if ($blockFilterActive) : ?>
            <?= Html::a('Показать весь список', ['index', 'tab' => 'blocks', '#' => 'waf-tabs'], ['class' => 'waf-button']) ?>
        <?php endif; ?>
    </div>
<?php else : ?>
    <div class="waf-surface waf-table-wrap">
        <table class="waf-table" role="table" aria-label="Заблокированные адреса">
            <thead role="rowgroup">
                <tr role="row">
                    <th scope="col" role="columnheader">Адрес</th>
                    <th scope="col" role="columnheader">Причина</th>
                    <th scope="col" role="columnheader">Срок</th>
                    <th scope="col" role="columnheader">Действия</th>
                </tr>
            </thead>
            <tbody role="rowgroup">
            <?php foreach ($blocks as $block) :
                $key = (string)($block['key'] ?? '');
                $ip = (string)($block['ip'] ?? $key);
                $reason = $block['reason'] ?? '';
                $until = (int)($block['until'] ?? 0);
                $tone = $reason === 'not_found' ? 'notice' : ($reason === 'pattern' ? 'danger' : 'neutral');
                ?>
                <tr role="row">
                    <td role="cell" data-label="Адрес">
                        <div><strong><?= Html::encode($ip) ?></strong>
                            <?php if ($key !== $ip) : ?><small class="waf-row-meta">Сеть <?= Html::encode($key) ?></small><?php endif; ?>
                        </div>
                    </td>
                    <td role="cell" data-label="Причина">
                        <div>
                            <span class="waf-chip waf-chip--<?= $tone ?>"><?= Html::encode($blockReasons[$reason] ?? 'Блокировка') ?></span>
                            <?php if (!empty($block['note'])) : ?><span class="waf-row-meta"><?= Html::encode((string)$block['note']) ?></span><?php endif; ?>
                            <?php if (!empty($block['uri'])) : ?><code class="waf-code-line"><?= Html::encode((string)$block['uri']) ?></code><?php endif; ?>
                            <?= $this->render('_not_found', ['details' => $block['not_found'] ?? null]) ?>
                            <?php if (!empty($block['ua'])) : ?><small class="waf-row-meta"><?= Html::encode((string)$block['ua']) ?></small><?php endif; ?>
                        </div>
                    </td>
                    <td role="cell" data-label="Срок">
                        <div>
                            <?= $until === 0 ? 'Бессрочно' : 'До ' . $when($until) ?>
                            <small class="waf-row-meta">С <?= $when((int)$block['at']) ?></small>
                        </div>
                    </td>
                    <td role="cell" data-label="Действия">
                        <div class="waf-row-actions">
                            <?= Html::beginForm(['unblock'] + $returnQuery, 'post') ?>
                                <?= Html::hiddenInput('key', $key) ?>
                                <button type="submit" class="waf-button waf-button--small">Разблокировать</button>
                            <?= Html::endForm() ?>
                            <?= Html::beginForm(['allow-ip'] + $returnQuery, 'post') ?>
                                <?= Html::hiddenInput('ip', $ip) ?>
                                <button type="submit" class="waf-button waf-button--small" title="Разблокировать и добавить IP в белый список">В белый список</button>
                            <?= Html::endForm() ?>
                        </div>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
<?php endif; ?>

<?php if ($blocksPages > 1) : ?>
    <nav class="waf-pager" aria-label="Страницы блокировок">
        <span class="waf-muted">Страница <?= $blocksPage ?> из <?= $blocksPages ?> · <?= $blocksMatched ?> записей</span>
        <div class="waf-button-group">
            <?php if ($blocksPage > 1) : ?>
                <?= Html::a('← Новее', ['index', 'tab' => 'blocks', 'blocksPage' => $blocksPage - 1, '#' => 'waf-tabs'] + $query, ['class' => 'waf-button']) ?>
            <?php endif; ?>
            <?php if ($blocksPage < $blocksPages) : ?>
                <?= Html::a('Старее →', ['index', 'tab' => 'blocks', 'blocksPage' => $blocksPage + 1, '#' => 'waf-tabs'] + $query, ['class' => 'waf-button']) ?>
            <?php endif; ?>
        </div>
    </nav>
<?php elseif (!$blockFilterActive && $blocksTotal > count($blocks)) : ?>
    <div class="waf-pager waf-muted">Показано <?= count($blocks) ?> из <?= $blocksTotal ?> записей.</div>
<?php endif; ?>
