<?php
/** @var $this \yii\web\View */
/** @var array $commands */

use yii\helpers\Html;

$this->title = 'Панель управления';
$this->params['customHeading'] = true;

\Mitisk\Yii2Admin\assets\IndexAsset::register($this);

$identity = Yii::$app->user->identity;
$name = $identity ? trim((string) ($identity->name ?: $identity->username)) : '';
$hour = (int) Yii::$app->formatter->asDate(time(), 'H');
$greeting = $hour < 5 ? 'Доброй ночи' : ($hour < 12 ? 'Доброе утро' : ($hour < 18 ? 'Добрый день' : 'Добрый вечер'));
?>
<div class="db-home">
    <header class="db-hello">
        <div class="db-hello__text">
            <h1><?= $greeting ?><?= $name !== '' ? ', ' . Html::encode($name) : '' ?></h1>
            <div class="db-hello__date">
                <i class="icon-calendar" aria-hidden="true"></i>
                <span><?= Html::encode(Yii::$app->formatter->asDate(time(), 'EEEE, d MMMM yyyy')) ?></span>
            </div>
        </div>
        <div class="db-tools">
            <button type="button" class="db-action dashboard-add-top-widget-section" aria-haspopup="dialog" aria-controls="addWidgetModal">
                <i class="icon-grid" aria-hidden="true"></i>Добавить виджет
            </button>
            <?php if ($commands): ?>
                <div class="dropdown">
                    <button class="db-action db-action--primary" id="db-create" type="button" data-bs-toggle="dropdown" aria-expanded="false">
                        <i class="icon-plus" aria-hidden="true"></i>Создать<i class="icon-chevron-down" aria-hidden="true"></i>
                    </button>
                    <div class="dropdown-menu dropdown-menu-end db-commands" aria-labelledby="db-create">
                        <?php foreach ($commands as $item):
                            $icon = match ($item['key']) {
                                'create:user' => 'user-plus', 'create:page' => 'file-text',
                                'create:content-block' => 'layers', default => 'plus-square',
                            }; ?>
                            <a href="<?= Html::encode($item['url']) ?>">
                                <i class="icon-<?= $icon ?>" aria-hidden="true"></i>
                                <?= Html::encode($item['detail'] ?? $item['title']) ?>
                            </a>
                        <?php endforeach; ?>
                    </div>
                </div>
            <?php endif; ?>
        </div>
    </header>
    <?= \Mitisk\Yii2Admin\widgets\IndexTopWidget::widget() ?>
    <?= \Mitisk\Yii2Admin\widgets\IndexCenterWidget::widget() ?>
    <?= \Mitisk\Yii2Admin\widgets\IndexAdminLogWidget::widget() ?>
</div>
