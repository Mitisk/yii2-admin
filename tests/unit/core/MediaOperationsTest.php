<?php

declare(strict_types=1);

namespace Mitisk\Yii2Admin\tests\unit\core;

use Mitisk\Yii2Admin\components\FileStorage;
use Mitisk\Yii2Admin\components\MediaOperations;
use Mitisk\Yii2Admin\components\MediaTrash;
use Mitisk\Yii2Admin\components\MediaUsage;
use Mitisk\Yii2Admin\models\AdminNote;
use Mitisk\Yii2Admin\models\File;
use Mitisk\Yii2Admin\tests\TestCase;
use Yii;
use yii\web\UploadedFile;

final class MediaOperationsTest extends TestCase
{
    private string $dir;

    protected function setUp(): void
    {
        parent::setUp();
        $this->loginAs(self::ADMIN_ID);
        Yii::$app->set('user', Yii::$app->adminUser);
        $this->dir = sys_get_temp_dir() . '/media-check-' . bin2hex(random_bytes(6));
        mkdir($this->dir);
        Yii::$app->settings->set(File::class, 'local_upload_dir', $this->dir);
    }

    protected function tearDown(): void
    {
        foreach (glob($this->dir . '/*') as $path) unlink($path);
        rmdir($this->dir);
        parent::tearDown();
    }

    private function asset(string $name, string $body = 'original content'): File
    {
        file_put_contents($this->dir . '/' . $name, $body);
        $file = new File(['filename' => $name, 'file_size' => strlen($body), 'path' => 'uploads/' . $name,
            'mime_type' => 'text/plain', 'storage_type' => 'local']);
        self::assertTrue($file->save());
        return $file;
    }

    private function browse(string $review): array
    {
        return $this->runAction('admin/media/browse', compact('review'))['items'];
    }

    private function batch(string $operation, array $ids, ?int $folder = null): array
    {
        return $this->runAction('admin/media/batch', [], compact('operation', 'ids', 'folder'));
    }

    public function testScanComparesContentsAndGroupsAcrossFolders(): void
    {
        $a = $this->asset('one.txt', '123456');
        $b = $this->asset('two.txt', '123456');
        $c = $this->asset('three.txt', 'abcdef');
        $folder = $this->runAction('admin/media/folder', [], ['name' => 'Тест'])['id'];
        $this->batch('move', [$b->id, $c->id], $folder);
        self::assertSame((int)$folder, (int)File::findOne($b->id)->media_folder_id);
        $scan = $this->runAction('admin/media/scan', [], []);
        self::assertSame(3, $scan['checked']);
        self::assertSame(0, $scan['skipped']);
        self::assertFalse($scan['more']);
        $items = $this->browse('duplicates');
        self::assertSame(['one.txt', 'two.txt'], array_column($items, 'name'));
        self::assertSame(['id' => (string)$a->id, 'count' => 2], $items[1]['group']);
        self::assertSame(0, $this->runAction('admin/media/scan', [], [])['checked']);
        $this->batch('move', [$b->id, $c->id], 0);
        self::assertNull(File::findOne($b->id)->media_folder_id);
    }

    public function testScanSkipsMissingFileAndProgressesAcrossBatches(): void
    {
        $missing = $this->asset('missing.txt');
        unlink($this->dir . '/missing.txt');
        for ($i = 1; $i <= 9; ++$i) $this->asset("duplicate-$i.txt");
        $first = $this->runAction('admin/media/scan', [], []);
        self::assertTrue($first['more']);
        self::assertSame(1, $first['skipped']);
        $last = $this->runAction('admin/media/scan', [], ['cursor' => $first['cursor']]);
        self::assertFalse($last['more']);
        self::assertSame(9, $first['checked'] + $last['checked']);
        self::assertNull(File::findOne($missing->id)->media_hash);
        self::assertCount(9, $this->browse('duplicates'));
    }

