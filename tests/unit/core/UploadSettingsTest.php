<?php

declare(strict_types=1);

namespace Mitisk\Yii2Admin\tests\unit\core;

use Mitisk\Yii2Admin\components\FileStorage;
use Mitisk\Yii2Admin\components\MediaLibrary;
use Mitisk\Yii2Admin\components\UploadPolicy;
use Mitisk\Yii2Admin\core\components\RecordWriter;
use Mitisk\Yii2Admin\core\models\AdminModel;
use Mitisk\Yii2Admin\tests\_app\models\Note;
use Mitisk\Yii2Admin\models\File;
use Mitisk\Yii2Admin\models\Settings;
use Mitisk\Yii2Admin\tests\TestCase;
use Yii;
use yii\web\BadRequestHttpException;
use yii\web\UploadedFile;

final class UploadSettingsTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->loginAs(self::ADMIN_ID);
    }

    private function save(array $values): mixed
    {
        $post = [];
        foreach ($values as $attribute => $value) {
            $row = Settings::findOne(['model_name' => File::class, 'attribute' => $attribute]);
            self::assertNotNull($row);
            $post[$row->id] = $value;
        }
        return $this->runAction('admin/settings/index', [], ['Settings' => $post]);
    }

    public function testSettingsApplyToMediaAndRejectOversizedBatch(): void
    {
        $this->save(['upload_extensions' => ['png', 'pdf'], 'upload_max_mb' => '1', 'upload_max_count' => '2']);
        self::assertSame(['png', 'pdf'], UploadPolicy::extensions());
        self::assertSame(1048576, MediaLibrary::sizeLimit());
        $html = $this->runAction('admin/media/index');
        self::assertStringContainsString('accept=".png,.pdf"', $html);
        self::assertStringContainsString('data-max-count="2"', $html);
        $this->expectException(BadRequestHttpException::class);
        $this->expectExceptionMessage('2');
        $this->runAction('admin/media/upload', [], ['batchSize' => 3]);
    }

    public function testTrashRetentionCanBeDisabled(): void
    {
        $this->save(['trash_days' => '0']);
        Settings::clearCache();
        self::assertSame(0, Yii::$app->settings->get(File::class, 'trash_days'));
    }

    public function testThumbnailSettings(): void
    {
        self::assertSame('off', Yii::$app->settings->get(File::class, 'thumbnail_mode'));
        $this->save(['thumbnail_mode' => 'upload', 'thumbnail_size' => '512', 'thumbnail_quality' => '73']);
        Settings::clearCache();
        self::assertSame('upload', Yii::$app->settings->get(File::class, 'thumbnail_mode'));
        self::assertSame(512, Yii::$app->settings->get(File::class, 'thumbnail_size'));
        self::assertSame(73, Yii::$app->settings->get(File::class, 'thumbnail_quality'));
    }

    public function testInvalidRulesRejectWholeSave(): void
    {
        foreach (['upload_extensions' => ['php'], 'upload_max_mb' => '0', 'upload_max_count' => '-1', 's3_access' => 'other',
            'thumbnail_mode' => 'other', 'thumbnail_size' => '1025', 'thumbnail_quality' => '2', 'trash_days' => '-1'] as $name => $value) {
            $html = $this->save(['upload_max_mb' => '2', $name => $value]);
            Settings::clearCache();
            self::assertSame(25, (int)Yii::$app->settings->get(File::class, 'upload_max_mb'));
            self::assertStringContainsString('Ошибка сохранения настроек', $html);
        }
    }

    public function testServerRejectsDisabledFormatAndLargeFile(): void
    {
        Yii::$app->settings->set(File::class, 'upload_extensions', 'jpg');
        Yii::$app->settings->set(File::class, 'upload_max_mb', '1');
        $upload = new UploadedFile(['name' => 'photo.jpg', 'size' => 1048577, 'error' => 0]);
        try {
            UploadPolicy::validate($upload);
            self::fail('Слишком большой файл принят.');
        } catch (BadRequestHttpException $e) {
            self::assertStringContainsString('размер', $e->getMessage());
        }
        $upload->name = 'doc.pdf';
        $upload->size = 20;
        $this->expectException(BadRequestHttpException::class);
        $this->expectExceptionMessage('расширение');
        UploadPolicy::validate($upload);
    }

    public function testFileFieldHonorsTheSameRulesBeforeReplacingFiles(): void
    {
        $this->registerNoteComponent(null, [['name' => 'photos', 'type' => 'file', 'multiple' => true]]);
        $note = $this->createNote(['title' => 'Исходный заголовок']);
        Yii::$app->settings->set(File::class, 'upload_extensions', 'jpg,png');
        Yii::$app->settings->set(File::class, 'upload_max_count', 3);
        $form = $this->runAction('admin/core/update', ['model_class' => Note::class, 'id' => $note->id]);
        self::assertStringContainsString('data-fileuploader-extensions="jpg,png"', $form);
        self::assertStringContainsString('data-fileuploader-limit="3"', $form);
        $original = $_FILES;
        try {
            $_FILES = ['Note' => [
                'name' => ['photos' => 'new.txt'], 'tmp_name' => ['photos' => 'unused'],
                'type' => ['photos' => 'image/png'], 'size' => ['photos' => 3], 'error' => ['photos' => UPLOAD_ERR_OK],
            ]];
            UploadedFile::reset();
            self::assertFalse(RecordWriter::save(new AdminModel($note), ['Note' => ['title' => 'Изменено']]));
            self::assertStringContainsString('расширение', $note->getFirstError('photos'));
            self::assertSame('Исходный заголовок', Note::findOne($note->id)->title);
        } finally {
            $_FILES = $original;
            UploadedFile::reset();
        }
    }

    public function testPrivateS3NeverSendsPublicAclAndKeepsSignedUrlAfterSwitch(): void
    {
        Yii::$app->settings->set(File::class, 'storage_type', 's3');
        Yii::$app->settings->set(File::class, 's3_access', 'private');
        Yii::$app->settings->set(File::class, 's3_bucket', 'test-bucket');
        $storage = new class extends FileStorage {
            public array $params = [];
            public function putObject($params) { $this->params = $params; }
            public function getCommand($name, $params) { return $params; }
            public function createPresignedRequest($command, $expires) { return $this; }
            public function getUri() { return 'https://storage.example.test/signed'; }
            public function getObjectUrl($bucket, $key) { return 'https://storage.example.test/public'; }
            protected function getS3Client() { return $this; }
        };
        Yii::$container->setSingleton(FileStorage::class, $storage);
        $path = tempnam(sys_get_temp_dir(), 'upload');
        try {
            file_put_contents($path, "%PDF-1.4\n%%EOF\n");
            $upload = new UploadedFile(['name' => 'info.pdf', 'tempName' => $path, 'size' => filesize($path), 'error' => 0]);
            $this->runAction('admin/media/browse');
            $item = (new MediaLibrary())->upload($upload, null, $storage);
            self::assertArrayNotHasKey('ACL', $storage->params);
            self::assertSame('test-bucket', $storage->params['Bucket']);
            Yii::$app->settings->set(File::class, 's3_access', 'public');
            self::assertSame('https://storage.example.test/signed', File::findOne($item->id)->getUrl());
            $storage->save($path, 'public.pdf');
            self::assertSame('public-read', $storage->params['ACL']);
            self::assertSame('https://storage.example.test/public', $storage->getUrl('public.pdf', 's3'));
            Yii::$app->adminUser->setIdentity(null);
            self::assertNull($item->getUrl());
        } finally {
            Yii::$container->clear(FileStorage::class);
            unlink($path);
        }
    }

    public function testCheckOnlyUsesSavedSettingsAndCleansUp(): void
    {
        $dir = sys_get_temp_dir() . '/test-storage-' . bin2hex(random_bytes(5));
        mkdir($dir);
        try {
            Yii::$app->settings->set(File::class, 'local_upload_dir', $dir);
            $result = $this->runAction('admin/settings/check-storage', [], ['storage_type' => 's3']);
            self::assertTrue($result['ok']);
            self::assertSame([], array_diff(scandir($dir), ['.', '..']));
        } finally {
            rmdir($dir);
        }
    }

    public function testManagerCannotCheckStorage(): void
    {
        $this->loginAs($this->createUser('mediaonly', ['manageMedia'])->id);
        $this->expectException(\yii\web\ForbiddenHttpException::class);
        $this->runAction('admin/settings/check-storage', [], []);
    }

    public function testCheckRejectsGet(): void
    {
        $this->expectException(\yii\web\MethodNotAllowedHttpException::class);
        $this->runAction('admin/settings/check-storage');
    }
}
