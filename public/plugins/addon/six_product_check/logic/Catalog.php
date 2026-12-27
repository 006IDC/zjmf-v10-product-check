<?php
namespace addon\six_product_check\logic;

use think\facade\Db;

/** Local snapshot only. No storefront requests, quotations, writes or vendor credentials. */
final class Catalog
{
    public static function batch(int $after, int $limit): array
    {
        $products=Db::name('product')->alias('p')
            ->leftJoin('product_group g','g.id=p.product_group_id')
            ->leftJoin('product_group f','f.id=g.parent_id')
            ->where('p.hidden',0)->where('p.product_id',0)->where('p.id','>',$after)
            ->field('p.id,p.name,p.stock_control,p.qty,p.price,p.pay_type,p.type,p.rel_id,p.natural_month_prepaid,g.hidden gh,f.hidden fh')
            ->order('p.id','asc')->limit($limit)->select()->toArray();
        if (!$products) return [];
        $ids=array_column($products,'id');
        $upstream=Db::name('upstream_product')->whereIn('product_id',$ids)->column('product_id');
        $rel=array_unique(array_column($products,'rel_id'));
        $servers=Db::name('server')->whereIn('id',$rel)->column('module','id');
        $groups=[];
        foreach (Db::name('server')->whereIn('server_group_id',array_filter($rel)?:[-1])
            ->field('server_group_id,module')->select() as $s) {
            $groups[$s['server_group_id']][$s['module']]=true;
        }
        $byModule=$rows=[];
        foreach ($products as $p) {
            $rid=$p['rel_id'];
            $modules=array_keys($groups[$rid]??[]);
            $p['group_hidden']=!empty($p['gh'])||!empty($p['fh']);
            $p['group_missing']=!isset($p['gh'],$p['fh']);
            $p['module']=$p['type']==='server_group' ? (count($modules)===1?$modules[0]:'') :
                ($p['type']==='server'?($servers[$rid]??''):'');
            if (in_array($p['id'],$upstream)) $p['module']='upstream';
            $byModule[$p['module']][]=$p;
        }
        foreach ($byModule as $module=>$members) {
            try {
                $facts=self::facts((string)$module,$members);
            } catch (\Throwable $e) {
                $facts=[];
            }
            foreach ($members as $p) {
                $info=$facts[$p['id']]??['missing'=>'未能读取模块配置，请检查安装版本、表结构和数据库连接。'];
                $rows[$p['id']]=Inspection::evaluate($p,$info);
            }
        }
        // Restore the cursor order after grouping. Each invocation reads at most one batch.
        ksort($rows,SORT_NUMERIC);
        return array_values($rows);
    }

    private static function facts(string $m, array $products): array
    {
        $ids=array_column($products,'id');
        if (!in_array($m,['mf_cloud','mf_dcim','idcsmart_common'],true)) {
            return array_fill_keys($ids,['missing'=>$m==='upstream'?'代理商品仅核对本地基础信息，未查询供应商。':
                ($m?'当前模块仅检查基础信息。':'未识别唯一的商品接口，请核对绑定关系。')]);
        }
        $common=$m==='idcsmart_common';
        if ($common) {
            $bound=array_flip(Db::name('module_idcsmart_common_product')->whereIn('product_id',$ids)->column('product_id'));
            $priced=array_flip(Db::name('module_idcsmart_common_pricing')->where('type','product')
                ->whereIn('rel_id',$ids)->column('rel_id'));
        }
        $facts=$recurring=[];
        foreach ($products as $p) {
            $id=$p['id'];
            if ($common && !isset($bound[$id])) {
                $facts[$id]=['unbound'=>true];
                continue;
            }
            $facts[$id]=['commonMissing'=>$common && !isset($priced[$id])];
            if (in_array($p['pay_type'],['free','onetime'],true)) continue;
            if (!in_array($p['pay_type'],['recurring_prepayment','recurring_postpaid'],true)) {
                $facts[$id]['missing']='该计费方式只完成基础检查。';
                continue;
            }
            $recurring[]=$id;
            $facts[$id]+=['cycles'=>0,'usable'=>false,'natural'=>(int)$p['natural_month_prepaid']===1];
        }
        if (!$recurring) return $facts;
        // V10 cartConfigoption requires price and positive ratio on the SAME enabled cycle.
        $table=$common?'module_idcsmart_common_custom_cycle':'module_'.$m.'_duration';
        $query=Db::name($table)->alias('d')->whereIn('d.product_id',$recurring)
            ->leftJoin('product_duration_ratio r','r.product_id=d.product_id AND r.duration_id=d.id AND r.ratio>0');
        $fields='d.id,d.product_id,r.ratio';
        if ($common) {
            $query->where('d.status',1)->leftJoin('module_idcsmart_common_custom_cycle_pricing c',
                "c.custom_cycle_id=d.id AND c.rel_id=d.product_id AND c.type='product' AND c.amount>=0");
            $fields.=',d.cycle_type,c.amount';
        }
        $seen=[];
        try {
            $cycles=$query->field($fields)->select();
        } catch (\Throwable $e) {
            foreach ($recurring as $id) {
                unset($facts[$id]['cycles'],$facts[$id]['usable']);
                $facts[$id]['missing']='无法读取付款周期，请检查模块配置和数据库。';
            }
            return $facts;
        }
        foreach ($cycles as $row) {
            $id=$row['product_id'];
            if ($common && (int)$row['cycle_type']!==(int)$facts[$id]['natural']) continue;
            if (!isset($seen[$id][$row['id']])) {
                $seen[$id][$row['id']]=true;
                $facts[$id]['cycles']++;
            }
            if (isset($row['ratio']) && (!$common || isset($row['amount']))) $facts[$id]['usable']=true;
        }
        return $facts;
    }
}
