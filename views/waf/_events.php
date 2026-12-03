<?php

use yii\helpers\Html;

/** @var array<int, array<string, mixed>> $events */
/** @var int $eventsTotal */
/** @var array<string, array{string, string}> $eventActions */
/** @var array{eventQuery: string, eventAction: string} $eventFilter */

$filtered = $eventFilter['eventQuery'] !== '' || $eventFilter['eventAction'] !== '';
$actions = array_map(static fn (array $action): string => $action[0], $eventActions);
$skipNotes = ['cross-site' => 'Запрос со стороннего сайта', 'bot' => 'Подтверждённый поисковый робот'];
?>

<div class="waf-surface waf-card waf-controls">
    <div class="waf-card-heading">
        <h2>Журнал срабатываний</h2>
        <?php if ($eventsTotal > 0) : ?>
            <span class="waf-muted"><?= $filtered ? 'Найдено: ' . count($events) . ' из ' . $eventsTotal : 'Последние записи: ' . $eventsTotal ?></span>
        <?php endif; ?>
    </div>
    <?= Html::beginForm(['index', '#' => 'waf-tabs'], 'post', ['class' => 'waf-filter']) ?>
        <?= Html::hiddenInput('tab', 'events') ?>
        <label class="waf-field">
            <span>IP, путь или примечание</span>
            <?= Html::textInput('eventQuery', $eventFilter['eventQuery'], ['placeholder' => 'Например, /wp-login', 'maxlength' => 300]) ?>
        </label>
        <label class="waf-field">
            <span>Тип события</span>
            <?= Html::dropDownList('eventAction', $eventFilter['eventAction'], $actions, ['prompt' => 'Все события']) ?>
        </label>
        <div class="waf-button-group">
            <button type="submit" class="waf-button waf-button--primary"><i class="fas fa-search" aria-hidden="true"></i> Найти</button>
            <?php if ($filtered) : ?>
                <?= Html::a('Сбросить', ['index', 'tab' => 'events', '#' => 'waf-tabs'], ['class' => 'waf-button']) ?>
            <?php endif; ?>
        </div>
    <?= Html::endForm() ?>
</div>

<?php if ($events === []) : ?>
    <div class="waf-surface waf-empty">
        <i class="fas fa-list-alt" aria-hidden="true"></i>
        <strong><?= $filtered ? 'События по фильтру не найдены' : 'Срабатываний пока не было' ?></strong>
        <?php if ($filtered) : ?>
            <?= Html::a('Показать все события', ['index', 'tab' => 'events', '#' => 'waf-tabs'], ['class' => 'waf-button']) ?>
        <?php endif; ?>
    </div>
<?php else : ?>
    <div class="waf-surface waf-table-wrap">
        <table class="waf-table" role="table" aria-label="Срабатывания защиты">
            <thead role="rowgroup">
                <tr role="row">
                    <th scope="col" role="columnheader">Событие</th>
                    <th scope="col" role="columnheader">IP-адрес</th>
                    <th scope="col" role="columnheader">Запрос</th>
                    <th scope="col" role="columnheader">Время</th>
                </tr>
            </thead>
            <tbody role="rowgroup">
            <?php foreach ($events as $event) :
                $action = (string)($event['action'] ?? '');
                [$label, $tone] = $eventActions[$action] ?? [$action ?: 'Событие', 'neutral'];
                $note = (string)($event['note'] ?? '');
                ?>
                <tr role="row">
                    <td role="cell" data-label="Событие">
                        <div>
                            <span class="waf-chip waf-chip--<?= $tone ?>"><?= Html::encode($label) ?></span>
                            <?php if ($note !== '') : ?><small class="waf-row-meta"><?= Html::encode($skipNotes[$note] ?? $note) ?></small><?php endif; ?>
                        </div>
                    </td>
                    <td role="cell" data-label="IP-адрес"><strong><?= Html::encode((string)($event['ip'] ?? '—')) ?></strong></td>
                    <td role="cell" data-label="Запрос">
                        <div>
                            <?php if (!empty($event['uri'])) : ?>
                                <code class="waf-code-line"><?= Html::encode((string)$event['uri']) ?></code>
                                <?php if (!empty($event['pattern'])) : ?>
                                    <small class="waf-row-meta">Шаблон: <code><?= Html::encode((string)$event['pattern']) ?></code></small>
                                <?php elseif (($event['reason'] ?? '') === 'not_found') : ?>
                                    <small class="waf-row-meta">Повторные 404</small>
                                <?php endif; ?>
                            <?php else : ?>
                                <span class="waf-muted">—</span>
                            <?php endif; ?>
                            <?= $this->render('_not_found', ['details' => $event['not_found'] ?? null]) ?>
                            <?php if (!empty($event['ua'])) : ?><small class="waf-row-meta"><?= Html::encode((string)$event['ua']) ?></small><?php endif; ?>
                        </div>
                    </td>
                    <td role="cell" data-label="Время"><?= date('d.m.Y H:i', (int)($event['time'] ?? 0)) ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
<?php endif; ?>
