<?php
namespace Mitisk\Yii2Admin\core\models;

use Yii;
use Mitisk\Yii2Admin\fields\Field;
use Mitisk\Yii2Admin\models\Settings;
use yii\base\BaseObject;
use yii\data\ActiveDataProvider;

/**
 * Общий объект модели администратора
 */
class AdminModel extends BaseObject
{
    /** @var \yii\db\BaseActiveRecord */
    protected $_model;

    /** @var string */
    protected $_modelClassName;

    /** @var \Mitisk\Yii2Admin\models\AdminModel */
    public $component;

    /** @var string */
    public $search;

    /** @var array<string, mixed> Параметры списка, из которого открыли запись */
    public array $listQuery = [];

    public array $listLayout = [];

    public ?\Mitisk\Yii2Admin\core\components\FileChanges $fileChanges = null;

    public function __construct($model, ?\Mitisk\Yii2Admin\models\AdminModel $component = null)
    {
        $this->setModel($model);
        if ($component === null) {
            $this->setComponent();
        } elseif ($component->model_class === $this->_modelClassName && $component->view) {
            $this->component = $component;
        } else {
            throw new \InvalidArgumentException('Компонент не соответствует модели.');
        }
        parent::__construct();
    }

    /**
     * Return model
     * @return \yii\db\BaseActiveRecord
     */
    public function getModel()
    {
        return $this->_model;
    }

    /**
     * Return reflection class
     * @return \ReflectionClass
     * @throws \ReflectionException
     */
    public function getReflectionClass()
    {
        return new \ReflectionClass($this->_modelClassName);
    }

    /**
     * Set model
     * @param \yii\db\BaseActiveRecord $model
     */
    public function setModel(\yii\db\BaseActiveRecord $model)
    {
        $this->_model = $model;
        $this->_modelClassName = get_class($model);
    }

    /**
     * Set component
     * @return void
     */
    private function setComponent()
    {
        $this->component = \Mitisk\Yii2Admin\models\AdminModel::find()
            ->where(['model_class' => $this->_modelClassName])
            ->andWhere(['view' => 1])
            ->one();

        if ($this->component === null) {
            throw new \Exception("Component not found for model class: " . $this->_modelClassName);
        }
    }

    /**
     * Return has settings
     * @return bool
     */
    public function hasSettings() : bool
    {
        if (Yii::$app->user->can('admin')) {
            return Settings::find()->where(['model_name' => $this->_modelClassName])->exists();
        }
        return false;
    }

    /**
     * Return name
     * @return string
     */
    public function getName()
    {
        if($admin_label = $this->component->admin_label) {
            if($this->_model->hasAttribute($admin_label)) {
                return $this->_model->{$admin_label};
            }
        }

        if ($this->_model) {
            return $this->_model->name ?? $this->_model->title ?? $this->component->name ?? null;
        }

        return $this->component->name ?? null;
    }

    /**
     * Return component name
     * @return string
     */
    public function getComponentName()
    {
        return $this->component->name;
    }

    /**
     * Return model class name
     * @return string
     */
    public function getModelName() : string
    {
        return $this->_modelClassName;
    }

    /**
     * @param string|null $toAction
     * @return array[]
     */
    public function getUrls(string|null $toAction = null): array
    {
        $alias = ['page-alias' => $this->component->alias];
        $context = $this->listQuery === [] ? [] : ['list' => $this->listQuery];
        $record = ['id' => $this->_model->id] + $alias + $context;
        $return = [
            'index' => ['index'] + $alias + $this->listQuery,
            'export' => ['export'] + $alias + array_diff_key($this->listQuery,
                array_flip(empty($this->listQuery['preset']) ? ['page', 'per-page'] : ['page'])),
            'create' => ['create'] + $alias + $context,
            'view' => ['view'] + $record,
            'update' => ['update'] + $record,
            'delete' => ['delete'] + $record,
            'batch-delete' => ['batch-delete'] + $alias + $context,
            'batch' => ['batch'] + $alias + $context,
            'selection' => ['selection'] + $alias + $context,
            'list-settings' => ['list-settings'] + $alias + $context,
            'page-size' => ['page-size'] + $alias + $context,
        ];

        if ($toAction) {
            return $return[$toAction] ?? $return['index'];
        }

        return $return;
    }

    public function canList() : bool
    {
        if (Yii::$app->user->can($this->getModelName() . '\view') || Yii::$app->user->can('admin')) {
            return true;
        }
        return false;
    }

