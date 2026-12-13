<?php
/**
 * Search & SEO: Analytics → Search & SEO.
 *
 * Three panels, each row linking straight to the screen that fixes it:
 *
 *   Fix first        site-wide switches that cost every page at once:
 *                    theme metadata off, search engines discouraged,
 *                    no homepage description or default share image
 *   Search Console   what Google already shows the site for, turned into
 *   opportunities    work: titles that rank but don't get clicked, queries
 *                    just off page one, pages losing clicks, and searches
 *                    with no good page to answer them. Read through Site
 *                    Kit's own REST endpoint, so it uses the connection
 *                    Site Kit already has; nothing new to authorise.
 *   SEO health       a scan of the content itself: no written description,
 *                    images without alt text, titles too long for results,
 *                    no share image, thin pages, and thin or duplicate
 *                    categories
 *
 * Lists are ordered by traffic (Audience & Journeys' last 30 days, then
 * Search Console impressions), so the top of each list is the fix worth
 * the most.
 *
 * @package Infinity
 * @since 3.26.0
 */

if (!defined('ABSPATH')) {
    exit;
}

/** Characters a result title shows before Google cuts it off (roughly). */
const INFINITY_SEO_TITLE_MAX = 60;

/** A category with this many posts or fewer is thin. */
const INFINITY_SEO_THIN_CATEGORY = 2;

/** Pages under this many words are thin. */
const INFINITY_SEO_THIN_WORDS = 300;

function infinity_seo_health_admin_menu() {
    add_submenu_page(
        'infinity-analytics',
        __('Search & SEO', 'infinity'),
        __('Search & SEO', 'infinity'),
        'manage_options',
        'infinity-seo-health',
        'infinity_seo_health_render_page'
    );
}
add_action('admin_menu', 'infinity_seo_health_admin_menu', 19);

/** Customizer link that opens straight to one SEO control. */
function infinity_seo_health_customizer_link($control = '') {
    $args = $control ? array('autofocus[control]' => $control) : array('autofocus[section]' => 'infinity_seo');
    return add_query_arg($args, admin_url('customize.php'));
}

/* -------------------------------------------------------------------------
 * Fix first: site-wide switches
 * ---------------------------------------------------------------------- */

/**
 * @return array[] array(array('level' => critical|warning|info, 'text', 'fix' => url, 'label'), ...)
 */
function infinity_seo_health_sitewide() {
    $out    = array();
    $plugin = function_exists('infinity_seo_plugin_name') ? infinity_seo_plugin_name() : '';

    if ('0' === (string) get_option('blog_public')) {
        $out[] = array('level' => 'critical', 'fix' => admin_url('options-reading.php'), 'label' => __('Open Reading settings', 'infinity'),
            'text' => __('Search engines are asked not to index this site (Settings → Reading → “Discourage search engines”). Nothing will rank until this is off.', 'infinity'));
    }
    if (function_exists('infinity_seo_enabled') && !infinity_seo_enabled() && !$plugin) {
        $out[] = array('level' => 'critical', 'fix' => infinity_seo_health_customizer_link('infinity_seo_mode'), 'label' => __('Turn metadata on', 'infinity'),
            'text' => __('Search descriptions, social share cards and structured data are switched off, and no SEO plugin is providing them. Every search result and shared link is going out without them. Set Metadata provider to Automatic.', 'infinity'));
    } elseif ($plugin && function_exists('infinity_seo_enabled') && !infinity_seo_enabled()) {
        $out[] = array('level' => 'info', 'fix' => '', 'label' => '',
            /* translators: %s: plugin name */
            'text' => sprintf(__('%s is handling descriptions, share cards and structured data. The checks below still apply; make the fixes in that plugin’s fields.', 'infinity'), $plugin));
    }
    if (!get_option('permalink_structure')) {
        $out[] = array('level' => 'warning', 'fix' => admin_url('options-permalink.php'), 'label' => __('Open Permalinks', 'infinity'),
            'text' => __('Addresses are plain (?p=123). Readable addresses with the post name help people and search engines.', 'infinity'));
    }
    $home_id = (int) get_option('page_on_front');
    $home_written = '' !== trim((string) get_option('infinity_seo_home_description', ''))
        || ($home_id && '' !== trim((string) get_post_meta($home_id, '_infinity_seo_description', true)));
    if (!$home_written) {
        $tagline = trim((string) get_bloginfo('description'));
        $out[] = array('level' => 'warning', 'fix' => infinity_seo_health_customizer_link('infinity_seo_home_description'), 'label' => __('Write it', 'infinity'),
            'text' => ($tagline
                /* translators: %s: tagline */
                ? sprintf(__('The homepage has no written description, so search results fall back to the tagline (“%s”).', 'infinity'), $tagline)
                : __('The homepage has no written description and no tagline, so Google makes up its own snippet.', 'infinity'))
                . ' ' . __('Two sentences on what someone finds here, physics simulations, the game and the writing, will earn more clicks.', 'infinity'));
    }
    if (!(int) get_option('infinity_seo_default_image_id', 0)) {
        $out[] = array('level' => 'warning', 'fix' => infinity_seo_health_customizer_link('infinity_seo_default_image_id'), 'label' => __('Choose an image', 'infinity'),
            'text' => __('There is no default share image, so links to pages without a featured image show no picture on social sites and chat apps.', 'infinity'));
    }
    return $out;
}

/* -------------------------------------------------------------------------
 * SEO health: content scan
 * ---------------------------------------------------------------------- */

/**
 * Scan published content and categories. Cached for an hour.
 *
 * @param bool $refresh Bypass the cache.
 * @return array
 */
