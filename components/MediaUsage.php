<?php

declare(strict_types=1);

namespace Mitisk\Yii2Admin\components;

use Mitisk\Yii2Admin\models\AdminModel;
use Mitisk\Yii2Admin\models\AdminModelInfo;
use Mitisk\Yii2Admin\models\AdminNote;
use Mitisk\Yii2Admin\models\ContentBlock;
use Mitisk\Yii2Admin\models\EmailTemplate;
use Mitisk\Yii2Admin\models\File;
use Mitisk\Yii2Admin\models\Page;
use Mitisk\Yii2Admin\Module;
use Yii;
use yii\db\ActiveRecord;
use yii\db\ActiveQuery;
use yii\db\Query;
use yii\helpers\Url;
use yii\web\BadRequestHttpException;

final class MediaUsage
{
    public const TABLE = '{{%admin_media_usage}}';

    /** @return File[] */
    public static function forField(object $record, string $field): array
    {
        if ($record->isNewRecord) {
            return [];
        }
        return File::find()->alias('f')->select('f.*')
            ->innerJoin(['mu' => self::TABLE], 'mu.file_id = f.id')
            ->where(['mu.class_name' => $record::class, 'mu.item_id' => $record->id, 'mu.field_name' => $field])
            ->orderBy('mu.position')->all();
    }

    /** @return string[] */
    public static function ids(object $record, string $field): array
    {
        $ids = (new Query())->select('file_id')->from(self::TABLE)->where([
            'class_name' => $record::class, 'item_id' => $record->id, 'field_name' => $field,
        ])->orderBy('position')->column(File::getDb());
        return array_map('strval', $ids);
    }

    /** Проверяем добавления по тем же правилам, что и выдачу библиотеки. */
    public static function selection(object $record, string $field, mixed $input, bool $multiple, array $old): array
    {
        if (!is_array($input)) {
            throw new BadRequestHttpException('Некорректный выбор файлов.');
        }
        $ids = [];
        foreach ($input as $id) {
            if ($id === '') continue;
            if ((!is_string($id) && !is_int($id)) || !preg_match('/^[1-9]\d{0,18}$/D', (string)$id)) {
                throw new BadRequestHttpException('Некорректный идентификатор файла.');
            }
            $ids[(string)$id] = (string)$id;
        }
        if (!$multiple && count($ids) > 1) {
            throw new BadRequestHttpException('В этом поле можно выбрать только один файл.');
        }
        $added = array_diff($ids, $old);
        if ($added) {
            if (!MediaLibrary::canView()) {
                throw new BadRequestHttpException('Нет доступа к медиабиблиотеке.');
            }
            $allowed = (new MediaLibrary())->files()->andWhere(['id' => $added])->all();
            if (count($allowed) !== count($added)) {
                throw new BadRequestHttpException('Файл недоступен. Выберите его заново.');
            }
            foreach ($allowed as $file) {
                if ($file->class_name === $record::class && (string)$file->item_id === (string)$record->id
                    && $file->field_name === $field) {
                    throw new BadRequestHttpException('Этот файл уже прикреплён к полю.');
                }
            }
        }
        return array_values($ids);
    }

    /** Вызывается внутри транзакции RecordWriter. */
    public static function replace(object $record, string $field, array $ids): void
    {
        $key = ['class_name' => $record::class, 'item_id' => $record->id, 'field_name' => $field];
        $db = File::getDb();
        $db->createCommand()->delete(self::TABLE, $key)->execute();
        if ($ids) {
            $rows = [];
            foreach ($ids as $position => $id) {
                $rows[] = [...array_values($key), $id, $position];
            }
            $db->createCommand()->batchInsert(self::TABLE, [...array_keys($key), 'file_id', 'position'], $rows)->execute();
        }
    }

    public static function forget(object $record): void
    {
        if ($record->hasAttribute('id')) {
            File::getDb()->createCommand()->delete(self::TABLE, [
                'class_name' => $record::class, 'item_id' => $record->id,
            ])->execute();
        }
    }

    /** Дополнительные связи помимо исходного владельца. */
    public static function inUse(File $file): bool
    {
        if (File::find()->where(['media_original_id' => $file->id])->exists()) {
            return true;
        }
        if ((new Query())->from(self::TABLE)->where(['file_id' => $file->id])->exists()) {
            return true;
        }
        foreach (self::htmlReferences($file) as $reference) {
            return true;
        }
        return false;
    }

    /** Обращаемся к текстам только при проверке одного файла, не при построении плиток. */
    private static function htmlReferences(File $file): \Generator
    {
        yield from self::referencesForBatch([$file]);
    }

    /** Сначала исключаем владельцев, исходники и привязки полей в БД. Тексты проверяем пачками. */
    public static function filterUnused(ActiveQuery $query): void
    {
        $query->andWhere(['class_name' => null, 'item_id' => null, 'field_name' => null])
            ->andWhere(['not in', 'id', (new Query())->select('file_id')->from(self::TABLE)])
            ->andWhere(['not in', 'id', File::find()->select('media_original_id')->where(['not', ['media_original_id' => null]])]);
        $used = [];
        $candidates = (clone $query)->select(['id', 'path', 's3_private'])->orderBy('id');
        foreach ($candidates->batch(100) as $files) {
            foreach (self::referencesForBatch($files) as $id => $ref) {
                $used[$id] = true;
            }
        }
        if ($used) $query->andWhere(['not in', 'id', array_keys($used)]);
    }