    public function canExport(): bool
    {
        return (bool)$this->component->getAttribute('can_export') && $this->canList();
    }

    /**
     * Return can view
     * @return bool
     */
    public function canView() : bool
    {
        if (Yii::$app->user->can($this->getModelName() . '\view') || Yii::$app->user->can('admin')) {
            return filter_var($this->component->can_view, FILTER_VALIDATE_BOOLEAN);
        }
        return false;
    }

    /**
     * Return can create
     * @return boolean
     */
    public function canCreate() : bool
    {
        if (Yii::$app->user->can($this->getModelName() . '\create') || Yii::$app->user->can('admin')) {
            return filter_var($this->component->can_create, FILTER_VALIDATE_BOOLEAN);
        }
        return false;
    }

    /**
     * Return can update
     * @return bool
     */
    public function canUpdate() : bool
    {
        if (Yii::$app->user->can($this->getModelName() . '\update') || Yii::$app->user->can('admin')) {
            return filter_var($this->component->can_update, FILTER_VALIDATE_BOOLEAN);
        }
        return false;
    }

    /**
     * Return can delete
     * @return bool
     */
    public function canDelete() : bool
    {
        if (Yii::$app->user->can($this->getModelName() . '\delete') || Yii::$app->user->can('admin')) {
            return filter_var($this->component->can_delete, FILTER_VALIDATE_BOOLEAN);
        }
        return false;
    }

    /**
     * Атрибуты, которые можно менять переключателем в списке (update-attribute):
     * поля типа posted из формы компонента, не readonly и видимые пользователю.
     *
     * @return string[]
     */
    public function getListToggleAttributes(): array
    {
        $inputs = json_decode((string)$this->component->data, true);
        if (!is_array($inputs)) {
            return [];
        }

        $attributes = [];
        foreach ($inputs as $input) {
            if (!is_array($input)) {
                continue;
            }
            $field = new Field(['input' => $input, 'model' => $this]);
            if ($field->isListToggle()) {
                $attributes[] = (string)$input['name'];
            }
        }

        return $attributes;
    }

    /** @var Field[] */
    private array $listFields = [];

    public function registerListField(Field $field): void
    {
        $this->listFields[] = $field;
    }

    public function preloadRows(array $rows): void
    {
        foreach ($this->listFields as $field) {
            $field->preloadList($rows);
        }
    }

    public function getGridColumns(array $rows = [])
    {
        $columns = $this->buildGridColumns(false);
        if ($rows) {
            $this->preloadRows($rows);
        }
        return $columns;
    }

    public function getExportColumns(): array
    {
        return \Mitisk\Yii2Admin\core\components\ListColumns::apply($this->buildGridColumns(true), $this->listLayout);
    }

    private function buildGridColumns(bool $export): array
    {
        $this->listFields = [];
        $helper = new \Mitisk\Yii2Admin\core\components\GetGridColumnHelper(
            json_decode((string)$this->component->list, true) ?? [],
            json_decode((string)$this->component->data, true) ?? [],
            $this
        );
        $helper->linksPool = $this->getLinks();

        return $helper->getColumns($export);
    }

    /**
     * Возвращает пул пользовательских ссылок-кнопок компонента.
     *
     * @return array<int, array>
     */
    public function getLinks(): array
    {
        $raw = $this->component->links ?? null;
        if (is_array($raw)) {
            return $raw;
        }
        if (is_string($raw) && $raw !== '') {
            $decoded = json_decode($raw, true);
            return is_array($decoded) ? $decoded : [];
        }
        return [];
    }

    /**
     * Возвращает конфигурацию ссылки по uid, либо null.
     *
     * @param string $id UID ссылки
     *
     * @return array|null
     */
    public function getLinkById(string $id): ?array
    {
        return \Mitisk\Yii2Admin\core\components\LinkRenderer::findById(
            $this->getLinks(),
            $id
        );
    }

    /**
     * Return detail view helper
     * @return array
     */
    public function getDetailView()
    {
        $helper = new \Mitisk\Yii2Admin\core\components\GetDetailViewHelper(
            json_decode($this->component->data, true),
            $this
        );
        return $helper->getColumnsData();
    }

    /**
     * Return form inputs
     * @return array
     */
    public function getFormFields()
    {
        $inputs = json_decode($this->component->data, true);
        $return = [];

        if($inputs) {
            foreach ($inputs as $input) {
                $field = new Field(['input' => $input, 'model' => $this]);
                $return[] = $field->getFormInput();
            }
        }
        return $return;
    }

