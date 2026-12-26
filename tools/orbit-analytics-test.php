<?php
/** Network-free admin integration check. Run against a disposable WordPress installation. */
use Infinity\Orbit\Analytics as Home;
if (getenv('INFINITY_ANALYTICS_TESTING') !== '1' || !is_file(getenv('WP_TEST_ROOT').'/wp-load.php')) exit(1);
define('WP_ADMIN', true);
$_SERVER += ['HTTP_HOST'=>'localhost','SERVER_NAME'=>'localhost','REQUEST_URI'=>'/wp-admin/','REQUEST_METHOD'=>'GET'];
require getenv('WP_TEST_ROOT').'/wp-load.php';
function verify_condition($ok, $what) {
    if (!$ok) throw new RuntimeException($what);
}
verify_condition(Home\window('2026-12-25') === null, 'Before start');
verify_condition(Home\window('2026-12-27')['days'] === 2, 'Inclusive dates');
verify_condition(Home\window('2027-01-31')['days'] === 28, 'Frozen after day 28');
verify_condition(Home\window('2027-01-31',4)['startDate']==='2027-01-16','Last week');
verify_condition(Home\window('2027-01-01',2)===null,'No future rows');
verify_condition(Home\report_rows(['rowCount'=>3],[],[])===null, 'No partial reports');
verify_condition(Home\report_rows(['rows'=>[['metricValues'=>[]]],'metricHeaders'=>[['name'=>'eventCount']]],[],['eventCount'])===null,'Missing metrics cannot be zero');
verify_condition(count(Home\ARTICLES)===10, 'All ten picks');
$primary = array_filter(json_decode(file_get_contents(dirname(__DIR__).'/inc/orbit/picks.json'),true),static fn($p)=>!$p['extra']);
verify_condition(array_keys($primary) === array_keys(Home\ARTICLES), 'Launch cohort');
$pair = openssl_pkey_new(['private_key_bits'=>2048]);
openssl_pkey_export($pair,$pem);
define('INFINITY_GA_SERVICE_ACCOUNT',json_encode(['client_email'=>'test@example.invalid','private_key'=>$pem]));
add_filter('infinity_net_pre_request', static function ($unused,$url,$body) {
    if (str_contains($url,'oauth2.')) return ['access_token'=>'dummy'];
    $slug = array_key_first(Home\ARTICLES);
    $d = array_column($body['dimensions'],'name');
    $m = array_column($body['metrics'],'name');
    if ($d === ['pagePath']) {
        $rows=count($m)===2 ? [['/',350,610],['/'.$slug.'/',9,92]] : [['/'.$slug.'/',6]];
    } elseif (count($d)===1) {
        $rows=[[Home\EVENT_VIEW,19],[Home\EVENT_CLICK,5]];
    } else {
        $rows=[
            [Home\EVENT_VIEW,$slug,'featured/1','orbit_normal',20],
            [Home\EVENT_CLICK,$slug,'featured/1','orbit_normal',3],
            [Home\EVENT_VIEW,$slug,'Game dev/1','orbit_normal',4],
            [Home\EVENT_CLICK,$slug,'Game dev/1','orbit_normal',2],
            [Home\EVENT_VIEW,$slug,'featured/1','orbit_check',6],
            [Home\EVENT_CLICK,$slug,'featured/1','orbit_automated',7],
            [Home\EVENT_VIEW,'(not set)','(not set)','(not set)',999],
        ];
    }
    $values = static fn($items)=>array_map(static fn($v)=>['value'=>(string)$v],$items);
    return ['dimensionHeaders'=>$body['dimensions'],'metricHeaders'=>$body['metrics'],
      'rows'=>array_map(static fn($a)=>['dimensionValues'=>$values(array_slice($a,0,count($d))),
           'metricValues'=>$values(array_slice($a,count($d)))], $rows)];
},10,3);
$report=Home\collect(Home\window('2027-01-26'));
verify_condition($report['before']===['startDate'=>'2026-11-27','endDate'=>'2026-12-24'],'Baseline');
$one=reset($report['rows']);
verify_condition($one['view']==20 && $one['click']==3 && $one['topic']==4 && $one['topic_click']==2,'Card separation');
verify_condition($one['pages']==9 && $one['prior']==6 && $one['seconds']==92,'Reading and baseline');
verify_condition($report['qa'][Home\EVENT_VIEW]==6 && $report['flagged'][Home\EVENT_CLICK]==7 && $report['unknown'][Home\EVENT_VIEW]==999,'Excluded observations');
wp_set_current_user(1);
add_filter('wp_date', static fn($date,$format)=>$format === 'Y-m-d' ? '2027-01-23' : $date, 10, 2);
ob_start(); Home\render(); $html=ob_get_clean();
verify_condition(str_contains($html, '15.0%') && str_contains($html, '19 / 5'), 'Dashboard rates');
echo "Homepage article dashboard checks passed.\n";
