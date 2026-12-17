<?php
/**
 * In-article project cards.
 *
 * Most visitors land on an article and leave after it; the homepage and
 * Projects page cards never reach them. This puts one card for the
 * project that fits the article (Parker's Physics for physics posts,
 * Explore the Universe 2175 for fiction, game and music posts, Telford
 * Landscaping for landscaping posts) partway down the post, where a
 * reader who is still reading will see it.
 *
 * Choosing the project, in order:
 *   1. The post's own setting (the "Project card" box in the editor).
 *   2. A [project_card] shortcode in the post: placed there, no auto card.
 *   3. The post's categories and tags against each project's topic list
 *      (Customizer → In-article project cards). Most matches wins; a tie
 *      goes to the project listed first (etu, parkers, landscaping).
 *   4. Otherwise the fallback: a small "also by Elliot" card with all
 *      three, one project, or nothing.
 *
 * Every link is tagged placement "article_card", and each card carries
 * data-project-block, so the Analytics funnel and the GA4 rollups count
 * it as seen, clicked and converted like the homepage cards.
 *
 * Filters:
 *   infinity_article_project       (string, WP_Post) project key, '' or 'all'
 *   infinity_article_project_card  (string html, string project, WP_Post)
 *
 * @package Infinity
 * @since 3.29.0
 */

if (!defined('ABSPATH')) {
    exit;
}

const INFINITY_ARTICLE_CARD_PLACEMENT = 'article_card';

/* -------------------------------------------------------------------------
 * Topics
 * ---------------------------------------------------------------------- */

/**
 * Default topic lists, from the live site's categories and tags.
 */
function infinity_article_project_default_topics() {
    return array(
        'etu'         => 'explore-the-universe-2175,explore-the-universe,exploretheuniverse2175,explore-the-universe-2175-demo,explore-the-universe-2175-ost,game-development,indie-game-development,games,space-simulation-game,space-rts,megabot,procedural-generation,npc-relationships,crafting,worldbuilding,game-soundtracks,interactive-galaxy-map,multi-planetary-life,futurism,space-exploration,ai,machine-learning,fiction,short-story,short-stories,storytelling,story,fantasy,the-wanderer,wanderer,wanderer-series,the-e-t,electronic-music,music-production,edm,sound-design,neon-horizons-track-release',
        'parkers'     => 'physics,physics-2,astrophysics,astrophysics-simulation,science-and-astrophysics,space-and-simulations,simulation,simulator,galaxy-simulation,black-holes,black-hole,accretion,cosmology,planetology,planetary-physics,solar-system,uranus,venus,space,satellite-dynamics,magnetosphere-simulation,space-weather,environment-simulation,global-warming,haze,energy,python,pytorch,science,science-2',
        'landscaping' => 'landscaping,construction,trees,ecology,nature,nature-photography',
    );
}

/** Topic slugs per project, from the Customizer. */
function infinity_article_project_topics() {
    $out = array();
    foreach (infinity_article_project_default_topics() as $key => $csv) {
        $csv       = (string) get_option('infinity_article_card_topics_' . $key, $csv);
        $out[$key] = array_values(array_filter(array_map('sanitize_title', explode(',', $csv))));
    }
    return $out;
}

/** The card choices, for the editor box and validation. */
function infinity_article_project_choices() {
    return array(
        ''            => __('Automatic (from categories and tags)', 'infinity'),
        'etu'         => __('Explore the Universe 2175', 'infinity'),
        'parkers'     => __("Parker's Physics", 'infinity'),
        'landscaping' => __('Telford Landscaping', 'infinity'),
        'all'         => __('All three projects', 'infinity'),
        'none'        => __('No project card', 'infinity'),
    );
}

/**
 * Which card a post gets, and the topic slugs that picked it.
 *
 * @return array{project:string, matched:string[], source:string}
 *         project is etu, parkers, landscaping, all or '' (none).
 */
