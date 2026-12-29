<?php

namespace Mitisk\Yii2Admin\components;

use Aws\S3\S3Client;
use Yii;
use yii\base\Component;
use yii\base\Exception;
use yii\helpers\FileHelper;

use Mitisk\Yii2Admin\models\File;

class FileStorage extends Component
{
    const TYPE_LOCAL = 'local';
    public const IMAGE_LIMIT = 50 * 1048576;
    const TYPE_FTP = 'ftp';
    const TYPE_S3 = 's3';

    /**
     * @return string
     */
    public function getStorageType()
    {
        return trim((string)Yii::$app->settings->get(File::class, 'storage_type')) ?: self::TYPE_LOCAL;
    }

    public function privateS3(): bool
    {
        return Yii::$app->settings->get(File::class, 's3_access', 'public') === 'private';
    }

    public function label(): string
    {
        return match ($this->getStorageType()) {
            self::TYPE_FTP => 'FTP',
            self::TYPE_S3 => $this->privateS3() ? 'S3 · Приватный' : 'S3 · Публичный',
            default => 'Локальный диск',
        };
    }

    /** Проверяем только сохранённую конфигурацию. Не возвращаем ответы провайдера и секреты. */
    public function checkConnection(): array
    {
        $type = $this->getStorageType();
        $error = static fn(string $message) => ['ok' => false, 'message' => $message];
        try {
            if ($type === self::TYPE_S3) {
                if (!class_exists(S3Client::class)) {
                    return $error('Для S3 установите пакет aws/aws-sdk-php.');
                }
                $bucket = Yii::$app->settings->get(File::class, 's3_bucket');
                $client = $this->getS3Client();
                if (!$bucket || !$client) {
                    return $error('Укажите бакет и оба ключа S3.');
                }
                $client->headBucket(['Bucket' => $bucket, '@http' => ['timeout' => 8, 'connect_timeout' => 4]]);
                return ['ok' => true, 'message' => 'Бакет S3 доступен. Права записи не проверялись.'];
            }
            if ($type === self::TYPE_FTP) {
                if (!function_exists('ftp_connect')) {
                    return $error('В PHP не подключено расширение FTP.');
                }
                $connection = $this->getFtpConnection();
                if (!$connection) {
                    return $error('Не удалось подключиться к FTP. Проверьте адрес и учётные данные.');
                }
                try {
                    $dir = Yii::$app->settings->get(File::class, 'ftp_path') ?: '/';
                    if (!@ftp_chdir($connection, $dir)) {
                        return $error('Каталог FTP недоступен.');
                    }
                    return ['ok' => true, 'message' => 'Каталог FTP доступен. Права записи не проверялись.'];
                } finally {
                    ftp_close($connection);
                }
            }
            $dir = $this->localPath('');
            FileHelper::createDirectory($dir);
            $path = $this->localPath('.check-' . Yii::$app->security->generateRandomString());
            $handle = fopen($path, 'xb');
            if (!$handle) {
                return $error('Не удалось создать файл в каталоге загрузки.');
            }
            try {
                if (fwrite($handle, 'test') !== 4) {
                    return $error('Запись в каталог загрузки недоступна.');
                }
            } finally {
                fclose($handle);
                unlink($path);
            }
            return ['ok' => true, 'message' => 'Локальный диск доступен. Запись и удаление проверены.'];
        } catch (\Throwable) {
            return $error(match ($type) {
                self::TYPE_S3 => 'Проверка S3 не прошла. Проверьте адрес, регион, ключи и доступ к бакету.',
                self::TYPE_FTP => 'Проверьте параметры FTP и доступ к каталогу.',
                default => 'Проверьте путь и права записи в каталог загрузки.',
            });
        }
    }

    /**
     * @param string $sourcePath Local path to the file to be saved
     * @param string $filename Desired filename
     * @return string|false The path relative to storage root or false on failure
     */
    public function save($sourcePath, $filename)
    {
        $type = $this->getStorageType();
        
        // Trim type to avoid whitespace issues
        $type = trim($type);

        switch ($type) {
            case self::TYPE_FTP:
                return $this->saveFtp($sourcePath, $filename);
            case self::TYPE_S3:
                return $this->saveS3($sourcePath, $filename);
            case self::TYPE_LOCAL:
            default:
                return $this->saveLocal($sourcePath, $filename);
        }
    }

