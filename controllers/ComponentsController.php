<?php

namespace Mitisk\Yii2Admin\controllers;

use Mitisk\Yii2Admin\components\BaseController;
use Mitisk\Yii2Admin\components\FieldInferenceService;
use Mitisk\Yii2Admin\core\components\ListPageSize;
use Mitisk\Yii2Admin\components\ModelClassLocator;
use Mitisk\Yii2Admin\components\SelfUpdateService;
use Mitisk\Yii2Admin\components\WafBridge;
use Mitisk\Yii2Admin\models\AdminControllerMap;
use Mitisk\Yii2Admin\models\AdminModel;
use Mitisk\Yii2Admin\models\AdminModelInfo;
use Mitisk\Yii2Admin\models\AdminUserMap;
use Yii;
use yii\filters\AccessControl;
use yii\filters\VerbFilter;
use yii\helpers\ArrayHelper;
use yii\helpers\Html;
use yii\web\BadRequestHttpException;
use yii\web\NotFoundHttpException;
use yii\web\Response;

/**
 * Контроллер управления компонентами в админ-панели.
 */
class ComponentsController extends BaseController
{
    /**
     * Подключает фильтры доступа и HTTP-методов.
     * @return array
     */
    public function behaviors() : array
    {
        return [
            'access' => [
                'class' => AccessControl::class,
                'rules' => [
                    [
                        'allow' => true,
                        'roles' => ['superAdminRole'],
                    ],
                ],
            ],
            'verbs' => [
                'class' => VerbFilter::class,
                'actions' => [
                    'install' => ['POST'],
                    'uninstall' => ['POST'],
                    'preview-form' => ['POST'],
                ],
            ],
        ];
    }

    /**
     * Список доступных моделей (компонентов) с автодобавлением таблиц из БД.
     * @return string
     */
    public function actionIndex() : string
    {
        $db = Yii::$app->get('db', false);
        $schema = $db ? $db->getSchema() : null;

        if ($schema) {
            $tables = $schema->getTableNames();
            $exists = AdminModel::find()->select('table_name')->column();
            $tables = array_diff($tables, $exists, [$schema->getRawTableName(ListPageSize::TABLE)]);

            foreach ($tables as $tableName) {
                $model = new AdminModel();
                $model->name = $tableName;
                $model->table_name = $tableName;
                $model->save(false);
            }
        }

        $models = AdminModel::find()->where(['view' => 1])->all();

        $modelAdminControllerMap = new AdminControllerMap();
        $AdminControllerMapProvider = $modelAdminControllerMap->search(Yii::$app->request->queryParams);

        /** @var SelfUpdateService $updates */
        $updates = Yii::createObject(SelfUpdateService::class);
        $packageVersions = $updates->getInstalledVersions();
        ksort($packageVersions);

        return $this->render('index', [
            'models' => $models,
            'AdminControllerMapProvider' => $AdminControllerMapProvider,
            'dependencies' => [
                'packageVersions' => $packageVersions,
                'packageTypes' => $updates->getDependencyTypes(),
                'installAvailable' => $updates->getInstallAvailability($packageVersions),
                'canRun' => $updates->canRunInBackground(),
                'canRetryFinish' => $updates->canRunInBackground(SelfUpdateService::MODE_RETRY_FINISH),
                'contentEnabled' => $this->module->enableContent,
                'wafSupported' => WafBridge::isSupported(),
                'wafRunning' => WafBridge::isRunning(),
                'state' => $updates->getState(),
                'log' => $updates->readLog(),
                'yiiScript' => $updates->getYiiScript() ?? ($updates->getProjectRoot() . '/yii'),
                'phpPath' => $updates->findPhp() ?? 'php',
            ],
        ]);
    }

