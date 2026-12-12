<?php
declare(strict_types=1);
require_once __DIR__.'/../../src/Domain/Cluster/RedisBandwidthReservationBudget.php';
use XcVm\Domain\Cluster\RedisBandwidthReservationBudget;
$redis=new Redis();
$redis->connect('127.0.0.1',(int)(getenv('IPTV_TEST_REDIS_PORT')?:16379),2);
$namespace='adapter-'.bin2hex(random_bytes(8));
$b=new RedisBandwidthReservationBudget($redis,$namespace);
$now=$redis->time()[0];
$n=[['id'=>'node','uploadKbps'=>1000000,'egressKbps'=>792000,'observedAt'=>(int)$now,
 'online'=>true,'cpuPercent'=>10,'connections'=>0,'maxConnections'=>100,'feeds'=>['test-feed']]];
try {
    $r=$b->reserve('s','test-feed',8000,$n,['node']);
    if(($r['node']??null)!=='node'||$b->reserve('s2','test-feed',8000,$n,['node'])!==null||
       $b->reserve('s','test-feed',8000,$n,['node'])!==$r||
       $b->totals()['node']['kbps']!==8000||!$b->release('s')||$b->totals()!==[]) {
        throw new RuntimeException('Redis PHP adapter integration failed');
    }
    echo "PASS: PHP adapter integration with real Redis\n";
} finally {
    $redis->del('xcvm:dryrun:bandwidth:{'.$namespace.'}');
    $redis->close();
}
