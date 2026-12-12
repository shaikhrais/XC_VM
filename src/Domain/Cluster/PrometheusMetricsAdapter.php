<?php
declare(strict_types=1);
namespace XcVm\Domain\Cluster;

/**
 * Converts a supplied XC_VM /metrics exposition into aggregate snapshots.
 * No network access, tokens, writes, or customer-level data.
 * @license AGPL-3.0-only
 */
final class PrometheusMetricsAdapter {
    private const METRICS=[
        'xcvm_server_online','xcvm_server_network_bytes_per_second',
        'xcvm_server_connections','xcvm_server_streams'
    ];

    public static function parse(string $text, array $nodeIds, int $at): array {
        if($at<0||strlen($text)>4*1024*1024||count($nodeIds)>128) throw new \InvalidArgumentException('Invalid metrics collection');
        $allowed=[];
        foreach($nodeIds as $id) {
            if(!is_string($id)||$id==='') throw new \InvalidArgumentException('Invalid node ID');
            $allowed[$id]=true;
        }
        $values=[];$warnings=[];$invalid=[];
        foreach(preg_split('/\r?\n/',$text) as $line) {
            $line=trim($line);
            if($line===''||str_starts_with($line,'#'))continue;
            if(!preg_match('/^([A-Za-z_:][A-Za-z0-9_:]*)\s*\{(.*)\}\s+([^\s]+)(?:\s+\d+)?$/D',$line,$m))continue;
            if(!in_array($m[1],self::METRICS,true))continue;
            $labels=self::labels($m[2]);
            $id=$labels['server']??null;
            if($id===null||!isset($allowed[$id]))continue;
            $field=match($m[1]) {
                'xcvm_server_online'=>'online',
                'xcvm_server_connections'=>'viewers',
                'xcvm_server_streams'=>($labels['state']??null)==='running'?'feeds':null,
                'xcvm_server_network_bytes_per_second'=>match($labels['direction']??null){'in'=>'ingressKbps','out'=>'egressKbps',default=>null},
                default=>null
            };
            if($field===null)continue;
            if(isset($values[$id][$field])||!is_numeric($m[3])||!is_finite((float)$m[3])||(float)$m[3]<0) {
                $invalid[$id]=true;continue;
            }
            $value=(float)$m[3];
            if($field==='online') {
                if($value!==0.0&&$value!==1.0){$invalid[$id]=true;continue;}
                $value=($value===1.0);
            }elseif($field==='ingressKbps'||$field==='egressKbps'){
                $value=round($value*8/1000);
                if($value>9000000000000){$invalid[$id]=true;continue;}
                $value=(int)$value;
            }else{
                if($value!==floor($value)||$value>9000000000000){$invalid[$id]=true;continue;}
                $value=(int)$value;
            }
            $values[$id][$field]=$value;
        }
        $samples=[];
        foreach($nodeIds as $id) {
            $r=$values[$id]??[];
            if(isset($invalid[$id])||!array_key_exists('online',$r)){
                $warnings[]=['node'=>$id,'code'=>'invalid-or-missing-status'];continue;
            }
            if($r['online']===false){
                // Offline is authoritative; zeros below are placeholders and
                // NetworkAnalyticsReport excludes the entire offline sample.
                $samples[]=['node'=>$id,'at'=>$at,'online'=>false,'viewers'=>0,'feeds'=>0,'ingressKbps'=>0,'egressKbps'=>0];
                continue;
            }
            if(count($r)!==5){$warnings[]=['node'=>$id,'code'=>'incomplete-metrics'];continue;}
            $samples[]=['node'=>$id,'at'=>$at]+$r;
        }
        return ['collectedAt'=>$at,'samples'=>$samples,'warnings'=>$warnings];
    }

    /** Parse Prometheus quoted label values without interpreting arbitrary code. */
    private static function labels(string $raw):array {
        $labels=[];$offset=0;$size=strlen($raw);
        $pattern=<<<'REGEX'
~\G\s*([A-Za-z_][A-Za-z0-9_]*)\s*=\s*"((?:[^"\\]|\\["\\n])*)"\s*(,|$)~
REGEX;
        while($offset<$size){
            if(!preg_match($pattern,$raw,$m,0,$offset))return [];
            if(isset($labels[$m[1]]))return [];
            $labels[$m[1]]=strtr($m[2],['\\n'=>"\n",'\\"'=>'"','\\\\'=>'\\']);
            $offset+=strlen($m[0]);
            if($m[3]===','&&$offset===$size)return [];
        }
        return $labels;
    }
}
