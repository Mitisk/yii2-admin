<?php

declare(strict_types=1);

namespace Mitisk\Yii2Admin\tests\unit\widgets;

use Mitisk\Yii2Admin\models\AdminUser;
use Mitisk\Yii2Admin\models\AdminWidget;
use Mitisk\Yii2Admin\models\AdminWidgetComponent;
use Mitisk\Yii2Admin\tests\_app\models\Note;
use Mitisk\Yii2Admin\tests\_app\widgets\NotesStatWidget;
use Mitisk\Yii2Admin\tests\TestCase;
use Mitisk\Yii2Admin\widgets\IndexUserWidget;

/**
 * Главная: добавление, скрытие и возврат виджетов верхнего ряда.
 */
final class DashboardWidgetsTest extends TestCase
{
    public function testHomeKeepsCustomWidgetsAndOffersOnlyAllowedCommands(): void
    {
        $this->registerNoteComponent();
        $this->loginAs(self::ADMIN_ID);
        $this->add(NotesStatWidget::class);
        $page = $this->runAction('admin/default/index');
        self::assertStringContainsString('data-name="NotesStatWidget"', $page);
        self::assertStringContainsString('id="db-create"', $page);
        self::assertStringContainsString('id="text-meta"', $page);
        self::assertSame(1, substr_count($page, 'dashboard-add-top-widget-section'));

        $this->loginAs($this->createUser('db-reader', ['accessAdmin', Note::class . '\view'])->id);
        $page = $this->runAction('admin/default/index');
        self::assertStringNotContainsString('id="db-create"', $page);
        self::assertStringNotContainsString('data-name="NotesStatWidget"', $page);
        self::assertStringNotContainsString('class="db-activity', $page);
        self::assertStringContainsString('test-notes', $this->runAction('admin/ajax-widget/component-popup'));
    }

    public function testChangingPinnedListPreservesPreferencesOnReselectAndRejectsInvalidChoice(): void
    {
        $this->registerNoteComponent();
        $this->loginAs(self::ADMIN_ID);
        for ($i = 0; $i < 6; $i++) {
            $this->createNote(['title' => 'Запись ' . $i]);
        }
        $route = 'admin/ajax-widget/save-component';
        $result = $this->runAction($route, [], ['alias' => 'test-notes']);
        self::assertTrue($result['success']);
        self::assertStringContainsString('dashboard-component-pjax', $result['html']);
        self::assertStringContainsString('page=2', $result['html']);
        self::assertStringNotContainsString('ajax-widget/save-component', $result['html']);
        $widget = AdminWidgetComponent::findOne(['user_id' => self::ADMIN_ID]);
        $widget->updateAttributes(['preset_id' => 28]);
        self::assertTrue($this->runAction($route, [], ['alias' => 'test-notes'])['success']);
        self::assertFalse($this->runAction($route, [], ['alias' => 'missing'])['success']);
        self::assertTrue($widget->refresh());
        self::assertSame(28, (int)$widget->preset_id);

        $this->loginAs($this->createUser('no-list', ['accessAdmin'])->id);
        self::assertStringNotContainsString('test-notes', $this->runAction('admin/ajax-widget/component-popup'));
        self::assertFalse($this->runAction($route, [], ['alias' => 'test-notes'])['success']);
    }

    public function testOrderOfCustomAndStandardWidgetsSurvivesReload(): void
    {
        $this->loginAs(self::ADMIN_ID);
        self::assertTrue($this->add(NotesStatWidget::class)['success']);
        foreach ([['NotesStatWidget', 'IndexUserWidget'], ['IndexUserWidget', 'NotesStatWidget']] as $order) {
            $result = $this->runAction('admin/ajax-widget/update-order', [], ['aliases' => json_encode($order)]);
            self::assertTrue($result['success']);
            $page = $this->runAction('admin/default/index');
            self::assertMatchesRegularExpression('/data-name="' . $order[0] . '".*data-name="' . $order[1] . '"/s', $page);
        }
    }

    public function testClassThatIsNotAWidgetIsNeverInstantiated(): void
    {
        $this->loginAs(self::ADMIN_ID);

        $result = $this->add(AdminUser::class);

        self::assertFalse($result['success']);
        self::assertSame(0, (int) AdminWidget::find()->where(['user_id' => self::ADMIN_ID])->count());
    }

    public function testOrdinaryUserAddsOnlyRegisteredWidgets(): void
    {
        $user = $this->createUser('ivan', ['accessAdmin']);
        $this->loginAs((int) $user->id);

        $result = $this->add(NotesStatWidget::class);

        self::assertFalse($result['success'], 'Виджет не зарегистрирован в админке: любой класс проекта так не подключить');
        self::assertSame(0, (int) AdminWidget::find()->where(['user_id' => $user->id])->count());
    }

    public function testSuperAdminAddsWidgetByClass(): void
    {
        $this->loginAs(self::ADMIN_ID);

        $result = $this->add(NotesStatWidget::class);

        self::assertTrue($result['success'], (string) ($result['message'] ?? ''));
        self::assertSame(1, (int) AdminWidget::find()->where(['user_id' => self::ADMIN_ID, 'published' => 1])->count());
    }

    public function testHiddenWidgetIsOfferedAndReturnsWithoutDuplicate(): void
    {
        $user = $this->createUser('ivan', ['accessAdmin', 'viewUsers']);
        $this->loginAs((int) $user->id);

        $hidden = $this->runAction('admin/ajax-widget/hide', [], ['alias' => 'IndexUserWidget']);
        self::assertTrue($hidden['success']);

        $page = $this->runAction('admin/default/index');
        self::assertIsString($page);
        self::assertStringNotContainsString('data-name="IndexUserWidget"', $page, 'Скрытый виджет остался на главной');
        self::assertStringContainsString('data-widget-class="' . ltrim(IndexUserWidget::class, '\\') . '"', $page, 'Скрытый виджет не предложен к возврату');
        self::assertStringContainsString('Пользователи', $page);

        $result = $this->add(IndexUserWidget::class);

        self::assertTrue($result['success'], (string) ($result['message'] ?? ''));
        self::assertStringContainsString('data-name="IndexUserWidget"', $result['html']);
        $rows = AdminWidget::find()->where(['user_id' => $user->id, 'alias' => 'IndexUserWidget'])->all();
        self::assertCount(1, $rows, 'Возврат виджета создал вторую запись');
        self::assertSame(1, (int) $rows[0]->published);
    }

    public function testWidgetAlreadyOnDashboardIsNotOffered(): void
    {
        $this->loginAs(self::ADMIN_ID);

        $page = $this->runAction('admin/default/index');

        self::assertIsString($page);
        self::assertStringNotContainsString('data-widget-class="' . ltrim(IndexUserWidget::class, '\\') . '"', $page);
    }

    public function testWidgetAddedTwiceStaysSingle(): void
    {
        $this->loginAs(self::ADMIN_ID);

        $this->add(NotesStatWidget::class);
        $this->add(NotesStatWidget::class);

        self::assertSame(1, (int) AdminWidget::find()->where(['user_id' => self::ADMIN_ID, 'alias' => 'NotesStatWidget'])->count());
    }

    /**
     * @return array<string, mixed>
     */
    private function add(string $class): array
    {
        $result = $this->runAction('admin/ajax-widget/add', [], ['class' => $class]);
        self::assertIsArray($result);

        return $result;
    }
}
