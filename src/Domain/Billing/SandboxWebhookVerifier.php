<?php
declare(strict_types=1);
namespace XcVm\Domain\Billing;

/**
 * Offline synthetic webhook envelope verification. The signed header follows
 * the timestamp/v1 HMAC convention; this is not a live Stripe SDK adapter.
 * @license AGPL-3.0-only
 */
final class SandboxWebhookVerifier {
    public static function authenticatedPayload(string $body,string $header,string $secret,int $now,int $tolerance=300):array {
        if($secret===''||strlen($secret)<24||$now<0||$tolerance<1||$tolerance>300||
           strlen($body)>65536||strlen($header)>4096)throw new \InvalidArgumentException('Invalid verification configuration');
        $timestamp=null;$signatures=[];
        foreach(explode(',',$header) as $part) {
            $pair=explode('=',trim($part),2);
            if(count($pair)!==2)continue;
            if($pair[0]==='t'){
                if($timestamp!==null||!preg_match('/^[0-9]{1,12}$/D',$pair[1]))throw new \InvalidArgumentException('Invalid signature timestamp');
                $timestamp=(int)$pair[1];
            }elseif($pair[0]==='v1'&&preg_match('/^[a-fA-F0-9]{64}$/D',$pair[1]))$signatures[]=strtolower($pair[1]);
        }
        if($timestamp===null||abs($now-$timestamp)>$tolerance||!$signatures)
            throw new \InvalidArgumentException('Missing or stale signature');
        $expected=hash_hmac('sha256',$timestamp.'.'.$body,$secret);
        $match=false;
        foreach($signatures as $sig)if(hash_equals($expected,$sig))$match=true;
        if(!$match)throw new \InvalidArgumentException('Invalid signature');
        $event=json_decode($body,true,64,JSON_THROW_ON_ERROR);
        if(!is_array($event))throw new \InvalidArgumentException('Invalid signed event payload');
        return $event;
    }
    public static function verify(string $body,string $header,string $secret,int $now,int $tolerance=300):array {
        $event=self::authenticatedPayload($body,$header,$secret,$now,$tolerance);
        if(($event['mode']??null)!=='sandbox'||($event['livemode']??null)!==false||
            !is_int($event['at']??null)||$event['at']<0||$event['at']>$now+$tolerance)
            throw new \InvalidArgumentException('Only synthetic sandbox events allowed');
        // Do not retain headers, secrets, raw webhook data or unexpected keys.
        return array_intersect_key($event,array_fill_keys(
            ['mode','eventId','invoiceId','subscriptionId','type','amountMinor','currency','at','refundId'],true));
    }
}