function infinity_seo_health_scan($refresh = false) {
    $key = 'infinity_seo_health_v1';
    if (!$refresh) {
        $cached = get_transient($key);
        if (is_array($cached)) {
            return $cached;
        }
    }

    $site    = get_bloginfo('name');
    $sep     = apply_filters('document_title_separator', '–');
    $suffix  = function_exists('mb_strlen') ? mb_strlen(' ' . $sep . ' ' . html_entity_decode($site, ENT_QUOTES, 'UTF-8')) : strlen(' ' . $sep . ' ' . $site);
    $len     = function ($s) {
        return function_exists('mb_strlen') ? mb_strlen($s) : strlen($s);
    };
    $types   = function_exists('infinity_seo_supported_post_types') ? infinity_seo_supported_post_types() : array('post', 'page');
    $skip    = function_exists('infinity_seo_noindex_page_slugs') ? (array) infinity_seo_noindex_page_slugs() : array();
    $default_image = (int) get_option('infinity_seo_default_image_id', 0);

    $out = array(
        'scanned' => 0, 'at' => current_time('mysql'), 'suffix' => $suffix,
        'no_desc' => array(), 'alt' => array(), 'alt_total' => 0, 'img_total' => 0,
        'long_title' => array(), 'no_image' => array(), 'thin' => array(),
        'thin_cats' => array(), 'dup_cats' => array(), 'cats' => 0,
    );

    $paged = 1;
    do {
        $posts = get_posts(array(
            'post_type'        => $types,
            'post_status'      => 'publish',
            'has_password'     => false,
            'posts_per_page'   => 200,
            'paged'            => $paged++,
            'orderby'          => 'ID',
            'order'            => 'ASC',
            'suppress_filters' => true,
        ));
        foreach ($posts as $p) {
            if ('page' === $p->post_type && in_array($p->post_name, $skip, true)) {
                continue;
            }
            $out['scanned']++;
            $path = (string) wp_parse_url(get_permalink($p), PHP_URL_PATH);
            $row  = array('id' => $p->ID, 'path' => $path, 'type' => $p->post_type);

            // Description: written in the SEO panel, or a hand-written excerpt
            if ('' === trim((string) get_post_meta($p->ID, '_infinity_seo_description', true)) && '' === trim($p->post_excerpt)) {
                $auto = function_exists('infinity_seo_plain_text') ? infinity_seo_plain_text($p->post_content, 160) : wp_trim_words(wp_strip_all_tags($p->post_content), 25);
                $out['no_desc'][] = $row + array('auto' => $auto);
            }

            // Title as it shows in results: SEO title or post title, plus the site suffix
            $seo_title = trim((string) get_post_meta($p->ID, '_infinity_seo_title', true));
            $shown     = html_entity_decode($seo_title ? $seo_title : get_the_title($p), ENT_QUOTES, 'UTF-8');
            $total     = $len($shown) + $suffix;
            if ($total > INFINITY_SEO_TITLE_MAX) {
                $out['long_title'][] = $row + array('title' => $shown, 'len' => $total, 'own' => $len($shown));
            }

            // Images in the content without alt text (alt="" counts: in an
            // article body it nearly always means "never filled in")
            if (preg_match_all('/<img\b[^>]*>/i', $p->post_content, $imgs)) {
                $missing = 0;
                foreach ($imgs[0] as $img) {
                    if (!preg_match('/\balt\s*=\s*("|\')\s*[^"\'\s][^"\']*\1/i', $img)) {
                        $missing++;
                    }
                }
                $out['img_total'] += count($imgs[0]);
                if ($missing) {
                    $out['alt_total'] += $missing;
                    $out['alt'][] = $row + array('missing' => $missing, 'of' => count($imgs[0]));
                }
            }
            $thumb = get_post_thumbnail_id($p);
            if ($thumb && '' === trim((string) get_post_meta($thumb, '_wp_attachment_image_alt', true))) {
                $out['alt_total']++;
                $out['img_total']++;
                $out['alt'][] = $row + array('missing' => 1, 'of' => 1, 'featured' => (int) $thumb);
            }

            // Share image: own social image or featured image
            if (!$thumb && !(int) get_post_meta($p->ID, '_infinity_social_image_id', true)) {
                $out['no_image'][] = $row + array('fallback' => (bool) $default_image);
            }

            // Thin content
            $words = str_word_count(wp_strip_all_tags(strip_shortcodes($p->post_content)));
            if ($words < INFINITY_SEO_THIN_WORDS && (int) get_option('page_on_front') !== $p->ID) {
                $out['thin'][] = $row + array('words' => $words);
            }
        }
    } while (count($posts) === 200);

    // Categories: thin, empty, and look-alike duplicates
    $cats = get_terms(array('taxonomy' => 'category', 'hide_empty' => false));
    if (!is_wp_error($cats)) {
        $default_cat = (int) get_option('default_category');
        $out['cats'] = count($cats);
        $norm = function ($name) {
            $n = strtolower(remove_accents(html_entity_decode($name, ENT_QUOTES, 'UTF-8')));
            $n = preg_replace('/[^a-z0-9]+/', '', $n);
            return preg_replace('/(\d+|s)$/', '', $n); // "anatomy-2", "deities" ~ "deity"
        };
        foreach ($cats as $c) {
            if ((int) $c->term_id !== $default_cat && $c->count <= INFINITY_SEO_THIN_CATEGORY) {
                $out['thin_cats'][] = array('id' => (int) $c->term_id, 'name' => $c->name, 'slug' => $c->slug, 'count' => (int) $c->count);
            }
        }
        $n = count($cats);
        for ($i = 0; $i < $n; $i++) {
            for ($j = $i + 1; $j < $n; $j++) {
                $a = $norm($cats[$i]->name);
                $b = $norm($cats[$j]->name);
                if (strlen($a) < 4 || strlen($b) < 4) {
                    continue;
                }
                if ($a === $b || (min(strlen($a), strlen($b)) >= 6 && levenshtein($a, $b) <= 2)) {
                    $out['dup_cats'][] = array(
                        array('id' => (int) $cats[$i]->term_id, 'name' => $cats[$i]->name, 'slug' => $cats[$i]->slug, 'count' => (int) $cats[$i]->count),
                        array('id' => (int) $cats[$j]->term_id, 'name' => $cats[$j]->name, 'slug' => $cats[$j]->slug, 'count' => (int) $cats[$j]->count),
                    );
                }
            }
        }
        usort($out['thin_cats'], function ($a, $b) {
            return $a['count'] - $b['count'] ?: strcmp($a['name'], $b['name']);
        });
    }

    set_transient($key, $out, HOUR_IN_SECONDS);
    return $out;
}

/** Visits in the last 30 days per path, from Audience & Journeys. */
function infinity_seo_health_traffic($refresh = false) {
    static $views = null;
    if (null === $views || $refresh) {
        $views = array();
        if (function_exists('infinity_aud_report')) {
            $r = infinity_aud_report(30, $refresh);
            foreach ($r['cur']['pages'] as $path => $p) {
                $views[$path] = isset($p['views']) ? (int) $p['views'] : 0;
            }
        }
    }
    return $views;
}

