<?php

use Mitisk\Yii2Admin\assets\WafAsset;
use yii\helpers\Html;

/** @var yii\web\View $this */
/** @var \Mitisk\Waf\Config $config */
/** @var string $tab */
/** @var bool $running */
/** @var array<string, mixed> $saved */
/** @var string $storageDir */
/** @var string $myIp */
/** @var string|null $untrustedProxy */
/** @var array{bans: int, active: int} $stats */
/** @var string $checkUri */
/** @var string|null $checkPattern */
/** @var int $blocksTotal */
/** @var int $blocksMatched */
/** @var int $blocksPage */
/** @var int $blocksPages */
/** @var bool $bulk */
/** @var array<int, array<string, mixed>> $blocks */
/** @var array<string, string> $blockReasons */
/** @var array{blockIp: string, blockReason: string} $blockFilter */
/** @var bool $blockFilterActive */
/** @var array<int, array<string, mixed>> $events */
/** @var int $eventsTotal */
/** @var array<string, array{string, string}> $eventActions */
/** @var array{eventQuery: string, eventAction: string} $eventFilter */

WafAsset::register($this);
$policy = !$config->enabled ? 'disabled' : ($config->observeOnly ? 'observe' : 'enabled');
[$modeLabel, $modeHint, $tone] = match (true) {
    !$running => ['Не подключён', 'WAF установлен, но не запустился для текущего запроса.', 'notice'],
    $policy === 'disabled' => ['Выключена', 'WAF пропускает все запросы.', 'neutral'],
    $policy === 'observe' => ['Наблюдение', 'WAF записывает срабатывания в журнал без блокировок.', 'notice'],
    default => ['Включена', 'WAF проверяет запросы и блокирует подозрительные адреса.', 'success'],
};
$allowed = \Mitisk\Waf\IpTools::inList($myIp, $config->allowIps);
$tabQuery = array_filter($blockFilter, static fn (string $value): bool => $value !== '');
if ($blocksPage > 1) {
    $tabQuery['blocksPage'] = $blocksPage;
}
$tabs = [
    'settings' => ['Настройки', 'fa-sliders-h'],
    'blocks' => ['Заблокированные', 'fa-ban'],
    'events' => ['Журнал', 'fa-list-alt'],
];
?>

<noscript><style>#preload { display: none !important; }</style></noscript>
<div class="waf" data-waf>
    <div class="waf-overview">
        <section class="waf-overview-state waf-surface">
            <span class="waf-shield waf-chip--<?= $tone ?>"><i class="fas fa-shield-alt" aria-hidden="true"></i></span>
            <div>
                <div class="waf-kpi-label">Защита сайта</div>
                <div class="waf-state-label"><?= Html::encode($modeLabel) ?></div>
                <p class="waf-muted"><?= Html::encode($modeHint) ?></p>
            </div>
        </section>

        <div class="waf-metrics">
            <?= Html::a(
                '<span class="waf-kpi-label">Активные блокировки</span><strong>' . number_format($stats['active'], 0, '.', ' ') . '</strong>',
                ['index', 'tab' => 'blocks', '#' => 'waf-tabs'] + $tabQuery,
                ['class' => 'waf-metric waf-surface', 'data-waf-go' => 'blocks']
            ) ?>
            <div class="waf-metric waf-surface">
                <span class="waf-kpi-label">Блокировки за 7 дней</span>
                <strong><?= number_format($stats['bans'], 0, '.', ' ') ?></strong>
            </div>
        </div>
    </div>

    <div class="waf-context">
        <span><i class="fas fa-network-wired" aria-hidden="true"></i> Ваш IP <code><?= Html::encode($myIp) ?></code>
            <?php if ($allowed) : ?><span class="waf-chip waf-chip--success">В белом списке</span><?php endif; ?>
        </span>
        <span>WAF <?= Html::encode(\Mitisk\Waf\LightweightWaf::VERSION) ?><span aria-hidden="true">·</span>
            <?= $config->overridden !== [] ? 'настройки из админки' : 'настройки из web/index.php' ?>
        </span>
    </div>

    <?php if (!$running) : ?>
        <div class="waf-alert">
            <i class="fas fa-exclamation-circle" aria-hidden="true"></i>
            <div>
                <strong>WAF установлен, но не подключён</strong>
                <p>Добавьте вызов сразу после автозагрузчика Composer в <code>web/index.php</code>.</p>
                <code class="waf-code-line">\Mitisk\Waf\LightweightWaf::run(['runtimePath' => __DIR__ . '/../runtime']);</code>
            </div>
        </div>
    <?php endif; ?>
    <?php if ($running && !$config->adminSettings) : ?>
        <div class="waf-alert">
            <i class="fas fa-exclamation-circle" aria-hidden="true"></i>
            <div>
                <strong>Настройки админки отключены в коде</strong>
                <p>Чтобы WAF применял их, включите <code>adminSettings</code> в <code>web/index.php</code>.</p>
            </div>
        </div>
    <?php endif; ?>
    <?php if ($untrustedProxy !== null) : ?>
        <div class="waf-alert">
            <i class="fas fa-exclamation-circle" aria-hidden="true"></i>
            <div>
                <strong>Проверьте доверенные прокси</strong>
                <p>Запрос пришёл за прокси, а WAF видит адрес <code><?= Html::encode($untrustedProxy) ?></code>.
                    Укажите <code>trustedProxies</code> и <code>trustedHeaders</code> в <code>web/index.php</code>.
                    До этого можно выбрать режим наблюдения.</p>
            </div>
        </div>
    <?php endif; ?>

    <nav class="waf-tabs" id="waf-tabs" aria-label="Разделы защиты">
        <?php foreach ($tabs as $name => [$label, $icon]) : ?>
            <a class="waf-tab" href="<?= Html::encode(\yii\helpers\Url::to(['index', 'tab' => $name, '#' => 'waf-tabs'] + $tabQuery)) ?>"
               data-waf-go="<?= $name ?>"<?= $tab === $name ? ' aria-current="page"' : '' ?>
               <?= $name === 'blocks' ? 'aria-label="Заблокированные (' . $blocksTotal . ')"' : '' ?>>
                <i class="fas <?= $icon ?>" aria-hidden="true"></i>
                <span><?= $label ?></span>
                <?php if ($name === 'blocks') : ?><span class="waf-tab-count" aria-hidden="true"><?= $blocksTotal ?></span><?php endif; ?>
            </a>
        <?php endforeach; ?>
    </nav>

    <section class="waf-pane" id="waf-settings" data-waf-pane="settings" aria-label="Настройки защиты" <?= $tab === 'settings' ? '' : 'hidden' ?>>
        <?= $this->render('_settings', compact('config', 'policy', 'bulk', 'saved', 'checkUri', 'checkPattern', 'myIp', 'allowed', 'storageDir')) ?>
    </section>
    <section class="waf-pane" id="waf-blocks" data-waf-pane="blocks" aria-label="Заблокированные адреса" <?= $tab === 'blocks' ? '' : 'hidden' ?>>
        <?= $this->render('_blocks', compact('config', 'bulk', 'blocks', 'blocksTotal', 'blocksMatched', 'blocksPage', 'blocksPages', 'blockReasons', 'blockFilter', 'blockFilterActive')) ?>
    </section>
    <section class="waf-pane" id="waf-events" data-waf-pane="events" aria-label="Журнал защиты" <?= $tab === 'events' ? '' : 'hidden' ?>>
        <?= $this->render('_events', compact('events', 'eventsTotal', 'eventActions', 'eventFilter')) ?>
    </section>
</div>
