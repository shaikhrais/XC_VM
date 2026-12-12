<?php
declare(strict_types=1);
namespace XcVm\Domain\Cluster;

/**
 * Conservative readiness decision for a human-reviewed MAIN recovery.
 * Does not elect, fence, promote, restore, or modify any node.
 * @license AGPL-3.0-only
 */
final class CentralRecoveryReadiness {
    public static function assess(array $evidence, int $maxReplicaLagSeconds=30, int $maxBackupAgeSeconds=3600): array {
        if ($maxReplicaLagSeconds < 0 || $maxBackupAgeSeconds < 1) throw new \InvalidArgumentException('Invalid recovery limits');
        $reasons=[];
        $checks=['primaryUnreachable'=>'primary not confirmed unavailable',
            'primaryFenced'=>'primary not fenced; split-brain risk',
            'standbyHealthy'=>'standby unhealthy',
            'backupVerified'=>'backup restore not verified',
            'clusterIdentityVerified'=>'cluster identity not verified',
            'activationValid'=>'activation not verified',
            'operatorApproved'=>'operator approval not recorded'];
        foreach ($checks as $key=>$reason) if (($evidence[$key]??false)!==true) $reasons[]=$reason;
        foreach (['replicaLagSeconds'=>$maxReplicaLagSeconds,'backupAgeSeconds'=>$maxBackupAgeSeconds] as $key=>$limit) {
            $age=$evidence[$key]??null;
            if (!is_int($age)||$age<0||$age>$limit) $reasons[]=$key . ' missing or exceeds limit';
        }
        return ['ready'=>$reasons===[],'reasons'=>$reasons,'automaticPromotion'=>false];
    }
}
