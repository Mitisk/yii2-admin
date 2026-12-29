<?php

declare(strict_types=1);

namespace Mitisk\Yii2Admin\components;

use Mitisk\Yii2Admin\core\components\FileChanges;
use Mitisk\Yii2Admin\models\File;
use Yii;
use yii\db\ActiveQuery;
use yii\db\Query;
use yii\helpers\FileHelper;
use yii\validators\FileValidator;
use yii\web\BadRequestHttpException;
use yii\web\NotFoundHttpException;
use yii\web\UploadedFile;

final class MediaLibrary
{
    public const FOLDERS = '{{%admin_media_folder}}';
    public const FORMATS = [
        'jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'png' => 'image/png',
        'webp' => 'image/webp', 'gif' => 'image/gif', 'pdf' => 'application/pdf',
        'mp3' => 'audio/mpeg', 'mp4' => 'video/mp4', 'webm' => 'video/webm',
    ];
    private const PAGE_SIZE = 24;

    public static function canView(): bool
    {
        return self::canManage() || Yii::$app->user->can('viewMedia');
    }

    public static function canManage(): bool
    {
        return Yii::$app->user->can('admin') || Yii::$app->user->can('manageMedia');
    }

    public static function sizeLimit(): int
    {
        return (new FileValidator(['maxSize' => 25 * 1024 * 1024]))->getSizeLimit();
    }

    public function files(): ActiveQuery
    {
        $query = File::find();
        // Вложения форм могут принадлежать закрытым разделам и полям.
        if (!Yii::$app->user->can('admin')) {
            $query->andWhere(['class_name' => null, 'item_id' => null, 'field_name' => null]);
        }
        return $query;
    }

    public function folderId(mixed $value): ?int
    {
        if (in_array($value, [null, '', 0, '0'], true)) {
            return null;
        }
        $id = filter_var($value, FILTER_VALIDATE_INT);
        if (!$id || !(new Query())->from(self::FOLDERS)->where(['id' => $id])->exists()) {
            throw new NotFoundHttpException('Папка не найдена.');
        }
        return $id;
    }

    public function browse(array $params): array
    {
        foreach (['q', 'type', 'from', 'to', 'folder', 'page'] as $name) {
            if (isset($params[$name]) && !is_scalar($params[$name])) {
                throw new BadRequestHttpException('Проверьте параметры поиска.');
            }
        }
        $query = $this->files();
        $counts = (clone $query)->select(['COUNT(*)', 'media_folder_id'])->groupBy('media_folder_id')
            ->indexBy('media_folder_id')->column();
        $folders = (new Query())->from(self::FOLDERS)->orderBy('name')->all();
        foreach ($folders as &$folder) {
            $folder['count'] = (int)($counts[$folder['id']] ?? 0);
        }
        unset($folder);

        if (isset($params['folder']) && $params['folder'] !== '') {
            $query->andWhere(['media_folder_id' => $this->folderId($params['folder'])]);
        }
        $search = trim((string)($params['q'] ?? ''));
        if ($search !== '') {
            $like = File::getDb()->driverName === 'pgsql' ? 'ilike' : 'like';
            $query->andWhere([$like, 'filename', mb_substr($search, 0, 150)]);
        }
        $type = $params['type'] ?? '';
        if (in_array($type, ['image', 'video', 'audio'], true)) {
            $query->andWhere(['like', 'mime_type', $type . '/%', false]);
        } elseif ($type === 'document') {
            foreach (['image', 'video', 'audio'] as $prefix) {
                $query->andWhere(['not like', 'mime_type', $prefix . '/%', false]);
            }
        }
        foreach (['from', 'to'] as $key) {
            $value = (string)($params[$key] ?? '');
            if ($value === '') {
                continue;
            }
            $date = \DateTimeImmutable::createFromFormat('!Y-m-d', $value);
            if (!$date || $date->format('Y-m-d') !== $value) {
                throw new BadRequestHttpException('Укажите корректную дату.');
            }
            $query->andWhere($key === 'from' ? ['>=', 'uploaded_at', $value]
                : ['<', 'uploaded_at', $date->modify('+1 day')->format('Y-m-d')]);
        }
        $total = (int)$query->count();
        $pages = max(1, (int)ceil($total / self::PAGE_SIZE));
        $page = max(1, min($pages, (int)($params['page'] ?? 1)));
        $rows = $query->orderBy(['uploaded_at' => SORT_DESC, 'id' => SORT_DESC])->limit(self::PAGE_SIZE)
            ->offset(($page - 1) * self::PAGE_SIZE)->all();
        $items = array_map([$this, 'describe'], $rows);
        return compact('items', 'folders', 'page', 'pages', 'total') + [
            'all' => array_sum($counts), 'unfiled' => (int)($counts[''] ?? 0),
        ];
    }

    private function describe(File $file): array
    {
        try {
            $url = $file->getUrl();
        } catch (\Throwable $e) {
            Yii::warning(['file' => $file->id, 'error' => $e::class], __METHOD__);
            $url = null;
        }
        return [
            'id' => (string)$file->id, 'name' => $file->filename ?: basename($file->path),
            'size' => (int)$file->file_size, 'mime' => $file->mime_type,
            'storage' => $file->storage_type, 'date' => $file->uploaded_at,
            'folder' => $file->media_folder_id, 'url' => $url,
        ];
    }

    public function upload(UploadedFile $upload, ?int $folder, FileStorage $storage): File
    {
        if ($upload->hasError || !$upload->size || $upload->size > self::sizeLimit()) {
            throw new BadRequestHttpException('Файл пуст, слишком велик или загружен не полностью.');
        }
        $extension = strtolower($upload->extension);
        $mime = FileHelper::getMimeType($upload->tempName, null, false);
        if (!isset(self::FORMATS[$extension]) || self::FORMATS[$extension] !== $mime
            || (str_starts_with($mime, 'image/') && !@getimagesize($upload->tempName))) {
            throw new BadRequestHttpException('Формат не поддерживается или не соответствует расширению.');
        }
        $type = trim((string)$storage->getStorageType()) ?: FileStorage::TYPE_LOCAL;
        $key = ($type === FileStorage::TYPE_S3 ? 'media/' : '') . Yii::$app->security->generateRandomString(32) . '.' . $extension;
        $file = new File([
            'filename' => basename(str_replace('\\', '/', $upload->name)),
            'file_size' => $upload->size, 'mime_type' => $mime, 'path' => $key,
            'storage_type' => $type, 'media_folder_id' => $folder,
        ]);
        if (!$file->validate()) {
            throw new BadRequestHttpException('Проверьте имя файла.');
        }

        $changes = new FileChanges();
        try {
            $path = $storage->save($upload->tempName, $key);
            if (!$path) {
                throw new \RuntimeException('Storage write failed.');
            }
            $changes->added($type === FileStorage::TYPE_LOCAL ? $storage->localPath($key) : $path, $type);
            $file->path = $path;
            if (!$file->save()) {
                throw new \RuntimeException('File metadata write failed.');
            }
            $changes->finish(File::getDb());
            return $file;
        } catch (\Throwable $e) {
            $changes->discard();
            Yii::error($e, __METHOD__);
            throw new \yii\web\ServerErrorHttpException('Не удалось сохранить файл. Проверьте хранилище и папку.');
        }
    }
}
