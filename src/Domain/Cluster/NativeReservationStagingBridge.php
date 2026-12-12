<?php
declare(strict_types=1);
namespace XcVm\Domain\Cluster;

/**
 * Candidate conversion for a future native admission lifecycle.
 * Explicit opt-in staging only; never wired into live route or token issuance.
 * @license AGPL-3.0-only
 */
final class NativeReservationStagingBridge {
    public static function reserveSelected(RedisBandwidthReservationBudget $budget,string $session,string $feed,
        int $selected,array $nativeEligibleIds,array $server,array $capacity,int $kbps):?array {
        if(getenv('XCVM_IPTV_RESERVATION_STAGING',true)!=='1'||$selected<=0||
            !in_array($selected,$nativeEligibleIds,true)||empty($server['enabled'])||empty($server['server_online']))return null;
        $speed=self::integer($server['network_guaranteed_speed']??null);
        $last=self::integer($server['last_check_ago']??null);
        $limit=self::integer($server['total_clients']??null);
        $online=self::integer($capacity['online_clients']??null);
        $watch=is_array($server['watchdog']??null)?$server['watchdog']:json_decode((string)($server['watchdog_data']??''),true);
        $bytes=$watch['bytes_sent']??null;$cpu=$watch['cpu']??null;
        if($speed===null||$speed<1||$speed>9000000000||$last===null||$limit===null||$online===null||
            !is_numeric($bytes)||!is_finite((float)$bytes)||(float)$bytes<0||(float)$bytes>1125000000000000||
            !is_numeric($cpu)||!is_finite((float)$cpu)||(float)$cpu<0||(float)$cpu>100||$kbps<1)return null;
        return $budget->reserve($session,$feed,$kbps,[[
            'id'=>(string)$selected,'uploadKbps'=>$speed*1000,'egressKbps'=>(int)ceil((float)$bytes*8/1000),
            'observedAt'=>$last,'online'=>true,'cpuPercent'=>(float)$cpu,'connections'=>$online,
            'maxConnections'=>$limit,'feeds'=>[],
        ]],[(string)$selected]);
    }

    /** Release only when the caller has confirmed native accounting handoff. */
    public static function releaseAfterAccounting(RedisBandwidthReservationBudget $budget,string $session,bool $accountingConfirmed):bool {
        if(getenv('XCVM_IPTV_RESERVATION_STAGING',true)!=='1'||!$accountingConfirmed)return false;
        return $budget->release($session);
    }

    private static function integer(mixed $v):?int {
        if(is_int($v)&&$v>=0)return $v;
        if(is_string($v)&&preg_match('/^[0-9]{1,12}$/D',$v))return (int)$v;
        return null;
    }
}