    public function testUnusedFilterAndBatchProtectUsedFiles(): void
    {
        $free = $this->asset('free.txt');
        $owner = $this->asset('owned.txt');
        $owner->updateAttributes(['class_name' => 'SomeRecord', 'field_name' => 'files', 'item_id' => 8]);
        $linked = $this->asset('linked.txt');
        MediaUsage::replace($this->createNote(), 'files', [$linked->id]);
        $html = $this->asset('from-note.txt');
        $note = new AdminNote(['user_id' => self::ADMIN_ID, 'text' => '<a href="/uploads/from-note.txt">Текст</a>']);
        self::assertTrue($note->save());
        $original = $this->asset('original.txt');
        $copy = $this->asset('copy.txt');
        $copy->updateAttributes(['media_original_id' => $original->id]);
        self::assertEqualsCanonicalizing(['free.txt', 'copy.txt'], array_column($this->browse('unused'), 'name'));
        $result = $this->batch('delete', [$owner->id, $free->id, $linked->id, $html->id, $original->id, $copy->id]);
        self::assertSame([(string)$free->id, (string)$copy->id], $result['done']);
        self::assertCount(4, $result['skipped']);
        self::assertSame(4, (int)File::find()->where(['media_trashed_at' => null])->count());
        self::assertNotNull(File::findOne($free->id)->media_trashed_at);
        self::assertFileExists($this->dir . '/free.txt');
    }

    public function testTrashRestoresIdPathAndFolderAndExcludesPickers(): void
    {
        $file = $this->asset('trash.txt');
        $folder = $this->runAction('admin/media/folder', [], ['name' => 'Статьи'])['id'];
        $this->batch('move', [$file->id], $folder);
        $this->runAction('admin/media/delete', [], ['id' => $file->id]);
        $data = $this->runAction('admin/media/browse');
        self::assertSame(0, $data['all']);
        self::assertSame(1, $data['trash']);
        self::assertSame(0, $this->runAction('admin/media/browse', ['picker' => 'field'])['total']);
        self::assertSame(strlen('original content'), $this->runAction('admin/media/stats')['trashBytes']);
        $trash = $this->runAction('admin/media/browse', ['folder' => 'trash']);
        self::assertSame([(string)$file->id], array_column($trash['items'], 'id'));
        self::assertNotNull($trash['items'][0]['trashedAt']);
        self::assertFileExists($this->dir . '/trash.txt');
        $this->batch('restore', [$file->id]);
        $file->refresh();
        self::assertSame((int)$folder, (int)$file->media_folder_id);
        self::assertSame('uploads/trash.txt', $file->path);
        self::assertNull($file->media_trashed_at);
        self::assertSame(1, $this->runAction('admin/media/browse', ['folder' => $folder])['total']);
    }

    public function testTrashCannotBeLinkedOrReadByViewer(): void
    {
        $file = $this->asset('unavailable.txt');
        $this->batch('delete', [$file->id]);
        try {
            MediaUsage::selection($this->createNote(), 'files', [$file->id], true, []);
            self::fail('Ссылка на файл в корзине принята.');
        } catch (\yii\web\BadRequestHttpException $e) {
            self::assertStringContainsString('недоступен', $e->getMessage());
        }
        $this->loginAs($this->createUser('trashreader', ['viewMedia'])->id);
        self::assertNull($this->runAction('admin/media/browse')['trash']);
        $this->expectException(\yii\web\ForbiddenHttpException::class);
        $this->runAction('admin/media/browse', ['folder' => 'trash']);
    }

    public function testPurgeCannotRemoveActiveFilesEvenInMixedBatch(): void
    {
        $active = $this->asset('active.txt');
        $trash = $this->asset('trash.txt');
        $this->batch('delete', [$trash->id]);
        try {
            $this->expectException(\yii\web\NotFoundHttpException::class);
            $this->batch('purge', [$trash->id, $active->id]);
        } finally {
            self::assertNotNull(File::findOne($trash->id));
            self::assertNotNull(File::findOne($active->id));
        }
    }

