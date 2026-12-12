<?php
declare(strict_types=1);
namespace XcVm\Domain\Billing;

/** Read model only; caller must be after native player authentication. @license AGPL-3.0-only */
final class NativeBillingPortalReadModel {
    public static function forVerifiedLocalLine(SandboxBusinessStore $store,array $verifiedLocalLine,int $now):?array {
        $account=NativePlayerBillingScope::accountId($verifiedLocalLine,$now);
        if($account===null)return null;
        return ['mode'=>'sandbox','subscriptions'=>$store->customerSubscriptions($account,$now)];
    }
}
