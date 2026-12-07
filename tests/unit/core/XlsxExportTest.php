<?php

declare(strict_types=1);

namespace Mitisk\Yii2Admin\tests\unit\core;

use Mitisk\Yii2Admin\core\components\XlsxExporter;
use Mitisk\Yii2Admin\core\models\AdminModel;
use Mitisk\Yii2Admin\tests\_app\models\Note;
use Mitisk\Yii2Admin\tests\TestCase;
use Yii;
use yii\web\ForbiddenHttpException;
use yii\web\HttpException;
use yii\web\Response;
use ZipArchive;

final class XlsxExportTest extends TestCase
{
    public function testExportRowsFollowFiltersAndRolesAcrossPages(): void
    {
        $this->registerNoteComponent(data: [
            ['name' => 'title', 'type' => 'text', 'label' => 'Заголовок'],
            ['name' => 'published', 'type' => 'posted'],
            ['name' => 'archived', 'type' => 'posted', 'role' => 'superAdminRole'],
        ]);
        $viewer = $this->createUser('xlsx-viewer', [Note::class . '\view']);
        $this->loginAs((int)$viewer->id);
        Yii::$app->set('user', Yii::$app->adminUser);

        $notes = [];
        for ($number = 1; $number <= 25; $number++) {
            $notes[] = [sprintf('export %02d', $number), 1];
        }
        array_push($notes, ['export unpublished', 0], ['other published', 1]);
        Yii::$app->db->createCommand()->batchInsert(Note::tableName(), ['title', 'published'], $notes)->execute();

        $model = new AdminModel(new Note());
        $model->getModel()->load(['Note' => ['published' => '1']]);
        $provider = $model->search('export', $model->getModel());
        $provider->getPagination()->setPageSize(20);
        $provider->getSort()->params = ['sort' => '-title'];

        $rows = iterator_to_array(XlsxExporter::rows($model, $provider));
        self::assertCount(26, $rows);
        self::assertSame(['Заголовок', 'Published'], $rows[0]);
        self::assertSame(['export 25', 'Активно'], $rows[1]);
        self::assertSame(['export 01', 'Активно'], $rows[25]);
    }

    public function testExportIsOptInAndCanBeSavedFromTheComponentEditor(): void
    {
        $component = $this->registerNoteComponent();
        $this->loginAs(self::ADMIN_ID);
        $query = ['model_class' => Note::class];
        try {
            $this->runAction('admin/core/export', $query);
            self::fail('По умолчанию выгрузка должна быть отключена.');
        } catch (ForbiddenHttpException) {
            $component->refresh();
            self::assertFalse((bool)$component->can_export);
        }

        $saved = $this->runAction('admin/components/update', ['id' => $component->id], [
            'AdminModel' => ['can_export' => '1'],
        ]);
        self::assertInstanceOf(Response::class, $saved);
        $component->refresh();
        self::assertSame(1, (int)$component->can_export);
        $html = $this->runAction('admin/core/index', $query);
        self::assertStringContainsString(XlsxExporter::isAvailable() ? 'Экспорт в XLSX' : 'Подключить экспорт XLSX', $html);
    }

    public function testViewerCanRequestTheWorkbook(): void
    {
        $component = $this->registerNoteComponent(data: [
            ['name' => 'title', 'type' => 'text'],
            ['name' => 'published', 'type' => 'posted'],
            ['name' => 'archived', 'type' => 'posted', 'role' => 'superAdminRole'],
        ]);
        $component->updateAttributes(['can_export' => 1]);
        $this->createNote(['title' => '=SUM(1,2)', 'published' => 1]);
        $this->createNote(['title' => 'exclude this row', 'published' => 0]);
        $viewer = $this->createUser('xlsx-download', [Note::class . '\view']);
        $this->loginAs((int)$viewer->id);

        $query = ['model_class' => Note::class, 'Note' => ['published' => '1'], 'sort' => 'title'];
        if (!XlsxExporter::isAvailable()) {
            try {
                $this->runAction('admin/core/export', $query);
                self::fail('Без библиотеки экспорт должен вернуть статус 503.');
            } catch (HttpException $e) {
                self::assertSame(503, $e->statusCode);
            }
            return;
        }

        $response = $this->runAction('admin/core/export', $query);
        self::assertInstanceOf(Response::class, $response);
        self::assertSame('application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', $response->headers->get('Content-Type'));
        $archive = new ZipArchive();
        self::assertTrue($archive->open(stream_get_meta_data($response->stream[0])['uri']));
        try {
            $sheet = $archive->getFromName('xl/worksheets/sheet1.xml');
            self::assertIsString($sheet);
            self::assertStringContainsString('=SUM(1,2)', $sheet);
            self::assertStringNotContainsString('<f>', $sheet);
            self::assertStringNotContainsString('exclude this row', $sheet);
            self::assertStringNotContainsString('Archived', $sheet);
        } finally {
            $archive->close();
            fclose($response->stream[0]);
        }
    }

    public function testExportRejectsUsersWithoutListAccess(): void
    {
        $component = $this->registerNoteComponent();
        $component->updateAttributes(['can_export' => 1]);
        $user = $this->createUser('xlsx-forbidden', [Note::class . '\update']);
        $this->loginAs((int)$user->id);

        $this->expectException(ForbiddenHttpException::class);
        $this->runAction('admin/core/export', ['model_class' => Note::class]);
    }
}
