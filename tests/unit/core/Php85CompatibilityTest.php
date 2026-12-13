<?php

declare(strict_types=1);

namespace Mitisk\Yii2Admin\tests\unit\core;

use Mitisk\Yii2Admin\components\FileUploader;
use Mitisk\Yii2Admin\core\components\GetDetailViewHelper;
use Mitisk\Yii2Admin\core\components\GetGridColumnHelper;
use Mitisk\Yii2Admin\tests\TestCase;
use Yii;

final class Php85CompatibilityTest extends TestCase
{
    public function testHelpersAndSettingsPageDoNotEmitDeprecations(): void
    {
        $this->loginAs(self::ADMIN_ID);
        Yii::$app->set('user', Yii::$app->get('adminUser'));

        [$html, $deprecations] = $this->captureDeprecations(function (): mixed {
            new GetGridColumnHelper([], [], null);
            new GetDetailViewHelper([], null);

            return $this->runAction('admin/settings/index');
        });

        self::assertSame([], $deprecations);
        self::assertIsString($html);
        self::assertStringContainsString('<html', $html);
    }

    public function testUploaderValidationDoesNotEmitDeprecations(): void
    {
        $uploader = new FileUploader('file');
        $validate = new \ReflectionMethod(FileUploader::class, 'validate');

        [, $deprecations] = $this->captureDeprecations(
            static fn(): mixed => $validate->invoke($uploader)
        );

        self::assertSame([], $deprecations);
    }

    public function testImageResizeDoesNotEmitDeprecations(): void
    {
        if (!function_exists('imagecreatetruecolor')) {
            self::markTestSkipped('GD is not available');
        }

        $sourcePath = tempnam(sys_get_temp_dir(), 'yii2-admin-');
        self::assertIsString($sourcePath);
        $destinationPath = $sourcePath . '.png';
        $image = imagecreatetruecolor(2, 2);
        imagepng($image, $sourcePath);

        try {
            [$result, $deprecations] = $this->captureDeprecations(
                static fn(): mixed => FileUploader::resize($sourcePath, 1, 1, $destinationPath)
            );

            self::assertSame([], $deprecations);
            self::assertIsArray($result);
            self::assertSame(1.0, $result['width']);
            self::assertSame(1.0, $result['height']);
            self::assertSame([1, 1], array_slice(getimagesize($destinationPath), 0, 2));
        } finally {
            @unlink($sourcePath);
            @unlink($destinationPath);
        }
    }

    private function captureDeprecations(callable $callback): array
    {
        $deprecations = [];
        set_error_handler(
            static function (int $severity, string $message) use (&$deprecations): bool {
                $deprecations[] = $message;
                return true;
            },
            E_DEPRECATED
        );

        try {
            $result = $callback();
        } finally {
            restore_error_handler();
        }

        return [$result, $deprecations];
    }
}
