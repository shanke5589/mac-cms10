<?php
// Temporary helper to dump distinct vod_area values by type_id_1
// SECURITY: require a token parameter to run
// Support CLI invocation: parse key=value args into $_GET
if (PHP_SAPI === 'cli') {
    global $argv;
    $cliParams = [];
    foreach ($argv as $i => $arg) {
        if ($i === 0) continue;
        if (strpos($arg, '=') !== false) {
            list($k,$v) = explode('=', $arg, 2);
            $cliParams[$k] = $v;
        }
    }
    // emulate QUERY_STRING for ThinkPHP routing
    $_SERVER['REQUEST_URI'] = '/tmp_rovodev_dump_vod_area.php';
    $_SERVER['QUERY_STRING'] = http_build_query($cliParams);
    foreach ($cliParams as $k=>$v) { $_GET[$k]=$v; }
}

$token = isset($_GET['token']) ? $_GET['token'] : '';
$expected = 'area_dump_rovodev_2025';
if ($token !== $expected) {
    if (PHP_SAPI !== 'cli') {
        http_response_code(403);
        header('Content-Type: text/plain; charset=utf-8');
    }
    echo 'forbidden';
    exit;
}

// Bootstrap ThinkPHP
define('ENTRANCE','index');
define('APP_PATH', __DIR__ . '/application/');
require __DIR__ . '/thinkphp/start.php';

use think\Db;

header('Content-Type: application/json; charset=utf-8');
$typeId1 = isset($_GET['type_id_1']) ? intval($_GET['type_id_1']) : 3; // default 3

try {
    $rows = Db::table('mac_vod')
        ->distinct(true)
        ->field('vod_area')
        ->where(['type_id_1' => $typeId1])
        ->select();

    $areas = [];
    foreach ($rows as $r) {
        if (!empty($r['vod_area'])) {
            $areas[] = trim($r['vod_area']);
        }
    }
    // unique, reindex
    $areas = array_values(array_unique($areas));

    echo json_encode([
        'code' => 1,
        'msg'  => 'ok',
        'type_id_1' => $typeId1,
        'count' => count($areas),
        'rows' => $areas,
    ], JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
} catch (\Throwable $e) {
    http_response_code(500);
    echo json_encode([
        'code' => 0,
        'msg'  => 'error: ' . $e->getMessage(),
    ], JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
}
