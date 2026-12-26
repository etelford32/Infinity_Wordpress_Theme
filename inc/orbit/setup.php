<?php
/** Homepage and topic directory. The existing front-page.php remains the fallback. */
namespace Infinity\Orbit;
defined('ABSPATH') || exit;

if (!function_exists('ElliotTelford\\ArticleDiscovery\\register')
    && is_readable(__DIR__ . '/discovery.php') && is_readable(__DIR__ . '/articles.json')) {
    require_once __DIR__ . '/discovery.php';
}

const ASSETS = '/assets/orbit/';

function ready() {
    if (!apply_filters('infinity_orbit_enabled', true)) {
        return false;
    }
    foreach (['home.php', 'directory.php', 'topics.json', 'picks.json'] as $file) {
        if (!is_readable(__DIR__ . '/' . $file)) {
            return false;
        }
    }
    foreach (['orbit.css', 'demo.css', 'writing.css', 'directory.css', 'orbit.js', 'writing.js', 'discovery.js', 'art/universe.webp'] as $file) {
        if (!is_readable(INFINITY_DIR . ASSETS . $file)) {
            return false;
        }
    }
    return true;
}

// Handle only the vacant /writing/ URL. An actual published page takes precedence.
// No rewrite-rule flush or database migration on launch or rollback.
function route() {
    global $wp, $wp_query;
    if (is_feed() || is_embed() || is_preview() || is_search() || is_paged() || is_trackback()) {
        return;
    }
    $directory = is_404() && 'writing' === trim($wp->request, '/');
    $home = is_front_page() && !is_404() && (!is_singular() || !post_password_required(get_queried_object_id()));
    if ((!$directory && !$home) || !ready()) {
        return;
    }
    if ($directory) {
        $wp_query->is_404 = false;
        $wp_query->is_singular = false;
        $wp_query->is_page = false;
        status_header(200);
        remove_action('template_redirect', 'redirect_canonical');
        remove_action('template_redirect', 'wp_old_slug_redirect');
    }
    add_filter('template_include', static function ($file) use ($directory) {
        return __DIR__ . ($directory ? '/directory.php' : '/home.php');
    }, 99);

    // Keep the WP head, footer, admin bar, Site Kit, RUM and GA event hooks.
    foreach (['infinity_enqueue_scripts', 'infinity_enqueue_navigation_scripts', 'infinity_post_media_assets',
              'infinity_quick_search_assets', 'infinity_reading_tools_assets'] as $callback) {
        remove_action('wp_enqueue_scripts', $callback);
    }
    remove_action('wp_head', 'infinity_theme_mode_boot', 0);
    remove_action('wp_head', 'infinity_preload_fonts', 1);
    remove_action('wp_footer', 'infinity_quick_search_dialog', 5);
    remove_filter('wp_resource_hints', 'infinity_resource_hints', 10);
    add_action('wp_enqueue_scripts', static function () use ($directory) {
        $base = INFINITY_URI . ASSETS;
        $css = $directory ? ['orbit', 'directory'] : ['orbit', 'demo', 'writing'];
        foreach ($css as $name) {
            wp_enqueue_style('infinity-orbit-' . $name, $base . $name . '.css', [], INFINITY_VERSION);
        }
        if (!$directory) {
            foreach (['orbit', 'writing', 'discovery'] as $name) {
                wp_enqueue_script('infinity-orbit-' . $name, $base . $name . '.js', [], INFINITY_VERSION, true);
            }
        }
    }, 30);
    if ($directory) {
        add_filter('pre_get_document_title', static fn() => 'Articles by Topic | Elliot Telford');
        if (infinity_seo_enabled()) {
            add_action('wp_head', static function () {
                echo '<link rel="canonical" href="' . esc_url(home_url('/writing/')) . '">' . "\n";
                echo '<meta name="description" content="Browse Elliot Telford’s articles on physics simulations, making a space game, yoga, anatomy, music, travel and landscaping.">' . "\n";
            }, 5);
        }
    } elseif (infinity_seo_output_allowed()) {
        add_filter('pre_get_document_title', static function ($title) {
            $post = infinity_seo_context_post();
            return $title || ($post && get_post_meta($post->ID, '_infinity_seo_title', true))
                ? $title : 'Elliot Telford | Space Games, Physics Simulations and Yoga';
        });
        add_filter('default_option_infinity_seo_home_description', static fn() =>
            'Try Explore the Universe 2175, explore the night sky with Parker’s Physics and read Elliot Telford’s writing on game development, yoga, anatomy and music.');
        add_filter('infinity_og_image', static fn($url) => $url ?: INFINITY_URI . ASSETS . 'art/mornings.webp', 99);
        add_filter('infinity_seo_graph', __NAMESPACE__ . '\\schema');
    }
}
add_action('template_redirect', __NAMESPACE__ . '\\route', 0);

