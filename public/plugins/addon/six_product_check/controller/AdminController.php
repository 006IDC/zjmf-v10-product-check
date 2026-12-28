<?php
namespace addon\six_product_check\controller;

use app\event\controller\PluginAdminBaseController;
use addon\six_product_check\logic\AdminAction;

class AdminController extends PluginAdminBaseController
{
    /** 读取最近一次完整报告和当前进度。 */
    public function report()
    {
        return json(AdminAction::run('report', $this->request));
    }

    /** 启动或继续一批商品巡检。 */
    public function scan()
    {
        return json(AdminAction::run('scan', $this->request));
    }

    /** 更新后台定时巡检间隔。 */
    public function schedule()
    {
        return json(AdminAction::run('schedule', $this->request));
    }
}
