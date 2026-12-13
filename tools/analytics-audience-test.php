<?php
/**
 * Integration checks for first-party analytics (inc/analytics-rum.php
 * and inc/analytics-audience.php) against a disposable, real WordPress.
 *
 * Activate Infinity first, then run:
 * INFINITY_ANALYTICS_TESTING=1 WP_TEST_ROOT=/path/to/wordpress php tools/analytics-audience-test.php
 *
 * Never run against a production database: this empties the RUM events
 * table.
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
if (!function_exists('infinity_aud_compute')) {
    throw new RuntimeException('Activate the Infinity theme containing inc/analytics-audience.php first.');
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

global $wpdb;
$table = infinity_rum_table();

/* ---- Upgrade from the v2 table keeps rows ------------------------------- */

infinity_rum_create_table();
$wpdb->query("DELETE FROM $table");
$wpdb->query("ALTER TABLE $table DROP COLUMN channel, DROP COLUMN utm_src, DROP COLUMN utm_med, DROP COLUMN utm_camp, DROP COLUMN visitor, DROP COLUMN tz, DROP COLUMN lang, DROP COLUMN ctype, DROP COLUMN section, DROP COLUMN val");
update_option('infinity_rum_db_version', '2');
$wpdb->insert($table, array('ts' => current_time('mysql'), 'event' => 'view', 'session' => 'legacy', 'path' => '/', 'ref' => 'news.ycombinator.com', 'device' => 'desktop'));
infinity_rum_maybe_upgrade();
$cols = $wpdb->get_col("DESCRIBE $table");
check(in_array('channel', $cols, true) && in_array('val', $cols, true), 'v2 → v3 upgrade adds the new columns');
check('1' === (string) $wpdb->get_var("SELECT COUNT(*) FROM $table WHERE session = 'legacy'"), 'upgrade keeps existing rows');
check(INFINITY_RUM_DB_VERSION === get_option('infinity_rum_db_version'), 'upgrade records the version');

/* ---- Channels ------------------------------------------------------------ */

$channel_cases = array(
    array('', '', '', 'direct'), array('www.google.com', '', '', 'search'), array('google.co.uk', '', '', 'search'),
    array('com.google.android.googlequicksearchbox', '', '', 'search'), array('gemini.google.com', '', '', 'ai'),
    array('mail.google.com', '', '', 'email'), array('chatgpt.com', '', '', 'ai'), array('', 'chatgpt.com', '', 'ai'),
    array('www.perplexity.ai', '', '', 'ai'), array('t.co', '', '', 'social'), array('news.ycombinator.com', '', '', 'social'),
    array('old.reddit.com', '', '', 'social'), array('', 'reddit', '', 'social'), array('duckduckgo.com', '', '', 'search'),
    array('store.steampowered.com', '', '', 'own'), array('', 'newsletter', 'email', 'email'), array('', 'google', 'cpc', 'paid'),
    array('someblog.net', '', '', 'referral'), array('notgoogle.com', '', '', 'referral'), array('bsky.app', '', '', 'social'),
);
foreach ($channel_cases as $c) {
    $got = infinity_rum_channel($c[0], $c[1], $c[2]);
    check($got === $c[3], 'channel ' . json_encode(array_slice($c, 0, 3)) . ' is ' . $c[3], $got);
}

check('black holes' === infinity_rum_clean_query("  Black \n HOLES "), 'search terms are lower-cased and single-spaced');
check('' === infinity_rum_clean_query('me@example.com'), 'email-like search terms are dropped');
check('' === infinity_rum_clean_query('call 555-123-4567'), 'phone-like search terms are dropped');
check('apollo 11' === infinity_rum_clean_query('Apollo 11'), 'short numbers survive');

/* ---- Ingest -------------------------------------------------------------- */

$wpdb->query("DELETE FROM $table");
$ip = 0;
function beacon($data, $ts = null) {
    global $wpdb, $ip;
    $_SERVER['REMOTE_ADDR'] = '10.9.' . intdiv(++$ip, 250) . '.' . ($ip % 250);
    $req = new WP_REST_Request('POST', '/infinity/v1/rum');
    $req->set_body(wp_json_encode($data));
    $before = (int) $wpdb->insert_id;
    $res    = infinity_rum_ingest($req);
    if ($ts && $wpdb->insert_id && (int) $wpdb->insert_id !== $before) {
        $wpdb->update(infinity_rum_table(), array('ts' => $ts), array('id' => $wpdb->insert_id));
    }
    return $res->get_status();
}

