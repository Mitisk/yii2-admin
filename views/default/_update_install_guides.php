<?php

use Mitisk\Yii2Admin\components\SelfUpdateService;
use yii\helpers\Html;

/** @var array<string, array<string, mixed>> $addons */
/** @var array<string, string|null> $packageVersions */
/** @var bool $contentEnabled */
/** @var bool $wafRunning */

$wafBootstrap = <<<'PHP'
\Mitisk\Waf\LightweightWaf::run([
    'runtimePath' => __DIR__ . '/../runtime',
]);
PHP;
?>

<?php foreach ($addons as $mode => $addon) :
    if (!array_key_exists($addon['package'], $packageVersions)) {
        continue;
    }
    $waf = $mode === SelfUpdateService::MODE_INSTALL_WAF;
    $titleId = 'update-guide-title-' . $mode; ?>
    <dialog class="upd-guide" id="update-guide-<?= Html::encode($mode) ?>" aria-labelledby="<?= Html::encode($titleId) ?>">
        <div class="upd-guide-body">
            <header class="upd-guide-heading">
                <span class="upd-release-icon" aria-hidden="true"><i class="fas <?= Html::encode($addon['icon']) ?>"></i></span>
                <div>
                    <div class="upd-caption">Пакет установлен</div>
                    <h2 id="<?= Html::encode($titleId) ?>"><?= $waf ? 'Подключение WAF к сайту' : 'Как начать работу с контентом' ?></h2>
                </div>
            </header>

            <?php if ($waf) : ?>
                <?php if ($wafRunning) : ?>
                    <p>WAF уже подключён к сайту. Правила и журнал доступны в разделе «Защита».</p>
                <?php else : ?>
                    <p>Откройте <code>web/index.php</code>. Добавьте этот вызов после подключения <code>vendor/autoload.php</code> и до подключения <code>Yii.php</code>.</p>
                    <div class="upd-command">
                        <div class="upd-command-heading">
                            <strong>Фрагмент для <code>web/index.php</code></strong>
                            <button type="button" class="upd-button upd-button--small" data-update-copy="update-waf-bootstrap">
                                <i class="far fa-copy" aria-hidden="true"></i><span>Копировать</span>
                            </button>
                        </div>
                        <pre class="upd-command-code" id="update-waf-bootstrap"><?= Html::encode($wafBootstrap) ?></pre>
                    </div>
                    <p class="upd-muted">Укажите путь к каталогу <code>runtime</code>, доступному PHP для записи. После сохранения откройте «Защиту», чтобы проверить подключение.</p>
                <?php endif; ?>
                <?php if (!empty($addon['settings'])) : ?>
                    <div class="upd-actions">
                        <?= Html::a('Открыть «Защиту»', $addon['settings'], ['class' => 'upd-button upd-button--primary']) ?>
                    </div>
                <?php endif; ?>
            <?php else : ?>
                <?php if ($contentEnabled) : ?>
                    <p>Админка подключает модуль при запуске. Редакторы доступны в разделе «Контент».</p>
                    <div class="upd-actions">
                        <?= Html::a('Открыть страницы', ['/admin/page/index'], ['class' => 'upd-button upd-button--primary']) ?>
                        <?= Html::a('Текстовые блоки', ['/admin/content-block/index'], ['class' => 'upd-button']) ?>
                    </div>
                <?php else : ?>
                    <p>Чтобы включить раздел «Контент», задайте <code>'enableContent' =&gt; true</code> в настройках модуля <code>admin</code> в веб- и консольном конфиге.</p>
                <?php endif; ?>
                <p class="upd-muted">Чтобы оставить редакторы без публичных страниц, задайте <code>'enablePublicPages' =&gt; false</code> в веб-конфиге модуля <code>admin</code>.</p>
            <?php endif; ?>

            <form method="dialog" class="upd-guide-footer">
                <?= Html::a($addon['docsLabel'], $addon['docsUrl']) ?>
                <button class="upd-button" type="submit" autofocus>Закрыть</button>
            </form>
        </div>
    </dialog>
<?php endforeach; ?>
