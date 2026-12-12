<?php
declare(strict_types=1);
require_once __DIR__.'/../../src/Domain/Cluster/PrometheusMetricsAdapter.php';
require_once __DIR__.'/../../src/Domain/Cluster/OperationsInsights.php';
require_once __DIR__.'/../../src/Domain/Cluster/NetworkAnalyticsReport.php';
use XcVm\Domain\Cluster\PrometheusMetricsAdapter;
use XcVm\Domain\Cluster\OperationsInsights;
use XcVm\Domain\Cluster\NetworkAnalyticsReport;
function check(bool $ok,string $label):void{if(!$ok)throw new RuntimeException($label);echo "PASS: $label\n";}
$m=<<<'METRICS'
# HELP xcvm_server_online Online
xcvm_server_online{server="1",name="Hamilton, \"main\""} 1
xcvm_server_network_bytes_per_second{server="1",name="Hamilton",direction="in"} 1000000
xcvm_server_network_bytes_per_second{server="1",name="Hamilton",direction="out"} 150000000
xcvm_server_connections{server="1",name="Hamilton"} 150
xcvm_server_streams{server="1",name="Hamilton",state="running"} 10
xcvm_server_streams{server="1",state="down"} 1
xcvm_server_online{server="2",name="Toronto"} 0
xcvm_server_online{server="3",name="Cloud"} 1
xcvm_server_online{server="outside",name="Unconfigured"} 1
METRICS;
$r=PrometheusMetricsAdapter::parse($m,['1','2','3'],100);
check(count($r['samples'])===2,'parse online and offline node only');
check($r['samples'][0]['egressKbps']===1200000&&$r['samples'][0]['ingressKbps']===8000,'convert bytes/sec to Kbps');
check($r['samples'][0]['viewers']===150&&$r['samples'][0]['feeds']===10,'connection and running feed metrics');
check(!$r['samples'][1]['online'],'offline status retained');
check($r['warnings']===[['node'=>'3','code'=>'incomplete-metrics']],'missing metrics reported, not fabricated');
$a=NetworkAnalyticsReport::generate([['id'=>'1','uploadKbps'=>3000000],['id'=>'2','uploadKbps'=>1000000],['id'=>'3','uploadKbps'=>1000000]],$r['samples'],105);
check($a['current']['viewers']===150&&$a['nodes'][1]['status']==='offline'&&$a['nodes'][2]['status']==='stale','adapter integrates with analytics read model');
check(count(PrometheusMetricsAdapter::parse($m."\n".'xcvm_server_online{server="1"} 1',['1'],100)['samples'])===0,'duplicate metric rejected');
check(count(PrometheusMetricsAdapter::parse(str_replace('150000000','NaN',$m),['1'],100)['samples'])===0,'nonfinite metric rejected');

$target=strtotime('2026-12-10 20:00:00 UTC');
$history=[];
foreach([1=>1000000,2=>2000000,3=>4500000,4=>1200000] as $days=>$rate)$history[]=['at'=>$target-$days*86400,'egressKbps'=>$rate];
$history[]=['at'=>$target,'egressKbps'=>9000000]; // future/current is excluded
$f=OperationsInsights::forecast($history,$target,4000000);
check($f['forecastKbps']===4500000&&$f['daysObserved']===4,'same-hour daily peak p95');
check($f['shortfallKbps']===500000&&$f['recommendation']==='review-additional-capacity'&&!$f['automaticProvisioning'],'capacity shortfall advisory only');
check(OperationsInsights::forecast(array_slice($history,0,2),$target,4000000)['forecastKbps']===null,'insufficient days suppress forecast');
$c=OperationsInsights::estimateCost([['at'=>0,'egressKbps'=>800000],['at'=>10,'egressKbps'=>800000],['at'=>100,'egressKbps'=>800000]],20,.10);
check($c['estimatedEgressGB']===1.0&&$c['estimatedCost']===0.1,'decimal GB cost estimate');
check($c['coveredSeconds']===10&&$c['excludedGapSeconds']===90,'exclude unmeasured gaps');
$q=OperationsInsights::quality([['node'=>'A','starts'=>100,'startFailures'=>6,'playbackSeconds'=>970,'bufferSeconds'=>30],
 ['node'=>'B','starts'=>3,'startFailures'=>2,'playbackSeconds'=>10,'bufferSeconds'=>10],
 ['node'=>'C','starts'=>0,'startFailures'=>0,'playbackSeconds'=>0,'bufferSeconds'=>0]]);
check($q['nodes'][0]['startFailurePercent']===6.0&&$q['nodes'][0]['bufferingPercent']===3.0,'QoE ratios');
check(count($q['alerts'])===2&&$q['alerts'][0]['node']==='A','alerts not triggered by tiny samples');
check($q['nodes'][2]['startFailurePercent']===null&&$q['nodes'][2]['bufferingPercent']===null,'no observations means unknown QoE');
$ret=OperationsInsights::retainHistory([['at'=>10,'egressKbps'=>1],['at'=>90,'egressKbps'=>2,'unexpected'=>'discard'],
 ['at'=>95,'egressKbps'=>3],['at'=>95,'egressKbps'=>3],['at'=>99,'egressKbps'=>4]],100,20,2);
check($ret===[['at'=>95,'egressKbps'=>3],['at'=>99,'egressKbps'=>4]],'retention cutoff, dedupe and cap');
check(OperationsInsights::retainHistory([['at'=>95,'egressKbps'=>3,'unexpected'=>'discard']],100,20,2)===[['at'=>95,'egressKbps'=>3]],'extra nonaggregate data discarded');
echo "18 operations insights checks passed.\n";
