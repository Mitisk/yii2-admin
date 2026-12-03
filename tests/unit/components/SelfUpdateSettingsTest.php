<?php

declare(strict_types=1);

namespace Mitisk\Yii2Admin\tests\unit\components;

use Mitisk\Yii2Admin\components\SelfUpdateService;
use Mitisk\Yii2Admin\models\Settings;
use Mitisk\Yii2Admin\tests\TestCase;
use Yii;

final class SelfUpdateSettingsTest extends TestCase
{
    public function testCgiBinaryIsNotUsedForConsoleCommands(): void
    {
        $path = Yii::getAlias('@runtime') . '/php-cgi-' . bin2hex(random_bytes(5))
            . (PHP_OS_FAMILY === 'Windows' ? '.exe' : '');
        self::assertTrue(copy(PHP_BINARY, $path));
        try {
            if (PHP_OS_FAMILY !== 'Windows') {
                chmod($path, 0755);
            }
            self::assertTrue(is_executable($path));
            Yii::$app->settings->set('GENERAL', 'php_path', $path);
            self::assertSame(PHP_BINARY, (new SelfUpdateService())->findPhp());
        } finally {
            unlink($path);
        }
    }

    public function testSuperAdminCanSeeAndSaveUpdatePaths(): void
    {
        $this->loginAs(self::ADMIN_ID);

        $html = $this->runAction('admin/settings/index');
        self::assertStringContainsString('Путь к PHP CLI', $html);
        self::assertStringContainsString('Путь к composer', $html);

        $paths = ['php_path' => '/opt/php/bin/php', 'composer_path' => '/opt/composer/composer.phar'];
        $form = [];
        foreach ($paths as $attribute => $path) {
            $setting = Settings::findOne(['model_name' => 'GENERAL', 'attribute' => $attribute]);
            $form[$setting->id] = $path;
        }
        $this->runAction('admin/settings/index', [], ['Settings' => $form]);

        foreach ($paths as $attribute => $path) {
            self::assertSame($path, Settings::findOne(['model_name' => 'GENERAL', 'attribute' => $attribute])->value);
        }
    }

    public function testAdminWithoutUpdateAccessCannotEditUpdatePaths(): void
    {
        $user = $this->createUser('settings-admin');
        $auth = Yii::$app->authManager;
        $auth->assign($auth->getRole('admin'), $user->id);
        $this->loginAs((int)$user->id);

        $path = Settings::findOne(['model_name' => 'GENERAL', 'attribute' => 'composer_path']);
        $html = $this->runAction('admin/settings/index');
        self::assertStringNotContainsString('Путь к composer', $html);

        $this->runAction('admin/settings/index', [], ['Settings' => [$path->id => '/opt/composer/composer.phar']]);

        self::assertSame($path->value, Settings::findOne($path->id)->value);
    }
}
