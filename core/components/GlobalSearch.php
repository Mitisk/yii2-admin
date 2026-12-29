<?php

declare(strict_types=1);

namespace Mitisk\Yii2Admin\core\components;

use Mitisk\Yii2Admin\core\models\AdminModel;
use Mitisk\Yii2Admin\fields\Field;
use Mitisk\Yii2Admin\models\AdminModel as Component;
use Mitisk\Yii2Admin\models\AdminUser;
use Mitisk\Yii2Admin\models\ContentBlock;
use Mitisk\Yii2Admin\models\Page;
use Mitisk\Yii2Admin\Module;
use Yii;
use yii\db\ActiveRecord;
use yii\helpers\Url;

final class GlobalSearch
{
    private const PER_SOURCE = 5;
    private const MAX_RECORDS = 20;

    /** Пустой запрос загружает команды и заново разрешает ключи недавних записей. */
    public function find(string $q, array $recent): array
    {
        $byId = preg_match('/^#?([1-9]\d{0,18})$/D', $q, $match);
        if (Yii::$app->user->isGuest || ($q !== '' && !$byId && mb_strlen($q) < 2)) {
            return [];
        }
        $ids = [];
        if ($q === '') {
            foreach (array_slice($recent, 0, self::PER_SOURCE) as $key) {
                if (is_string($key) && preg_match('/^([upb]|r:\d+):([1-9]\d{0,18})$/D', $key, $parts)) {
                    $ids[$parts[1]][] = $parts[2];
                }
            }
        }
        $id = $match[1] ?? null;
        $results = $this->users($q, $id, $ids['u'] ?? []);
        if (Module::getInstance()?->getContentModule() !== null) {
            array_push($results, ...$this->content($q, $id, $ids));
        }
        $records = 0;
        $components = Component::find()->where(['view' => 1])->orderBy(['name' => SORT_ASC])->all();
        foreach ($components as $component) {
            $class = $component->model_class;
            if (!$class || !$component->alias || !is_subclass_of($class, ActiveRecord::class)
                || is_a($class, AdminUser::class, true) || is_a($class, Page::class, true)
                || is_a($class, ContentBlock::class, true)) {
                continue;
            }
            try {
                $model = new AdminModel(Yii::createObject($class), $component);
                if ($q === '') {
                    if ($model->canList()) {
                        $results[] = $this->command($component, 'index');
                    }
                    if ($model->canCreate()) {
                        $results[] = $this->command($component, 'create');
                    }
                }
                $recentIds = $ids['r:' . $component->id] ?? [];
                if (($q === '' && !$recentIds) || !$model->canList() || (!$model->canView() && !$model->canUpdate())) {
                    continue;
                }
                $items = $this->records($model, $q, $id, $recentIds, self::MAX_RECORDS - $records);
                array_push($results, ...$items);
                $records += count($items);
                if ($records >= self::MAX_RECORDS) {
                    break;
                }
            } catch (\Throwable $e) {
                // Устаревший компонент не должен отключить поиск в остальных разделах.
                Yii::warning(['component' => $component->id, 'error' => $e::class], __METHOD__);
            }
        }
        return $results;
    }

    private function command(Component $component, string $action): array
    {
        $create = $action === 'create';
        return [
            'kind' => $create ? 'action' : 'section',
            'key' => ($create ? 'create:' : 'list:') . $component->id,
            'title' => $create ? 'Создать запись' : $component->name,
            'detail' => $create ? $component->name : '',
            'url' => Url::to(['/admin/core/' . $action, 'page-alias' => $component->alias]),
        ];
    }

    private function records(AdminModel $model, string $q, ?string $id, array $recentIds, int $remaining): array
    {
        $class = $model->getModelName();
        if ($class::primaryKey() !== ['id'] || $class::tableName() === AdminUser::tableName()) {
            return [];
        }
        $component = $model->component;
        [$label, $fields] = $this->textFields($model);
        if ($q === '') {
            $where = ['id' => $recentIds];
        } elseif ($id !== null) {
            $where = ['id' => $id];
        } else {
            $conditions = $model->searchConditions($q, $fields);
            if (!$conditions) {
                return [];
            }
            $where = ['or', ...$conditions];
        }
        $rows = $class::find()->select($label ? ['id', $label] : ['id'])
            ->andWhere($where)->orderBy(['id' => SORT_DESC])
            ->limit(min(self::PER_SOURCE, $remaining))->asArray()->all();
        $action = $model->canUpdate() ? 'update' : 'view';
        $items = [];
        foreach ($rows as $row) {
            $title = $label ? trim(strip_tags((string)$row[$label])) : '';
            $items[] = [
                'kind' => 'record',
                'key' => 'r:' . $component->id . ':' . $row['id'],
                'title' => $title === '' ? $component->name : mb_substr($title, 0, 120),
                'detail' => ($title === '' ? '' : $component->name . ' · ') . '#' . $row['id'],
                'url' => Url::to(['/admin/core/' . $action, 'page-alias' => $component->alias, 'id' => $row['id']]),
            ];
        }
        return $items;
    }