/** Order rows by traffic, then by an optional second field. */
function infinity_seo_health_sort(array $rows, $field = '') {
    $views = infinity_seo_health_traffic();
    usort($rows, function ($a, $b) use ($views, $field) {
        $va = isset($views[$a['path']]) ? $views[$a['path']] : 0;
        $vb = isset($views[$b['path']]) ? $views[$b['path']] : 0;
        if ($va !== $vb) {
            return $vb - $va;
        }
        return $field ? $b[$field] <=> $a[$field] : $a['id'] <=> $b['id'];
    });
    return $rows;
}

/* -------------------------------------------------------------------------
 * Search Console through Site Kit
 * ---------------------------------------------------------------------- */

/**
 * Search analytics rows from Site Kit's REST endpoint, as plain arrays:
 * array('keys' => [...], 'clicks', 'impressions', 'ctr', 'position').
 *
 * The infinity_gsc_rows_pre filter can supply rows instead (tests, or a
 * different source); return null from it to fall through to Site Kit.
 *
 * @param string   $start      Y-m-d.
 * @param string   $end        Y-m-d.
 * @param string[] $dimensions e.g. array('query', 'page').
 * @param int      $limit      Row limit.
 * @return array[]|WP_Error
 */
function infinity_gsc_rows($start, $end, array $dimensions, $limit = 1000) {
    $pre = apply_filters('infinity_gsc_rows_pre', null, $start, $end, $dimensions, $limit);
    if (null !== $pre) {
        return $pre;
    }
    if (!defined('GOOGLESITEKIT_VERSION')) {
        return new WP_Error('infinity_gsc_no_sitekit', __('Site Kit by Google is not active.', 'infinity'));
    }
    $request = new WP_REST_Request('GET', '/google-site-kit/v1/modules/search-console/data/searchanalytics');
    $request->set_query_params(array(
        'startDate'  => $start,
        'endDate'    => $end,
        'dimensions' => implode(',', $dimensions),
        'limit'      => (int) $limit,
    ));
    $response = rest_do_request($request);
    if ($response->is_error()) {
        return $response->as_error();
    }
    $rows = array();
    foreach ((array) $response->get_data() as $r) {
        if (is_object($r) && method_exists($r, 'getKeys')) {
            $r = array('keys' => $r->getKeys(), 'clicks' => $r->getClicks(), 'impressions' => $r->getImpressions(), 'ctr' => $r->getCtr(), 'position' => $r->getPosition());
        } else {
            $r = json_decode(wp_json_encode($r), true);
        }
        if (!is_array($r) || !isset($r['keys'], $r['impressions'])) {
            continue;
        }
        $rows[] = array(
            'keys'        => array_map('strval', (array) $r['keys']),
            'clicks'      => (float) $r['clicks'],
            'impressions' => (float) $r['impressions'],
            'ctr'         => isset($r['ctr']) ? (float) $r['ctr'] : 0.0,
            'position'    => isset($r['position']) ? (float) $r['position'] : 0.0,
        );
    }
    return $rows;
}

/**
 * Typical click-through rate for an organic result at a position, from
 * published industry curves. Rough by nature: used only to say "this
 * result gets far fewer clicks than results usually do at that spot".
 */
function infinity_gsc_expected_ctr($position) {
    $curve = array(1 => 0.28, 2 => 0.155, 3 => 0.11, 4 => 0.08, 5 => 0.065, 6 => 0.05, 7 => 0.04, 8 => 0.033, 9 => 0.028, 10 => 0.025);
    $p = max(1, (int) round($position));
    if ($p <= 10) {
        return $curve[$p];
    }
    return $p <= 20 ? 0.01 : 0.004;
}

/** Path of a Search Console page URL (it reports full URLs). */
function infinity_gsc_path($url) {
    $path = (string) wp_parse_url($url, PHP_URL_PATH);
    return '' === $path ? '/' : $path;
}

/** The post behind a path on this site, or 0. */
function infinity_gsc_post_id($path) {
    static $memo = array();
    if (!isset($memo[$path])) {
        $memo[$path] = '/' === $path ? (int) get_option('page_on_front') : url_to_postid(home_url($path));
    }
    return $memo[$path];
}

/**
 * The last 28 days of Search Console data (to two days ago: Google's
 * data lags) against the 28 before, turned into opportunities. Cached
 * for six hours.
 *
 * @param bool $refresh Bypass the cache.
 * @return array|WP_Error
 */
