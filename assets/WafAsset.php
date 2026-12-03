<?php

declare(strict_types=1);

namespace Mitisk\Yii2Admin\assets;

/** Раздел «Защита». Исходники находятся в assets/src/admin/waf.*. */
final class WafAsset extends PackageAsset
{
    public $css = ['css/waf.min.css'];
    public $js = ['js/waf.min.js'];
    public $depends = [AppAsset::class];
}
