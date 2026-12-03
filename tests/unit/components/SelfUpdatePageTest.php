<?php

declare(strict_types=1);

namespace Mitisk\Yii2Admin\tests\unit\components;

use Mitisk\Yii2Admin\components\SelfUpdateService;
use Mitisk\Yii2Admin\tests\TestCase;
use Yii;

final class SelfUpdatePageTest extends TestCase
{
    public function testPageShowsBlockedChecksAndOffersToRetryPostProcessing(): void
    {
        $this->loginAs(self::ADMIN_ID);
        Yii::$app->cache->set('admin_latest_release', '2.1.0');
        $service = new class extends SelfUpdateService {
            public function getInstalledVersions(): array
            {
                return ['mitisk/yii2-admin' => 'v1.8.9', 'mitisk/yii2-lightweight-waf' => 'v2.3'];
            }

            public function getConstraint(): ?string
            {
                return '^1.8';
            }

            public function findPhp(): ?string
            {
                return '/tools/php with spaces/php';
            }

            public function checkBackground(): array
            {
                return [
                    ['key' => 'writable', 'ok' => false, 'label' => 'Права на запись', 'hint' => 'Недоступен composer.lock'],
                    ['key' => 'php', 'ok' => true, 'label' => 'PHP CLI найден', 'hint' => ''],
                ];
            }

            public function readLog(int $maxBytes = 200000): string
            {
                return 'Миграция завершилась с ошибкой <script>';
            }
        };
        $service->saveState(['status' => SelfUpdateService::STATUS_FAILED, 'finish_pending' => true, 'exit_code' => 7]);
        Yii::$container->setSingleton(SelfUpdateService::class, $service);
        try {
            $html = (string)$this->runAction('admin/default/update');
            self::assertStringContainsString('mitisk/yii2-lightweight-waf', $html);
            self::assertStringContainsString('Для релиза v2.1.0 нужно изменить ограничение', $html);
            self::assertStringContainsString('Недоступен composer.lock', $html);
            self::assertStringContainsString('Миграция завершилась с ошибкой &lt;script&gt;', $html);
            self::assertMatchesRegularExpression('/<button(?=[^>]*\bdisabled\b)(?=[^>]*data-update-mode="update")[^>]*>/', $html);
            self::assertStringContainsString('data-update-mode="preview" data-available="1"', $html);
            self::assertMatchesRegularExpression('/<button(?=[^>]*data-update-mode="retry-finish")(?=[^>]*data-available="1")(?![^>]*\bhidden\b)[^>]*>/', $html);
            self::assertStringContainsString('--mode=retry-finish', $html);
            self::assertStringContainsString('Команда установки', $html);
            self::assertStringContainsString('--mode=install-content', $html);
        } finally {
            Yii::$container->clear(SelfUpdateService::class);
        }
    }

    public function testContentCardOffersInstallationUntilPackageIsInstalled(): void
    {
        $this->loginAs(self::ADMIN_ID);
        Yii::$app->cache->set('admin_latest_release', '1.9.0');
        $service = new class extends SelfUpdateService {
            public bool $installed = false;

            public function getInstalledVersions(): array
            {
                return $this->installed ? [self::CONTENT_PACKAGE => 'v1.0.0'] : [];
            }

            public function checkBackground(): array
            {
                return [];
            }
        };
        Yii::$container->setSingleton(SelfUpdateService::class, $service);
        try {
            $html = (string)$this->runAction('admin/default/update');
            self::assertStringContainsString('Страницы и текстовые блоки', $html);
            self::assertStringContainsString('data-update-mode="install-content" data-available="1"', $html);

            $service->installed = true;
            $html = (string)$this->runAction('admin/default/update');
            self::assertStringContainsString('Пакет установлен', $html);
            self::assertStringContainsString('mitisk/yii2-admin-content', $html);
            self::assertStringNotContainsString('data-update-mode="install-content"', $html);
            self::assertStringNotContainsString('--mode=install-content', $html);
        } finally {
            Yii::$container->clear(SelfUpdateService::class);
        }
    }
}
