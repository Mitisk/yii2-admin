<?php

namespace Mitisk\Yii2Admin\assets;

final class RecordListAsset extends PackageAsset
{
    public $depends = [AppAsset::class];
    public $js = ['node_modules/sortablejs/Sortable.min.js', 'js/grid-selection.min.js'];
    public $css = ['css/record-list.min.css'];
}
