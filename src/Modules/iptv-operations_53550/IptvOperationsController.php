<?php
declare(strict_types=1);
namespace XcVm\Module\IptvOperations;
use XcVm\Core\Util\LayoutRenderer;
use XcVm\Domain\Server\ServerRepository;
use XcVm\Public\Controllers\Api\MetricsController;

/** Read-only operator page using native server inventory and metrics. @license AGPL-3.0-only */
final class IptvOperationsController {
    public function index(): void {
        if(!ReadOnlyGate::canView()) {
            http_response_code(403);
            return;
        }
        // Native router can fall back from POST to GET routes.
        if(!ReadOnlyGate::permits((string)($_SERVER['REQUEST_METHOD']??''))) {
            http_response_code(405);
            return;
        }
        header('Cache-Control: no-store');
        $report=null;
        try {
            $now=time();
            $servers=ServerRepository::getAll();
            $report=NetworkOperationsBridge::build($servers,MetricsController::render($now),$now);
        }catch(\Throwable) {
            // The optional report must never affect native playback or expose
            // internal errors, credentials or topology in an error response.
        }
        $GLOBALS['_TITLE']='IPTV Operations';
        LayoutRenderer::renderHeader('admin');
        include __DIR__.'/views/operations.php';
        LayoutRenderer::renderFooter('admin');
    }
}
