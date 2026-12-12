<?php
declare(strict_types=1);
require_once __DIR__.'/../../src/Domain/Cluster/RedisBandwidthReservationBudget.php';
use XcVm\Domain\Cluster\RedisBandwidthReservationBudget;
// Explicitly restricted to the disposable CI-owned loopback service.
if(getenv('IPTV_EXPLICIT_ISOLATED_REDIS_TEST')!=='1'||getenv('IPTV_TEST_REDIS_PORT')!=='16379')
 throw new RuntimeException('isolated CI Redis test not enabled');
$redis=new Redis();$redis->connect('127.0.0.1',16379,2);
$marker=getenv('IPTV_ISOLATED_REDIS_MARKER');
if(!is_string($marker)||strlen($marker)<24||$redis->get('xcvm:ci:owned-redis')!==$marker)
 throw new RuntimeException('not the disposable CI-owned Redis service');
$b=new RedisBandwidthReservationBudget($redis,'outage-'.bin2hex(random_bytes(6)));
$now=(int)$redis->time()[0];
$n=[['id'=>'A','uploadKbps'=>1000000,'egressKbps'=>0,'observedAt'=>$now,
 'online'=>true,'cpuPercent'=>10,'connections'=>0,'maxConnections'=>100,'feeds'=>[]]];
if($b->reserve('first','synthetic',8000,$n,['A'])===null)throw new RuntimeException('pre-outage reservation failed');
echo "PASS: pre-outage reservation\n";
$proc=proc_open(['redis-cli','-h','127.0.0.1','-p','16379','SHUTDOWN','NOSAVE'],[1=>['pipe','w'],2=>['pipe','w']],$pipes);
if(!is_resource($proc))throw new RuntimeException('test shutdown failed');
stream_get_contents($pipes[1]);stream_get_contents($pipes[2]);fclose($pipes[1]);fclose($pipes[2]);
if(proc_close($proc)!==0)throw new RuntimeException('test Redis shutdown failed');
try{
 $b->reserve('second','synthetic',8000,$n,['A']);
}catch(Throwable $error){
 echo "PASS: Redis outage surfaced; no unsafe local admission\n";
 exit(0);
}
throw new RuntimeException('Reservation unexpectedly succeeded with Redis unavailable');