function infinity_gsc_report($refresh = false) {
    $key = 'infinity_gsc_report_v1';
    if (!$refresh) {
        $cached = get_transient($key);
        if (is_array($cached)) {
            return $cached;
        }
    }

    $end    = current_time('timestamp') - 2 * DAY_IN_SECONDS;
    $range  = array(date('Y-m-d', $end - 27 * DAY_IN_SECONDS), date('Y-m-d', $end));
    $before = array(date('Y-m-d', $end - 55 * DAY_IN_SECONDS), date('Y-m-d', $end - 28 * DAY_IN_SECONDS));

    $qp = infinity_gsc_rows($range[0], $range[1], array('query', 'page'), 5000);
    if (is_wp_error($qp)) {
        return $qp;
    }
    $pages_now  = infinity_gsc_rows($range[0], $range[1], array('page'), 1000);
    $pages_then = infinity_gsc_rows($before[0], $before[1], array('page'), 1000);
    if (is_wp_error($pages_now)) {
        return $pages_now;
    }
    if (is_wp_error($pages_then)) {
        $pages_then = array();
    }

    $min_impr = (int) apply_filters('infinity_gsc_min_impressions', 50);
    $out = array(
        'range' => $range, 'before' => $before, 'at' => current_time('mysql'),
        'totals' => array('clicks' => 0, 'impressions' => 0, 'pos_w' => 0),
        'totals_before' => array('clicks' => 0, 'impressions' => 0),
        'ctr' => array(), 'striking' => array(), 'losing' => array(), 'gaps' => array(), 'queries' => array(),
    );

    // Queries per page, and each query's best page
    $by_page  = array();
    $by_query = array();
    foreach ($qp as $r) {
        list($q, $url) = array_pad($r['keys'], 2, '');
        $path = infinity_gsc_path($url);
        $by_page[$path][] = $r + array('query' => $q);
        if (!isset($by_query[$q])) {
            $by_query[$q] = array('query' => $q, 'clicks' => 0, 'impressions' => 0, 'best' => 999, 'path' => $path);
        }
        $by_query[$q]['clicks']      += $r['clicks'];
        $by_query[$q]['impressions'] += $r['impressions'];
        if ($r['position'] < $by_query[$q]['best']) {
            $by_query[$q]['best'] = $r['position'];
            $by_query[$q]['path'] = $path;
        }
    }
    foreach ($by_page as &$list) {
        usort($list, function ($a, $b) {
            return $b['impressions'] <=> $a['impressions'];
        });
    }
    unset($list);

    $then = array();
    foreach ($pages_then as $r) {
        $then[infinity_gsc_path($r['keys'][0])] = $r;
        $out['totals_before']['clicks']      += $r['clicks'];
        $out['totals_before']['impressions'] += $r['impressions'];
    }

    foreach ($pages_now as $r) {
        $path = infinity_gsc_path($r['keys'][0]);
        $out['totals']['clicks']      += $r['clicks'];
        $out['totals']['impressions'] += $r['impressions'];
        $out['totals']['pos_w']       += $r['position'] * $r['impressions'];
        $top = isset($by_page[$path]) ? array_slice(array_column($by_page[$path], 'query'), 0, 3) : array();

        // 1. Seen but not clicked: the result is there, the title isn't selling it
        $expected = infinity_gsc_expected_ctr($r['position']);
        if ($r['impressions'] >= 2 * $min_impr && $r['position'] <= 15 && $r['ctr'] < 0.5 * $expected) {
            $out['ctr'][] = array('path' => $path, 'clicks' => $r['clicks'], 'impressions' => $r['impressions'], 'ctr' => $r['ctr'],
                'position' => $r['position'], 'expected' => $expected, 'queries' => $top,
                'missed' => (int) round($r['impressions'] * $expected - $r['clicks']));
        }

        // 3. Losing clicks
        if (isset($then[$path]) && $then[$path]['clicks'] >= 10 && $r['clicks'] <= 0.7 * $then[$path]['clicks']) {
            $out['losing'][] = array('path' => $path, 'clicks' => $r['clicks'], 'before' => $then[$path]['clicks'],
                'position' => $r['position'], 'position_before' => $then[$path]['position'], 'queries' => $top);
        }
    }
    // Pages that got clicks before and none now don't appear in pages_now
    $now_paths = array_map(function ($r) {
        return infinity_gsc_path($r['keys'][0]);
    }, $pages_now);
    foreach ($then as $path => $r) {
        if ($r['clicks'] >= 10 && !in_array($path, $now_paths, true)) {
            $out['losing'][] = array('path' => $path, 'clicks' => 0, 'before' => $r['clicks'], 'position' => 0, 'position_before' => $r['position'], 'queries' => array());
        }
    }

    // 2. Striking distance: positions 8–20 with real demand
    foreach ($qp as $r) {
        if ($r['position'] >= 8 && $r['position'] <= 20 && $r['impressions'] >= $min_impr) {
            list($q, $url) = array_pad($r['keys'], 2, '');
            $out['striking'][] = array('query' => $q, 'path' => infinity_gsc_path($url), 'impressions' => $r['impressions'],
                'clicks' => $r['clicks'], 'position' => $r['position']);
        }
    }

    // 4. Gaps: demand where even the best page ranks past page two
    foreach ($by_query as $q) {
        if ($q['best'] > 20 && $q['impressions'] >= $min_impr) {
            $out['gaps'][] = $q;
        }
    }

    $by_impr = function ($a, $b) {
        return $b['impressions'] <=> $a['impressions'];
    };
    usort($out['ctr'], function ($a, $b) {
        return $b['missed'] <=> $a['missed'];
    });
    usort($out['striking'], $by_impr);
    usort($out['gaps'], $by_impr);
    usort($out['losing'], function ($a, $b) {
        return ($b['before'] - $b['clicks']) <=> ($a['before'] - $a['clicks']);
    });
    $queries = array_values($by_query);
    usort($queries, function ($a, $b) {
        return ($b['clicks'] <=> $a['clicks']) ?: ($b['impressions'] <=> $a['impressions']);
    });
    $out['queries']  = array_slice($queries, 0, 25);
    $out['striking'] = array_slice($out['striking'], 0, 50);
    $out['gaps']     = array_slice($out['gaps'], 0, 50);

    set_transient($key, $out, 6 * HOUR_IN_SECONDS);
    return $out;
}

/* -------------------------------------------------------------------------
 * Page
 * ---------------------------------------------------------------------- */

function infinity_seo_health_render_page() {
    if (!current_user_can('manage_options')) {
        return;
    }
    $refresh  = !empty($_GET['refresh']);
    $base     = admin_url('admin.php?page=infinity-seo-health');
    $sitewide = infinity_seo_health_sitewide();
    $scan     = infinity_seo_health_scan($refresh);
    $gsc      = infinity_gsc_report($refresh);
    $views    = infinity_seo_health_traffic($refresh);
    $aud      = function_exists('infinity_aud_report') ? infinity_aud_report(30) : null; // just refreshed above
    ?>
    <div class="wrap aud seo">
        <h1><?php esc_html_e('Search & SEO', 'infinity'); ?></h1>
        <p class="aud-lede"><?php esc_html_e('What to fix so more of the people searching for what you write find it. Every row links to the screen that fixes it; lists start with the pages that get the most visits.', 'infinity'); ?></p>
        <div class="aud-bar">
            <span class="aud-note" style="margin-left:0">
                <?php printf(esc_html__('Content scanned %s', 'infinity'), esc_html(mysql2date(get_option('time_format'), $scan['at']))); ?>
                · <a href="<?php echo esc_url(add_query_arg('refresh', 1, $base)); ?>"><?php esc_html_e('Re-scan and refresh', 'infinity'); ?></a>
            </span>
        </div>
        <?php
        if (function_exists('infinity_aud_styles')) {
            infinity_aud_styles();
        }
        infinity_seo_health_styles();
        ?>

        <?php if ($sitewide) : ?>
            <section class="aud-panel">
                <h2><?php esc_html_e('Fix first: site-wide', 'infinity'); ?></h2>
                <ul class="seo-issues">
                    <?php foreach ($sitewide as $i) : ?>
                        <li class="seo-<?php echo esc_attr($i['level']); ?>">
                            <span class="seo-level"><?php echo esc_html(array('critical' => __('⛔ Critical', 'infinity'), 'warning' => __('⚠ Warning', 'infinity'), 'info' => __('ℹ Note', 'infinity'))[$i['level']]); ?></span>
                            <span class="seo-text"><?php echo esc_html($i['text']); ?></span>
                            <?php if ($i['fix']) : ?><a class="button button-primary" href="<?php echo esc_url($i['fix']); ?>"><?php echo esc_html($i['label']); ?></a><?php endif; ?>
                        </li>
                    <?php endforeach; ?>
                </ul>
            </section>
        <?php endif; ?>

        <?php infinity_seo_health_render_gsc($gsc, $aud); ?>

        <?php infinity_seo_health_render_scan($scan, $views); ?>
    </div>
    <?php
    if (function_exists('infinity_aud_tooltip_script')) {
        infinity_aud_tooltip_script();
    }
}

