<?php

declare(strict_types=1);

namespace Mitisk\Yii2Admin\tests\unit\core;

use DOMDocument;
use DOMXPath;
use Mitisk\Yii2Admin\core\components\ListPageSize;
use Mitisk\Yii2Admin\tests\_app\models\Note;
use Mitisk\Yii2Admin\tests\TestCase;
use Yii;
use yii\web\BadRequestHttpException;
use yii\web\Response;

final class ListPaginationTest extends TestCase
{
    public function testPageLinksKeepQueryAndSortingAndFiltersStartOnFirstPage(): void
    {
        $this->registerNoteComponent();
        $this->loginAs(self::ADMIN_ID);
        $rows = [];
        for ($number = 1; $number <= 181; $number++) {
            $rows[] = [sprintf('index %03d', $number), 1];
        }
        Yii::$app->db->createCommand()->batchInsert(Note::tableName(), ['title', 'published'], $rows)->execute();
        $this->createNote(['title' => 'index скрытая']);

        $query = ['Note' => ['search' => 'index', 'published' => '1'], 'sort' => 'title', 'page' => '5', 'per-page' => '20'];
        $html = $this->runAction('admin/core/index', ['model_class' => Note::class] + $query);
        $document = new DOMDocument();
        $document->loadHTML('<?xml encoding="UTF-8">' . $html, LIBXML_NOERROR | LIBXML_NOWARNING);
        $xpath = new DOMXPath($document);

        self::assertStringContainsString('81–100 из 181', $html);
        self::assertSame('5', $xpath->evaluate('string(//nav//span[@class="crud-pagination__link is-current"])'));
        self::assertSame('10', $xpath->evaluate('string(//input[@id="crud-page-number"]/@max)'));
        self::assertSame('index', $xpath->evaluate('string(//form[@class="form-search"]//input[@name="Note[search]"]/@value)'));
        self::assertSame('1', $xpath->evaluate('string(//form[@class="form-search"]//input[@name="Note[published]"]/@value)'));
        self::assertSame('', $xpath->evaluate('string(//form[@class="form-search"]//input[@name="page"]/@value)'));

        $next = $xpath->evaluate('string(//nav//a[@aria-label="Следующая страница"]/@href)');
        self::assertEquals(array_replace($query, ['page' => '6']), $this->queryFromUrl($next));
        $sort = $xpath->evaluate('string(//thead//a[@data-sort="-title"]/@href)');
        self::assertSame(['Note' => $query['Note'], 'sort' => '-title', 'per-page' => '20'], $this->queryFromUrl($sort));
        self::assertSame('index 081', trim($xpath->evaluate('string((//tbody/tr)[1]/td[1])')));
    }

    public function testChangingSizeKeepsFirstVisibleRowAndRemembersOnlyExplicitSelection(): void
    {
        $component = $this->registerNoteComponent();
        $this->loginAs(self::ADMIN_ID);
        $context = ['Note' => ['search' => 'index'], 'sort' => '-title', 'page' => '4', 'per-page' => '20'];
        $result = $this->runAction('admin/core/page-size', ['model_class' => Note::class, 'list' => $context], [
            'per-page' => '50',
        ]);
        self::assertInstanceOf(Response::class, $result);
        self::assertSame(303, $result->statusCode);
        self::assertSame(array_replace($context, ['page' => '2', 'per-page' => '50']), $this->queryFromUrl($result->headers->get('Location')));
        self::assertSame(50, ListPageSize::forUser($component, self::ADMIN_ID));

        $link = $this->runAction('admin/core/index', ['model_class' => Note::class, 'per-page' => '100']);
        self::assertStringContainsString('<option value="100" selected>100</option>', $link);
        $oldLink = $this->runAction('admin/core/index', ['model_class' => Note::class, 'per-page' => '25']);
        self::assertStringContainsString('<option value="25" selected disabled>25</option>', $oldLink);
        $ordinary = $this->runAction('admin/core/index', ['model_class' => Note::class]);
        self::assertStringContainsString('<option value="50" selected>50</option>', $ordinary);

        $edit = $this->runAction('admin/components/update', ['id' => $component->id], [
            'AdminModel' => ['default_page_size' => '100'],
        ]);
        self::assertInstanceOf(Response::class, $edit);
        $component->refresh();
        self::assertSame(100, (int) $component->default_page_size);
        $viewer = $this->createUser('pagination-viewer', [Note::class . '\view']);
        $this->loginAs((int) $viewer->id);
        $otherUser = $this->runAction('admin/core/index', ['model_class' => Note::class]);
        self::assertStringContainsString('<option value="100" selected>100</option>', $otherUser);
    }

    public function testInvalidSizeIsRejectedWithoutUpdatingPreference(): void
    {
        $component = $this->registerNoteComponent();
        $this->loginAs(self::ADMIN_ID);
        try {
            $this->runAction('admin/core/page-size', ['model_class' => Note::class], ['per-page' => '1000']);
            self::fail('Размер страницы должен быть из списка допустимых значений.');
        } catch (BadRequestHttpException) {
            self::assertSame(20, ListPageSize::forUser($component, self::ADMIN_ID));
        }
    }

    public function testCrudReturnsToTheSelectionAndMovesBackIfLastPageDisappears(): void
    {
        $this->registerNoteComponent();
        $this->loginAs(self::ADMIN_ID);
        for ($number = 1; $number <= 20; $number++) {
            $this->createNote(['title' => sprintf('index %02d', $number)]);
        }
        $last = $this->createNote(['title' => 'index 21']);
        $context = ['Note' => ['search' => 'index'], 'sort' => 'title', 'page' => '2', 'per-page' => '20'];
        $route = ['model_class' => Note::class, 'list' => $context, 'id' => $last->id];

        $update = $this->runAction('admin/core/update', $route, ['Note' => ['title' => 'index 22']]);
        self::assertSame($context, $this->queryFromUrl($update->headers->get('Location')));
        $before = $this->runAction('admin/core/index', ['model_class' => Note::class] + $context);
        self::assertStringContainsString('21–21 из 21', $before);
        self::assertStringContainsString('data-batch-delete-url="/admin/test-notes/batch-delete/?list%5B', $before);

        $delete = $this->runAction('admin/core/batch-delete', $route, ['ids' => [$last->id]]);
        self::assertSame($context, $this->queryFromUrl($delete->headers->get('Location')));
        $after = $this->runAction('admin/core/index', ['model_class' => Note::class] + $context);
        self::assertStringContainsString('1–20 из 20', $after);
        self::assertStringNotContainsString('aria-label="Страницы списка"', $after);
    }

    private function queryFromUrl(string $url): array
    {
        parse_str((string) parse_url($url, PHP_URL_QUERY), $query);
        return $query;
    }
}
