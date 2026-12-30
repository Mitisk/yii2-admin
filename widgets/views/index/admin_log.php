<?php
/**
 * Виджет аудит-лога на дашборде: счётчики + лента действий.
 *
 * @var \yii\web\View                         $this
 * @var int                                    $actionsToday
 * @var int                                    $errorsToday
 * @var int                                    $errorsWeek
 * @var \Mitisk\Yii2Admin\models\AuditLog[]    $recentActions
 */

use yii\helpers\Html;
use yii\helpers\Url;
?>
<section class="db-activity wg-box db-panel">
        <div class="db-box-head">
            <h2><i class="icon-activity" aria-hidden="true"></i>Активность</h2>
            <a class="db-all" href="<?= Url::to(['/admin/log/index']) ?>">
                Весь журнал <i class="icon-arrow-right" aria-hidden="true"></i>
            </a>
        </div>

        <?php /* ── Счётчики ── */ ?>
        <div class="db-counts">
            <?php
            $cards = [
                [
                    'value' => $actionsToday,
                    'label' => 'Действий сегодня',
                    'icon'  => 'icon-edit-3',
                    'class' => 'stat-card--blue',
                ],
                [
                    'value' => $errorsToday,
                    'label' => 'Ошибок сегодня',
                    'icon'  => 'icon-alert-triangle',
                    'class' => $errorsToday > 0
                        ? 'stat-card--red'
                        : 'stat-card--green',
                ],
                [
                    'value' => $errorsWeek,
                    'label' => 'Ошибок за неделю',
                    'icon'  => 'icon-trending-up',
                    'class' => 'stat-card--gray',
                ],
            ];
            foreach ($cards as $c) : ?>
                <div class="db-count <?= $c['class'] ?>">
                    <i class="<?= $c['icon'] ?>" aria-hidden="true"></i>
                    <strong>
                        <?= $c['value'] ?>
                    </strong>
                    <span><?= $c['label'] ?></span>
                </div>
            <?php endforeach; ?>
        </div>

        <?php /* ── Лента ── */ ?>

        <?php if (empty($recentActions)) : ?>
            <div class="feed-empty">
                <i class="icon-inbox"></i>
                Действий пока нет
            </div>
        <?php else : ?>
            <div class="feed-list">
                <?php foreach ($recentActions as $log) :
                    $user = $log->user;
                    $userName = $user
                        ? Html::encode($user->name ?: $user->username)
                        : 'Система';
                    $modelUrl = $log->getModelUrl();
                    $modelLabel = Html::encode(
                        $log->model_label ?: ('ID: ' . $log->model_id)
                    );
                    $time = Yii::$app->formatter->asRelativeTime(
                        $log->created_at
                    );
                ?>
                <div class="feed-item">
                    <?php if ($user) : ?>
                        <span class="feed-avatar db-avatar" aria-hidden="true">
                            <?= Html::encode(mb_strtoupper(mb_substr($user->name ?: $user->username, 0, 1))) ?>
                            <?php if ($user->image): ?>
                                <?= Html::img($user->getAvatar(), ['alt' => '', 'loading' => 'lazy']) ?>
                            <?php endif; ?>
                        </span>
                    <?php else : ?>
                        <span class="feed-avatar feed-avatar--system">
                            <i class="icon-cpu"></i>
                        </span>
                    <?php endif; ?>

                    <div class="feed-body">
                        <span class="feed-user"><?= $userName ?></span>
                        <span class="feed-badge" style="<?= $log->getActionBadgeStyle() ?>">
                            <?= Html::encode($log->getActionLabel()) ?>
                        </span>
                        <?php if ($modelUrl) : ?>
                            <a href="<?= Html::encode($modelUrl) ?>"
                               class="feed-model"
                               title="<?= $modelLabel ?>">
                                <?= $modelLabel ?>
                            </a>
                        <?php else : ?>
                            <span class="feed-model"
                                  title="<?= $modelLabel ?>">
                                <?= $modelLabel ?>
                            </span>
                        <?php endif; ?>
                    </div>

                    <time class="feed-time"><?= $time ?></time>
                </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
</section>
