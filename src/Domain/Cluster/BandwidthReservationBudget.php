<?php
declare(strict_types=1);

namespace XcVm\Domain\Cluster;

/**
 * Dry-run, process-local reservation model for authorized playback candidates.
 * Not wired into XC_VM routing. No network, database, Redis, or licensing changes.
 *
 * @license AGPL-3.0-only
 */
final class BandwidthReservationBudget {
    /** @var array<string,array{node:string,feed:string,kbps:int,expires:int}> */
    private array $pending = [];

    public function __construct(
        private readonly int $usablePercent = 80,
        private readonly int $maxAgeSeconds = 15,
        private readonly float $cpuLimit = 85.0,
        private readonly int $ttlSeconds = 15,
    ) {
        if ($usablePercent < 1 || $usablePercent > 100 || $maxAgeSeconds < 1 || $maxAgeSeconds > 3600 ||
            !is_finite($cpuLimit) || $cpuLimit <= 0 || $cpuLimit > 100 || $ttlSeconds < 1 || $ttlSeconds > 3600) {
            throw new \InvalidArgumentException('Invalid budget parameters');
        }
    }

    /**
     * @param list<array{id:string,uploadKbps:int,egressKbps:int,online:bool,
     *   observedAt:int,cpuPercent:float|int,connections:int,maxConnections:int,
     *   feeds:list<string>}> $nodes Trusted snapshots; egress excludes pending reservations.
     * @param list<string> $eligibleNodeIds Already authorized by the caller.
     * @return array{node:string,kbps:int,expires:int}|null
     */
    public function reserve(string $session, string $feed, int $kbps, array $nodes,
                            array $eligibleNodeIds, int $now): ?array {
        if ($session === '' || strlen($session) > 128 || $feed === '' || strlen($feed) > 128 ||
            count($nodes) > 128 || count($eligibleNodeIds) > 128 || $kbps < 1 || $kbps > 1000000000 || $now < 0 || $now > PHP_INT_MAX - $this->ttlSeconds) {
            throw new \InvalidArgumentException('Invalid reservation request');
        }
        $this->expire($now);
        $previous = $this->pending[$session] ?? null;
        if ($previous !== null && ($previous['feed'] !== $feed || $previous['kbps'] !== $kbps)) {
            throw new \InvalidArgumentException('Session is already reserved for a different request');
        }

        foreach ($eligibleNodeIds as $id) if (!is_string($id) || $id === '' || strlen($id) > 128) {
            throw new \InvalidArgumentException('Invalid eligible node');
        }
        if ($previous === null && count($this->pending) >= 10000) return null;
        $eligible = array_fill_keys($eligibleNodeIds, true);
        $candidates = [];
        $seen = [];
        foreach ($nodes as $n) {
            $this->validateSnapshot($n);
            $id = $n['id'];
            if (isset($seen[$id])) {
                throw new \InvalidArgumentException('Duplicate node snapshot');
            }
            $seen[$id] = true;
            if (!isset($eligible[$id]) || !$n['online'] || $n['observedAt'] > $now ||
                $now - $n['observedAt'] > $this->maxAgeSeconds || $n['cpuPercent'] >= $this->cpuLimit) {
                continue;
            }

            $budget = intdiv($n['uploadKbps'] * $this->usablePercent, 100);
            $reserved = 0;
            $pendingConnections = 0;
            foreach ($this->pending as $key => $r) {
                if ((string) $key !== $session && $r['node'] === $id) {
                    $reserved += $r['kbps'];
                    ++$pendingConnections;
                }
            }
            if ($budget <= 0 || $n['egressKbps'] > $budget ||
                $reserved > $budget - $n['egressKbps'] ||
                $kbps > $budget - $n['egressKbps'] - $reserved ||
                $n['connections'] + $pendingConnections >= $n['maxConnections']) {
                continue;
            }

            $candidates[] = [
                'id' => $id,
                'shared' => in_array($feed, $n['feeds'], true),
                'utilization' => ($n['egressKbps'] + $reserved + $kbps) / $budget,
            ];
        }

        // Retries keep the existing reservation if the node remains eligible.
        if ($previous !== null) {
            foreach ($candidates as $c) {
                if ($c['id'] === $previous['node']) {
                    return self::publicReservation($previous);
                }
            }
            unset($this->pending[$session]);
        }
        if (!$candidates) {
            return null;
        }

        // Lower post-admission utilization is primary. A shared feed breaks
        // ties, reducing unnecessary origin ingest without concentrating load.
        usort($candidates, static function (array $a, array $b): int {
            return ($a['utilization'] <=> $b['utilization'])
                ?: ((int) $b['shared'] <=> (int) $a['shared'])
                ?: strcmp($a['id'], $b['id']);
        });
        $r = ['node' => $candidates[0]['id'], 'feed' => $feed,
              'kbps' => $kbps, 'expires' => $now + $this->ttlSeconds];
        $this->pending[$session] = $r;
        return self::publicReservation($r);
    }

    /** Release for cancellation, disconnect, or authoritative accounting handoff. */
    public function release(string $session): bool {
        if (!isset($this->pending[$session])) {
            return false;
        }
        unset($this->pending[$session]);
        return true;
    }

    public function expire(int $now): int {
        if ($now < 0) {
            throw new \InvalidArgumentException('Invalid clock');
        }
        $count = 0;
        foreach ($this->pending as $session => $r) {
            if ($r['expires'] <= $now) {
                unset($this->pending[$session]);
                ++$count;
            }
        }
        return $count;
    }

    public function reservedKbps(string $node, int $now): int {
        $this->expire($now);
        $total = 0;
        foreach ($this->pending as $r) {
            if ($r['node'] === $node) {
                $total += $r['kbps'];
            }
        }
        return $total;
    }

    private static function publicReservation(array $r): array {
        return ['node' => $r['node'], 'kbps' => $r['kbps'], 'expires' => $r['expires']];
    }

    private function validateSnapshot(array $n): void {
        if (!is_string($n['id'] ?? null) || $n['id'] === '' || strlen($n['id']) > 128 ||
            !is_bool($n['online'] ?? null) || !is_array($n['feeds'] ?? null) || count($n['feeds']) > 2048) {
            throw new \InvalidArgumentException('Invalid node snapshot');
        }
        foreach (['uploadKbps', 'egressKbps', 'observedAt', 'connections', 'maxConnections'] as $key) {
            if (!is_int($n[$key] ?? null) || $n[$key] < 0 || $n[$key] > 9000000000000) {
                throw new \InvalidArgumentException('Invalid node value: ' . $key);
            }
        }
        $cpu = $n['cpuPercent'] ?? null;
        if ($n['uploadKbps'] < 1 || $n['uploadKbps'] > intdiv(PHP_INT_MAX, 100) ||
            (!is_int($cpu) && !is_float($cpu)) || !is_finite((float) $cpu) || $cpu < 0 || $cpu > 100) {
            throw new \InvalidArgumentException('Invalid node capacity or CPU');
        }
        foreach ($n['feeds'] as $feed) {
            if (!is_string($feed) || $feed === '' || strlen($feed) > 128) {
                throw new \InvalidArgumentException('Invalid feed identifier');
            }
        }
    }
}
