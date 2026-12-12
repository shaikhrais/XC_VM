<?php
declare(strict_types=1);
namespace XcVm\Streaming\Routing;
use XcVm\Infrastructure\Redis\RedisManager;

/**
 * Opt-in, sampled observation of an already selected native route.
 * No alternate selection, admission change, customer IDs, URLs or credentials.
 * @license AGPL-3.0-only
 */
final class RoutingShadowObserver {
    public static function classify(array $server, mixed $bitrateKbps, int $now): string {
        if(empty($server['enabled'])||empty($server['server_online']))return 'offline';
        $speed=self::integer($server['network_guaranteed_speed']??null);
        $at=self::integer($server['last_check_ago']??null);
        if($speed===null||$speed<1||$speed>9000000000)return 'unknown-capacity';
        if($at===null||$at>$now||$now-$at>30)return 'stale';
        $watch=is_array($server['watchdog']??null)?$server['watchdog']:json_decode((string)($server['watchdog_data']??''),true);
        $bytes=$watch['bytes_sent']??null;
        if(!is_numeric($bytes)||!is_finite((float)$bytes)||(float)$bytes<0||(float)$bytes>1125000000000000)return 'unknown-egress';
        $current=(int)ceil((float)$bytes*8/1000);
        $budget=intdiv($speed*1000*80,100);
        if($current>$budget)return 'already-over-budget';
        $rate=self::integer($bitrateKbps);
        if($rate===null||$rate<1||$rate>1000000000)return 'unknown-bitrate';
        return $rate<=$budget-$current?'fits':'projected-over-budget';
    }

    public static function observeNative(string $role,array $server,mixed $bitrateKbps):void {
        try {
            if(getenv('XCVM_IPTV_ROUTING_SHADOW',true)!=='1'||!in_array($role,['serving','proxy'],true))return;
            $sample=getenv('XCVM_IPTV_ROUTING_SHADOW_SAMPLE',true);
            $percent=is_string($sample)&&preg_match('/^(?:[1-9]|[1-9][0-9]|100)$/D',$sample)?(int)$sample:1;
            if(random_int(1,100)>$percent||!RedisManager::isConnected())return;
            // Only use native Redis when already initialized. Failures do not
            // alter the selected server or request response.
            $redis=RedisManager::instance();
            if($redis===null)return;
            $now=time();$field=$role.':'.self::classify($server,$bitrateKbps,$now);
            $redis->eval("redis.call('HINCRBY',KEYS[1],ARGV[1],1); redis.call('EXPIRE',KEYS[1],86400); return 1",
                ['xcvm:iptv:shadow:minute:'.intdiv($now,60),$field],1);
        }catch(\Throwable) {
            // Shadow analytics are deliberately fail-open for the *unchanged
            // native decision*. This is not a production admission fallback.
        }
    }

    private static function integer(mixed $v):?int {
        if(is_int($v)&&$v>=0)return $v;
        if(is_string($v)&&preg_match('/^[0-9]{1,12}$/D',$v))return (int)$v;
        return null;
    }
}
