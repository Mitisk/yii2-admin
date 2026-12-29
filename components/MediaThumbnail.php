<?php

declare(strict_types=1);

namespace Mitisk\Yii2Admin\components;

use Mitisk\Yii2Admin\models\File;
use Yii;
use yii\caching\FileCache;
use yii\helpers\StringHelper;

final class MediaThumbnail
{
    public const MODES = ['off' => 'Выключено', 'lazy' => 'При первом показе', 'upload' => 'При загрузке'];
    public const LIMITS = ['thumbnail_size' => [160, 1024], 'thumbnail_quality' => [40, 100]];
    private const DIRECTORY = '@runtime/admin-media-thumbnails';
    private const TTL = 7 * 86400;
    private const RETRY_AFTER = 60;

    public static function supported(): bool
    {
        return function_exists('imagewebp') && function_exists('imagecreatefromwebp')
            && function_exists('imagecreatefromjpeg') && function_exists('imagecreatefrompng');
    }

    private static function mode(): string
    {
        return (string)Yii::$app->settings->get(File::class, 'thumbnail_mode', 'off');
    }

    public static function enabledFor(File $file): bool
    {
        return in_array($file->mime_type, MediaLibrary::IMAGE_TYPES, true)
            && $file->file_size <= FileStorage::IMAGE_LIMIT && self::supported()
            && in_array(self::mode(), ['lazy', 'upload'], true);
    }

    private static function options(): array
    {
        $params = [];
        foreach (self::LIMITS as $name => [$min, $max]) {
            $params[] = min($max, max($min, (int)Yii::$app->settings->get(File::class, $name, $min)));
        }
        return $params;
    }

    private static function cache(): FileCache
    {
        return new FileCache(['cachePath' => self::DIRECTORY, 'dirMode' => 0700, 'fileMode' => 0600]);
    }

    private static function stamp(File $file): array
    {
        return [$file->media_hash ?: MediaOperations::version($file), ...self::options()];
    }

    /** Временный файл ещё доступен до перемещения в хранилище. */
    public static function prepare(string $path, string $mime): ?string
    {
        if (!in_array($mime, MediaLibrary::IMAGE_TYPES, true) || !self::supported() || self::mode() !== 'upload') {
            return null;
        }
        try {
            if (filesize($path) > FileStorage::IMAGE_LIMIT) return null;
            MediaLibrary::checkImage($path, $mime);
            return self::render($path, $mime);
        } catch (\Throwable $e) {
            Yii::warning($e::class, __METHOD__);
            return null;
        }
    }

    public static function remember(File $file, ?string $bytes): void
    {
        if ($bytes) self::store($file, $bytes);
    }

    private static function store(File $file, ?string $bytes): void
    {
        try {
            self::cache()->set((string)$file->id, [self::stamp($file), $bytes], $bytes ? self::TTL : self::RETRY_AFTER);
        } catch (\Throwable $e) {
            Yii::warning(['file' => $file->id, 'error' => $e::class], __METHOD__);
        }
    }

    public static function forget(File $file): void
    {
        try {
            if (is_dir(Yii::getAlias(self::DIRECTORY))) self::cache()->delete((string)$file->id);
        } catch (\Throwable $e) {
            Yii::warning(['file' => $file->id, 'error' => $e::class], __METHOD__);
        }
    }

    /** Вызывается после проверки доступа к текущей записи, включая попадания в кеш. */
    public static function get(File $file, FileStorage $storage): ?string
    {
        if (!self::enabledFor($file)) return null;
        try {
            $cached = self::cache()->get((string)$file->id);
            if ($cached && $cached[0] === self::stamp($file)) return $cached[1];

            $stream = $storage->openImage($file);
            try {
                $bytes = self::render(stream_get_meta_data($stream)['uri'], $file->mime_type);
            } finally {
                fclose($stream);
            }
        } catch (\Throwable $e) {
            Yii::warning(['file' => $file->id, 'storage' => $file->storage_type, 'error' => $e::class], __METHOD__);
            $bytes = null;
        }
        // При повторном открытии списка сразу после сбоя не скачиваем объект заново.
        self::store($file, $bytes);
        return $bytes;
    }

    private static function render(string $path, string $mime): ?string
    {
        [$side, $quality] = self::options();
        [$width, $height] = getimagesize($path);
        if (!$width || !$height) return null;
        $limit = StringHelper::convertIniSizeToBytes(ini_get('memory_limit'));
        $needed = $width * $height * 6 + $side * $side * 12 + 12 * 1048576;
        if ($limit > 0 && memory_get_usage(true) + $needed > $limit) return null;

        $image = match ($mime) {
            'image/png' => @imagecreatefrompng($path),
            'image/jpeg' => @imagecreatefromjpeg($path),
            'image/webp' => @imagecreatefromwebp($path),
        };
        if (!$image) return null;
        $scale = min(1, $side / max($width, $height));
        $w = max(1, (int)round($width * $scale));
        $h = max(1, (int)round($height * $scale));
        $thumb = imagecreatetruecolor($w, $h);
        imagealphablending($thumb, false);
        imagesavealpha($thumb, true);
        if (!imagecopyresampled($thumb, $image, 0, 0, 0, 0, $w, $h, $width, $height)) return null;
        unset($image);

        if ($mime === 'image/jpeg' && function_exists('exif_read_data')) {
            $orientation = (int)(@exif_read_data($path, 'IFD0')['Orientation'] ?? 1);
            if (in_array($orientation, [2, 5, 7], true)) imageflip($thumb, IMG_FLIP_HORIZONTAL);
            if ($orientation === 4) imageflip($thumb, IMG_FLIP_VERTICAL);
            $angle = match ($orientation) {
                3 => 180, 5, 8 => 90, 6, 7 => -90, default => 0,
            };
            if ($angle) $thumb = imagerotate($thumb, $angle, 0);
        }
        ob_start();
        try {
            return imagewebp($thumb, null, $quality) ? (ob_get_contents() ?: null) : null;
        } finally {
            ob_end_clean();
        }
    }
}
