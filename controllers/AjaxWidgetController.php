<?php

namespace Mitisk\Yii2Admin\controllers;

use Mitisk\Yii2Admin\widgets\IndexCenterComponentWidget;
use Mitisk\Yii2Admin\components\DashboardWidgets;
use Yii;
use yii\web\Controller;
use yii\web\Response;
use Mitisk\Yii2Admin\models\AdminWidget;
use Mitisk\Yii2Admin\models\AdminModel;
use Mitisk\Yii2Admin\models\AdminWidgetComponent;

class AjaxWidgetController extends Controller
{
    /**
     * Добавить виджет на главную: зарегистрированный — любой пользователь админки,
     * произвольный класс (наследник yii\base\Widget) — только супер-администратор.
     */
    public function actionAdd()
    {
        Yii::$app->response->format = Response::FORMAT_JSON;

        $request = Yii::$app->request;
        if (!$request->isPost) {
            return ['success' => false, 'message' => 'Неверный запрос'];
        }

        $widgetClass = $request->post('class');
        if (!is_string($widgetClass) || trim($widgetClass) === '') {
            return ['success' => false, 'message' => 'Выберите виджет'];
        }

        try {
            $widget = DashboardWidgets::add(
                (int) Yii::$app->user->id,
                $widgetClass,
                Yii::$app->user->can('superAdminRole')
            );
        } catch (\DomainException $e) {
            return ['success' => false, 'message' => $e->getMessage()];
        }

        $html = $this->renderWidgetHtml($widget);
        if (trim($html) === '') {
            // Виджет ничего не показал (нет прав или данных) — на главной ему делать нечего
            $widget->published = 0;
            $widget->save(false);
            return ['success' => false, 'message' => 'Виджет не показывает данные для вашей роли.'];
        }

        return [
            'success' => true,
            'html' => $html,
            'alias' => $widget->alias,
            'message' => 'Виджет добавлен',
        ];
    }

    public function actionUpdateOrder()
    {
        \Yii::$app->response->format = \yii\web\Response::FORMAT_JSON;

        $request = \Yii::$app->request;

        if (!$request->isPost) {
            return ['success' => false, 'message' => 'Неверный запрос'];
        }

        // SortableJS отправляет JSON-массив алиасов
        $aliasesJson = $request->post('aliases');
        $aliases = json_decode($aliasesJson, true);
        $userId = \Yii::$app->user->id;

        if (empty($aliases) || !is_array($aliases)) {
            return ['success' => false, 'message' => 'Список виджетов пуст'];
        }

        // Удалим дубликаты, сохраняя порядок
        $seen = [];
        $orderedAliases = [];
        foreach ($aliases as $al) {
            if (!isset($seen[$al])) {
                $seen[$al] = true;
                $orderedAliases[] = $al;
            }
        }

        $transaction = \Yii::$app->db->beginTransaction();

        try {
            //Собираем alias, которые уже есть у пользователя
            $userHas = AdminWidget::find()
                ->select(['alias'])
                ->where(['user_id' => $userId])
                ->andWhere(['alias' => $orderedAliases])
                ->indexBy('alias')
                ->asArray()
                ->all();

            //Определяем недостающие alias
            $missing = [];
            foreach ($orderedAliases as $al) {
                if (!isset($userHas[$al])) {
                    $missing[] = $al;
                }
            }

            if (!empty($missing)) {
                // Берем «шаблонные» записи без user_id (общие) по недостающим alias
                $templates = AdminWidget::find()
                    ->where(['user_id' => null])
                    ->andWhere(['alias' => $missing])
                    ->all();

                // Индексируем шаблоны по alias для быстрого доступа
                $tplByAlias = [];
                foreach ($templates as $tpl) {
                    $tplByAlias[$tpl->alias] = $tpl;
                }

                // Копируем недостающие для пользователя
                foreach ($missing as $al) {
                    if (!isset($tplByAlias[$al])) {
                        // Если нет шаблона — можно либо пропустить, либо бросить исключение
                        // Бросим исключение, чтобы фронт понял, что порядок сохранить нельзя
                        throw new \RuntimeException("Шаблон виджета с alias '{$al}' не найден");
                    }

                    $tpl = $tplByAlias[$al];
                    $copy = new AdminWidget();
                    // Скопируем безопасно нужные атрибуты
                    $copy->alias = $tpl->alias;
                    $copy->class = $tpl->class;
                    $copy->published = (int)$tpl->published ?: 1;
                    // Назначим ordering временно в конец; далее перезапишем циклом ниже
                    $copy->ordering = 999999;
                    $copy->user_id = $userId;

                    if (!$copy->save()) {
                        $errors = implode(', ', $copy->getFirstErrors());
                        throw new \RuntimeException("Не удалось скопировать виджет '{$al}': {$errors}");
                    }
                }
            }

            // Обновляем ordering в соответствии с поступившим массивом
            foreach ($orderedAliases as $index => $alias) {
                AdminWidget::updateAll(
                    ['ordering' => $index + 1],
                    ['alias' => $alias, 'user_id' => $userId]
                );
            }

            $transaction->commit();
            return ['success' => true, 'message' => 'Порядок обновлен'];
        } catch (\Throwable $e) {
            $transaction->rollBack();
            return ['success' => false, 'message' => 'Ошибка обновления порядка: ' . $e->getMessage()];
        }
    }

