<?php
declare(strict_types=1);
namespace XcVm\Module\IptvOperations;
use XcVm\Domain\Cluster\{NetworkAnalyticsReport,PrometheusMetricsAdapter};

/**
 * Native-server aggregate metrics bridge. Requires explicitly configured
 * guaranteed link speeds; never guesses capacity from interface link speed.
 * @license AGPL-3.0-only
 */
final class NetworkOperationsBridge {
    public static function build(array $servers, string $metrics, int $now): array {
        $nodes=[];$meta=[];$rows=[];$warnings=[];$inventory=0;
        foreach($servers as $id=>$row) {
            if(!is_array($row)||empty($row['enabled']))continue;
            ++$inventory;
            $id=(string)$id;
            $name=is_string($row['server_name']??null)?substr($row['server_name'],0,200):$id;
            $role=(int)($row['server_type']??0)===1?'proxy':'serving';
            $meta[$id]=['name'=>$name,'role'=>$role];
            $speed=self::integer($row['network_guaranteed_speed']??null);
            if($speed===null||$speed<1||$speed>9000000000) {
                $warnings[]=['node'=>$id,'code'=>'unconfigured-guaranteed-upload'];continue;
            }
            if(count($nodes)>=128) {
                $warnings[]=['node'=>$id,'code'=>'inventory-limit'];continue;
            }
            $nodes[]=['id'=>$id,'uploadKbps'=>$speed*1000];
            $rows[$id]=$row;
        }
        $parsed=PrometheusMetricsAdapter::parse($metrics,array_column($nodes,'id'),$now);
        $samples=[];
        foreach($parsed['samples'] as $s) {
            $row=$rows[$s['node']];
            // Current native reachability is authoritative. For traffic, use
            // watchdog collection time rather than exposition-render time.
            if(empty($row['server_online'])||!$s['online']) {
                $s['online']=false;
                $samples[]=$s;
                continue;
            }
            $at=self::integer($row['last_check_ago']??null);
            if($at===null||$at<1||$at>$now) {
                $warnings[]=['node'=>$s['node'],'code'=>'missing-observation-time'];continue;
            }
            $s['at']=$at;
            $samples[]=$s;
        }
        $report=NetworkAnalyticsReport::generate($nodes,$samples,$now,30,80);
        $report['warnings']=array_merge($warnings,$parsed['warnings']);
        $report['inventoryCount']=$inventory;
        $report['metadata']=$meta;
        $report['current']['completeCoverage']=$report['current']['completeCoverage']
            && $inventory>0 && $inventory===count($nodes) && $report['warnings']===[];
        return $report;
    }
    private static function integer(mixed $v):?int {
        if(is_int($v))return $v>=0?$v:null;
        if(is_string($v)&&preg_match('/^[0-9]{1,12}$/D',$v))return (int)$v;
        return null;
    }
}