/** "Edit" link for a path or post id, with the fix spelled out. */
function infinity_seo_health_edit($id, $label = '') {
    $url = $id ? get_edit_post_link($id, 'raw') : '';
    if (!$url) {
        return '—';
    }
    return '<a class="button button-small" href="' . esc_url($url) . '">' . esc_html($label ? $label : __('Edit', 'infinity')) . '</a>';
}

function infinity_seo_health_render_gsc($gsc, $aud) {
    ?>
    <section class="aud-panel">
        <h2><?php esc_html_e('Search Console opportunities', 'infinity'); ?></h2>
        <?php if (is_wp_error($gsc)) : ?>
            <div class="notice notice-info inline"><p>
                <?php if ('infinity_gsc_no_sitekit' === $gsc->get_error_code()) : ?>
                    <?php esc_html_e('Install and connect Site Kit by Google (Plugins → Add New → “Site Kit”), then set up Search Console in it. This panel reads Search Console through Site Kit’s connection; there is nothing else to authorise.', 'infinity'); ?>
                <?php else : ?>
                    <?php
                    printf(
                        /* translators: %s: error message */
                        esc_html__('Search Console data isn’t available yet: %s. Open Site Kit → Settings and make sure Search Console is connected, and that you are signed in as the person who connected it (or that the dashboard is shared with you).', 'infinity'),
                        esc_html($gsc->get_error_message())
                    );
                    ?>
                    <a href="<?php echo esc_url(admin_url('admin.php?page=googlesitekit-settings')); ?>"><?php esc_html_e('Open Site Kit settings', 'infinity'); ?></a>
                <?php endif; ?>
            </p></div>
        <?php
            echo '</section>';
            return;
        endif;

        $t   = $gsc['totals'];
        $tb  = $gsc['totals_before'];
        $ctr = $t['impressions'] ? $t['clicks'] / $t['impressions'] : 0;
        $pos = $t['impressions'] ? $t['pos_w'] / $t['impressions'] : 0;
        $delta = function_exists('infinity_aud_delta') ? 'infinity_aud_delta' : function () {
            return '';
        };
        ?>
        <p class="aud-help"><?php printf(
            esc_html__('Google Search, %1$s – %2$s, against the 28 days before. Opportunities are ordered by how many clicks they could win.', 'infinity'),
            esc_html(date_i18n('j M', strtotime($gsc['range'][0]))), esc_html(date_i18n('j M Y', strtotime($gsc['range'][1])))
        ); ?></p>
        <div class="aud-cards">
            <div class="aud-card"><h3><?php esc_html_e('Clicks from Google', 'infinity'); ?></h3><div class="v"><?php echo esc_html(number_format_i18n($t['clicks'])); ?></div><div class="d"><?php echo esc_html($delta($t['clicks'], $tb['clicks'])); ?></div></div>
            <div class="aud-card"><h3><?php esc_html_e('Times shown', 'infinity'); ?></h3><div class="v"><?php echo esc_html(number_format_i18n($t['impressions'])); ?></div><div class="d"><?php echo esc_html($delta($t['impressions'], $tb['impressions'])); ?></div></div>
            <div class="aud-card"><h3><?php esc_html_e('Click rate', 'infinity'); ?></h3><div class="v"><?php echo esc_html(round(100 * $ctr, 1)); ?>%</div><div class="d"></div></div>
            <div class="aud-card"><h3><?php esc_html_e('Average position', 'infinity'); ?></h3><div class="v"><?php echo $pos ? esc_html(number_format_i18n($pos, 1)) : '—'; ?></div><div class="d"></div></div>
        </div>

        <h3><?php esc_html_e('1. Shown but not clicked: rewrite the title and description', 'infinity'); ?></h3>
        <p class="aud-help"><?php esc_html_e('These pages already rank, but far fewer people click them than usually click a result in that spot. A title that names what the searcher wants and a description that promises the answer are the cheapest clicks you will ever get.', 'infinity'); ?></p>
        <table class="widefat striped aud-t">
            <thead><tr>
                <th><?php esc_html_e('Page', 'infinity'); ?></th><th><?php esc_html_e('Searched as', 'infinity'); ?></th>
                <th class="num"><?php esc_html_e('Shown', 'infinity'); ?></th><th class="num"><?php esc_html_e('Position', 'infinity'); ?></th>
                <th class="num"><?php esc_html_e('Click rate', 'infinity'); ?></th><th class="num"><?php esc_html_e('Clicks missed', 'infinity'); ?></th><th></th>
            </tr></thead>
            <tbody>
            <?php foreach (array_slice($gsc['ctr'], 0, 15) as $r) : $id = infinity_gsc_post_id($r['path']); ?>
                <tr>
                    <td><?php infinity_aud_page_cell($r['path']); ?></td>
                    <td><?php echo esc_html(implode(', ', $r['queries'])); ?></td>
                    <td class="num"><?php echo esc_html(number_format_i18n($r['impressions'])); ?></td>
                    <td class="num"><?php echo esc_html(number_format_i18n($r['position'], 1)); ?></td>
                    <td class="num aud-flag" data-tip="<?php echo esc_attr(sprintf(__('Results at this position usually get about %s%%', 'infinity'), round(100 * $r['expected'], 1))); ?>"><?php echo esc_html(round(100 * $r['ctr'], 1)); ?>%</td>
                    <td class="num"><?php echo esc_html('~' . number_format_i18n($r['missed'])); ?></td>
                    <td><?php echo wp_kses_post(infinity_seo_health_edit($id, __('Rewrite title & description', 'infinity'))); ?></td>
                </tr>
            <?php endforeach; ?>
            <?php if (!$gsc['ctr']) : ?><tr><td colspan="7"><?php esc_html_e('None: your ranking pages get about the clicks their positions usually earn.', 'infinity'); ?></td></tr><?php endif; ?>
            </tbody>
        </table>

        <h3><?php esc_html_e('2. Just off page one: strengthen these pages for these searches', 'infinity'); ?></h3>
        <p class="aud-help"><?php esc_html_e('Positions 8–20: Google already thinks the page is relevant. Answer the search directly in a section with the phrase in its heading, and link to the page from your related posts. Moving from 12 to 5 multiplies clicks several times.', 'infinity'); ?></p>
        <table class="widefat striped aud-t">
            <thead><tr>
                <th><?php esc_html_e('Search', 'infinity'); ?></th><th><?php esc_html_e('Your page', 'infinity'); ?></th>
                <th class="num"><?php esc_html_e('Shown', 'infinity'); ?></th><th class="num"><?php esc_html_e('Position', 'infinity'); ?></th><th></th>
            </tr></thead>
            <tbody>
            <?php foreach (array_slice($gsc['striking'], 0, 20) as $r) : $id = infinity_gsc_post_id($r['path']); ?>
                <tr>
                    <td><strong><?php echo esc_html($r['query']); ?></strong></td>
                    <td><?php infinity_aud_page_cell($r['path']); ?></td>
                    <td class="num"><?php echo esc_html(number_format_i18n($r['impressions'])); ?></td>
                    <td class="num"><?php echo esc_html(number_format_i18n($r['position'], 1)); ?></td>
                    <td><?php echo wp_kses_post(infinity_seo_health_edit($id, __('Improve page', 'infinity'))); ?></td>
                </tr>
            <?php endforeach; ?>
            <?php if (!$gsc['striking']) : ?><tr><td colspan="5"><?php esc_html_e('No searches sitting just off page one with enough volume yet.', 'infinity'); ?></td></tr><?php endif; ?>
            </tbody>
        </table>

        <div class="aud-cols">
            <div>
                <h3><?php esc_html_e('3. Losing clicks: refresh these', 'infinity'); ?></h3>
                <p class="aud-help"><?php esc_html_e('At least 30% fewer clicks than the 28 days before. Update facts, add what’s new, and republish.', 'infinity'); ?></p>
                <table class="widefat striped aud-t">
                    <thead><tr><th><?php esc_html_e('Page', 'infinity'); ?></th><th class="num"><?php esc_html_e('Clicks', 'infinity'); ?></th><th class="num"><?php esc_html_e('Position', 'infinity'); ?></th><th></th></tr></thead>
                    <tbody>
                    <?php foreach (array_slice($gsc['losing'], 0, 12) as $r) : $id = infinity_gsc_post_id($r['path']); ?>
                        <tr>
                            <td><?php infinity_aud_page_cell($r['path']); ?></td>
                            <td class="num"><?php echo esc_html(number_format_i18n($r['clicks']) . ' ← ' . number_format_i18n($r['before'])); ?></td>
                            <td class="num"><?php echo $r['position'] ? esc_html(number_format_i18n($r['position'], 1) . ' ← ' . number_format_i18n($r['position_before'], 1)) : '—'; ?></td>
                            <td><?php echo wp_kses_post(infinity_seo_health_edit($id, __('Refresh', 'infinity'))); ?></td>
                        </tr>
                    <?php endforeach; ?>
                    <?php if (!$gsc['losing']) : ?><tr><td colspan="4"><?php esc_html_e('No page lost a meaningful share of its clicks.', 'infinity'); ?></td></tr><?php endif; ?>
                    </tbody>
                </table>
            </div>
            <div>
                <h3><?php esc_html_e('4. Content gaps: write for these', 'infinity'); ?></h3>
                <p class="aud-help"><?php esc_html_e('People search for these and Google shows you, but past page two: no page really answers them. Site searches that found nothing are included.', 'infinity'); ?></p>
                <table class="widefat striped aud-t">
                    <thead><tr><th><?php esc_html_e('Search', 'infinity'); ?></th><th class="num"><?php esc_html_e('Demand', 'infinity'); ?></th><th></th></tr></thead>
                    <tbody>
                    <?php
                    $gaps = array();
                    foreach (array_slice($gsc['gaps'], 0, 12) as $g) {
                        $gaps[] = array($g['query'], sprintf(__('%s shown on Google, best position %s', 'infinity'), number_format_i18n($g['impressions']), number_format_i18n($g['best'], 0)));
                    }
                    if ($aud) {
                        foreach ($aud['cur']['terms'] as $q => $term) {
                            if ($term['zero'] >= 2 && count($gaps) < 20) {
                                $gaps[] = array($q, sprintf(__('searched %d× on this site, nothing found', 'infinity'), $term['zero']));
                            }
                        }
                    }
                    foreach ($gaps as $g) : ?>
                        <tr>
                            <td><strong><?php echo esc_html($g[0]); ?></strong></td>
                            <td class="num"><?php echo esc_html($g[1]); ?></td>
                            <td><a class="button button-small" href="<?php echo esc_url(add_query_arg('post_title', rawurlencode(ucfirst($g[0])), admin_url('post-new.php'))); ?>"><?php esc_html_e('Start a post', 'infinity'); ?></a></td>
                        </tr>
                    <?php endforeach; ?>
                    <?php if (!$gaps) : ?><tr><td colspan="3"><?php esc_html_e('No clear gaps yet.', 'infinity'); ?></td></tr><?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>

        <details class="seo-more">
            <summary><?php esc_html_e('Top searches that bring people in', 'infinity'); ?></summary>
            <table class="widefat striped aud-t">
                <thead><tr><th><?php esc_html_e('Search', 'infinity'); ?></th><th><?php esc_html_e('Best page', 'infinity'); ?></th><th class="num"><?php esc_html_e('Clicks', 'infinity'); ?></th><th class="num"><?php esc_html_e('Shown', 'infinity'); ?></th><th class="num"><?php esc_html_e('Best position', 'infinity'); ?></th></tr></thead>
                <tbody>
                <?php foreach ($gsc['queries'] as $q) : ?>
                    <tr><td><?php echo esc_html($q['query']); ?></td><td class="aud-path"><?php echo esc_html($q['path']); ?></td><td class="num"><?php echo esc_html(number_format_i18n($q['clicks'])); ?></td><td class="num"><?php echo esc_html(number_format_i18n($q['impressions'])); ?></td><td class="num"><?php echo esc_html(number_format_i18n($q['best'], 1)); ?></td></tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </details>
    </section>
    <?php
}

