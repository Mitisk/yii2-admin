<?php

declare(strict_types=1);

namespace Mitisk\Yii2Admin\tests\unit\core;

use Mitisk\Yii2Admin\core\models\AdminModel;
use Mitisk\Yii2Admin\core\components\RecordWriter;
use Mitisk\Yii2Admin\models\AuditLog;
use Mitisk\Yii2Admin\models\File;
use Mitisk\Yii2Admin\tests\_app\models\Note;
use Mitisk\Yii2Admin\tests\TestCase;
use Yii;
use yii\log\Logger;

final class RecordWorkflowTest extends TestCase
{
    private const BROKEN = [
        ['name' => 'title', 'type' => 'text'],
        ['name' => 'author_id', 'type' => 'select', 'publicSaveMethod' => 'getMissingRelation'],
    ];

    public function testFailedFieldRollsBackRecordAndAudit(): void
    {
        $this->registerNoteComponent(null, self::BROKEN);
        $note = $this->createNote(['title' => 'До']);
        $this->loginAs(self::ADMIN_ID);
        $count = AuditLog::find()->count();
        $html = $this->runAction('admin/core/update', ['model_class' => Note::class, 'id' => $note->id],
            ['Note' => ['title' => 'После', 'author_id' => 1]]);
        self::assertStringContainsString('Ошибка при обновлении записи', $html);
        self::assertSame('До', Note::findOne($note->id)->title);
        self::assertSame($count, AuditLog::find()->count());
    }

    public function testFailedCreationKeepsCreateForm(): void
    {
        $this->registerNoteComponent(null, self::BROKEN);
        $this->loginAs(self::ADMIN_ID);
        $count = Note::find()->count();
        $html = $this->runAction('admin/core/create', ['model_class' => Note::class],
            ['Note' => ['title' => 'Проверка', 'author_id' => 1]]);
        self::assertSame($count, Note::find()->count());
        self::assertStringNotContainsString('class="rf-btn rf-delete"', $html);
        self::assertStringContainsString('Проверка', $html);
    }

    public function testFailedUploadReplacementRestoresOldFileOnly(): void
    {
        $this->registerNoteComponent(null, [['name' => 'photos', 'type' => 'file'], ...self::BROKEN]);
        $note = $this->createNote();
        $this->loginAs(self::ADMIN_ID);
        $dir = sys_get_temp_dir() . '/admin-photos-' . bin2hex(random_bytes(6));
        mkdir($dir);
        $original = $_FILES;
        try {
            Yii::$app->settings->set(File::class, 'local_upload_dir', $dir);
            Yii::$app->settings->set(File::class, 'storage_type', 'local');
            file_put_contents($dir . '/old.txt', 'old');
            file_put_contents($dir . '/incoming', 'new');
            $old = new File([
                'item_id' => $note->id, 'class_name' => Note::class, 'field_name' => 'photos',
                'path' => '/web/uploads/old.txt', 'filename' => 'old.txt',
                'file_size' => 3, 'mime_type' => 'text/plain', 'storage_type' => 'local',
            ]);
            self::assertTrue($old->save());
            $id = $old->id;
            $_FILES = ['Note' => [
                'name' => ['photos' => 'new.txt'], 'tmp_name' => ['photos' => $dir . '/incoming'],
                'type' => ['photos' => 'text/plain'], 'size' => ['photos' => 3], 'error' => ['photos' => UPLOAD_ERR_OK],
            ]];
            \yii\web\UploadedFile::reset();
            $post = ['Note' => ['title' => 'Изменено']];
            Yii::$app->request->setBodyParams($post);
            self::assertFalse(RecordWriter::save(new AdminModel($note), $post));
            self::assertStringContainsString('getMissingRelation', implode(' ', $note->getFirstErrors()));
            self::assertSame(['old.txt'], array_values(array_diff(scandir($dir), ['.', '..'])));
            self::assertSame('old', file_get_contents($dir . '/old.txt'));
            self::assertNotNull(File::findOne($id));
            self::assertSame(1, (int) File::find()->where(['class_name' => Note::class, 'item_id' => $note->id])->count());
        } finally {
            $_FILES = $original;
            \yii\web\UploadedFile::reset();
            \yii\helpers\FileHelper::removeDirectory($dir);
        }
    }

    public function testDeleteButtonHiddenWhenDisabled(): void
    {
        $this->registerNoteComponent(['on' => '1', 'data' => ['update' => '1', 'delete' => '0']]);
        $note = $this->createNote();
        $this->loginAs(self::ADMIN_ID);
        $html = $this->runAction('admin/core/update', ['model_class' => Note::class, 'id' => $note->id]);
        self::assertStringNotContainsString('class="rf-btn rf-delete"', $html);
    }

    public function testPartialUploadAbortsSave(): void
    {
        $this->registerNoteComponent(null, [['name' => 'photos', 'type' => 'file']]);
        $this->loginAs(self::ADMIN_ID);
        $note = $this->createNote(['title' => 'Было']);
        $original = $_FILES;
        try {
            $_FILES = ['Note' => [
                'name' => ['photos' => 'new.txt'], 'tmp_name' => ['photos' => ''],
                'type' => ['photos' => 'text/plain'], 'size' => ['photos' => 3], 'error' => ['photos' => UPLOAD_ERR_PARTIAL],
            ]];
            \yii\web\UploadedFile::reset();
            self::assertFalse(RecordWriter::save(new AdminModel($note), ['Note' => ['title' => 'Стало']]));
            self::assertTrue($note->hasErrors('photos'));
            self::assertSame('Было', Note::findOne($note->id)->title);
        } finally {
            $_FILES = $original;
            \yii\web\UploadedFile::reset();
        }
    }

