<?php

declare(strict_types=1);

namespace Mitisk\Yii2Admin\components;

use Mitisk\Yii2Admin\models\File;
use Yii;
use yii\helpers\FileHelper;
use yii\validators\FileValidator;
use yii\web\BadRequestHttpException;
use yii\web\UploadedFile;

final class UploadPolicy
{
    public const FORMATS = [
        'jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'png' => 'image/png',
        'webp' => 'image/webp', 'gif' => 'image/gif', 'pdf' => 'application/pdf',
        'mp3' => 'audio/mpeg', 'mp4' => 'video/mp4', 'webm' => 'video/webm', 'txt' => 'text/plain',
    ];

    /** Нормализация до начала записи настроек и обработки загрузок формы. */
    public static function prepare(array $settings, array $post): array
    {
        foreach ($settings as $setting) {
            if ($setting->model_name !== File::class || !array_key_exists($setting->id, $post)) {
                continue;
            }
            $value = $post[$setting->id];
            if ($setting->attribute === 'upload_extensions') {
                $values = is_array($value) ? $value : explode(',', (string)$value);
                $extensions = [];
                foreach ($values as $ext) {
                    if ($ext === '') {
                        continue;
                    }
                    $ext = is_string($ext) ? strtolower(ltrim(trim($ext), '.')) : '';
                    if (!isset(self::FORMATS[$ext])) {
                        throw new \InvalidArgumentException('Выберите расширения из списка поддерживаемых форматов.');
                    }
                    $extensions[$ext] = $ext;
                }
                if (!$extensions) {
                    throw new \InvalidArgumentException('Выберите хотя бы одно расширение файла.');
                }
                $post[$setting->id] = implode(',', $extensions);
                continue;
            }
            if (!is_scalar($value)) {
                throw new \InvalidArgumentException('Проверьте настройки хранилища.');
            }
            if ($setting->attribute === 'trash_days' && filter_var($value, FILTER_VALIDATE_INT, [
                'options' => ['min_range' => 0, 'max_range' => MediaTrash::MAX_DAYS],
            ]) === false) {
                throw new \InvalidArgumentException('Срок хранения в корзине должен быть целым числом от 0 до ' . MediaTrash::MAX_DAYS . '.');
            }
            if ($setting->attribute === 'thumbnail_mode' && !isset(MediaThumbnail::MODES[$value])) {
                throw new \InvalidArgumentException('Выберите режим создания миниатюр.');
            }
            if (isset(MediaThumbnail::LIMITS[$setting->attribute])) {
                [$min, $max] = MediaThumbnail::LIMITS[$setting->attribute];
                $number = filter_var($value, FILTER_VALIDATE_INT);
                if ($number === false || $number < $min || $number > $max) {
                    throw new \InvalidArgumentException("$setting->label — целое число от $min до $max.");
                }
            }
            if (in_array($setting->attribute, ['upload_max_count', 'upload_max_mb'], true)) {
                $number = filter_var($value, FILTER_VALIDATE_INT);
                if (!$number || $number < 1 || $number > intdiv(PHP_INT_MAX, 1048576)) {
                    throw new \InvalidArgumentException('Размер и количество файлов должны быть положительными целыми числами.');
                }
            }
            if ($setting->attribute === 'storage_type' && !in_array($value, ['local', 's3', 'ftp', ''], true)) {
                throw new \InvalidArgumentException('Выберите тип хранилища.');
            }
            if ($setting->attribute === 's3_access' && !in_array($value, ['private', 'public'], true)) {
                throw new \InvalidArgumentException('Выберите режим доступа S3.');
            }
            if ($setting->attribute === 'ftp_public_url' && $value !== ''
                && (!filter_var($value, FILTER_VALIDATE_URL) || !in_array(parse_url($value, PHP_URL_SCHEME), ['http', 'https'], true))) {
                throw new \InvalidArgumentException('Укажите публичный HTTP или HTTPS адрес для FTP.');
            }
        }
        return $post;
    }

    public static function extensions(): array
    {
        $allowed = Yii::$app->settings->get(File::class, 'upload_extensions', implode(',', array_keys(self::FORMATS)));
        return array_values(array_intersect(explode(',', $allowed), array_keys(self::FORMATS)));
    }

    public static function sizeLimit(): int
    {
        $max = max(1, (int)Yii::$app->settings->get(File::class, 'upload_max_mb', 25)) * 1048576;
        return (new FileValidator(['maxSize' => $max]))->getSizeLimit() ?: $max;
    }

    public static function countLimit(): int
    {
        $max = max(1, (int)Yii::$app->settings->get(File::class, 'upload_max_count', 20));
        $php = (int)ini_get('max_file_uploads');
        return $php > 0 ? min($max, $php) : $max;
    }

    public static function checkCount(int $count): void
    {
        if ($count < 1 || $count > self::countLimit()) {
            throw new BadRequestHttpException('За один раз можно загрузить от 1 до ' . self::countLimit() . ' файлов.');
        }
    }

    public static function validate(UploadedFile $upload): string
    {
        if ($upload->hasError || !$upload->size || $upload->size > self::sizeLimit()) {
            throw new BadRequestHttpException('Проверьте размер файла. Лимит ' . Yii::$app->formatter->asShortSize(self::sizeLimit()) . '.');
        }
        $extension = strtolower($upload->extension);
        if (!in_array($extension, self::extensions(), true)) {
            throw new BadRequestHttpException('Это расширение файла запрещено в настройках.');
        }
        $mime = FileHelper::getMimeType($upload->tempName, null, false);
        if (self::FORMATS[$extension] !== $mime
            || (str_starts_with($mime, 'image/') && !@getimagesize($upload->tempName))) {
            throw new BadRequestHttpException('Формат файла не соответствует расширению.');
        }
        return $mime;
    }
}
