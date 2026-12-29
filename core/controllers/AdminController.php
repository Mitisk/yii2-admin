<?php
namespace Mitisk\Yii2Admin\core\controllers;

use Mitisk\Yii2Admin\components\AuditService;
use Mitisk\Yii2Admin\components\BaseController;
use Mitisk\Yii2Admin\core\components\BatchEditor;
use Mitisk\Yii2Admin\core\components\ListViews;
use Mitisk\Yii2Admin\core\components\ListPageSize;
use Mitisk\Yii2Admin\core\components\RecordEditor;
use Mitisk\Yii2Admin\core\components\RecordWriter;
use Mitisk\Yii2Admin\core\components\XlsxExporter;
use Mitisk\Yii2Admin\core\models\AdminModel;
use Mitisk\Yii2Admin\models\AdminModel as ComponentRecord;
use Yii;
use yii\data\ActiveDataProvider;
use yii\db\BaseActiveRecord;
use yii\filters\VerbFilter;
use yii\filters\AccessControl;
use yii\web\BadRequestHttpException;
use yii\web\ForbiddenHttpException;
use yii\web\HttpException;
use yii\web\NotFoundHttpException;
use yii\web\Response;

class AdminController extends BaseController
{
    /** @var string ClassName of model */
    protected $_modelName;

    /** @var string Шаблон листинга */
    public $actionIndexTemplate = 'index';

    /** @var string Шаблон формы создания */
    public $actionCreateTemplate = 'create';

    /** @var string Шаблон формы редактирования */
    public $actionUpdateTemplate = 'update';

    /** @var string Шаблон просмотра */
    public $actionViewTemplate = 'view';

    /** @var string Шаблон формы */
    public $formTemplate = '_form';

    /**
     * {@inheritdoc}
     */
    public function behaviors()
    {
        return [
            'access' => [
                'class' => AccessControl::class,
                'rules' => [
                    // Просмотр списка и карточки
                    [
                        'actions' => ['index', 'view', 'page-size', 'export', 'list-settings', 'selection', 'batch'],
                        'allow' => true,
                        'roles' => ['@'],
                        'matchCallback' => function () {
                            return Yii::$app->user->can($this->_modelName . '\view') ||
                                Yii::$app->user->can('admin');
                        },
                    ],
                    // Создание
                    [
                        'actions' => ['create'],
                        'allow' => true,
                        'roles' => ['@'],
                        'matchCallback' => function () {
                            return Yii::$app->user->can($this->_modelName . '\create') ||
                                Yii::$app->user->can('admin');
                        },
                    ],
                    // Обновление
                    [
                        'actions' => ['update', 'update-attribute'],
                        'allow' => true,
                        'roles' => ['@'],
                        'matchCallback' => function () {
                            return Yii::$app->user->can($this->_modelName . '\update') ||
                                Yii::$app->user->can('admin');
                        },
                    ],

                    // Удаление
                    [
                        'actions' => ['delete', 'batch-delete'],
                        'allow' => true,
                        'roles' => ['@'],
                        'matchCallback' => function () {
                            return Yii::$app->user->can($this->_modelName . '\delete') ||
                                Yii::$app->user->can('admin');
                        },
                    ],
                    // Инструкция
                    [
                        'actions' => ['instruction'],
                        'allow' => true,
                        'roles' => ['@'],
                    ],
                ],
            ],
            'verbs' => [
                'class' => VerbFilter::class,
                'actions' => [
                    'delete' => ['POST'],
                    'batch-delete' => ['POST'],
                    'batch' => ['POST'],
                    'selection' => ['POST'],
                    'list-settings' => ['POST'],
                    'page-size' => ['POST'],
                    'export' => ['GET'],
                ],
            ],
        ];
    }

    public function beforeAction($action)
    {
        $this->_modelName = $this->resolveModelClass(Yii::$app->request->get('model_class'));
        return parent::beforeAction($action);
    }