    /**
     * @param string $path Path stored in DB
     * @param string $type Storage type (optional, defaults to current setting, but for deletion we might need the type the file was stored with)
     * @return bool
     */
    public function delete($path, $type = null)
    {
        if ($type === null) {
            $type = $this->getStorageType();
        }

        switch ($type) {
            case self::TYPE_FTP:
                return $this->deleteFtp($path);
            case self::TYPE_S3:
                return $this->deleteS3($path);
            case self::TYPE_LOCAL:
            default:
                return $this->deleteLocal($path);
        }
    }

    /**
     * @param string $path Path stored in DB
     * @param string $type Storage type
     * @return string|null Public URL to the file
     */
    public function getUrl($path, $type = null)
    {
        if ($type === null) {
            $type = $this->getStorageType();
        }

        switch ($type) {
            case self::TYPE_FTP:
                // FTP usually doesn't have a direct public URL unless mapped. 
                // We'll return null or a configured base URL if available.
                // Assuming for now user might have a web server mapping to FTP path or it's internal.
                // But typically FTP is just storage. If there's a public web view, we need a setting for it.
                $baseUrl = Yii::$app->settings->get('Mitisk\Yii2Admin\models\File', 'ftp_public_url');
                return $baseUrl ? rtrim($baseUrl, '/') . '/' . ltrim($path, '/') : null;
                
            case self::TYPE_S3:
                return $this->getUrlS3($path);

            case self::TYPE_LOCAL:
            default:
                $webroot = Yii::getAlias('@webroot');
                $web = Yii::getAlias('@web');
                // If path is absolute on disk, try to make it relative to webroot
                if (str_starts_with($path, $webroot)) {
                    return $web . substr($path, strlen($webroot));
                }
                // If path is already relative (e.g. uploads/file.jpg)
                return $web . '/' . ltrim($path, '/');
        }
    }

    /**
     * @param string $path Path stored in DB or relative path
     * @param string $type Storage type
     * @return bool
     */
    public function fileExists($path, $type = null)
    {
        if ($type === null) {
            $type = $this->getStorageType();
        }

        switch ($type) {
            case self::TYPE_FTP:
                return $this->existsFtp($path);
            case self::TYPE_S3:
                return $this->existsS3($path);
            case self::TYPE_LOCAL:
            default:
                return $this->existsLocal($path);
        }
    }

    /** Читаем объект по сохранённому ключу без публичного URL и зависимости от CORS.
     * @return resource Поток закрывает Response после отправки.
     */
    public function openImage(File $file)
    {
        $limit = self::IMAGE_LIMIT;
        if (!in_array($file->mime_type, MediaLibrary::IMAGE_TYPES, true) || $file->file_size > $limit) {
            throw new \yii\web\BadRequestHttpException('Выберите JPEG, PNG или WebP размером до 50 МБ.');
        }
        $stream = $this->openFile($file, $limit);
        try {
            MediaLibrary::checkImage(stream_get_meta_data($stream)['uri'], $file->mime_type);
            return $stream;
        } catch (\Throwable $e) {
            fclose($stream);
            throw $e;
        }
    }

    private function localFilename(string $path): string
    {
        $relative = ltrim(str_replace('\\', '/', $path), '/');
        if (str_starts_with($relative, 'web/')) {
            $relative = substr($relative, 4);
        }
        if (str_starts_with($relative, 'uploads/')) {
            $root = realpath($this->localPath(''));
            $relative = substr($relative, 8);
        } else {
            $root = realpath(Yii::getAlias('@webroot'));
        }
        $location = $root ? realpath($root . DIRECTORY_SEPARATOR . $relative) : false;
        if (!$location || !str_starts_with($location, $root . DIRECTORY_SEPARATOR) || !is_file($location)) {
            throw new \RuntimeException('Файл недоступен.');
        }
        return $location;
    }

