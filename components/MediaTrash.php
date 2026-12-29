<?php

declare(strict_types=1);

namespace Mitisk\Yii2Admin\components;

use Mitisk\Yii2Admin\models\File;
use Yii;
use yii\db\ActiveQuery;
use yii\db\Query;
use yii\helpers\FileHelper;

final class MediaTrash
{
    public const MAX_DAYS = 3650;
    private const QUEUE = '{{%admin_media_purge}}';

    public static function days(): int
    {
        $days = Yii::$app->settings->get(File::class, 'trash_days', 0);
        return (int)filter_var($days, FILTER_VALIDATE_INT, ['options' => ['min_range' => 0, 'max_range' => self::MAX_DAYS]]);
    }

    /** Не удаляем объект из другого бакета или каталога после смены настроек. */
    private static function storageKey(string $type): string
    {
        $settings = Yii::$app->settings;
        $keys = match ($type) {
            's3' => ['s3_endpoint', 's3_bucket', 's3_region'],
            'ftp' => ['ftp_host', 'ftp_port', 'ftp_user'],
            'local' => ['local_upload_dir'],
            default => throw new \RuntimeException('Неизвестное хранилище.'),
        };
        $values = array_map(static fn($key) => (string)$settings->get(File::class, $key), $keys);
        return hash('sha256', serialize([$type, $values]));
    }

    public static function put(File $file): void
    {
        $file->updateAttributes([
            'media_trashed_at' => time(),
            'media_trash_storage' => self::storageKey($file->storage_type),
        ]);
    }

    /** Физическое удаление разрешено только после фиксации БД. Очередь переживает сбой S3. */
    public static function enqueue(File $file): bool
    {
        if (!$file->media_trashed_at || $file->media_trash_storage !== self::storageKey($file->storage_type)) {
            return false;
        }
        $file->deferStorageDelete = true;
        if (!$file->delete()) return false;
        if (!self::shared($file->storage_type, $file->path)) {
            File::getDb()->createCommand()->insert(self::QUEUE, [
                'file_id' => $file->id, 'storage_type' => $file->storage_type,
                'storage_key' => $file->media_trash_storage, 'path' => $file->path,
            ])->execute();
        }
        return true;
    }

    private static function shared(string $type, string $path): bool
    {
        $paths = [$path];
        if ($type === 'local') {
            $relative = preg_replace('~^/?(?:web/)?~', '', str_replace('\\', '/', $path));
            $paths = [$path, $relative, '/' . $relative, '/web/' . $relative, 'web/' . $relative];
        }
        return File::find()->where(['storage_type' => $type, 'path' => $paths])->exists();
    }

    private static function localPath(FileStorage $storage, string $path): string
    {
        $path = preg_replace('~^/?(?:web/)?~', '', str_replace('\\', '/', $path));
        if (!$path || str_contains($path, ':') || in_array('..', explode('/', $path), true)) {
            throw new \RuntimeException('Недопустимый путь.');
        }
        if (str_starts_with($path, 'uploads/')) {
            $root = $storage->localPath('');
            if (!preg_match('~^(?:[A-Za-z]:)?[/\\\\]~', $root)) {
                $root = Yii::getAlias('@webroot') . '/' . $root;
            }
            $path = substr($path, 8);
        } else {
            $root = Yii::getAlias('@webroot');
        }
        $root = realpath($root);
        if (!$root) throw new \RuntimeException('Каталог хранилища недоступен.');
        $target = FileHelper::normalizePath($root . '/' . $path);
        $parent = realpath(dirname($target));
        if (!$parent || !str_starts_with($parent . DIRECTORY_SEPARATOR, $root . DIRECTORY_SEPARATOR) || is_link($target)) {
            throw new \RuntimeException('Файл недоступен.');
        }
        return $target;
    }

    /** Не выполняем внешние операции, пока приложение может откатить транзакцию. */
    public static function flush(?array $ids = null): int
    {
        $db = File::getDb();
        if ($db->getTransaction()) return 0;
        $pending = (new Query())->from(self::QUEUE)->orderBy('file_id');
        if ($ids !== null) $pending->andWhere(['file_id' => $ids]);
        $failed = 0;
        $storage = Yii::createObject(FileStorage::class);
        $cursor = 0;
        do {
            $rows = (clone $pending)->andWhere(['>', 'file_id', $cursor])->limit(100)->all($db);
            foreach ($rows as $row) {
                $cursor = $row['file_id'];
                $type = $row['storage_type'];
                $path = $row['path'];
                try {
                    if ($row['storage_key'] !== self::storageKey($type)) throw new \RuntimeException();
                    if (!self::shared($type, $path)) {
                        if ($type === 'local') $path = self::localPath($storage, $path);
                        if (!$storage->delete($path, $type)) throw new \RuntimeException();
                    }
                    $db->createCommand()->delete(self::QUEUE, ['file_id' => $cursor])->execute();
                } catch (\Throwable $e) {
                    ++$failed;
                    Yii::warning(['file' => $cursor, 'error' => $e::class], __METHOD__);
                }
            }
        } while (count($rows) === 100);
        return $failed;
    }

    /** Команда планировщика работает без сессии пользователя. */
    public static function expire(bool $dryRun = false): array
    {
        $days = self::days();
        $cursor = $done = $skipped = 0;
        if ($days) {
            $cutoff = time() - $days * 86400;
            do {
                $files = File::find()->where(['<=', 'media_trashed_at', $cutoff])
                    ->andWhere(['>', 'id', $cursor])->orderBy('id')->limit(100);
                $count = File::getDb()->transaction(function () use ($files, $dryRun, &$cursor, &$done, &$skipped) {
                    $rows = $dryRun ? $files->all() : self::lock($files);
                    foreach ($rows as $file) {
                        $cursor = $file->id;
                        if ($file->class_name !== null || $file->item_id !== null || $file->field_name !== null
                            || $file->media_trash_storage !== self::storageKey($file->storage_type)
                            || ($dryRun ? MediaUsage::inUse($file) : !self::enqueue($file))) {
                            ++$skipped;
                        } else {
                            ++$done;
                        }
                    }
                    return count($rows);
                });
            } while ($count === 100);
        }
        $failed = $dryRun ? 0 : self::flush();
        return compact('done', 'skipped', 'failed');
    }

    public static function lock(ActiveQuery $query): array
    {
        if (in_array(File::getDb()->driverName, ['mysql', 'pgsql'], true)) {
            $command = $query->createCommand();
            $query = File::findBySql($command->getSql() . ' FOR UPDATE', $command->params);
        }
        return $query->all();
    }
}