    /**
     * model_class приходит из адреса (/admin/core/<action>/?model_class=...), поэтому принимаем
     * только класс активного компонента админки. Реестр проверяется до class_exists(),
     * чтобы произвольная строка не уходила в автозагрузчик.
     *
     * @param mixed $modelClass
     * @return string
     * @throws NotFoundHttpException
     */
    private function resolveModelClass($modelClass): string
    {
        if (!is_string($modelClass) || $modelClass === '') {
            throw new NotFoundHttpException('Раздел не найден.');
        }

        $registered = ComponentRecord::find()
            ->where(['model_class' => $modelClass, 'view' => 1])
            ->exists();

        if (!$registered
            || !class_exists($modelClass)
            || !is_subclass_of($modelClass, BaseActiveRecord::class)
        ) {
            throw new NotFoundHttpException('Раздел не найден.');
        }

        return $modelClass;
    }

    public function actionIndex()
    {
        /** @var AdminModel $model */
        $model = new AdminModel(
            \Yii::createObject(['class' => $this->_modelName])
        );

        $views = new ListViews($model);
        $query = $views->resolve($this->listQuery($model, Yii::$app->request->getQueryParams()), true);
        $dataProvider = $this->searchList($model, $query);
        $this->configurePagination($model, $dataProvider, $query);

        return $this->render($this->actionIndexTemplate, [
            'model' => $model,
            'dataProvider' => $dataProvider,
            'views' => $views,
        ]);
    }

    public function actionExport(): Response
    {
        $model = new AdminModel(Yii::createObject(['class' => $this->_modelName]));
        if (!$model->canExport()) {
            throw new ForbiddenHttpException('Экспорт для этой сущности недоступен.');
        }
        if (!XlsxExporter::isAvailable()) {
            throw new HttpException(503, 'Для экспорта в XLSX требуется библиотека OpenSpout.');
        }

        $query = (new ListViews($model))->resolve($this->listQuery($model, Yii::$app->request->getQueryParams()));
        $dataProvider = $this->searchList($model, $query);
        $this->configureSort($dataProvider, $query);

        return XlsxExporter::download($model, $dataProvider);
    }

    public function actionListSettings(): Response
    {
        $model = new AdminModel(Yii::createObject($this->_modelName));
        $views = new ListViews($model);
        $query = $views->resolve($this->listQuery($model, Yii::$app->request->get('list')));
        $post = Yii::$app->request->post();
        if (($post['operation'] ?? null) === 'width') {
            return $this->asJson($views->resize($post['column'] ?? null, $post['width'] ?? null));
        }
        $model->listQuery = Yii::$app->db->transaction(static fn () => $views->change($post, $query));
        Yii::$app->session->setFlash('success', match ($post['operation']) {
            'dashboard' => 'На главной обновлён виджет раздела.',
            'delete' => 'Представление удалено.',
            'layout', 'reset' => 'Настройки таблицы сохранены.',
            'default' => 'Представление по умолчанию изменено.',
            default => 'Представление сохранено.',
        });
        return $this->redirect($model->getUrls('index'), 303);
    }

    public function actionSelection(): Response
    {
        $model = new AdminModel(Yii::createObject($this->_modelName));
        $query = (new ListViews($model))->resolve($this->listQuery($model, Yii::$app->request->get('list')));
        $provider = $this->searchList($model, $query);
        return $this->asJson(['ids' => array_map('strval', $provider->query->select('id')->column())]);
    }

    public function actionBatch(): Response
    {
        $model = new AdminModel(Yii::createObject($this->_modelName));
        $views = new ListViews($model);
        $model->listQuery = $views->resolve($this->listQuery($model, Yii::$app->request->get('list')));
        $provider = $this->searchList($model, $model->listQuery);
        $operation = Yii::$app->request->post('operation');
        $ids = BatchEditor::ids(Yii::$app->request->post('selection'));
        if ($operation === 'export') {
            if (!$model->canExport() || !XlsxExporter::isAvailable()) {
                throw new ForbiddenHttpException('Экспорт недоступен.');
            }
            BatchEditor::scope($provider->query, $ids);
            $this->configureSort($provider, $model->listQuery);
            return XlsxExporter::download($model, $provider);
        }
        $actions = BatchEditor::actions($model, $views->labels);
        if (!is_string($operation) || !isset($actions[$operation])) {
            throw new ForbiddenHttpException('Массовое действие недоступно.');
        }
        BatchEditor::scope($provider->query, $ids);
        try {
            $count = BatchEditor::apply($model, $provider->query, $ids, $actions[$operation], Yii::$app->request->post('value'));
            Yii::$app->session->setFlash('success', "Изменено записей: $count из " . count($ids));
        } catch (\DomainException $e) {
            Yii::$app->session->setFlash('error', 'Изменения отменены. ' . $e->getMessage());
        }
        return $this->redirect($model->getUrls('index'), 303);
    }