    /** @return resource */
    public function openFile(File $file, int $limit)
    {
        $path = $file->getResolvedPath();
        $stream = null;
        try {
            if ($file->storage_type === self::TYPE_LOCAL) {
                $stream = fopen($this->localFilename($path), 'rb');
            } elseif ($file->storage_type === self::TYPE_FTP) {
                $connection = $this->getFtpConnection();
                if (!$connection) throw new \RuntimeException();
                try {
                    $size = ftp_size($connection, $path);
                    $stream = tmpfile();
                    if ($size <= 0 || $size > $limit || !ftp_fget($connection, $stream, $path, FTP_BINARY)) {
                        throw new \RuntimeException();
                    }
                } finally {
                    ftp_close($connection);
                }
            } elseif ($file->storage_type === self::TYPE_S3) {
                $stream = tmpfile();
                $object = $this->getS3Client()->getObject([
                    'Bucket' => Yii::$app->settings->get(File::class, 's3_bucket'),
                    'Key' => $path, 'Range' => 'bytes=0-' . $limit,
                ]);
                $body = $object['Body'];
                try {
                    while (!$body->eof()) {
                        $chunk = $body->read(65536);
                        if ($chunk === '') break;
                        if (fwrite($stream, $chunk) !== strlen($chunk) || ftell($stream) > $limit) {
                            throw new \RuntimeException();
                        }
                    }
                } finally {
                    $body->close();
                }
            }
            if (!$stream || fstat($stream)['size'] > $limit) {
                throw new \RuntimeException();
            }
            rewind($stream);
            return $stream;
        } catch (\Throwable $e) {
            if (is_resource($stream)) fclose($stream);
            if ($e instanceof \yii\web\BadRequestHttpException) throw $e;
            $details = ['file' => $file->id, 'storage' => $file->storage_type, 'error' => $e::class];
            if ($e instanceof \Aws\Exception\AwsException) {
                // Текст ошибки SDK может содержать URL с подписью и заголовки запроса.
                $details['http'] = $e->getStatusCode();
                $code = (string)$e->getAwsErrorCode();
                if (preg_match('/^[A-Za-z0-9._-]{1,64}$/D', $code)) {
                    $details['aws_code'] = $code;
                }
            }
            Yii::warning($details, __METHOD__);
            throw new \yii\web\BadRequestHttpException('Не удалось прочитать файл. Проверьте доступ к хранилищу.');
        }
    }

    /** Заменяем по сохранённому ключу, даже если настройки новых загрузок изменились.
     * @param resource $stream
     */
    public function overwrite(File $file, $stream): void
    {
        $path = $file->getResolvedPath();
        rewind($stream);
        if ($file->storage_type === self::TYPE_S3) {
            $params = [
                'Bucket' => Yii::$app->settings->get(File::class, 's3_bucket'),
                'Key' => $path, 'Body' => $stream, 'ContentType' => $file->mime_type,
            ];
            if (!$file->s3_private) $params['ACL'] = 'public-read';
            $this->getS3Client()->putObject($params);
            return;
        }
        if ($file->storage_type === self::TYPE_FTP) {
            $connection = $this->getFtpConnection();
            if (!$connection) throw new \RuntimeException();
            $temp = $path . '.' . Yii::$app->security->generateRandomString(16) . '.tmp';
            try {
                if (!@ftp_fput($connection, $temp, $stream, FTP_BINARY) || !@ftp_rename($connection, $temp, $path)) {
                    @ftp_delete($connection, $temp);
                    throw new \RuntimeException();
                }
            } finally {
                ftp_close($connection);
            }
            return;
        }
        if ($file->storage_type !== self::TYPE_LOCAL) throw new \RuntimeException();
        $destination = $this->localFilename($path);
        $temp = tempnam(dirname($destination), 'media-');
        if (!$temp) throw new \RuntimeException();
        try {
            $size = fstat($stream)['size'];
            if (file_put_contents($temp, $stream) !== $size
                || !chmod($temp, fileperms($destination) & 0777) || !rename($temp, $destination)) {
                throw new \RuntimeException();
            }
        } finally {
            if (is_file($temp)) unlink($temp);
        }
    }

