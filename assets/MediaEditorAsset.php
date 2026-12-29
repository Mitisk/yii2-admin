<?php

namespace Mitisk\Yii2Admin\assets;

final class MediaEditorAsset extends PackageAsset
{
    public $depends = [MediaLibraryAsset::class, FieldImageAsset::class];
    public $js = ['js/media-editor.min.js'];
    public $css = ['css/media-editor.min.css'];
}
