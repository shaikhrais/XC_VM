<?php
declare(strict_types=1);
require_once __DIR__.'/../../src/Domain/Billing/SandboxSubscriptionLedger.php';
require_once __DIR__.'/../../src/Domain/Billing/SandboxWebhookVerifier.php';
require_once __DIR__.'/../../src/Domain/Billing/SandboxBusinessStore.php';
use XcVm\Domain\Billing\SandboxBusinessStore;
use XcVm\Domain\Billing\SandboxWebhookVerifier;
const SECRET='synthetic-ci-only-signing-secret-123456';
const NOW=10000;
function check(bool $ok,string $label){if(!$ok)throw new RuntimeException($label);echo "PASS: $label\n";}
function invalid(callable $f,string $label){try{$f();}catch(InvalidArgumentException){check(true,$label);return;}check(false,$label);}
function evt(array $o=[]):array{return array_replace(['mode'=>'sandbox','livemode'=>false,'eventId'=>'event-one','invoiceId'=>'invoice-one','subscriptionId'=>'sub-one','type'=>'payment-confirmed','amountMinor'=>1500,'currency'=>'CAD','at'=>NOW],$o);}
function signed(array $e,int $stamp=NOW):array{
 $raw=json_encode($e,JSON_THROW_ON_ERROR);return [$raw,'t='.$stamp.',v1='.hash_hmac('sha256',$stamp.'.'.$raw,SECRET)];
}
function record(SandboxBusinessStore $store,array $event):bool{[$body,$sig]=signed($event);return $store->recordSignedEvent($body,$sig,SECRET,NOW);}
if(($argv[1]??'')==='worker'){
 $store=new SandboxBusinessStore(new PDO('sqlite:'.$argv[2]));
 echo record($store,evt(['eventId'=>'race','invoiceId'=>'race-invoice','subscriptionId'=>'sub-race']))?'applied':'duplicate';
 exit;
}
$db=tempnam(sys_get_temp_dir(),'iptv-billing-');
try{
 $s=new SandboxBusinessStore(new PDO('sqlite:'.$db));$s->install();
 $s->addPlan(['id'=>'monthly','priceMinor'=>1500,'currency'=>'CAD','durationSeconds'=>2592000]);
 $s->openSubscription('account-one','sub-one','monthly');
 $s->openSubscription('account-two','sub-two','monthly');
 $s->openSubscription('account-race','sub-race','monthly');
 [$raw,$header]=signed(evt());
 check(SandboxWebhookVerifier::verify($raw,$header,SECRET,NOW)['eventId']==='event-one','valid signed sandbox event');
 invalid(fn()=>SandboxWebhookVerifier::verify($raw.' ',$header,SECRET,NOW),'tampered raw body rejected');
 invalid(fn()=>SandboxWebhookVerifier::verify($raw,$header,SECRET,NOW+301),'stale signed event rejected');
 [$live,$liveSig]=signed(evt(['livemode'=>true]));
 invalid(fn()=>SandboxWebhookVerifier::verify($live,$liveSig,SECRET,NOW),'live-mode event rejected');
 check(record($s,evt()),'signed payment persisted');
 check(!record($s,evt()),'event retry idempotent');
 check(!record($s,evt(['eventId'=>'duplicate-provider-delivery'])),'invoice retry idempotent');
 // Reopen the database to validate durable state.
 $s=new SandboxBusinessStore(new PDO('sqlite:'.$db));
 check($s->customerSummary('account-one','sub-one',NOW)['status']==='active','subscription survives store restart');
 invalid(fn()=>$s->customerSummary('account-two','sub-one',NOW),'cross-account customer portal read rejected');
 invalid(fn()=>$s->cancelAtPeriodEnd('account-two','sub-one'),'cross-account cancellation rejected');
 invalid(fn()=>record($s,evt(['eventId'=>'cross-invoice','subscriptionId'=>'sub-two'])),'global invoice reuse rejected');
 check($s->customerSummary('account-two','sub-two',NOW)['status']==='pending','failed transaction changes no state');
 $s->openTicket('account-one','sub-one','ticket-one','Synthetic playback question','No actual customer information',NOW);
 invalid(fn()=>$s->openTicket('account-two','sub-one','bad-ticket','X','Y',NOW),'cross-account support ticket rejected');
 invalid(fn()=>$s->setTicketStatus('ticket-one','resolved',false),'operator permission required');
 $s->setTicketStatus('ticket-one','resolved',true);
 check($s->customerSummary('account-one','sub-one',NOW)['tickets'][0]['status']==='resolved','ticket workflow persisted');
 check(record($s,evt(['type'=>'refund-confirmed','eventId'=>'refund-event','refundId'=>'refund-one','amountMinor'=>500,'at'=>NOW+1])),'signed refund persisted');
 $r=$s->businessReport(true,NOW+1,['CAD'=>200])['currencies']['CAD'];
 check($r['collectedMinor']===1500&&$r['refundsMinor']===500&&$r['netCashMinor']===1000&&$r['estimatedContributionMinor']===800,'cash and contribution report');
 invalid(fn()=>$s->businessReport(false,NOW),'nonoperator cannot view business report');
 // Real concurrent independent PHP processes and SQLite write transactions.
 $workers=[];
 for($i=0;$i<12;$i++){
   $proc=proc_open([PHP_BINARY,__FILE__,'worker',$db],[1=>['pipe','w'],2=>['pipe','w']],$pipes);
   if(!is_resource($proc))throw new RuntimeException('worker launch failed');
   $workers[]=[$proc,$pipes];
 }
 $outputs=[];
 foreach($workers as [$proc,$pipes]){
   $out=stream_get_contents($pipes[1]);$err=stream_get_contents($pipes[2]);fclose($pipes[1]);fclose($pipes[2]);
   if(proc_close($proc)!==0)throw new RuntimeException('worker failed: '.$err);
   $outputs[]=$out;
 }
 check(count(array_filter($outputs,fn($x)=>$x==='applied'))===1&&count(array_filter($outputs,fn($x)=>$x==='duplicate'))===11,'12 concurrent duplicate deliveries apply exactly once');
 check(count($s->customerSummary('account-race','sub-race',NOW)['invoices'])===1,'concurrent invoice persists exactly once');
 $s->cancelAtPeriodEnd('account-one','sub-one');
 check($s->customerSummary('account-one','sub-one',NOW)['cancelAtPeriodEnd'],'customer cancellation persisted');
 check($s->customerTicket('account-one','sub-one','ticket-one')['message']==='No actual customer information','ticket detail scoped to customer');
 invalid(fn()=>$s->customerTicket('account-two','sub-one','ticket-one'),'cross-account ticket detail rejected');
 check(count($s->supportQueue(true))===1&&$s->supportQueue(true)[0]['status']==='resolved','operator CRM queue export model');
 invalid(fn()=>$s->supportQueue(false),'nonoperator CRM queue rejected');
 echo "25 business store checks passed.\n";
}finally{unset($s);@unlink($db);}
