<?php
/**
 * Checks for the all-sites view (inc/analytics-network.php) against a
 * disposable, real WordPress. Google is never called: requests go
 * through the infinity_net_pre_request filter to a stand-in, and the
 * service-account key is a throwaway one generated here.
 *
 * INFINITY_ANALYTICS_TESTING=1 WP_TEST_ROOT=/path/to/wordpress php tools/analytics-network-test.php
 */

if ('1' !== getenv('INFINITY_ANALYTICS_TESTING')) {
    throw new RuntimeException('Use a disposable WordPress installation and set INFINITY_ANALYTICS_TESTING=1.');
}
if (!defined('ABSPATH')) {
    $root = getenv('WP_TEST_ROOT');
    if (!$root || !is_file($root . '/wp-load.php')) {
        throw new RuntimeException('WP_TEST_ROOT must point to an installed WordPress instance.');
    }
    $_SERVER['HTTP_HOST']      = $_SERVER['HTTP_HOST'] ?? 'localhost';
    $_SERVER['SERVER_NAME']    = $_SERVER['SERVER_NAME'] ?? 'localhost';
    $_SERVER['REQUEST_URI']    = '/';
    $_SERVER['REQUEST_METHOD'] = 'GET';
    require $root . '/wp-load.php';
}
if (!function_exists('infinity_net_compute')) {
    throw new RuntimeException('Activate the Infinity theme containing inc/analytics-network.php first.');
}

$checks   = 0;
$failures = array();
function check($ok, $label, $actual = null) {
    global $checks, $failures;
    $checks++;
    if (!$ok) {
        $failures[] = $label . (null === $actual ? '' : ' — got ' . var_export($actual, true));
    }
}

/* ---- The site list matches tools/ga4-sites.json ------------------------- */

$json = json_decode((string) file_get_contents(dirname(__DIR__) . '/tools/ga4-sites.json'), true);
$want = array();
foreach ($json['sites'] as $s) {
    $want[$s['key']] = array($s['domain'], $s['match'], $s['propertyId'], $s['outcomes'], !empty($s['hub']));
}
$have = array();
foreach (infinity_net_sites() as $k => $s) {
    $have[$k] = array($s['domain'], $s['match'], $s['propertyId'], $s['outcomes'], !empty($s['hub']));
}
check($want === $have, 'infinity_net_sites() matches tools/ga4-sites.json', array($want, $have));

/* ---- Key handling --------------------------------------------------------- */

check(!infinity_net_configured() && null === infinity_net_report(30), 'no key: not configured and no report');

