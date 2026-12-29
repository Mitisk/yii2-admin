<?php

declare(strict_types=1);

namespace Mitisk\Yii2Admin\tests\unit\core;

use Mitisk\Yii2Admin\components\FileStorage;
use Mitisk\Yii2Admin\components\MediaLibrary;
use Mitisk\Yii2Admin\components\MediaOperations;
use Mitisk\Yii2Admin\components\MediaThumbnail;
use Mitisk\Yii2Admin\models\File;
use Mitisk\Yii2Admin\tests\TestCase;
use Yii;
use yii\web\NotFoundHttpException;
use yii\web\UploadedFile;

final class MediaThumbnailTest extends TestCase
{
    private array $uploads = [];
    private ?File $file = null;
    private FakeThumbnailStorage $storage;

    protected function setUp(): void
    {
        parent::setUp();
        $this->loginAs(self::ADMIN_ID);
        Yii::$app->set('user', Yii::$app->adminUser);
        Yii::$app->settings->set(File::class, 'storage_type', 's3');
        Yii::$app->settings->set(File::class, 's3_prefix', 'gallery');
        Yii::$app->settings->set(File::class, 's3_access', 'private');
        $this->storage = new FakeThumbnailStorage();
    }

    protected function tearDown(): void
    {
        if ($this->file) MediaThumbnail::forget($this->file);
        foreach ($this->uploads as $path) {
            if (is_file($path)) unlink($path);
        }
        parent::tearDown();
    }

    private function image(int $width = 800, int $height = 400): UploadedFile
    {
        if (!MediaThumbnail::supported()) self::markTestSkipped('Требуется GD с WebP.');
        $this->uploads[] = $path = tempnam(sys_get_temp_dir(), 'preview');
        imagepng(imagecreatetruecolor($width, $height), $path);
        return new UploadedFile(['name' => 'photo.png', 'tempName' => $path, 'size' => filesize($path),
            'type' => 'image/png', 'error' => UPLOAD_ERR_OK]);
    }

    private function upload(): File
    {
        $this->file = (new MediaLibrary())->upload($this->image(), null, $this->storage);
        $this->file->refresh();
        return $this->file;
    }

    private function assertPreview(int $width, int $height): void
    {
        $bytes = MediaThumbnail::get($this->file, $this->storage);
        self::assertNotNull($bytes);
        $info = getimagesizefromstring($bytes);
        self::assertSame([$width, $height, 'image/webp'], [$info[0], $info[1], $info['mime']]);
    }

    public function testDisabledDoesNotReadOriginal(): void
    {
        $file = new File(['filename' => 'photo.png', 'mime_type' => 'image/png', 'path' => 'gallery/photo.png',
            'file_size' => 80, 'storage_type' => 's3', 's3_private' => 1]);
        self::assertTrue($file->save());
        self::assertNull(MediaThumbnail::get($file, $this->storage));
        self::assertSame(0, $this->storage->reads);
        $this->expectException(NotFoundHttpException::class);
        $this->runAction('admin/media/thumbnail', ['id' => $file->id]);
    }

    public function testAttachedS3FileKeepsItsKeyAfterComponentSwitchesToLocalStorage(): void
    {
        Yii::$app->settings->set(File::class, 'thumbnail_mode', 'lazy');
        $component = $this->registerNoteComponent();
        $component->updateAttributes(['model_class' => 'app\models\OldPhoto', 'file_path' => '/web/photos/']);
        $file = $this->upload();
        $file->updateAttributes([
            'class_name' => $component->model_class, 'item_id' => 12, 'field_name' => 'cover',
            'path' => 'gallery/oldphoto/cover.png', 's3_private' => false, 'media_hash' => null,
        ]);
        Yii::$container->setSingleton(FileStorage::class, $this->storage);
        try {
            $this->assertPreview(384, 192);
            self::assertSame($file->path, $this->storage->key);
            self::assertSame('https://storage.example/gallery/oldphoto/cover.png', $file->getUrl());
            $local = new File(['class_name' => $component->model_class, 'storage_type' => 'local', 'path' => 'cover.png']);
            self::assertSame('/web/photos/cover.png', $local->getResolvedPath());
        } finally {
            Yii::$container->clear(FileStorage::class);
        }
    }