check(204 === beacon(array('e' => 'view', 's' => 'hostile', 'p' => '/x', 'tz' => '<script>', 'l' => 'en; DROP', 'vt' => 'admin', 'u' => array('s' => '<img src=x>', 'm' => 'EMAIL', 'c' => str_repeat('c', 300)))), 'hostile view is accepted after cleaning');
$row = $wpdb->get_row("SELECT * FROM $table WHERE session = 'hostile'");
check($row && '' === $row->tz && '' === $row->lang && '' === $row->visitor, 'bad tz, language and visitor values are dropped', $row);
check($row && 'email' === $row->channel && 'img_srcx' === $row->utm_src && 60 === strlen($row->utm_camp), 'UTM tags are cleaned and capped', $row);
check(204 === beacon(array('e' => 'search', 's' => 'hostile', 't' => 'mail bob@x.com', 'n' => 2)) && '0' === (string) $wpdb->get_var("SELECT COUNT(*) FROM $table WHERE event = 'search'"), 'email-like searches are not stored');
check(400 === beacon(array('e' => 'nope')), 'unknown events are refused');
$wpdb->query("DELETE FROM $table");

/* ---- Aggregation ---------------------------------------------------------- */

$now = current_time('timestamp');
$at  = function ($days_ago, $sec = 0) use ($now) {
    return date('Y-m-d H:i:s', $now - $days_ago * DAY_IN_SECONDS + $sec);
};
$home = home_url('/');
$view = function ($s, $path, $ref, $ts, $extra = array()) {
    beacon($extra + array('e' => 'view', 's' => $s, 'p' => $path, 'r' => $ref, 'd' => 'desktop', 'vt' => 'new', 'tz' => 'Europe/Berlin', 'l' => 'de-DE', 'c' => 'article', 'sec' => 'cosmology'), $ts);
};
$exit = function ($s, $path, $eng, $scroll, $ts) {
    beacon(array('e' => 'exit', 's' => $s, 'p' => $path, 'd' => 'desktop', 'eng' => $eng, 'sc' => $scroll, 'c' => 'article', 'sec' => 'cosmology'), $ts);
};

// s1: Google → /a → /b → /a(reload-free) → /c; engaged, read /a
$view('s1', '/a/', 'https://www.google.com/', $at(2));
$exit('s1', '/a/', 60, 90, $at(2, 61));
$view('s1', '/b/', $home . 'a/', $at(2, 62));
$exit('s1', '/b/', 5, 10, $at(2, 70));
$view('s1', '/b/', $home . 'b/', $at(2, 71)); // reload: one step
$view('s1', '/c/', $home . 'b/', $at(2, 80));
// s2: Google → /a, bounced (4s)
$view('s2', '/a/', 'https://www.google.com/', $at(3), array('d' => 'mobile'));
$exit('s2', '/a/', 4, 20, $at(3, 5));
// s3: newsletter (UTM) → /, single page, 12s → engaged; returning
$view('s3', '/', '', $at(1), array('u' => array('s' => 'newsletter', 'm' => 'email', 'c' => 'dec'), 'vt' => 'ret', 'c' => 'home', 'sec' => 'home'));
$exit('s3', '/', 12, 30, $at(1, 13));
// s4: direct → 404, with a zero-result search
$view('s4', '/gone/', '', $at(1), array('c' => '404', 'sec' => '404'));
beacon(array('e' => 'search', 's' => 's4', 'p' => '/gone/', 't' => 'Dark Matter', 'n' => 0, 'c' => 'quick'), $at(1, 3));
// s5: started before the window (first view in it is internal): left out
$view('s5', '/b/', $home . 'a/', $at(1));
// s6: outside the 7-day window
$view('s6', '/a/', 'https://chatgpt.com/', $at(10));
// s7: legacy row without a channel: inferred from the referrer
$wpdb->insert($table, array('ts' => $at(2), 'event' => 'view', 'session' => 's7', 'path' => '/a/', 'ref' => 'news.ycombinator.com', 'device' => 'tablet'));
// s8: one page, short, but clicked out to a project: engaged by action
$view('s8', '/c/', 'https://bsky.app/', $at(1));
beacon(array('e' => 'click', 's' => 's8', 'p' => '/c/', 't' => 'store.steampowered.com'), $at(1, 2));
// s9: direct → homepage, saw the ETU block and the signup form, wishlisted
// on Steam from a homepage card and subscribed
$view('s9', '/', '', $at(1, 600), array('c' => 'home', 'sec' => 'home'));
beacon(array('e' => 'seen', 's' => 's9', 'p' => '/', 't' => 'project:etu'), $at(1, 603));
beacon(array('e' => 'click', 's' => 's9', 'p' => '/', 't' => 'home_apps:etu:primary:steam'), $at(1, 605));
beacon(array('e' => 'seen', 's' => 's9', 'p' => '/', 't' => 'subscribe-band'), $at(1, 610));
beacon(array('e' => 'subscribe', 's' => 's9', 'p' => '/', 't' => 'post-end'), $at(1, 612));

