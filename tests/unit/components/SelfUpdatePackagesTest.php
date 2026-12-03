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
        ];
    }

    #[DataProvider('installations')]
    public function testUpdatePassesInstalledPackagesToComposer(array $installed, array $extraPackages, bool $noDev): void
    {
        $runtime = Yii::getAlias('@runtime');
        $vendor = Yii::getAlias('@vendor');
        $project = $runtime . '/update-project-' . bin2hex(random_bytes(6));
        FileHelper::createDirectory($project . '/vendor/composer');
        try {
            Yii::setAlias('@vendor', $project . '/vendor');
            Yii::setAlias('@runtime', $project . '/runtime');
            file_put_contents($project . '/vendor/composer/installed.json', json_encode($installed, JSON_THROW_ON_ERROR));
            file_put_contents($project . '/composer.phar', '<?php file_put_contents("composer-args.json", json_encode(array_slice($argv, 1)));');
            file_put_contents($project . '/yii', '<?php file_put_contents("yii-args.json", json_encode(array_slice($argv, 1)));');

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

            self::assertSame(0, $service->run(static function (string $line): void {}));
            $expected = array_merge(['update', 'mitisk/yii2-admin'], $extraPackages, [
                '--with-dependencies', '--no-interaction', '--no-progress', '--prefer-dist', '--optimize-autoloader',
            ]);
            if ($noDev) {
                $expected[] = '--no-dev';
            }
            self::assertSame($expected, json_decode(file_get_contents($project . '/composer-args.json'), true, flags: JSON_THROW_ON_ERROR));
            self::assertSame(['admin/update/finish'], json_decode(file_get_contents($project . '/yii-args.json'), true, flags: JSON_THROW_ON_ERROR));
        } finally {
            Yii::setAlias('@vendor', $vendor);
            Yii::setAlias('@runtime', $runtime);
            FileHelper::removeDirectory($project);
        }
    }
}