function infinity_seo_health_render_scan($scan, $views) {
    $no_desc = infinity_seo_health_sort($scan['no_desc']);
    $alt     = infinity_seo_health_sort($scan['alt'], 'missing');
    $long    = infinity_seo_health_sort($scan['long_title'], 'len');
    $noimg   = infinity_seo_health_sort($scan['no_image']);
    $thin    = infinity_seo_health_sort($scan['thin']);
    $n       = max(1, $scan['scanned']);
    $views_of = function ($path) use ($views) {
        return isset($views[$path]) ? number_format_i18n($views[$path]) : '0';
    };
    $summary = array(
        array('no-desc', __('No written description', 'infinity'), count($no_desc), sprintf(__('of %d pages', 'infinity'), $n)),
        array('alt', __('Images without alt text', 'infinity'), $scan['alt_total'], sprintf(__('of %s images', 'infinity'), number_format_i18n($scan['img_total']))),
        array('long', __('Titles cut off in results', 'infinity'), count($long), sprintf(__('over %d characters', 'infinity'), INFINITY_SEO_TITLE_MAX)),
        array('noimg', __('No share image', 'infinity'), count($noimg), __('no featured image', 'infinity')),
        array('thin', __('Thin pages', 'infinity'), count($thin), sprintf(__('under %d words', 'infinity'), INFINITY_SEO_THIN_WORDS)),
        array('cats', __('Thin categories', 'infinity'), count($scan['thin_cats']), sprintf(__('of %d categories', 'infinity'), $scan['cats'])),
    );
    ?>
    <section class="aud-panel">
        <h2><?php esc_html_e('SEO health', 'infinity'); ?></h2>
        <p class="aud-help"><?php printf(esc_html__('%d published posts and pages scanned. Each list starts with the pages that had the most visits in the last 30 days, so the first fixes are the ones people see.', 'infinity'), (int) $scan['scanned']); ?></p>
        <div class="aud-cards">
            <?php foreach ($summary as $s) : ?>
                <a class="aud-card seo-card<?php echo $s[2] ? ' seo-has' : ''; ?>" href="#seo-<?php echo esc_attr($s[0]); ?>">
                    <h3><?php echo esc_html($s[1]); ?></h3>
                    <div class="v"><?php echo esc_html(number_format_i18n($s[2])); ?></div>
                    <div class="d"><?php echo esc_html($s[3]); ?></div>
                </a>
            <?php endforeach; ?>
        </div>

        <?php
        infinity_seo_health_list('no-desc', __('No written description', 'infinity'),
            __('Google shows its own snippet instead, usually the first lines of the post. Write one or two sentences that say what the reader will learn, in the editor’s SEO panel (Meta description). About 150 characters.', 'infinity'),
            array(__('Page', 'infinity'), __('Visits (30d)', 'infinity'), __('Google would show instead', 'infinity'), ''),
            $no_desc,
            function ($r) use ($views_of) {
                return array(
                    infinity_seo_health_page_html($r['path']),
                    '<span class="num">' . esc_html($views_of($r['path'])) . '</span>',
                    '<span class="seo-auto">' . esc_html('' !== $r['auto'] ? $r['auto'] : __('(nothing: the post starts with media)', 'infinity')) . '</span>',
                    infinity_seo_health_edit($r['id'], __('Write description', 'infinity')),
                );
            }
        );

        infinity_seo_health_list('alt', __('Pages with images missing alt text', 'infinity'),
            __('Alt text is what screen readers read out and what Google Images ranks. Describe what the image shows (“Diagram of the rotator cuff muscles”). In the block editor: select the image → Alt text in the sidebar.', 'infinity'),
            array(__('Page', 'infinity'), __('Visits (30d)', 'infinity'), __('Missing', 'infinity'), ''),
            $alt,
            function ($r) use ($views_of) {
                $fix = empty($r['featured'])
                    ? infinity_seo_health_edit($r['id'], __('Add alt text', 'infinity'))
                    : infinity_seo_health_edit($r['featured'], __('Add alt to featured image', 'infinity'));
                return array(
                    infinity_seo_health_page_html($r['path']),
                    '<span class="num">' . esc_html($views_of($r['path'])) . '</span>',
                    esc_html(empty($r['featured']) ? sprintf(__('%1$d of %2$d images', 'infinity'), $r['missing'], $r['of']) : __('featured image', 'infinity')),
                    $fix,
                );
            }
        );

        infinity_seo_health_list('long', __('Titles cut off in results', 'infinity'),
            sprintf(
                /* translators: %d: suffix length */
                __('Google shows about %1$d characters, and “ – site name” takes %2$d of them. Put the topic first and set a shorter SEO title in the editor’s SEO panel; the post’s own headline can stay as it is.', 'infinity'),
                INFINITY_SEO_TITLE_MAX, $scan['suffix']
            ),
            array(__('Title as shown', 'infinity'), __('Visits (30d)', 'infinity'), __('Length', 'infinity'), ''),
            $long,
            function ($r) use ($views_of) {
                return array(
                    '<a href="' . esc_url(home_url($r['path'])) . '" target="_blank" rel="noopener">' . esc_html($r['title']) . '</a>',
                    '<span class="num">' . esc_html($views_of($r['path'])) . '</span>',
                    esc_html(sprintf(__('%1$d (%2$d over)', 'infinity'), $r['len'], $r['len'] - INFINITY_SEO_TITLE_MAX)),
                    infinity_seo_health_edit($r['id'], __('Shorten SEO title', 'infinity')),
                );
            }
        );

        infinity_seo_health_list('noimg', __('No share image', 'infinity'),
            __('Links shared on social sites and in chat apps show the featured image. Without one they fall back to the default share image, or show none.', 'infinity'),
            array(__('Page', 'infinity'), __('Visits (30d)', 'infinity'), __('Shared links show', 'infinity'), ''),
            $noimg,
            function ($r) use ($views_of) {
                return array(
                    infinity_seo_health_page_html($r['path']),
                    '<span class="num">' . esc_html($views_of($r['path'])) . '</span>',
                    esc_html($r['fallback'] ? __('the default share image', 'infinity') : __('no image', 'infinity')),
                    infinity_seo_health_edit($r['id'], __('Set featured image', 'infinity')),
                );
            }
        );

        infinity_seo_health_list('thin', __('Thin pages', 'infinity'),
            __('Short pages rarely rank, and many of them make a site look thin to search engines. Expand the ones that matter; for the rest, merge them into a related page or set them to noindex.', 'infinity'),
            array(__('Page', 'infinity'), __('Visits (30d)', 'infinity'), __('Words', 'infinity'), ''),
            $thin,
            function ($r) use ($views_of) {
                return array(
                    infinity_seo_health_page_html($r['path']),
                    '<span class="num">' . esc_html($views_of($r['path'])) . '</span>',
                    esc_html(number_format_i18n($r['words'])),
                    infinity_seo_health_edit($r['id'], __('Expand', 'infinity')),
                );
            }
        );
        ?>

        <h3 id="seo-cats"><?php esc_html_e('Thin and duplicate categories', 'infinity'); ?> <span class="seo-count"><?php echo esc_html(number_format_i18n(count($scan['thin_cats']))); ?></span></h3>
        <p class="aud-help"><?php printf(
            esc_html__('Each category is its own page to Google; one with a post or two is a near-empty page. Aim for about a dozen broad categories. To merge: open the category’s posts, use Bulk actions → Edit to add the broader category, then delete the thin one. Deleted categories’ old addresses then 404, so add a redirect if one had search traffic. Categories with %d posts or fewer are listed.', 'infinity'),
            (int) INFINITY_SEO_THIN_CATEGORY
        ); ?></p>
        <?php if ($scan['dup_cats']) : ?>
            <p><strong><?php esc_html_e('Look like the same category:', 'infinity'); ?></strong>
                <?php
                $pairs = array();
                foreach ($scan['dup_cats'] as $pair) {
                    $pairs[] = sprintf(
                        '<a href="%1$s">%2$s</a> (%3$d) &amp; <a href="%4$s">%5$s</a> (%6$d)',
                        esc_url(get_edit_term_link($pair[0]['id'], 'category')), esc_html($pair[0]['name']), $pair[0]['count'],
                        esc_url(get_edit_term_link($pair[1]['id'], 'category')), esc_html($pair[1]['name']), $pair[1]['count']
                    );
                }
                echo wp_kses_post(implode(' · ', $pairs));
                ?>
            </p>
        <?php endif; ?>
        <?php if ($scan['thin_cats']) : ?>
            <div class="seo-chips">
                <?php foreach ($scan['thin_cats'] as $c) : ?>
                    <span class="seo-chip">
                        <a href="<?php echo esc_url(get_edit_term_link($c['id'], 'category')); ?>"><?php echo esc_html($c['name']); ?></a>
                        <a class="seo-chip-n" href="<?php echo esc_url(add_query_arg('category_name', $c['slug'], admin_url('edit.php'))); ?>" title="<?php esc_attr_e('See its posts', 'infinity'); ?>"><?php echo esc_html(sprintf(_n('%d post', '%d posts', $c['count'], 'infinity'), $c['count'])); ?></a>
                    </span>
                <?php endforeach; ?>
            </div>
            <p><a class="button" href="<?php echo esc_url(admin_url('edit-tags.php?taxonomy=category&orderby=count&order=asc')); ?>"><?php esc_html_e('Open Categories, fewest posts first', 'infinity'); ?></a></p>
        <?php else : ?>
            <p><?php esc_html_e('No thin categories.', 'infinity'); ?></p>
        <?php endif; ?>
    </section>
    <?php
}

