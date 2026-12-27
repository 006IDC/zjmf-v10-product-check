<?php
namespace addon\six_product_check\controller;

use app\admin\model\AuthModel;
use app\admin\model\PluginModel;
use app\event\controller\PluginAdminBaseController;
use addon\six_product_check\logic\Reports;

class AdminController extends PluginAdminBaseController
{
    private function respond(string $action)
    {
        try {
            $id=(int)get_admin_id();
            if ($id<=0 || !(new PluginModel())->checkPlugin('SixProductCheck','addon')) {
                return json(['status'=>403,'msg'=>'请确认已登录且插件已启用']);
            }
            if ($id!==1) {
                $required=['auth_product_management_view','auth_six_product_check_view'];
                if ($action!=='report') $required[]='auth_six_product_check_'.$action;
                if (array_diff($required,(new AuthModel())->adminAuthList()['auth'])) {
                    return json(['status'=>403,'msg'=>'请检查商品列表及巡检操作权限']);
                }
            }
            if ($action==='report') $data=Reports::report();
            elseif ($action==='schedule') $data=Reports::schedule($this->request->param('hours'));
            else $data=Reports::step(false,$this->request->param('resume',''));
            return json(['status'=>200,'msg'=>'操作成功','data'=>$data]);
        } catch (\InvalidArgumentException $e) {
            $message='请检查请求参数后重试。';
            if ($action==='schedule') $message='请选择有效的巡检间隔';
            if ($action==='scan') $message='本轮巡检已停止或已被替换，请刷新报告后重试。';
            return json(['status'=>400,'msg'=>$message]);
        } catch (\Throwable $e) {
            return json(['status'=>400,'msg'=>'操作失败，请检查设置及数据库后重试。上次完整报告保留。']);
        }
    }
    public function report() { return $this->respond('report'); }
    public function scan() { return $this->respond('scan'); }
    public function schedule() { return $this->respond('schedule'); }
}