    public function testFailedPreviewForVisibleFileIsNotANotFoundResponse(): void
    {
        Yii::$app->settings->set(File::class, 'thumbnail_mode', 'lazy');
        $file = $this->upload();
        $this->storage->unavailable = true;
        Yii::$container->setSingleton(FileStorage::class, $this->storage);
        try {
            $response = $this->runAction('admin/media/thumbnail', ['id' => $file->id]);
            self::assertSame(204, $response->statusCode);
            self::assertSame('private, no-store', $response->headers->get('Cache-Control'));
            self::assertEmpty($response->content);
            self::assertNull(MediaThumbnail::get($file, $this->storage));
            self::assertSame(1, $this->storage->reads);
            MediaThumbnail::forget($file);
            $this->storage->unavailable = false;
            $this->assertPreview(384, 192);
        } finally {
            Yii::$container->clear(FileStorage::class);
        }
    }

    public function testLazyReadsStoredKeyAndReusesCacheUntilSettingsOrContentChange(): void
    {
        Yii::$app->settings->set(File::class, 'thumbnail_mode', 'lazy');
        $file = $this->upload();
        self::assertTrue((bool)$file->s3_private);
        self::assertSame(0, $this->storage->reads);
        Yii::$app->settings->set(File::class, 's3_prefix', 'different');
        Yii::$app->settings->set(File::class, 'storage_type', 'local');
        $this->assertPreview(384, 192);
        self::assertSame($file->path, $this->storage->key);
        $this->assertPreview(384, 192);
        self::assertSame(1, $this->storage->reads);
        Yii::$app->settings->set(File::class, 'thumbnail_size', '240');
        $this->assertPreview(240, 120);
        Yii::$app->settings->set(File::class, 'thumbnail_quality', '72');
        $this->assertPreview(240, 120);
        self::assertSame(3, $this->storage->reads);
        $this->file = (new MediaOperations())->replace($file, $this->image(200, 300), $this->storage, MediaOperations::version($file));
        $this->assertPreview(160, 240);
        self::assertSame(5, $this->storage->reads); // Резервная копия и новый оригинал.
        self::assertTrue($this->storage->delete($file->path, 's3'));
        self::assertSame($file->path, $this->storage->deleted);
    }

    public function testUploadAndReplacementUseTemporaryImageWithoutDownloadingPreviewSource(): void
    {
        Yii::$app->settings->set(File::class, 'thumbnail_mode', 'upload');
        $file = $this->upload();
        $this->assertPreview(384, 192);
        self::assertSame(0, $this->storage->reads);
        self::assertSame(1, $this->storage->writes);
        $this->file = (new MediaOperations())->replace($file, $this->image(60, 90), $this->storage, MediaOperations::version($file));
        $this->assertPreview(60, 90);
        self::assertSame(1, $this->storage->reads); // Только резервная копия.
        self::assertSame(2, $this->storage->writes);
        $response = $this->runAction('admin/media/thumbnail', ['id' => $file->id]);
        self::assertSame('image/webp', $response->headers->get('Content-Type'));
        self::assertSame('private, no-store', $response->headers->get('Cache-Control'));
        self::assertSame('RIFF', substr($response->content, 0, 4));
    }

    public function testViewerCannotReadCachedAttachment(): void
    {
        Yii::$app->settings->set(File::class, 'thumbnail_mode', 'upload');
        $file = $this->upload();
        $file->updateAttributes(['media_restricted' => true]);
        $this->assertPreview(384, 192);
        $this->loginAs($this->createUser('thumbreader', ['viewMedia'])->id);
        self::assertNull((new MediaLibrary())->describe($file)['thumbnail']);
        $this->expectException(NotFoundHttpException::class);
        $this->runAction('admin/media/thumbnail', ['id' => $file->id]);
    }
}

final class FakeThumbnailStorage extends FileStorage
{
    public int $reads = 0;
    public bool $unavailable = false;
    public int $writes = 0;
    public string $key;
    public string $deleted;
    private string $object;
    private string $body;

    protected function getS3Client() { return $this; }
    public function getObjectUrl($bucket, string $key): string { return 'https://storage.example/' . $key; }

    public function putObject(array $params): void
    {
        ++$this->writes;
        $this->object = isset($params['SourceFile']) ? file_get_contents($params['SourceFile']) : stream_get_contents($params['Body']);
    }

    public function getObject(array $params): array
    {
        ++$this->reads;
        if ($this->unavailable) throw new \RuntimeException('Storage unavailable');
        $this->key = $params['Key'];
        $this->body = $this->object;
        return ['Body' => $this];
    }

    public function eof(): bool { return $this->body === ''; }
    public function read(int $length): string
    {
        $chunk = substr($this->body, 0, $length);
        $this->body = substr($this->body, $length);
        return $chunk;
    }
    public function close(): void { $this->body = ''; }
    public function deleteObject(array $params): void { $this->deleted = $params['Key']; }
}
