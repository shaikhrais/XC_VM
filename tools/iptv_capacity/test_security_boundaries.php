<?php
declare(strict_types=1);
foreach(['BandwidthReservationBudget','RedisBandwidthReservationBudget','NetworkAnalyticsReport','PrometheusMetricsAdapter','StreamPlacementPlanner','CentralRecoveryReadiness'] as $c)
 require_once __DIR__.'/../../src/Domain/Cluster/'.$c.'.php';
foreach(['SandboxSubscriptionLedger','SandboxWebhookVerifier','SandboxBusinessStore'] as $c)
 require_once __DIR__.'/../../src/Domain/Billing/'.$c.'.php';
require_once __DIR__.'/../../src/Domain/Stream/ChannelAuthorizationPolicy.php';
use XcVm\Domain\Cluster\{BandwidthReservationBudget,RedisBandwidthReservationBudget,NetworkAnalyticsReport,PrometheusMetricsAdapter,StreamPlacementPlanner,CentralRecoveryReadiness};
use XcVm\Domain\Billing\{SandboxSubscriptionLedger,SandboxWebhookVerifier,SandboxBusinessStore};
use XcVm\Domain\Stream\ChannelAuthorizationPolicy;
function check(bool $ok,string $label){if(!$ok)throw new RuntimeException($label);echo "PASS: $label\n";}
function invalid(callable $f,string $label){try{$f();}catch(InvalidArgumentException|JsonException){check(true,$label);return;}check(false,$label);}
$b=new BandwidthReservationBudget();
$n=['id'=>'A','uploadKbps'=>1000000,'egressKbps'=>0,'online'=>true,'observedAt'=>100,'cpuPercent'=>1,'connections'=>0,'maxConnections'=>100,'feeds'=>[]];
invalid(fn()=>$b->reserve(str_repeat('s',129),'f',8000,[$n],['A'],100),'bounded session identifier');
invalid(fn()=>$b->reserve('s',str_repeat('f',129),8000,[$n],['A'],100),'bounded feed identifier');
invalid(fn()=>$b->reserve('s','f',8000,array_fill(0,129,$n),['A'],100),'bounded node snapshot count');
invalid(fn()=>$b->reserve('s','f',8000,[$n],[12],100),'eligible IDs strictly typed');
invalid(fn()=>new BandwidthReservationBudget(ttlSeconds:3601),'bounded reservation lifetime');
invalid(fn()=>$b->reserve('s','f',8000,[array_replace($n,['feeds'=>array_fill(0,2049,'f')])],['A'],100),'bounded feed list');
$rb=new RedisBandwidthReservationBudget(new Redis(),'security-test');
invalid(fn()=>$rb->reserve(str_repeat('s',129),'f',8000,[$n],['A']),'Redis adapter validates before accessing dependency');
invalid(fn()=>new RedisBandwidthReservationBudget(new Redis(),'bad namespace'),'Redis namespace restricted');
invalid(fn()=>NetworkAnalyticsReport::generate(array_fill(0,129,['id'=>'A','uploadKbps'=>1000]),[],100),'bounded telemetry node inventory');
invalid(fn()=>PrometheusMetricsAdapter::parse('',array_fill(0,129,'A'),100),'bounded metrics node filter');
invalid(fn()=>StreamPlacementPlanner::plan(array_fill(0,129,$n),[]),'bounded placement input');
check(ChannelAuthorizationPolicy::eligibleNodes('f','CA',100,['A'],[['feed'=>'f','startsAt'=>0,'endsAt'=>200,'approved'=>true,'countries'=>['CA'],'nodes'=>['A'],'reference'=>'']])===[],'missing rights evidence denies access');
check(!CentralRecoveryReadiness::assess(['primaryUnreachable'=>true])['ready'],'recovery does not promote on partial evidence');
$secret='synthetic-only-security-tests-key-123';
$e=['mode'=>'sandbox','livemode'=>false,'eventId'=>'evt','invoiceId'=>'inv','subscriptionId'=>'sub','type'=>'payment-confirmed','amountMinor'=>1500,'currency'=>'CAD','at'=>100,'unexpected'=>'discard'];
function signed(array $e,string $secret,int $t=100):array{$raw=json_encode($e,JSON_THROW_ON_ERROR);return [$raw,'t='.$t.',v1='.hash_hmac('sha256',$t.'.'.$raw,$secret)];}
[$raw,$sig]=signed($e,$secret);
check(!array_key_exists('unexpected',SandboxWebhookVerifier::verify($raw,$sig,$secret,100)),'unknown fields not retained');
invalid(fn()=>SandboxWebhookVerifier::verify($raw,$sig.',t=100',$secret,100),'ambiguous delivery timestamp rejected');
[$future,$fsig]=signed(array_replace($e,['at'=>401]),$secret);
invalid(fn()=>SandboxWebhookVerifier::verify($future,$fsig,$secret,100),'future settlement rejected');
[$fb,$fh]=signed($e,$secret,401);
invalid(fn()=>SandboxWebhookVerifier::verify($fb,$fh,$secret,100),'future delivery timestamp rejected');
invalid(fn()=>new SandboxSubscriptionLedger([['id'=>'plan','priceMinor'=>1000000001,'currency'=>'CAD','durationSeconds'=>30]]),'sandbox amount bounded');
$s=new SandboxBusinessStore(new PDO('sqlite::memory:'));$s->install();$s->addPlan(['id'=>'plan','priceMinor'=>1500,'currency'=>'CAD','durationSeconds'=>30]);$s->openSubscription('owner','sub','plan');
invalid(fn()=>$s->customerSummary('other','sub',100),'portal account isolation');
check($s->customerSummary('owner','sub',100)['status']==='pending','denied read leaves state unchanged');
invalid(fn()=>$s->businessReport(false,100),'report access requires operator permission');
invalid(fn()=>$s->supportQueue(false),'support queue access requires operator permission');
check($s->recordSignedEvent($raw,$sig,$secret,100)&&!$s->recordSignedEvent($raw,$sig,$secret,100),'signed event replay idempotent');
echo "23 defensive security boundary checks passed.\n";
