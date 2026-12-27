<?php
namespace addon\six_product_check\logic;

use think\facade\Db;

final class Reports
{
    const TABLE='addon_six_product_check';
    const BATCH=40;

    private static function table() { return Db::name(self::TABLE); }

    public static function install()
    {
        $name=self::table()->getTable();
        Db::execute("CREATE TABLE IF NOT EXISTS {$name} (
            id VARCHAR(48) PRIMARY KEY, generation VARCHAR(32) NOT NULL, body MEDIUMTEXT NOT NULL
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
        if (!self::table()->where('id','state')->find()) {
            self::table()->insert(['id'=>'state','generation'=>'state','body'=>json_encode([
                'hours'=>0,'finished'=>0,'active'=>'','building'=>'','cursor'=>0,'done'=>0,
                'touched'=>0,'source'=>'','lastSource'=>'','lastCount'=>0
            ])]);
        }
    }

    public static function uninstall()
    {
        $name=self::table()->getTable();
        Db::execute("DROP TABLE IF EXISTS {$name}");
    }

    private static function state(bool $write): array
    {
        $q=self::table()->where('id','state');
        if ($write) $q->lock(true);
        return json_decode($q->value('body'),true,512,JSON_THROW_ON_ERROR);
    }

    private static function save(array $state)
    {
        $state['revision']=($state['revision']??0)+1;
        self::table()->where('id','state')->update(['body'=>json_encode($state,JSON_THROW_ON_ERROR)]);
    }

    public static function schedule($hours)
    {
        if (!in_array($hours,[0,1,6,12,24,'0','1','6','12','24'],true)) {
            throw new \InvalidArgumentException('请选择有效的巡检间隔');
        }
        return Db::transaction(static function () use ($hours) {
            $state=self::state(true);
            $state['hours']=(int)$hours;
            if (!$hours) $state['failedAt']=0;
            if (!$hours && $state['building'] && $state['source']==='cron') {
                self::table()->where('generation',$state['building'])->delete();
                $state['building']='';
                $state['done']=0;
            }
            self::save($state);
            return ['hours'=>$state['hours']];
        });
    }

    // One bounded transaction per tick. Readers continue seeing the prior complete generation.
    public static function step(bool $cron=false, string $resume='', ?int &$revision=null): array
    {
        return Db::transaction(static function () use ($cron,$resume,&$revision) {
            $s=self::state(true);
            $revision=$s['revision']??0;
            $now=time();
            if ($cron && (!$s['hours'] || (!$s['building'] && $s['finished']+$s['hours']*3600>$now))) return [];
            if ($resume!=='' && $resume!==$s['building']) {
                if ($resume===$s['active']) return ['resume'=>'','done'=>$s['lastCount']];
                throw new \InvalidArgumentException('本轮巡检已停止或已被替换，请刷新报告后重试。');
            }
            if (!$s['building'] || (!$cron && !$resume && $s['touched']<$now-600)) {
                if ($s['building']) self::table()->where('generation',$s['building'])->delete();
                $s['building']=bin2hex(random_bytes(12));
                $s['source']=$cron?'cron':'manual';
                $s['cursor']=$s['done']=0;
            }
            $rows=Catalog::batch($s['cursor'],self::BATCH);
            if ($rows) {
                self::table()->insert(['id'=>$s['building'].'-'.$s['cursor'],'generation'=>$s['building'],
                    'body'=>json_encode($rows,JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR)]);
                $s['cursor']=end($rows)['id'];
                $s['done']+=count($rows);
            }
            $s['failedAt']=0;
            $s['touched']=$now;
            if (count($rows)<self::BATCH) {
                if ($s['active']) self::table()->where('generation',$s['active'])->delete();
                $s['finished']=$now;
                $s['lastSource']=$s['source'];
                $s['active']=$s['building'];
                $s['building']='';
                $s['lastCount']=$s['done'];
            }
            self::save($s);
            return ['resume'=>$s['building'],'done'=>$s['done']];
        });
    }

    // Called after rollback. Do not replace a newer successful run with a stale warning.
    public static function recordFailure(int $revision)
    {
        Db::transaction(static function () use ($revision) {
            $s=self::state(true);
            if (!$s['hours'] || ($s['revision']??0)!==$revision) return;
            $s['failedAt']=time();
            self::save($s);
        });
    }

    public static function report(): array
    {
        return Db::transaction(static function () {
            $s=self::state(true);
            $rows=[];
            if ($s['active']) {
                foreach (self::table()->where('generation',$s['active'])->column('body') as $part) {
                    foreach (json_decode($part,true,512,JSON_THROW_ON_ERROR) as $row) $rows[]=$row;
                }
            }
            if (count($rows)!==$s['lastCount']) throw new \RuntimeException('Incomplete report');
            return ['rows'=>$rows,'finished'=>$s['finished'],'hours'=>$s['hours'],'source'=>$s['lastSource'],
                    'failedAt'=>$s['failedAt']??0,'running'=>(bool)$s['building'],'done'=>$s['done']];
        });
    }
}