    public function testCleanupChecksRetentionNewLinksAndTransaction(): void
    {
        $old = $this->asset('old.txt');
        $new = $this->asset('new.txt');
        $linked = $this->asset('late.txt');
        $this->batch('delete', [$old->id, $new->id, $linked->id]);
        File::updateAll(['media_trashed_at' => time() - 31 * 86400], ['id' => [$old->id, $linked->id]]);
        MediaUsage::replace($this->createNote(), 'files', [$linked->id]);
        self::assertSame(30, MediaTrash::days());
        self::assertSame(['done' => 1, 'skipped' => 1, 'failed' => 0], MediaTrash::expire(true));
        self::assertNotNull(File::findOne($old->id));
        Yii::$app->settings->set(File::class, 'trash_days', '0');
        self::assertSame(0, MediaTrash::expire()['done']);
        Yii::$app->settings->set(File::class, 'trash_days', '30');
        self::assertSame(['done' => 1, 'skipped' => 1, 'failed' => 0], MediaTrash::expire());
        self::assertNull(File::findOne($old->id));
        self::assertNotNull(File::findOne($new->id));
        self::assertNotNull(File::findOne($linked->id));
        self::assertFileExists($this->dir . '/old.txt');
        self::assertTrue((new \yii\db\Query())->from('{{%admin_media_purge}}')->where(['file_id' => $old->id])->exists());
        self::assertSame([(string)$linked->id], $this->batch('purge', [$linked->id])['skipped']);
    }

    public function testPrivateS3TrashUsesStoredKeyAndSkipsChangedBucket(): void
    {
        Yii::$app->settings->set(File::class, 's3_bucket', 'initial');
        $file = $this->asset('cloud.txt');
        $file->updateAttributes(['storage_type' => 's3', 's3_private' => 1, 'path' => 'prefix/object.txt']);
        $this->batch('delete', [$file->id]);
        Yii::$app->settings->set(File::class, 's3_bucket', 'other');
        self::assertSame([(string)$file->id], $this->batch('purge', [$file->id])['skipped']);
        Yii::$app->settings->set(File::class, 's3_bucket', 'initial');
        $this->batch('restore', [$file->id]);
        $file->refresh();
        self::assertTrue((bool)$file->s3_private);
        self::assertSame('prefix/object.txt', $file->path);
        $this->batch('delete', [$file->id]);
        $this->batch('purge', [$file->id]);
        $row = (new \yii\db\Query())->from('{{%admin_media_purge}}')->where(['file_id' => $file->id])->one();
        self::assertSame('s3', $row['storage_type']);
        self::assertSame('prefix/object.txt', $row['path']);
    }

    public function testPurgeDoesNotQueueSharedLocalObject(): void
    {
        $file = $this->asset('photo.txt');
        $this->asset('alias.txt')->updateAttributes(['path' => '/web/uploads/photo.txt']);
        $this->batch('delete', [$file->id]);
        $this->batch('purge', [$file->id]);
        self::assertFalse((new \yii\db\Query())->from('{{%admin_media_purge}}')->where(['file_id' => $file->id])->exists());
    }

    public function testBatchRejectsInvisibleIdsBeforeMovingAnything(): void
    {
        $public = $this->asset('public.txt');
        $restricted = $this->asset('restricted.txt');
        $restricted->updateAttributes(['media_restricted' => 1]);
        $this->loginAs($this->createUser('manager', ['manageMedia'])->id);
        $folder = $this->runAction('admin/media/folder', [], ['name' => 'Тест'])['id'];
        try {
            $this->expectException(\yii\web\NotFoundHttpException::class);
            $this->batch('move', [$public->id, $restricted->id], $folder);
        } finally {
            self::assertNull(File::findOne($public->id)->media_folder_id);
        }
    }