function infinity_article_project_for($post = null) {
    $post = get_post($post);
    $none = array('project' => '', 'matched' => array(), 'source' => 'none');
    if (!$post) {
        return $none;
    }

    $own = (string) get_post_meta($post->ID, '_infinity_project_card', true);
    if ('none' === $own) {
        return $none;
    }
    if ('' !== $own && isset(infinity_article_project_choices()[$own])) {
        return array('project' => $own, 'matched' => array(), 'source' => 'post');
    }

    $slugs = array();
    foreach (array('category', 'post_tag') as $tax) {
        $terms = get_the_terms($post->ID, $tax);
        if (is_array($terms)) {
            foreach ($terms as $t) {
                $slugs[$t->slug] = true;
            }
        }
    }

    $best = '';
    $hits = array();
    foreach (infinity_article_project_topics() as $key => $topics) {
        $m = array_values(array_filter($topics, function ($s) use ($slugs) {
            return isset($slugs[$s]);
        }));
        if (count($m) > count($hits)) {
            $best = $key;
            $hits = $m;
        }
    }
    if ($best) {
        return array('project' => $best, 'matched' => $hits, 'source' => 'topics');
    }

    $fallback = (string) get_option('infinity_article_card_fallback', 'none');
    if (!in_array($fallback, array('all', 'etu', 'parkers', 'landscaping'), true)) {
        return $none;
    }
    return array('project' => $fallback, 'matched' => array(), 'source' => 'fallback');
}

/* -------------------------------------------------------------------------
 * Cards
 * ---------------------------------------------------------------------- */

/**
 * The Parker's Physics simulation that fits the matched topics.
 *
 * @return array{0:string,1:string,2:string,3:string} id, title, line, url
 */
function infinity_article_parkers_sim($matched) {
    $urls = infinity_property_urls();
    $base = trailingslashit($urls['parkers']);
    $sim  = function ($id, $path) use ($base) {
        $s = function_exists('infinity_living_earth_sim') ? infinity_living_earth_sim($id) : null;
        return $s ? $s['url'] : $base . $path;
    };
    $picks = array(
        array(array('space-weather', 'magnetosphere-simulation'), 'auroracle', __('The Auroracle', 'infinity'), __('Live space-weather and aurora forecasts, from real solar-wind data.', 'infinity'), $base . 'auroracle.html'),
        array(array('global-warming', 'haze', 'environment-simulation', 'energy'), 'pollution_lab', __('Pollution Lab', 'infinity'), __('Live PM2.5 around the world, hotspot detection and aerosol climate forcing.', 'infinity'), $sim('pollution-lab', 'pollution.html')),
        array(array('planetology', 'planetary-physics'), 'inner_earth', __('Inner Earth', 'infinity'), __('Live earthquakes crossing a true-radius Earth, built from the published models.', 'infinity'), $sim('inner-earth', 'earth-interior.html')),
    );
    foreach ($picks as $p) {
        if (array_intersect($p[0], $matched)) {
            return array($p[1], $p[2], $p[3], $p[4]);
        }
    }
    return array('hub', __("Parker's Physics", 'infinity'), __('Real physics you can run in your browser: live Earth weather, aurora forecasts, glaciers tracked from orbit and earthquakes crossing the planet.', 'infinity'), $urls['parkers']);
}

/**
 * The Parker's Physics simulation the article itself links to, if any:
 * the first parkersphysics.com page link in the post. An article about
 * the ring current should end on the ring-current simulation, not on
 * whichever simulation its categories happen to match.
 *
 * @return array{0:string,1:string,2:string,3:string}|null id, title, line, url
 */