    public function actionHide()
    {
        Yii::$app->response->format = Response::FORMAT_JSON;

        $request = Yii::$app->request;

        if ($request->isPost) {
            $alias = $request->post('alias');
            $userId = Yii::$app->user->id;

            if (empty($alias)) {
                return ['success' => false, 'message' => 'Alias не указан'];
            }

            $widget = AdminWidget::findOne(['alias' => $alias, 'user_id' => $userId]);

            if (!$widget) {
                $find = AdminWidget::find()->where(['alias' => $alias, 'user_id' => null, 'published' => 1])->one();

                if ($find) {
                    $widget = new AdminWidget();
                    $widget->setAttributes($find->getAttributes());
                    $widget->user_id = $userId;
                }
            }

            if (!$widget) {
                return ['success' => false, 'message' => 'Виджет не найден'];
            }

            $widget->published = 0;

            if ($widget->save()) {
                // Класс и название — чтобы страница сразу предложила вернуть виджет
                return [
                    'success' => true,
                    'message' => 'Виджет скрыт',
                    'class' => ltrim((string) $widget->class, '\\'),
                    'title' => DashboardWidgets::title((string) $widget->class),
                ];
            } else {
                return ['success' => false, 'message' => 'Ошибка скрытия виджета'];
            }
        }

        return ['success' => false, 'message' => 'Неверный запрос'];
    }

    private function renderWidgetHtml($widget): string
    {
        $widgetClass = $widget->class;
        try {
            return (string) $widgetClass::widget();
        } catch (\Throwable $e) {
            Yii::error('Виджет главной ' . $widgetClass . ': ' . $e->getMessage(), __METHOD__);
            return '';
        }
    }

    // Рендер HTML попапа со списком компонентов
    public function actionComponentPopup()
    {
        $components = [];
        foreach (AdminModel::find()->where(['view' => 1])->orderBy(['name' => SORT_ASC])->all() as $component) {
            if ($component->name && IndexCenterComponentWidget::resolve($component)) {
                $components[] = $component;
            }
        }
        return $this->renderPartial('_component_popup', [
            'components' => $components,
            'current' => AdminWidgetComponent::findOne(['user_id' => Yii::$app->user->id])?->component_alias,
        ]);
    }

    public function actionSaveComponent()
    {
        Yii::$app->response->format = Response::FORMAT_JSON;
        $alias = Yii::$app->request->post('alias');
        if (!is_string($alias) || $alias === '' || !IndexCenterComponentWidget::resolve(AdminModel::findOne(['alias' => $alias]))) {
            return ['success' => false, 'message' => 'Раздел недоступен. Выберите другой.'];
        }

        $userId = Yii::$app->user->id;
        $model = AdminWidgetComponent::findOne(['user_id' => $userId]) ?? new AdminWidgetComponent();
        if ($model->isNewRecord) {
            $model->user_id = $userId;
            $model->created_at = time();
        }
        if ($model->component_alias !== $alias) {
            $model->component_alias = $alias;
            $model->preset_id = null;
        }
        $model->updated_at = time();
        if (!$model->save()) {
            return ['success' => false, 'message' => 'Не удалось сохранить выбор раздела.'];
        }

        return ['success' => true, 'html' => IndexCenterComponentWidget::widget()];
    }
}
