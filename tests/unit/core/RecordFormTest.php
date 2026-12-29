<?php

declare(strict_types=1);

namespace Mitisk\Yii2Admin\tests\unit\core;

use Mitisk\Yii2Admin\tests\_app\models\Note;
use Mitisk\Yii2Admin\tests\TestCase;
use yii\web\Response;

final class RecordFormTest extends TestCase
{
    private const QUERY = ['model_class' => Note::class, 'list' => ['page' => 3, 'preset' => 4, 'sort' => '-title']];

    protected function setUp(): void
    {
        parent::setUp();
        $this->registerNoteComponent();
        $this->loginAs(self::ADMIN_ID);
    }

    private function save(string $title, string $next, ?int $id = null): array
    {
        $route = $id ? 'update' : 'create';
        $query = $id ? ['id' => $id] + self::QUERY : self::QUERY;
        $result = $this->runAction('admin/core/' . $route, $query, [
            '_recordNext' => $next, 'Note' => ['title' => $title],
        ]);
        self::assertInstanceOf(Response::class, $result);
        $url = parse_url($result->headers->get('Location'));
        parse_str($url['query'] ?? '', $params);
        return [$url['path'], $params];
    }

    public function testContinueOpensNewlyCreatedRecordAndPreservesList(): void
    {
        [$path, $query] = $this->save('Новое', 'stay');
        self::assertSame('/admin/test-notes/update/', $path);
        self::assertEquals(self::QUERY['list'], $query['list']);
        $id = (int)$query['id'];
        self::assertSame('Новое', Note::findOne($id)->title);
        [$path, $query] = $this->save('Правка', 'stay', $id);
        self::assertSame('/admin/test-notes/update/', $path);
        self::assertSame($id, (int)$query['id']);
        self::assertSame('Правка', Note::findOne($id)->title);
        [$path, $query] = $this->save('Ещё', 'new', $id);
        self::assertSame('/admin/test-notes/create/', $path);
        self::assertArrayNotHasKey('id', $query);
        self::assertEquals(self::QUERY['list'], $query['list']);
        self::assertSame('Ещё', Note::findOne($id)->title);
    }

    public function testUnavailableDestinationsAreHiddenAndFallBackToList(): void
    {
        $creator = $this->createUser('form-creator', [Note::class . '\create', Note::class . '\view']);
        $this->loginAs($creator->id);
        $html = $this->runAction('admin/core/create', self::QUERY);
        self::assertStringNotContainsString('Сохранить и продолжить', $html);
        self::assertStringContainsString('Сохранить и создать ещё', $html);
        [$path, $query] = $this->save('Создано', 'stay');
        self::assertSame('/admin/test-notes/', $path);
        self::assertEquals(self::QUERY['list'], $query);
        $editor = $this->createUser('form-editor', [Note::class . '\update', Note::class . '\view']);
        $this->loginAs($editor->id);
        $id = $this->createNote()->id;
        $html = $this->runAction('admin/core/update', ['id' => $id] + self::QUERY);
        self::assertStringNotContainsString('Сохранить и создать ещё', $html);
        self::assertStringContainsString('Сохранить и продолжить', $html);
        self::assertSame('/admin/test-notes/', $this->save('Проверка', 'new', $id)[0]);
        self::assertSame('/admin/test-notes/', $this->save('Правка', 'https://example.org/', $id)[0]);
    }

    public function testSecondaryActionsAreGroupedBehindMoreWithDeleteConfirmed(): void
    {
        $id = $this->createNote()->id;
        $html = $this->runAction('admin/core/update', ['id' => $id] + self::QUERY);
        self::assertSame(1, preg_match('~<details class="rf-more">(.*?)</details>~s', $html, $match));
        self::assertStringContainsString('Сохранить и создать ещё', $match[1]);
        self::assertStringContainsString('Дублировать', $match[1]);
        self::assertStringContainsString('Удалить', $match[1]);
        self::assertStringContainsString('data-confirm=', $match[1]);
        self::assertStringContainsString('data-method="post"', $match[1]);
        self::assertStringNotContainsString('value="list"', $match[1]);
    }

    public function testInvalidFormMarksFieldAndKeepsValues(): void
    {
        $id = $this->createNote(['title' => 'Было'])->id;
        $html = $this->runAction('admin/core/update', ['id' => $id] + self::QUERY, [
            '_recordNext' => 'new', 'Note' => ['title' => '', 'tags' => 'Мои данные'],
        ]);
        self::assertStringContainsString('data-record-error="title"', $html);
        self::assertStringContainsString('data-record-field="title"', $html);
        self::assertStringContainsString('Мои данные', $html);
        self::assertSame('Было', Note::findOne($id)->title);
    }

