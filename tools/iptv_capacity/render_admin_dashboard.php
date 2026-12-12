<?php
declare(strict_types=1);
require_once __DIR__.'/../../src/Domain/Cluster/NetworkAnalyticsReport.php';
require_once __DIR__.'/../../src/Domain/Cluster/OperationsInsights.php';
use XcVm\Domain\Cluster\NetworkAnalyticsReport;
use XcVm\Domain\Cluster\OperationsInsights;
function h(mixed $value):string {return htmlspecialchars((string)$value,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');}
function rate(?int $kbps):string {return $kbps===null?'Unavailable':number_format($kbps/1000000,2).' Gbps';}
function pct(?float $v):string {return $v===null?'Unavailable':number_format($v,1).'%';}
function width(float $v):string{return number_format(min(100,max(0,$v)),2,'.','');}
try {
    if($argc!==2)throw new InvalidArgumentException('Usage: php render_admin_dashboard.php <local-fixture.json>');
    $p=json_decode(file_get_contents($argv[1]),true,512,JSON_THROW_ON_ERROR);
    $r=NetworkAnalyticsReport::generate($p['nodes'],$p['samples'],$p['now'],$p['maxAge']??30,$p['usablePercent']??80);
    $c=$r['current'];$hs=$r['historyStats'];
    $f=OperationsInsights::forecast($p['forecastHistory']??$r['history'],$p['targetAt']??$p['now'],max(1,$c['safeBudgetKbps']));
    $cost=OperationsInsights::estimateCost($r['history'],$p['maxCostGapSeconds']??60,$p['pricePerGB']??0.0,$p['currency']??'CAD');
    $quality=OperationsInsights::quality($p['quality']??[]);
} catch(Throwable $e){fwrite(STDERR,"Dashboard failed: ".$e->getMessage().PHP_EOL);exit(1);}
?><!doctype html>
<html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>IPTV Network Operations — read-only preview</title>
<style>
:root{font-family:system-ui,sans-serif;color:#183047;background:#f2f5fa;line-height:1.45}
*{box-sizing:border-box}body{margin:0}header{background:#12283c;color:white;padding:1.3rem max(1rem,calc((100vw - 1160px)/2));}
header p{color:#c1d1dc;margin:.2rem 0}h1{font-size:1.5rem;margin:0}h2{font-size:1.05rem;margin:.2rem 0 .95rem}main{max-width:1160px;margin:auto;padding:1rem}
.notice{background:#fff4d9;border:1px solid #e4c166;color:#594214;padding:.8rem;border-radius:10px;margin-bottom:1rem}
.kpis{display:grid;grid-template-columns:repeat(auto-fit,minmax(175px,1fr));gap:.85rem;margin-bottom:1rem}
.card{background:white;border:1px solid #dce5ed;border-radius:12px;padding:1rem;box-shadow:0 3px 8px #12283c08}
.metric{font-size:1.65rem;font-weight:700;margin:.25rem 0}.muted{color:#50677b;font-size:.87rem}
.columns{display:grid;grid-template-columns:1.45fr 1fr;gap:1rem;margin:1rem 0}.scroll{overflow:auto}
table{border-collapse:collapse;width:100%;font-size:.87rem}th,td{text-align:left;padding:.65rem;border-bottom:1px solid #e5ebf2;white-space:nowrap}
th{color:#50677b;font-weight:600}.bar{height:8px;background:#dce6ee;border-radius:5px;overflow:hidden;min-width:90px}.bar span{display:block;background:#188071;height:100%}
.status{font-size:.78rem;padding:.15rem .45rem;border-radius:8px;background:#d7f4ed;color:#07594f}.stale,.offline,.warning{background:#fff0cf;color:#795003}.critical{background:#fbe2e2;color:#981d1d}
.history{display:flex;align-items:flex-end;height:125px;gap:4px;border-bottom:1px solid #c7d3df;margin:.8rem 0}.history div{flex:1;min-width:4px;background:#267f9e;border-radius:3px 3px 0 0}
ul{padding-left:1.2rem}.foot{font-size:.78rem;color:#526777;padding:1rem 0}
@media(max-width:820px){.columns{grid-template-columns:1fr}.metric{font-size:1.45rem}main{padding:.7rem}}
</style></head><body>
<header><h1>IPTV Network Operations</h1><p>Capacity · Availability · Quality · Cost</p></header>
<main><div class="notice"><strong>Read-only development preview.</strong> Data supplied locally; fixture data is synthetic. No server commands, customer data, payments or provisioning are connected.</div>
<section class="kpis" aria-label="Network summary">
<div class="card"><div class="muted">Current viewers</div><div class="metric"><?=h($c['viewers'])?></div><div class="muted"><?=h($c['onlineNodes'])?> / <?=h($c['configuredNodes'])?> reporting online</div></div>
<div class="card"><div class="muted">Payload egress</div><div class="metric"><?=h(rate($c['egressKbps']))?></div><div class="muted">Safe budget <?=h(rate($c['safeBudgetKbps']))?></div></div>
<div class="card"><div class="muted">Remaining safe headroom</div><div class="metric"><?=h(rate($c['headroomKbps']))?></div><div class="muted">Utilization <?=h(pct($c['utilizationPercent']))?></div></div>
<div class="card"><div class="muted">Coverage</div><div class="metric"><?=$c['completeCoverage']?'Complete':'Partial'?></div><div class="muted">Unavailable observations are not zero.</div></div>
</section>
<div class="columns"><section class="card"><h2>Streaming nodes</h2><div class="scroll"><table><thead><tr><th>Node</th><th>Health</th><th>Viewers</th><th>Egress</th><th>Usage</th></tr></thead><tbody>
<?php foreach($r['nodes'] as $n): ?><tr><td><?=h($n['id'])?></td><td><span class="status <?=h($n['status'])?>"><?=h($n['status'])?></span></td><td><?=h($n['viewers']??'—')?></td><td><?=h(rate($n['egressKbps']))?></td><td><?=h(pct($n['utilizationPercent']))?><?php if($n['utilizationPercent']!==null): ?><div class="bar"><span style="width:<?=h(width($n['utilizationPercent']))?>%"></span></div><?php endif; ?></td></tr><?php endforeach; ?>
</tbody></table></div></section>
<section class="card"><h2>Network alerts</h2><?php if(!$r['alerts']): ?><p>No budget or freshness alerts in supplied samples.</p><?php else: ?><ul><?php foreach($r['alerts'] as $a): ?><li><span class="status <?=h($a['severity'])?>"><?=h($a['severity'])?></span> <?=h($a['node'])?> — <?=h($a['code'])?></li><?php endforeach; ?></ul><?php endif; ?><p class="muted">Read-only advisory. No automatic remediation.</p></section></div>
<div class="columns"><section class="card"><h2>Bandwidth history</h2><div class="muted">Peak <?=h(rate($hs['peakEgressKbps']))?> · p95 <?=h(rate($hs['p95EgressKbps']))?> · <?=h($hs['completeTimeSamples'])?> complete observations</div>
<?php if($r['history']): ?><div class="history" role="img" aria-label="Historical egress bars; peak <?=$hs['peakEgressKbps']?> Kbps"><?php foreach($r['history'] as $s): ?><div style="height:<?=h(width($s['egressKbps']*100/max(1,$hs['peakEgressKbps'])))?>%" title="<?=h(gmdate('c',$s['at']).' '.rate($s['egressKbps']))?>"></div><?php endforeach; ?></div><?php else: ?><p>No complete historical observations.</p><?php endif; ?></section>
<section class="card"><h2>Demand and capacity</h2><div class="muted">Same UTC hour, historical daily peaks</div><div class="metric"><?=h(rate($f['forecastKbps']))?></div><p><?=h($f['daysObserved'])?> observed days · <?=h($f['recommendation'])?></p><p class="muted">Estimated shortfall <?=h(rate($f['shortfallKbps']))?>. Provisioning requires review.</p></section></div>
<div class="columns"><section class="card"><h2>Playback quality</h2><div class="scroll"><table><thead><tr><th>Node</th><th>Starts</th><th>Failures</th><th>Buffering</th></tr></thead><tbody><?php foreach($quality['nodes'] as $q): ?><tr><td><?=h($q['node'])?></td><td><?=h($q['starts'])?></td><td><?=h(pct($q['startFailurePercent']))?></td><td><?=h(pct($q['bufferingPercent']))?></td></tr><?php endforeach; ?></tbody></table></div><?php if(!$quality['nodes']): ?><p>No quality observations supplied.</p><?php endif; foreach($quality['alerts'] as $a): ?><p><span class="status warning">Warning</span> <?=h($a['node'].' — '.$a['code'])?></p><?php endforeach; ?></section>
<section class="card"><h2>Traffic and cost estimate</h2><div class="metric"><?=h(number_format($cost['estimatedEgressGB'],3))?> GB</div><p><?=h($cost['currency'])?> <?=h(number_format($cost['estimatedCost'],2))?> at <?=h(number_format($cost['pricePerGB'],3))?> / GB</p><p class="muted">Covered <?=h($cost['coveredSeconds'])?> seconds · excluded gaps <?=h($cost['excludedGapSeconds'])?> seconds. Not an invoice.</p><p class="muted">Estimated shared-feed ingress savings: <?=h(rate($c['estimatedSavedIngressKbps']))?></p></section></div>
<p class="foot">XC_VM development extension · AGPL-3.0 · Upstream attribution: Vateron Media. Generated from supplied offline aggregate snapshots.</p>
</main></body></html>
