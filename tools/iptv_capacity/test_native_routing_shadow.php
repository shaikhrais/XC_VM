<?php
declare(strict_types=1);
if(getenv('IPTV_TEST_REDIS_PORT')!=='16379'||getenv('IPTV_EXPLICIT_ISOLATED_REDIS_TEST')!=='1')
 throw new RuntimeException('Isolated CI Redis required');
$dir=sys_get_temp_dir().'/iptv-shadow-'.bin2hex(random_bytes(8)).'/';mkdir($dir,0700);
define('CACHE_TMP_PATH',$dir);define('STREAMS_TMP_PATH',$dir);
require __DIR__.'/../../tests/bootstrap.php';
use XcVm\Streaming\Delivery\StreamRedirector;
use XcVm\Streaming\Balancer\ProxySelector;
use XcVm\Streaming\Routing\RoutingShadowObserver;
use XcVm\Domain\Cluster\NativeReservationStagingBridge;
use XcVm\Domain\Cluster\RedisBandwidthReservationBudget;
use XcVm\Infrastructure\Redis\RedisManager;
function check(bool $ok,string $label){if(!$ok)throw new RuntimeException($label);echo "PASS: $label\n";}
function server(int $type,int $now,int $mbps=1000):array{
 return ['enabled'=>1,'server_online'=>true,'server_type'=>$type,'timeshift_only'=>0,'total_clients'=>1000,
  'enable_geoip'=>0,'enable_isp'=>0,'network_guaranteed_speed'=>$mbps,'last_check_ago'=>$now,
  'watchdog'=>['bytes_sent'=>10000000,'cpu'=>10]];
}
function nativeRoute(array $servers,int $now,string $dir):array{
 file_put_contents($dir.'servers_capacity',json_encode([1=>['online_clients'=>10,'capacity'=>.1],2=>['online_clients'=>20,'capacity'=>.2]]));
 $streamData=['info'=>['direct_source'=>0,'direct_proxy'=>0],'servers'=>[]];
 foreach([1,2] as $id)$streamData['servers'][$id]=['pid'=>123,'on_demand'=>0,'stream_status'=>0,'to_analyze'=>0,'delay_available_at'=>$now-1,'bitrate'=>8000];
 file_put_contents($dir.'stream_5',igbinary_serialize($streamData));
 return StreamRedirector::redirectStream(true,['ondemand_balance_equal'=>1],$servers,5,'ts',null,'CA','','live',1);
}
function counters(Redis $r,int $when):array{
 $out=[];
 foreach(array_unique([intdiv($when,60),intdiv(time(),60)]) as $minute)
  foreach($r->hGetAll('xcvm:iptv:shadow:minute:'.$minute) as $k=>$v)$out[$k]=($out[$k]??0)+(int)$v;
 return $out;
}
$now=time();$control=new Redis();$control->connect('127.0.0.1',16379,2);
$observer=new Redis();$observer->connect('127.0.0.1',16379,2);
$ns='native-stage-'.bin2hex(random_bytes(6));
try{
 RedisManager::useConnector(static fn()=>$observer);
 check(RedisManager::ensureConnected(),'native Redis manager using disposable service');
 $servers=[1=>server(0,$now),2=>server(0,$now)];
 putenv('XCVM_IPTV_ROUTING_SHADOW');
 $first=nativeRoute($servers,$now,$dir);
 check($first['redirect_id']===1&&counters($control,$now)===[],'native route unchanged and no counters when disabled');
 putenv('XCVM_IPTV_ROUTING_SHADOW=1');putenv('XCVM_IPTV_ROUTING_SHADOW_SAMPLE=100');
 $second=nativeRoute($servers,$now,$dir);
 check($second===$first,'native selected origin and returned payload unchanged by shadow hook');
 check((counters($control,$now)['serving:fits']??0)===1,'actual native origin hook records aggregate capacity observation');
 $GLOBALS['rServers']=[3=>server(1,$now),4=>server(1,$now)];
 file_put_contents($dir.'proxy_capacity',json_encode([3=>['online_clients'=>10,'capacity'=>.1],4=>['online_clients'=>20,'capacity'=>.2]]));
 $proxy=ProxySelector::availableProxy([3,4],'CA');
 check($proxy===3&&(counters($control,$now)['proxy:unknown-bitrate']??0)===1,'native proxy selection unchanged and unknown bitrate not invented');
 check(RoutingShadowObserver::classify(array_replace($servers[1],['last_check_ago'=>$now-31]),8000,$now)==='stale','stale native telemetry excluded');
 check(RoutingShadowObserver::classify($servers[1],null,$now)==='unknown-bitrate','unknown bitrate excluded');
 $busy=array_replace($servers[1],['watchdog'=>['bytes_sent'=>99500000,'cpu'=>10]]);
 check(RoutingShadowObserver::classify($busy,8000,$now)==='projected-over-budget','projected budget alert from native bytes/sec units');
 $key='xcvm:iptv:shadow:minute:'.intdiv(time(),60);
 check($control->ttl($key)>0&&$control->ttl($key)<=86400,'shadow counters expire');
 // Separate staging reservation namespace; no playback tokens or routes.
 $budget=new RedisBandwidthReservationBudget($control,$ns);
 putenv('XCVM_IPTV_RESERVATION_STAGING');
 check(NativeReservationStagingBridge::reserveSelected($budget,'s1','feed',1,[1],$servers[1],['online_clients'=>10],8000)===null,'staging reservation disabled by default');
 putenv('XCVM_IPTV_RESERVATION_STAGING=1');
 check(NativeReservationStagingBridge::reserveSelected($budget,'s1','feed',1,[2],$servers[1],['online_clients'=>10],8000)===null,'native unauthorized candidate denied');
 $res=NativeReservationStagingBridge::reserveSelected($budget,'s1','feed',1,[1,2],$servers[1],['online_clients'=>10],8000);
 check($res['node']==='1'&&$budget->totals()['1']['kbps']===8000,'native snapshot converted to actual Redis reservation on selected node only');
 check(!NativeReservationStagingBridge::releaseAfterAccounting($budget,'s1',false)&&$budget->totals()['1']['kbps']===8000,'unconfirmed native accounting retains reservation');
 check(NativeReservationStagingBridge::releaseAfterAccounting($budget,'s1',true)&&$budget->totals()===[],'confirmed staging accounting releases reservation');
 RedisManager::closeInstance();
 check(nativeRoute($servers,$now,$dir)===$first,'native route unchanged when observational dependency is absent');
 echo "15 native routing and Redis staging checks passed.\n";
}finally{
 putenv('XCVM_IPTV_ROUTING_SHADOW');putenv('XCVM_IPTV_ROUTING_SHADOW_SAMPLE');putenv('XCVM_IPTV_RESERVATION_STAGING');
 RedisManager::closeInstance();RedisManager::useConnector(null);
 $control->del('xcvm:dryrun:bandwidth:{'.$ns.'}');
 foreach(array_unique([intdiv($now,60),intdiv(time(),60)]) as $m)$control->del('xcvm:iptv:shadow:minute:'.$m);
 $control->close();unset($GLOBALS['rServers']);
 foreach(glob($dir.'*')?:[] as $f)if(is_file($f))unlink($f);
 rmdir($dir);
}