    private function searchList(AdminModel $model, array $query): ActiveDataProvider
    {
        $filterModel = $model->getModel();
        $filterModel->load($query);

        $formName = $filterModel->formName();
        $filters = $formName === '' ? $query : ($query[$formName] ?? []);

        return $model->search($filters['search'] ?? null, $filterModel);
    }

    public function actionPageSize(): Response
    {
        $pageSize = ListPageSize::parse(Yii::$app->request->post('per-page'));
        if ($pageSize === null) {
            throw new BadRequestHttpException('Недопустимый размер страницы.');
        }

        $model = new AdminModel(Yii::createObject(['class' => $this->_modelName]));
        $query = $this->listQuery($model, Yii::$app->request->get('list'));
        $userId = (int) Yii::$app->user->id;
        $oldSize = $query['per-page'] ?? ListPageSize::forUser($model->component, $userId);
        $offset = (($query['page'] ?? 1) - 1) * $oldSize;

        ListPageSize::remember($model->component, $userId, $pageSize);
        $model->listQuery = array_replace($query, [
            'page' => intdiv($offset, $pageSize) + 1,
            'per-page' => $pageSize,
        ]);

        return $this->redirect($model->getUrls('index'), 303);
    }

    private function configurePagination(AdminModel $model, ActiveDataProvider $provider, array $query): void
    {
        $pagination = $provider->getPagination();
        $pageSize = $query['per-page'] ?? ListPageSize::forUser($model->component, (int) Yii::$app->user->id);
        $pagination->pageParam = 'page';
        $pagination->pageSizeParam = 'per-page';
        $pagination->params = $query + ['page-alias' => $model->component->alias];
        $pagination->setPageSize($pageSize);

        $sortParams = array_replace($pagination->params, ['per-page' => $pageSize]);
        unset($sortParams['page']);
        $this->configureSort($provider, $sortParams);

        $pagination->totalCount = $provider->getTotalCount();
        $model->listQuery = array_replace($query, [
            'page' => $pagination->getPage() + 1,
            'per-page' => $pageSize,
        ]);
        $pagination->params = $model->listQuery + ['page-alias' => $model->component->alias];
    }

    private function configureSort(ActiveDataProvider $provider, array $params): void
    {
        $sort = $provider->getSort();
        $sort->sortParam = 'sort';
        $sort->params = $params;
        if (isset($sort->attributes['id'])) {
            $sort->defaultOrder ??= ['id' => SORT_DESC];
            foreach ($sort->attributes as &$attribute) {
                $attribute['asc'] += ['id' => SORT_ASC];
                $attribute['desc'] += ['id' => SORT_DESC];
            }
            unset($attribute);
        }

    }

