<?php
declare(strict_types=1);
namespace XcVm\Module\IptvOperations;
use XcVm\Core\Http\Router;
use XcVm\Core\Module\{BaseModule,NavbarItem,NavbarRegistry};

/** Native MAIN module; deliberately dormant unless the operator enables it. @license AGPL-3.0-only */
final class IptvOperationsModule extends BaseModule {
    public function getName(): string {return 'iptv-operations';}
    public function getVersion(): string {return '1.0.0';}

    public function registerRoutes(Router $router): void {
        if (!ReadOnlyGate::enabled()) return;
        $router->get('iptv/operations', [IptvOperationsController::class, 'index'], [
            'permission' => static fn(): bool => ReadOnlyGate::canView(),
        ]);
    }
    public function registerNavbar(NavbarRegistry $registry): void {
        if (!ReadOnlyGate::enabled()) return;
        NavbarRegistry::add((new NavbarItem('management.service_setup.iptv_operations'))
            ->parent('management.service_setup')->url('iptv_operations')
            ->label('', 'IPTV Operations')->permissions(['servers'])->order(90));
    }
}
