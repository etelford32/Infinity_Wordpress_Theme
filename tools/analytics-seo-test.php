<?php
/**
 * Integration checks for Analytics → Search & SEO (inc/analytics-seo.php)
 * against a disposable, real WordPress. Search Console rows are supplied
 * through the infinity_gsc_rows_pre filter, so no Google account or Site
 * Kit connection is needed.
 *
 * INFINITY_ANALYTICS_TESTING=1 WP_TEST_ROOT=/path/to/wordpress php tools/analytics-seo-test.php
 *
 * Never run against a production database: this creates and deletes posts
 * and categories and changes SEO options (restored at the end).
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
if (!function_exists('infinity_seo_health_scan')) {
    throw new RuntimeException('Activate the Infinity theme containing inc/analytics-seo.php first.');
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

$saved = array();
foreach (array('infinity_seo_mode', 'blog_public', 'infinity_seo_home_description', 'infinity_seo_default_image_id') as $opt) {
    $saved[$opt] = get_option($opt, null);
}
$created_posts = array();
$created_terms = array();

/* ---- Site-wide checks ---------------------------------------------------- */

$levels = function () {
    return array_column(infinity_seo_health_sitewide(), 'level', 'fix');
};
update_option('infinity_seo_mode', 'off');
update_option('blog_public', '1');
$items = infinity_seo_health_sitewide();
$off   = array_filter($items, function ($i) {
    return 'critical' === $i['level'] && false !== strpos($i['fix'], 'infinity_seo_mode');
});
check((bool) $off || infinity_seo_plugin_name(), 'metadata off with no SEO plugin is critical and links to the control', $items);
update_option('infinity_seo_mode', 'auto');
$items = infinity_seo_health_sitewide();
check(!array_filter($items, function ($i) {
    return false !== strpos($i['fix'], 'infinity_seo_mode');
}), 'automatic mode clears the metadata warning', $items);
update_option('blog_public', '0');
check(in_array('critical', array_column(infinity_seo_health_sitewide(), 'level'), true), 'discouraging search engines is critical');
update_option('blog_public', '1');
update_option('infinity_seo_home_description', '');
check((bool) array_filter(infinity_seo_health_sitewide(), function ($i) {
    return false !== strpos($i['fix'], 'infinity_seo_home_description');
}), 'missing homepage description is flagged');

/* ---- Content scan -------------------------------------------------------- */

$cat = function ($name) use (&$created_terms) {
    $t = wp_insert_term($name, 'category');
    $id = is_wp_error($t) ? (int) $t->get_error_data() : (int) $t['term_id'];
    $created_terms[] = $id;
    return $id;
};
$big   = $cat('Seo Test Astrophysics');
$thin  = $cat('Seo Test Mythology');
$typo  = $cat('Seo Test Mythlogoy');
$words = str_repeat('Words about the solar wind and how it shapes the heliosphere. ', 60);
$make_post = function ($title, $content, $args = array()) use (&$created_posts) {
    $id = wp_insert_post($args + array('post_title' => $title, 'post_status' => 'publish', 'post_content' => $content));
    $created_posts[] = $id;
    return $id;
};
$no_desc   = $make_post('Seo test: no description', '<p>' . $words . '</p><img src="a.jpg"><img alt="" src="b.jpg"><img src="c.jpg" alt="A coronal mass ejection">', array('post_category' => array($big)));
$with_meta = $make_post('Seo test: written description', '<p>' . $words . '</p>', array('post_category' => array($big)));
update_post_meta($with_meta, '_infinity_seo_description', 'How the solar wind shapes the space around Earth.');
$with_exc  = $make_post('Seo test: excerpt', '<p>' . $words . '</p>', array('post_excerpt' => 'A hand-written excerpt.', 'post_category' => array($big)));
$long      = $make_post('Seo test: what the February 2022 Starlink event can teach humanity about machine learning', '<p>' . $words . '</p>', array('post_category' => array($big)));
$long_fix  = $make_post('Seo test: another very long headline that would be cut off in the results page', '<p>' . $words . '</p>', array('post_category' => array($big)));
update_post_meta($long_fix, '_infinity_seo_title', 'Short SEO title');
$short     = $make_post('Seo test: thin page', '<p>Just a few words.</p>', array('post_category' => array($thin, $typo)));

$scan = infinity_seo_health_scan(true);
$ids  = function ($list) {
    return array_map('intval', array_column($list, 'id'));
};
check(in_array($no_desc, $ids($scan['no_desc']), true), 'post without description or excerpt is flagged');
check(!in_array($with_meta, $ids($scan['no_desc']), true), 'SEO meta description counts as written');
check(!in_array($with_exc, $ids($scan['no_desc']), true), 'hand-written excerpt counts as written');
$alt_row = array_values(array_filter($scan['alt'], function ($r) use ($no_desc) {
    return $r['id'] === $no_desc;
}));
check($alt_row && 2 === $alt_row[0]['missing'] && 3 === $alt_row[0]['of'], 'missing and empty alt both count; real alt does not', $alt_row);
check(in_array($long, $ids($scan['long_title']), true), 'long title is flagged');
check(!in_array($long_fix, $ids($scan['long_title']), true), 'a short SEO title fixes a long headline');
check(in_array($short, $ids($scan['thin']), true) && !in_array($no_desc, $ids($scan['thin']), true), 'thin page flagged, long page not');
$thin_ids = array_column($scan['thin_cats'], 'id');
check(in_array($thin, $thin_ids, true) && !in_array($big, $thin_ids, true), 'category with one post is thin; with five is not', $scan['thin_cats']);
$dup = array_filter($scan['dup_cats'], function ($pair) use ($thin, $typo) {
    $ids = array($pair[0]['id'], $pair[1]['id']);
    return in_array($thin, $ids, true) && in_array($typo, $ids, true);
});
check((bool) $dup, 'misspelt duplicate category is paired with the original', $scan['dup_cats']);

