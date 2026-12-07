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

    public function testAddonCardsOfferInstallationUntilPackagesAreInstalled(): void
    {
        $this->loginAs(self::ADMIN_ID);
        Yii::$app->cache->set('admin_latest_release', '1.9.0');
        $service = new class extends SelfUpdateService {
            public bool $installed = false;

            public function getInstalledVersions(): array
            {
                return $this->installed
                    ? [self::CONTENT_PACKAGE => 'v1.0.0', self::WAF_PACKAGE => 'v2.3.1']
                    : [];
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
            self::assertStringContainsString('Защита сайта (WAF)', $html);
            self::assertStringContainsString('data-update-mode="install-waf" data-available="1"', $html);
            self::assertStringContainsString('--mode=install-waf', $html);
            self::assertStringNotContainsString('id="update-guide-install-waf"', $html);

            $service->installed = true;
            $html = (string)$this->runAction('admin/default/update');
            self::assertStringContainsString('Пакет установлен', $html);
            self::assertStringContainsString('mitisk/yii2-admin-content', $html);
            self::assertStringNotContainsString('data-update-mode="install-content"', $html);
            self::assertStringNotContainsString('--mode=install-content', $html);
            self::assertStringContainsString('mitisk/yii2-lightweight-waf', $html);
            self::assertStringContainsString('<code>web/index.php</code>', $html);
            self::assertStringNotContainsString('data-update-mode="install-waf"', $html);
            self::assertStringNotContainsString('--mode=install-waf', $html);
            self::assertStringContainsString('id="update-guide-install-waf"', $html);
            self::assertStringContainsString('data-update-copy="update-waf-bootstrap"', $html);
            self::assertStringContainsString('LightweightWaf::run([', $html);
            self::assertStringContainsString('id="update-guide-install-content"', $html);
            self::assertStringContainsString("'enablePublicPages' =&gt; false", $html);
        } finally {
            Yii::$container->clear(SelfUpdateService::class);
        }
    }

    public function testComponentsShowInstallActionsAndInstalledPackageVersions(): void
    {
        $this->loginAs(self::ADMIN_ID);
        $service = new class extends SelfUpdateService {
            public bool $s3Installed = false;

            public function getInstalledVersions(): array
            {
                return ['psr/http-message' => '2.0'] + ($this->s3Installed ? [self::S3_PACKAGE => '3.350.0'] : []);
            }

            public function checkBackground(): array
            {
                return [];
            }
        };
        Yii::$container->setSingleton(SelfUpdateService::class, $service);
        try {
            $html = (string)$this->runAction('admin/components/index');
            self::assertStringContainsString('data-update-mode="install-waf"', $html);
            self::assertStringContainsString('data-update-mode="install-content"', $html);
            self::assertStringContainsString('data-update-mode="install-s3"', $html);
            self::assertStringContainsString('data-update-mode="install-xlsx"', $html);
            self::assertStringContainsString('data-update-mode="update-all"', $html);
            self::assertStringContainsString('data-update-mode="update-package:psr/http-message"', $html);
            self::assertStringContainsString('data-package-row="psr/http-message 2.0"', $html);

            $service->s3Installed = true;
            $html = (string)$this->runAction('admin/components/index');
            self::assertStringContainsString('tab=FILE_STORAGE', $html);
            self::assertStringContainsString('data-update-mode="update-package:aws/aws-sdk-php"', $html);
            self::assertStringNotContainsString('data-update-mode="install-s3"', $html);
        } finally {
            Yii::$container->clear(SelfUpdateService::class);
        }
    }

    public function testStartRejectsUnknownDependencyAndComposerOptions(): void
    {
        $this->loginAs(self::ADMIN_ID);

        foreach ([
            'update-package:unknown/not-installed' => 'отсутствует среди установленных зависимостей',
            'update-package:psr/http-message:*' => 'Неизвестный режим обновления',
            'update-package:--no-scripts' => 'Неизвестный режим обновления',
        ] as $mode => $message) {
            $result = $this->runAction('admin/default/update-start', post: ['mode' => $mode]);
            self::assertFalse($result['success']);
            self::assertStringContainsString($message, $result['message']);
        }
    }
}