function topic_for($id) {
    $names = wp_get_post_categories($id, ['fields' => 'names']);
    if (!is_wp_error($names)) {
        $terms = implode(' ', $names);
        foreach (['Game dev' => 'game|universe 2175', 'Physics' => 'physics|astronomy|simulation|space',
                  'Anatomy' => 'anatomy', 'Music' => 'music|soundtrack', 'Yoga' => 'yoga|asana',
                  'Health' => 'health|nutrition', 'Landscaping' => 'landscap|garden', 'Travel' => 'travel',
                  'Science' => 'science', 'Philosophy' => 'philosoph|religion', 'Stories' => 'stories|fiction'] as $topic => $pattern) {
            if (preg_match('/' . $pattern . '/i', $terms)) {
                return $topic;
            }
        }
    }
    return 'Essays';
}

/** One small query, excluding bodies, excerpts, drafts, private and password-protected posts.
 * The editorial map supplements published posts with topics and search terms.
 */
function archive() {
    global $wpdb;
    static $result;
    if (isset($result)) {
        return $result;
    }
    $result = [];
    $topics = json_decode(file_get_contents(__DIR__ . '/topics.json'), true) ?: [];
    $rows = $wpdb->get_results("SELECT ID, post_name, post_title, post_date FROM {$wpdb->posts}
        WHERE post_type = 'post' AND post_status = 'publish' AND post_password = ''
        ORDER BY post_date DESC, ID DESC");
    $simple = '/%postname%/' === get_option('permalink_structure');
    foreach ($rows as $row) {
        $slug = $row->post_name;
        $url = $simple ? home_url('/' . $slug . '/') : get_permalink($row->ID);
        if (!$slug || !$url) {
            continue;
        }
        $title = html_entity_decode(wp_strip_all_tags($row->post_title), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        [$tags, $words] = $topics[$slug] ?? [[topic_for($row->ID)], ''];
        $result[$slug] = [$url, $title ?: $slug, substr($row->post_date, 0, 10), $tags, trim($words . ' ' . $slug), (int) $row->ID];
    }
    return $result;
}

function picks() {
    static $cards;
    if (!isset($cards)) {
        $cards = array_intersect_key(json_decode(file_get_contents(__DIR__ . '/picks.json'), true) ?: [], archive());
    }
    return $cards;
}

function schema($graph) {
    $items = [];
    foreach (picks() as $slug => $card) {
        if (!$card['extra']) {
            $items[] = ['@type' => 'ListItem', 'position' => count($items) + 1,
                        'url' => archive()[$slug][0], 'name' => $card['title']];
        }
    }
    if ($items) {
        $id = home_url('/#writing');
        $graph[1]['@type'] = 'CollectionPage';
        $graph[1]['mainEntity'] = ['@id' => $id];
        $graph[] = ['@type' => 'ItemList', '@id' => $id, 'name' => 'Start here',
                    'numberOfItems' => count($items), 'itemListElement' => $items];
    }
    return $graph;
}

function start_page() {
    ?>
    <!doctype html>
    <html <?php language_attributes(); ?>>
    <head>
        <meta charset="<?php bloginfo('charset'); ?>">
        <meta name="viewport" content="width=device-width,initial-scale=1,viewport-fit=cover">
        <meta name="theme-color" content="#03060b">
        <?php if (!has_site_icon()) : ?>
            <link rel="icon" href="<?php echo esc_url(INFINITY_URI . ASSETS); ?>art/sign.png">
        <?php endif; ?>
        <link rel="preload" href="<?php echo esc_url(INFINITY_URI . ASSETS); ?>art/SpaceGrotesk_700Bold.woff" as="font" type="font/woff" crossorigin>
        <?php wp_head(); ?>
    </head>
    <body <?php body_class('infinity-orbit'); ?>>
    <?php wp_body_open();
}

if (is_admin() && is_readable(__DIR__ . '/analytics.php')) {
    require_once __DIR__ . '/analytics.php';
}