    public function actionCreateMap()
    {
        $model = new AdminControllerMap();
        if ($model->load(Yii::$app->request->post()) && $model->save()) {
            Yii::$app->session->setFlash('success', 'Controller map добавлен.');
            return $this->redirect(['update-map', 'id' => $model->id]);
        }
        return $this->render('create-map', compact('model'));
    }

    public function actionUpdateMap(int $id)
    {
        $model = AdminControllerMap::findOne($id);
        if ($model->load(Yii::$app->request->post()) && $model->save()) {
            Yii::$app->session->setFlash('success', 'Controller map обновлен.');
        }
        return $this->render('update-map', compact('model'));
    }

    public function actionDeleteMap(int $id)
    {
        AdminControllerMap::findOne($id)->delete();
        Yii::$app->session->setFlash('success', 'Controller map удален.');
        return $this->redirect(['index']);
    }

    /**
     * Редактирование конфигурации модели (компонента) и сборки формы.
     * @param int $id
     * @return string|Response
     * @throws NotFoundHttpException
     */
    public function actionUpdate(int $id)
    {
        $model = AdminModel::findOne($id);
        if (!$model) {
            throw new NotFoundHttpException('The requested page does not exist.');
        }

        if ($model->table_name == 'user') {
            return $this->updateUserComponent();
        }

        // PRG: после успешного сохранения делаем redirect
        if ($model->load(Yii::$app->request->post()) && $model->save()) {
            // Сохраняем инструкцию, если передана
            if ($model->model_class) {
                $infoPost = Yii::$app->request->post('AdminModelInfo');
                if (is_array($infoPost)) {
                    $criteria = ['model_class' => $model->model_class];
                    $info = AdminModelInfo::findOne($criteria)
                        ?? new AdminModelInfo($criteria);
                    $info->load($infoPost, '');
                    $info->save();
                }
            }
            Yii::$app->session->setFlash('success', 'Компонент обновлен.');
            return $this->redirect(['update', 'id' => $model->id]);
        }

        $db = Yii::$app->get('db', false);
        $schema = $db ? $db->getSchema() : null;
        $tableSchema = $schema ? $schema->getTableSchema($model->table_name) : null;

        $columnsNames = [];
        $allColumnsNames = [];

        if ($tableSchema) {
            foreach ($tableSchema->columns as $name => $column) {
                $allColumnsNames[] = $name;
                if (!$column->isPrimaryKey) {
                    $columnsNames[] = $name;
                }
            }
        }

        $modelInstance = null;
        $requiredColumns = [];
        $addedAttributes = [];
        $publicProps = [];

        if ($model->model_class) {
            if (!class_exists($model->model_class)) {
                Yii::$app->session->setFlash('error', 'Класс модели не найден.');
                $model->model_class = null;
            } else {
                $modelInstance = new $model->model_class();

                // Добавляем публичные свойства (виртуальные атрибуты) модели
                $publicProps = self::getPublicProperties($model->model_class);
                $columnsNames = ArrayHelper::merge($columnsNames, $publicProps);
                $allColumnsNames = ArrayHelper::merge($allColumnsNames, $publicProps);

                // Требуемые атрибуты по правилам
                foreach ((array)$modelInstance->rules() as $rule) {
                    if (isset($rule[1]) && $rule[1] === 'required') {
                        $attrs = is_array($rule[0]) ? $rule[0] : [$rule[0]];
                        $requiredColumns = array_merge($requiredColumns, $attrs);
                    }
                }
            }
        }

        if ($model->data) {
            $data = json_decode($model->data, true);
            if (is_array($data)) {
                $addedAttributes = ArrayHelper::map($data, 'name', 'name');
            }
        }

        $list = $model->list ? (is_array($model->list) ? $model->list : json_decode($model->list, true)) : ($allColumnsNames ?: []);
        $this->configureList($list, $allColumnsNames, $modelInstance, $model);
        $model->list = $list;

        // Нормализуем пул ссылок компонента
        $this->configureLinks($model);

        $publicStaticMethods = json_encode($model->model_class ? self::getPublicMethods($model->model_class) : []);
        $publicSaveMethods = json_encode($model->model_class ? self::getPublicMethods($model->model_class, true) : []);

        // Инференс конфигурации полей для визуального холста.
        // При любом сбое молча откатываемся к текущему поведению.
        $suggestions = [];
        if ($tableSchema || $modelInstance) {
            try {
                $inference = new FieldInferenceService(
                    $tableSchema,
                    $modelInstance,
                    json_decode($publicStaticMethods, true) ?: []
                );
                $suggestions = $inference->suggestAll($allColumnsNames, $requiredColumns);
            } catch (\Throwable $e) {
                Yii::warning(
                    'Инференс полей холста не удался: ' . $e->getMessage(),
                    __METHOD__
                );
            }
        }

        $auth = Yii::$app->authManager;
        $roles = $auth->getRoles();

        $info = $model->model_class
            ? AdminModelInfo::findOne(['model_class' => $model->model_class])
            : null;

        $modelClassCandidates = [];

        if (!$model->model_class) {
            $model->alias = $model->name;
            $model->name = null;
            $model->model_class = 'app\models\\';

            // Ищем ActiveRecord-классы приложения, привязанные к таблице
            // компонента, для автоподстановки на шаге базовой настройки
            $locator = $this->module instanceof \Mitisk\Yii2Admin\Module
                ? new ModelClassLocator($this->module->modelNamespaces)
                : new ModelClassLocator();
            try {
                $modelClassCandidates = $locator->findByTable(
                    (string) $model->table_name
                );
            } catch (\Throwable $e) {
                Yii::warning(
                    'Автопоиск класса модели не удался: ' . $e->getMessage(),
                    __METHOD__
                );
            }
        }

        return $this->render('update', compact(
            'model',
            'info',
            'columnsNames',
            'modelInstance',
            'requiredColumns',
            'addedAttributes',
            'allColumnsNames',
            'publicProps',
            'publicStaticMethods',
            'publicSaveMethods',
            'suggestions',
            'roles',
            'modelClassCandidates'
        ));
    }

