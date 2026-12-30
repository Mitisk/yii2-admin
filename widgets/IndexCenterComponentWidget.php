<?php

namespace Mitisk\Yii2Admin\widgets;

use Mitisk\Yii2Admin\models\AdminModel as AdminModelRecord;
use Mitisk\Yii2Admin\models\AdminWidgetComponent;
use Mitisk\Yii2Admin\core\models\AdminModel as AdminModelWrapper;
use Mitisk\Yii2Admin\core\components\ListColumns;
use Mitisk\Yii2Admin\core\components\ListViews;
use yii\base\Widget;

/**
 * Виджет центрального компонента на главной админ-странице.
 *
 * Выбирает компонент пользователя (AdminWidgetComponent) по user_id,
 * находит связанный AdminModel (по alias), создает обертку AdminModelWrapper
 * над реальным модельным классом, выполняет поиск c учетом фильтров из GET,
 * ограничивает пагинацию до 5 элементов и выводит GridView со столбцами,
 * предоставленными AdminModelWrapper::getGridColumns().
 *
 * @package Mitisk\Yii2Admin\widgets
 */
final class IndexCenterComponentWidget extends Widget
{
    /** Одни и те же ограничения для выбора раздела и показа закреплённого списка. */
    public static function resolve(?AdminModelRecord $component): ?AdminModelWrapper
    {
        if (!$component || !$component->view || !$component->alias || !$component->model_class) {
            return null;
        }
        try {
            if (!is_subclass_of($component->model_class, \yii\db\ActiveRecord::class)) return null;
            $wrapper = new AdminModelWrapper(\Yii::createObject($component->model_class), $component);
            return $wrapper->canList() ? $wrapper : null;
        } catch (\Throwable $e) {
            \Yii::warning(['component' => $component->id, 'error' => $e::class], __METHOD__);
            return null;
        }
    }

    public function run()
    {
        $userComponent = AdminWidgetComponent::findOne(['user_id' => \Yii::$app->user->id]);
        $adminModelWrapper = $userComponent ? self::resolve(AdminModelRecord::findOne([
            'alias' => $userComponent->component_alias,
        ])) : null;
        if (!$adminModelWrapper) {
            return $this->render('index/center-component', [
                'userComponent' => '',
                'userComponentModel' => null,
            ]);
        }

        $realModel = $adminModelWrapper->getModel();
        $formName = $realModel->formName();
        $preset = (int)$userComponent->getAttribute('preset_id');
        $views = new ListViews($adminModelWrapper);
        $context = $views->resolve(isset($views->views[$preset]) ? ['preset' => $preset] : []);
        $adminModelWrapper->listQuery = $context;
        $params = array_replace_recursive($context, \Yii::$app->request->get());
        $realModel->load($params);
        $filters = $formName === '' ? $params : ($params[$formName] ?? []);
        $dataProvider = $adminModelWrapper->search($filters['search'] ?? null, $realModel);
        $dataProvider->getSort()->params = $params;
        // Виджет также рендерится ответом ajax-widget/save-component.
        $dataProvider->getSort()->route = 'admin/default/index';
        // Параметр pageSize задает количество элементов на страницу; по умолчанию 20.
        if (isset($dataProvider->pagination)) {
            $dataProvider->pagination->route = 'admin/default/index';
            $dataProvider->pagination->pageSize = 5;
            $dataProvider->pagination->pageSizeLimit = [5, 5];
        }

        // Рендерим GridView с колонками, предоставленными моделью-оберткой.
        // Минимальная конфигурация GridView — передать dataProvider; здесь также передаем filterModel и классы.
        $adminModelWrapper->preloadRows($dataProvider->getModels());
        $componentHtml = GridView::widget([
            'dataProvider' => $dataProvider,
            'filterModel' => $adminModelWrapper->getModel(),
            // Массовые действия и выбор строк доступны только в полном списке.
            'columns' => array_values(array_filter(
                ListColumns::apply($views->columns, $views->layout),
                static fn($column) => ($column['class'] ?? null) !== \yii\grid\CheckboxColumn::class
            )),
        ]);

        // Возвращаем итоговый рендер секции.
        return $this->render('index/center-component', [
            'userComponent' => $componentHtml,
            'userComponentModel' => $adminModelWrapper,
            'presetName' => $views->views[$views->id]['name'] ?? null,
        ]);
    }
}
