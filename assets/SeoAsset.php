<?php

declare(strict_types=1);

namespace Mitisk\Yii2Admin\assets;

/** Список и редактор SEO-правил. */
final class SeoAsset extends PackageAsset
{
    public $css = ['css/seo-rule.min.css'];
    public $js = ['js/seo-rule.min.js'];
    public $depends = [AppAsset::class];
}