    /**
     * Серверный предпросмотр формы записи по текущему (несохранённому)
     * JSON визуального холста. Данные компонента подменяются только
     * в памяти — в БД ничего не пишется.
     *
     * @param int $id ID компонента (AdminModel)
     * @return string HTML формы (renderAjax)
     * @throws NotFoundHttpException Если компонент или класс модели не найден
     * @throws BadRequestHttpException Если JSON некорректен или форма не собирается
     */
    public function actionPreviewForm(int $id): string
    {
        $component = AdminModel::findOne($id);
        if (!$component
            || !$component->model_class
            || !class_exists($component->model_class)
        ) {
            throw new NotFoundHttpException(
                'Компонент не найден или класс модели не задан.'
            );
        }

        $raw = Yii::$app->request->post('data');
        $decoded = is_string($raw) ? json_decode($raw, true) : null;
        if (!is_array($decoded)) {
            throw new BadRequestHttpException('Некорректный JSON холста.');
        }

        try {
            $instance = new $component->model_class();
            $core = new \Mitisk\Yii2Admin\core\models\AdminModel($instance);
        } catch (\Throwable $e) {
            throw new BadRequestHttpException(
                'Не удалось построить форму: ' . $e->getMessage()
            );
        }

        // Подменяем данные холста в памяти — без сохранения
        $component->data = json_encode($decoded, JSON_UNESCAPED_UNICODE);
        $core->component = $component;

        return $this->renderAjax('/core/_form_preview', ['model' => $core]);
    }

    public function updateUserComponent()
    {
        $maps = AdminUserMap::find()->all();
        return $this->render('update-user', compact('maps'));
    }

