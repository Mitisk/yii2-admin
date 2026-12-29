<?php

declare(strict_types=1);

namespace Mitisk\Yii2Admin\components;

use Mitisk\Yii2Admin\models\File;
use Yii;
use yii\web\BadRequestHttpException;
use yii\web\ConflictHttpException;
use yii\web\NotFoundHttpException;
use yii\web\UploadedFile;

final class MediaOperations
{
    public const BATCH_SIZE = 100;

    /** Повторяем проверку видимости в транзакции и блокируем строки в одном порядке. */
    private function lockedFiles(array $ids, bool $trash = false): array
    {
        $query = (new MediaLibrary())->files($trash)->andWhere(['id' => $ids])->orderBy('id');
        $files = MediaTrash::lock($query);
        if (count($files) !== count($ids)) {
            throw new NotFoundHttpException('Один из файлов недоступен. Обновите список.');
        }
        return $files;
    }

    /** Индексируем только старые загрузки с совпадающим размером, по несколько объектов за запрос. */
    public function scan(mixed $cursor, FileStorage $storage): array
    {
        $cursor = filter_var($cursor, FILTER_VALIDATE_INT);
        if ($cursor === false || $cursor < 0) throw new BadRequestHttpException('Некорректная позиция проверки.');
        $library = new MediaLibrary();
        $sizes = $library->repeatedSizes();
        $files = $library->files()->andWhere(['media_hash' => null])->andWhere(['>', 'id', $cursor])
            ->andWhere(['in', 'file_size', $sizes])->orderBy('id')->limit(9)->all();
        $checked = $skipped = 0;
        foreach (array_slice($files, 0, 8) as $file) {
            $cursor = (int)$file->id;
            try {
                $stream = $storage->openFile($file, (int)$file->file_size);
                try {
                    $hash = hash_init('sha256');
                    if (hash_update_stream($hash, $stream) !== (int)$file->file_size) {
                        throw new \RuntimeException('Размер файла изменился.');
                    }
                    File::updateAll(['media_hash' => hash_final($hash)], ['id' => $file->id, 'media_hash' => null]);
                    ++$checked;
                } finally {
                    fclose($stream);
                }
            } catch (\Throwable $e) {
                Yii::warning(['file' => $file->id, 'error' => $e::class], __METHOD__);
                ++$skipped;
            }
        }
        return compact('cursor', 'checked', 'skipped') + ['more' => count($files) > 8];
    }

    public function batch(mixed $action, mixed $ids, mixed $folder): array
    {
        if (!in_array($action, ['move', 'delete', 'restore', 'purge'], true) || !is_array($ids) || !$ids || count($ids) > self::BATCH_SIZE) {
            throw new BadRequestHttpException('Выберите от 1 до ' . self::BATCH_SIZE . ' файлов и укажите действие.');
        }
        foreach ($ids as $id) {
            if ((!is_string($id) && !is_int($id)) || !preg_match('/^[1-9]\d{0,18}$/D', (string)$id)) {
                throw new BadRequestHttpException('Некорректный номер файла.');
            }
        }
        $ids = array_values(array_unique($ids));
        $library = new MediaLibrary();
        $db = File::getDb();
        $result = $db->transaction(function () use ($library, $ids, $action, $folder) {
            $trash = in_array($action, ['restore', 'purge'], true);
            $files = $this->lockedFiles($ids, $trash);
            $done = $skipped = [];
            if ($action === 'move') {
                if ($folder === null || $folder === '') throw new BadRequestHttpException('Выберите папку.');
                File::updateAll(['media_folder_id' => $library->folderId($folder)], ['id' => $ids]);
                $done = array_map('strval', $ids);
            } elseif ($action === 'restore') {
                File::updateAll(['media_trashed_at' => null, 'media_trash_storage' => null], ['id' => $ids]);
                $done = array_map('strval', $ids);
            } else {
                // Проверяем все привязки до удаления: оригинал защищён и при выборе вместе с копией.
                $candidates = $library->files($trash)->andWhere(['id' => $ids]);
                MediaUsage::filterUnused($candidates);
                $unused = array_flip($candidates->select('id')->column());
                foreach ($files as $file) {
                    if (!isset($unused[$file->id]) || ($trash && !MediaTrash::enqueue($file))) {
                        $skipped[] = (string)$file->id;
                    } else {
                        if (!$trash) MediaTrash::put($file);
                        $done[] = (string)$file->id;
                    }
                }
            }
            return compact('done', 'skipped');
        });
        if ($action === 'purge') $result['failed'] = MediaTrash::flush($result['done']);
        return $result;
    }