$pkey = openssl_pkey_new(array('private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA));
openssl_pkey_export($pkey, $pem);
$pub  = openssl_pkey_get_details($pkey)['key'];
$acct = array('client_email' => 'reports@example-project.iam.gserviceaccount.com', 'private_key' => $pem);

putenv('GA_SERVICE_ACCOUNT_KEY=' . base64_encode(wp_json_encode(array('client_email' => $acct['client_email'], 'private_key' => str_replace("\n", '\n', $pem)))));
$got = infinity_net_account();
check(!is_wp_error($got) && $got['private_key'] === $pem, 'base64 key from the environment, with escaped newlines', is_wp_error($got) ? $got->get_error_code() : null);
putenv('GA_SERVICE_ACCOUNT_KEY={"client_email":"x"}');
check('infinity_net_bad_key' === infinity_net_account()->get_error_code(), 'a key without private_key is refused');
putenv('GA_SERVICE_ACCOUNT_KEY=' . wp_json_encode($acct));
check(infinity_net_configured(), 'raw JSON key from the environment');

$jwt = infinity_net_assertion($acct, 1700000000);
list($h, $c, $sig) = explode('.', $jwt);
$claims = json_decode(base64_decode(strtr($c, '-_', '+/')), true);
check(1 === openssl_verify("$h.$c", base64_decode(strtr($sig, '-_', '+/')), $pub, OPENSSL_ALGO_SHA256), 'JWT is signed RS256 with the key');
check('https://www.googleapis.com/auth/analytics.readonly' === $claims['scope'] && 1700003600 === $claims['exp'] && $acct['client_email'] === $claims['iss'], 'JWT asks only for read-only analytics, for an hour', $claims);

/* ---- The report, through a stand-in for Google ----------------------------- */

$calls = array();
$deny  = array();
$fake  = function ($pre, $url, $body) use (&$calls, &$deny, $pub) {
    $calls[] = $url;
    if (false !== strpos($url, 'oauth2.googleapis.com')) {
        list($h, $c, $sig) = explode('.', $body['assertion']);
        return 1 === openssl_verify("$h.$c", base64_decode(strtr($sig, '-_', '+/')), $pub, OPENSSL_ALGO_SHA256)
            ? array('access_token' => 'test-token') : new WP_Error('infinity_net_http_401', 'refused');
    }
    preg_match('#properties/(\d+):runReport#', $url, $m);
    if (in_array($m[1], $deny, true)) {
        return new WP_Error('infinity_net_http_403', 'Google refused access (HTTP 403): the service account needs the Viewer role on this property.');
    }
    $dims = array_column($body['dimensions'], 'name');
    $rows = array();
    $t0   = strtotime($body['dateRanges'][0]['startDate']);
    $t1   = strtotime($body['dateRanges'][0]['endDate']);
    for ($t = $t0; $t <= $t1; $t += DAY_IN_SECONDS) {
        $d = array(array('value' => date('Ymd', $t)));
        if (array('date', 'eventName') === $dims) {
            $rows[] = array('dimensionValues' => array_merge($d, array(array('value' => $body['dimensionFilter']['filter']['inListFilter']['values'][0]))), 'metricValues' => array(array('value' => '2')));
        } elseif (isset($body['dimensionFilter']['filter']['stringFilter'])) {
            $rows[] = array('dimensionValues' => $d, 'metricValues' => array(array('value' => '1')));
        } else {
            $rows[] = array('dimensionValues' => $d, 'metricValues' => array(array('value' => '10'), array('value' => '8'), array('value' => '6'), array('value' => '20')));
        }
    }
    return array(
        'dimensionHeaders' => array_map(function ($n) { return array('name' => $n); }, $dims),
        'metricHeaders'    => array_map(function ($m) { return array('name' => $m['name']); }, $body['metrics']),
        'rows'             => $rows,
        'rowCount'         => count($rows),
    );
};
add_filter('infinity_net_pre_request', $fake, 10, 3);

infinity_net_token(true);
$r = infinity_net_compute(7);
check(7 === count($r['dates']) && current_time('Y-m-d') === end($r['dates']), 'seven days ending today', $r['dates']);
$hub = $r['sites']['hub'];
check(null === $hub['error'] && 70 === $hub['cur']['sessions'] && 70 === $hub['prev']['sessions'], 'sessions split into this period and the one before', array($hub['cur'], $hub['prev']));
check(56 === $hub['cur']['users'] && 42 === $hub['cur']['engaged'] && 140 === $hub['cur']['views'], 'users, engaged sessions and pageviews', $hub['cur']);
check(array(14, 14) === $hub['outcomes']['wishlist_click'] && array(0, 0) === $hub['outcomes']['sign_up'], 'outcomes by event, both periods', $hub['outcomes']);
check(null === $hub['from_hub'] && array(7, 7) === $r['sites']['etu']['from_hub'], 'sessions arriving from the hub, on the other sites only', $r['sites']['etu']['from_hub']);
check(10 === $r['sites']['parkers']['daily'][end($r['dates'])]['sessions'], 'daily series', $r['sites']['parkers']['daily']);
check(1 === count(array_filter($calls, function ($u) { return false !== strpos($u, 'oauth2'); })), 'one sign-in for every site', count($calls));

// One property without access: that site alone shows why
$deny = array('519122527');
infinity_net_token(true);
$r = infinity_net_compute(7);
check(false !== strpos((string) $r['sites']['landscaping']['error'], 'Viewer role') && null === $r['sites']['etu']['error'], 'a property without access fails alone', array_column($r['sites'], 'error'));

// A key Google rejects: every site says so, and Google is asked once
$deny  = array();
$calls = array();
$other = openssl_pkey_new(array('private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA));
openssl_pkey_export($other, $other_pem);
putenv('GA_SERVICE_ACCOUNT_KEY=' . wp_json_encode(array('client_email' => $acct['client_email'], 'private_key' => $other_pem)));
infinity_net_token(true);
$r = infinity_net_compute(7);
check(4 === count(array_filter(array_column($r['sites'], 'error'))) && 1 === count($calls), 'a rejected key fails every site after one request', array(array_column($r['sites'], 'error'), count($calls)));
putenv('GA_SERVICE_ACCOUNT_KEY=' . wp_json_encode($acct));
infinity_net_token(true);

/* ---- Rendering --------------------------------------------------------------- */

$admins = get_users(array('role' => 'administrator', 'number' => 1));
wp_set_current_user($admins ? $admins[0]->ID : 0);
set_error_handler(function ($no, $str, $file, $line) {
    if (false !== strpos($file, 'analytics-')) {
        throw new ErrorException($str, 0, $no, $file, $line);
    }
    return false;
});
try {
    $_GET = array('page' => 'infinity-analytics', 'days' => '7', 'refresh' => '1');
    ob_start();
    infinity_render_analytics_page();
    $html = ob_get_clean();
    check(false !== strpos($html, 'Daily trend') && false !== strpos($html, 'Telford Landscaping') && false !== strpos($html, 'data-metric="outcomes"'), 'overview shows every site in the trend');
    check(false === strpos($html, 'PRIVATE KEY') && false === strpos($html, 'test-token') && false === strpos($html, substr(base64_encode($pem), 40, 40)), 'neither the key nor the token reaches the page');
    ob_start();
    infinity_overview_render_widget();
    $html = ob_get_clean();
    check(false !== strpos($html, 'All your sites') && false !== strpos($html, 'Parker'), 'widget lists every site');

    putenv('GA_SERVICE_ACCOUNT_KEY');
    ob_start();
    infinity_render_analytics_page();
    $html = ob_get_clean();
    check(false !== strpos($html, 'INFINITY_GA_SERVICE_ACCOUNT') && false === strpos($html, 'data-metric="outcomes"'), 'without a key: this site’s trend and how to connect the others');
} catch (Throwable $e) {
    ob_end_clean();
    check(false, 'renders without PHP warnings', $e->getMessage() . ' at ' . $e->getFile() . ':' . $e->getLine());
}
restore_error_handler();

remove_filter('infinity_net_pre_request', $fake, 10);
foreach (array(7, 30) as $d) {
    delete_transient('infinity_net_' . INFINITY_NET_REPORT_VERSION . '_' . $d);
    delete_transient('infinity_aud_' . INFINITY_RUM_DB_VERSION . '_' . INFINITY_AUD_REPORT_VERSION . '_' . $d);
}
wp_clear_scheduled_hook('infinity_net_refresh');

echo $checks - count($failures), '/', $checks, " all-sites checks passed\n";
if ($failures) {
    echo "FAILED:\n  - ", implode("\n  - ", $failures), "\n";
    exit(1);
}
