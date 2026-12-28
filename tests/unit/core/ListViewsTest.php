<?php

declare(strict_types=1);

namespace Mitisk\Yii2Admin\tests\unit\core;

use Mitisk\Yii2Admin\core\components\ListColumns;
use Mitisk\Yii2Admin\core\components\ListViews;
use Mitisk\Yii2Admin\core\models\AdminModel;
use Mitisk\Yii2Admin\tests\_app\models\Note;
use Mitisk\Yii2Admin\tests\TestCase;
use Mitisk\Yii2Admin\widgets\IndexCenterComponentWidget;
use Yii;
use yii\web\BadRequestHttpException;
use yii\web\ForbiddenHttpException;
use yii\web\NotFoundHttpException;

final class ListViewsTest extends TestCase
{
    private const QUERY = ['Note' => ['search' => 'Заметка', 'published' => '1'], 'sort' => '-title', 'per-page' => 50];

    protected function setUp(): void
    {
        parent::setUp();
        $this->registerNoteComponent();
        $this->loginAs(self::ADMIN_ID);
    }

    private function settings(string $operation, array $list = [], array $post = []): array
    {
        $response = $this->runAction('admin/core/list-settings', ['model_class' => Note::class, 'list' => $list],
            ['operation' => $operation] + $post);
        self::assertSame(303, $response->statusCode);
        parse_str((string)parse_url($response->headers->get('Location'), PHP_URL_QUERY), $params);
        return $params;
    }

    private function views(): ListViews
    {
        return new ListViews(new AdminModel(new Note()));
    }

    public function testDefaultViewKeepsFiltersAndSortButNotPageNumber(): void
    {
        $this->createNote(['title' => 'Заметка видимая', 'published' => 1]);
        $this->createNote(['title' => 'Заметка скрытая', 'published' => 0]);
        $route = $this->settings('create', self::QUERY + ['page' => 7], ['name' => 'Только опубликованные']);
        $this->settings('default', $route);
        $filtered = $this->runAction('admin/core/index', ['model_class' => Note::class]);
        self::assertStringContainsString('Заметка видимая', $filtered);
        self::assertStringNotContainsString('Заметка скрытая', $filtered);
        self::assertStringContainsString('Только опубликованные', $filtered);
        self::assertEquals(self::QUERY + $route, $this->views()->resolve([], true));
        $all = $this->runAction('admin/core/index', ['model_class' => Note::class, 'preset' => '0']);
        self::assertStringContainsString('Заметка скрытая', $all);
        $this->settings('rename', $route, ['name' => 'Другой заголовок']);
        self::assertSame('Другой заголовок', $this->views()->views[$route['preset']]['name']);
        $this->settings('delete', $route);
        self::assertSame([], $this->views()->resolve([], true));
    }

    public function testPrivateViewCannotBeReadByAnotherViewer(): void
    {
        $route = $this->settings('create', self::QUERY, ['name' => 'Личное']);
        $viewer = $this->createUser('viewer-private', [Note::class . '\view']);
        $this->loginAs($viewer->id);
        $this->expectException(NotFoundHttpException::class);
        $this->runAction('admin/core/index', ['model_class' => Note::class] + $route);
    }

    public function testSharedViewCannotBeDeletedByViewer(): void
    {
        $route = $this->settings('create', self::QUERY, ['name' => 'Общее', 'shared' => 1]);
        $viewer = $this->createUser('viewer-shared', [Note::class . '\view']);
        $this->loginAs($viewer->id);
        $html = $this->runAction('admin/core/index', ['model_class' => Note::class] + $route);
        self::assertStringContainsString('Общее', $html);
        $this->expectException(ForbiddenHttpException::class);
        $this->settings('delete', $route);
    }

    public function testViewersCannotCreateSharedViews(): void
    {
        $viewer = $this->createUser('viewer-create', [Note::class . '\view']);
        $this->loginAs($viewer->id);
        $this->expectException(ForbiddenHttpException::class);
        $this->settings('create', [], ['name' => 'Общее', 'shared' => 1]);
    }

    public function testLayoutAppliesToGridAndExportAndResets(): void
    {
        $layout = ['columns' => ['archived' => ['hidden' => 1], 'published' => ['width' => 140, 'pinned' => 1],
            'bogus' => ['width' => 100], 'title' => []], 'compact' => 1, 'cards' => 1];
        $this->settings('layout', [], ['layout' => $layout]);
        $model = new AdminModel(new Note());
        $views = new ListViews($model);
        $views->resolve([]);
        $columns = ListColumns::apply($views->columns, $views->layout);
        self::assertSame(['published', 'title'], array_column($columns, 'attribute'));
        self::assertSame(140, $columns[0]['headerOptions']['data-list-width']);
        self::assertTrue($views->layout['compact']);
        self::assertTrue($views->layout['cards']);
        self::assertSame(['published', 'title'], array_column($model->getExportColumns(), 'attribute'));
        $route = $this->settings('create', [], ['name' => 'С колонками']);
        $this->settings('reset');
        $views = $this->views();
        $views->resolve([]);
        self::assertFalse($views->layout['compact']);
        $views->resolve($route);
        self::assertTrue($views->layout['compact']);
        $this->settings('layout', $route, ['layout' => ['cards' => 1]]);
        $views = $this->views();
        $views->resolve($route);
        self::assertFalse($views->layout['compact']);
        $this->settings('reset', $route);
        $views = $this->views();
        $views->resolve($route);
        self::assertTrue($views->layout['compact']);
    }