function infinity_article_linked_sim($post) {
    $post = get_post($post);
    if (!$post) {
        return null;
    }
    $urls = infinity_property_urls();
    $host = preg_replace('/^www\./', '', strtolower((string) wp_parse_url($urls['parkers'], PHP_URL_HOST)));
    if (!$host || !preg_match_all('#href=["\'](https?://(?:www\.)?' . preg_quote($host, '#') . '/([a-z0-9-]+)\.html)[^"\']*["\']#i', (string) $post->post_content, $m, PREG_SET_ORDER)) {
        return null;
    }
    $known = array(
        'ring-current'   => array(__('the Ring Current simulation', 'infinity'), __('The physics from this article, running live on today\'s solar wind.', 'infinity')),
        'auroracle'      => array(__('The Auroracle', 'infinity'), __('Live space-weather and aurora forecasts, from real solar-wind data.', 'infinity')),
        'earth'          => array(__('Real-Time Earth Weather', 'infinity'), __('Clouds, wind, storm fronts and the aurora, live.', 'infinity')),
        'pollution'      => array(__('Pollution Lab', 'infinity'), __('Live PM2.5 around the world, hotspot detection and aerosol climate forcing.', 'infinity')),
        'earth-interior' => array(__('Inner Earth', 'infinity'), __('Live earthquakes crossing a true-radius Earth.', 'infinity')),
        'glacier-watch'  => array(__('Glacier Watch', 'infinity'), __('48 glaciers tracked from orbit every few days.', 'infinity')),
    );
    $page = strtolower($m[0][2]);
    $url  = $m[0][1];
    if (isset($known[$page])) {
        return array(str_replace('-', '_', $page), $known[$page][0], $known[$page][1], $url);
    }
    return array(str_replace('-', '_', $page), __('the simulation from this article', 'infinity'), __('See what you just read about, running live.', 'infinity'), $url);
}

/** ETU copy angle: fiction readers, music listeners, or the game itself. */
function infinity_article_etu_angle($matched) {
    $story = array('fiction', 'short-story', 'short-stories', 'storytelling', 'story', 'fantasy', 'the-wanderer', 'wanderer', 'wanderer-series', 'the-e-t', 'worldbuilding');
    $music = array('electronic-music', 'music-production', 'edm', 'sound-design', 'game-soundtracks', 'neon-horizons-track-release', 'explore-the-universe-2175-ost');
    $s = count(array_intersect($story, $matched));
    $m = count(array_intersect($music, $matched));
    if ($s && $s >= $m) {
        return 'story';
    }
    if ($m) {
        return 'music';
    }
    return 'game';
}

/**
 * One tagged link (outbound UTM plus the data-* the trackers read).
 */
function infinity_article_card_link($project, $url, $cta, $label, $class) {
    ob_start();
    infinity_project_attrs($project, INFINITY_ARTICLE_CARD_PLACEMENT, $cta);
    $attrs = ob_get_clean();
    return sprintf(
        '<a class="%1$s" href="%2$s" target="_blank" rel="noopener"%3$s>%4$s</a>',
        esc_attr($class),
        esc_url(infinity_project_href($url, INFINITY_ARTICLE_CARD_PLACEMENT, $cta)),
        $attrs,
        $label
    );
}

/**
 * Card HTML for a project key (etu, parkers, landscaping or all).
 */
