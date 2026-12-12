<?php
declare(strict_types=1);
foreach(['SandboxSubscriptionLedger','SandboxWebhookVerifier','SandboxBusinessStore'] as $c)
 require_once __DIR__.'/../../src/Domain/Billing/'.$c.'.php';
use XcVm\Domain\Billing\SandboxBusinessStore;
function check(bool $ok,string $label){if(!$ok)throw new RuntimeException($label);echo "PASS: $label\n";}
$dir=sys_get_temp_dir().'/iptv-recovery-'.bin2hex(random_bytes(8));mkdir($dir,0700);
$db=$dir.'/source.sqlite';$backup=$dir.'/backup.sqlite';$restored=$dir.'/restore.sqlite';
try{
 $pdo=new PDO('sqlite:'.$db);$s=new SandboxBusinessStore($pdo);$s->install();
 $s->addPlan(['id'=>'plan','priceMinor'=>1500,'currency'=>'CAD','durationSeconds'=>2592000]);$s->openSubscription('account','sub','plan');
 $event=['mode'=>'sandbox','livemode'=>false,'eventId'=>'event','invoiceId'=>'invoice','subscriptionId'=>'sub','type'=>'payment-confirmed','amountMinor'=>1500,'currency'=>'CAD','at'=>100];
 $secret='synthetic-test-only-recovery-secret-123';$raw=json_encode($event,JSON_THROW_ON_ERROR);
 $sig='t=100,v1='.hash_hmac('sha256','100.'.$raw,$secret);
 check($s->recordSignedEvent($raw,$sig,$secret,100),'fixture subscription persisted');
 $s->openTicket('account','sub','ticket','Synthetic issue','Synthetic message',100);
 $expected=$s->customerSummary('account','sub',100);
 $pdo->exec('VACUUM INTO '.$pdo->quote($backup));
 $hash=hash_file('sha256',$backup);
 check(is_string($hash)&&strlen($hash)===64,'snapshot checksum recorded');
 $s->cancelAtPeriodEnd('account','sub');
 check($s->customerSummary('account','sub',100)['cancelAtPeriodEnd'],'source changed after snapshot');
 check(copy($backup,$restored)&&hash_file('sha256',$restored)===$hash,'backup restored byte-for-byte to new file');
 $rPdo=new PDO('sqlite:'.$restored);$r=new SandboxBusinessStore($rPdo);
 check($rPdo->query('PRAGMA integrity_check')->fetchColumn()==='ok','restored database integrity');
 check($r->customerSummary('account','sub',100)===$expected,'restored subscription, invoice and ticket match snapshot');
 check(!$r->recordSignedEvent($raw,$sig,$secret,100),'restored idempotency prevents replay renewal');
 check(!$r->customerSummary('account','sub',100)['cancelAtPeriodEnd'],'rollback returns prior subscription state');
 echo "8 backup and recovery checks passed.\n";
}finally{unset($r,$rPdo,$s,$pdo);foreach([$db,$backup,$restored] as $f)if(is_file($f))unlink($f);rmdir($dir);}