    public function actionAddUserMap()
    {
        Yii::$app->response->format = Response::FORMAT_JSON;
        $model = new AdminUserMap();
        if ($model->load(Yii::$app->request->post(), '') && $model->save()) {
            return ['success' => true, 'id' => $model->id, 'data' => $model->attributes];
        }
        return ['success' => false, 'errors' => $model->errors];
    }

    public function actionDeleteUserMap($id)
    {
        Yii::$app->response->format = Response::FORMAT_JSON;
        $model = AdminUserMap::findOne($id);
        if ($model && $model->delete()) {
            return ['success' => true];
        }
        return ['success' => false];
    }

    public function actionDelete($id)
    {
        AdminModel::updateAll(['view' => 0], ['id' => $id]);
        return $this->redirect(['index']);
    }

    /**
     * Имена публичных свойств класса.
     * @param string $className
     * @return array
     */
    private static function getPublicProperties(string $className): array
    {
        return array_map(
            static fn(\ReflectionProperty $property) => $property->getName(),
            (new \ReflectionClass($className))->getProperties(\ReflectionProperty::IS_PUBLIC)
        );
    }

    /**
     * Список методов класса для заполнения select-ов статическими массивами или сохранения через ActiveQuery.
     * @param string $className
     * @param bool $forSave Поиск методов для сохранения (ActiveQuery)
     * @return array<string,string>
     */
    private static function getPublicMethods(string $className, bool $forSave = false) : array
    {
        // Получаем все методы текущего класса
        $methods = get_class_methods($className);

        // Используем рефлексию для фильтрации методов
        $reflectionClass = new \ReflectionClass($className);
        $publicMethods = [];

        foreach ($methods as $method) {
            $reflectionMethod = $reflectionClass->getMethod($method);

            // Проверяем, что метод публичный, и что он определен в данном классе
            if ($reflectionMethod->isPublic() &&
                $reflectionMethod->getDeclaringClass()->getName() === $className) {

                //Поиск методов, возвращающих массив значений
                if (!$forSave) {
                    if ($reflectionMethod->isStatic()) {
                        // Пропускаем методы с обязательными параметрами
                        if ($reflectionMethod->getNumberOfRequiredParameters() > 0) {
                            continue;
                        }
                        // Вызываем метод статически
                        try {
                            $returnValue = $reflectionMethod->invoke(null);
                        } catch (\Throwable) {
                            continue;
                        }
                        // Проверяем, возвращает ли метод массив
                        if (is_array($returnValue)) {
                            $publicMethods[$method] = $className . '::' . $method . '()';
                        }
                    } else {
                        // Связи ActiveQuery (hasOne, hasMany, viaTable)
                        $returnType = $reflectionMethod->getReturnType();

                        if ($returnType
                            && $returnType->allowsNull() === false
                            && $returnType->getName() === \yii\db\ActiveQuery::class
                        ) {
                            $publicMethods[$method] = $className
                                . '::' . $method . '()';
                        }
                    }
                } else  {
                    //Поиск методов для сохранения значений
                    $returnType = $reflectionMethod->getReturnType();

                    if ($returnType && $returnType->allowsNull() === false && $returnType->getName() === \yii\db\ActiveQuery::class) {
                        $publicMethods[$method] = $className . '::' . $method . '()';
                    }
                }

            }
        }

        return $publicMethods;
    }

