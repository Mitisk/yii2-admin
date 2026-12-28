<?php

declare(strict_types=1);

namespace Mitisk\Yii2Admin\core\components;

use Mitisk\Yii2Admin\core\models\AdminModel;
use yii\web\BadRequestHttpException;

/** Персональная раскладка может только сузить список видимых колонок компонента. */
final class ListColumns
{
    public const MIN_WIDTH = 80;
    public const MAX_WIDTH = 600;

    public static function labels(AdminModel $model, array $columns): array
    {
        $labels = [];
        foreach ($columns as $column) {
            $name = $column['attribute'] ?? null;
            if ($name && ($column['visible'] ?? true)) {
                $labels[$name] = $column['label'] ?? $model->getModel()->getAttributeLabel($name);
            }
        }
        return $labels;
    }

    public static function normalize(array $input, array $labels, bool $strict = false): array
    {
        $items = [];
        foreach ((array)($input['columns'] ?? []) as $name => $config) {
            if (!isset($labels[$name]) || !is_array($config)) {
                continue;
            }
            $width = (int)($config['width'] ?? 0);
            $items[$name] = [
                'hidden' => !empty($config['hidden']),
                'pinned' => !empty($config['pinned']),
                'width' => $width ? max(self::MIN_WIDTH, min(self::MAX_WIDTH, $width)) : 0,
            ];
        }
        foreach ($labels as $name => $label) {
            $items[$name] ??= ['hidden' => false, 'pinned' => false, 'width' => 0];
        }
        if ($items && !array_filter($items, static fn ($v) => !$v['hidden'])) {
            if ($strict) {
                throw new BadRequestHttpException('Оставьте хотя бы одну видимую колонку.');
            }
            $items[array_key_first($items)]['hidden'] = false;
        }
        return [
            'columns' => $items,
            'compact' => !empty($input['compact']),
            'cards' => !empty($input['cards']),
        ];
    }

    /** Служебные колонки (выбор, ссылки, действия) сохраняют свои места. */
    public static function apply(array $columns, array $layout): array
    {
        if (empty($layout['columns'])) {
            return $columns;
        }
        $data = [];
        foreach ($columns as $column) {
            if (isset($column['attribute']) && ($column['visible'] ?? true)) {
                $data[$column['attribute']] = $column;
            }
        }
        $pinned = $regular = [];
        foreach ($layout['columns'] as $name => $settings) {
            if (!isset($data[$name]) || $settings['hidden']) {
                continue;
            }
            $column = $data[$name];
            $column['headerOptions']['data-list-column'] = $name;
            if ($settings['width']) {
                $column['headerOptions']['data-list-width'] = $settings['width'];
            }
            if ($settings['pinned']) {
                $column['headerOptions']['data-list-pinned'] = '1';
                $pinned[] = $column;
            } else {
                $regular[] = $column;
            }
        }
        $ordered = array_merge($pinned, $regular);
        $result = [];
        foreach ($columns as $column) {
            if (!($column['visible'] ?? true)) {
                continue;
            }
            if (!isset($column['attribute'])) {
                $result[] = $column;
            } elseif ($ordered) {
                $result[] = array_shift($ordered);
            }
        }
        return $result;
    }
}