    // --- LOCAL ---

    protected function existsLocal($path)
    {
         $uploadDir = Yii::$app->settings->get('Mitisk\Yii2Admin\models\File', 'local_upload_dir', 'uploads/');
         $uploadDir = Yii::getAlias($uploadDir);
         // If path is absolute
         if (file_exists($path)) return true;
         // If path is relative to upload dir
         if (file_exists($uploadDir . '/' . $path)) return true;
         // If path is relative to webroot
         $webroot = Yii::getAlias('@webroot');
         if (file_exists($webroot . '/' . ltrim($path, '/'))) return true;

         return false;
    }

    public function localPath(string $filename): string
    {
        $uploadDir = Yii::$app->settings->get('Mitisk\Yii2Admin\models\File', 'local_upload_dir', 'uploads/');
        return rtrim(Yii::getAlias($uploadDir), '/\\') . '/' . $filename;
    }

    protected function saveLocal($sourcePath, $filename)
    {
        $targetPath = $this->localPath($filename);
        $uploadDir = dirname($targetPath);
        
        if (!is_dir($uploadDir)) {
            FileHelper::createDirectory($uploadDir);
        }

        if (rename($sourcePath, $targetPath)) {
            // Return path relative to webroot if possible, or relative to app
            // Existing logic seems to store something like 'uploads/filename.jpg'
            return 'uploads/' . $filename; 
        }
        return false;
    }

    protected function deleteLocal($path)
    {
        $fullPath = $path;
        if (!file_exists($fullPath) && !str_starts_with($fullPath, '/') && !str_starts_with($fullPath, ':')) {
             $fullPath = Yii::getAlias('@webroot') . '/' . $path;
        }

        if (file_exists($fullPath)) {
            return unlink($fullPath);
        }
        return true; // considered deleted if not exists
    }

    // --- FTP ---

    protected function getFtpConnection()
    {
        $host = Yii::$app->settings->get('Mitisk\Yii2Admin\models\File', 'ftp_host');
        $user = Yii::$app->settings->get('Mitisk\Yii2Admin\models\File', 'ftp_user');
        $pass = Yii::$app->settings->get('Mitisk\Yii2Admin\models\File', 'ftp_pass');
        $port = (int)Yii::$app->settings->get(File::class, 'ftp_port') ?: 21;

        if (!$host || !$user) return false;

        $conn = @ftp_connect($host, $port, 10);
        if ($conn && @ftp_login($conn, $user, $pass)) {
            ftp_set_option($conn, FTP_TIMEOUT_SEC, 90);
            ftp_pasv($conn, true);
            return $conn;
        }
        if ($conn) ftp_close($conn);
        return false;
    }

    protected function saveFtp($sourcePath, $filename)
    {
        $conn = $this->getFtpConnection();
        if (!$conn) return false;

        $basePath = Yii::$app->settings->get('Mitisk\Yii2Admin\models\File', 'ftp_path', '/');
        $remoteFile = rtrim($basePath, '/') . '/' . $filename;

        // Ensure directory exists - simplified, might fail if deep recursion needed
        $dir = dirname($remoteFile);
        if ($dir !== '.' && $dir !== '/') {
             @ftp_mkdir($conn, $dir); 
        }

        $success = ftp_put($conn, $remoteFile, $sourcePath, FTP_BINARY);
        ftp_close($conn);

        return $success ? $remoteFile : false;
    }

    protected function deleteFtp($path)
    {
        $conn = $this->getFtpConnection();
        if (!$conn) return false;

        $success = ftp_delete($conn, $path);
        ftp_close($conn);
        return $success;
    }

