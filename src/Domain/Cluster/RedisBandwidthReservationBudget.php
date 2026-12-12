<?php
declare(strict_types=1);

namespace XcVm\Domain\Cluster;

/**
 * Opt-in isolated Redis reservation adapter; not connected to live playback.
 * Caller supplies trusted snapshots and already authorized eligible nodes.
 * Redis failure is surfaced; never silently switch to an unsafe local ledger.
 * @license AGPL-3.0-only
 */
final class RedisBandwidthReservationBudget {
    private string $script;
    private string $key;

    public function __construct(private readonly \Redis $redis, string $namespace,
        private readonly int $usablePercent = 80, private readonly int $maxAgeSeconds = 15,
        private readonly float $cpuLimit = 85.0, private readonly int $ttlSeconds = 15) {
        if (!preg_match('/\A[a-zA-Z0-9_-]{1,64}\z/', $namespace) ||
            $usablePercent < 1 || $usablePercent > 100 || $maxAgeSeconds < 1 || $maxAgeSeconds > 3600 ||
            !is_finite($cpuLimit) || $cpuLimit <= 0 || $cpuLimit > 100 || $ttlSeconds < 1 || $ttlSeconds > 3600) {
            throw new \InvalidArgumentException('Invalid reservation parameters');
        }
        $this->key = 'xcvm:dryrun:bandwidth:{' . $namespace . '}';
        $script = file_get_contents(__DIR__ . '/bandwidth_reservation.lua');
        if ($script === false) throw new \RuntimeException('Missing reservation script');
        $this->script = $script;
    }

    public function reserve(string $session, string $feed, int $kbps, array $nodes, array $eligible): ?array {
        if ($session === '' || strlen($session) > 128 || $feed === '' || strlen($feed) > 128 ||
            count($nodes) > 128 || count($eligible) > 128 || $kbps < 1 || $kbps > 1000000000) {
            throw new \InvalidArgumentException('Invalid reservation request');
        }
        $seen = [];
        foreach ($nodes as $n) {
            if (!is_array($n) || !is_string($n['id'] ?? null) || $n['id'] === '' || strlen($n['id']) > 128 ||
                isset($seen[$n['id']]) || !is_bool($n['online'] ?? null) || !is_array($n['feeds'] ?? null) || count($n['feeds']) > 2048) {
                throw new \InvalidArgumentException('Invalid or duplicate node');
            }
            $seen[$n['id']] = true;
            foreach (['uploadKbps','egressKbps','observedAt','connections','maxConnections'] as $k) {
                if (!is_int($n[$k] ?? null) || $n[$k] < 0 || $n[$k] > 9000000000000) {
                    throw new \InvalidArgumentException('Invalid node metric: ' . $k);
                }
            }
            $cpu = $n['cpuPercent'] ?? null;
            if ($n['uploadKbps'] === 0 || (!is_int($cpu) && !is_float($cpu)) ||
                !is_finite((float)$cpu) || $cpu < 0 || $cpu > 100) {
                throw new \InvalidArgumentException('Invalid node capacity or CPU');
            }
            foreach ($n['feeds'] as $f) if (!is_string($f) || $f === '' || strlen($f) > 128) throw new \InvalidArgumentException('Invalid feed');
        }
        foreach ($eligible as $id) if (!is_string($id) || $id === '' || strlen($id) > 128) throw new \InvalidArgumentException('Invalid eligible node');
        $nodes = array_map(static function(array $n): array { $n['feeds'] = array_values($n['feeds']); return $n; }, array_values($nodes));
        $r = $this->execute('reserve', [
            'session'=>$session, 'feed'=>$feed, 'kbps'=>$kbps, 'nodes'=>$nodes,
            'eligible'=>array_values($eligible), 'usablePercent'=>$this->usablePercent,
            'maxAgeSeconds'=>$this->maxAgeSeconds, 'cpuLimit'=>$this->cpuLimit, 'ttlSeconds'=>$this->ttlSeconds,
        ]);
        if ($r !== null && !is_array($r)) throw new \RuntimeException('Invalid reservation response');
        return $r;
    }

    public function release(string $session): bool {
        if ($session === '' || strlen($session) > 128) throw new \InvalidArgumentException('Invalid session');
        return $this->execute('release', ['session'=>$session]) === true;
    }

    public function totals(): array {
        $r = $this->execute('summary', []);
        if (!is_array($r)) throw new \RuntimeException('Invalid summary response');
        return $r;
    }

    private function execute(string $op, array $payload): mixed {
        $result = $this->redis->eval($this->script,
            [$this->key, $op, json_encode($payload, JSON_THROW_ON_ERROR)], 1);
        if (!is_string($result)) throw new \RuntimeException('Redis reservation operation failed');
        return json_decode($result, true, 512, JSON_THROW_ON_ERROR);
    }
}
