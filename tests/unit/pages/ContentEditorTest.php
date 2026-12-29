<?php

declare(strict_types=1);

namespace Mitisk\Yii2Admin\tests\unit\pages;

use Mitisk\Yii2Admin\tests\TestCase;

final class ContentEditorTest extends TestCase
{
    public function testTheExistingEditorRoutesRenderTheModuleViewsAndAssets(): void
    {
        $this->loginAs(self::ADMIN_ID);

        $pageForm = $this->runAction('admin/page/create');
        self::assertIsString($pageForm);
        self::assertStringContainsString('page.min.js', $pageForm);
        self::assertStringContainsString('Текстовые блоки', $pageForm);

        $blockForm = $this->runAction('admin/content-block/create', ['type' => 'html']);
        self::assertIsString($blockForm);
        self::assertStringContainsString('content-block.min.js', $blockForm);
        self::assertStringContainsString('id="media-picker"', $blockForm);
    }
}
