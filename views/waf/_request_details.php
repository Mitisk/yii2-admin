<?php

use yii\helpers\Html;

/** @var array{count: int, window: int, paths: string[]}|null $details */
/** @var string $pattern */
/** @var string $userAgent */

if ($details === null && $pattern === '' && $userAgent === '') {
    return;
}
?>
<details class="waf-path-details">
    <summary>
        <?php if ($details !== null) : ?>
            Уникальных путей: <?= (int)$details['count'] ?> за окно в <?= (int)$details['window'] ?> сек.
        <?php else : ?>
            Детали запроса
        <?php endif; ?>
    </summary>
    <div class="waf-request-extra">
        <?php if ($details !== null) : ?>
            <?php if (count($details['paths']) < $details['count']) : ?>
                <small>Последние пути (<?= count($details['paths']) ?> из <?= (int)$details['count'] ?>)</small>
            <?php endif; ?>
            <ul>
                <?php foreach ($details['paths'] as $path) : ?>
                    <li><code><?= Html::encode($path) ?></code></li>
                <?php endforeach; ?>
            </ul>
        <?php endif; ?>
        <?php if ($pattern !== '' || $userAgent !== '') : ?>
            <dl>
                <?php if ($pattern !== '') : ?><dt>Шаблон</dt><dd><code><?= Html::encode($pattern) ?></code></dd><?php endif; ?>
                <?php if ($userAgent !== '') : ?><dt>User-Agent</dt><dd><?= Html::encode($userAgent) ?></dd><?php endif; ?>
            </dl>
        <?php endif; ?>
    </div>
</details>
