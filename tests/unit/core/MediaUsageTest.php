<?php

declare(strict_types=1);

namespace Mitisk\Yii2Admin\tests\unit\core;

use Mitisk\Yii2Admin\components\MediaUsage;
use Mitisk\Yii2Admin\core\components\RecordWriter;
use Mitisk\Yii2Admin\core\models\AdminModel;
use Mitisk\Yii2Admin\fields\FieldsHelper;
use Mitisk\Yii2Admin\models\AdminModelInfo;
use Mitisk\Yii2Admin\models\AdminNote;
use Mitisk\Yii2Admin\models\EmailTemplate;
use Mitisk\Yii2Admin\models\File;
use Mitisk\Yii2Admin\models\Page;
use Mitisk\Yii2Admin\tests\_app\models\Note;
use Mitisk\Yii2Admin\tests\TestCase;
use Yii;
use yii\web\ConflictHttpException;

final class MediaUsageTest extends TestCase
{
    private const PHOTOS = ['name' => 'photos', 'type' => 'file', 'label' => 'Фото', 'multiple' => true];

    protected function setUp(): void
    {
        parent::setUp();
        $this->loginAs(self::ADMIN_ID);
        $this->registerNoteComponent(null, [self::PHOTOS]);
        Yii::$app->set('user', Yii::$app->adminUser);
    }

    private function asset(string $name, ?Note $owner = null): File
    {
        $file = new File([
            'class_name' => $owner ? Note::class : null, 'item_id' => $owner?->id,
            'field_name' => $owner ? 'photos' : null,
            'filename' => $name, 'mime_type' => 'image/png', 'path' => 'uploads/' . $name,
            'file_size' => 100, 'storage_type' => 'local',
        ]);
        self::assertTrue($file->save());
        return $file;
    }

    private function save(Note $note, array $ids, string $field = 'photos'): bool
    {
        $post = ['Note' => ['title' => 'Изменено'], 'MediaSelection' => [$field => ['', ...$ids]]];
        Yii::$app->request->setBodyParams($post);
        return RecordWriter::save(new AdminModel($note), $post);
    }

    public function testReuseOrderAndDetachWithoutDeletingStorage(): void
    {
        $a = $this->createNote();
        $b = $this->createNote();
        $one = $this->asset('one.png');
        $two = $this->asset('two.png');
        self::assertTrue($this->save($a, [$two->id, $one->id, $one->id]));
        self::assertTrue($this->save($b, [$one->id]));
        self::assertSame(['two.png', 'one.png'], array_column(FieldsHelper::getFiles($a, 'photos'), 'filename'));
        self::assertSame(2, (int)File::find()->count());
        self::assertCount(2, $this->runAction('admin/media/usage', ['id' => $one->id])['items']);
        self::assertFalse($one->delete());
        self::assertTrue($this->save($a, []));
        self::assertSame([], FieldsHelper::getFiles($a, 'photos'));
        self::assertTrue(RecordWriter::delete(new AdminModel($b)));
        self::assertNotNull(File::findOne($one->id));
        self::assertFalse(MediaUsage::inUse($one));
    }

    public function testFormWithOnlyMediaSelection(): void
    {
        $note = $this->createNote();
        $file = $this->asset('selected.png');
        $post = ['MediaSelection' => ['photos' => ['', (string)$file->id]]];
        Yii::$app->request->setBodyParams($post);
        self::assertTrue(RecordWriter::save(new AdminModel($note), $post));
        self::assertSame([(string)$file->id], MediaUsage::ids($note, 'photos'));
    }