    /**
     * Поиск в списке и экспорте с учётом настроек компонента.
     *
     * @param string|null $text Глобальный поисковой запрос
     * @param \yii\db\ActiveRecord|null $filterModel Модель с загруженными фильтрами колонок
     * @return ActiveDataProvider
     */
    public function search(
        $text = null,
        $filterModel = null
    ) {
        $query = $this->_model->find();

        $sortConfig = [];

        if (!empty($this->component->default_sort_attribute)) {
            $sortConfig = [
                'defaultOrder' => [
                    $this->component->default_sort_attribute => (int)$this->component->default_sort_direction
                ]
            ];
        }

        $dataProvider = new ActiveDataProvider([
            'query' => $query,
            'sort' => $sortConfig,
        ]);

        // Глобальный поиск
        if (is_string($text) && trim($text) !== '') {
            $conditions = $this->buildSearchConditions(trim($text));
            $query->andWhere($conditions ? ['or', ...$conditions] : '0=1');
        }

        // Фильтры колонок
        if ($filterModel !== null) {
            $this->applyColumnFilters($query, $filterModel);
        }

        return $dataProvider;
    }

    /**
     * Карта типов полей из конфига компонента: [attribute => type].
     * @return array
     */
    protected function getFieldTypeMap(): array
    {
        $map = [];
        $data = json_decode($this->component->data ?? '[]', true);
        if (is_array($data)) {
            foreach ($data as $cfg) {
                $name = $cfg['name'] ?? null;
                $type = $cfg['type'] ?? null;
                if ($name && $type) {
                    $map[$name] = $type;
                }
            }
        }
        return $map;
    }

    /**
     * Применяет фильтры отдельных колонок из filterModel к запросу.
     *
     * @param \yii\db\ActiveQuery $query
     * @param \yii\db\ActiveRecord $filterModel
     */
    protected function applyColumnFilters($query, $filterModel): void
    {
        $tableSchema = $filterModel->getTableSchema();
        if ($tableSchema === null) {
            return;
        }

        $fieldTypes = $this->getFieldTypeMap();

        foreach ($filterModel->attributes() as $attribute) {
            $value = $filterModel->$attribute;
            if ($value === null || $value === '' || $value === []) {
                continue;
            }

            $type = $fieldTypes[$attribute] ?? null;

            // UserField — поиск по name/username/email в таблице user
            if ($type === 'user') {
                $this->applyUserFilter($query, $attribute, $value);
                continue;
            }

            // FileField — есть/нет файлы
            if ($type === 'file') {
                $this->applyFileFilter($query, $attribute, $value, $filterModel);
                continue;
            }

            // DateField — оператор + дата
            if ($type === 'date') {
                $this->applyDateFilter($query, $attribute, $value, $tableSchema);
                continue;
            }

            // Стандартная логика для остальных (select, posted, text и т.д.)
            $column = $tableSchema->getColumn($attribute);
            if ($column === null) {
                continue;
            }

            if ($column->phpType === 'integer' || $column->phpType === 'double') {
                $query->andFilterWhere([$attribute => $value]);
            } else {
                $query->andFilterWhere(['like', $attribute, $value]);
            }
        }
    }

    /**
     * UserField: число — id пользователя (ссылки вида ?Model[user_id]=5),
     * текст — поиск по имени/логину/email.
     */
    protected function applyUserFilter($query, string $attribute, $value): void
    {
        if (is_scalar($value) && ctype_digit((string)$value)) {
            $query->andWhere([$attribute => (int)$value]);
            return;
        }

        $userTable = \Mitisk\Yii2Admin\models\AdminUser::tableName();
        $userIds = (new \yii\db\Query())
            ->select('id')
            ->from($userTable)
            ->where(['or',
                ['like', 'username', $value],
                ['like', 'email', $value],
                ['like', 'name', $value],
            ])
            ->column();

        if (!empty($userIds)) {
            $query->andWhere([$attribute => $userIds]);
        } else {
            $query->andWhere('0=1');
        }
    }

