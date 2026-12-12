<?php
declare(strict_types=1);
use PHPUnit\Framework\TestCase;
use XcVm\Core\Http\Router;
use XcVm\Core\Module\{ModuleLoader,NavbarRegistry};
use XcVm\Module\IptvOperations\{IptvOperationsController,ReadOnlyGate,NetworkOperationsBridge};
use XcVm\Public\Controllers\Api\MetricsController;

final class IptvOperationsIntegrationTest extends TestCase {
    private string $moduleDir;
    protected function setUp():void {
        $this->moduleDir=dirname(__DIR__,2).'/extensions/iptv-operations_53550';
        self::assertFileExists($this->moduleDir.'/module.json');
        $loader=new ModuleLoader();
        self::assertTrue($loader->load('iptv-operations',$this->moduleDir));
        putenv('XCVM_IPTV_OPERATIONS_ENABLED');
        Router::resetInstance();NavbarRegistry::reset();
        $GLOBALS['db']=new stdClass();
        $GLOBALS['rUserInfo']=['id'=>12,'member_group_id'=>2];
        $GLOBALS['rPermissions']=['is_admin'=>1,'advanced'=>['servers']];
    }
    protected function tearDown():void {
        putenv('XCVM_IPTV_OPERATIONS_ENABLED');
        Router::resetInstance();NavbarRegistry::reset();
        unset($GLOBALS['db'],$GLOBALS['rUserInfo'],$GLOBALS['rPermissions']);
        http_response_code(200);
    }
    private function module():object {
        $l=new ModuleLoader();self::assertTrue($l->load('iptv-operations',$this->moduleDir));
        return $l->getModule('iptv-operations');
    }
    private function routes(Router $r):array {
        return (new ReflectionProperty(Router::class,'getRoutes'))->getValue($r);
    }
    public function testModuleArchiveIsNotPartOfCoreSourceTree():void {
        self::assertDirectoryDoesNotExist(MAIN_HOME.'Modules/iptv-operations_53550');
        self::assertFalse(str_starts_with((string)realpath($this->moduleDir),rtrim((string)realpath(MAIN_HOME),DIRECTORY_SEPARATOR).DIRECTORY_SEPARATOR));
    }
    public function testModuleIsDormantByDefault():void {
        $r=Router::getInstance();$m=$this->module();$m->registerRoutes($r);$m->registerNavbar(new NavbarRegistry());
        self::assertFalse(ReadOnlyGate::enabled());
        self::assertArrayNotHasKey('iptv/operations',$this->routes($r));
        self::assertSame([],NavbarRegistry::getChildren('management.service_setup'));
    }
    public function testFeatureFlagAndNativePermissionRequired():void {
        putenv('XCVM_IPTV_OPERATIONS_ENABLED=true');self::assertFalse(ReadOnlyGate::canView());
        putenv('XCVM_IPTV_OPERATIONS_ENABLED=1');self::assertTrue(ReadOnlyGate::canView());
        self::assertTrue(ReadOnlyGate::permits('GET'));self::assertFalse(ReadOnlyGate::permits('POST'));
        $r=Router::getInstance();$m=$this->module();$m->registerRoutes($r);$m->registerNavbar(new NavbarRegistry());
        $route=$this->routes($r)['iptv/operations'];
        self::assertTrue(($route['permission'])());
        self::assertSame([IptvOperationsController::class,'index'],$route['handler']);
        self::assertSame(['servers'],NavbarRegistry::getChildren('management.service_setup')[0]->permissions);
        $GLOBALS['rPermissions']['advanced']=['streams'];
        self::assertFalse(($route['permission'])());
        $GLOBALS['rPermissions']=['is_admin'=>0,'advanced'=>['servers']];
        self::assertFalse(($route['permission'])());
        unset($GLOBALS['rUserInfo']);self::assertFalse(ReadOnlyGate::canView());
    }
    public function testControllerRefusesWhenDisabledAndWhenPostFallback():void {
        (new IptvOperationsController())->index();self::assertSame(403,http_response_code());
        putenv('XCVM_IPTV_OPERATIONS_ENABLED=1');
        $previous=$_SERVER['REQUEST_METHOD']??null;
        $_SERVER['REQUEST_METHOD']='POST';
        try{(new IptvOperationsController())->index();self::assertSame(405,http_response_code());}
        finally{if($previous===null)unset($_SERVER['REQUEST_METHOD']);else $_SERVER['REQUEST_METHOD']=$previous;}
    }
    private static function exposition(array $ids):string {
        $r='';
        $series=['xcvm_server_online'=>[], 'xcvm_server_network_bytes_per_second'=>[],
            'xcvm_server_connections'=>[],'xcvm_server_streams'=>[]];
        foreach($ids as $id){
            $l=['server'=>(string)$id,'name'=>'LB "east"'];
            $series['xcvm_server_online'][]=[$l,1];
            $series['xcvm_server_network_bytes_per_second'][]=[$l+['direction'=>'in'],1000000];
            $series['xcvm_server_network_bytes_per_second'][]=[$l+['direction'=>'out'],100000000];
            $series['xcvm_server_connections'][]=[$l,100];
            $series['xcvm_server_streams'][]=[$l+['state'=>'running'],5];
        }
        foreach($series as $name=>$samples)$r.=MetricsController::family($name,'Test',$samples);
        return $r;
    }
    private static function node(string $name,int $speed,int $last,int $type=0):array {
        return ['enabled'=>1,'server_online'=>true,'server_name'=>$name,'network_guaranteed_speed'=>$speed,
            'last_check_ago'=>$last,'server_type'=>$type];
    }
    public function testBridgeUsesNativeExpositionAndExplicitCapacity():void {
        $r=NetworkOperationsBridge::build([1=>self::node('Hamilton',3000,100),2=>self::node('Proxy',1000,100,1)],self::exposition([1,2]),105);
        self::assertSame(3200000,$r['current']['safeBudgetKbps']);
        self::assertSame(1600000,$r['current']['egressKbps']);
        self::assertSame(200,$r['current']['viewers']);
        self::assertTrue($r['current']['completeCoverage']);
        self::assertSame('proxy',$r['metadata'][2]['role']);
    }
    public function testStaleMissingCapacityAndOfflineAreNotReportedAsFresh():void {
        $servers=[1=>self::node('Old',3000,60),2=>self::node('Unconfigured',0,100),3=>array_replace(self::node('Offline',1000,100),['server_online'=>false])];
        $r=NetworkOperationsBridge::build($servers,self::exposition([1,2,3]),105);
        self::assertFalse($r['current']['completeCoverage']);
        self::assertSame(0,$r['current']['viewers']);
        self::assertSame('stale',$r['nodes'][0]['status']);
        self::assertSame('offline',$r['nodes'][1]['status']);
        self::assertSame('unconfigured-guaranteed-upload',$r['warnings'][0]['code']);
        self::assertSame(3,$r['inventoryCount']);
    }
    public function testViewEscapesNativeDisplayNamesAndUsesReadOnlyLabels():void {
        $report=NetworkOperationsBridge::build([1=>self::node('<example>',1000,100)],self::exposition([1]),105);
        ob_start();include $this->moduleDir.'/views/operations.php';$html=ob_get_clean();
        self::assertStringContainsString('&lt;example&gt;',$html);
        self::assertStringNotContainsString('<example>',$html);
        self::assertStringContainsString('Reported node connections',$html);
        self::assertStringContainsString('not unique viewer egress',$html);
        self::assertStringNotContainsString('<form',$html);
    }
}
