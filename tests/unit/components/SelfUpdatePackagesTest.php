<?php

declare(strict_types=1);

namespace Mitisk\Yii2Admin\tests\unit\components;

use Mitisk\Yii2Admin\components\SelfUpdateService;
use Mitisk\Yii2Admin\tests\TestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use Yii;
use yii\helpers\FileHelper;

final class SelfUpdatePackagesTest extends TestCase
{
    public static function installations(): array
    {
        return [
            'без WAF' => [
                ['packages' => [['name' => 'mitisk/yii2-admin']], 'dev' => true],
                [],
                false,
            ],
            'WAF в production' => [
                ['packages' => [['name' => 'mitisk/yii2-lightweight-waf']], 'dev' => false],
                ['mitisk/yii2-lightweight-waf'],
                true,
            ],
            'WAF в старом формате installed.json' => [
                [['name' => 'mitisk/yii2-lightweight-waf']],
                ['mitisk/yii2-lightweight-waf'],
                false,
            ],
            'установлены WAF и контент' => [
                ['packages' => [
                    ['name' => 'mitisk/yii2-lightweight-waf'],
                    ['name' => 'mitisk/yii2-admin-content'],
                ], 'dev' => true],
                ['mitisk/yii2-lightweight-waf', 'mitisk/yii2-admin-content'],
                false,
            ],
            'предпросмотр с WAF' => [
                ['packages' => [
                    ['name' => 'mitisk/yii2-admin', 'version' => '1.8.8'],
                    ['name' => 'mitisk/yii2-lightweight-waf', 'version' => '2.2.0'],
                ], 'dev' => true],
                ['mitisk/yii2-lightweight-waf'],
                false,
                SelfUpdateService::MODE_PREVIEW,
            ],
            'первая установка пакета контента' => [
                ['packages' => [['name' => 'mitisk/yii2-admin']], 'dev' => true],
                ['mitisk/yii2-admin-content:^1.0'],
                false,
                SelfUpdateService::MODE_INSTALL_CONTENT,
            ],
            'установка контента в production с заданным ограничением' => [
                ['packages' => [['name' => 'mitisk/yii2-admin']], 'dev' => false],
                ['mitisk/yii2-admin-content:1.0.*'],
                true,
                SelfUpdateService::MODE_INSTALL_CONTENT,
                '1.0.*',
            ],
            'первая установка WAF' => [
                ['packages' => [['name' => 'mitisk/yii2-admin']], 'dev' => true],
                ['mitisk/yii2-lightweight-waf:^2.3'],
                false,
                SelfUpdateService::MODE_INSTALL_WAF,
            ],
            'установка SDK для S3' => [
                ['packages' => [['name' => SelfUpdateService::PACKAGE]], 'dev' => false],
                [SelfUpdateService::S3_PACKAGE . ':^3.0'],
                true,
                SelfUpdateService::MODE_INSTALL_S3,
            ],
            'установка OpenSpout для XLSX' => [
                ['packages' => [['name' => SelfUpdateService::PACKAGE]], 'dev' => true],
                [SelfUpdateService::XLSX_PACKAGE . ':^4.24.5 || ^5.0'],
                false,
                SelfUpdateService::MODE_INSTALL_XLSX,
            ],
            'обновление одной транзитивной зависимости' => [
                ['packages' => [['name' => 'psr/http-message']], 'dev' => true],
                ['psr/http-message'],
                false,
                SelfUpdateService::MODE_UPDATE_PACKAGE . 'psr/http-message',
            ],
            'обновление всех зависимостей в production' => [
                ['packages' => [['name' => SelfUpdateService::PACKAGE]], 'dev' => false],
                [],
                true,
                SelfUpdateService::MODE_UPDATE_ALL,
            ],
        ];
    }

