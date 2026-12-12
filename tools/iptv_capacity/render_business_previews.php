<?php
declare(strict_types=1);
foreach(['SandboxSubscriptionLedger','SandboxWebhookVerifier','SandboxBusinessStore'] as $c)
 require_once __DIR__.'/../../src/Domain/Billing/'.$c.'.php';
use XcVm\Domain\Billing\SandboxBusinessStore;
function h(mixed $x):string{return htmlspecialchars((string)$x,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');}
function money(int $minor,string $currency):string{return h($currency.' '.number_format($minor/100,2));}
function page(string $title,string $body):string{
 return '<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>'.h($title).'</title><style>
 :root{font-family:system-ui,sans-serif;background:#f2f5fa;color:#183047;line-height:1.5}body{margin:0}header{background:#12283c;color:#fff;padding:1.3rem}h1{font-size:1.4rem;margin:0}main{max-width:1000px;margin:auto;padding:1rem}.notice{background:#fff4d9;border:1px solid #e3c267;padding:.8rem;border-radius:9px}.grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(180px,1fr));gap:.9rem;margin:1rem 0}.card{background:#fff;border:1px solid #dce5ed;border-radius:12px;padding:1rem;margin-bottom:1rem}.metric{font-size:1.55rem;font-weight:700}.muted{color:#5a7184;font-size:.85rem}.scroll{overflow:auto}table{border-collapse:collapse;width:100%;font-size:.86rem}th,td{padding:.65rem;border-bottom:1px solid #e1e9ef;text-align:left;white-space:nowrap}h2{font-size:1.1rem;margin:.2rem 0 .75rem}.status{color:#086657;background:#ddf5ed;padding:.2rem .45rem;border-radius:7px}footer{font-size:.8rem;color:#597084}@media(max-width:650px){main{padding:.6rem}}
 </style></head><body><header><h1>'.h($title).'</h1></header><main><p class="notice"><strong>Synthetic sandbox preview.</strong> No real payment, customer data, login, support message or service change. Read-only.</p>'.$body.'<footer>XC_VM development extension · AGPL-3.0 · Upstream Vateron Media.</footer></main></body></html>';
}
try{
 if($argc!==2||!is_dir($argv[1]))throw new InvalidArgumentException('Provide output directory');
 $s=new SandboxBusinessStore(new PDO('sqlite::memory:'));$s->install();
 $s->addPlan(['id'=>'monthly-demo','priceMinor'=>1500,'currency'=>'CAD','durationSeconds'=>2592000]);
 $s->openSubscription('account-demo','subscription-demo','monthly-demo');$s->openSubscription('account-other','subscription-other','monthly-demo');
 $now=1797000000;$secret='generated-synthetic-preview-secret-123';
 foreach([['id'=>'demo-event','invoice'=>'demo-invoice','sub'=>'subscription-demo'],['id'=>'other-event','invoice'=>'private-other-invoice','sub'=>'subscription-other']] as $v){
  $e=['mode'=>'sandbox','livemode'=>false,'eventId'=>$v['id'],'invoiceId'=>$v['invoice'],'subscriptionId'=>$v['sub'],'type'=>'payment-confirmed','amountMinor'=>1500,'currency'=>'CAD','at'=>$now];
  $raw=json_encode($e,JSON_THROW_ON_ERROR);$s->recordSignedEvent($raw,'t='.$now.',v1='.hash_hmac('sha256',$now.'.'.$raw,$secret),$secret,$now);
 }
 $s->openTicket('account-demo','subscription-demo','demo-ticket','Playback quality question <test>','Synthetic example', $now);
 $s->openTicket('account-other','subscription-other','other-ticket','Private other ticket','Synthetic other fixture',$now);
 $s->setTicketStatus('demo-ticket','in-progress',true);
 $c=$s->customerSummary('account-demo','subscription-demo',$now);
 $body='<div class="grid"><section class="card"><div class="muted">Subscription</div><div class="metric">'.h($c['planId']).'</div></section><section class="card"><div class="muted">Status</div><div class="metric">'.h($c['status']).'</div></section><section class="card"><div class="muted">Expires (UTC)</div><div class="metric">'.h(gmdate('Y-m-d',$c['expiresAt'])).'</div></section></div>';
 $body.='<section class="card"><h2>My invoices</h2><div class="scroll"><table><thead><tr><th>Invoice</th><th>Amount</th><th>Status</th></tr></thead><tbody>';
 foreach($c['invoices'] as $i)$body.='<tr><td>'.h($i['id']).'</td><td>'.money($i['amountMinor'],$i['currency']).'</td><td>'.h($i['status']).'</td></tr>';
 $body.='</tbody></table></div></section><section class="card"><h2>My support tickets</h2><div class="scroll"><table><thead><tr><th>Subject</th><th>Status</th></tr></thead><tbody>';
 foreach($c['tickets'] as $t)$body.='<tr><td>'.h($t['subject']).'</td><td>'.h($t['status']).'</td></tr>';
 $body.='</tbody></table></div><p class="muted">Renewal, cancellation and ticket submission are disabled in this preview.</p></section>';
 file_put_contents($argv[1].'/customer-portal.html',page('IPTV Customer Portal',$body));
 $report=$s->businessReport(true,$now,['CAD'=>700]);$r=$report['currencies']['CAD'];
 $body='<div class="grid"><section class="card"><div class="muted">Active subscriptions</div><div class="metric">'.h($report['activeSubscriptions']).'</div></section><section class="card"><div class="muted">Collected cash</div><div class="metric">'.money($r['collectedMinor'],'CAD').'</div></section><section class="card"><div class="muted">Estimated contribution</div><div class="metric">'.money($r['estimatedContributionMinor'],'CAD').'</div></section></div><section class="card"><h2>Business report</h2><p>Recorded refunds: '.money($r['refundsMinor'],'CAD').'</p><p>Estimated costs: '.money($r['estimatedCostMinor'],'CAD').'</p><p class="muted">Estimated contribution, not accounting profit. Synthetic lifetime totals.</p></section><section class="card"><h2>Operator support queue</h2><div class="scroll"><table><thead><tr><th>Ticket</th><th>Subject</th><th>Status</th></tr></thead><tbody>';
 foreach($s->supportQueue(true) as $t)$body.='<tr><td>'.h($t['id']).'</td><td>'.h($t['subject']).'</td><td>'.h($t['status']).'</td></tr>';
 $body.='</tbody></table></div></section>';
 file_put_contents($argv[1].'/business-reports.html',page('IPTV Business Reports',$body));
 echo "Generated sandbox previews\n";
}catch(Throwable $e){fwrite(STDERR,$e->getMessage().PHP_EOL);exit(1);}