    public function testGridKeepsIndependentOrderAndFiltersByLinks(): void
    {
        $component = $this->registerNoteComponent(null, [self::PHOTOS, ['name' => 'author_id', 'type' => 'file']]);
        $component->list = ['photos' => ['on' => '1']];
        $component->save(false);
        $a = $this->createNote();
        $b = $this->createNote();
        $one = $this->asset('one.png');
        $two = $this->asset('two.png');
        self::assertTrue($this->save($a, [$two->id, $one->id]));
        self::assertTrue($this->save($b, [$one->id, $two->id]));
        self::assertTrue($this->save($b, [$one->id], 'author_id'));
        $this->asset('local.png', $a);
        $wrapper = new AdminModel(new Note());
        $render = $wrapper->getGridColumns([$a, $b])[0]['value'];
        self::assertMatchesRegularExpression('/local\.png.*two\.png.*one\.png/s', $render($a));
        self::assertMatchesRegularExpression('/one\.png.*two\.png/s', $render($b));
        self::assertStringNotContainsString('local.png', $render($b));
        foreach (['1' => $b->id, '0' => $a->id] as $filter => $expected) {
            $query = $wrapper->search(null, new Note(['author_id' => (string)$filter]))->query;
            self::assertSame([$expected], $query->select('id')->column());
        }
    }

    public function testFailureInLaterFieldRollsBackLinks(): void
    {
        $this->registerNoteComponent(null, [self::PHOTOS, ['name' => 'cover', 'type' => 'file']]);
        $note = $this->createNote();
        $file = $this->asset('cover.png');
        self::assertTrue($this->save($note, [$file->id]));
        $post = ['Note' => ['title' => 'Не сохранять'], 'MediaSelection' => ['photos' => [''], 'cover' => ['invalid']]];
        Yii::$app->request->setBodyParams($post);
        self::assertFalse(RecordWriter::save(new AdminModel($note), $post));
        self::assertSame('Изменено', Note::findOne($note->id)->title);
        self::assertSame(['cover.png'], array_column(MediaUsage::forField($note, 'photos'), 'filename'));
    }

    public function testOriginalRecordDeletionKeepsSharedUploadRestricted(): void
    {
        $owner = $this->createNote();
        $target = $this->createNote();
        $file = $this->asset('owner.png', $owner);
        self::assertTrue($this->save($target, [$file->id]));
        self::assertTrue(RecordWriter::delete(new AdminModel($owner)));
        self::assertSame('owner.png', FieldsHelper::getFiles($target, 'photos')[0]->filename);
        $this->loginAs($this->createUser('reader', ['viewMedia'])->id);
        self::assertSame(0, $this->runAction('admin/media/browse')['total']);
    }

    public function testSingleColumnAndForbiddenSelections(): void
    {
        $this->registerNoteComponent(null, [['name' => 'author_id', 'type' => 'file']]);
        $note = $this->createNote();
        $file = $this->asset('first.png');
        self::assertTrue($this->save($note, [$file->id], 'author_id'));
        self::assertSame((int)$file->id, (int)Note::findOne($note->id)->author_id);
        self::assertFalse($this->save($note, [$file->id, $this->asset('other.png')->id], 'author_id'));
        self::assertFalse($this->save($note, [99999999], 'author_id'));
        self::assertTrue($this->save($note, [], 'author_id'));
        self::assertNull(Note::findOne($note->id)->author_id);
        $this->loginAs($this->createUser('writer', [Note::class . '\update'])->id);
        self::assertFalse($this->save($note, [$file->id], 'author_id'));
        $post = ['Note' => ['title' => 'Заголовок', 'author_id' => $file->id]];
        Yii::$app->request->setBodyParams($post);
        self::assertTrue(RecordWriter::save(new AdminModel($note), $post));
        self::assertNull(Note::findOne($note->id)->author_id);
    }

    public function testEncodedImageInComponentAndSimilarFilename(): void
    {
        $this->registerNoteComponent(null, [['name' => 'title', 'type' => 'visual']]);
        $file = $this->asset('my photo.png');
        $note = $this->createNote(['title' => '<img src="/uploads/my photo.png.old">']);
        self::assertFalse(MediaUsage::inUse($file));
        $note->updateAttributes(['title' => '<img src="https://example.test/uploads/my%20photo.png?v=2">']);
        self::assertTrue(MediaUsage::inUse($file));
    }

