<?php
// Read-only native layout partial; report contains aggregate node values only.
$esc=static fn(mixed $v):string=>htmlspecialchars((string)$v,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');
$rate=static fn(?int $v):string=>$v===null?'Unavailable':number_format($v/1000000,3).' Gbps';
?>
<div class="container-fluid py-3">
 <div class="d-flex justify-content-between align-items-center flex-wrap mb-3">
  <div><h2 class="mb-1">IPTV Operations</h2><p class="text-muted mb-0">Read-only network observations · no automatic routing changes</p></div>
 </div>
 <?php if($report===null): ?>
 <div class="alert alert-warning" role="status">The network report is currently unavailable. Existing playback is unaffected.</div>
 <?php else: $c=$report['current']; ?>
 <div class="alert <?= $c['completeCoverage']?'alert-info':'alert-warning' ?>" role="status">
  <?= $c['completeCoverage']?'All configured nodes have observations.':'Partial coverage. Stale, missing or unconfigured node data is excluded from totals.' ?>
  Reported connections may include the same viewer at a relay and serving node; summed node traffic is not unique viewer egress.
 </div>
 <div class="row g-3 mb-3">
 <?php foreach([
  'Reported node connections'=>$c['viewers'],
  'Sum of observed node egress'=>$rate($c['egressKbps']),
  'Safe configured upload'=>$rate($c['safeBudgetKbps']),
  'Observed headroom'=>$rate($c['headroomKbps']),
 ] as $label=>$value): ?>
  <div class="col-6 col-lg-3"><div class="card h-100"><div class="card-body"><div class="text-muted"><?= $esc($label) ?></div><div class="h3 mb-0"><?= $esc($value) ?></div></div></div></div>
 <?php endforeach; ?>
 </div>
 <div class="card mb-3"><div class="card-header"><h3 class="card-title">Network nodes</h3></div><div class="table-responsive">
  <table class="table table-vcenter mb-0"><thead><tr><th>Server</th><th>Role</th><th>Status</th><th>Connections</th><th>Ingress</th><th>Egress</th><th>Budget</th></tr></thead><tbody>
 <?php foreach($report['nodes'] as $n): $m=$report['metadata'][$n['id']]; ?>
  <tr><td><?= $esc($m['name']) ?></td><td><?= $esc($m['role']) ?></td><td><?= $esc($n['status']) ?></td><td><?= $esc($n['viewers']??'—') ?></td><td><?= $esc($rate($n['ingressKbps'])) ?></td><td><?= $esc($rate($n['egressKbps'])) ?></td><td><?= $esc($rate($n['safeBudgetKbps'])) ?></td></tr>
 <?php endforeach; ?>
 </tbody></table></div></div>
 <div class="card"><div class="card-header"><h3 class="card-title">Observed conditions</h3></div><div class="card-body">
 <?php if(!$report['alerts']&&!$report['warnings']): ?><p class="mb-0">No reported capacity or freshness warnings.</p><?php else: ?><ul class="mb-0">
 <?php foreach(array_merge($report['alerts'],$report['warnings']) as $a): ?><li><?= $esc($report['metadata'][$a['node']]['name']??$a['node']) ?> — <?= $esc($a['code']) ?></li><?php endforeach; ?>
 </ul><?php endif; ?>
 </div></div>
 <p class="text-muted small mt-3">Guaranteed upload values and watchdog timestamps are taken from the native panel. Reports are advisory only.</p>
 <?php endif; ?>
</div>