    #[DataProvider('installations')]
    public function testComposerReceivesExpectedPackagesAndOptions(
        array $installed,
        array $extraPackages,
        bool $noDev,
        string $mode = SelfUpdateService::MODE_UPDATE,
        ?string $contentConstraint = null,
    ): void
    {
        $runtime = Yii::getAlias('@runtime');
        $vendor = Yii::getAlias('@vendor');
        $project = $runtime . '/update-project-' . bin2hex(random_bytes(6));
        FileHelper::createDirectory($project . '/vendor/composer');
        try {
            Yii::setAlias('@vendor', $project . '/vendor');
            Yii::setAlias('@runtime', $project . '/runtime');
            file_put_contents($project . '/vendor/composer/installed.json', json_encode($installed, JSON_THROW_ON_ERROR));
            if ($contentConstraint !== null) {
                file_put_contents($project . '/composer.json', json_encode([
                    'require' => [SelfUpdateService::CONTENT_PACKAGE => $contentConstraint],
                ], JSON_THROW_ON_ERROR));
            }
            file_put_contents($project . '/composer.phar', <<<'PHP'
                <?php
                file_put_contents("composer-args.json", json_encode(array_slice($argv, 1)));
                if (in_array('--dry-run', $argv, true)) {
                    echo "  - Upgrading mitisk/yii2-admin (1.8.8 => 1.8.9)\n";
                }
                if ($argv[1] === 'require') {
                    $package = explode(':', $argv[2], 2)[0];
                    $metadata = 'vendor/composer/installed.json';
                    $installed = json_decode(file_get_contents($metadata), true, flags: JSON_THROW_ON_ERROR);
                    $installed['packages'][] = ['name' => $package];
                    file_put_contents($metadata, json_encode($installed, JSON_THROW_ON_ERROR));
                }
                PHP);
            file_put_contents($project . '/yii', <<<'PHP'
                <?php
                file_put_contents("yii-args.json", json_encode(array_slice($argv, 1)));
                exit(is_file("fail-finish") ? 7 : 0);
                PHP);

            $service = new class extends SelfUpdateService {
                public function findComposer(): ?array
                {
                    return [PHP_BINARY, $this->getProjectRoot() . '/composer.phar'];
                }

                public function findPhp(): ?string
                {
                    return PHP_BINARY;
                }
            };

            $lines = [];
            $out = static function (string $line) use (&$lines): void { $lines[] = $line; };
            $install = str_starts_with($mode, 'install-');
            if ($install) {
                touch($project . '/fail-finish');
            }
            self::assertSame($install ? 7 : 0, $service->run($out, false, $mode));
            $expected = [$install ? 'require' : 'update'];
            if (in_array($mode, [SelfUpdateService::MODE_UPDATE, SelfUpdateService::MODE_PREVIEW], true)) {
                $expected[] = SelfUpdateService::PACKAGE;
            }
            $expected = array_merge($expected, $extraPackages, [
                '--with-dependencies', '--no-interaction', '--no-progress', '--prefer-dist', '--optimize-autoloader',
            ]);
            if ($noDev) {
                $expected[] = $install ? '--update-no-dev' : '--no-dev';
            }
            if ($mode === SelfUpdateService::MODE_PREVIEW) {
                array_push($expected, '--dry-run', '--no-scripts', '--no-ansi');
            }
            self::assertSame($expected, json_decode(file_get_contents($project . '/composer-args.json'), true, flags: JSON_THROW_ON_ERROR));
            if ($mode === SelfUpdateService::MODE_PREVIEW) {
                self::assertFileDoesNotExist($project . '/yii-args.json');
                self::assertContains('mitisk/yii2-admin: 1.8.8 → 1.8.9', $lines);
                self::assertContains('mitisk/yii2-lightweight-waf: 2.2.0 → 2.2.0', $lines);
                self::assertFalse($service->getState()['finish_pending']);
            } elseif ($install) {
                self::assertSame(['admin/update/finish'], json_decode(file_get_contents($project . '/yii-args.json'), true, flags: JSON_THROW_ON_ERROR));
                self::assertTrue($service->getState()['finish_pending']);
                unlink($project . '/fail-finish');
                unlink($project . '/composer-args.json');
                self::assertSame(0, $service->run($out, false, $mode));
                self::assertFileDoesNotExist($project . '/composer-args.json');
                self::assertFalse($service->getState()['finish_pending']);
                $package = explode(':', $extraPackages[0], 2)[0];
                self::assertArrayHasKey($package, $service->getInstalledVersions());
                if (in_array($package, [SelfUpdateService::WAF_PACKAGE, SelfUpdateService::CONTENT_PACKAGE], true)) {
                    self::assertContains($package, $service->getUpdatePackages());
                }
            } else {
                self::assertSame(['admin/update/finish'], json_decode(file_get_contents($project . '/yii-args.json'), true, flags: JSON_THROW_ON_ERROR));
                touch($project . '/fail-finish');
                self::assertSame(7, $service->run($out, false, $mode));
                self::assertTrue($service->getState()['finish_pending']);
                unlink($project . '/fail-finish');
                unlink($project . '/composer-args.json');
                self::assertSame(0, $service->run($out, false, SelfUpdateService::MODE_RETRY_FINISH));
                self::assertFileDoesNotExist($project . '/composer-args.json');
                self::assertFalse($service->getState()['finish_pending']);
            }
        } finally {
            Yii::setAlias('@vendor', $vendor);
            Yii::setAlias('@runtime', $runtime);
            FileHelper::removeDirectory($project);
        }
    }
}
