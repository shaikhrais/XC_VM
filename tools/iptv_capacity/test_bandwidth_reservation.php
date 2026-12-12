<?php
declare(strict_types=1);

require_once __DIR__ . '/../../src/Domain/Cluster/BandwidthReservationBudget.php';

use XcVm\Domain\Cluster\BandwidthReservationBudget;

function node(string $id, int $upload = 3000000, int $egress = 0, array $override = []): array {
    return array_replace([
        'id' => $id, 'uploadKbps' => $upload, 'egressKbps' => $egress,
        'online' => true, 'observedAt' => 100, 'cpuPercent' => 10,
        'connections' => 0, 'maxConnections' => 500, 'feeds' => [],
    ], $override);
}

function check(bool $condition, string $label): void {
    if (!$condition) {
        throw new RuntimeException('FAILED: ' . $label);
    }
    echo 'PASS: ' . $label . PHP_EOL;
}
function invalid(callable $fn, string $label): void {
    try {
        $fn();
    } catch (InvalidArgumentException) {
        check(true, $label);
        return;
    }
    check(false, $label);
}

$b = new BandwidthReservationBudget();
$nodes = [node('A', 3000000, 2392000)];
$r = $b->reserve('s1', 'hd', 8000, $nodes, ['A'], 100);
check($r['node'] === 'A' && $r['expires'] === 115, '3 Gbps node accepts final 8 Mbps slot at 80%');
check($b->reserve('s2', 'hd', 8000, $nodes, ['A'], 100) === null, 'rejects oversubscription');
check($b->reserve('s1', 'hd', 8000, $nodes, ['A'], 101) === $r, 'idempotent retry, unchanged expiration');
check($b->reservedKbps('A', 101) === 8000, 'duplicate does not double reserve');
invalid(fn() => $b->reserve('s1', '4k', 25000, $nodes, ['A'], 101), 'rejects changed session payload');
check($b->release('s1') && !$b->release('s1'), 'idempotent release');
check($b->reserve('s2', 'hd', 8000, $nodes, ['A'], 102) !== null, 'release frees capacity');
check($b->expire(117) === 1 && $b->reservedKbps('A', 117) === 0, 'TTL expiration frees budget');

$b = new BandwidthReservationBudget();
$nodes = [node('A', 3000000, 1800000), node('B', 1000000, 100000)];
check($b->reserve('s3', 'hd', 8000, $nodes, ['A', 'B'], 100)['node'] === 'B', 'chooses lower predicted utilization');
check($b->reserve('s4', 'hd', 8000, $nodes, ['A'], 100)['node'] === 'A', 'respects authorized node set');
check($b->reserve('s5', 'hd', 8000, $nodes, [], 100) === null, 'no authorized candidate means no admission');

$b = new BandwidthReservationBudget();
check($b->reserve('s6', 'hd', 8000, [node('A', override: ['online' => false]), node('B')],
    ['A', 'B'], 100)['node'] === 'B', 'excludes offline node');
check($b->reserve('s7', 'hd', 8000, [node('A', override: ['observedAt' => 80])], ['A'], 100) === null, 'rejects stale telemetry');
check($b->reserve('s8', 'hd', 8000, [node('A', override: ['observedAt' => 101])], ['A'], 100) === null, 'rejects future telemetry');
check($b->reserve('s9', 'hd', 8000, [node('A', override: ['cpuPercent' => 85])], ['A'], 100) === null, 'rejects CPU threshold');
check($b->reserve('s10', 'hd', 8000, [node('A', override: ['connections' => 500])], ['A'], 100) === null, 'rejects connection limit');

$b = new BandwidthReservationBudget();
$nodes = [node('A', 1000000, 0), node('B', 1000000, 0, ['feeds' => ['hd']])];
check($b->reserve('s11', 'hd', 8000, $nodes, ['A', 'B'], 100)['node'] === 'B', 'shared feed breaks utilization tie');
$nodes[1]['online'] = false;
check($b->reserve('s11', 'hd', 8000, $nodes, ['A', 'B'], 101)['node'] === 'A', 'retry can reserve a healthy replacement');
check($b->reservedKbps('B', 101) === 0, 'failed-node reservation released');

$b = new BandwidthReservationBudget();
check($b->reserve('s12', '4k', 25000, [node('A', 1000000, 780000)], ['A'], 100) === null, 'mixed bitrate preserves headroom');
invalid(fn() => $b->reserve('s13', 'hd', 0, [node('A')], ['A'], 100), 'rejects invalid bitrate');
invalid(fn() => $b->reserve('s14', 'hd', 8000, [node('A'), node('A')], ['A'], 100), 'rejects duplicate snapshots');
invalid(fn() => $b->reserve('s15', 'hd', 8000, [node('A', override: ['cpuPercent' => NAN])], ['A'], 100), 'rejects invalid CPU');

$b = new BandwidthReservationBudget();
$nodes = [node('Hamilton', 3000000), node('Toronto', 1000000), node('Cloud', 1000000)];
$ids = ['Hamilton', 'Toronto', 'Cloud'];
$accepted = 0;
for ($i = 0; $i < 500; ++$i) {
    if ($b->reserve('viewer-' . $i, 'hd', 8000, $nodes, $ids, 100) !== null) {
        ++$accepted;
    }
}
check($accepted === 500, '500 mixed-link viewer reservations accepted');
check($b->reservedKbps('Hamilton', 100) === 2400000
    && $b->reservedKbps('Toronto', 100) === 800000
    && $b->reservedKbps('Cloud', 100) === 800000, 'uses each link budget without exceeding headroom');
check($b->reserve('viewer-500', 'hd', 8000, $nodes, $ids, 100) === null, '501st reservation rejected');

echo "26 dry-run tests passed." . PHP_EOL;
