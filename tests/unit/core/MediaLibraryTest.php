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

    public function testStorageStatsCountOnlyVisibleFilesAndKnownDuplicates(): void
    {
        $this->loginAs($this->createUser('stats', ['manageMedia'])->id);
        $hash = hash('sha256', 'image');
        foreach (['local', 's3', 's3'] as $i => $type) {
            $this->file("copy-$i.png")->updateAttributes(['storage_type' => $type, 'media_hash' => $hash]);
        }
        $pending = $this->file('older.png');
        $pending->updateAttributes(['storage_type' => 'ftp']);
        $this->file('hidden.png', 'Example')->updateAttributes(['media_hash' => $hash]);
        $stats = $this->runAction('admin/media/stats');
        self::assertSame(4, $stats['count']);
        self::assertSame(520, $stats['bytes']);
        self::assertSame(['type' => 's3', 'count' => 2, 'bytes' => 260], $stats['storage'][0]);
        self::assertSame(2, $stats['copies']);
        self::assertSame(260, $stats['savings']);
        self::assertSame(1, $stats['pending']);
        self::assertNull(File::findOne($pending->id)->media_hash);
        $this->file('alias.png')->updateAttributes(['storage_type' => 's3', 'path' => 'uploads/copy-1.png', 'media_hash' => $hash]);
        self::assertSame(260, $this->runAction('admin/media/stats')['savings']);
    }

    public function testViewerCannotGetStorageStats(): void
    {
        $this->loginAs($this->createUser('stats-viewer', ['viewMedia'])->id);
        $this->expectException(ForbiddenHttpException::class);
        $this->runAction('admin/media/stats');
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

    private const PNG = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNk+A8AAQUBAScY42YAAAAASUVORK5CYII=';

    public function testEditorReadsPrivateObjectUsingStoredKey(): void
    {
        $storage = new class extends FileStorage {
            public string $bytes;
            public string $key;
            public bool $closed = false;
            protected function getS3Client() { return $this; }
            public function getObject(array $params): array
            {
                $this->key = $params['Key'];
                return ['Body' => $this];
            }
            public function eof(): bool { return $this->bytes === ''; }
            public function read(int $length): string
            {
                $chunk = substr($this->bytes, 0, $length);
                $this->bytes = substr($this->bytes, $length);
                return $chunk;
            }
            public function close(): void { $this->closed = true; }
        };
        $image = $this->file('photo.png');
        $image->updateAttributes(['storage_type' => 's3', 's3_private' => 1, 'path' => 'old/prefix/photo.png']);
        $storage->bytes = base64_decode(self::PNG);
        $stream = $storage->openImage($image);
        try {
            self::assertSame('old/prefix/photo.png', $storage->key);
            self::assertTrue($storage->closed);
            self::assertSame(base64_decode(self::PNG), stream_get_contents($stream));
        } finally {
            fclose($stream);
        }
    }

    public function testEditorIsOnlyAvailableToManagers(): void
    {
        $this->loginAs($this->createUser('viewer', ['viewMedia'])->id);
        $image = $this->file('photo.png');
        self::assertStringNotContainsString('media-editor.min.js', $this->runAction('admin/media/index'));
        $this->expectException(ForbiddenHttpException::class);
        $this->runAction('admin/media/source', ['id' => $image->id]);
    }

    public function testManagerCannotEditHiddenAttachment(): void
    {
        $this->loginAs($this->createUser('photos', ['manageMedia'])->id);
        $image = $this->file('hidden.png', 'Example');
        self::assertStringContainsString('media-editor.min.js', $this->runAction('admin/media/index'));
        $this->expectException(\yii\web\NotFoundHttpException::class);
        $this->runAction('admin/media/image-copy', [], ['id' => $image->id]);
    }

    public function testCopiesKeepFirstOriginalAndPermissions(): void
    {
        $this->loginAs(self::ADMIN_ID);
        $folder = $this->runAction('admin/media/folder', [], ['name' => 'Фото'])['id'];
        $source = $this->file('source.png', 'Example');
        $source->updateAttributes(['media_folder_id' => $folder, 'alt_attribute' => 'Описание']);
        $storage = $this->createMock(FileStorage::class);
        $storage->method('getStorageType')->willReturn('ftp');
        $storage->expects(self::exactly(2))->method('save')->willReturn('folder/first.png', 'folder/second.png');
        $upload = $this->upload('copy.png', base64_decode(self::PNG));
        $library = new MediaLibrary();
        try {
            $first = $library->upload($upload, null, $storage, $source);
            $second = $library->upload($upload, null, $storage, $first);
            self::assertSame((int)$source->id, (int)$second->media_original_id);
            self::assertSame((int)$folder, (int)$second->media_folder_id);
            self::assertSame('Описание', $second->alt_attribute);
            self::assertTrue((bool)$second->media_restricted);
            self::assertSame('uploads/source.png', File::findOne($source->id)->path);
            self::assertFalse($source->delete());
            self::assertFalse($this->runAction('admin/media/usage', ['id' => $source->id])['canDelete']);
            $this->loginAs($this->createUser('manager', ['manageMedia'])->id);
            self::assertSame(0, $this->browse()['total']);
        } finally {
            unlink($upload->tempName);
        }
    }

    public function testPrivateSourceCannotBeCopiedToPublicStorage(): void
    {
        $source = $this->file('private.png');
        $source->updateAttributes(['storage_type' => 's3', 's3_private' => 1]);
        $storage = $this->createMock(FileStorage::class);
        $storage->method('getStorageType')->willReturn('s3');
        $storage->method('privateS3')->willReturn(false);
        $storage->expects(self::never())->method('save');
        $upload = $this->upload('copy.png', base64_decode(self::PNG));
        try {
            $this->expectException(\yii\web\BadRequestHttpException::class);
            (new MediaLibrary())->upload($upload, null, $storage, $source);
        } finally {
            unlink($upload->tempName);
        }
    }

    public function testEditorRejectsNonImageOutputBeforeWriting(): void
    {
        $image = $this->file('source.png');
        $storage = $this->createMock(FileStorage::class);
        $storage->expects(self::never())->method('save');
        $upload = $this->upload('guide.pdf', "%PDF-1.4\n%%EOF\n");
        try {
            $this->expectException(\yii\web\BadRequestHttpException::class);
            (new MediaLibrary())->upload($upload, null, $storage, $image);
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
