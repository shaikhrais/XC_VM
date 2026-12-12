<?php
declare(strict_types=1);
namespace XcVm\Domain\Cluster;

/**
 * Aggregated, offline forecasts and operational planning. No automated
 * provisioning, billing, network calls, or per-viewer tracking.
 * @license AGPL-3.0-only
 */
final class OperationsInsights {
    /** Estimate same-UTC-hour peak from at least three distinct historical days. */
    public static function forecast(array $history,int $targetAt,int $safeBudgetKbps,int $minDays=3):array {
        if($targetAt<0||$safeBudgetKbps<1||$minDays<3)throw new \InvalidArgumentException('Invalid forecast settings');
        $targetDay=gmdate('Y-m-d',$targetAt);$hour=gmdate('H',$targetAt);
        $days=[];
        foreach($history as $sample){
            self::validateHistory($sample);
            if($sample['at']>=$targetAt||gmdate('Y-m-d',$sample['at'])===$targetDay||gmdate('H',$sample['at'])!==$hour)continue;
            $day=gmdate('Y-m-d',$sample['at']);
            $days[$day]=max($days[$day]??0,$sample['egressKbps']);
        }
        $values=array_values($days);sort($values,SORT_NUMERIC);
        $peak=count($values)>=$minDays?$values[(int)ceil(count($values)*.95)-1]:null;
        return ['targetAt'=>$targetAt,'method'=>'same UTC hour, p95 of daily peaks','daysObserved'=>count($days),
            'minimumDays'=>$minDays,'forecastKbps'=>$peak,'safeBudgetKbps'=>$safeBudgetKbps,
            'shortfallKbps'=>$peak===null?null:max(0,$peak-$safeBudgetKbps),
            'recommendation'=>$peak===null?'collect-more-data':($peak>$safeBudgetKbps?'review-additional-capacity':'monitor'),
            'automaticProvisioning'=>false];
    }

    /** Trapezoidal integration over adjacent synchronized observations only. */
    public static function estimateCost(array $history,int $maxGapSeconds,float $pricePerGB,string $currency='CAD'):array {
        if($maxGapSeconds<1||!is_finite($pricePerGB)||$pricePerGB<0||!preg_match('/^[A-Z]{3}$/D',$currency))throw new \InvalidArgumentException('Invalid cost settings');
        foreach($history as $s)self::validateHistory($s);
        usort($history,static fn($a,$b)=>$a['at']<=>$b['at']);
        $gb=0.0;$covered=0;$excluded=0;
        for($i=1;$i<count($history);$i++){
            $a=$history[$i-1];$b=$history[$i];$gap=$b['at']-$a['at'];
            if($gap===0)throw new \InvalidArgumentException('Duplicate cost sample timestamp');
            if($gap>$maxGapSeconds){$excluded+=$gap;continue;}
            $gb+=(($a['egressKbps']+$b['egressKbps'])/2)*1000*$gap/8/1000000000;
            $covered+=$gap;
        }
        return ['estimatedEgressGB'=>round($gb,6),'estimatedCost'=>round($gb*$pricePerGB,2),
            'currency'=>$currency,'pricePerGB'=>$pricePerGB,'coveredSeconds'=>$covered,
            'excludedGapSeconds'=>$excluded,'method'=>'trapezoidal payload-rate estimate; not an invoice'];
    }

    /** Quality-of-experience based on supplied interval counters; no fabricated data. */
    public static function quality(array $rows,int $minStarts=20,float $maxErrorPercent=5.0,float $maxBufferPercent=2.0):array {
        if($minStarts<1||!is_finite($maxErrorPercent)||!is_finite($maxBufferPercent)||$maxErrorPercent<0||$maxErrorPercent>100||$maxBufferPercent<0||$maxBufferPercent>100)throw new \InvalidArgumentException('Invalid quality thresholds');
        $out=[];$alerts=[];$seen=[];
        foreach($rows as $r){
            $id=$r['node']??null;
            if(!is_string($id)||$id===''||isset($seen[$id]))throw new \InvalidArgumentException('Invalid quality node');
            $seen[$id]=true;
            foreach(['starts','startFailures','playbackSeconds','bufferSeconds'] as $k)
                if(!is_int($r[$k]??null)||$r[$k]<0||$r[$k]>9000000000000)throw new \InvalidArgumentException('Invalid quality metric');
            if($r['startFailures']>$r['starts'])throw new \InvalidArgumentException('Failures exceed starts');
            $error=$r['starts']>0?round(100*$r['startFailures']/$r['starts'],2):null;
            $duration=$r['playbackSeconds']+$r['bufferSeconds'];
            $buffer=$duration>0?round(100*$r['bufferSeconds']/$duration,2):null;
            $sufficient=$r['starts']>=$minStarts;
            $out[]=['node'=>$id,'starts'=>$r['starts'],'startFailurePercent'=>$error,'bufferingPercent'=>$buffer,'sufficientStarts'=>$sufficient];
            if($sufficient&&$error!==null&&$error>$maxErrorPercent)$alerts[]=['node'=>$id,'code'=>'start-failure-rate'];
            if($sufficient&&$buffer!==null&&$buffer>$maxBufferPercent)$alerts[]=['node'=>$id,'code'=>'buffering-rate'];
        }
        return ['nodes'=>$out,'alerts'=>$alerts,'minStarts'=>$minStarts,'scope'=>'aggregated supplied interval counters'];
    }

    /** Bound retained aggregate observations; discard unrelated fields. */
    public static function retainHistory(array $history,int $now,int $retentionSeconds,int $maxSamples):array {
        if($now<0||$retentionSeconds<1||$maxSamples<1||$maxSamples>100000)throw new \InvalidArgumentException('Invalid retention limits');
        $kept=[];
        foreach($history as $s){
            self::validateHistory($s);
            if($s['at']>$now)throw new \InvalidArgumentException('Future history sample');
            if($now-$s['at']>$retentionSeconds)continue;
            $row=['at'=>$s['at'],'egressKbps'=>$s['egressKbps']];
            foreach(['ingressKbps','viewers'] as $k) {
                if(array_key_exists($k,$s)) {
                    if(!is_int($s[$k])||$s[$k]<0||$s[$k]>9000000000000)throw new \InvalidArgumentException('Invalid aggregate '.$k);
                    $row[$k]=$s[$k];
                }
            }
            if(isset($kept[$s['at']])&&$kept[$s['at']]!==$row)throw new \InvalidArgumentException('Conflicting aggregate sample');
            $kept[$s['at']]=$row;
        }
        ksort($kept,SORT_NUMERIC);
        return array_values(array_slice($kept,-$maxSamples,null,true));
    }

    private static function validateHistory(array $s):void {
        if(!is_int($s['at']??null)||$s['at']<0||!is_int($s['egressKbps']??null)||$s['egressKbps']<0||$s['egressKbps']>9000000000000)
            throw new \InvalidArgumentException('Invalid historical sample');
    }
}
