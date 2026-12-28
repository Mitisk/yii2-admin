<?php

namespace Mitisk\Yii2Admin\models;

use Mitisk\Yii2Admin\components\ReservedAlias;
use Mitisk\Yii2Admin\core\components\ListPageSize;
use Yii;
use yii\helpers\ArrayHelper;

/**
 * This is the model class for table "admin_model".
 *
 * @property int $id
 * @property string $name
 * @property string $admin_label
 * @property string $alias
 * @property string $table_name
 * @property string $list
 * @property string|null $model_class
 * @property string|null $data
 * @property boolean $in_menu
 * @property boolean $can_create
 * @property boolean $can_export
 * @property boolean $non_encode
 * @property int|null $view
 * @property string $default_sort_attribute
 * @property int $default_sort_direction
 * @property int $default_page_size
 * @property array|string|null $search_fields
 * @property string|array|null $links JSON-массив пользовательских ссылок-кнопок
 *
 */
class AdminModel extends \yii\db\ActiveRecord
{
    public const SEARCH_MODES = [
        'contains' => 'Содержит',
        'exact' => 'Точное совпадение',
        'prefix' => 'Начинается с',
    ];

    /** @var bool Можно ли просматривать записи */
    public $can_view = true;

    /** @var bool Можно ли редактировать записи */
    public $can_update = true;

    /** @var bool Можно ли удалять записи */
    public $can_delete = true;

    /**
     * {@inheritdoc}
     */
    public static function tableName()
    {
        return '{{%admin_model}}';
    }

    /**
     * {@inheritdoc}
     */
    public function rules()
    {
        $rules = [
            //[['table_name'], 'required'],
            [['view', 'default_sort_direction'], 'integer'],
            [
                ['data', 'in_menu', 'can_create', 'non_encode',
                 'list', 'attribute_labels', 'links'],
                'safe',
            ],
            [['alias'], 'Mitisk\Yii2Admin\components\AliasValidator', 'skipOnEmpty' => false],
            [['alias'], 'unique'],
            ['alias', fn($attribute) => \Mitisk\Yii2Admin\components\ReservedAlias::validateForModel($this, $attribute)],
            [['alias', 'model_class', 'name', 'admin_label'], 'trim'],
            [
                ['table_name', 'model_class', 'name', 'alias',
                 'admin_label', 'default_sort_attribute', 'file_path'],
                'string', 'max' => 255,
            ],
            [['default_sort_direction'], 'default', 'value' => SORT_ASC],
        ];

        // Ранние миграции проекта могут регистрировать компонент до появления колонки.
        if ($this->hasAttribute('default_page_size')) {
            $rules[] = ['default_page_size', 'default', 'value' => ListPageSize::DEFAULT_SIZE];
            $rules[] = ['default_page_size', 'in', 'range' => ListPageSize::OPTIONS];
        }
        if ($this->hasAttribute('can_export')) {
            $rules[] = ['can_export', 'boolean'];
        }
        if ($this->hasAttribute('search_fields')) {
            $rules[] = ['search_fields', 'validateSearchFields', 'skipOnEmpty' => false];
        }

        return $rules;
    }

    public function getSearchFields(): array
    {
        $value = $this->getAttribute('search_fields');
        $fields = is_array($value) ? $value : json_decode((string)$value, true);
        return is_array($fields) ? array_filter($fields, static fn ($v) => $v !== '') : [];
    }

    public function validateSearchFields(string $attribute): void
    {
        if (!$this->isAttributeChanged($attribute) || $this->search_fields === null) {
            return;
        }
        if (!is_array($this->search_fields)) {
            $this->addError($attribute, 'Ожидается список полей поиска.');
            return;
        }
        $columns = Yii::$app->db->schema->getTableSchema($this->table_name)?->columns ?? [];
        foreach ($this->getSearchFields() as $name => $mode) {
            if (!isset($columns[$name]) || !is_string($mode) || !isset(self::SEARCH_MODES[$mode])) {
                $this->addError($attribute, 'Проверьте поля и режимы поиска.');
                break;
            }
        }
    }

    public function afterFind()
    {
        parent::afterFind();
        if ($this->list) {
            $list = json_decode($this->list, true);
            if (ArrayHelper::getValue($list, 'admin_actions')) {
                if (!filter_var(ArrayHelper::getValue($list, 'admin_actions.on'), FILTER_VALIDATE_BOOLEAN)) {
                    $this->can_update = false;
                    $this->can_delete = false;
                    $this->can_view = false;
                } else {
                    $this->can_update = filter_var(ArrayHelper::getValue($list, 'admin_actions.data.update'), FILTER_VALIDATE_BOOLEAN);
                    $this->can_delete = filter_var(ArrayHelper::getValue($list, 'admin_actions.data.delete'), FILTER_VALIDATE_BOOLEAN);
                    $this->can_view = filter_var(ArrayHelper::getValue($list, 'admin_actions.data.view'), FILTER_VALIDATE_BOOLEAN);
                }
            }
        }
        if ($this->attribute_labels) {
            $this->attribute_labels = json_decode($this->attribute_labels, true);
        }
        if ($this->links) {
            $decoded = json_decode($this->links, true);
            $this->links = is_array($decoded) ? $decoded : [];
        }
    }