    public static function canReplace(File $file): bool
    {
        $ext = strtolower(pathinfo($file->path, PATHINFO_EXTENSION));
        return in_array($file->mime_type, array_intersect_key(UploadPolicy::FORMATS, array_flip(UploadPolicy::extensions())), true)
            && (UploadPolicy::FORMATS[$ext] ?? null) === $file->mime_type
            && !File::find()->where(['media_original_id' => $file->id])->exists()
            && !File::find()->where(['path' => $file->path, 'storage_type' => $file->storage_type])
                ->andWhere(['<>', 'id', $file->id])->exists();
    }

    /** Сохраняем ID, путь, имя для ссылок, права и все привязки. */
    public function replace(File $file, UploadedFile $upload, FileStorage $storage, string $version): File
    {
        $mime = UploadPolicy::validate($upload);
        if ($mime !== $file->mime_type) {
            throw new BadRequestHttpException('Выберите файл того же формата, чтобы сохранить прежнюю ссылку.');
        }
        $db = File::getDb();
        $backup = $new = null;
        $written = false;
        try {
            $db->transaction(function () use (&$file, $upload, $storage, $version, &$backup, &$new, &$written) {
                $current = $this->lockedFiles([$file->id])[0];
                if ($current->mime_type !== $file->mime_type || $version !== self::version($current)) {
                    throw new ConflictHttpException('Файл уже изменился. Обновите список перед заменой.');
                }
                $file = $current;
                if (!self::canReplace($file)) {
                    throw new ConflictHttpException('Замена этого файла недоступна. Проверьте формат и связанные копии.');
                }
                $backup = $storage->openFile($file, (int)$file->file_size);
                if (fstat($backup)['size'] !== (int)$file->file_size) {
                    throw new ConflictHttpException('Размер исходного файла изменился в хранилище.');
                }
                if ($file->storage_type === FileStorage::TYPE_LOCAL) {
                    // На Windows открытый исходник может блокировать атомарное переименование.
                    $temp = tmpfile();
                    if (stream_copy_to_stream($backup, $temp) !== (int)$file->file_size) throw new \RuntimeException();
                    fclose($backup);
                    $backup = $temp;
                }
                $new = fopen($upload->tempName, 'rb');
                $file->file_size = $upload->size;
                $file->media_hash = hash_file('sha256', $upload->tempName);
                $file->uploaded_at = date('Y-m-d H:i:s');
                if (!$file->save(true, ['media_hash', 'file_size', 'uploaded_at'])) throw new \RuntimeException();
                $storage->overwrite($file, $new);
                $written = true;
            });
            MediaThumbnail::remember($file, MediaThumbnail::prepare($upload->tempName, $mime));
            return $file;
        } catch (\Throwable $e) {
            if ($written) {
                try {
                    $storage->overwrite($file, $backup);
                } catch (\Throwable $restoreError) {
                    Yii::error(['file' => $file->id, 'restore' => $restoreError::class], __METHOD__);
                    throw new \yii\web\ServerErrorHttpException('Не удалось восстановить файл. Проверьте хранилище.');
                }
            }
            if ($e instanceof \yii\web\HttpException) throw $e;
            Yii::error(['file' => $file->id, 'error' => $e::class], __METHOD__);
            throw new \yii\web\ServerErrorHttpException('Не удалось заменить файл. Проверьте доступ к хранилищу.');
        } finally {
            if (is_resource($backup)) fclose($backup);
            if (is_resource($new)) fclose($new);
        }
    }

    public static function version(File $file): string
    {
        return substr(hash('sha256', implode('|', [
            $file->id, $file->path, $file->storage_type, (int)$file->s3_private, $file->mime_type,
            $file->uploaded_at, $file->file_size, $file->media_hash,
        ])), 0, 16);
    }
}
