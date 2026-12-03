<?php

declare(strict_types=1);

namespace Mitisk\Yii2Admin\tests\unit\pages;

use Mitisk\Yii2Admin\components\PageUrlRule;
use Mitisk\Yii2Admin\Module;
use Mitisk\Yii2Admin\tests\TestApp;
use Mitisk\Yii2Admin\widgets\ContentBlock;
use PHPUnit\Framework\TestCase;
use Yii;

final class ContentConfigurationTest extends TestCase
{
    protected function tearDown(): void
    {
        TestApp::destroy();
        parent::tearDown();
    }

    public function testContentCanBeDisabled(): void
    {
        TestApp::web(['enableContent' => false]);

        self::assertFalse(Yii::$app->has('blocks'));
        self::assertFalse(Yii::$app->has('pages'));
        self::assertFalse(Yii::$app->createController('admin/page/index'));
        self::assertFalse(Yii::$app->createController('admin/content-block/index'));
        self::assertCount(1, Module::getInstance()->getMigrationPaths());
        self::assertSame('&lt;Текст&gt;', ContentBlock::widget(['key' => 'test.block', 'default' => '<Текст>']));
        $this->assertPublicPagesAreNotRegistered();
    }

    public function testEditorsCanBeUsedWithoutPublicRoutes(): void
    {
        TestApp::web(['enablePublicPages' => false]);

        self::assertTrue(Yii::$app->has('blocks'));
        self::assertTrue(Yii::$app->has('pages'));
        self::assertFalse(Yii::$app->pages->getEnabled());
        $pageController = Yii::$app->createController('admin/page/index');
        $blockController = Yii::$app->createController('admin/content-block/index');
        self::assertIsArray($pageController);
        self::assertIsArray($blockController);
        self::assertFileExists($pageController[0]->getViewPath() . '/index.php');
        self::assertFileExists($blockController[0]->getViewPath() . '/index.php');
        self::assertCount(2, Module::getInstance()->getMigrationPaths());
        $this->assertPublicPagesAreNotRegistered();
    }

    private function assertPublicPagesAreNotRegistered(): void
    {
        self::assertArrayNotHasKey('page', Yii::$app->controllerMap);
        self::assertFalse(Yii::$app->createController('admin/front/page/view'));
        foreach (Yii::$app->urlManager->rules as $rule) {
            self::assertNotInstanceOf(PageUrlRule::class, $rule);
        }
    }
}
