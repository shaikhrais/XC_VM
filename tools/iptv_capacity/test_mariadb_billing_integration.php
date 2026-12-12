<?php
declare(strict_types=1);
foreach(['SandboxSubscriptionLedger','SandboxWebhookVerifier','StripeSandboxEventAdapter','SandboxBusinessStore','NativePlayerBillingScope','NativeBillingPortalReadModel'] as $c)
 require_once __DIR__.'/../../src/Domain/Billing/'.$c.'.php';
use XcVm\Domain\Billing\{SandboxBusinessStore,NativePlayerBillingPortalReadModel};
const NOW=10000;
const SECRET='synthetic-mariadb-integration-signing-key-123';
function check(bool $ok,string $label){if(!$ok)throw new RuntimeException($label);echo "PASS: $label\n";}
function invalid(callable $f,string $label){try{$f();}catch(InvalidArgumentException){check(true,$label);return;}check(false,$label);}
function connect(?string $db=null):PDO {
 if(getenv('IPTV_EXPLICIT_MARIADB_TEST')!=='1'||getenv('XCVM_TEST_DB_DSN')!=='mysql:host=127.0.0.1;port=3306')
    throw new RuntimeException('Disposable CI database required');
 if($db!==null&&!preg_match('/^xcvm_iptv_sandbox_[a-f0-9]{16}$/D',$db))throw new RuntimeException('Invalid test DB name');
 return new PDO('mysql:host=127.0.0.1;port=3306'.($db===null?'':';dbname='.$db).';charset=utf8mb4',
     (string)getenv('XCVM_TEST_DB_USER'),(string)getenv('XCVM_TEST_DB_PASS'),[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
}
function event(array $o=[]):array{return array_replace(['mode'=>'sandbox','livemode'=>false,'eventId'=>'e1','invoiceId'=>'inv1','subscriptionId'=>'sub1','type'=>'payment-confirmed','amountMinor'=>1500,'currency'=>'CAD','at'=>NOW],$o);}
function record(SandboxBusinessStore $s,array $e):bool{
 $raw=json_encode($e,JSON_THROW_ON_ERROR);
 return $s->recordSignedEvent($raw,'t='.NOW.',v1='.hash_hmac('sha256',NOW.'.'.$raw,SECRET),SECRET,NOW);
}
function line(int $id,array $o=[]):array{return array_replace(['id'=>$id,'enabled'=>1,'admin_enabled'=>1,'exp_date'=>NOW+300,'username'=>'not-used','password'=>'not-retained'], $o);}
if(($argv[1]??'')==='worker'){
 $s=new SandboxBusinessStore(connect($argv[2]));
 echo record($s,event(['eventId'=>'race','invoiceId'=>'race-invoice','subscriptionId'=>'race-sub']))?'applied':'duplicate';
 exit;
}
$admin=connect();$name='xcvm_iptv_sandbox_'.bin2hex(random_bytes(8));
$admin->exec('CREATE DATABASE `'.$name.'` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
try {
 putenv('XCVM_IPTV_BILLING_MARIADB_SANDBOX');
 invalid(fn()=>new SandboxBusinessStore(connect($name)),'MariaDB mode defaults disabled');
 putenv('XCVM_IPTV_BILLING_MARIADB_SANDBOX=1');
 invalid(fn()=>new SandboxBusinessStore(connect()),'unselected database rejected');
 $s=new SandboxBusinessStore(connect($name));$s->install();$s->install();
 check(true,'InnoDB schema applied idempotently');
 $s->addPlan(['id'=>'monthly','priceMinor'=>1500,'currency'=>'CAD','durationSeconds'=>2592000]);
 $s->openSubscription('line-100','sub1','monthly');
 $s->openSubscription('line-200','sub2','monthly');
 $s->openSubscription('line-300','race-sub','monthly');
 check(record($s,event())&&!record($s,event()),'MariaDB payment and exact retry');
 check(!record($s,event(['eventId'=>'e-retry'])),'provider invoice retry across event IDs');
 invalid(fn()=>record($s,event(['eventId'=>'e-cross','subscriptionId'=>'sub2'])),'cross-account invoice reuse rejected transactionally');
 check($s->customerSummary('line-200','sub2',NOW)['status']==='pending','failed transaction leaves other account pending');
 check($s->customerSummary('line-100','sub1',NOW)['status']==='active','reopened native database read');
 $r=\XcVm\Domain\Billing\NativeBillingPortalReadModel::forVerifiedLocalLine($s,line(100),NOW);
 check(count($r['subscriptions'])===1&&$r['subscriptions'][0]['id']==='sub1','native local line mapping scopes portal');
 check(!str_contains(json_encode($r,JSON_THROW_ON_ERROR),'not-retained'),'native credentials not copied into portal view model');
 check(\XcVm\Domain\Billing\NativeBillingPortalReadModel::forVerifiedLocalLine($s,line(100,['is_external_xc'=>true]),NOW)===null,'external player session denied');
 check(\XcVm\Domain\Billing\NativeBillingPortalReadModel::forVerifiedLocalLine($s,line(100,['enabled'=>0]),NOW)===null,'disabled native line denied');
 check(\XcVm\Domain\Billing\NativeBillingPortalReadModel::forVerifiedLocalLine($s,line(100,['exp_date'=>NOW]),NOW)===null,'expired native line denied');
 check(\XcVm\Domain\Billing\NativeBillingPortalReadModel::forVerifiedLocalLine($s,line(999),NOW)['subscriptions']===[],'unlinked native line sees no other records');
 $s->openTicket('line-100','sub1','ticket','Test issue','Synthetic message',NOW);
 $s->setTicketStatus('ticket','resolved',true);$s->setTicketStatus('ticket','resolved',true);
 check($s->customerSummary('line-100','sub1',NOW)['tickets'][0]['status']==='resolved','repeat ticket status update idempotent');
 $workers=[];
 for($i=0;$i<16;$i++){
  $p=proc_open([PHP_BINARY,__FILE__,'worker',$name],[1=>['pipe','w'],2=>['pipe','w']],$pipes);
  if(!is_resource($p))throw new RuntimeException('worker launch failed');
  $workers[]=[$p,$pipes];
 }
 $m=[];
 foreach($workers as [$p,$pipes]){
  $out=stream_get_contents($pipes[1]);$err=stream_get_contents($pipes[2]);fclose($pipes[1]);fclose($pipes[2]);
  if(proc_close($p)!==0)throw new RuntimeException('MariaDB worker failed: '.$err);
  $m[]=$out;
 }
 check(count(array_filter($m,fn($v)=>$v==='applied'))===1&&count(array_filter($m,fn($v)=>$v==='duplicate'))===15,'16 independent MariaDB processes apply one invoice');
 check(count($s->customerSummary('line-300','race-sub',NOW)['invoices'])===1,'race invoice persisted exactly once');
 $s2=new SandboxBusinessStore(connect($name));
 check($s2->customerSummary('line-100','sub1',NOW)['invoices'][0]['id']==='inv1','journal survives independent database connection');
 $s2->cancelAtPeriodEnd('line-100','sub1');
 check($s->customerSummary('line-100','sub1',NOW)['cancelAtPeriodEnd'],'cancellation visible across connections');
 check($s->businessReport(true,NOW)['currencies']['CAD']['invoiceCount']===2,'transaction-consistent operator report');
 echo "20 MariaDB and native account-scope checks passed.\n";
}finally{unset($s,$s2);$admin->exec('DROP DATABASE `'.$name.'`');}
