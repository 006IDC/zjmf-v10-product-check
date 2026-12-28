<?php
namespace addon\six_product_check;

use addon\six_product_check\logic\Reports;

class SixProductCheck extends \app\common\lib\Plugin
{
    public $info=[
        'name'=>'SixProductCheck','title'=>'商品巡检','author'=>'006IDC','version'=>'1.0.0',
        'description'=>'检查商品库存、展示价格和模块配置，按商品给出复查建议。仅保存最近一次完整报告。卸载删除巡检记录和定时设置。'
    ];

    public function install()
    {
        if (PHP_VERSION_ID<70300) throw new \RuntimeException('请使用 PHP 7.3 或更高版本');
        Reports::install();
        return true;
    }

    public function upgrade() { return $this->install(); }
    public function uninstall() { Reports::uninstall(); return true; }

    public function minuteCron($param=[])
    {
        $revision=null;
        try {
            if ((new \app\admin\model\PluginModel())->checkPlugin('SixProductCheck','addon')) {
                Reports::step(['cron'=>true],$revision);
            }
        } catch (\Throwable $e) {
            error_log('SixProductCheck: scheduled inspection failed');
            try {
                if ($revision!==null) Reports::recordFailure($revision);
            } catch (\Throwable $ignored) {
                // A storage outage must not interrupt other plugins on the same V10 tick.
                error_log('SixProductCheck: could not persist failure status');
            }
        }
    }
}