function infinity_article_project_card_html($project, $matched = array(), $post = null) {
    $urls = infinity_property_urls();
    $arr  = ' <span aria-hidden="true">&rarr;</span>';
    $html = '';

    if ('etu' === $project) {
        $angle = infinity_article_etu_angle($matched);
        $lines = array(
            'story' => array(__('Liked the story? Step into one.', 'infinity'), __('Explore the Universe 2175 is my 2D space sci-fi game: discover new worlds, escape MEGABOT\'s influence and rebel against the robots, with adaptive AI that learns how you fly.', 'infinity')),
            'music' => array(__('Hear it in the game', 'infinity'), __('My music also scores Explore the Universe 2175, a 2D space sci-fi game with adaptive AI that learns how you fly. The free demo is on Steam.', 'infinity')),
            'game'  => array(__('The game I\'m making', 'infinity'), __('Explore the Universe 2175 is a 2D space sci-fi game with adaptive AI that learns how you fly. Discover new worlds and rebel against MEGABOT. The free demo is on Steam.', 'infinity')),
        );
        ob_start();
        infinity_etu_wishlist_cta(array('size' => 'md', 'campaign' => INFINITY_ARTICLE_CARD_PLACEMENT));
        $wish = ob_get_clean();
        $html = sprintf(
            '<aside class="article-project article-project-etu" data-project-block="etu" data-placement="%1$s" data-angle="%2$s" aria-label="%3$s">'
            . '<img class="article-project-logo" src="%4$s" alt="" width="44" height="44" loading="lazy" decoding="async" onerror="this.remove();">'
            . '<div class="article-project-body"><p class="article-project-kicker">%5$s</p><p class="article-project-title">%6$s</p><p class="article-project-copy">%7$s</p>'
            . '<div class="article-project-actions">%8$s%9$s</div></div></aside>',
            esc_attr(INFINITY_ARTICLE_CARD_PLACEMENT),
            esc_attr($angle),
            esc_attr__('From the author: Explore the Universe 2175', 'infinity'),
            esc_url(infinity_property_logo_url('etu', $urls['etu'])),
            esc_html($lines[$angle][0]),
            esc_html__('Explore the Universe 2175', 'infinity'),
            esc_html($lines[$angle][1]),
            $wish,
            infinity_article_card_link('etu', $urls['etu'], 'site', esc_html__('About the game', 'infinity') . $arr, 'article-project-link')
        );
    } elseif ('parkers' === $project) {
        $linked = infinity_article_linked_sim($post);
        list($sim_id, $title, $line, $url) = $linked ? $linked : infinity_article_parkers_sim($matched);
        $is_hub = 'hub' === $sim_id;
        $html = sprintf(
            '<aside class="article-project article-project-parkers" data-project-block="parkers" data-placement="%1$s" aria-label="%2$s">'
            . '<img class="article-project-logo" src="%3$s" alt="" width="44" height="44" loading="lazy" decoding="async" onerror="this.remove();">'
            . '<div class="article-project-body"><p class="article-project-kicker">%4$s</p><p class="article-project-title">%5$s</p><p class="article-project-copy">%6$s</p>'
            . '<div class="article-project-actions">%7$s%8$s</div></div></aside>',
            esc_attr(INFINITY_ARTICLE_CARD_PLACEMENT),
            esc_attr__("See it live on Parker's Physics", 'infinity'),
            esc_url(infinity_property_logo_url('parkers', $urls['parkers'])),
            esc_html__('See the physics live', 'infinity'),
            esc_html($is_hub ? $title : ucfirst(sprintf(__("%s on Parker's Physics", 'infinity'), $title))),
            esc_html($line . ' ' . __('Free, no install.', 'infinity')),
            infinity_article_card_link('parkers', $url, 'sim_' . $sim_id, esc_html($is_hub ? __('Open the simulations', 'infinity') : sprintf(__('Open %s', 'infinity'), $title)) . $arr, 'article-project-btn'),
            $is_hub ? '' : infinity_article_card_link('parkers', $urls['parkers'], 'site', esc_html__('All simulations', 'infinity') . $arr, 'article-project-link')
        );
    } elseif ('landscaping' === $project) {
        $site = trailingslashit($urls['landscaping']);
        $html = sprintf(
            '<aside class="article-project article-project-landscaping" data-project-block="landscaping" data-placement="%1$s" aria-label="%2$s">'
            . '<img class="article-project-logo" src="%3$s" alt="" width="44" height="44" loading="lazy" decoding="async" onerror="this.remove();">'
            . '<div class="article-project-body"><p class="article-project-kicker">%4$s</p><p class="article-project-title">%5$s</p><p class="article-project-copy">%6$s</p>'
            . '<div class="article-project-actions">%7$s%8$s</div></div></aside>',
            esc_attr(INFINITY_ARTICLE_CARD_PLACEMENT),
            esc_attr__('Telford Landscaping', 'infinity'),
            esc_url(infinity_property_logo_url('landscaping', $urls['landscaping'])),
            esc_html__('Off the screen', 'infinity'),
            esc_html__('Telford Landscaping', 'infinity'),
            esc_html__('Design-build landscaping in the Sacramento foothills. Preview your yard in 3D, then watch it grow 30 years ahead.', 'infinity'),
            infinity_article_card_link('landscaping', $site . 'app', 'design_tool', esc_html__('Try the 3D design studio', 'infinity') . $arr, 'article-project-btn'),
            infinity_article_card_link('landscaping', $site . '#contact', 'consult', esc_html__('Request a consultation', 'infinity') . $arr, 'article-project-link')
        );
    } elseif ('all' === $project) {
        $items = array(
            array('etu', $urls['etu'], __('Explore the Universe 2175', 'infinity'), __('My 2D space sci-fi game, free demo on Steam', 'infinity')),
            array('parkers', $urls['parkers'], __("Parker's Physics", 'infinity'), __('Live physics and Earth simulations in your browser', 'infinity')),
            array('landscaping', $urls['landscaping'], __('Telford Landscaping', 'infinity'), __('Design-build landscaping, with a 3D yard designer', 'infinity')),
        );
        $li = '';
        foreach ($items as $it) {
            $inner = sprintf(
                '<img src="%1$s" alt="" width="32" height="32" loading="lazy" decoding="async" onerror="this.remove();"><span><strong>%2$s</strong><span>%3$s</span></span>',
                esc_url(infinity_property_logo_url($it[0], $it[1])),
                esc_html($it[2]),
                esc_html($it[3])
            );
            $li .= '<li data-project-block="' . esc_attr($it[0]) . '">' . infinity_article_card_link($it[0], $it[1], 'all', $inner, 'article-project-mini') . '</li>';
        }
        $html = sprintf(
            '<aside class="article-project article-project-all" data-placement="%1$s" aria-label="%2$s"><p class="article-project-kicker">%3$s</p><ul>%4$s</ul></aside>',
            esc_attr(INFINITY_ARTICLE_CARD_PLACEMENT),
            esc_attr__("The author's other projects", 'infinity'),
            esc_html__('Also by the author', 'infinity'),
            $li
        );
    }

    return (string) apply_filters('infinity_article_project_card', $html, $project, get_post($post));
}

