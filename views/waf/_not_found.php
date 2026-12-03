<?php

use yii\helpers\Html;

/** @var array{count: int, window: int, paths: string[]}|null $details */
if (!is_array($details)) {
    return;
}
$paths = $details['paths'];
?>
<details class="mt-2">
    <summary>Уникальных путей: <?= (int)$details['count'] ?> за окно в <?= (int)$details['window'] ?> сек.</summary>
    <?php if (count($paths) < $details['count']) : ?>
        <small>Последние пути (<?= count($paths) ?> из <?= (int)$details['count'] ?>)</small>
    <?php endif; ?>
    <ul class="mb-0">
        <?php foreach ($paths as $path) : ?>
            <li><code><?= Html::encode($path) ?></code></li>
        <?php endforeach; ?>
    </ul>
</details>
