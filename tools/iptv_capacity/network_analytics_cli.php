<?php
declare(strict_types=1);
require_once __DIR__.'/../../src/Domain/Cluster/NetworkAnalyticsReport.php';
use XcVm\Domain\Cluster\NetworkAnalyticsReport;
try {
    if ($argc!==2) throw new InvalidArgumentException('Usage: php network_analytics_cli.php <local-snapshot.json>');
    $payload=json_decode(file_get_contents($argv[1]),true,512,JSON_THROW_ON_ERROR);
    $report=NetworkAnalyticsReport::generate($payload['nodes'],$payload['samples'],$payload['now'],
        $payload['maxAge']??30,$payload['usablePercent']??80);
    echo json_encode($report,JSON_THROW_ON_ERROR|JSON_PRETTY_PRINT|JSON_PRESERVE_ZERO_FRACTION).PHP_EOL;
} catch (Throwable $e) {
    fwrite(STDERR,"Analytics report failed: ".$e->getMessage().PHP_EOL);
    exit(1);
}
