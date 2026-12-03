<?php

use yii\helpers\Html;

/** @var string $url */
/** @var list<array<string, mixed>> $matches */
/** @var bool $hasMoreMatches */

$winner = $matches[0] ?? null;
$pattern = '^' . preg_quote($url, '#') . '$';
?>

<div class="seo-result">
    <?php if ($winner === null) : ?>
        <div class="seo-result-heading">
            <div>
                <h3>Активных совпадений нет</h3>
                <code><?= Html::encode($url) ?></code>
            </div>
            <?php if (mb_strlen($pattern) <= 255) : ?>
                <?= Html::a('Создать правило для URL', ['create', 'pattern' => $pattern], ['class' => 'seo-button']) ?>
            <?php endif; ?>
        </div>
    <?php else : ?>
        <div class="seo-result-heading">
            <div>
                <span class="seo-pill seo-pill--success">Применится</span>
                <h3><?= Html::encode($winner['title'] ?: 'Правило №' . $winner['id']) ?></h3>
                <code><?= Html::encode($winner['pattern']) ?></code>
                <span class="seo-priority">Приоритет <?= (int)$winner['priority'] ?></span>
            </div>
            <?= Html::a('Редактировать', ['update', 'id' => $winner['id']], ['class' => 'seo-button']) ?>
        </div>
        <div class="seo-preview-box seo-search-preview">
            <span class="seo-preview-url"><?= Html::encode($url) ?></span>
            <strong><?= Html::encode($winner['title'] ?: 'В правиле нет заголовка') ?></strong>
            <p><?= Html::encode($winner['description'] ?: 'В правиле нет описания') ?></p>
        </div>
        <?php if ($winner['robots']) : ?>
            <p class="seo-rule-description">Robots <code><?= Html::encode($winner['robots']) ?></code></p>
        <?php endif; ?>
        <p class="seo-rule-description">Показаны данные правила. Значения переменных подставляет код сайта.</p>

        <?php if (count($matches) > 1) : ?>
            <details class="seo-overlaps">
                <summary>Другие совпадения<?= $hasMoreMatches ? ' (первые 5)' : '' ?></summary>
                <ul>
                    <?php foreach (array_slice($matches, 1) as $rule) : ?>
                        <li>
                            <?= Html::a(Html::encode($rule['pattern']), ['update', 'id' => $rule['id']]) ?>
                            <span class="seo-priority">Приоритет <?= (int)$rule['priority'] ?></span>
                        </li>
                    <?php endforeach; ?>
                </ul>
            </details>
        <?php endif; ?>
    <?php endif; ?>
</div>
