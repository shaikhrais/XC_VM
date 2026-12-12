<?php
declare(strict_types=1);
namespace XcVm\Domain\Cluster;

/**
 * Read-only analytics over supplied, aggregated metrics. No subscriber IDs,
 * endpoints, Redis writes, or live routing. Rates are integer decimal Kbps.
 * @license AGPL-3.0-only
 */
final class NetworkAnalyticsReport {
    public static function generate(array $nodes, array $samples, int $now,
                                    int $maxAge=30, int $usablePercent=80): array {
        if ($now<0||$maxAge<1||$usablePercent<1||$usablePercent>100||count($nodes)>128||count($samples)>100000) throw new \InvalidArgumentException('Invalid report parameters');
        $configured=[];
        foreach($nodes as $n) {
            if(!is_array($n)||!is_string($n['id']??null)||$n['id']===''||isset($configured[$n['id']])||
                !is_int($n['uploadKbps']??null)||$n['uploadKbps']<1||$n['uploadKbps']>9000000000000)
                throw new \InvalidArgumentException('Invalid node configuration');
            $configured[$n['id']]=$n;
        }
        $latest=[];$groups=[];
        foreach($samples as $s) {
            if(!is_array($s)||!is_string($s['node']??null)||!isset($configured[$s['node']])||
               !is_int($s['at']??null)||$s['at']<0||$s['at']>$now||!is_bool($s['online']??null))
                throw new \InvalidArgumentException('Invalid sample identity or timestamp');
            foreach(['ingressKbps','egressKbps','viewers','feeds'] as $k) {
                if(!is_int($s[$k]??null)||$s[$k]<0||$s[$k]>9000000000000)
                    throw new \InvalidArgumentException('Invalid aggregated metric: '.$k);
            }
            if(isset($groups[$s['at']][$s['node']])) throw new \InvalidArgumentException('Duplicate node/time sample');
            if(array_key_exists('unsharedIngressEstimateKbps',$s)&&
               (!is_int($s['unsharedIngressEstimateKbps'])||$s['unsharedIngressEstimateKbps']<0||$s['unsharedIngressEstimateKbps']>9000000000000))
                throw new \InvalidArgumentException('Invalid unshared-ingress estimate');
            $groups[$s['at']][$s['node']]=$s;
            if(!isset($latest[$s['node']])||$latest[$s['node']]['at']<$s['at']) $latest[$s['node']]=$s;
        }
        $rows=[];$alerts=[];$current=['onlineNodes'=>0,'configuredNodes'=>count($nodes),
            'viewers'=>0,'egressKbps'=>0,'ingressKbps'=>0,'safeBudgetKbps'=>0,'feeds'=>0,
            'headroomKbps'=>0,'completeCoverage'=>true,'estimatedSavedIngressKbps'=>null];
        $estimated=0;$estCoverage=true;
        foreach($configured as $n) {
            $id=$n['id'];$s=$latest[$id]??null;
            $budget=intdiv($n['uploadKbps']*$usablePercent,100);
            $status=$s===null||$now-$s['at']>$maxAge?'stale':($s['online']?'online':'offline');
            $row=['id'=>$id,'status'=>$status,'observedAt'=>$s['at']??null,'safeBudgetKbps'=>$budget,
                  'egressKbps'=>null,'ingressKbps'=>null,'viewers'=>null,'feeds'=>null,
                  'utilizationPercent'=>null,'headroomKbps'=>null,'estimatedSavedIngressKbps'=>null];
            if($status!=='online') {
                $current['completeCoverage']=false;
                $estCoverage=false;
                $alerts[]=['node'=>$id,'severity'=>'warning','code'=>$status];
            } else {
                foreach(['egressKbps','ingressKbps','viewers','feeds'] as $k) {
                    $row[$k]=$s[$k];$current[$k]+=$s[$k];
                }
                $row['utilizationPercent']=round($s['egressKbps']*100/max(1,$budget),2);
                $row['headroomKbps']=max(0,$budget-$s['egressKbps']);
                $current['headroomKbps']+=$row['headroomKbps'];
                $current['safeBudgetKbps']+=$budget;
                ++$current['onlineNodes'];
                if(isset($s['unsharedIngressEstimateKbps'])) {
                    $row['estimatedSavedIngressKbps']=max(0,$s['unsharedIngressEstimateKbps']-$s['ingressKbps']);
                    $estimated+=$row['estimatedSavedIngressKbps'];
                } else $estCoverage=false;
                if($s['egressKbps']>$budget) $alerts[]=['node'=>$id,'severity'=>'critical','code'=>'over-budget'];
                elseif($row['utilizationPercent']>=90) $alerts[]=['node'=>$id,'severity'=>'warning','code'=>'near-budget'];
            }
            $rows[]=$row;
        }
        if($estCoverage&&$current['onlineNodes']>0) $current['estimatedSavedIngressKbps']=$estimated;
        $current['utilizationPercent']=$current['safeBudgetKbps']>0?round($current['egressKbps']*100/$current['safeBudgetKbps'],2):null;
        ksort($groups,SORT_NUMERIC);
        $history=[];
        foreach($groups as $at=>$group) {
            // Do not silently treat missing/offline measurements as zero.
            if(count($group)!==count($configured)||count($configured)===0) continue;
            $egress=0;$ingress=0;$viewers=0;$complete=true;
            foreach($group as $s) {
                if(!$s['online']) {$complete=false;break;}
                $egress+=$s['egressKbps'];$ingress+=$s['ingressKbps'];$viewers+=$s['viewers'];
            }
            if($complete) $history[]=['at'=>(int)$at,'egressKbps'=>$egress,'ingressKbps'=>$ingress,'viewers'=>$viewers];
        }
        $rates=array_column($history,'egressKbps');sort($rates,SORT_NUMERIC);
        $stats=['completeTimeSamples'=>count($history),'totalObservedTimeSamples'=>count($groups),
            'peakEgressKbps'=>$rates?max($rates):null,
            'p95EgressKbps'=>$rates?$rates[(int)ceil(count($rates)*.95)-1]:null,
            'peakViewers'=>$history?max(array_column($history,'viewers')):null];
        return ['generatedAt'=>$now,'current'=>$current,'nodes'=>$rows,'history'=>$history,'historyStats'=>$stats,'alerts'=>$alerts];
    }
}
