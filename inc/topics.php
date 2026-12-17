<?php
/**
 * Topics: the site's five reader-facing subjects.
 *
 * The site has 200+ WordPress categories, most posts carry several of
 * them, and many are duplicates (physics / physics-2, philosophy /
 * philosophy-2, four Explore the Universe categories). Matching a post
 * to a homepage section by "any category in this list" put a yoga
 * teacher's memorial under Health and physics posts under Travel.
 *
 * Here every post gets exactly ONE topic, its primary topic: the topics
 * are tried in priority order (most specific first) and the first one
 * whose categories the post has wins. So a landscaping post that also
 * carries the old catch-all "health" category is a Landscapes post, and
 * a game devlog filed under physics is a Games post.
 *
 * Topic pages: /?cat=<ids>&topic=<key> lists the posts whose primary
 * topic is <key> (category archive template, topic name as its title).
 *
 * The category lists can be overridden per topic in the Customizer
 * (Homepage Content → Topics); the defaults use the live site's slugs.
 *
 * @package Infinity
 * @since 3.31.0
 */

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Topic definitions, in priority order.
 *
 * @return array<string, array{title:string, slugs:string}>
 */
function infinity_topic_defaults() {
    return array(
        'games' => array(
            'title' => __('Games', 'infinity'),
            'slugs' => 'games,game-development,explore-the-universe,explore-the-universe-2175,explore-the-universe-2175-2,explore-the-universe-2175-demo,explore-the-universe-2175-ost,space-simulation-game,game-soundtracks',
        ),
        'space' => array(
            'title' => __('Space & Simulations', 'infinity'),
            'slugs' => 'physics-2,physics,astrophysics,astrophysics-simulation,science-and-astrophysics,space,space-and-simulations,black-holes,accretion,cosmology,planetary-physics,planetology,solar-system,satellite-dynamics,magnetosphere-simulation,simulator,uranus,venus,environment-simulation,interactive-galaxy-map,machine-learning',
        ),
        'landscapes' => array(
            'title' => __('Landscapes', 'infinity'),
            'slugs' => 'landscaping,construction,trees',
        ),
        'music' => array(
            'title' => __('Music', 'infinity'),
            'slugs' => 'music,edm,edm-album,electronic-music,electro-house-music,experimental-bass-music,music-production,sound-design,the-e-t,glitch-hop,audio,free-album,trance-music-2025,epic-trance-with-bass,neon-horizons-track-release,download-new-trance-single',
        ),
        'mind-body' => array(
            'title' => __('Mind & Body', 'infinity'),
            'slugs' => 'yoga,ashtanga,yoga-philosophy,yoga-practice,yoga-history,yoga-teachers,yoga-teaching,meditation,mindfulness,philosophy,philosophy-2,patanjali,religion,hinduism,buddhism,daoism,taoism,anatomy-2,health,nutrition,breathing,neuroscience-2',
        ),
    );
}

/**
 * Topics with their resolved category IDs (children included).
 *
 * @return array<string, array{title:string, ids:int[]}>
 */
function infinity_topics() {
    static $cache = null;
    if (null !== $cache) {
        return $cache;
    }
    $cache = array();
    foreach (infinity_topic_defaults() as $key => $def) {
        $csv = (string) get_option('infinity_topic_' . str_replace('-', '_', $key) . '_slugs', $def['slugs']);
        $ids = array();
        foreach (array_filter(array_map('sanitize_title', explode(',', $csv))) as $slug) {
            $term = get_category_by_slug($slug);
            if (!$term) {
                continue;
            }
            $ids[] = (int) $term->term_id;
            foreach ((array) get_term_children($term->term_id, 'category') as $child) {
                $ids[] = (int) $child;
            }
        }
        $cache[$key] = array(
            'title' => $def['title'],
            'ids'   => array_values(array_unique($ids)),
        );
    }
    return $cache;
}

/**
 * A post's primary topic key, or '' when none fits.
 */
function infinity_post_topic($post = null) {
    $post = get_post($post);
    if (!$post) {
        return '';
    }
    $cats = array_map('intval', wp_get_post_categories($post->ID));
    foreach (infinity_topics() as $key => $topic) {
        if (array_intersect($cats, $topic['ids'])) {
            return $key;
        }
    }
    return '';
}

