<?php

namespace Mitisk\Yii2Admin\assets;

final class RecordFormAsset extends PackageAsset
{
    public $depends = [AppAsset::class];
    public $js = ['js/record-form.min.js'];
    public $css = ['css/record-form.min.css'];
}