    protected function existsFtp($path)
    {
        $conn = $this->getFtpConnection();
        if (!$conn) return false;

        $basePath = Yii::$app->settings->get('Mitisk\Yii2Admin\models\File', 'ftp_path', '/');
        // Handle if path is full or relative
        // For simplicity, just check size for now as existence check
        $remoteFile = str_starts_with($path, '/') ? $path : rtrim($basePath, '/') . '/' . $path;

        $size = ftp_size($conn, $remoteFile);
        ftp_close($conn);

        return $size != -1;
    }

    // --- S3 ---

    protected function getS3Client()
    {
        $key = Yii::$app->settings->get('Mitisk\Yii2Admin\models\File', 's3_key');
        $secret = Yii::$app->settings->get('Mitisk\Yii2Admin\models\File', 's3_secret');
        $region = Yii::$app->settings->get(File::class, 's3_region') ?: 'us-east-1';
        $endpoint = Yii::$app->settings->get('Mitisk\Yii2Admin\models\File', 's3_endpoint');
        
        if (!$key || !$secret || !class_exists(S3Client::class)) return null;

        $config = [
            'version' => 'latest',
            'region'  => $region,
            'credentials' => [
                'key'    => $key,
                'secret' => $secret,
            ],
        ];

        if ($endpoint) {
            $config['endpoint'] = $endpoint;
            $config['use_path_style_endpoint'] = (bool)Yii::$app->settings->get('Mitisk\Yii2Admin\models\File', 's3_path_style', false);
        }

        return new S3Client($config);
    }

    protected function saveS3($sourcePath, $filename)
    {
        $s3 = $this->getS3Client();
        if (!$s3) return false;

        $bucket = Yii::$app->settings->get('Mitisk\Yii2Admin\models\File', 's3_bucket');
        $prefix = Yii::$app->settings->get('Mitisk\Yii2Admin\models\File', 's3_prefix', '');
        
        $key = ltrim($prefix . '/' . $filename, '/');

        try {
            $params = [
                'Bucket' => $bucket,
                'Key'    => $key,
                'SourceFile' => $sourcePath,
            ];
            if (!$this->privateS3()) {
                $params['ACL'] = 'public-read';
            }
            $s3->putObject($params);
            
            return $key;
        } catch (\Exception $e) {
            Yii::error('S3 Upload Error: ' . $e->getMessage());
            return false;
        }
    }

    protected function deleteS3($path)
    {
        $s3 = $this->getS3Client();
        if (!$s3) return false;

        $bucket = Yii::$app->settings->get('Mitisk\Yii2Admin\models\File', 's3_bucket');
        
        try {
            $s3->deleteObject([
                'Bucket' => $bucket,
                'Key'    => $path
            ]);
            return true;
        } catch (\Exception $e) {
            Yii::error('S3 Delete Error: ' . $e->getMessage());
            return false;
        }
    }

    protected function existsS3($path)
    {
        $s3 = $this->getS3Client();
        if (!$s3) return false;

        $bucket = Yii::$app->settings->get('Mitisk\Yii2Admin\models\File', 's3_bucket');
        // Construct key same way as saveS3 if possible, but path usually comes from save return
        // If checking before save, path is just filename?
        // Logic: if path contains /, assume key. If simple filename, prepend prefix.
        
        $key = $path;
        if (!str_contains($path, '/')) {
             $prefix = Yii::$app->settings->get('Mitisk\Yii2Admin\models\File', 's3_prefix', '');
             $key = ltrim($prefix . '/' . $path, '/');
        }

        return $s3->doesObjectExist($bucket, $key);
    }

    public function temporaryS3Url(string $path): ?string
    {
        $s3 = $this->getS3Client();
        if (!$s3) return null;
        $command = $s3->getCommand('GetObject', [
            'Bucket' => Yii::$app->settings->get(File::class, 's3_bucket'),
            'Key' => $path,
        ]);
        return (string)$s3->createPresignedRequest($command, '+15 minutes')->getUri();
    }

    protected function getUrlS3($path)
    {
        $s3 = $this->getS3Client();
        if (!$s3) return null;
        
        $bucket = Yii::$app->settings->get('Mitisk\Yii2Admin\models\File', 's3_bucket');
        return $s3->getObjectUrl($bucket, $path);
    }
}