$r = infinity_aud_compute($at(7), $at(0, 1));

check(7 === $r['sessions'], 'seven sessions in the window (internal-start and out-of-window ones left out)', $r['sessions']);
check(4 === $r['engaged'], 'engaged = 2+ pages (s1), 10+ seconds (s3) or an action (s8, s9)', $r['engaged']);
check(2 === $r['channels']['search']['sessions'], 'two search sessions', $r['channels']);
check(isset($r['channels']['email']) && 1 === $r['channels']['email']['sessions'], 'UTM email session', $r['channels']);
check(isset($r['channels']['social']) && 2 === $r['channels']['social']['sessions'], 'legacy HN row and bsky.app count as social', $r['channels']);
check(isset($r['campaigns']['dec']), 'campaign recorded', array_keys($r['campaigns']));
check(3 === $r['landing']['/a/']['sessions'] && 1 === $r['landing']['/a/']['engaged'], '/a/ landed on 3 times, 1 engaged', $r['landing']['/a/']);
check(array('/b/' => 1) === $r['landing']['/a/']['next'], 'next page after /a/ is /b/', $r['landing']['/a/']['next']);
check(array('/a/ → /b/ → /c/' => 1) === $r['journeys'], 'journey collapses the reload', $r['journeys']);
check(1 === $r['depth'][4] && 6 === $r['depth'][1], 'session depth buckets', $r['depth']);
check(1 === $r['terms']['dark matter']['zero'], 'zero-result search counted', $r['terms']);
check(1 === $r['notfound']['/gone/']['hits'], '404 recorded', $r['notfound']);
check(1 === $r['pages']['/a/']['reads'], 'a read is 75% scrolled and 30+ seconds', $r['pages']['/a/']);
check(1 === $r['visitor']['ret']['sessions'], 'returning visitor counted', $r['visitor']);
check(isset($r['tz']['Europe/Berlin']) && isset($r['lang']['de']), 'time zone and language', array($r['tz'], $r['lang']));
check(2 === $r['actions'], 'outbound and CTA clicks counted as actions', $r['actions']);

/* ---- Funnel ---------------------------------------------------------------- */

