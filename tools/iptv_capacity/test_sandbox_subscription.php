<?php
declare(strict_types=1);
require_once __DIR__.'/../../src/Domain/Billing/SandboxSubscriptionLedger.php';
use XcVm\Domain\Billing\SandboxSubscriptionLedger;
function check(bool $ok,string $label){if(!$ok)throw new RuntimeException($label);echo "PASS: $label\n";}
function invalid(callable $f,string $label){try{$f();}catch(InvalidArgumentException){check(true,$label);return;}check(false,$label);}
$l=new SandboxSubscriptionLedger([['id'=>'monthly','priceMinor'=>1500,'currency'=>'CAD','durationSeconds'=>2592000]]);
$l->open('sub_demo','monthly');
check($l->summary('sub_demo',100)['status']==='pending','new account pending');
$p=['mode'=>'sandbox','eventId'=>'evt1','type'=>'payment-confirmed','invoiceId'=>'inv1','subscriptionId'=>'sub_demo','amountMinor'=>1500,'currency'=>'CAD','at'=>100];
check($l->applyVerifiedSandboxEvent($p),'first synthetic payment recorded');
$expiry=2592100;
check($l->summary('sub_demo',100)['expiresAt']===$expiry&&$l->summary('sub_demo',100)['status']==='active','activates for configured duration');
check(!$l->applyVerifiedSandboxEvent($p)&&$l->summary('sub_demo',100)['expiresAt']===$expiry,'exact retry cannot double renew');
check(!$l->applyVerifiedSandboxEvent(array_replace($p,['eventId'=>'evt2'])),'duplicate invoice ignored despite new event id');
invalid(fn()=>$l->applyVerifiedSandboxEvent(array_replace($p,['amountMinor'=>1])),'conflicting event rejected');
invalid(fn()=>$l->applyVerifiedSandboxEvent(array_replace($p,['mode'=>'live','eventId'=>'live','invoiceId'=>'live'])),'live event rejected');
invalid(fn()=>$l->applyVerifiedSandboxEvent(array_replace($p,['invoiceId'=>'bad','eventId'=>'bad','currency'=>'USD'])),'incorrect currency rejected');
invalid(fn()=>$l->applyVerifiedSandboxEvent(array_replace($p,['invoiceId'=>'bad','eventId'=>'bad','amountMinor'=>1])),'incorrect amount rejected');
check($l->applyVerifiedSandboxEvent(array_replace($p,['invoiceId'=>'inv2','eventId'=>'evt3','at'=>200])),'early renewal accepted');
check($l->summary('sub_demo',200)['expiresAt']===$expiry+2592000,'renewal extends remaining time');
$l->cancelAtPeriodEnd('sub_demo');
invalid(fn()=>$l->applyVerifiedSandboxEvent(array_replace($p,['invoiceId'=>'inv3','eventId'=>'evt4','at'=>300])),'scheduled cancel blocks new renewal');
check($l->summary('sub_demo',300)['status']==='active'&&$l->summary('sub_demo',$expiry+2592000)['status']==='expired','cancel retains paid access until expiry');
$refund=array_replace($p,['type'=>'refund-confirmed','eventId'=>'refund-event1','refundId'=>'ref1','amountMinor'=>500,'at'=>300]);
check($l->applyVerifiedSandboxEvent($refund)&&$l->summary('sub_demo',300)['invoices'][0]['status']==='partially-refunded','partial refund recorded');
check(!$l->applyVerifiedSandboxEvent($refund)&&!$l->applyVerifiedSandboxEvent(array_replace($refund,['eventId'=>'refund-event2'])),'duplicate refunds idempotent');
invalid(fn()=>$l->applyVerifiedSandboxEvent(array_replace($refund,['eventId'=>'over','refundId'=>'over','amountMinor'=>1100])),'over-refund blocked');
check($l->applyVerifiedSandboxEvent(array_replace($refund,['eventId'=>'refund-event3','refundId'=>'ref2','amountMinor'=>1000])),'remaining refund recorded');
check($l->summary('sub_demo',300)['invoices'][0]['status']==='refunded','full refund status');
echo "18 subscription lifecycle checks passed.\n";