    public function testViewerCannotRunBatch(): void
    {
        $this->loginAs($this->createUser('reader', ['viewMedia'])->id);
        $this->expectException(\yii\web\ForbiddenHttpException::class);
        $this->batch('delete', [$this->asset('file.txt')->id]);
    }

    private function upload(string $content = 'new text content here'): UploadedFile
    {
        $path = $this->dir . '/new.txt';
        file_put_contents($path, $content);
        return new UploadedFile(['name' => 'other.txt', 'tempName' => $path, 'size' => strlen($content), 'error' => 0]);
    }

    public function testReplacementKeepsLinksAndUpdatesDuplicateIndex(): void
    {
        $file = $this->asset('keep.txt');
        $this->asset('match.txt');
        $this->runAction('admin/media/scan', [], []);
        $file->refresh();
        $owner = $this->createNote();
        MediaUsage::replace($owner, 'files', [$file->id]);
        $oldUrl = $file->getUrl();
        $upload = $this->upload();
        (new MediaOperations())->replace($file, $upload, new FileStorage(), MediaOperations::version($file));
        $file->refresh();
        self::assertSame($oldUrl, $file->getUrl());
        self::assertSame('keep.txt', $file->filename);
        self::assertSame('new text content here', file_get_contents($this->dir . '/keep.txt'));
        self::assertSame([(string)$file->id], MediaUsage::ids($owner, 'files'));
        self::assertSame([], $this->browse('duplicates'));
    }

    public function testStaleSelectionCannotReplaceUpdatedFile(): void
    {
        $file = $this->asset('keep.txt');
        $file->refresh();
        $version = MediaOperations::version($file);
        $file->updateAttributes(['media_hash' => hash('sha256', 'original content')]);
        $this->expectException(\yii\web\ConflictHttpException::class);
        (new MediaOperations())->replace($file, $this->upload(), new FileStorage(), $version);
    }

    public function testCannotOverwriteOriginalWithCopiesOrChangeFormat(): void
    {
        $file = $this->asset('original.txt');
        $this->asset('copy.txt')->updateAttributes(['media_original_id' => $file->id]);
        self::assertFalse(MediaOperations::canReplace($file));
        $pdf = $this->asset('manual.pdf', "%PDF-1.4\n%%EOF\n");
        $pdf->updateAttributes(['mime_type' => 'application/pdf']);
        $this->expectException(\yii\web\BadRequestHttpException::class);
        (new MediaOperations())->replace($pdf, $this->upload(), new FileStorage(), MediaOperations::version($pdf));
    }

    public function testS3ReplacementPreservesPrivateKeyAndAccess(): void
    {
        $file = $this->asset('private.txt');
        $file->updateAttributes(['storage_type' => 's3', 'path' => 'old/key.txt', 's3_private' => 1]);
        $storage = new class extends FileStorage {
            public array $params = [];
            protected function getS3Client() { return $this; }
            public function putObject(array $params): void { $this->params = $params; }
        };
        $stream = fopen($this->upload()->tempName, 'rb');
        try {
            $storage->overwrite($file, $stream);
            self::assertSame('old/key.txt', $storage->params['Key']);
            self::assertArrayNotHasKey('ACL', $storage->params);
            self::assertSame('new text content here', stream_get_contents($storage->params['Body']));
        } finally {
            fclose($stream);
        }
    }

    public function testFailedWriteRollsBackMetadata(): void
    {
        $file = $this->asset('old.txt');
        $file->refresh();
        $storage = new class extends FileStorage {
            public function overwrite(File $file, $stream): void { throw new \RuntimeException(); }
        };
        try {
            $this->expectException(\yii\web\ServerErrorHttpException::class);
            (new MediaOperations())->replace($file, $this->upload(), $storage, MediaOperations::version($file));
        } finally {
            self::assertSame(strlen('original content'), (int)File::findOne($file->id)->file_size);
            self::assertSame('original content', file_get_contents($this->dir . '/old.txt'));
        }
    }
}
