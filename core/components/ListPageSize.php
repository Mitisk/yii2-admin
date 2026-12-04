<?php

declare(strict_types=1);

namespace Mitisk\Yii2Admin\core\components;

use Mitisk\Yii2Admin\models\AdminModel;
use yii\db\Query;

final class ListPageSize
{
    public const DEFAULT_SIZE = 20;
    public const OPTIONS = [20 => 20, 50 => 50, 100 => 100];

    public const TABLE = '{{%admin_list_preference}}';

    public static function parse(mixed $value): ?int
    {
        return (is_int($value) || is_string($value)) && isset(self::OPTIONS[$value])
            ? (int) $value
            : null;
    }

    /** Старые ссылки Yii могут содержать любое значение в пределах 1–50. */
    public static function fromQuery(mixed $value): ?int
    {
        $size = filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 50]]);
        return $size !== false ? $size : self::parse($value);
    }

    public static function forUser(AdminModel $component, int $userId): int
    {
        if (!$component->hasAttribute('default_page_size')) {
            return self::DEFAULT_SIZE;
        }

        $value = (new Query())
            ->select('page_size')
            ->from(self::TABLE)
            ->where(['user_id' => $userId, 'component_id' => $component->id])
            ->scalar(AdminModel::getDb());

        return self::parse($value) ?? self::parse($component->default_page_size) ?? self::DEFAULT_SIZE;
    }

    public static function remember(AdminModel $component, int $userId, int $pageSize): void
    {
        AdminModel::getDb()->createCommand()->upsert(self::TABLE, [
            'user_id' => $userId,
            'component_id' => $component->id,
            'page_size' => $pageSize,
        ], ['page_size' => $pageSize])->execute();
    }
}
