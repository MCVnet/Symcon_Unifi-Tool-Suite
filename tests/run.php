<?php

// Execute directly with PHP. All data is synthetic, all network calls are intercepted.
function check($ok, string $what): void
{
    global $count;
    if (!$ok) {
        throw new Exception($what);
    }
    ++$count;
}
$count = 0;
const KL_WARNING = 1;
function IPS_SemaphoreEnter($key, $ms)
{
    return true;
}
function IPS_SemaphoreLeave($key)
{
}
function IPS_GetObjectIDByIdent($id, $parent) { return false; }
function IPS_GetChildrenIDs($id)
{
    return [];
}
class IPSModule
{
    public $InstanceID = 12345;
    public $props = [];
    public $values = [];
    public $buffers = [];
    public $responses = [];
    public $requests = [];
    public $logs = [];
    public function Create()
    {
    }
    public function ApplyChanges()
    {
    }
    public function __call($method, $args)
    {
        $id = $args[0] ?? '';
        if ($method === 'RegisterAttributeString' || $method === 'WriteAttributeString') {
            $this->buffers[$id] = $args[1];
        } elseif ($method === 'ReadAttributeString') {
            return $this->buffers[$id];
        } elseif (str_starts_with($method, 'RegisterProperty')) {
            $this->props[$id] = $args[1];
        } elseif (str_starts_with($method, 'ReadProperty')) {
            return $this->props[$id];
        } elseif ($method === 'SendDataToParent') {
            $r = json_decode($id, true);
            $this->requests[] = $r;
            return json_encode($this->responses[$r['op']] ?? ['data' => []]);
        } elseif ($method === 'GetBuffer') {
            return $this->buffers[$id] ?? '';
        } elseif ($method === 'UpdateFormField') {
            $this->buffers['FormValue'] = $args[2];
        } elseif ($method === 'SetBuffer') {
            $this->buffers[$id] = $args[1];
        } elseif ($method === 'GetValue') {
            return $this->values[$id] ?? false;
        } elseif ($method === 'SetValue') {
            $this->values[$id] = $args[1];
        } elseif ($method === 'LogMessage') {
            $this->logs[] = $id;
        } elseif (!in_array($method, ['EnableAction', 'RegisterTimer', 'ConnectParent', 'SetStatus', 'MaintainVariable', 'RegisterVariableBoolean', 'RegisterVariableInteger', 'SetTimerInterval', 'SendDebug', 'ReloadForm'], true)) {
            throw new Exception($method);
        }
    }
}
$mac = '02:00:00:00:00:01';
$id = 'M020000000001_';
$ids = [json_decode(file_get_contents(__DIR__.'/../library.json'), true)['id']];
foreach (glob(__DIR__.'/../*/module.json') as $file) {
    $meta = json_decode(file_get_contents($file), true, 512, JSON_THROW_ON_ERROR);
    $ids[] = $meta['id'];
    require dirname($file).'/module.php';
    $class = str_replace(' ', '', $meta['name']);
    $m = new $class();
    $m->Create();
    $form = json_decode($m->GetConfigurationForm(), true, 512, JSON_THROW_ON_ERROR);
    $fields = $form['elements'];
    foreach ($form['elements'] as $element) {
        $fields = array_merge($fields, $element['items'] ?? []);
    }
    check(!array_diff(array_keys($m->props), array_column($fields, 'name')), $class.' form');
    $m->props['Targets'] = json_encode([['Mac' => $mac, 'Port' => 3]]);
    $m->ApplyChanges();
    $modules[$class] = $m;
}
check(count(array_unique($ids)) === 9, 'GUID');
$controller = clone $modules['UTSController'];
$controllerForm = json_decode($controller->GetConfigurationForm(), true);
check(array_column($controllerForm['elements'], 'name') === ['Host', 'User', 'Password', 'Site'], 'basic controller fields');
$controller->buffers['Sites'] = json_encode([['caption'=>'Test', 'value'=>'default']]);
$controller->props['Write'] = true;
$controllerForm = json_decode($controller->GetConfigurationForm(), true);
check(array_column($controllerForm['elements'], null, 'name')['Site']['type'] === 'Select', 'site selection');
check(array_column($controllerForm['elements'], 'expanded') === [true, false], 'active permissions visible');
$p = $modules['UTSPresence'];
$simple = clone $p;
$simple->responses['clients'] = ['data'=>[['mac'=>$mac, 'last_seen'=>time()]]];
check($simple->Refresh() && array_keys($simple->values) === [$id.'Present'], 'only presence by default');
$p->props['Diagnostics'] = true;
$p->ApplyChanges();
$p->responses['clients'] = ['data' => [['mac' => $mac]]];
check($p->Refresh() && $p->values[$id.'Present'], 'present');
$p->responses['clients'] = ['error' => 'offline'];
check(!$p->Refresh() && $p->values[$id.'Present'], 'offline controller');
$p->responses['clients'] = ['data' => []];
check($p->Refresh() && $p->values[$id.'Present'], 'delay');
$p->buffers['Missing'] = json_encode([$id => time() - 100]);
check($p->Refresh() && !$p->values[$id.'Present'] && $p->values['Changed'], 'absent');
$p->responses['clients'] = ['data'=>[['mac'=>$mac,'last_seen'=>time()*1000]]];
check($p->Refresh() && $p->values['ChangeCount'] === 3 && $p->values['Changed'], 'consecutive transitions');
$p->props['MaxAge'] = 120;
$p->responses['clients']['data'][0]['last_seen'] = time()-200;
check($p->Refresh() && str_contains($p->values[$id.'Reason'], 'Wartezeit'), 'stale client pending');
$pending = $p->buffers['Missing'];
$p->ApplyChanges();
check($p->buffers['Missing'] === $pending, 'preserve delay');
$p->props['Delay'] = 0;
check($p->Refresh() && !$p->values[$id.'Present'], 'stale client absent');
$p->responses['clients']['data'][0]['last_seen'] = time()*1000;
check($p->Refresh() && $p->values[$id.'Present'], 'fresh client');
$p->responses['clients']['data'][0]['is_online'] = false;
check($p->Refresh() && !$p->values[$id.'Present'], 'explicit offline');
foreach (['UTSClient', 'UTSClients'] as $name) {
    $m = $modules[$name];
    $m->responses['clients'] = ['data' => [['mac' => $mac, 'is_wired' => false, 'signal' => -62, 'tx_bytes' => 5000000000]]];
    check($m->Refresh() && $m->values[$id.'signal'] === -62 && $m->values[$id.'tx_bytes'] === 5000000000.0, 'wifi');
    $m->responses['clients'] = ['data' => [['mac' => $mac, 'is_wired' => true, 'sw_port' => 9]]];
    check($m->Refresh() && $m->values[$id.'sw_port'] === 9, 'lan');
}
$m = $modules['UTSDevice'];
$m->responses['devices'] = ['data' => [['mac' => $mac, 'state' => 1, 'system-stats' => ['cpu' => '23.4'], 'wan1' => ['rx_packets' => 123]]]];
check($m->Refresh() && $m->values[$id.'cpu'] === 23.4 && $m->values[$id.'wan1_rx_packets'] === 123, 'hardware');
$m = $modules['UTSInternet'];
$m->responses['health'] = ['data' => [['subsystem' => 'wan', 'uptime_stats' => ['WAN2' => ['availability' => 98.5]]]]];
check($m->Refresh() && $m->values['WAN2_availability'] === 98.5, 'WAN2');
$m = $modules['UTSAccess'];
$m->responses['users'] = ['data' => [['mac' => $mac, 'blocked' => true]]];
check($m->Refresh() && !$m->values[$id.'Allowed'] && $m->values[$id.'Known'], 'blocked');
check($m->Unblock($mac) && !$m->values[$id.'Known'], 'pending feedback');
$m = $modules['UTSPoE'];
check($m->RequestAction('M020000000001P3_Cycle', true) && $m->requests[0]['port'] === 3, 'cycle');
try {
    $m->Cycle($mac, 4);
    throw new Exception('unconfigured port');
} catch (RuntimeException $e) {
}

