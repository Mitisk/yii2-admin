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
        <div class="waf-field">
            <label for="waf-event-action">Тип события</label>
            <?= Html::dropDownList('eventAction', $eventFilter['eventAction'], $actions, [
                'id' => 'waf-event-action', 'class' => 'tom-select', 'prompt' => 'Все события',
            ]) ?>
        </div>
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
        <table class="waf-table waf-table--events" role="table" aria-label="Срабатывания защиты">
            <colgroup>
                <col class="waf-col-event">
                <col class="waf-col-address">
                <col>
                <col class="waf-col-time">
            </colgroup>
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
                $uri = (string)($event['uri'] ?? '');
                $hasRequest = $uri !== '' || !empty($event['not_found']) || !empty($event['pattern']) || !empty($event['ua']);
                $time = (int)($event['time'] ?? 0);
                ?>
                <tr role="row">
                    <td role="cell" class="waf-cell-kind">
                        <span class="waf-chip waf-chip--<?= $tone ?>"><?= Html::encode($label) ?></span>
                        <?php if (($event['reason'] ?? '') === 'not_found') : ?>
                            <small class="waf-row-meta">Повторные 404</small>
                        <?php endif; ?>
                        <?php if ($note !== '') : ?><small class="waf-row-meta"><?= Html::encode($skipNotes[$note] ?? $note) ?></small><?php endif; ?>
                    </td>
                    <td role="cell" class="waf-cell-identity"><strong class="waf-address"><?= Html::encode((string)($event['ip'] ?? '—')) ?></strong></td>
                    <td role="cell" class="waf-cell-request<?= $hasRequest ? '' : ' waf-cell-empty' ?>">
                        <div class="waf-entry">
                            <?php if ($hasRequest) : ?>
                                <?php if ($uri !== '') : ?><code class="waf-request-path"><?= Html::encode($uri) ?></code><?php endif; ?>
                                <?= $this->render('_request_details', [
                                    'details' => $event['not_found'] ?? null,
                                    'userAgent' => (string)($event['ua'] ?? ''),
                                    'pattern' => (string)($event['pattern'] ?? ''),
                                ]) ?>
                            <?php else : ?>
                                <span class="waf-muted" aria-label="Запрос отсутствует">—</span>
                            <?php endif; ?>
                        </div>
                    </td>
                    <td role="cell" class="waf-cell-time"><time datetime="<?= date(DATE_ATOM, $time) ?>"><?= date('d.m.Y H:i', $time) ?></time></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
<?php endif; ?>
