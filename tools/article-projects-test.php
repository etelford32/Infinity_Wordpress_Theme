<?php
/**
 * Integration checks for the in-article project cards
 * (inc/article-projects.php) against a disposable, real WordPress.
 *
 * INFINITY_ANALYTICS_TESTING=1 WP_TEST_ROOT=/path/to/wordpress php tools/article-projects-test.php
 *
 * Never run against a production database: this creates and deletes
 * posts and terms and changes the card options (restored at the end).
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
if (!function_exists('infinity_article_project_for')) {
    throw new RuntimeException('Activate the Infinity theme containing inc/article-projects.php first.');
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

$options = array('infinity_article_cards', 'infinity_article_card_fallback', 'infinity_article_card_topics_etu', 'infinity_article_card_topics_parkers', 'infinity_article_card_topics_landscaping');
$saved   = array();
foreach ($options as $o) {
    $saved[$o] = get_option($o, null);
    delete_option($o);
}

$made_posts = array();
$made_terms = array();
function term_id($slug, $tax) {
    global $made_terms;
    $t = get_term_by('slug', $slug, $tax);
    if ($t) {
        return (int) $t->term_id;
    }
    $r = wp_insert_term(ucwords(str_replace('-', ' ', $slug)), $tax, array('slug' => $slug));
    $made_terms[] = array((int) $r['term_id'], $tax);
    return (int) $r['term_id'];
}
function make_post($cats, $tags, $content) {
    global $made_posts;
    $id = wp_insert_post(array(
        'post_title'    => 'Card fixture ' . wp_generate_password(6, false),
        'post_status'   => 'publish',
        'post_content'  => $content,
        'post_category' => array_map(function ($s) { return term_id($s, 'category'); }, $cats),
    ));
    if ($tags) {
        wp_set_post_terms($id, $tags, 'post_tag');
    }
    $made_posts[] = $id;
    return $id;
}
/** The article as its own page renders it: main query, inside the loop. */
function render_single($id) {
    global $wp_query, $wp_the_query, $post;
    $wp_query     = new WP_Query(array('p' => $id, 'post_type' => 'post'));
    $wp_the_query = $wp_query;
    $out          = array('content' => '', 'excerpt' => '');
    while (have_posts()) {
        the_post();
        $out['content'] = apply_filters('the_content', get_the_content());
        $out['excerpt'] = get_the_excerpt();
    }
    wp_reset_postdata();
    return $out;
}

$long = '';
for ($i = 1; $i <= 10; $i++) {
    $long .= '<p>Paragraph ' . $i . ' ' . str_repeat('lorem ipsum ', 20) . '</p>' . "\n";
    if (4 === $i) {
        $long .= "<blockquote><p>Quoted one</p><p>Quoted two</p><p>Quoted three</p></blockquote>\n<ul><li><p>Listed</p></li></ul>\n";
    }
}

