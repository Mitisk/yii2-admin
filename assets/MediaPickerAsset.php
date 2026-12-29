<?php

namespace Mitisk\Yii2Admin\assets;

final class MediaPickerAsset extends PackageAsset
{
    public $depends = [MediaLibraryAsset::class];
    public $js = ['js/media-picker.min.js'];
    public $css = ['css/media-picker.min.css'];
}