    /**
     * FileField: фильтр «есть файлы / нет файлов».
     */
    protected function applyFileFilter(
        $query,
        string $attribute,
        $value,
        $filterModel
    ): void {
        $fileTable = \Mitisk\Yii2Admin\models\File::tableName();
        $modelClass = get_class($filterModel);
        $tableName = $filterModel->tableName();

        $subQuery = (new \yii\db\Query())
            ->select('item_id')
            ->from($fileTable)
            ->where([
                'class_name' => $modelClass,
                'field_name' => $attribute,
            ])
            ->andWhere($fileTable . '.item_id = ' . $tableName . '.id')
            ->limit(1);

        $links = (new \yii\db\Query())->select('mu.item_id')->from(['mu' => \Mitisk\Yii2Admin\components\MediaUsage::TABLE])
            ->where(['mu.class_name' => $modelClass, 'mu.field_name' => $attribute])
            ->andWhere('mu.item_id = ' . $tableName . '.id');
        $exists = ['or', ['exists', $subQuery], ['exists', $links]];
        $query->andWhere($value === '1' ? $exists : ['not', $exists]);
    }

    /**
     * DateField: фильтр с оператором (=, >=, <=).
     * Поддерживает хранение даты как timestamp (int) и как строку.
     */
    protected function applyDateFilter(
        $query,
        string $attribute,
        $value,
        $tableSchema
    ): void {
        $ops = $this->listQuery['_df_op'] ?? \Yii::$app->request->get('_df_op', []);
        $op = $ops[$attribute] ?? '=';
        if (!in_array($op, ['=', '>=', '<='], true)) {
            $op = '=';
        }

        $column = $tableSchema->getColumn($attribute);
        if ($column === null) {
            return;
        }

        $isInt = in_array(
            $column->type,
            ['integer', 'bigint', 'smallint'],
            true
        );

        $ts = strtotime($value);
        if ($ts === false) {
            return;
        }

        if ($isInt) {
            // Timestamp в int — сравниваем числа
            if ($op === '=') {
                $dayStart = strtotime(date('Y-m-d', $ts));
                $dayEnd = $dayStart + 86400;
                $query->andWhere([
                    'and',
                    ['>=', $attribute, $dayStart],
                    ['<', $attribute, $dayEnd],
                ]);
            } else {
                $query->andWhere([$op, $attribute, $ts]);
            }
        } else {
            // Строковая дата (datetime, date, varchar)
            $dateStr = date('Y-m-d', $ts);
            if ($op === '=') {
                $query->andFilterWhere([
                    'like', $attribute, $dateStr,
                ]);
            } elseif ($op === '>=') {
                $query->andWhere(
                    ['>=', $attribute, $dateStr . ' 00:00:00']
                );
            } else {
                $query->andWhere(
                    ['<=', $attribute, $dateStr . ' 23:59:59']
                );
            }
        }
    }

    /**
     * Без настройки сохраняется поиск подстроки по всем атрибутам.
     *
     * @param string $searchValue Значение для поиска
     * @return array Массив условий
     */
    protected function buildSearchConditions($searchValue)
    {
        $fields = $this->component->getSearchFields();
        return $this->searchConditions($searchValue, $fields ?: array_fill_keys($this->_model->attributes(), 'contains'));
    }

    /** @param array<string, string> $fields Только разрешённые для этого поиска атрибуты. */
    public function searchConditions(string $searchValue, array $fields): array
    {
        $conditions = [];
        foreach ($this->_model->attributes() as $attribute) {
            $mode = $fields[$attribute] ?? null;
            if ($mode === 'exact') {
                $column = $this->_model::getTableSchema()->columns[$attribute] ?? null;
                if ($column && $column->phpType === 'integer' && !preg_match('/^[+-]?\d+$/D', $searchValue)) {
                    continue;
                }
                $conditions[] = [$attribute => $searchValue];
            } elseif ($mode === 'prefix') {
                $conditions[] = ['like', $attribute, addcslashes($searchValue, '\\%_') . '%', false];
            } elseif ($mode === 'contains') {
                $conditions[] = ['like', $attribute, $searchValue];
            }
        }
        return $conditions;
    }

    public function afterSave() : bool
    {
        $inputs = json_decode($this->component->data, true);

        if($inputs) {
            foreach ($inputs as $input) {
                $field = new Field(['input' => $input, 'model' => $this]);
                if (!$field->afterSave()) {
                    return false;
                }
            }
        }
        return true;
    }

    public function beforeDelete() : bool
    {
        $inputs = json_decode($this->component->data, true);

        if($inputs) {
            foreach ($inputs as $input) {
                $field = new Field(['input' => $input, 'model' => $this]);
                if (!$field->beforeDelete()) {
                    return false;
                }
            }
        }
        return true;
    }
}