    /** Оставляет только параметры списка, без маршрута и идентификатора записи. */
    private function listQuery(AdminModel $model, mixed $input): array
    {
        if (!is_array($input)) {
            return [];
        }

        $query = [];
        $formName = $model->getModel()->formName();
        if ($formName === '') {
            $fields = array_flip([...$model->getModel()->safeAttributes(), 'search']);
            $query = array_intersect_key($input, $fields);
            unset($query['page'], $query['per-page'], $query['sort'], $query['page-alias'], $query['model_class']);
        } elseif (isset($input[$formName]) && is_array($input[$formName])) {
            $query[$formName] = $input[$formName];
        }
        if (isset($input['sort']) && is_string($input['sort'])) {
            $query['sort'] = $input['sort'];
        }
        if (isset($input['preset']) && is_scalar($input['preset']) && ctype_digit((string)$input['preset'])) {
            $query['preset'] = (int)$input['preset'];
        }
        if (is_array($input['_df_op'] ?? null)) {
            $values = $formName === '' ? $query : ($query[$formName] ?? []);
            foreach ($input['_df_op'] as $name => $operator) {
                if (isset($values[$name]) && $values[$name] !== '' && in_array($operator, ['>=', '<='], true)) {
                    $query['_df_op'][$name] = $operator;
                }
            }
        }
        $page = filter_var($input['page'] ?? null, FILTER_VALIDATE_INT, [
            'options' => ['min_range' => 1, 'max_range' => intdiv(PHP_INT_MAX, max(ListPageSize::OPTIONS))],
        ]);
        if ($page !== false) {
            $query['page'] = $page;
        }
        $pageSize = ListPageSize::fromQuery($input['per-page'] ?? null);
        if ($pageSize !== null) {
            $query['per-page'] = $pageSize;
        }

        return $query;
    }

    private function submitRecord(AdminModel $model): ?Response
    {
        $post = Yii::$app->request->post();
        $editor = new RecordEditor($model);
        if (array_key_exists('_recordDraft', $post)) {
            $editor->storeDraft($post['_recordDraft']);
            return $this->asJson(['saved' => true]);
        }
        $record = $model->getModel();
        $new = $record->isNewRecord;
        if (!RecordWriter::save($model, $post)) {
            $message = $new ? 'Ошибка при добавлении записи' : 'Ошибка при обновлении записи';
            if ($this->formTemplate !== '_form' && $record->hasErrors()) {
                $message .= ': ' . \yii\helpers\Html::encode(implode(', ', $record->getFirstErrors()));
            }
            Yii::$app->session->setFlash('error', $message);
            return null;
        }
        $editor->clearDraft();
        Yii::$app->session->setFlash('success', $new ? 'Запись успешно добавлена' : 'Запись успешно обновлена');
        $action = match (Yii::$app->request->post('_recordNext')) {
            'stay' => $model->canUpdate() ? 'update' : 'index',
            'new' => $model->canCreate() ? 'create' : 'index',
            default => 'index',
        };
        return $this->redirect($model->getUrls($action));
    }

    public function actionCreate()
    {
        /** @var AdminModel $model */
        $model = new AdminModel(\Yii::createObject(['class' => $this->_modelName]));
        $model->listQuery = $this->listQuery($model, Yii::$app->request->get('list'));

        if (!$model->canCreate()) {
            throw new \yii\web\ForbiddenHttpException();
        }

        if (Yii::$app->request->isGet && Yii::$app->request->get('copy') !== null) {
            (new RecordEditor($model))->copyFrom(Yii::$app->request->get('copy'));
        }
        if (Yii::$app->request->isPost && ($result = $this->submitRecord($model))) {
            return $result;
        }

        return $this->render($this->actionCreateTemplate, [
            'model' => $model,
            'formTemplate' => $this->formTemplate,
        ]);
    }

    public function actionUpdate($id)
    {
        $model = $this->findModel();
        if ($model instanceof Response) {
            return $model;
        }
        if (!$model->canUpdate()) {
            throw new ForbiddenHttpException('Правка записей в этом разделе запрещена.');
        }

        if (Yii::$app->request->isPost && ($result = $this->submitRecord($model))) {
            return $result;
        }

        return $this->render($this->actionUpdateTemplate, [
            'model' => $model,
            'formTemplate' => $this->formTemplate,
        ]);
    }

    public function actionView($id)
    {
        $model = $this->findModel();
        if ($model instanceof Response) {
            return $model;
        }
        if (!$model->canView()) {
            throw new ForbiddenHttpException('Просмотр записей в этом разделе запрещён.');
        }

        return $this->render($this->actionViewTemplate, [
                'model' => $model,
            ]
        );
    }

