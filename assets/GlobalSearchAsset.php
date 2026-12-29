<?php

namespace Mitisk\Yii2Admin\assets;

final class GlobalSearchAsset extends PackageAsset
{
    public $depends = [AppAsset::class];
    public $js = ['js/global-search.min.js'];
    public $css = ['css/global-search.min.css'];
}