    public function testImageDialogFiltersBeforeCountingAndLinkDialogKeepsDocuments(): void
    {
        $this->asset('photo.png');
        $this->asset('guide.pdf')->updateAttributes(['mime_type' => 'application/pdf']);
        $this->asset('restricted.png')->updateAttributes(['storage_type' => 's3', 's3_private' => 1]);
        $images = $this->runAction('admin/media/browse', ['picker' => 'image']);
        self::assertSame(['photo.png'], array_column($images['items'], 'name'));
        self::assertSame(1, $images['all']);
        self::assertSame(1, $images['unfiled']);
        $links = $this->runAction('admin/media/browse', ['picker' => 'editor']);
        self::assertSame(2, $links['total']);
        self::assertContains('guide.pdf', array_column($links['items'], 'name'));
    }

    public function testFilteredPickerAndVisualPageProtection(): void
    {
        $file = $this->asset('hero.png');
        $private = $this->asset('private.png');
        $private->updateAttributes(['storage_type' => 's3', 's3_private' => 1]);
        $page = new Page(['title' => 'Фото', 'slug' => 'photo-test', 'status' => 'draft',
            'body' => '<img src="/uploads/hero.png" alt="Фото">']);
        self::assertTrue($page->save());
        $items = $this->runAction('admin/media/browse', ['picker' => 'editor'])['items'];
        self::assertSame(['hero.png'], array_column($items, 'name'));
        self::assertTrue(MediaUsage::inUse($file));
        $this->expectException(ConflictHttpException::class);
        $this->runAction('admin/media/delete', [], ['id' => $file->id]);
    }

    public function testEditorsProtectFilesWithoutExposingNotes(): void
    {
        $file = $this->asset('shared.png');
        $html = '<img src="/uploads/shared.png">';
        $note = new AdminNote(['user_id' => self::ADMIN_ID, 'text' => 'Личный текст' . $html]);
        $instruction = new AdminModelInfo(['model_class' => Note::class, 'content' => $html]);
        $mail = new EmailTemplate(['name' => 'Письмо', 'slug' => 'media-check', 'subject' => 'Тема',
            'body' => '<img src="https://example.test/uploads/shared.png">']);
        foreach ([$note, $instruction, $mail] as $entry) {
            self::assertTrue($entry->save(), print_r($entry->errors, true));
        }
        $refs = MediaUsage::describe($file);
        self::assertCount(3, $refs);
        self::assertContains(['name' => 'Личная заметка', 'url' => null], $refs);
        self::assertFalse($file->delete());
        $note->delete();
        $instruction->delete();
        self::assertTrue(MediaUsage::inUse($file));
        $mail->delete();
        self::assertFalse(MediaUsage::inUse($file));
    }

    public function testDashboardRegistersSinglePicker(): void
    {
        $html = $this->runAction('admin/default/index');
        self::assertSame(1, substr_count($html, 'id="media-picker"'));
        self::assertSame(1, substr_count($html, 'media-picker.min.js'));
    }

    public function testDashboardWithoutLibraryStillGetsModalStyles(): void
    {
        $this->loginAs($this->createUser('no-library', ['accessAdmin'])->id);
        $html = $this->runAction('admin/default/index');
        self::assertStringContainsString('media-picker.min.css', $html);
        self::assertStringNotContainsString('id="media-picker"', $html);
    }

    public function testPickerPresentOnFormAndPage(): void
    {
        $html = $this->runAction('admin/core/create', ['model_class' => Note::class]);
        self::assertStringContainsString('media-picker.min.js', $html);
        self::assertStringContainsString('MediaSelection[photos][]', $html);
        self::assertStringContainsString('media-picker.min.js', $this->runAction('admin/page/create'));
    }
}