    public function actionDelete()
    {
        $adminModel = $this->findModel();
        if ($adminModel instanceof Response) {
            return $adminModel;
        }
        if (!$adminModel->canDelete()) {
            throw new ForbiddenHttpException('Удаление записей в этом разделе запрещено.');
        }

        if (RecordWriter::delete($adminModel)) {
            Yii::$app->session->setFlash('success', 'Запись успешно удалена');
        } else {
            Yii::$app->session->setFlash('error', 'Ошибка удаления');
        }

        return $this->redirect($adminModel->getUrls('index'));
    }

    public function actionBatchDelete()
    {
        $ids = Yii::$app->request->post('ids');
        $modelName = $this->_modelName;

        $component = new AdminModel(Yii::createObject(['class' => $modelName]));
        $component->listQuery = $this->listQuery($component, Yii::$app->request->get('list'));
        if (!$component->canDelete()) {
            throw new ForbiddenHttpException('Удаление записей в этом разделе запрещено.');
        }

        $selection = Yii::$app->request->post('selection');
        if ($selection !== null) {
            if (!$component->canList()) {
                throw new ForbiddenHttpException('Просмотр списка запрещён.');
            }
            $ids = BatchEditor::ids($selection);
            $component->listQuery = (new ListViews($component))->resolve($component->listQuery);
            $provider = $this->searchList($component, $component->listQuery);
            BatchEditor::scope($provider->query, $ids);
        }
        if (empty($ids) || !is_array($ids)) {
            Yii::$app->session->setFlash('error', 'Элементы не выбраны');
            return $this->redirect($component->getUrls('index'));
        }

        $count = 0;
        foreach (BatchEditor::ids($ids) as $id) {
            $record = $modelName::findOne($id);
            if ($record) {
                $adminModel = new AdminModel($record);
                if (RecordWriter::delete($adminModel)) {
                    $count++;
                }
            }
        }

        $failed = count($ids) - $count;
        Yii::$app->session->setFlash($failed ? 'warning' : 'success',
            "Удалено записей: $count" . ($failed ? ". Не удалено: $failed" : ''));
        return $this->redirect($component->getUrls('index'));
    }


    protected function findModel()
    {
        $modelName = $this->_modelName;
        $keys = [];

        foreach ($modelName::primaryKey() as $key) {
            if ($id = Yii::$app->request->get($key)) {
                $keys[$key] = $id;
            }
        }

        if (empty($keys)) {
            throw new \yii\web\NotFoundHttpException("Не удалось найти модель с таким идентификатором.");
        }

        $model = $modelName::find()->andWhere($keys)->one();
        $adminModel = new AdminModel($model ?? Yii::createObject(['class' => $modelName]));
        $adminModel->listQuery = $this->listQuery($adminModel, Yii::$app->request->get('list'));
        if ($model !== null) {
            return $adminModel;
        }

        Yii::$app->session->setFlash('error', 'Такая страница не найдена');

        return $this->redirect($adminModel->getUrls('index'));
    }