class FakeController extends UTSController
{
    public $sequence = [];
    public $calls = [];
    protected function http(string $path, string $method, array $body, array &$session): array
    {
        $this->calls[] = [$path, $method, $body];
        $session['cookies'] = ['synthetic'];
        return array_shift($this->sequence);
    }
}
$f = new FakeController();
$f->Create();
$f->props['Host'] = 'controller.invalid';
$f->props['User'] = 'example';
$f->props['Password'] = 'synthetic-only';
$f->ApplyChanges();
$ok = [200, ['meta' => ['rc' => 'ok'], 'data' => []]];
$send = fn ($op, $args = []) => json_decode($f->ForwardData(json_encode(['DataID' => UTSBus::REQUEST, 'op' => $op] + $args)), true);
check(isset($send('cycle', ['mac' => $mac, 'port' => 3])['error']) && !$f->calls, 'write guard');
$f->sequence = [$ok, [401, null], $ok, $ok];
check(isset($send('clients')['data']) && count($f->calls) === 4 && $f->calls[3][0] === '/proxy/network/api/s/default/stat/sta', 'login retry');
$f->props['Write'] = true;
$f->sequence = [$ok, $ok, $ok];
foreach ([true, false] as $allow) {
    $send('access', compact('mac', 'allow'));
    check(end($f->calls)[2]['cmd'] === ($allow ? 'unblock-sta' : 'block-sta'), 'access command');
}
$send('cycle', ['mac' => $mac, 'port' => 3]);
check(end($f->calls)[2] === ['cmd' => 'power-cycle', 'mac' => $mac, 'port_idx' => 3], 'port command');
$f->props['Forwarding'] = true;
$f->sequence = [[200, ['meta' => ['rc' => 'ok'], 'data' => [['_id' => 'abc']]]], $ok];
$send('rule', ['id' => 'abc', 'enabled' => false]);
check(end($f->calls) === ['/proxy/network/api/s/default/rest/portforward/abc', 'PUT', ['enabled' => false]], 'rule');
$f->props['Legacy'] = true;
$f->ApplyChanges();
$f->sequence = [$ok, [403, null]];
check(isset($send('devices')['error']) && end($f->calls)[0] === '/api/s/default/stat/device', 'legacy / forbidden');
check(!str_contains(json_encode($f->logs), 'synthetic'), 'sensitive logging');
$f->sequence = [[404, null], [200, ['meta' => ['rc' => 'ok'], 'data' => [
    ['name' => 'other', 'health' => [['subsystem' => 'wrong']]],
    ['name' => 'default', 'health' => [['subsystem' => 'wan']]]
]]]];
check($send('health')['data'] === [['subsystem' => 'wan']], 'selected site fallback');
$m->props['Targets'] = json_encode([['Mac' => $mac, 'Port' => 3, 'Range' => true]]);
check($m->Cycle($mac, 1) && $m->Cycle($mac, 3), 'port range');
$m = $modules['UTSClients'];
$m->props['Targets'] = json_encode([['Mac' => $mac], ['Mac' => '02:00:00:00:00:02']]);
check($m->Refresh() && $m->values[$id.'Online'] && !$m->values['M020000000002_Online'], 'multi-client');
$m->Discover();
$form = json_decode($m->GetConfigurationForm(),true);
check($form['elements'][2]['columns'][1]['edit']['options'][0]['value'] === $mac,'selection');
$f->sequence = [[200, ['meta'=>['rc'=>'ok'], 'data'=>[
    ['mac'=>$mac, 'hostname'=>'example', 'last_seen'=>123],
    ['mac'=>'02:00:00:00:00:02']
]]]];
check($send('clients', ['targets'=>[$mac], 'presence'=>true])['data'] === [['mac'=>$mac, 'last_seen'=>123]], 'minimal presence payload');
$f->sequence = [[403,null],[403,null]];
$n = count($f->logs);
$send('clients');
$send('clients');
check(count($f->logs) === $n + 1, 'repeated error');
try {
    $modules['UTSPoE']->RequestAction('M020000000001P3_Cycle', 'false');
    throw new Exception('invalid action accepted');
} catch (InvalidArgumentException $expected) {
    check(true, 'invalid switch rejected');
}
$gateway = [
    'wan1'=>['ifname'=>'eth8','ip'=>'192.0.2.1','speed'=>1000,'up'=>true],
    'wan2'=>['ifname'=>'eth9','ip'=>'198.51.100.1','speed'=>2500,'up'=>true],
    'geo_info'=>['WAN'=>['isp_name'=>'A','isp_organization'=>'Org A'], 'WAN2'=>['isp_name'=>'B']],
    'last_geo_info'=>['WAN2'=>['isp_organization'=>'Org B']],
    'last_wan_status'=>['WAN'=>'online','WAN2'=>'offline'],
    'speedtest-status'=>['source_interface'=>'if!eth9','rundate'=>1700000000,'xput_download'=>42,'xput_upload'=>9]
];
$history = [
    ['wan_networkgroup'=>'WAN2','time'=>1700000200000,'download_mbps'=>250,'upload_mbps'=>30],
    ['wan_networkgroup'=>'WAN','time'=>1700000100000,'download_mbps'=>100,'upload_mbps'=>20],
    ['wan_networkgroup'=>'WAN2','time'=>1699999999000,'download_mbps'=>7,'upload_mbps'=>2]
];
$f->props['Legacy'] = false;
$f->ApplyChanges();
$deviceReply = [200,['meta'=>['rc'=>'ok'],'data'=>[$gateway]]];
$f->sequence = [$ok,$deviceReply,[200,['data'=>$history]]];
$details = $send('wanDetails',['speed'=>true]);
check(end($f->calls)[0] === '/proxy/network/v2/api/site/default/speedtest','speedtest path');
$internet = $modules['UTSInternet'];
$internet->responses['wanDetails'] = $details;
$internet->responses['health']['data'][0]['isp_name'] = 'Global';
check($internet->Refresh() && $internet->values['WAN1_isp_name']==='A' && $internet->values['WAN2_isp_name']==='B','providers');
check($internet->values['isp_name']==='Global' && $internet->values['WAN2_isp_organization']==='Org B','organization');
check($internet->values['WAN1_status']==='online' && $internet->values['WAN2_status']==='offline' && $internet->values['WAN2_up'],'link independent of internet');
check($internet->values['WAN1_speed']===1000 && $internet->values['WAN2_speed']===2500,'link speeds');
check($internet->values['WAN2_xput_down']===250.0 && $internet->values['WAN1_xput_up']===20.0 && $internet->values['WAN2_speedtest_lastrun']===1700000200,'latest grouped tests');
$f->sequence = [$deviceReply,[404,null]];
$fallback = $send('wanDetails',['speed'=>true])['data'];
check($fallback[2]['xput_down']===42 && !isset($fallback[1]['xput_down']),'interface fallback');
$gateway['speedtest-status']['source_interface'] = 'unknown';
unset($gateway['geo_info']['WAN2']);
$missing = UTSWan::collect([$gateway], []);
check(!isset($missing[2]['isp_name']) && !isset($missing[1]['xput_down']) && !isset($missing[2]['xput_down']),'no guessing');
$internet->values = [];
$internet->props['WAN2'] = false;
$internet->props['Speed'] = false;
check($internet->Refresh() && !isset($internet->values['WAN2_status']) && !isset($internet->values['WAN1_xput_up']),'WAN options');
$f->sequence = [[500, null], $ok];
check($send('clients')['data'] === [] && !$f->sequence, 'temporary HTTP 500');
$f->sequence = [[200, null], $ok];
check($send('clients')['data'] === [] && !$f->sequence, 'temporary invalid JSON');
$f->sequence = [[500, null], [500, null]];
$failure = $send('clients');
check(str_contains($failure['error'], 'Serverfehler') && $failure['logged'], 'persistent 500');
$simple->responses['clients'] = $failure;
$before = count($simple->logs);
check(!$simple->Refresh() && $simple->values[$id.'Present'] && count($simple->logs) === $before, 'no false absence or duplicate warning');
$f->sequence = [[200, ['meta'=>['rc'=>'error']]], [200, ['meta'=>['rc'=>'error']]]];
check(str_contains($send('clients')['error'], 'API-Fehler'), 'HTTP 200 API error');
$f->sequence = [[500,null],$ok];
check(isset($send('cycle',['mac'=>$mac,'port'=>3])['error']) && count($f->sequence) === 1, 'no retry on power cycle');
echo "$count Prüfungen erfolgreich\n";