try {
    /* ---- Choosing the project -------------------------------------- */

    $phys  = make_post(array('physics', 'astrophysics-simulation'), array(), $long);
    $story = make_post(array('storytelling'), array('short-story', 'worldbuilding'), $long);
    $music = make_post(array('music-production'), array('edm'), $long);
    $land  = make_post(array('landscaping'), array('construction'), $long);
    $yoga  = make_post(array('ashtanga'), array('yoga'), $long);
    $tie   = make_post(array('physics'), array('game-development'), $long);
    $aur   = make_post(array('space-weather'), array(), $long);

    check('parkers' === infinity_article_project_for($phys)['project'], 'physics post → Parker\'s Physics', infinity_article_project_for($phys));
    check('etu' === infinity_article_project_for($story)['project'], 'fiction post → ETU');
    check('story' === infinity_article_etu_angle(infinity_article_project_for($story)['matched']), 'fiction post gets the story copy');
    check('music' === infinity_article_etu_angle(infinity_article_project_for($music)['matched']), 'music post gets the music copy');
    check('landscaping' === infinity_article_project_for($land)['project'], 'landscaping post → Telford Landscaping');
    check('all' === infinity_article_project_for($yoga)['project'] && 'fallback' === infinity_article_project_for($yoga)['source'], 'unmatched post → all-three fallback');
    check('etu' === infinity_article_project_for($tie)['project'], 'a tie goes to the first project (ETU)', infinity_article_project_for($tie));
    check('auroracle' === infinity_article_parkers_sim(infinity_article_project_for($aur)['matched'])[0], 'space-weather post → the Auroracle');

    update_option('infinity_article_card_fallback', 'none');
    check('' === infinity_article_project_for($yoga)['project'], 'fallback "none" → no card');
    delete_option('infinity_article_card_fallback');

    update_option('infinity_article_card_topics_landscaping', 'ashtanga');
    check('landscaping' === infinity_article_project_for($yoga)['project'], 'Customizer topic lists are used');
    delete_option('infinity_article_card_topics_landscaping');

    update_post_meta($phys, '_infinity_project_card', 'landscaping');
    check('landscaping' === infinity_article_project_for($phys)['project'], 'the post\'s own choice wins');
    update_post_meta($phys, '_infinity_project_card', 'none');
    check('' === infinity_article_project_for($phys)['project'], 'the post can turn the card off');
    delete_post_meta($phys, '_infinity_project_card');

    /* ---- Rendering in the article ---------------------------------- */

    $r    = render_single($phys);
    $html = $r['content'];
    check(1 === substr_count($html, 'class="article-project '), 'exactly one card in the article', substr_count($html, 'class="article-project '));
    check(false !== strpos($html, 'data-project-block="parkers"'), 'the card is counted as a seen project block');
    check(false !== strpos($html, 'utm_campaign=article_card'), 'links carry utm_campaign=article_card');
    check(false !== strpos($html, 'data-rum="article_card:parkers:'), 'links carry the click label the funnel reads');
    $at = strpos($html, '<aside class="article-project');
    $before = substr($html, 0, $at);
    check(substr_count($before, '<blockquote') === substr_count($before, '</blockquote>') && substr_count($before, '<ul') === substr_count($before, '</ul>'), 'the card never lands inside a quote or list');
    check(substr_count($before, '</p>') >= 3, 'the card comes after at least three paragraphs', substr_count($before, '</p>'));
    check($at > strlen($html) * 0.2 && $at < strlen($html) * 0.75, 'the card sits partway down, not at either end', round($at / strlen($html), 2));
    check(false === strpos($r['excerpt'], 'See the physics live') && false === strpos($r['excerpt'], 'Explore the Universe'), 'the automatic excerpt has no card text', $r['excerpt']);

    $r = render_single($story);
    check(false !== strpos($r['content'], 'data-rum="article_card:etu:wishlist:steam"'), 'the ETU card\'s wishlist button reports its placement');
    check(false !== strpos($r['content'], 'Liked the story?'), 'the fiction card uses the story copy');

    $r = render_single($yoga);
    check(3 === substr_count($r['content'], 'data-project-block='), 'the fallback card shows all three projects');

    $short = make_post(array('physics'), array(), '<p>One</p><p>Two</p>');
    $r     = render_single($short);
    check(preg_match('#</p>\s*<aside class="article-project[^>]*>.*</aside>\s*$#s', $r['content']) === 1, 'a short post gets the card at the end');

    $manual = make_post(array('physics'), array(), '<p>Intro</p>[project_card project="etu"]' . $long);
    $r      = render_single($manual);
    check(1 === substr_count($r['content'], 'class="article-project ') && false !== strpos($r['content'], 'article-project-etu'), '[project_card] places the card and replaces the automatic one');

    $optout = make_post(array('physics'), array(), '<!-- no-project-card -->' . $long);
    check(false === strpos(render_single($optout)['content'], 'article-project'), '<!-- no-project-card --> turns it off');

    update_option('infinity_article_cards', '0');
    check(false === strpos(render_single($phys)['content'], 'article-project'), 'the Customizer switch turns every card off');
    delete_option('infinity_article_cards');

    // Outside the article's own page (lists, widgets, feeds) there is no card
    global $wp_query, $wp_the_query;
    $wp_query = $wp_the_query = new WP_Query(array('post_type' => 'post', 'posts_per_page' => 3));
    $outside  = apply_filters('the_content', get_post_field('post_content', $phys));
    check(false === strpos($outside, 'article-project'), 'no card outside the article\'s own page');

    // Password-protected posts keep their content (and the card) hidden
    $locked = make_post(array('physics'), array(), $long);
    wp_update_post(array('ID' => $locked, 'post_password' => 'secret'));
    check(false === strpos(render_single($locked)['content'], 'article-project'), 'no card on a password-protected post');

    /* ---- Analytics ---------------------------------------------------- */

    check(array('parkers', 'article_card', false) === infinity_aud_click_project('article_card:parkers:sim_hub'), 'funnel reads article-card clicks');
    check(array('etu', 'article_card', true) === infinity_aud_click_project('article_card:etu:wishlist:steam'), 'funnel reads article-card wishlist clicks');
    check('Project cards in articles' === infinity_overview_placement_label('article_card'), 'Analytics names the placement');
} finally {
    foreach ($made_posts as $id) {
        wp_delete_post($id, true);
    }
    foreach ($made_terms as $t) {
        wp_delete_term($t[0], $t[1]);
    }
    foreach ($saved as $o => $v) {
        null === $v ? delete_option($o) : update_option($o, $v);
    }
}

if ($failures) {
    fwrite(STDERR, "FAILED " . count($failures) . " of {$checks} checks:\n - " . implode("\n - ", $failures) . "\n");
    exit(1);
}
echo "OK: {$checks} article project card checks passed\n";