    /**
     * Переключатель «Активно/Неактивно» в списке (AJAX, пакетно).
     *
     * Принимает items[]{id, model, attribute, value}. Меняется только запись модели этого
     * раздела и только поле типа posted из его формы (не readonly, видимое пользователю
     * по roles и безопасное в rules() модели). Значение проходит валидацию атрибута,
     * изменение пишется в аудит.
     *
     * @return array{success: bool, count: int, errors: string[], message?: string}
     * @throws ForbiddenHttpException раздел запрещает правку (admin_actions) или нет права
     */
    public function actionUpdateAttribute()
    {
        Yii::$app->response->format = Response::FORMAT_JSON;

        $adminModel = new AdminModel(Yii::createObject(['class' => $this->_modelName]));
        if (!$adminModel->canUpdate()) {
            throw new ForbiddenHttpException('Правка записей в этом разделе запрещена.');
        }

        $items = Yii::$app->request->post('items');
        if (empty($items) || !is_array($items)) {
            return ['success' => false, 'count' => 0, 'errors' => [], 'message' => 'Нет данных для обновления'];
        }

        $toggleable = $adminModel->getListToggleAttributes();
        $count = 0;
        $errors = [];

        foreach ($items as $item) {
            $id = is_array($item) ? ($item['id'] ?? null) : null;
            $modelClass = is_array($item) ? str_replace('\\\\', '\\', (string)($item['model'] ?? '')) : '';
            $attribute = is_array($item) ? ($item['attribute'] ?? null) : null;
            $value = is_array($item) ? ($item['value'] ?? null) : null;

            if (!is_scalar($id) || (string)$id === '' || !is_string($attribute) || !is_scalar($value)) {
                $errors[] = 'Неверные данные для обновления';
                continue;
            }
            if ($modelClass !== $this->_modelName) {
                $errors[] = "Запись ID {$id} не относится к этому разделу";
                continue;
            }
            if (!in_array($attribute, $toggleable, true)) {
                $errors[] = "Поле «{$attribute}» нельзя менять из списка";
                continue;
            }

            /** @var \yii\db\BaseActiveRecord|null $record */
            $record = $modelClass::findOne($id);
            if ($record === null) {
                $errors[] = "Запись ID {$id} не найдена";
                continue;
            }
            if (!$record->isAttributeSafe($attribute)) {
                $errors[] = "Поле «{$attribute}» нельзя менять из списка";
                continue;
            }

            $old = $record->getAttribute($attribute);
            $record->setAttribute($attribute, $value);
            if (!$record->validate([$attribute])) {
                $errors[] = "ID {$id}: " . implode(', ', $record->getErrorSummary(false));
                continue;
            }
            // Без списка атрибутов: пишутся только изменённые — тумблер и то, что добавят поведения
            // модели (TimestampBehavior и т.п.); валидация атрибута уже прошла выше
            if ($record->save(false) === false) {
                $errors[] = "Ошибка сохранения ID {$id}";
                continue;
            }

            $count++;
            if (!AuditService::sameValue($old, $record->getAttribute($attribute))) {
                AuditService::log('update', $record, [$attribute => $old]);
            }
        }

        return [
            'success' => $errors === [],
            'count' => $count,
            'errors' => $errors,
        ];
    }

    /**
     * Показывает инструкцию или форму редактирования
     */
    public function actionInstruction()
    {
        $modelClass = $this->_modelName;
        $info = \Mitisk\Yii2Admin\models\AdminModelInfo::findOne(['model_class' => $modelClass]);

        // Если это запрос на редактирование (или сохранение)
        if (Yii::$app->request->get('edit') || Yii::$app->request->isPost) {
            // Проверка прав на редактирование
            if (!Yii::$app->user->can('superAdminRole')) {
                throw new \yii\web\ForbiddenHttpException('У вас нет прав на редактирование инструкции.');
            }

            if (!$info) {
                $info = new \Mitisk\Yii2Admin\models\AdminModelInfo();
                $info->model_class = $modelClass;
            }

            if ($info->load(Yii::$app->request->post()) && $info->save()) {
                Yii::$app->session->setFlash('success', 'Инструкция сохранена');
                return $this->redirect(['instruction']);
            }

            return $this->render('instruction_edit', [
                'model' => $info,
            ]);
        }

        // Просмотр
        if (!$info) {
            // Если инструкции нет
            if (Yii::$app->user->can('superAdminRole')) {
                // Супер-админа редиректим на создание
                return $this->redirect(['instruction', 'edit' => 1]);
            } else {
                // Обычному пользователю показываем 404 или ничего (хотя по ТЗ кнопка должна быть скрыта)
                throw new \yii\web\NotFoundHttpException("Инструкция не найдена");
            }
        }

        // Если AJAX запрос (как в модалке)
        if (Yii::$app->request->isAjax) {
            return $this->renderAjax('instruction', [
                'model' => $info,
                'canEdit' => Yii::$app->user->can('superAdminRole'),
            ]);
        }

        // Если обычный запрос (прямая ссылка)
        return $this->render('instruction', [
            'model' => $info,
            'canEdit' => Yii::$app->user->can('superAdminRole'),
        ]);
    }
}