    /**
     * {@inheritdoc}
     */
    public function attributeLabels()
    {
        return [
            'id' => 'ID',
            'name' => 'Название',
            'alias' => 'Алиас',
            'in_menu' => '', //Добавить в меню слева
            'can_create' => '', //Можно создавать новые записи
            'can_export' => 'Разрешить экспорт в XLSX',
            'non_encode' => '', //Разрешить вывод данных без экранирования
            'list' => 'Колонки в списке',
            'table_name' => 'Таблица',
            'model_class' => 'Class',
            'data' => 'json настроек форм',
            'view' => 'Показывать в списке',
            'admin_label' => 'Название по установленному полю в панели администратора',
            'default_sort_attribute' => 'Поле сортировки',
            'default_sort_direction' => 'Порядок сортировки',
            'default_page_size' => 'Записей на странице по умолчанию',
            'attribute_labels' => 'Названия полей',
            'file_path' => 'Путь для файлов на сервере',
            'links' => 'Ссылки',
        ];
    }

    public function beforeSave($insert) {
        if (is_array($this->getAttribute('search_fields'))) {
            $fields = $this->getSearchFields();
            $this->search_fields = $fields ? json_encode($fields, JSON_THROW_ON_ERROR) : null;
        }
        // data — JSON холста формы: массив кодируем, валидный JSON приводим к компактному виду.
        // Экранированные \n и \\ внутри строк (подсказки, пути) сохраняются как есть.
        if (is_array($this->data)) {
            $this->data = json_encode($this->data, JSON_UNESCAPED_UNICODE);
        } elseif (is_string($this->data) && $this->data !== '') {
            $decoded = json_decode($this->data, true);
            if (is_array($decoded)) {
                $this->data = json_encode($decoded, JSON_UNESCAPED_UNICODE);
            }
        }

        // Пустой массив тоже кодируем: иначе в колонку уходит строка «Array»
        if (is_array($this->list)) {
            $this->list = json_encode($this->list, JSON_UNESCAPED_UNICODE);
        }

        if (is_array($this->attribute_labels)) {
            $this->attribute_labels = json_encode(
                $this->attribute_labels,
                JSON_UNESCAPED_UNICODE
            );
        }

        if (is_array($this->links)) {
            $this->links = json_encode(
                array_values($this->links),
                JSON_UNESCAPED_UNICODE
            );
        } elseif (is_string($this->links)
            && $this->links !== ''
            && json_decode($this->links, true) === null
        ) {
            $this->links = null;
        }

        return parent::beforeSave($insert);
    }

    public function afterSave($insert, $changedAttributes) {
        // Проверяем, добавляется ли элемент в меню или его состояние изменяется
        if ($this->in_menu && $this->alias) {
            Menu::addToMenu('admin', [
                'text' => $this->name,
                'href' => '/admin/' . $this->alias . '/',
                'icon' => 'far fa-circle',
                'target' => '_self',
                'rule' => $this->model_class . '\view',
                'title' => $this->name,
            ]);

            // Создаём RBAC-разрешения и назначаем роли manager
            if ($this->model_class) {
                $this->ensureManagerPermissions($this->model_class);
            }
        } elseif (!$this->in_menu && isset($changedAttributes['in_menu'])) {
            // Удаляем элемент из меню, если флаг in_menu изменился на false
            Menu::removeFromMenu('admin', '/admin/' . $this->alias . '/');
        }
        parent::afterSave($insert, $changedAttributes);
    }

    /**
     * Создаёт RBAC-разрешения (view, create, update, delete) для модели
     * и назначает их роли manager, если они ещё не назначены.
     *
     * @param string $modelClass Namespace модели
     *
     * @return void
     */
    protected function ensureManagerPermissions(string $modelClass): void
    {
        $auth = Yii::$app->authManager;
        if (!$auth) {
            return;
        }

        $managerRole = $auth->getRole('manager');
        if (!$managerRole) {
            return;
        }

        $actions = [
            'view' => 'Просмотр',
            'create' => 'Создание',
            'update' => 'Изменение',
            'delete' => 'Удаление',
        ];

        $modelTitle = \yii\helpers\StringHelper::basename($modelClass);

        foreach ($actions as $action => $actionTitle) {
            $permissionName = $modelClass . '\\' . $action;

            // Создаём разрешение, если не существует
            $permission = $auth->getPermission($permissionName);
            if (!$permission) {
                $permission = $auth->createPermission($permissionName);
                $permission->description = "{$actionTitle}: {$modelTitle}";
                $auth->add($permission);
            }

            // Назначаем разрешение роли manager, если ещё не назначено
            if (!$auth->hasChild($managerRole, $permission)) {
                try {
                    $auth->addChild($managerRole, $permission);
                } catch (\Exception $e) {
                    Yii::error("Ошибка назначения разрешения {$permissionName} роли manager: " . $e->getMessage());
                }
            }
        }
    }
}
