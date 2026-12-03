<?php
/**
 * @var yii\web\View $this
 * @var Mitisk\Yii2Admin\models\SeoRule $model
 */

$this->title = $this->params['pageHeaderText'] = 'Редактирование SEO-правила';
$this->params['breadcrumbs'][] = ['label' => 'SEO-правила', 'url' => ['index']];
$this->params['breadcrumbs'][] = 'Редактирование';
?>

<?= $this->render('_form', ['model' => $model]) ?>
