<?php
// Run in isolation. No V10 session, customer data or live database required.
namespace app\event\controller {
    class PluginAdminBaseController {
        public $request;
        public function __construct() { $this->request=$this; }
        public function param($key=null,$default=null) { return $key===null ? $GLOBALS['params'] : ($GLOBALS['params'][$key]??$default); }
    }
}
namespace app\admin\model {
    class PluginModel {
        public function checkPlugin($name,$type) { return $GLOBALS['enabled'] && $name==='SixProductCheck' && $type==='addon'; }
    }
    class AuthModel {
        public function adminAuthList() { return ['auth'=>$GLOBALS['rules']]; }
    }
}
namespace addon\six_product_check\logic {
    class Reports {
        public static function report() { return \readFixture(); }
        public static function step(array $options) { return \readFixture($options['resume']); }
        public static function schedule($hours) { return \readFixture($hours); }
    }
}
namespace {
    use addon\six_product_check\controller\AdminController;
    $base=__DIR__.'/../public/plugins/addon/six_product_check/';
    require $base.'logic/AdminAction.php';
    require $base.'controller/AdminController.php';
    function get_admin_id() { return $GLOBALS['uid']; }
    function json($body) {
        return new class($body) {
            public $body, $headers=[];
            public function __construct($body) { $this->body=$body; }
            public function header($headers) { $this->headers=$headers; return $this; }
        };
    }
    function readFixture($value=null) {
        $GLOBALS['calls']++;
        if ($value==='invalid') throw new InvalidArgumentException('invalid');
        if ($GLOBALS['fail']) throw new RuntimeException('PRIVATE_DETAIL');
        return ['value'=>$value];
    }
    function expectStatus($action,$expected) {
        $before=$GLOBALS['calls'];
        $response=(new AdminController())->$action();
        if ($response->body['status']!==$expected || strpos($response->body['msg'],'PRIVATE_DETAIL')!==false ||
            (in_array($expected,[401,404],true) && $GLOBALS['calls']!==$before)) {
            throw new RuntimeException("Unexpected response or unauthorized read on $action ($expected)");
        }
        return $response;
    }
    $calls=0;
    $enabled=true;
    $fail=false;
    $rules=[];
    $params=['range'=>'current','resume'=>'token','hours'=>6];
    foreach ([0,null,'1x',true,-1] as $uid) expectStatus('report',401);
    $uid='1';
    $enabled=false;
    expectStatus('report',404);
    $enabled=true;
    expectStatus('report',200);
    $uid=2;
    expectStatus('report',404);
    $rules=['auth_six_product_check_view'];
    expectStatus('report',404);
    $rules[]='auth_product_management_view';
    expectStatus('report',200);
    expectStatus('scan',404);
    expectStatus('schedule',404);
    $rules[]='auth_six_product_check_scan';
    if (expectStatus('scan',200)->body['data']['value']!=='token') throw new RuntimeException('resume');
    expectStatus('schedule',404);
    $rules[]='auth_six_product_check_schedule';
    if (expectStatus('schedule',200)->body['data']['value']!==6) throw new RuntimeException('hours');
    $params['hours']=$params['resume']='invalid';
    expectStatus('schedule',400);
    expectStatus('scan',400);
    $fail=true;
    expectStatus('report',500);
    echo "PASS six_product_check admin authentication, disabled plugin, authorization, parameters, internal errors\n";
}
