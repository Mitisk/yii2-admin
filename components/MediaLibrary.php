<?php

declare(strict_types=1);

namespace Mitisk\Yii2Admin\components;

use Mitisk\Yii2Admin\core\components\FileChanges;
use Mitisk\Yii2Admin\models\File;
use Yii;
use yii\db\ActiveQuery;
use yii\db\Query;
use yii\helpers\Url;
use yii\web\BadRequestHttpException;
use yii\web\NotFoundHttpException;
use yii\web\UploadedFile;

final class MediaLibrary
{
    public const FOLDERS = '{{%admin_media_folder}}';
    public const FORMATS = UploadPolicy::FORMATS;
    public const IMAGE_TYPES = ['image/png', 'image/jpeg', 'image/webp'];
    public const IMAGE_MAX_SIDE = 8192;
    public const IMAGE_MAX_PIXELS = 24000000;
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
        return UploadPolicy::sizeLimit();
    }

    public function files(bool $trash = false): ActiveQuery
    {
        $query = File::find()->where($trash ? ['not', ['media_trashed_at' => null]] : ['media_trashed_at' => null]);
        if ($trash && !self::canManage()) {
            throw new \yii\web\ForbiddenHttpException('Недостаточно прав для работы с корзиной.');
        }
        // Вложения форм могут принадлежать закрытым разделам и полям.
        if (!Yii::$app->user->can('admin')) {
            $query->andWhere(['class_name' => null, 'item_id' => null, 'field_name' => null, 'media_restricted' => false]);
        }
        return $query;
    }

    public function repeatedSizes(): ActiveQuery
    {
        return $this->files()->select('file_size')->groupBy('file_size')->having('COUNT(*) > 1');
    }

    /** Оценка по доступным записям. Содержимое объектов не запрашиваем. */
    public function stats(): array
    {
        $rows = $this->files()->select(['storage_type', 'qty' => 'COUNT(*)', 'bytes' => 'SUM(file_size)'])
            ->groupBy('storage_type')->orderBy(['bytes' => SORT_DESC])->asArray()->all();
        $storage = [];
        foreach ($rows as $row) {
            $storage[] = ['type' => $row['storage_type'], 'count' => (int)$row['qty'], 'bytes' => (int)$row['bytes']];
        }
        // Несколько записей с одним путём не освобождают место при удалении одной из них.
        $objects = $this->files()->select(['storage_type', 'path', 'media_hash', 'file_size'])
            ->andWhere(['not', ['media_hash' => null]])->distinct();
        $duplicates = (new Query())->from(['objects' => $objects])
            ->select(['media_hash', 'copies' => 'COUNT(*)', 'extra' => 'SUM(file_size) - MAX(file_size)'])
            ->groupBy('media_hash')->having('COUNT(*) > 1');
        $estimate = (new Query())->from(['duplicates' => $duplicates])
            ->select(['qty' => 'SUM(copies - 1)', 'bytes' => 'SUM(extra)'])->one(File::getDb());
        return [
            'storage' => $storage,
            'count' => array_sum(array_column($storage, 'count')),
            'bytes' => array_sum(array_column($storage, 'bytes')),
            'trashBytes' => (int)$this->files(true)->sum('file_size'),
            'copies' => (int)$estimate['qty'], 'savings' => (int)$estimate['bytes'],
            'pending' => (int)$this->files()->andWhere(['media_hash' => null])
                ->andWhere(['in', 'file_size', $this->repeatedSizes()])->count(),
        ];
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
        foreach (['q', 'type', 'from', 'to', 'folder', 'page', 'review'] as $name) {
            if (isset($params[$name]) && !is_scalar($params[$name])) {
                throw new BadRequestHttpException('Проверьте параметры поиска.');
            }
        }
        $picker = $params['picker'] ?? '';
        $trash = ($params['folder'] ?? '') === 'trash';
        if ($trash && $picker !== '') {
            throw new BadRequestHttpException('Файлы из корзины нельзя выбрать.');
        }
        $query = $this->files();
        if (in_array($picker, ['editor', 'image'], true)) {
            $query->andWhere(['s3_private' => false]);
        }
        if ($picker === 'image') {
            $query->andWhere(['like', 'mime_type', 'image/%', false]);
        }
        $counts = (clone $query)->select(['COUNT(*)', 'media_folder_id'])->groupBy('media_folder_id')
            ->indexBy('media_folder_id')->column();
        $folders = (new Query())->from(self::FOLDERS)->orderBy('name')->all();
        foreach ($folders as &$folder) {
            $folder['count'] = (int)($counts[$folder['id']] ?? 0);
        }
        unset($folder);

        if ($trash) {
            $query = $this->files(true);
        } elseif (isset($params['folder']) && $params['folder'] !== '') {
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
        $review = $params['review'] ?? '';
        $order = ['uploaded_at' => SORT_DESC, 'id' => SORT_DESC];
        if ($review !== '' && !self::canManage()) {
            throw new \yii\web\ForbiddenHttpException('Недостаточно прав для проверки файлов.');
        }
        if ($trash) {
            $order = ['media_trashed_at' => SORT_DESC, 'id' => SORT_DESC];
            $review = '';
        } elseif ($review === 'unused') {
            MediaUsage::filterUnused($query);
        } elseif ($review === 'duplicates') {
            $matches = $this->files()->select('media_hash')->andWhere(['not', ['media_hash' => null]])
                ->groupBy('media_hash')->having('COUNT(*) > 1');
            $query->andWhere(['in', 'media_hash', $matches]);
            $order = ['media_hash' => SORT_ASC, 'id' => SORT_ASC];
        }
        $total = (int)$query->count();
        $pages = max(1, (int)ceil($total / self::PAGE_SIZE));
        $page = max(1, min($pages, (int)($params['page'] ?? 1)));
        $rows = $query->orderBy($order)->limit(self::PAGE_SIZE)
            ->offset(($page - 1) * self::PAGE_SIZE)->all();
        $items = array_map([$this, 'describe'], $rows);
        if ($rows && $review === 'duplicates') {
            $groups = $this->files()->select(['media_hash', 'first_id' => 'MIN(id)', 'copies' => 'COUNT(*)'])
                ->andWhere(['media_hash' => array_column($rows, 'media_hash')])->groupBy('media_hash')
                ->indexBy('media_hash')->asArray()->all();
            foreach ($rows as $i => $row) {
                $group = $groups[$row->media_hash] ?? null;
                if ($group) $items[$i]['group'] = ['id' => (string)$group['first_id'], 'count' => (int)$group['copies']];
            }
        }
        return compact('items', 'folders', 'page', 'pages', 'total') + [
            'trash' => $picker === '' && self::canManage() ? (int)$this->files(true)->count() : null,
            'trashDays' => MediaTrash::days(),
            'all' => array_sum($counts), 'unfiled' => (int)($counts[''] ?? 0),
        ];
    }

    public function describe(File $file): array
    {
        try {
            $url = $file->getUrl();
        } catch (\Throwable $e) {
            Yii::warning(['file' => $file->id, 'error' => $e::class], __METHOD__);
            $url = null;
        }
        $version = MediaOperations::version($file);
        $trashed = $file->media_trashed_at !== null;
        return [
            'trashedAt' => $trashed ? (int)$file->media_trashed_at : null,
            'id' => (string)$file->id, 'name' => $file->filename ?: basename($file->path),
            'size' => (int)$file->file_size, 'mime' => $file->mime_type,
            'storage' => $file->storage_type, 'date' => $file->uploaded_at,
            'folder' => $file->media_folder_id, 'url' => $url,
            'private' => (bool)$file->getAttribute('s3_private'),
            'alt' => $file->alt_attribute,
            'original' => $file->media_original_id ? (string)$file->media_original_id : null,
            'previewVersion' => $version,
            'thumbnail' => MediaThumbnail::enabledFor($file) && self::canRequestThumbnail($file)
                ? Url::to(['/admin/media/thumbnail', 'id' => $file->id, 'v' => $version, 'trash' => $trashed ? 1 : null]) : null,
        ];
    }

    /** Формы могут показывать привязанный файл, который недоступен через files(). */
    private static function canRequestThumbnail(File $file): bool
    {
        if (Yii::$app->user->can('admin')) return true;
        return $file->class_name === null && $file->item_id === null && $file->field_name === null
            && !$file->media_restricted && self::canView()
            && ($file->media_trashed_at === null || self::canManage());
    }

    public static function checkImage(string $path, string $mime): void
    {
        $info = @getimagesize($path);
        if (!$info || !in_array($mime, self::IMAGE_TYPES, true) || $info['mime'] !== $mime) {
            throw new BadRequestHttpException('Редактор поддерживает JPEG, PNG и WebP.');
        }
        if (max($info[0], $info[1]) > self::IMAGE_MAX_SIDE || $info[0] * $info[1] > self::IMAGE_MAX_PIXELS) {
            throw new BadRequestHttpException('Изображение превышает 24 Мп или 8192 пикселя по одной из сторон.');
        }
    }

    public function upload(UploadedFile $upload, ?int $folder, FileStorage $storage, ?File $source = null): File
    {
        $mime = UploadPolicy::validate($upload);
        $extension = strtolower($upload->extension);
        $type = trim((string)$storage->getStorageType()) ?: FileStorage::TYPE_LOCAL;
        if ($source) {
            if (!in_array($source->mime_type, self::IMAGE_TYPES, true)) {
                throw new BadRequestHttpException('Исходный файл не поддерживается редактором.');
            }
            self::checkImage($upload->tempName, $mime);
            if ($source->s3_private && ($type !== FileStorage::TYPE_S3 || !$storage->privateS3())) {
                throw new BadRequestHttpException('Для копии приватного изображения требуется приватное хранилище S3.');
            }
            $folder = $source->media_folder_id;
        }
        $key = ($type === FileStorage::TYPE_S3 ? 'media/' : '') . Yii::$app->security->generateRandomString(32) . '.' . $extension;
        $file = new File([
            'filename' => basename(str_replace('\\', '/', $upload->name)),
            'file_size' => $upload->size, 'mime_type' => $mime, 'path' => $key,
            'media_hash' => hash_file('sha256', $upload->tempName),
            'storage_type' => $type, 'media_folder_id' => $folder,
            's3_private' => $type === FileStorage::TYPE_S3 && $storage->privateS3(),
        ]);
        if ($source) {
            $file->media_original_id = $source->media_original_id ?: $source->id;
            $file->alt_attribute = $source->alt_attribute;
            $file->media_restricted = (bool)($source->media_restricted || $source->class_name || $source->item_id || $source->field_name);
        }
        if (!$file->validate()) {
            throw new BadRequestHttpException('Проверьте имя файла.');
        }

        $changes = new FileChanges();
        $thumbnail = MediaThumbnail::prepare($upload->tempName, $mime);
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
            MediaThumbnail::remember($file, $thumbnail);
            return $file;
        } catch (\Throwable $e) {
            $changes->discard();
            Yii::error($e, __METHOD__);
            throw new \yii\web\ServerErrorHttpException('Не удалось сохранить файл. Проверьте хранилище и папку.');
        }
    }
}