/* -------------------------------------------------------------------------
 * Placement in the post
 * ---------------------------------------------------------------------- */

/**
 * Byte offset just after the top-level paragraph closest to 40% of the
 * way through, never before the third; -1 when the post is too short
 * (the card then goes at the end).
 *
 * Paragraphs inside quotes, lists, tables, figures and other blocks are
 * skipped, so the card never lands inside one of them.
 */
function infinity_article_card_offset($html) {
    if (!preg_match_all('#<(/?)(blockquote|ul|ol|table|figure|div|details|aside|pre|section)\b[^>]*>|</p>#i', $html, $m, PREG_OFFSET_CAPTURE | PREG_SET_ORDER)) {
        return -1;
    }
    $depth = 0;
    $ends  = array();
    foreach ($m as $tok) {
        $tag = $tok[0][0];
        if ('</p>' === strtolower($tag)) {
            if (0 === $depth) {
                $ends[] = $tok[0][1] + 4;
            }
            continue;
        }
        if ('/' === $tok[1][0]) {
            $depth = max(0, $depth - 1);
        } elseif ('/>' !== substr($tag, -2)) {
            $depth++;
        }
    }
    if (count($ends) < 5) {
        return -1;
    }
    $target = (int) (strlen($html) * 0.4);
    $best   = $ends[2];
    foreach (array_slice($ends, 2, -1) as $end) {
        if (abs($end - $target) < abs($best - $target)) {
            $best = $end;
        }
    }
    return $best;
}

/** Whether this the_content call is the article itself, on its own page. */
function infinity_article_card_context() {
    if (is_admin() || is_feed() || (defined('REST_REQUEST') && REST_REQUEST) || wp_doing_ajax()) {
        return false;
    }
    if (doing_filter('get_the_excerpt') || doing_filter('wp_trim_excerpt')) {
        return false;
    }
    if (!is_singular('post') || !in_the_loop() || !is_main_query()) {
        return false;
    }
    $post = get_post();
    if (!$post || (int) $post->ID !== (int) get_queried_object_id() || post_password_required($post)) {
        return false;
    }
    return '1' === (string) get_option('infinity_article_cards', '1');
}

