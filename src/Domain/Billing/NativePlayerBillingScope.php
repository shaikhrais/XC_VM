<?php
declare(strict_types=1);
namespace XcVm\Domain\Billing;

/**
 * Converts an already verified native local player line into an opaque billing
 * account key. Must be called after normal PlayerScopeBootstrap authorization;
 * does not establish a session or accept request-provided line identifiers.
 * @license AGPL-3.0-only
 */
final class NativePlayerBillingScope {
    public static function accountId(array $verifiedLocalLine,int $now):?string {
        if($now<0||!empty($verifiedLocalLine['is_external_xc'])||
            !in_array($verifiedLocalLine['enabled']??null,[1,'1',true],true)||
            !in_array($verifiedLocalLine['admin_enabled']??null,[1,'1',true],true)||
            !array_key_exists('exp_date',$verifiedLocalLine))return null;
        $id=$verifiedLocalLine['id']??null;
        if(is_string($id)&&preg_match('/^[1-9][0-9]{0,17}$/D',$id))$id=(int)$id;
        if(!is_int($id)||$id<=0)return null;
        $expires=$verifiedLocalLine['exp_date'];
        if($expires!==null){
            if(is_string($expires)&&preg_match('/^[0-9]{1,12}$/D',$expires))$expires=(int)$expires;
            if(!is_int($expires)||$expires<=$now)return null;
        }
        return 'line-'.$id;
    }
}
