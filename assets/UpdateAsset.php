<?php

declare(strict_types=1);

namespace Mitisk\Yii2Admin\assets;

/** Экран обновления админки. Исходники находятся в assets/src/admin/update.*. */
final class UpdateAsset extends PackageAsset
{
    public $css = ['css/update.min.css'];
    public $js = ['js/update.min.js'];
    public $depends = [AppAsset::class];
}
