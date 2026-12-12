<?php
declare(strict_types=1);
namespace XcVm\Domain\Billing;

/**
 * In-memory business-model sandbox. Inputs represent already verified
 * synthetic events, never payment requests or raw gateway webhooks.
 * No actual money, Stripe connection, database, or IPTV access mutation.
 * @license AGPL-3.0-only
 */
final class SandboxSubscriptionLedger {
    private array $plans=[];
    private array $subscriptions=[];
    private array $invoices=[];
    private array $events=[];
    private array $refunds=[];

    public function __construct(array $plans) {
        foreach($plans as $p){
            if(!self::id($p['id']??null)||isset($this->plans[$p['id']])||
                !is_int($p['priceMinor']??null)||$p['priceMinor']<1||$p['priceMinor']>1000000000||
                !is_string($p['currency']??null)||!preg_match('/^[A-Z]{3}$/D',$p['currency'])||
                !is_int($p['durationSeconds']??null)||$p['durationSeconds']<1||$p['durationSeconds']>366*86400)
                throw new \InvalidArgumentException('Invalid sandbox plan');
            $this->plans[$p['id']]=$p;
        }
    }
    public function open(string $subscriptionId,string $planId):void {
        if(!self::id($subscriptionId)||!isset($this->plans[$planId])||isset($this->subscriptions[$subscriptionId]))
            throw new \InvalidArgumentException('Invalid subscription');
        $this->subscriptions[$subscriptionId]=['id'=>$subscriptionId,'planId'=>$planId,'expiresAt'=>null,'cancelAtPeriodEnd'=>false];
    }
    public function cancelAtPeriodEnd(string $subscriptionId,bool $cancel=true):void {
        if(!isset($this->subscriptions[$subscriptionId]))throw new \InvalidArgumentException('Unknown subscription');
        $this->subscriptions[$subscriptionId]['cancelAtPeriodEnd']=$cancel;
    }

    /** Returns false for exact retry; rejects conflicting IDs before mutation. */
    public function applyVerifiedSandboxEvent(array $e):bool {
        if(($e['mode']??null)!=='sandbox'||!self::id($e['eventId']??null)||
            !self::id($e['invoiceId']??null)||!self::id($e['subscriptionId']??null)||
            !is_int($e['amountMinor']??null)||$e['amountMinor']<1||$e['amountMinor']>1000000000||
            !is_int($e['at']??null)||$e['at']<0||!is_string($e['currency']??null))
            throw new \InvalidArgumentException('Invalid sandbox event');
        // Allow only fields used by the domain model; do not retain raw webhook data.
        $fields=['mode','eventId','invoiceId','subscriptionId','type','amountMinor','currency','at','refundId'];
        $canonical=array_intersect_key($e,array_fill_keys($fields,true));ksort($canonical);
        $hash=hash('sha256',json_encode($canonical,JSON_THROW_ON_ERROR));
        $eventId=$e['eventId'];$invoiceId=$e['invoiceId'];$subId=$e['subscriptionId'];
        if(isset($this->events[$eventId])){
            if($this->events[$eventId]!==$hash)throw new \InvalidArgumentException('Conflicting event identifier');
            return false;
        }
        $s=$this->subscriptions[$subId]??null;
        if($s===null)throw new \InvalidArgumentException('Unknown subscription');
        $plan=$this->plans[$s['planId']];
        if($e['currency']!==$plan['currency'])throw new \InvalidArgumentException('Currency mismatch');
        if(($e['type']??null)==='payment-confirmed'){
            if(isset($this->invoices[$invoiceId])){
                $i=$this->invoices[$invoiceId];
                if($i['subscriptionId']!==$subId||$i['amountMinor']!==$e['amountMinor']||$i['currency']!==$e['currency']||$i['paidAt']!==$e['at'])
                    throw new \InvalidArgumentException('Conflicting invoice identifier');
                $this->events[$eventId]=$hash;return false;
            }
            if($e['amountMinor']!==$plan['priceMinor']||$s['cancelAtPeriodEnd'])
                throw new \InvalidArgumentException('Amount mismatch or renewal disabled');
            $from=max($e['at'],$s['expiresAt']??0);
            if($from>PHP_INT_MAX-$plan['durationSeconds'])throw new \InvalidArgumentException('Expiry overflow');
            $this->subscriptions[$subId]['expiresAt']=$from+$plan['durationSeconds'];
            $this->invoices[$invoiceId]=['id'=>$invoiceId,'subscriptionId'=>$subId,'amountMinor'=>$e['amountMinor'],
              'currency'=>$e['currency'],'paidAt'=>$e['at'],'refundedMinor'=>0];
        }elseif(($e['type']??null)==='refund-confirmed'){
            $i=$this->invoices[$invoiceId]??null;$refundId=$e['refundId']??null;
            if(!self::id($refundId)||$i===null||$i['subscriptionId']!==$subId||$e['at']<$i['paidAt'])
                throw new \InvalidArgumentException('Invalid refund');
            $refund=['invoiceId'=>$invoiceId,'amountMinor'=>$e['amountMinor'],'at'=>$e['at']];
            if(isset($this->refunds[$refundId])){
                if($this->refunds[$refundId]!==$refund)throw new \InvalidArgumentException('Conflicting refund identifier');
                $this->events[$eventId]=$hash;return false;
            }
            if($e['amountMinor']>$i['amountMinor']-$i['refundedMinor'])throw new \InvalidArgumentException('Refund exceeds paid amount');
            $this->invoices[$invoiceId]['refundedMinor']+=$e['amountMinor'];$this->refunds[$refundId]=$refund;
            // Refund accounting is intentionally separate from access policy.
        }else throw new \InvalidArgumentException('Unsupported sandbox event');
        $this->events[$eventId]=$hash;
        return true;
    }
    public function summary(string $subscriptionId,int $now):array {
        if($now<0||!isset($this->subscriptions[$subscriptionId]))throw new \InvalidArgumentException('Unknown subscription or clock');
        $s=$this->subscriptions[$subscriptionId];
        $s['status']=$s['expiresAt']===null?'pending':($s['expiresAt']>$now?'active':'expired');
        $s['invoices']=[];
        foreach($this->invoices as $i)if($i['subscriptionId']===$subscriptionId){
            $i['status']=$i['refundedMinor']===0?'paid':($i['refundedMinor']===$i['amountMinor']?'refunded':'partially-refunded');
            $s['invoices'][]=$i;
        }
        $s['mode']='sandbox';
        return $s;
    }
    private static function id(mixed $id):bool{return is_string($id)&&preg_match('/^[A-Za-z0-9_-]{1,96}$/D',$id)===1;}
}
