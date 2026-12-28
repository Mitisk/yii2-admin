<?php

declare(strict_types=1);

namespace Mitisk\Yii2Admin\core\components;

use Mitisk\Yii2Admin\core\models\AdminModel;
use Mitisk\Yii2Admin\models\AdminWidgetComponent;
use Yii;
use yii\db\Query;
use yii\helpers\Json;
use yii\web\BadRequestHttpException;
use yii\web\ForbiddenHttpException;
use yii\web\NotFoundHttpException;

final class ListViews
{
    private const VIEWS = '{{%admin_list_view}}';
    private const STATE = '{{%admin_list_state}}';

    private int $user;
    private int $component;
    private array $states;
    public array $views;
    public int $defaultId;
    public int $id = 0;
    public array $layout = [];
    public array $labels;
    public array $columns;

    public function __construct(private AdminModel $model)
    {
        $this->user = (int)Yii::$app->user->id;
        $this->component = (int)$model->component->id;
        $this->views = (new Query())->from(self::VIEWS)
            ->where(['component_id' => $this->component])
            ->andWhere(['or', ['owner_id' => $this->user], ['shared' => 1]])
            ->orderBy(['id' => SORT_ASC])->indexBy('id')->all();
        $this->states = (new Query())->from(self::STATE)->where($this->key())->indexBy('preset_id')->all();
        $default = (int)($this->states[0]['default_id'] ?? 0);
        $this->defaultId = isset($this->views[$default]) ? $default : 0;
    }

    private function key(): array
    {
        return ['user_id' => $this->user, 'component_id' => $this->component];
    }

    public function owned(): bool
    {
        return $this->id !== 0 && (int)$this->views[$this->id]['owner_id'] === $this->user;
    }

    public function canShare(): bool
    {
        return Yii::$app->user->can('admin');
    }

    /** Ссылки вкладок передают только preset. Полные ссылки хранят уже применённые фильтры. */
    public function resolve(array $query, bool $useDefault = false): array
    {
        $this->id = (int)($query['preset'] ?? ($useDefault && !$query ? $this->defaultId : 0));
        if ($this->id && !isset($this->views[$this->id])) {
            throw new NotFoundHttpException('Представление недоступно.');
        }
        $view = $this->views[$this->id] ?? [];
        $open = $this->id && !array_diff_key($query, ['preset' => true]);
        $this->model->listQuery = $open ? Json::decode($view['filters']) : $query;
        $this->columns = $this->model->getGridColumns();
        $this->labels = ListColumns::labels($this->model, $this->columns);
        if ($open) {
            $query = $this->snapshot($this->model->listQuery) + ['preset' => $this->id];
        }
        $this->model->listQuery = $query;
        $layout = $this->states[$this->id]['layout'] ?? $view['layout'] ?? '{}';
        $this->layout = ListColumns::normalize(Json::decode($layout), $this->labels);
        $this->model->listLayout = $this->layout;
        return $query;
    }

    /** Не сохраняем номер страницы, маршрут и произвольные параметры формы. */
    private function snapshot(array $query): array
    {
        $result = array_intersect_key($query, ['sort' => true, 'per-page' => true]);
        $formName = $this->model->getModel()->formName();
        $source = $formName === '' ? $query : ($query[$formName] ?? []);
        $allowed = array_intersect_key($this->labels, array_flip($this->model->getModel()->safeAttributes()));
        $filters = array_intersect_key((array)$source, $allowed + ['search' => true]);
        $filters = array_filter($filters, static fn ($value) => $value !== '' && $value !== null);
        if ($filters) {
            $result += $formName === '' ? $filters : [$formName => $filters];
            $operators = array_intersect_key($query['_df_op'] ?? [], $filters);
            if ($operators) {
                $result['_df_op'] = $operators;
            }
        }
        return $result;
    }

    private function remember(int $id, array $values): void
    {
        $key = $this->key() + ['preset_id' => $id];
        Yii::$app->db->createCommand()->upsert(self::STATE, $key + $values, $values)->execute();
    }