function infinity_seo_health_page_html($path) {
    ob_start();
    infinity_aud_page_cell($path);
    return ob_get_clean();
}

/**
 * One health list: the first ten rows open, the rest behind "show all".
 *
 * @param callable $cells Row → array of cell HTML (already escaped).
 */
function infinity_seo_health_list($id, $title, $help, array $head, array $rows, callable $cells) {
    $allowed = array(
        'a'    => array('href' => true, 'class' => true, 'target' => true, 'rel' => true),
        'span' => array('class' => true),
        'code' => array(),
    );
    $render = function ($slice) use ($cells, $allowed) {
        foreach ($slice as $r) {
            echo '<tr>';
            foreach ($cells($r) as $i => $cell) {
                echo '<td' . (1 === $i ? ' class="num"' : '') . '>' . wp_kses($cell, $allowed) . '</td>';
            }
            echo '</tr>';
        }
    };
    ?>
    <h3 id="seo-<?php echo esc_attr($id); ?>"><?php echo esc_html($title); ?> <span class="seo-count"><?php echo esc_html(number_format_i18n(count($rows))); ?></span></h3>
    <p class="aud-help"><?php echo esc_html($help); ?></p>
    <?php if (!$rows) : ?>
        <p class="seo-ok">✓ <?php esc_html_e('Nothing to fix here.', 'infinity'); ?></p>
        <?php
        return;
    endif;
    ?>
    <table class="widefat striped aud-t seo-list">
        <thead><tr><?php foreach ($head as $i => $h) : ?><th<?php echo 1 === $i ? ' class="num"' : ''; ?>><?php echo esc_html($h); ?></th><?php endforeach; ?></tr></thead>
        <tbody><?php $render(array_slice($rows, 0, 10)); ?></tbody>
    </table>
    <?php if (count($rows) > 10) : ?>
        <details class="seo-more">
            <summary><?php printf(esc_html__('Show all %d', 'infinity'), count($rows)); ?></summary>
            <table class="widefat striped aud-t seo-list"><tbody><?php $render(array_slice($rows, 10)); ?></tbody></table>
        </details>
    <?php endif;
}