    public function testConflictingEditsKeepBothVersionsAndDoNotOverwrite(): void
    {
        $id = $this->createNote(['title' => 'Исходная'])->id;
        $query = ['id' => $id] + self::QUERY;
        $html = $this->runAction('admin/core/update', $query);
        self::assertSame(1, preg_match('/name="_recordVersion" value="([^"]+)"/', $html, $match));
        $post = ['_recordVersion' => $match[1], 'Note' => ['title' => 'Первый редактор']];
        self::assertInstanceOf(Response::class, $this->runAction('admin/core/update', $query, $post));
        $post['Note']['title'] = 'Второй редактор';
        for ($i = 0; $i < 2; ++$i) {
            $html = $this->runAction('admin/core/update', $query, $post);
            self::assertStringContainsString('Запись уже изменена', $html);
            self::assertStringContainsString('Второй редактор', $html);
            self::assertStringContainsString('name="_recordVersion" value="' . $match[1] . '"', $html);
            self::assertSame('Первый редактор', Note::findOne($id)->title);
        }
    }

    public function testDraftIsPersonalAndDoesNotSaveRecord(): void
    {
        $id = $this->createNote(['title' => 'Оригинал'])->id;
        $query = ['id' => $id] + self::QUERY;
        $draft = ['title' => 'Черновой текст', 'archived' => '1', 'password' => 'не хранить'];
        $response = $this->runAction('admin/core/update', $query, ['_recordDraft' => json_encode($draft)]);
        self::assertSame(['saved' => true], $response->data);
        self::assertSame('Оригинал', Note::findOne($id)->title);
        $html = $this->runAction('admin/core/update', $query);
        self::assertStringContainsString('Черновой текст', $html);
        self::assertStringNotContainsString('не хранить', $html);
        self::assertStringNotContainsString('Черновой текст', $this->runAction('admin/core/create', self::QUERY));
        $user = $this->createUser('draft-editor', [Note::class . '\update']);
        $this->loginAs($user->id);
        self::assertStringNotContainsString('Черновой текст', $this->runAction('admin/core/update', $query));
        $this->loginAs(self::ADMIN_ID);
        $this->save('Готово', 'stay', $id);
        self::assertStringNotContainsString('Черновой текст', $this->runAction('admin/core/update', $query));
    }

    public function testDraftForCopyDoesNotReplaceNewRecordDraft(): void
    {
        $copy = ['copy' => $this->createNote()->id] + self::QUERY;
        $count = Note::find()->count();
        $route = 'admin/core/create';
        foreach (['Новая запись' => self::QUERY, 'Моя копия' => $copy] as $title => $query) {
            $this->runAction($route, $query, ['_recordDraft' => json_encode(['title' => $title])]);
        }
        $html = $this->runAction($route, $copy);
        self::assertStringContainsString('Моя копия', $html);
        self::assertStringNotContainsString('Новая запись', $html);
        $this->runAction($route, $copy, ['_recordDraft' => '{}']);
        self::assertStringNotContainsString('data-draft=', $this->runAction($route, $copy));
        self::assertStringContainsString('Новая запись', $this->runAction($route, self::QUERY));
        self::assertSame($count, Note::find()->count());
    }

    public function testDraftRechecksFieldAccessAndSize(): void
    {
        $this->registerNoteComponent(null, [
            ['name' => 'title', 'type' => 'text', 'readonly' => true],
            ['name' => 'tags', 'type' => 'textarea', 'role' => 'privateEditor'],
        ]);
        $creator = $this->createUser('draft-creator', [Note::class . '\create']);
        $this->loginAs($creator->id);
        $this->runAction('admin/core/create', self::QUERY, [
            '_recordDraft' => json_encode(['title' => 'Закрыто', 'tags' => 'Недоступно']),
        ]);
        self::assertStringNotContainsString('data-draft=', $this->runAction('admin/core/create', self::QUERY));
        $this->expectException(\yii\web\BadRequestHttpException::class);
        $this->runAction('admin/core/create', self::QUERY, [
            '_recordDraft' => json_encode(['title' => str_repeat('a', 65536)]),
        ]);
    }

    public function testCopyUsesEditableFieldsWithoutCreatingRowOrPublishing(): void
    {
        $note = $this->createNote(['title' => 'Копируемая заметка', 'published' => 1, 'archived' => 1]);
        $count = Note::find()->count();
        $query = ['copy' => $note->id] + self::QUERY;
        $html = $this->runAction('admin/core/create', $query);
        self::assertStringContainsString('value="Копируемая заметка"', $html);
        self::assertDoesNotMatchRegularExpression('/<input(?=[^>]+name="Note\[(published|archived)\]")[^>]+checked/', $html);
        self::assertSame($count, Note::find()->count());
        $user = $this->createUser('creator-only', [Note::class . '\create']);
        $this->loginAs($user->id);
        $this->expectException(\yii\web\ForbiddenHttpException::class);
        $this->runAction('admin/core/create', $query);
    }
}