    /** Меняем только ширину видимой колонки в личной раскладке. Ноль возвращает автоширину. */
    public function resize(mixed $column, mixed $width): array
    {
        if (!is_string($column) || !isset($this->layout['columns'][$column])
            || $this->layout['columns'][$column]['hidden']) {
            throw new BadRequestHttpException('Колонка недоступна.');
        }
        if ((!is_int($width) && !is_string($width)) || !ctype_digit((string)$width)) {
            throw new BadRequestHttpException('Укажите ширину в целых пикселях.');
        }
        $width = (int)$width;
        if ($width !== 0 && ($width < ListColumns::MIN_WIDTH || $width > ListColumns::MAX_WIDTH)) {
            throw new BadRequestHttpException('Ширина за пределами допустимого диапазона.');
        }
        $this->layout['columns'][$column]['width'] = $width;
        $this->remember($this->id, ['layout' => Json::encode($this->layout)]);
        return ['column' => $column, 'width' => $width];
    }

    /** Возвращает параметры списка для PRG. */
    public function change(array $post, array $query): array
    {
        $operation = $post['operation'] ?? null;
        $db = Yii::$app->db;
        if ($operation === 'layout' || $operation === 'reset') {
            $layout = null;
            if ($operation === 'layout') {
                $input = $post['layout'] ?? null;
                if (!is_array($input)) {
                    throw new BadRequestHttpException('Некорректная настройка таблицы.');
                }
                $layout = Json::encode(ListColumns::normalize($input, $this->labels, true));
            }
            $this->remember($this->id, ['layout' => $layout]);
            return $query;
        }

        if ($operation === 'default') {
            $this->remember(0, ['default_id' => $this->id]);
            return $query;
        }

        if ($operation === 'dashboard') {
            $widget = AdminWidgetComponent::findOne(['user_id' => $this->user]) ?? new AdminWidgetComponent();
            $widget->user_id = $this->user;
            $widget->component_alias = $this->model->component->alias;
            $widget->preset_id = $this->id ?: null;
            if ($widget->isNewRecord) {
                $widget->created_at = time();
            }
            $widget->updated_at = time();
            if (!$widget->save()) {
                throw new BadRequestHttpException('Не удалось настроить виджет.');
            }
            return $query;
        }

        if ($operation !== 'create' && !$this->owned()) {
            throw new ForbiddenHttpException('Изменять представление может только его автор.');
        }
        $where = ['id' => $this->id, 'owner_id' => $this->user, 'component_id' => $this->component];
        if ($operation === 'delete') {
            $db->createCommand()->delete(self::VIEWS, $where)->execute();
            $db->createCommand()->delete(self::STATE, ['preset_id' => $this->id])->execute();
            $db->createCommand()->update(self::STATE, ['default_id' => 0], ['default_id' => $this->id])->execute();
            AdminWidgetComponent::updateAll(['preset_id' => null], ['preset_id' => $this->id]);
            return ['preset' => 0];
        }
        if (!in_array($operation, ['create', 'update', 'rename'], true)) {
            throw new BadRequestHttpException('Неизвестная операция.');
        }
        $name = is_string($post['name'] ?? null) ? trim($post['name']) : '';
        if ($name === '' || mb_strlen($name) > 80) {
            throw new BadRequestHttpException('Введите название длиной до 80 символов.');
        }
        $shared = !empty($post['shared']);
        if ($shared && !$this->canShare()) {
            throw new ForbiddenHttpException('Общие представления создаёт администратор.');
        }
        $data = ['name' => $name, 'shared' => (int)$shared];
        if ($operation !== 'rename') {
            $data['filters'] = Json::encode($this->snapshot($query));
            $data['layout'] = Json::encode($this->layout);
        }
        if ($operation === 'create') {
            $db->createCommand()->insert(self::VIEWS, $data + [
                'component_id' => $this->component, 'owner_id' => $this->user,
            ])->execute();
            return ['preset' => (int)$db->getLastInsertID()];
        }
        $db->createCommand()->update(self::VIEWS, $data, $where)->execute();
        if ($operation === 'update') {
            $this->remember($this->id, ['layout' => null]);
        }
        return $query;
    }
}
