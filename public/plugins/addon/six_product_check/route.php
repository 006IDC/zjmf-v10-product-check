<?php
use app\http\middleware\CheckAdmin;
use app\http\middleware\ParamFilter;
use think\facade\Route;

Route::group(DIR_ADMIN.'/v1',static function () {
    foreach (['report','scan','schedule'] as $action) {
        $method=$action==='report'?'get':'post';
        Route::{$method}('six_product_check/'.$action,'\\addon\\six_product_check\\controller\\AdminController@'.$action)
            ->append(['_plugin'=>'six_product_check','_controller'=>'admin','_action'=>$action]);
    }
})->middleware([ParamFilter::class,CheckAdmin::class]);
return 1;
