<?php

declare(strict_types=1);

namespace Mitisk\Yii2Admin\tests\unit\core;

use Mitisk\Yii2Admin\models\ContentBlock;
use Mitisk\Yii2Admin\models\Page;
use Mitisk\Yii2Admin\Module;
use Mitisk\Yii2Admin\tests\_app\models\Note;
use Mitisk\Yii2Admin\tests\TestCase;
use Yii;

final class GlobalSearchTest extends TestCase
{
    private function search(mixed $q = '', array $recent = []): array
    {
        $items = $this->runAction('admin/ajax/global-search', [], compact('q', 'recent'));
        return array_column($items, null, 'key');
    }

    public function testReaderCanOnlyViewAndOnlyWithinEnabledComponents(): void
    {
        $component = $this->registerNoteComponent();
        $note = $this->createNote(['title' => 'Ноябрьская встреча']);
        $this->loginAs($this->createUser('reader', [Note::class . '\view'])->id);
        $key = "r:$component->id:$note->id";
        $catalog = $this->search();
        self::assertArrayHasKey("list:$component->id", $catalog);
        self::assertArrayNotHasKey("create:$component->id", $catalog);
        self::assertArrayNotHasKey($key, $catalog);
        $row = $this->search('встреча')[$key];
        self::assertSame($note->title, $row['title']);
        self::assertStringContainsString('view/', $row['url']);
        self::assertStringContainsString("id=$note->id", $row['url']);
        self::assertSame($row, $this->search('', [$key])[$key]);
        $component->updateAttributes(['view' => 0]);
        self::assertArrayNotHasKey($key, $this->search('встреча'));
        self::assertArrayNotHasKey($key, $this->search('', [$key]));
    }

    public function testActionsAndExactId(): void
    {
        $component = $this->registerNoteComponent();
        $note = $this->createNote(['title' => 'Документ']);
        $this->loginAs(self::ADMIN_ID);
        $key = "r:$component->id:$note->id";
        self::assertStringContainsString('create/', $this->search()["create:$component->id"]['url']);
        self::assertStringContainsString('update/', $this->search("#$note->id")[$key]['url']);
        $this->registerNoteComponent(['on' => 1, 'data' => ['view' => 1]]);
        self::assertStringContainsString('view/', $this->search('Документ')[$key]['url']);
        $this->registerNoteComponent(['on' => 0]);
        self::assertArrayNotHasKey($key, $this->search('Документ'));
    }

    public function testHiddenFieldsCannotMatchOrLeakThroughHistory(): void
    {
        $component = $this->registerNoteComponent(null, [
            ['name' => 'title', 'type' => 'text', 'roles' => ['privateNotes']],
        ]);
        $note = $this->createNote(['title' => 'Секрет']);
        $this->loginAs($this->createUser('reader', [Note::class . '\view'])->id);
        $key = "r:$component->id:$note->id";
        self::assertSame([], $this->search('Секрет'));
        self::assertStringNotContainsString('Секрет', json_encode($this->search('', [$key]), JSON_UNESCAPED_UNICODE));
        self::assertStringNotContainsString('Секрет', json_encode($this->search("#$note->id"), JSON_UNESCAPED_UNICODE));
    }

    public function testNoAccessEvenWithKnownKeys(): void
    {
        $component = $this->registerNoteComponent();
        $note = $this->createNote();
        $this->loginAs($this->createUser('outsider')->id);
        self::assertSame([], $this->search('', ["r:$component->id:$note->id", 'u:1']));
        self::assertSame([], $this->search('Заметка'));
        self::assertSame([], $this->search('outsider'));
    }

    public function testContentReaderOpensFilteredListAndEditorOpensForm(): void
    {
        $this->loginAs($this->createUser('reader', ['viewContent'])->id);
        $page = new Page(['title' => 'Доставка', 'slug' => 'delivery', 'status' => 'draft']);
        self::assertTrue($page->save());
        $block = new ContentBlock(['name' => 'Описание', 'key' => 'delivery.info', 'type' => 'text']);
        self::assertTrue($block->save());
        $items = $this->search('delivery');
        self::assertStringContainsString('PageSearch[q]=delivery', urldecode($items["p:$page->id"]['url']));
        self::assertStringContainsString('ContentBlockSearch[key]=delivery.info', urldecode($items["b:$block->id"]['url']));
        self::assertArrayNotHasKey('create:page', $this->search());
        $this->loginAs(self::ADMIN_ID);
        self::assertArrayHasKey('create:page', $this->search());
        $items = $this->search('', ["p:$page->id", "b:$block->id"]);
        self::assertStringContainsString('page/update', $items["p:$page->id"]['url']);
        self::assertStringContainsString('content-block/update', $items["b:$block->id"]['url']);
        Module::getInstance()->enableContent = false;
        self::assertArrayNotHasKey("p:$page->id", $this->search('delivery'));
        self::assertArrayNotHasKey('create:page', $this->search());
    }

    public function testFullLayoutIncludesSearchDialogAndBundle(): void
    {
        $this->loginAs(self::ADMIN_ID);
        $this->registerNoteComponent();
        $html = $this->runAction('admin/core/index', ['model_class' => Note::class]);
        self::assertStringContainsString('id="global-search"', $html);
        self::assertStringContainsString('global-search.min.js', $html);
        self::assertStringContainsString('global-search.min.css', $html);
        self::assertStringContainsString('admin/ajax/global-search', $html);
    }

    public function testUserSearchNeedsSeparatePermissionAndReturnsNoEmail(): void
    {
        $user = $this->createUser('directory-reader', ['viewUsers']);
        $this->loginAs($user->id);
        $row = $this->search('directory')["u:$user->id"];
        self::assertStringContainsString('directory-reader', $row['title']);
        self::assertStringContainsString('user/view', $row['url']);
        self::assertStringNotContainsString('@example.test', json_encode($row));
        self::assertSame('no-store', Yii::$app->response->headers->get('Cache-Control'));
    }

    public function testBoundedResultsAndConfiguredMatching(): void
    {
        $component = $this->registerNoteComponent();
        $this->loginAs(self::ADMIN_ID);
        for ($i = 0; $i < 9; $i++) {
            $this->createNote(['title' => "Проект $i"]);
        }
        self::assertCount(5, $this->search('проект'));
        self::assertSame([], $this->search('%_'));
        self::assertSame([], $this->search('п'));
        self::assertSame([], $this->search(['invalid']));
        $component->updateAttributes(['search_fields' => json_encode(['title' => 'prefix'])]);
        self::assertSame([], $this->search('роект'));
        self::assertCount(5, $this->search('Проек'));
    }
}
