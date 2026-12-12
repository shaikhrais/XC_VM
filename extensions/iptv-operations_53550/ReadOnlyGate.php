<?php
declare(strict_types=1);
namespace XcVm\Module\IptvOperations;
use XcVm\Core\Auth\Authorization;

/** Server-side feature switch; never controlled by request parameters. @license AGPL-3.0-only */
final class ReadOnlyGate {
    public static function enabled(): bool {
        return getenv('XCVM_IPTV_OPERATIONS_ENABLED', true) === '1'
            && !(defined('SERVER_TYPE') && SERVER_TYPE === 'lb');
    }

    public static function canView(): bool {
        return self::enabled() && Authorization::check('adv', 'servers');
    }

    public static function permits(string $method): bool {
        return $method === 'GET' && self::canView();
    }
}
