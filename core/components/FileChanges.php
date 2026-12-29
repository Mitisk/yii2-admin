<?php

declare(strict_types=1);

namespace Mitisk\Yii2Admin\core\components;

use Mitisk\Yii2Admin\components\FileStorage;
use Mitisk\Yii2Admin\models\File;
use Yii;
use yii\db\Connection;

/** Физическое хранилище не участвует в транзакции БД. */
final class FileChanges
{
    private array $added = [];
    private array $removed = [];

    public function added(string $path, string $type): void
    {
        $this->added[] = [$path, $type];
    }

    public function remove(File $file): bool
    {
        $path = $file->getResolvedPath();
        $sharedPath = File::find()->where(['storage_type' => $file->storage_type, 'path' => $file->path])
            ->andWhere(['<>', 'id', $file->id])->exists();
        if ($file->storage_type === FileStorage::TYPE_LOCAL && str_starts_with($path, 'uploads/')
            && !str_contains($path, '..') && !str_contains($path, '\\')) {
            $path = Yii::createObject(FileStorage::class)->localPath(substr($path, strlen('uploads/')));
        }
        if ($file->storage_type === FileStorage::TYPE_LOCAL && str_starts_with($path, '/web/')
            && !str_contains($path, '..') && !str_contains($path, '\\')) {
            $path = str_starts_with($path, '/web/uploads/')
                ? Yii::createObject(FileStorage::class)->localPath(substr($path, strlen('/web/uploads/')))
                : Yii::getAlias('@app') . $path;
        }
        $file->deferStorageDelete = true;
        if (!$file->delete()) {
            return false;
        }
        if (!$sharedPath) $this->removed[] = [$path, $file->storage_type];
        return true;
    }

    public function discard(): void
    {
        $this->cleanup($this->added);
    }

    public function finish(Connection $db): void
    {
        if (!$this->added && !$this->removed) {
            return;
        }
        if (!$db->getTransaction()) {
            $this->cleanup($this->removed);
            return;
        }

        // CRUD может быть вызван внутри транзакции приложения.
        $handler = function ($event) use ($db, &$handler): void {
            $db->off(Connection::EVENT_COMMIT_TRANSACTION, $handler);
            $db->off(Connection::EVENT_ROLLBACK_TRANSACTION, $handler);
            $this->cleanup($event->name === Connection::EVENT_COMMIT_TRANSACTION ? $this->removed : $this->added);
        };
        $db->on(Connection::EVENT_COMMIT_TRANSACTION, $handler);
        $db->on(Connection::EVENT_ROLLBACK_TRANSACTION, $handler);
    }

    private function cleanup(array $paths): void
    {
        foreach ($paths as [$path, $type]) {
            try {
                $storage = Yii::createObject(FileStorage::class);
                if (!$storage->delete($path, $type)) {
                    Yii::warning("Не удалось удалить файл $path", __METHOD__);
                }
            } catch (\Throwable $e) {
                Yii::error($e, __METHOD__);
            }
        }
    }
}
