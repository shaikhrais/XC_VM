<?php
declare(strict_types=1);
require_once __DIR__.'/../../src/Domain/Cluster/NetworkAnalyticsReport.php';
use XcVm\Domain\Cluster\NetworkAnalyticsReport;
function check(bool $condition,string $name):void {
 if(!$condition)throw new RuntimeException($name);echo "PASS: $name\n";
}
function sample(string $node,int $at,int $egress,int $viewers,array $override=[]):array {
 return array_replace(['node'=>$node,'at'=>$at,'egressKbps'=>$egress,'ingressKbps'=>8000,
 'viewers'=>$viewers,'feeds'=>1,'online'=>true,'unsharedIngressEstimateKbps'=>$egress],$override);
}
$n=[['id'=>'Hamilton','uploadKbps'=>3000000],['id'=>'Toronto','uploadKbps'=>1000000],['id'=>'Cloud','uploadKbps'=>1000000]];
$s=[sample('Hamilton',80,800000,100),sample('Toronto',80,400000,50),sample('Cloud',80,400000,50),
 sample('Hamilton',100,2400000,300),sample('Toronto',100,800000,100),sample('Cloud',100,800000,100)];
$r=NetworkAnalyticsReport::generate($n,$s,105);
$c=$r['current'];$h=$r['historyStats'];
check($c['viewers']===500 && $c['egressKbps']===4000000,'current viewer and egress aggregation');
check($c['safeBudgetKbps']===4000000 && $c['utilizationPercent']===100.0,'safe budget utilization');
check($c['headroomKbps']===0 && $c['feeds']===3,'remaining headroom and source-feed count');
check($c['estimatedSavedIngressKbps']===3976000,'explicit estimated unshared ingress savings');
check(count($r['alerts'])===3 && $r['alerts'][0]['code']==='near-budget','near budget alerts');
check($h['peakEgressKbps']===4000000 && $h['peakViewers']===500,'historical peaks');
check($h['p95EgressKbps']===4000000 && $h['completeTimeSamples']===2,'nearest-rank p95');
$r=NetworkAnalyticsReport::generate($n,[$s[3],$s[4]],105);
check(!$r['current']['completeCoverage']&&$r['nodes'][2]['status']==='stale','missing samples explicitly stale');
check($r['nodes'][2]['egressKbps']===null&&$r['historyStats']['peakEgressKbps']===null,'missing data never counted as zero history');
$r=NetworkAnalyticsReport::generate($n,[$s[0],$s[4],$s[5]],120);
check($r['nodes'][0]['status']==='stale'&&$r['current']['viewers']===200,'exclude stale metrics from current totals');
$r=NetworkAnalyticsReport::generate($n,[sample('Hamilton',100,2500000,310),$s[4],sample('Cloud',100,0,0,['online'=>false])],105);
check($r['alerts'][0]['code']==='over-budget'&&$r['alerts'][0]['severity']==='critical','critical overload alert');
check($r['nodes'][2]['status']==='offline'&&!$r['current']['completeCoverage'],'offline distinguished from missing');
check($r['current']['estimatedSavedIngressKbps']===null,'suppression of incomplete estimate');
$bad=$s[3];unset($bad['unsharedIngressEstimateKbps']);
$r=NetworkAnalyticsReport::generate($n,[$bad,$s[4],$s[5]],105);
check($r['current']['estimatedSavedIngressKbps']===null,'do not invent missing sharing estimate');
foreach([[$s[3],$s[3]],[sample('Hamilton',999,1,1)],[sample('unknown',100,1,1)]] as $bad) {
 try{NetworkAnalyticsReport::generate($n,$bad,105);throw new RuntimeException('invalid input accepted');}
 catch(InvalidArgumentException){check(true,'invalid telemetry rejected');}
}
echo "17 analytics checks passed.\n";
