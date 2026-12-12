<?php
declare(strict_types=1);
namespace XcVm\Domain\Stream;

/**
 * Fail-closed eligibility intersection for opted-in dry-run planning.
 * Rights records are approved inputs, not a legal determination of ownership.
 * Does not enable access or replace the existing XC_VM entitlement checks.
 * @license AGPL-3.0-only
 */
final class ChannelAuthorizationPolicy {
    public static function eligibleNodes(string $feed, string $country, int $now, array $accountNodes, array $rights): array {
        if ($feed==='' || !preg_match('/\A[A-Z]{2}\z/', $country) || $now<0) return [];
        $eligible=[];
        foreach ($rights as $r) {
            if (($r['feed']??null)!==$feed || ($r['approved']??false)!==true ||
                !is_int($r['startsAt']??null)||!is_int($r['endsAt']??null)||
                $r['startsAt']>$now||$r['endsAt']<=$now||
                !is_string($r['reference']??null)||trim($r['reference'])===''||
                !is_array($r['countries']??null)||!in_array($country,$r['countries'],true)||
                !is_array($r['nodes']??null)) continue;
            foreach ($accountNodes as $id) {
                if (is_string($id)&&$id!==''&&in_array($id,$r['nodes'],true)) $eligible[$id]=true;
            }
        }
        $out=array_map('strval',array_keys($eligible));
        sort($out,SORT_STRING);
        return $out;
    }
}
