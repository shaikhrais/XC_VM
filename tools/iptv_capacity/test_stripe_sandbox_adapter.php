<?php
declare(strict_types=1);
foreach(['SandboxSubscriptionLedger','SandboxWebhookVerifier','StripeSandboxEventAdapter','SandboxBusinessStore'] as $c)
 require_once __DIR__.'/../../src/Domain/Billing/'.$c.'.php';
use XcVm\Domain\Billing\SandboxBusinessStore;
use XcVm\Domain\Billing\StripeSandboxEventAdapter;
const SECRET='synthetic-stripe-shaped-fixture-key-123';
const NOW=10000;
function check(bool $ok,string $label){if(!$ok)throw new RuntimeException($label);echo "PASS: $label\n";}
function invalid(callable $f,string $label){try{$f();}catch(InvalidArgumentException){check(true,$label);return;}check(false,$label);}
function sign(array $e):array{$raw=json_encode($e,JSON_THROW_ON_ERROR);return [$raw,'t='.NOW.',v1='.hash_hmac('sha256',NOW.'.'.$raw,SECRET)];}
function event(string $id,string $type,array $object):array{return ['id'=>$id,'object'=>'event','livemode'=>false,'type'=>$type,'data'=>['object'=>$object]];}
function apply(SandboxBusinessStore $s,array $e,array $invoiceMap,array $piMap):bool{[$raw,$sig]=sign($e);return $s->recordStripeSandboxEvent($raw,$sig,SECRET,NOW,$invoiceMap,$piMap);}
$s=new SandboxBusinessStore(new PDO('sqlite::memory:'));
$s->install();$s->addPlan(['id'=>'monthly','priceMinor'=>1500,'currency'=>'CAD','durationSeconds'=>2592000]);$s->openSubscription('demo-account','demo-sub','monthly');
$in=['id'=>'in_fixture','object'=>'invoice','livemode'=>false,'status'=>'paid','currency'=>'cad','amount_paid'=>1500,'status_transitions'=>['paid_at'=>NOW]];
$e=event('evt_invoice','invoice.paid',$in);
$maps=['in_fixture'=>'demo-sub','in_renewal'=>'demo-sub'];$pi=['pi_fixture'=>'in_fixture'];
check(apply($s,$e,$maps,$pi),'Stripe-shaped paid invoice persists');
check(!apply($s,$e,$maps,$pi),'Stripe-shaped event retry idempotent');
invalid(fn()=>apply($s,$e,[],$pi),'unbound provider invoice rejected');
invalid(fn()=>apply($s,array_replace($e,['livemode'=>true]),$maps,$pi),'live provider event rejected');
invalid(fn()=>apply($s,event('evt_unpaid','invoice.paid',array_replace($in,['status'=>'open'])),$maps,$pi),'unpaid invoice rejected');
check(apply($s,event('evt_renew','invoice.paid',array_replace($in,['id'=>'in_renewal'])),$maps,$pi),'signed renewal recorded');
check($s->customerSummary('demo-account','demo-sub',NOW)['expiresAt']===NOW+2*2592000,'renewal duration correct');
$r=['id'=>'re_fixture','object'=>'refund','livemode'=>false,'status'=>'succeeded','currency'=>'cad','amount'=>500,'created'=>NOW,'payment_intent'=>'pi_fixture'];
check(apply($s,event('evt_refund','refund.updated',$r),$maps,$pi),'signed succeeded refund recorded');
check(!apply($s,event('evt_refund_retry','refund.created',$r),$maps,$pi),'duplicate refund across event kinds ignored');
invalid(fn()=>apply($s,event('evt_bad_refund','refund.updated',array_replace($r,['status'=>'pending'])),$maps,$pi),'pending refund does not affect ledger');
invalid(fn()=>apply($s,event('evt_unbound','refund.created',$r),$maps,[]),'unbound payment intent rejected');
echo "11 Stripe-shaped sandbox checks passed.\n";
