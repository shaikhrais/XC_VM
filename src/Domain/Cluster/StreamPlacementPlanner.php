<?php
declare(strict_types=1);
namespace XcVm\Domain\Cluster;

/**
 * Advisory-only stream placement. Uses already authorized eligible nodes;
 * never changes the running stream or cluster configuration.
 * @license AGPL-3.0-only
 */
final class StreamPlacementPlanner {
    public static function plan(array $nodes, array $streams, int $usablePercent = 80): array {
        if ($usablePercent < 1 || $usablePercent > 100 || count($nodes)>128 || count($streams)>10000) throw new \InvalidArgumentException('Invalid budget');
        $load = [];
        foreach ($nodes as $n) {
            if (!is_array($n) || !is_string($n['id'] ?? null) || $n['id'] === '' || isset($load[$n['id']]) ||
                !is_bool($n['online'] ?? null)) throw new \InvalidArgumentException('Invalid node');
            foreach (['uploadKbps','downloadKbps','egressKbps','ingressKbps'] as $k) {
                if (!is_int($n[$k] ?? null) || $n[$k] < 0 || $n[$k] > 9000000000000) throw new \InvalidArgumentException('Invalid node rate');
            }
            $load[$n['id']] = $n;
        }
        $seen = [];
        foreach ($streams as $s) {
            if (!is_array($s) || !is_string($s['id'] ?? null) || $s['id'] === '' || isset($seen[$s['id']]) ||
                !is_int($s['viewers'] ?? null) || $s['viewers'] < 1 || $s['viewers'] > 1000000 ||
                !is_int($s['bitrateKbps'] ?? null) || $s['bitrateKbps'] < 1 || $s['bitrateKbps'] > 100000000 ||
                !is_array($s['eligible'] ?? null) || !is_array($s['runningOn'] ?? null)) {
                throw new \InvalidArgumentException('Invalid stream forecast');
            }
            $seen[$s['id']] = true;
        }
        // Largest projected audience first; stable ID tie-break.
        usort($streams, static fn(array $a,array $b): int => ($b['viewers'] <=> $a['viewers']) ?: strcmp($a['id'],$b['id']));
        $plans = [];
        foreach ($streams as $s) {
            $demand = $s['viewers'] * $s['bitrateKbps'];
            $candidates = [];
            foreach ($load as $n) {
                $id = $n['id'];
                if (!$n['online'] || !in_array($id, $s['eligible'], true)) continue;
                $ingest = in_array($id, $s['runningOn'], true) ? 0 : $s['bitrateKbps'];
                $up = intdiv($n['uploadKbps'] * $usablePercent, 100);
                $down = intdiv($n['downloadKbps'] * $usablePercent, 100);
                if ($up <= 0 || $down <= 0 || $n['egressKbps'] + $demand > $up || $n['ingressKbps'] + $ingest > $down) continue;
                $candidates[] = ['id'=>$id,'score'=>max(($n['egressKbps']+$demand)/$up,($n['ingressKbps']+$ingest)/$down),'ingest'=>$ingest];
            }
            usort($candidates, static fn(array $a,array $b): int => ($a['score'] <=> $b['score']) ?: ($a['ingest'] <=> $b['ingest']) ?: strcmp($a['id'],$b['id']));
            if (!$candidates) {
                $plans[] = ['stream'=>$s['id'],'node'=>null,'reason'=>'insufficient-authorized-capacity','egressKbps'=>$demand];
                continue;
            }
            $c=$candidates[0];
            $load[$c['id']]['egressKbps'] += $demand;
            $load[$c['id']]['ingressKbps'] += $c['ingest'];
            $plans[]=['stream'=>$s['id'],'node'=>$c['id'],'reason'=>'advisory','egressKbps'=>$demand,'additionalIngressKbps'=>$c['ingest']];
        }
        return ['plans'=>$plans,'projectedNodes'=>array_values($load)];
    }
}