function infinity_article_project_filter($content) {
    static $done = array();
    if (!infinity_article_card_context()) {
        return $content;
    }
    $post = get_post();
    if (isset($done[$post->ID]) || false !== strpos($content, 'class="article-project ')) {
        return $content;
    }
    if (has_shortcode((string) $post->post_content, 'project_card') || false !== strpos((string) $post->post_content, '<!-- no-project-card -->')) {
        return $content;
    }

    $pick    = infinity_article_project_for($post);
    $project = (string) apply_filters('infinity_article_project', $pick['project'], $post);
    if ('' === $project) {
        return $content;
    }
    $card = infinity_article_project_card_html($project, $pick['matched'], $post);
    if ('' === $card) {
        return $content;
    }
    $done[$post->ID] = true;

    if ('middle' !== get_option('infinity_article_card_position', 'end')) {
        // The article's last beat: one next step, after the last paragraph
        $card = preg_replace('/class="article-project /', 'class="article-project is-end ', $card, 1);
        return $content . "\n" . $card;
    }
    $at = infinity_article_card_offset($content);
    return $at < 0 ? $content . "\n" . $card : substr($content, 0, $at) . "\n" . $card . "\n" . substr($content, $at);
}
// After the TOC (20) adds heading ids, before lazy-loading (30)
add_filter('the_content', 'infinity_article_project_filter', 25);

/**
 * [project_card project="etu|parkers|landscaping|all"] places a card by
 * hand; without project it picks one the same way as the automatic card.
 */
function infinity_project_card_shortcode($atts) {
    $atts = shortcode_atts(array('project' => ''), $atts, 'project_card');
    $p    = sanitize_key($atts['project']);
    $pick = infinity_article_project_for(get_post());
    if (!in_array($p, array('etu', 'parkers', 'landscaping', 'all'), true)) {
        $p = $pick['project'];
    }
    return $p ? infinity_article_project_card_html($p, $pick['matched'], get_post()) : '';
}
add_shortcode('project_card', 'infinity_project_card_shortcode');

/* -------------------------------------------------------------------------
 * Editor box and Customizer
 * ---------------------------------------------------------------------- */

function infinity_article_project_meta_box() {
    add_meta_box('infinity-project-card', __('Project card', 'infinity'), 'infinity_article_project_meta_render', 'post', 'side', 'default', array(
        '__block_editor_compatible_meta_box' => true,
    ));
}
add_action('add_meta_boxes', 'infinity_article_project_meta_box');

function infinity_article_project_meta_render($post) {
    wp_nonce_field('infinity_project_card_' . $post->ID, 'infinity_project_card_nonce');
    $own  = (string) get_post_meta($post->ID, '_infinity_project_card', true);
    $auto = infinity_article_project_for($post);
    echo '<select name="_infinity_project_card" id="infinity-project-card-select" class="widefat">';
    foreach (infinity_article_project_choices() as $value => $label) {
        printf('<option value="%s"%s>%s</option>', esc_attr($value), selected($own, $value, false), esc_html($label));
    }
    echo '</select><p class="description">';
    if ('' === $own) {
        $names = infinity_article_project_choices();
        if ('' === $auto['project']) {
            esc_html_e('Automatic: no card on this post.', 'infinity');
        } else {
            $why = $auto['matched'] ? sprintf(__('from: %s', 'infinity'), implode(', ', array_slice($auto['matched'], 0, 4))) : __('no topic matched, so the fallback', 'infinity');
            /* translators: 1: project name, 2: reason */
            echo esc_html(sprintf(__('Automatic picks %1$s (%2$s).', 'infinity'), $names[$auto['project']], $why));
        }
        echo ' ';
    }
    esc_html_e('Shown partway down the post. To place it yourself, add [project_card] where you want it.', 'infinity');
    echo '</p>';
}