    /** Только текстовые колонки списка, доступные текущей роли. Без настройки ищем по заголовку. */
    private function textFields(AdminModel $model): array
    {
        $component = $model->component;
        $list = json_decode((string)$component->list, true);
        $inputs = json_decode((string)$component->data, true);
        $inputs = is_array($inputs) ? array_column($inputs, null, 'name') : [];
        $configured = $component->getSearchFields();
        $labels = array_filter([$component->admin_label, 'title', 'name']);
        $allowed = [];
        foreach (array_unique(array_merge($labels, array_keys($configured))) as $name) {
            if (empty($list[$name]['on']) || !$model->getModel()->hasAttribute($name)
                || preg_match('/password|secret|token|auth_key|hash/i', $name)) {
                continue;
            }
            $input = $inputs[$name] ?? ['name' => $name, 'type' => 'text'];
            if (empty($input['isContent']) && in_array($input['type'] ?? '', ['text', 'textarea'], true)
                && (new Field(['input' => $input, 'model' => $model]))->canSearchText()) {
                $allowed[$name] = true;
            }
        }
        $label = array_values(array_intersect($labels, array_keys($allowed)))[0] ?? null;
        $fields = $configured ? array_intersect_key($configured, $allowed) : ($label ? [$label => 'contains'] : []);
        return [$label, $fields];
    }

    /** @param class-string<ActiveRecord> $class */
    private function lookup(string $class, array $fields, string $q, ?string $id, array $recentIds): array
    {
        if ($q === '' && !$recentIds) {
            return [];
        }
        $like = $class::getDb()->driverName === 'pgsql' ? 'ilike' : 'like';
        $where = $q === '' || $id !== null
            ? ['id' => $id ?? $recentIds]
            : ['or', [$like, $fields[0], $q], [$like, $fields[1], $q]];
        return $class::find()->select(['id', ...$fields])->andWhere($where)
            ->orderBy([$fields[0] => SORT_ASC])->limit(self::PER_SOURCE)->asArray()->all();
    }

    private function content(string $q, ?string $id, array $ids): array
    {
        $items = [];
        $sources = [
            'p' => [Page::class, 'page', 'Страница', 'Создать страницу', 'title', 'path', 'PageSearch[q]'],
            'b' => [ContentBlock::class, 'content-block', 'Блок', 'Создать текстовый блок', 'name', 'key', 'ContentBlockSearch[key]'],
        ];
        foreach ($sources as $prefix => [$class, $route, $label, $command, $name, $path, $filter]) {
            if ($q === '' && Yii::$app->user->can('manageContent')) {
                $items[] = [
                    'key' => 'create:' . $route, 'kind' => 'action', 'title' => $command,
                    'url' => Url::to(["/admin/$route/create"]),
                ];
            }
            if (!Yii::$app->user->can('viewContent')) {
                continue;
            }
            foreach ($this->lookup($class, [$name, $path], $q, $id, $ids[$prefix] ?? []) as $row) {
                // У контента нет отдельного view. Читателю открываем отфильтрованный список.
                $url = Yii::$app->user->can('editContent')
                    ? ["/admin/$route/update", 'id' => $row['id']]
                    : ["/admin/$route/index", $filter => $row[$path]];
                $items[] = [
                    'kind' => 'content', 'key' => $prefix . ':' . $row['id'],
                    'title' => $row[$name] ?: $row[$path], 'detail' => $label . ' · #' . $row['id'],
                    'url' => Url::to($url),
                ];
            }
        }
        return $items;
    }

    private function users(string $q, ?string $id, array $recentIds): array
    {
        $items = [];
        if ($q === '' && Yii::$app->user->can('createUsers')) {
            $items[] = [
                'key' => 'create:user', 'kind' => 'action', 'title' => 'Создать пользователя',
                'url' => Url::to(['/admin/user/create']),
            ];
        }
        if (!Yii::$app->user->can('viewUsers')) {
            return $items;
        }
        $rows = $this->lookup(AdminUser::class, ['username', 'name'], $q, $id, $recentIds);
        foreach ($rows as $row) {
            $items[] = [
                'kind' => 'user', 'key' => 'u:' . $row['id'],
                'title' => $row['name'] ? $row['name'] . ' · ' . $row['username'] : $row['username'],
                'detail' => 'Пользователь · #' . $row['id'],
                'url' => Url::to(['/admin/user/view', 'id' => $row['id']]),
            ];
        }
        return $items;
    }
}
