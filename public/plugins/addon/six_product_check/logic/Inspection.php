<?php
namespace addon\six_product_check\logic;

final class Inspection
{
    public static function evaluate(array $p, array $facts): array
    {
        $issues = [];
        if (!empty($facts['unbound'])) {
            $issues[] = ['level'=>'block', 'title'=>'缺少通用商品配置', 'reason'=>'商品已指向通用模块，但未找到对应的模块商品记录。', 'fix'=>'核对商品与接口的绑定，恢复通用商品配置后在订购页复查。'];
        }
        if (isset($facts['cycles']) && !$facts['usable']) {
            $n = $facts['cycles'];
            if ($p['module']==='idcsmart_common') {
                $kind=!empty($facts['natural'])?'自然月':'普通';
                $reason=$n ? "已启用 {$n} 个{$kind}周期，但没有同一周期同时具备非负商品价格和正数周期比例。" : "当前计费设置下没有已启用的{$kind}周期。";
                $fix='核对自然月开关和对应周期，确保同一周期已启用、价格不低于零且比例大于零。保存后在订购页复查。';
            } else {
                $reason=$n ? "已设置 {$n} 个周期，但没有匹配的正数周期比例。" : '没有找到计费周期。';
                $fix='到商品的周期设置中核对时长、计费比例和对应价格，保存后在订购页复查。';
            }
            $issues[] = ['level'=>'block', 'title'=>'无可选付款周期', 'reason'=>$reason, 'fix'=>$fix];
        }
        if ($p['stock_control'] && $p['qty']<=0) {
            $issues[] = ['level'=>'block', 'title'=>'商品库存不足', 'reason'=>'已开启库存控制，剩余数量为 '.(int)$p['qty'].'。', 'fix'=>'确认可用资源后补充库存，代理商品先核实上游同步。'];
        }
        if (!empty($p['group_missing'])) {
            $issues[] = ['level'=>'warn', 'title'=>'商品分组不完整', 'reason'=>'未找到商品所属分组或其上级分组。', 'fix'=>'核对分组是否存在，并为商品选择有效的二级分组。'];
        } elseif (!empty($p['group_hidden'])) {
            $issues[] = ['level'=>'warn', 'title'=>'商品分组已隐藏', 'reason'=>'上级分组不可见，列表可能无法找到商品。', 'fix'=>'检查一级和二级分组是否按计划隐藏。'];
        }
        if (empty($p['pay_type'])) {
            $issues[] = ['level'=>'warn', 'title'=>'未设置付款方式', 'reason'=>'商品付款类型为空。', 'fix'=>'检查商品的计费方式和模块绑定。'];
        }
        if (isset($facts['missing'])) {
            $issues[] = ['level'=>'unknown', 'title'=>'模块未核实', 'reason'=>$facts['missing'], 'fix'=>'在对应模块核对实际选配、价格及库存，并用访客身份复查。'];
        }
        if (!empty($facts['commonMissing'])) {
            $issues[] = ['level'=>'warn', 'title'=>'未找到基础价格', 'reason'=>'未找到通用商品的基础价格记录，订购页可能无法加载。', 'fix'=>'检查商品定价配置并保存，在订购页确认价格和配置可正常加载。'];
        }
        if ($p['pay_type']!=='free' && (float)$p['price']<=0) {
            $issues[] = ['level'=>'warn', 'title'=>'展示价待确认', 'reason'=>'非免费商品的列表展示价为零或负数，配置项仍可能单独计价。', 'fix'=>'在订购页核对默认配置的实价，按需更新展示价。'];
        }
        $levels = array_column($issues,'level');
        $level = 'ok';
        foreach (['block','warn','unknown'] as $key) {
            if (in_array($key,$levels,true)) { $level=$key; break; }
        }
        $module=in_array($p['module'],['mf_cloud','mf_dcim','idcsmart_common','upstream',''],true)
            ? $p['module'] : 'other';
        return ['id'=>(int)$p['id'],'name'=>$p['name'],'module'=>$module,'level'=>$level,'issues'=>$issues];
    }
}