function infinity_seo_health_styles() {
    ?>
    <style>
        .seo-issues{list-style:none;margin:8px 0;padding:0}
        .seo-issues li{display:flex;gap:14px;align-items:center;padding:12px 0;border-top:1px solid #f0f0f1}
        .seo-issues li:first-child{border-top:0}
        .seo-level{flex:0 0 96px;font-weight:600;font-size:12px}
        .seo-critical .seo-level{color:#b32d2e}.seo-warning .seo-level{color:#8a5a00}.seo-info .seo-level{color:#646970}
        .seo-text{flex:1;font-size:14px;line-height:1.5}
        .seo-card{text-decoration:none;color:inherit}
        .seo-card:hover{border-color:#2271b1}
        .seo-card.seo-has .v{color:#b32d2e}
        .seo-count{display:inline-block;background:#f0f0f1;border-radius:10px;padding:0 8px;font-size:12px;font-weight:600;color:#1d2327;vertical-align:1px}
        .seo-auto{color:#646970;font-size:12px;display:block;max-width:60ch}
        .seo-list td:last-child{white-space:nowrap;text-align:right;width:1%}
        .seo-more{margin:6px 0 10px}
        .seo-more summary{cursor:pointer;color:#2271b1;margin:6px 0}
        .seo-ok{color:#00801b}
        .seo-chips{display:flex;flex-wrap:wrap;gap:6px;margin:8px 0 12px}
        .seo-chip{display:inline-flex;gap:6px;align-items:center;border:1px solid #dcdcde;border-radius:14px;padding:3px 10px;background:#fff}
        .seo-chip-n{color:#646970;font-size:12px;text-decoration:none}
        .seo h3[id]{scroll-margin-top:40px}
    </style>
    <?php
}
