<?php

declare(strict_types=1);

namespace Mitisk\Yii2Admin\tests\unit\core;

use Mitisk\Yii2Admin\components\FileStorage;
use Mitisk\Yii2Admin\components\MediaLibrary;
use Mitisk\Yii2Admin\models\File;
use Mitisk\Yii2Admin\tests\TestCase;
use Yii;
use yii\web\ForbiddenHttpException;
use yii\web\UploadedFile;

final class MediaLibraryTest extends TestCase
{
    private function file(string $name, ?string $owner = null): File
    {
        $file = new File([
            'filename' => $name, 'file_size' => 130, 'mime_type' => 'image/png',
            'path' => 'uploads/' . $name, 'uploaded_at' => '2026-02-03 23:59:59', 'class_name' => $owner,
        ]);
        self::assertTrue($file->save());
        return $file;
    }

    private function browse(array $query = []): array
    {
        return $this->runAction('admin/media/browse', $query);
    }

    public function testBrowseAndFilterExistingFiles(): void
    {
        $this->loginAs(self::ADMIN_ID);
        $file = $this->file('Логотип.png', 'Example');
        $this->file('other.png');
        $query = ['q' => 'Логотип', 'type' => 'image', 'from' => '2026-02-03', 'to' => '2026-02-03'];
        $data = $this->browse($query);
        self::assertSame(1, $data['total']);
        self::assertSame((string)$file->id, $data['items'][0]['id']);
        self::assertStringEndsWith('/uploads/Логотип.png', $data['items'][0]['url']);
        self::assertSame(0, $this->browse(['type' => 'video'] + $query)['total']);
        self::assertSame(0, $this->browse(['to' => '2026-02-02', 'q' => 'Логотип'])['total']);
        self::assertSame(0, $this->browse(['q' => '%_'])['total']);
        self::assertStringContainsString('media-library.min.js', $this->runAction('admin/media/index'));
    }

    public function testFolderDoesNotChangeStoragePathOrOwner(): void
    {
        $this->loginAs(self::ADMIN_ID);
        $file = $this->file('banner.png', 'Example');
        $folder = $this->runAction('admin/media/folder', [], ['name' => 'Баннеры'])['id'];
        $this->runAction('admin/media/move', [], ['id' => $file->id, 'folder' => $folder]);
        self::assertSame(1, $this->browse(['folder' => $folder])['total']);
        self::assertSame(0, $this->browse(['folder' => 0])['total']);
        $this->runAction('admin/media/folder', [], ['id' => $folder, 'name' => 'Обложки']);
        self::assertSame('Обложки', $this->browse()['folders'][0]['name']);
        $this->runAction('admin/media/remove-folder', [], ['id' => $folder]);
        self::assertSame(1, $this->browse(['folder' => 0])['total']);
        $file->refresh();
        self::assertSame('uploads/banner.png', $file->path);
        self::assertSame('Example', $file->class_name);
    }

    public function testViewerCannotBrowseAttachmentsOrChangeFolders(): void
    {
        $this->loginAs($this->createUser('reader', ['viewMedia'])->id);
        $this->file('hidden.png', 'Example');
        $this->file('available.png');
        self::assertSame(['available.png'], array_column($this->browse()['items'], 'name'));
        $this->expectException(ForbiddenHttpException::class);
        $this->runAction('admin/media/folder', [], ['name' => 'Test']);
    }

    public function testAccessDeniedByDefault(): void
    {
        $this->loginAs($this->createUser('outsider')->id);
        $this->expectException(ForbiddenHttpException::class);
        $this->browse();
    }

    public function testManagerCannotMoveAttachmentsById(): void
    {
        $this->loginAs($this->createUser('librarian', ['manageMedia'])->id);
        $folder = $this->runAction('admin/media/folder', [], ['name' => 'Общие'])['id'];
        $file = $this->file('private.png', 'Example');
        $this->expectException(\yii\web\NotFoundHttpException::class);
        $this->runAction('admin/media/move', [], ['id' => $file->id, 'folder' => $folder]);
    }

    public function testBrowsingIsPaginatedAndHasStableOrder(): void
    {
        $this->loginAs(self::ADMIN_ID);
        for ($i = 1; $i <= 25; $i++) {
            $this->file("page-$i.png");
        }
        $first = $this->browse();
        self::assertCount(24, $first['items']);
        self::assertSame('page-25.png', $first['items'][0]['name']);
        self::assertSame(25, $first['unfiled']);
        self::assertSame(['page-1.png'], array_column($this->browse(['page' => 2])['items'], 'name'));
    }

    public function testMutationRequiresPost(): void
    {
        $this->loginAs(self::ADMIN_ID);
        $this->expectException(\yii\web\MethodNotAllowedHttpException::class);
        $this->runAction('admin/media/remove-folder', ['id' => 1]);
    }

    public function testUploadFailureLeavesNoRecord(): void
    {
        $this->loginAs(self::ADMIN_ID);
        $storage = $this->createMock(FileStorage::class);
        $storage->method('getStorageType')->willReturn('ftp');
        $storage->expects(self::once())->method('save')->willReturn(false);
        $upload = $this->upload('guide.pdf', "%PDF-1.4\n%%EOF\n");
        try {
            $this->expectException(\yii\web\ServerErrorHttpException::class);
            (new MediaLibrary())->upload($upload, null, $storage);
        } finally {
            unlink($upload->tempName);
            self::assertFalse(File::find()->where(['filename' => 'guide.pdf'])->exists());
        }
    }

    public function testUploadUsesConfiguredStorageAndIgnoresClientMime(): void
    {
        $this->loginAs(self::ADMIN_ID);
        $storage = $this->createMock(FileStorage::class);
        $storage->method('getStorageType')->willReturn('s3');
        $storage->expects(self::once())->method('save')->with(self::anything(), self::matchesRegularExpression('~^media/[a-zA-Z0-9_-]+\.png$~'))->willReturn('prefix/media/sample.png');
        $upload = $this->upload('photo.png', base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNk+A8AAQUBAScY42YAAAAASUVORK5CYII='));
        try {
            $file = (new MediaLibrary())->upload($upload, null, $storage);
            self::assertSame('image/png', $file->mime_type);
            self::assertSame('s3', $file->storage_type);
            self::assertSame('prefix/media/sample.png', $file->path);
            self::assertSame('photo.png', $file->filename);
            self::assertNull($file->class_name);
        } finally {
            unlink($upload->tempName);
        }
    }

    public function testInvalidUploadNeverReachesStorage(): void
    {
        $this->loginAs(self::ADMIN_ID);
        $storage = $this->createMock(FileStorage::class);
        $storage->expects(self::never())->method('save');
        $upload = $this->upload('photo.jpg', 'not an image');
        try {
            $this->expectException(\yii\web\BadRequestHttpException::class);
            (new MediaLibrary())->upload($upload, null, $storage);
        } finally {
            unlink($upload->tempName);
        }
    }

    private function upload(string $name, string $bytes): UploadedFile
    {
        $path = tempnam(sys_get_temp_dir(), 'media');
        file_put_contents($path, $bytes);
        return new UploadedFile(['name' => $name, 'tempName' => $path, 'size' => strlen($bytes), 'type' => 'text/plain', 'error' => 0]);
    }
}
