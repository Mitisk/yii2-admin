<?php

namespace Mitisk\Yii2Admin\assets;

final class MediaLibraryAsset extends PackageAsset
{
    public $depends = [AppAsset::class];
    public $js = ['js/media-library.min.js'];
    public $css = ['css/media-library.min.css'];
}
