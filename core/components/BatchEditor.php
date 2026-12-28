<?php

declare(strict_types=1);

namespace Mitisk\Yii2Admin\core\components;

use Mitisk\Yii2Admin\components\AuditService;
use Mitisk\Yii2Admin\core\models\AdminModel;
use Mitisk\Yii2Admin\fields\Field;
use Mitisk\Yii2Admin\models\AdminUser;
use Mitisk\Yii2Admin\Module;
use Yii;
use yii\db\ActiveQuery;
use yii\web\BadRequestHttpException;
use yii\web\ForbiddenHttpException;

final class BatchEditor
{
    /** Один и тот же список действий формирует интерфейс и проверяет POST. */
    public static function actions(AdminModel $model, array $labels): array
    {
        if (!$model->canUpdate() || !$model->canList()) {
            return [];
        }
        $record = $model->getModel();
        $actions = [];
        foreach (json_decode((string)$model->component->data, true) ?: [] as $input) {
            $name = $input['name'] ?? '';
            if (!isset($labels[$name]) || !$record->hasAttribute($name) || !$record->isAttributeSafe($name)
                || in_array($name, $record::primaryKey(), true)
                || !in_array($input['type'] ?? '', ['posted', 'select', 'user'], true)) {
                continue;
            }
            $options = (new Field(['input' => $input, 'model' => $model]))->batchOptions();
            if ($options) {
                $actions['field:' . $name] = ['label' => $labels[$name], 'attribute' => $name] + $options;
            }
        }
        foreach (Module::getInstance()->batchActions[$model->getModelName()] ?? [] as $key => $action) {
            if (isset($action['label'], $action['handler']) && is_callable($action['handler'])
                && (empty($action['permission']) || Yii::$app->user->can($action['permission']))) {
                $actions['action:' . $key] = [
                    'label' => $action['label'], 'kind' => 'custom', 'handler' => $action['handler'],
                ];
            }
        }
        return $actions;
    }

    /** JSON не зависит от max_input_vars при выборе нескольких страниц. */
    public static function ids(mixed $input): array
    {
        if (is_string($input)) {
            $input = json_decode($input, true);
        }
        if (!is_array($input) || !$input || !array_is_list($input)) {
            throw new BadRequestHttpException('Выберите записи.');
        }
        $ids = [];
        foreach ($input as $id) {
            if ((!is_string($id) && !is_int($id)) || (string)$id === '') {
                throw new BadRequestHttpException('Некорректный идентификатор.');
            }
            $ids[(string)$id] = (string)$id;
        }
        return array_values($ids);
    }

    public static function scope(ActiveQuery $query, array $ids): void
    {
        $query->andWhere(['id' => $ids]);
        $actual = array_map('strval', (clone $query)->select('id')->column());
        if (count($actual) !== count($ids) || array_diff($ids, $actual)) {
            throw new BadRequestHttpException('Список изменился. Обновите страницу и выберите записи заново.');
        }
    }

    /** Изменения и аудит фиксируются только после успешной обработки всего набора. */
    public static function apply(AdminModel $model, ActiveQuery $query, array $ids, array $action, mixed $value): int
    {
        $attribute = $action['attribute'] ?? null;
        if ($attribute !== null) {
            if ((!is_string($value) && !is_int($value))
                || ($action['kind'] === 'choice' && !array_key_exists($value, $action['values']))
                || ($action['kind'] === 'user' && (!ctype_digit((string)$value) || !AdminUser::findOne($value)))) {
                throw new BadRequestHttpException('Выберите допустимое значение.');
            }
        }
        return $model->getModel()::getDb()->transaction(static function () use ($query, $ids, $action, $value, $attribute) {
            $seen = $updated = 0;
            foreach ($query->each(200) as $record) {
                ++$seen;
                $old = $record->getOldAttributes();
                if ($attribute !== null) {
                    if (!$record->isAttributeSafe($attribute)) {
                        throw new ForbiddenHttpException('Поле недоступно для редактирования.');
                    }
                    $record->setAttribute($attribute, $value);
                } else {
                    if (($action['handler'])($record) === false) {
                        throw new \DomainException("Не удалось обработать запись №{$record->getPrimaryKey()}.");
                    }
                }
                $dirty = array_keys($record->getDirtyAttributes());
                if (!$dirty && !$record->hasErrors()) {
                    continue;
                }
                if ($record->hasErrors() || !$record->validate($dirty) || !$record->save(false)) {
                    $detail = implode(', ', $record->getFirstErrors());
                    throw new \DomainException("Запись №{$record->getPrimaryKey()} не сохранена. $detail");
                }
                $changes = [];
                foreach ($old as $key => $previous) {
                    if (!AuditService::sameValue($previous, $record->getAttribute($key))) {
                        $changes[$key] = $previous;
                    }
                }
                if ($changes) {
                    AuditService::log('update', $record, $changes);
                    ++$updated;
                }
            }
            if ($seen !== count($ids)) {
                throw new \DomainException('Состав выборки изменился.');
            }
            return $updated;
        });
    }
}