    private function resize(array $route, string $column, mixed $width): void
    {
        Yii::$app->response->clear();
        $response = $this->runAction('admin/core/list-settings',
            ['model_class' => Note::class, 'list' => $route],
            ['operation' => 'width', 'column' => $column, 'width' => $width]);
        self::assertSame(200, $response->statusCode);
        self::assertSame(['column' => $column, 'width' => (int)$width], $response->data);
    }

    public function testResizeKeepsOtherSettingsAndIsPersonalEvenInSharedView(): void
    {
        $this->settings('layout', [], ['layout' => [
            'compact' => 1,
            'columns' => ['published' => ['width' => 150, 'pinned' => 1], 'title' => ['width' => 210],
                'archived' => ['hidden' => 1]],
        ]]);
        $route = $this->settings('create', self::QUERY, ['name' => 'Общие записи', 'shared' => 1]);
        $viewer = $this->createUser('resize-viewer', [Note::class . '\view']);
        $this->loginAs($viewer->id);
        $this->resize($route, 'title', '326');
        $views = $this->views();
        $views->resolve($route);
        self::assertTrue($views->layout['compact']);
        self::assertSame(['published', 'title', 'archived'], array_keys($views->layout['columns']));
        self::assertSame(326, $views->layout['columns']['title']['width']);
        self::assertTrue($views->layout['columns']['archived']['hidden']);
        self::assertTrue($views->layout['columns']['published']['pinned']);
        self::assertSame(150, $views->layout['columns']['published']['width']);
        $views->resolve([]);
        self::assertSame(0, $views->layout['columns']['title']['width']);
        $this->resize($route, 'title', '0');
        $views = $this->views();
        $views->resolve($route);
        self::assertSame(0, $views->layout['columns']['title']['width']);
        $this->loginAs(self::ADMIN_ID);
        $views = $this->views();
        $views->resolve($route);
        self::assertSame(210, $views->layout['columns']['title']['width']);
    }

    public function testResizeRejectsInvalidWidthsAndHiddenOrUnknownColumns(): void
    {
        $this->settings('layout', [], ['layout' => ['columns' => ['archived' => ['hidden' => 1]]]]);
        foreach ([['title', -5], ['title', 601], ['title', 79], ['title', '1.2'],
            ['title', []], ['archived', 150], ['unknown', 180]] as [$name, $width]) {
            try {
                $this->resize([], $name, $width);
                self::fail('Недопустимая настройка ширины принята');
            } catch (BadRequestHttpException $e) {
                self::assertSame(400, $e->statusCode);
            }
        }
        $views = $this->views();
        $views->resolve([]);
        self::assertSame(0, $views->layout['columns']['title']['width']);
        self::assertTrue($views->layout['columns']['archived']['hidden']);
    }

    public function testAllColumnsCannotBeHidden(): void
    {
        $this->expectException(BadRequestHttpException::class);
        $this->settings('layout', [], ['layout' => [
            'columns' => array_fill_keys(['title', 'published', 'archived'], ['hidden' => 1]),
        ]]);
    }

    public function testDashboardUsesSavedFilters(): void
    {
        $this->createNote(['title' => 'Заметка первая', 'published' => 1]);
        $this->createNote(['title' => 'Заметка вторая', 'published' => 0]);
        $route = $this->settings('create', self::QUERY, ['name' => 'На главной']);
        $this->settings('dashboard', $route);
        Yii::$app->request->setQueryParams([]);
        $html = IndexCenterComponentWidget::widget();
        self::assertStringContainsString('На главной', $html);
        self::assertStringContainsString('Заметка первая', $html);
        self::assertStringNotContainsString('Заметка вторая', $html);
    }

    public function testDateComparisonSurvivesSavingAndSelection(): void
    {
        $component = $this->registerNoteComponent(null, [
            ['name' => 'title', 'type' => 'text'], ['name' => 'author_id', 'type' => 'date'],
        ]);
        $component->list = ['title' => ['on' => 1], 'author_id' => ['on' => 1]];
        $component->save(false);
        $this->createNote(['title' => 'Раньше', 'author_id' => strtotime('2026-01-01')]);
        $later = $this->createNote(['title' => 'Позже', 'author_id' => strtotime('2026-03-01')]);
        $query = ['Note' => ['author_id' => '2026-02-01'], '_df_op' => ['author_id' => '>=']];
        $route = $this->settings('create', $query, ['name' => 'С февраля']);
        $html = $this->runAction('admin/core/index', ['model_class' => Note::class] + $route);
        self::assertTrue(str_contains($html, 'Позже'));
        self::assertFalse(str_contains($html, 'Раньше'));
        self::assertTrue(str_contains($html, 'value="2026-02-01"'));
        $response = $this->runAction('admin/core/selection', ['model_class' => Note::class, 'list' => $route], []);
        self::assertSame([(string)$later->id], $response->data['ids']);
    }
}
