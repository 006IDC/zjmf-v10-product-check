<?php
$controller='addon\six_product_check\controller\AdminController::';
return [[
    'title'=>'auth_six_product_check_group','url'=>'','parent'=>'','description'=>'商品巡检',
    'child'=>[
        ['title'=>'auth_six_product_check_view','url'=>'index','description'=>'查看巡检报告','auth_rule'=>[$controller.'report']],
        ['title'=>'auth_six_product_check_scan','url'=>'','description'=>'执行商品巡检','auth_rule'=>[$controller.'scan']],
        ['title'=>'auth_six_product_check_schedule','url'=>'','description'=>'调整定时巡检','auth_rule'=>[$controller.'schedule']],
    ],
]];