    public function testXlsxPreloadReplacesThePreviousBatch(): void
    {
        $component = $this->registerNoteComponent(null, [
            ['name' => 'author_id', 'type' => 'user'], ['name' => 'photos', 'type' => 'file'],
        ]);
        $component->list = ['author_id' => ['on' => '1'], 'photos' => ['on' => '1']];
        $component->save(false);
        Yii::$app->set('user', Yii::$app->get('adminUser'));
        $this->loginAs(self::ADMIN_ID);
        $first = $this->createUser('batch-a');
        $second = $this->createUser('batch-b');
        Yii::$app->db->createCommand()->batchInsert(Note::tableName(), ['title', 'author_id'],
            array_fill(0, 250, ['Начало', $first->id]))->execute();
        $last = $this->createNote(['author_id' => $second->id]);
        $file = new File([
            'item_id' => $last->id, 'class_name' => Note::class, 'field_name' => 'photos',
            'path' => '/web/uploads/last.txt', 'filename' => 'last.txt',
            'file_size' => 3, 'mime_type' => 'text/plain', 'storage_type' => 'local',
        ]);
        self::assertTrue($file->save());
        $model = new AdminModel(new Note());
        $provider = $model->search();
        $provider->query->orderBy(['id' => SORT_ASC]);
        $rows = iterator_to_array(\Mitisk\Yii2Admin\core\components\XlsxExporter::rows($model, $provider));
        self::assertCount(252, $rows);
        self::assertSame(['batch-a', ''], $rows[250]);
        self::assertSame('batch-b', $rows[251][0]);
        self::assertStringEndsWith('/last.txt', $rows[251][1]);
    }

    public function testDeleteButtonReturnsToFilteredList(): void
    {
        $this->registerNoteComponent();
        $note = $this->createNote();
        $this->loginAs(self::ADMIN_ID);
        $html = $this->runAction('admin/core/update', [
            'model_class' => Note::class, 'id' => $note->id, 'list' => ['page' => 3],
        ]);
        self::assertMatchesRegularExpression('~/test-notes/delete/[^"]+list%5Bpage%5D=3~', $html);
        self::assertStringContainsString('record-form.min.js', $html);
    }

    public function testSearchZeroIsNotEmpty(): void
    {
        $this->registerNoteComponent();
        $query = (new AdminModel(new Note()))->search('0')->query;
        self::assertNotEmpty($query->where);
    }

    public function testConfiguredSearchModesAndEditor(): void
    {
        $component = $this->registerNoteComponent();
        $this->loginAs(self::ADMIN_ID);
        $alpha = $this->createNote(['title' => 'A%_X']);
        $this->createNote(['title' => 'A100X']);
        $html = $this->runAction('admin/components/update', ['id' => $component->id]);
        self::assertStringContainsString('AdminModel[search_fields][title]', $html);
        $modes = ['title' => 'prefix', 'id' => 'exact', 'published' => ''];
        $result = $this->runAction('admin/components/update', ['id' => $component->id], [
            'AdminModel' => ['search_fields' => $modes],
        ]);
        self::assertInstanceOf(\yii\web\Response::class, $result);
        $model = new AdminModel(new Note());
        self::assertSame(['title' => 'prefix', 'id' => 'exact'], $model->component->getSearchFields());
        self::assertSame([$alpha->id], $model->search('A%_')->query->select('id')->column());
        self::assertSame([$alpha->id], $model->search((string)$alpha->id)->query->select('id')->column());
        self::assertFalse($model->search('X')->query->exists());
        self::assertFalse($model->search('0')->query->exists());
        self::assertStringContainsString("'title' => 'prefix'", \Mitisk\Yii2Admin\components\ComponentExporter::migration($model->component));
        $model->component->search_fields = ['nonexistent' => 'prefix'];
        self::assertFalse($model->component->validate());
        $model->component->search_fields = ['title' => ''];
        self::assertTrue($model->component->save());
        self::assertSame(2, (int)$model->search('X')->query->count());
    }

    public function testPreloadQueriesDoNotGrowWithRowCount(): void
    {
        $component = $this->registerNoteComponent(null, [
            ['name' => 'author_id', 'type' => 'user'], ['name' => 'photos', 'type' => 'file'],
        ]);
        $component->list = ['author_id' => ['on' => '1'], 'photos' => ['on' => '1']];
        $component->save(false);
        Yii::$app->set('user', Yii::$app->get('adminUser'));
        $this->loginAs(self::ADMIN_ID);
        $rows = [];
        for ($i = 0; $i < 100; ++$i) {
            $rows[] = $this->createNote(['author_id' => self::ADMIN_ID]);
        }
        $model = new AdminModel(new Note());
        Yii::$app->user->can('updateUsers');
        $logger = Yii::getLogger();
        $interval = $logger->flushInterval;
        $logger->flushInterval = 0;
        try {
            // Прогреваем метаданные таблиц и ассеты.
            foreach ($model->getGridColumns() as $column) {
                $column['value']($rows[0]);
            }
            foreach ([100, 10] as $size) {
                $batch = array_slice($rows, 0, $size);
                $before = count($logger->messages);
                $columns = $model->getGridColumns($batch);
                foreach ($batch as $row) {
                    self::assertStringContainsString('cell-user-name', $columns[0]['value']($row));
                    self::assertNotEmpty($columns[1]['value']($row));
                }
                $queries = array_filter(array_slice($logger->messages, $before),
                    static fn ($m) => $m[2] === 'yii\db\Command::query' && $m[1] === Logger::LEVEL_INFO);
                self::assertCount(3, $queries, "Пакет из $size строк");
            }
        } finally {
            $logger->flushInterval = $interval;
        }
    }
}