    /**
     * Строит структуру списка колонок для таблицы в админке.
     * @param array $list
     * @param array $allColumns Список имён колонок/атрибутов
     * @param object|null $modelInstance
     * @param AdminModel $model
     * @return void
     */
    private function configureList(array &$list, array $allColumns, ?object $modelInstance, AdminModel $model): void
    {
        $list['admin_number']['name'] = 'No';
        $list['admin_number']['description'] = 'Порядковый номер';

        $list['admin_checkbox']['name'] = 'Чекбокс';
        $list['admin_checkbox']['description'] = 'Выбрать строку';

        // Нормализация слотов-колонок для ссылок (admin_link_*)
        foreach ($list as $key => $cfg) {
            if (!is_string($key)) {
                continue;
            }
            if (strncmp($key, 'admin_link_', 11) !== 0) {
                continue;
            }
            $list[$key]['type']        = 'links';
            $list[$key]['name']        = (string)ArrayHelper::getValue(
                $cfg,
                'name',
                'Ссылки'
            );
            $list[$key]['description'] = 'Слот пользовательских ссылок';

            $items = ArrayHelper::getValue($cfg, 'items', []);
            if (!is_array($items)) {
                $items = [];
            }
            $filtered = [];
            foreach ($items as $v) {
                if (is_string($v) && $v !== '') {
                    $filtered[] = $v;
                }
            }
            $list[$key]['items'] = $filtered;
        }

        if ($modelInstance) {
            foreach ($allColumns as $column) {
                $list[$column] = is_array(ArrayHelper::getValue($list, $column, [])) ? ArrayHelper::getValue($list, $column, []) : [ArrayHelper::getValue($list, $column, [])];
                $list[$column]['name'] = $modelInstance->getAttributeLabel($column);
                $list[$column]['description'] = $column;
            }
        }

        $list['admin_actions']['name'] = 'Действия';
        $list['admin_actions']['description'] = '<i class="icon-eye js-list-actions ' . (ArrayHelper::getValue($list, 'admin_actions.data.view') ? 'active' : '') . '">'
            . Html::hiddenInput(Html::getInputName($model, 'list').'[admin_actions][data][view]', ArrayHelper::getValue($list, 'admin_actions.data.view', '0'))
            . '</i>
            <i class="icon-edit-3 js-list-actions ' . (ArrayHelper::getValue($list, 'admin_actions.data.update') ? 'active' : '') . '">'
            . Html::hiddenInput(Html::getInputName($model, 'list').'[admin_actions][data][update]', ArrayHelper::getValue($list, 'admin_actions.data.update', '0'))
            . '</i>
            <i class="icon-trash-2 js-list-actions ' . (ArrayHelper::getValue($list, 'admin_actions.data.delete') ? 'active' : '') . '">'
            . Html::hiddenInput(Html::getInputName($model, 'list').'[admin_actions][data][delete]', ArrayHelper::getValue($list, 'admin_actions.data.delete', '0'))
            . '</i>';
    }

    /**
     * Нормализует и валидирует JSON-пул ссылок компонента.
     * Гарантирует структуру: [{id,title,icon,color,url,target}, ...].
     *
     * @param AdminModel $model Компонент админки
     *
     * @return void
     */
    private function configureLinks(AdminModel $model): void
    {
        $raw = $model->links;
        if (is_string($raw) && $raw !== '') {
            $decoded = json_decode($raw, true);
            $raw = is_array($decoded) ? $decoded : [];
        }
        if (!is_array($raw)) {
            $raw = [];
        }

        $palette = \Mitisk\Yii2Admin\core\components\LinkPalette::class;
        $clean = [];
        foreach ($raw as $link) {
            if (!is_array($link)) {
                continue;
            }
            $id = (string)ArrayHelper::getValue($link, 'id', '');
            if ($id === '') {
                $id = 'lnk_' . substr(md5(uniqid('', true)), 0, 8);
            }
            $icon   = (string)ArrayHelper::getValue($link, 'icon', '');
            $color  = (string)ArrayHelper::getValue($link, 'color', '');
            $target = (string)ArrayHelper::getValue($link, 'target', '_self');

            $clean[] = [
                'id'     => $id,
                'title'  => (string)ArrayHelper::getValue($link, 'title', ''),
                'icon'   => $palette::isValidIcon($icon) ? $icon : '',
                'color'  => $palette::isValidColor($color) ? $color : '',
                'url'    => (string)ArrayHelper::getValue($link, 'url', ''),
                'target' => $palette::isValidTarget($target) ? $target : '_self',
            ];
        }

        $model->links = $clean;
    }
}
