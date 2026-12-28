<?php

declare(strict_types=1);

namespace Mitisk\Yii2Admin\tests\unit\core;

use Mitisk\Yii2Admin\models\AuditLog;
use Mitisk\Yii2Admin\Module;
use Mitisk\Yii2Admin\tests\_app\models\Note;
use Mitisk\Yii2Admin\tests\TestCase;
use Yii;
use yii\web\BadRequestHttpException;
use yii\web\ForbiddenHttpException;
use yii\web\Response;

final class BatchEditorTest extends TestCase
{
    private const ROUTE = ['model_class' => Note::class];

    protected function setUp(): void
    {
        parent::setUp();
        $this->registerNoteComponent();
        $this->loginAs(self::ADMIN_ID);
    }

    private function batch(array $ids, string $operation, string $value = '', array $list = []): Response
    {
        return $this->runAction('admin/core/batch', self::ROUTE + ['list' => $list], [
            'selection' => json_encode($ids), 'operation' => $operation, 'value' => $value,
        ]);
    }

    public function testSelectAllMatchesFilterAcrossPages(): void
    {
        $ids = [];
        for ($i = 1; $i <= 24; $i++) {
            $ids[] = (string)$this->createNote(['published' => 1])->id;
        }
        $other = $this->createNote(['published' => 0]);
        $list = ['Note' => ['published' => '1'], 'per-page' => 20, 'page' => 2];
        $selection = $this->runAction('admin/core/selection', self::ROUTE + ['list' => $list], []);
        self::assertEqualsCanonicalizing($ids, $selection->data['ids']);
        $count = (int)AuditLog::find()->count();
        $response = $this->batch([...$ids, $ids[0]], 'field:published', '0', $list);
        self::assertSame(303, $response->statusCode);
        self::assertStringContainsString('page=2', $response->headers->get('Location'));
        self::assertSame(0, (int)Note::find()->where(['published' => 1])->count());
        self::assertSame(0, (int)Note::findOne($other->id)->published);
        self::assertSame($count + 24, (int)AuditLog::find()->count());
    }

    public function testStaleSelectionDoesNotChangeOtherRows(): void
    {
        $a = $this->createNote(['published' => 1]);
        $b = $this->createNote(['published' => 0]);
        try {
            $this->batch([$a->id, $b->id], 'field:published', '0', ['Note' => ['published' => '1']]);
            self::fail('Запись вне фильтра не должна обрабатываться');
        } catch (BadRequestHttpException) {
            self::assertSame(1, (int)Note::findOne($a->id)->published);
        }
    }

    public function testReadonlyAndUnconfiguredFieldsAreRejected(): void
    {
        $note = $this->createNote();
        foreach (['archived', 'title', 'author_id'] as $name) {
            try {
                $this->batch([$note->id], 'field:' . $name, '1');
                self::fail('Недоступное поле ' . $name);
            } catch (ForbiddenHttpException) {
                self::assertSame(0, (int)Note::findOne($note->id)->archived);
            }
        }
    }

    public function testViewerCannotBatchEdit(): void
    {
        $viewer = $this->createUser('batch-viewer', [Note::class . '\view']);
        $this->loginAs($viewer->id);
        $note = $this->createNote();
        $this->expectException(ForbiddenHttpException::class);
        $this->batch([$note->id], 'field:published', '1');
    }

    public function testSelectValueMustExistInConfiguredChoices(): void
    {
        $this->registerNoteComponent(null, [
            ['name' => 'published', 'type' => 'select', 'values' => [['value' => 1, 'label' => 'Да']]],
        ]);
        $note = $this->createNote();
        $this->batch([$note->id], 'field:published', '1');
        self::assertSame(1, (int)Note::findOne($note->id)->published);
        $this->expectException(BadRequestHttpException::class);
        $this->batch([$note->id], 'field:published', '0');
    }

    public function testRegisteredActionRollsBackOnValidationFailure(): void
    {
        $a = $this->createNote(['title' => 'Сохранить']);
        $b = $this->createNote(['title' => 'Ошибка']);
        $count = AuditLog::find()->count();
        Module::getInstance()->batchActions = [Note::class => [
            'review' => ['label' => 'Проверить', 'handler' => static function (Note $note): void {
                $note->title = $note->title === 'Ошибка' ? '' : 'Обновлено';
            }],
        ]];
        $this->batch([$a->id, $b->id], 'action:review');
        self::assertTrue(Yii::$app->session->hasFlash('error'));
        self::assertSame('Сохранить', Note::findOne($a->id)->title);
        self::assertSame($count, AuditLog::find()->count());
        $this->batch([$a->id], 'action:review');
        self::assertSame('Обновлено', Note::findOne($a->id)->title);
    }

    public function testDeleteOnlySelectedRows(): void
    {
        $a = $this->createNote();
        $b = $this->createNote();
        $this->runAction('admin/core/batch-delete', self::ROUTE, ['selection' => json_encode([$a->id])]);
        self::assertNull(Note::findOne($a->id));
        self::assertNotNull(Note::findOne($b->id));
    }
}