/** A topic's display name. */
function infinity_topic_title($key) {
    $topics = infinity_topics();
    return isset($topics[$key]) ? $topics[$key]['title'] : '';
}

/**
 * Link to a topic's page, or '' when the topic has no categories on
 * this site.
 */
function infinity_topic_url($key) {
    $topics = infinity_topics();
    if (empty($topics[$key]['ids'])) {
        return '';
    }
    return add_query_arg(
        array(
            'cat'   => implode(',', $topics[$key]['ids']),
            'topic' => $key,
        ),
        home_url('/')
    );
}

/**
 * Query args for posts whose PRIMARY topic is $key: in the topic's
 * categories and in none of a higher-priority topic's.
 */
function infinity_topic_query_args($key) {
    $topics = infinity_topics();
    if (empty($topics[$key]['ids'])) {
        return array('post__in' => array(0));
    }
    $higher = array();
    foreach ($topics as $k => $t) {
        if ($k === $key) {
            break;
        }
        $higher = array_merge($higher, $t['ids']);
    }
    $args = array('category__in' => $topics[$key]['ids']);
    if ($higher) {
        $args['category__not_in'] = array_values(array_unique($higher));
    }
    return $args;
}

/* -------------------------------------------------------------------------
 * Topic pages
 * ---------------------------------------------------------------------- */

function infinity_topic_query_vars($vars) {
    $vars[] = 'topic';
    return $vars;
}
add_filter('query_vars', 'infinity_topic_query_vars');

/** The requested topic key on a topic page, else ''. */
function infinity_current_topic() {
    $key = sanitize_key((string) get_query_var('topic'));
    return ($key && isset(infinity_topics()[$key]) && is_category()) ? $key : '';
}

function infinity_topic_pre_get_posts($query) {
    if (is_admin() || !$query->is_main_query()) {
        return;
    }
    $key = sanitize_key((string) $query->get('topic'));
    if (!$key || !isset(infinity_topics()[$key]) || !$query->is_category()) {
        return;
    }
    // Replace the plain "any of these categories" match with the
    // primary-topic match, so each post appears under one topic only.
    $query->set('cat', '');
    $query->set('category_name', '');
    foreach (infinity_topic_query_args($key) as $k => $v) {
        $query->set($k, $v);
    }
}
add_action('pre_get_posts', 'infinity_topic_pre_get_posts');

function infinity_topic_archive_title($title) {
    $key = infinity_current_topic();
    return $key ? esc_html(infinity_topic_title($key)) : $title;
}
add_filter('get_the_archive_title', 'infinity_topic_archive_title');

function infinity_topic_archive_description($desc) {
    return infinity_current_topic() ? '' : $desc;
}
add_filter('get_the_archive_description', 'infinity_topic_archive_description');

/** Topic pages are views of existing archives: keep them out of search. */
function infinity_topic_robots($robots) {
    if (infinity_current_topic()) {
        $robots['noindex'] = true;
        $robots['follow']  = true;
    }
    return $robots;
}
add_filter('wp_robots', 'infinity_topic_robots');

/* -------------------------------------------------------------------------
 * Customizer: one category list per topic
 * ---------------------------------------------------------------------- */

function infinity_topics_customize($wp_customize) {
    $section = $wp_customize->get_section('infinity_front_page') ? 'infinity_front_page' : 'title_tagline';
    foreach (infinity_topic_defaults() as $key => $def) {
        $opt = 'infinity_topic_' . str_replace('-', '_', $key) . '_slugs';
        $wp_customize->add_setting($opt, array(
            'type'              => 'option',
            'default'           => $def['slugs'],
            'sanitize_callback' => function ($v) {
                return implode(',', array_filter(array_map('sanitize_title', explode(',', (string) $v))));
            },
        ));
        $wp_customize->add_control($opt, array(
            /* translators: %s: topic name */
            'label'       => sprintf(__('Topic: %s (category slugs)', 'infinity'), $def['title']),
            'description' => __('Comma-separated. A post belongs to the first topic, top to bottom, that lists one of its categories.', 'infinity'),
            'section'     => $section,
            'type'        => 'textarea',
        ));
    }
}
add_action('customize_register', 'infinity_topics_customize', 20);