/* ---- Search Console opportunities ---------------------------------------- */

check(0.28 === infinity_gsc_expected_ctr(1.2) && 0.01 === infinity_gsc_expected_ctr(14), 'expected CTR curve');
check('/a/' === infinity_gsc_path('https://example.com/a/?x=1#y') && '/' === infinity_gsc_path('https://example.com'), 'page URLs reduce to paths');

$base = 'https://www.example.com';
$fixture = function ($pre, $start, $end, $dims) use ($base) {
    $row = function ($keys, $clicks, $impr, $pos) {
        return array('keys' => $keys, 'clicks' => $clicks, 'impressions' => $impr, 'ctr' => $impr ? $clicks / $impr : 0, 'position' => $pos);
    };
    $old = strtotime($end) < current_time('timestamp') - 20 * DAY_IN_SECONDS;
    if (array('query', 'page') === $dims) {
        return array(
            $row(array('black hole simulation', $base . '/black-holes/'), 5, 2000, 4.0),   // CTR far below ~8%
            $row(array('solar wind speed', $base . '/solar-wind/'), 8, 900, 11.0),        // striking distance
            $row(array('neptune facts', $base . '/neptune/'), 0, 400, 31.0),              // gap
        );
    }
    if ($old) {
        return array($row(array($base . '/solar-wind/'), 40, 1000, 9.0), $row(array($base . '/gone/'), 20, 300, 6.0));
    }
    return array($row(array($base . '/black-holes/'), 5, 2000, 4.0), $row(array($base . '/solar-wind/'), 8, 900, 11.0), $row(array($base . '/neptune/'), 0, 400, 31.0));
};
add_filter('infinity_gsc_rows_pre', $fixture, 10, 4);
$gsc = infinity_gsc_report(true);
check(!is_wp_error($gsc), 'report builds from rows');
check(array('/black-holes/') === array_column($gsc['ctr'], 'path'), 'low click rate for its position is an opportunity', $gsc['ctr']);
check(array('solar wind speed') === array_column($gsc['striking'], 'query'), 'position 8–20 with demand is striking distance', $gsc['striking']);
$losing = array_column($gsc['losing'], 'path');
check(in_array('/solar-wind/', $losing, true) && in_array('/gone/', $losing, true), 'falling and vanished pages are losing clicks', $losing);
check(array('neptune facts') === array_column($gsc['gaps'], 'query'), 'demand ranked past page two is a gap', $gsc['gaps']);
check(13 === (int) $gsc['totals']['clicks'] && 3300 === (int) $gsc['totals']['impressions'], 'totals', $gsc['totals']);

/* ---- Page renders without warnings ----------------------------------------- */

$admins = get_users(array('role' => 'administrator', 'number' => 1));
wp_set_current_user($admins ? $admins[0]->ID : 0);
$_GET = array('page' => 'infinity-seo-health', 'refresh' => '1');
set_error_handler(function ($no, $str, $file, $line) {
    if (false !== strpos($file, 'analytics-')) {
        throw new ErrorException($str, 0, $no, $file, $line);
    }
    return false;
});
try {
    ob_start();
    infinity_seo_health_render_page();
    $html = ob_get_clean();
    check(false !== strpos($html, 'Search Console opportunities') && false !== strpos($html, 'black hole simulation'), 'opportunities render');
    check(false !== strpos($html, 'Write description') && false !== strpos($html, 'post.php?post=' . $no_desc . '&'), 'rows link to the editor');
} catch (Throwable $e) {
    ob_end_clean();
    check(false, 'page renders without PHP warnings', $e->getMessage() . ' at ' . $e->getFile() . ':' . $e->getLine());
}
restore_error_handler();
remove_filter('infinity_gsc_rows_pre', $fixture, 10);

// Without Site Kit (and no filter) the panel explains how to connect it
if (!defined('GOOGLESITEKIT_VERSION')) {
    $err = infinity_gsc_report(true);
    check(is_wp_error($err) && 'infinity_gsc_no_sitekit' === $err->get_error_code(), 'missing Site Kit is reported, not fatal');
}

/* ---- Clean up ------------------------------------------------------------- */

foreach ($created_posts as $id) {
    wp_delete_post($id, true);
}
foreach ($created_terms as $id) {
    wp_delete_term($id, 'category');
}
foreach ($saved as $opt => $value) {
    null === $value ? delete_option($opt) : update_option($opt, $value);
}
delete_transient('infinity_seo_health_v1');
delete_transient('infinity_gsc_report_v1');

echo $checks - count($failures), '/', $checks, " Search & SEO checks passed\n";
if ($failures) {
    echo "FAILED:\n  - ", implode("\n  - ", $failures), "\n";
    exit(1);
}
