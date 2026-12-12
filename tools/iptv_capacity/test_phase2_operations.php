<?php
declare(strict_types=1);
require_once __DIR__.'/../../src/Domain/Cluster/StreamPlacementPlanner.php';
require_once __DIR__.'/../../src/Domain/Cluster/CentralRecoveryReadiness.php';
require_once __DIR__.'/../../src/Domain/Stream/ChannelAuthorizationPolicy.php';
use XcVm\Domain\Cluster\StreamPlacementPlanner;
use XcVm\Domain\Cluster\CentralRecoveryReadiness;
use XcVm\Domain\Stream\ChannelAuthorizationPolicy;

function check(bool $ok,string $label):void { if(!$ok) throw new RuntimeException($label); echo "PASS: $label\n"; }
$nodes=[
 ['id'=>'A','online'=>true,'uploadKbps'=>3000000,'downloadKbps'=>3000000,'egressKbps'=>2200000,'ingressKbps'=>20000],
 ['id'=>'B','online'=>true,'uploadKbps'=>1000000,'downloadKbps'=>1000000,'egressKbps'=>100000,'ingressKbps'=>10000],
 ['id'=>'C','online'=>false,'uploadKbps'=>1000000,'downloadKbps'=>1000000,'egressKbps'=>0,'ingressKbps'=>0],
];
$s=['id'=>'sports','viewers'=>40,'bitrateKbps'=>8000,'eligible'=>['A','B','C'],'runningOn'=>['A']];
$r=StreamPlacementPlanner::plan($nodes,[$s]);
check($r['plans'][0]['node']==='B','advises healthy node with egress headroom');
check($r['plans'][0]['additionalIngressKbps']===8000,'new replica costs one upstream feed');
$s['runningOn']=['B'];
check(StreamPlacementPlanner::plan($nodes,[$s])['plans'][0]['additionalIngressKbps']===0,'reuses shared upstream feed');
$s['eligible']=['A','C'];
check(StreamPlacementPlanner::plan($nodes,[$s])['plans'][0]['node']===null,'does not use unauthorized or offline node');
$s['eligible']=['B'];$s['viewers']=100;
check(StreamPlacementPlanner::plan($nodes,[$s])['plans'][0]['node']===null,'rejects forecast exceeding link budget');
$s['viewers']=40;$s['runningOn']=[];
$nodes[1]['ingressKbps']=795000;
check(StreamPlacementPlanner::plan($nodes,[$s])['plans'][0]['node']===null,'rejects insufficient ingest headroom');
$nodes[1]['ingressKbps']=10000;
$s2=array_replace($s,['id'=>'news','viewers'=>60]);
$r=StreamPlacementPlanner::plan($nodes,[$s,$s2]);
check($r['plans'][0]['stream']==='news'&&$r['plans'][1]['node']===null,'forecasts share available budget, largest first');

$e=['primaryUnreachable'=>true,'primaryFenced'=>true,'standbyHealthy'=>true,'backupVerified'=>true,
 'clusterIdentityVerified'=>true,'activationValid'=>true,'operatorApproved'=>true,'replicaLagSeconds'=>5,'backupAgeSeconds'=>300];
$r=CentralRecoveryReadiness::assess($e);
check($r['ready']&&!$r['automaticPromotion'],'recovery readiness is advisory only');
foreach (['primaryFenced','backupVerified','activationValid','operatorApproved','clusterIdentityVerified'] as $k) {
    check(!CentralRecoveryReadiness::assess(array_replace($e,[$k=>false]))['ready'],'recovery blocks without '.$k);
}
check(!CentralRecoveryReadiness::assess(array_replace($e,['replicaLagSeconds'=>31]))['ready'],'blocks stale replica');
check(!CentralRecoveryReadiness::assess(array_replace($e,['backupAgeSeconds'=>3601]))['ready'],'blocks outdated backup');
check(!CentralRecoveryReadiness::assess([])['ready'],'missing recovery evidence fails closed');

$rights=[['feed'=>'owned-hd','approved'=>true,'startsAt'=>10,'endsAt'=>100,'reference'=>'synthetic-rights-1','countries'=>['CA'],'nodes'=>['A','B']]];
check(ChannelAuthorizationPolicy::eligibleNodes('owned-hd','CA',20,['B','C'],$rights)===['B'],'rights intersect existing account access');
check(ChannelAuthorizationPolicy::eligibleNodes('owned-hd','US',20,['A'],$rights)===[],'unauthorized territory blocked');
check(ChannelAuthorizationPolicy::eligibleNodes('owned-hd','CA',100,['A'],$rights)===[],'rights expiry enforced');
check(ChannelAuthorizationPolicy::eligibleNodes('owned-hd','CA',9,['A'],$rights)===[],'rights not yet active');
check(ChannelAuthorizationPolicy::eligibleNodes('other','CA',20,['A'],$rights)===[],'different feed blocked');
check(ChannelAuthorizationPolicy::eligibleNodes('owned-hd','CA',20,['A'],[])===[],'missing records fail closed');
$rights[0]['approved']=false;
check(ChannelAuthorizationPolicy::eligibleNodes('owned-hd','CA',20,['A'],$rights)===[],'unapproved records fail closed');
echo "23 operations checks passed.\n";
