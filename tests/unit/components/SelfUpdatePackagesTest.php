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
        ];
    }

    #[DataProvider('installations')]
    public function testUpdatePassesInstalledPackagesToComposer(
        array $installed,
        array $extraPackages,
        bool $noDev,
        string $mode = SelfUpdateService::MODE_UPDATE,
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
            file_put_contents($project . '/composer.phar', <<<'PHP'
                <?php
                file_put_contents("composer-args.json", json_encode(array_slice($argv, 1)));
                if (in_array('--dry-run', $argv, true)) {
                    echo "  - Upgrading mitisk/yii2-admin (1.8.8 => 1.8.9)\n";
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
            self::assertSame(0, $service->run($out, false, $mode));
            $expected = array_merge(['update', 'mitisk/yii2-admin'], $extraPackages, [
                '--with-dependencies', '--no-interaction', '--no-progress', '--prefer-dist', '--optimize-autoloader',
            ]);
            if ($noDev) {
                $expected[] = '--no-dev';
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
            } else {
                self::assertSame(['admin/update/finish'], json_decode(file_get_contents($project . '/yii-args.json'), true, flags: JSON_THROW_ON_ERROR));
                touch($project . '/fail-finish');
                self::assertSame(7, $service->run($out));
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