    private static function referencePath(File $file): string
    {
        $path = $file->getResolvedPath();
        $root = Yii::getAlias('@webroot', false);
        if ($root && str_starts_with($path, $root . '/')) {
            $path = substr($path, strlen($root));
        }
        return ltrim($path, '/');
    }

    private static function referencesForBatch(array $files): \Generator
    {
        $paths = $patterns = [];
        foreach ($files as $file) {
            if ($file->s3_private || !$file->path) continue;
            $path = self::referencePath($file);
            if ($path === '') continue;
            $paths[] = $path;
            $paths[] = implode('/', array_map('rawurlencode', explode('/', $path)));
            $paths[] = htmlspecialchars($path, ENT_QUOTES | ENT_HTML5, 'UTF-8');
            $patterns[$file->id] = '~(?:^|[/\s"\'(=])' . preg_quote($path, '~') . '(?=$|[\s"\'?#)>])~';
        }
        if (!$paths) return;
        $paths = array_unique($paths);
        $sources = [
            [AdminNote::class, 'text'],
            [AdminModelInfo::class, 'content'],
            [EmailTemplate::class, 'body'],
        ];
        if (Module::getInstance()?->getContentModule()) {
            $sources[] = [Page::class, 'body'];
            $sources[] = [ContentBlock::class, 'value'];
        }
        foreach (AdminModel::find()->select(['model_class', 'data'])->asArray()->all() as $row) {
            foreach (json_decode($row['data'] ?? '', true) ?: [] as $input) {
                if (in_array($input['type'] ?? '', ['visual', 'html'], true)
                    || (($input['type'] ?? '') === 'textarea' && in_array($input['viewtype'] ?? '', ['visual', 'html'], true))) {
                    $sources[] = [$row['model_class'], $input['name'] ?? ''];
                }
            }
        }
        foreach (array_unique($sources, SORT_REGULAR) as [$class, $field]) {
            if (!$class || !is_subclass_of($class, ActiveRecord::class) || !$field) {
                continue;
            }
            $schema = $class::getDb()->getTableSchema($class::tableName());
            if (!$schema || $schema->primaryKey !== ['id'] || !isset($schema->columns[$field])) {
                continue;
            }
            $query = (new Query())->select(['id', $field])->from($class::tableName())->where(['or like', $field, $paths]);
            foreach ($query->each(100, $class::getDb()) as $row) {
                $html = html_entity_decode($row[$field], ENT_QUOTES | ENT_HTML5, 'UTF-8');
                $decoded = rawurldecode($html);
                foreach ($patterns as $id => $pattern) {
                    if (preg_match($pattern, $html) || preg_match($pattern, $decoded)) {
                        yield $id => ['class_name' => $class, 'item_id' => $row['id'], 'field_name' => $field];
                    }
                }
            }
        }
    }

    /** Не раскрываем названия закрытых разделов и полей пользователям библиотеки. */
    public static function describe(File $file): array
    {
        $refs = (new Query())->from(self::TABLE)->where(['file_id' => $file->id])->all();
        if ($file->class_name || $file->item_id || $file->field_name) {
            $refs[] = $file->getAttributes(['class_name', 'item_id', 'field_name']);
        }
        foreach (self::htmlReferences($file) as $row) $refs[] = $row;
        $items = [];
        $copies = File::find()->where(['media_original_id' => $file->id])->count();
        if ($copies) {
            $items[] = ['name' => 'Оригинал для копий · ' . $copies, 'url' => null];
        }
        $components = AdminModel::find()->where(['model_class' => array_column($refs, 'class_name'), 'view' => 1])
            ->indexBy('model_class')->all();
        foreach ($refs as $ref) {
            $class = $ref['class_name'];
            $id = $ref['item_id'];
            $url = null;
            $name = 'Связанная запись';
            if ($class === AdminNote::class) {
                // Личные заметки не раскрываем даже администраторам библиотеки.
                $name = 'Личная заметка';
            } elseif ($class === AdminModelInfo::class && Yii::$app->user->can('admin')) {
                $name = 'Инструкция компонента';
            } elseif ($class === EmailTemplate::class && Yii::$app->user->can('admin')) {
                $name = 'Шаблон письма #' . $id;
                $url = Url::to(['/admin/email-template/update', 'id' => $id]);
            } elseif (in_array($class, [Page::class, ContentBlock::class], true) && Yii::$app->user->can('viewContent')) {
                $page = $class === Page::class;
                $name = ($page ? 'Страница' : 'Текстовый блок') . ' #' . $id;
                if (Yii::$app->user->can('editContent')) {
                    $url = Url::to([$page ? '/admin/page/update' : '/admin/content-block/update', 'id' => $id]);
                }
            } elseif (Yii::$app->user->can('admin')) {
                $component = $components[$class] ?? null;
                $name = ($component->name ?? 'Вложение') . ($id ? ' #' . $id : '') . ' · ' . $ref['field_name'];
                if ($component && $id && ($component->can_update || $component->can_view)) {
                    $url = Url::to([$component->can_update ? '/admin/core/update' : '/admin/core/view',
                        'page-alias' => $component->alias, 'id' => $id]);
                }
            }
            $items[] = compact('name', 'url');
        }
        return $items;
    }
}
