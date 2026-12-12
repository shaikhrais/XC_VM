<?php
declare(strict_types=1);
namespace XcVm\Domain\Billing;

/**
 * Strict offline normalization of signed Stripe-shaped sandbox fixtures.
 * Trusted invoice and payment-intent bindings are supplied by the caller.
 * Does not contact Stripe, retrieve objects, or expose a webhook endpoint.
 * @license AGPL-3.0-only
 */
final class StripeSandboxEventAdapter {
    public static function normalize(string $raw,string $signature,string $secret,int $now,
        array $invoiceBindings,array $paymentIntentBindings):array {
        $e=SandboxWebhookVerifier::authenticatedPayload($raw,$signature,$secret,$now);
        $o=$e['data']['object']??null;
        if(($e['object']??null)!=='event'||($e['livemode']??null)!==false||
            !is_string($e['id']??null)||!is_array($o)||($o['livemode']??false)!==false||
            !is_string($o['id']??null)||!is_string($o['currency']??null))
            throw new \InvalidArgumentException('Only signed Stripe sandbox event fixtures allowed');
        $base=['mode'=>'sandbox','eventId'=>$e['id'],'currency'=>strtoupper($o['currency'])];
        if(($e['type']??null)==='invoice.paid'){
            $invoice=$o['id'];
            if(($o['object']??null)!=='invoice'||($o['status']??null)!=='paid'||
               !is_int($o['amount_paid']??null)||!is_int($o['status_transitions']['paid_at']??null))
                throw new \InvalidArgumentException('Invoice payment not confirmed');
            $amount=$o['amount_paid'];$at=$o['status_transitions']['paid_at'];$type='payment-confirmed';
        }elseif(in_array($e['type']??null,['refund.created','refund.updated'],true)){
            $pi=$o['payment_intent']??null;
            if(($o['object']??null)!=='refund'||($o['status']??null)!=='succeeded'||!is_string($pi)||
               !is_string($paymentIntentBindings[$pi]??null)||!is_int($o['amount']??null)||!is_int($o['created']??null))
                throw new \InvalidArgumentException('Refund not confirmed or bound');
            $invoice=$paymentIntentBindings[$pi];$amount=$o['amount'];$at=$o['created'];$type='refund-confirmed';
            $base['refundId']=$o['id'];
        }else throw new \InvalidArgumentException('Unsupported sandbox fixture type');
        if(!is_string($invoiceBindings[$invoice]??null)||$at<0||$at>$now+300||$amount<1)
            throw new \InvalidArgumentException('Unbound or invalid settlement');
        return $base+['type'=>$type,'invoiceId'=>$invoice,'subscriptionId'=>$invoiceBindings[$invoice],'amountMinor'=>$amount,'at'=>$at];
    }
}