check(array('etu', 'home_apps', true) === infinity_aud_click_project('home_apps:etu:primary:steam'), 'labelled Steam click is an ETU wishlist');
check(array('parkers', 'hub_hero', false) === infinity_aud_click_project('hub_hero:parkers:signup'), 'labelled project click');
check(null === infinity_aud_click_project('en.wikipedia.org') && null === infinity_aud_click_project('quick-search:topic'), 'other clicks are not project clicks');
$parkers_host = wp_parse_url(infinity_property_urls()['parkers'], PHP_URL_HOST);
check(array('parkers', '(link in text)', false) === infinity_aud_click_project($parkers_host), 'bare project host from a link in a post', $parkers_host);
$fn = $r['funnel'];
check(array(7, 4, 1, 0, 2) === array($fn['visits'], $fn['engaged'], $fn['deep'], $fn['deep_conv'], $fn['converted']), 'funnel steps: visits, engaged, deep, deep and converted, converted', $fn);
check(array(2, 2, 1, 1) === array($fn['project'], $fn['wishlist'], $fn['signup'], $fn['read']), 'conversions split into project, wishlist, signup', $fn);
$etu = isset($r['projects']['etu']) ? $r['projects']['etu'] : array();
check(array(1, 1, 2, 2, 2) === array($etu['saw'] ?? null, $etu['saw_click'] ?? null, $etu['clicked'] ?? null, $etu['clicks'] ?? null, $etu['wish'] ?? null), 'ETU: saw block, clicked after seeing, clicked, clicks, wishlist', $etu);
check(isset($r['placements']['home_apps'], $r['placements']['(link in text)']), 'click placements', array_keys($r['placements']));
check(array('saw' => 1, 'saw_signup' => 1, 'signup' => 1) === $r['newsletter'] && array('post-end' => 1) === $r['signup_src'], 'newsletter funnel and signup source', array($r['newsletter'], $r['signup_src']));
check(1 === $r['landing']['/']['conv'], 'landing page conversions', $r['landing']['/']);
check(1 === $r['funnel_ch']['direct']['converted'] && 2 === $r['funnel_ch']['direct']['visits'], 'funnel by channel', $r['funnel_ch']);
check(7 === array_sum(array_column($r['fdaily'], 'v')), 'daily visits add up', $r['fdaily']);

$insights = infinity_aud_insights($r, infinity_aud_compute($at(14), $at(7)), 7);
check(is_array($insights), 'insights build without error');

/* ---- The admin page renders ------------------------------------------------ */

$admins = get_users(array('role' => 'administrator', 'number' => 1));
wp_set_current_user($admins ? $admins[0]->ID : 0);
$_GET = array('page' => 'infinity-audience', 'days' => '7', 'refresh' => '1');
set_error_handler(function ($no, $str, $file, $line) {
    if (false !== strpos($file, 'analytics-')) {
        throw new ErrorException($str, 0, $no, $file, $line);
    }
    return false;
});
try {
    ob_start();
    infinity_aud_render_page();
    $html = ob_get_clean();
    check(false !== strpos($html, 'What they look for') && false !== strpos($html, 'dark matter'), 'page renders with its sections');
} catch (Throwable $e) {
    ob_end_clean();
    check(false, 'page renders without PHP warnings', $e->getMessage() . ' at ' . $e->getFile() . ':' . $e->getLine());
}
try {
    $_GET = array('page' => 'infinity-analytics', 'days' => '7', 'refresh' => '1');
    ob_start();
    infinity_render_analytics_page();
    $html = ob_get_clean();
    check(false !== strpos($html, 'The funnel') && false !== strpos($html, 'Explore the Universe 2175') && false !== strpos($html, 'Post end'), 'overview renders funnel, projects and newsletter');
    check(false === strpos($html, 'cdn.jsdelivr.net'), 'overview loads nothing from other sites');
    ob_start();
    infinity_overview_render_widget();
    $html = ob_get_clean();
    check(false !== strpos($html, 'Went deep') && false !== strpos($html, 'Open Analytics'), 'dashboard widget renders');
} catch (Throwable $e) {
    ob_end_clean();
    check(false, 'overview renders without PHP warnings', $e->getMessage() . ' at ' . $e->getFile() . ':' . $e->getLine());
}
// With no data at all
$wpdb->query("DELETE FROM $table");
try {
    $_GET = array('page' => 'infinity-analytics', 'days' => '30', 'refresh' => '1');
    ob_start();
    infinity_render_analytics_page();
    infinity_overview_render_widget();
    $html = ob_get_clean();
    check(false !== strpos($html, 'No visits recorded'), 'overview explains an empty period');
} catch (Throwable $e) {
    ob_end_clean();
    check(false, 'empty overview renders without PHP warnings', $e->getMessage() . ' at ' . $e->getFile() . ':' . $e->getLine());
}
restore_error_handler();

foreach (array(7, 30) as $d) {
    delete_transient('infinity_aud_' . INFINITY_RUM_DB_VERSION . '_' . INFINITY_AUD_REPORT_VERSION . '_' . $d);
}

echo $checks - count($failures), '/', $checks, " analytics checks passed\n";
if ($failures) {
    echo "FAILED:\n  - ", implode("\n  - ", $failures), "\n";
    exit(1);
}