function infinity_article_project_meta_save($post_id) {
    if ((defined('DOING_AUTOSAVE') && DOING_AUTOSAVE) || wp_is_post_revision($post_id) || !current_user_can('edit_post', $post_id)) {
        return;
    }
    if (!isset($_POST['infinity_project_card_nonce'], $_POST['_infinity_project_card'])
        || !wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['infinity_project_card_nonce'])), 'infinity_project_card_' . $post_id)) {
        return;
    }
    $v = sanitize_key(wp_unslash($_POST['_infinity_project_card']));
    if ('' === $v || !isset(infinity_article_project_choices()[$v])) {
        delete_post_meta($post_id, '_infinity_project_card');
    } else {
        update_post_meta($post_id, '_infinity_project_card', $v);
    }
}
add_action('save_post_post', 'infinity_article_project_meta_save');

function infinity_article_cards_sanitize_fallback($v) {
    return in_array($v, array('all', 'etu', 'parkers', 'landscaping', 'none'), true) ? $v : 'all';
}

function infinity_article_cards_sanitize_topics($v) {
    return implode(',', array_filter(array_map('sanitize_title', explode(',', (string) $v))));
}

function infinity_article_cards_customize($wp_customize) {
    $wp_customize->add_section('infinity_article_cards', array(
        'title'       => __('In-article project cards', 'infinity'),
        'description' => __('One card for a matching project in each post, after the last paragraph by default. A post\'s own "Project card" setting overrides this.', 'infinity'),
        'priority'    => 36,
    ));
    $wp_customize->add_setting('infinity_article_cards', array(
        'type'              => 'option',
        'default'           => '1',
        'sanitize_callback' => function ($v) { return $v ? '1' : '0'; },
    ));
    $wp_customize->add_control('infinity_article_cards', array(
        'label'   => __('Show project cards in posts', 'infinity'),
        'section' => 'infinity_article_cards',
        'type'    => 'checkbox',
    ));
    $wp_customize->add_setting('infinity_article_card_fallback', array(
        'type'              => 'option',
        'default'           => 'none',
        'sanitize_callback' => 'infinity_article_cards_sanitize_fallback',
    ));
    $wp_customize->add_control('infinity_article_card_fallback', array(
        'label'       => __('Posts that match no project', 'infinity'),
        'description' => __('For example yoga, anatomy and philosophy posts.', 'infinity'),
        'section'     => 'infinity_article_cards',
        'type'        => 'select',
        'choices'     => array(
            'all'         => __('Small card with all three projects', 'infinity'),
            'etu'         => __('Explore the Universe 2175', 'infinity'),
            'parkers'     => __("Parker's Physics", 'infinity'),
            'landscaping' => __('Telford Landscaping', 'infinity'),
            'none'        => __('No card (the subscribe form follows the post)', 'infinity'),
        ),
    ));
    $wp_customize->add_setting('infinity_article_card_position', array(
        'type'              => 'option',
        'default'           => 'end',
        'sanitize_callback' => function ($v) { return 'middle' === $v ? 'middle' : 'end'; },
    ));
    $wp_customize->add_control('infinity_article_card_position', array(
        'label'   => __('Where the card goes', 'infinity'),
        'section' => 'infinity_article_cards',
        'type'    => 'select',
        'choices' => array(
            'end'    => __('After the last paragraph', 'infinity'),
            'middle' => __('Partway down the post', 'infinity'),
        ),
    ));
    $names = array(
        'etu'         => __('Explore the Universe 2175 topics', 'infinity'),
        'parkers'     => __("Parker's Physics topics", 'infinity'),
        'landscaping' => __('Telford Landscaping topics', 'infinity'),
    );
    foreach (infinity_article_project_default_topics() as $key => $csv) {
        $id = 'infinity_article_card_topics_' . $key;
        $wp_customize->add_setting($id, array(
            'type'              => 'option',
            'default'           => $csv,
            'sanitize_callback' => 'infinity_article_cards_sanitize_topics',
        ));
        $wp_customize->add_control($id, array(
            'label'       => $names[$key],
            'description' => __('Category and tag slugs, comma-separated.', 'infinity'),
            'section'     => 'infinity_article_cards',
            'type'        => 'textarea',
        ));
    }
}
add_action('customize_register', 'infinity_article_cards_customize');
