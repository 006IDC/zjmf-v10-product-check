<?php
namespace addon\six_product_check\logic;

use app\admin\model\AuthModel;
use app\admin\model\PluginModel;

final class AdminAction
{
    /** Check the requested operation before reading or changing any inspection data. */
    public static function run(string $action, $request): array
    {
        try {
            $admin = get_admin_id();
            $id=filter_var(is_int($admin) || is_string($admin) ? $admin : '', FILTER_VALIDATE_INT);
            if ($id<=0) return ['status'=>401,'msg'=>'请先登录后台'];
            if (!(new PluginModel())->checkPlugin('SixProductCheck','addon')) {
                return ['status'=>404,'msg'=>'请确认插件已启用'];
            }
            if ($id!==1) {
                $required=['auth_product_management_view','auth_six_product_check_view'];
                if ($action!=='report') $required[]='auth_six_product_check_'.$action;
                if (array_diff($required,(new AuthModel())->adminAuthList()['auth'])) {
                    return ['status'=>404,'msg'=>'请检查商品列表及巡检操作权限'];
                }
            }
            if ($action==='report') $data=Reports::report();
            elseif ($action==='schedule') $data=Reports::schedule($request->param('hours'));
            elseif ($action==='scan') $data=Reports::step(['resume'=>$request->param('resume','')]);
            else throw new \InvalidArgumentException();
            return ['status'=>200,'msg'=>'操作成功','data'=>$data];
        } catch (\InvalidArgumentException $e) {
            $message='请检查请求参数后重试。';
            if ($action==='schedule') $message='请选择有效的巡检间隔';
            if ($action==='scan') $message='本轮巡检已停止或已被替换，请刷新报告后重试。';
            return ['status'=>400,'msg'=>$message];
        } catch (\Throwable $e) {
            return ['status'=>500,'msg'=>'操作失败，请检查设置及数据库后重试。上次完整报告保留。'];
        }
    }
}
