<?php
/**
 * Integration checks against a disposable, real WordPress installation.
 *
 * Activate Infinity first, then run:
 * INFINITY_SEO_TESTING=1 WP_TEST_ROOT=/path/to/wordpress php tools/seo-metadata-test.php
 *
 * Playground may instead define INFINITY_SEO_TESTING=true and
 * WP_TEST_ROOT='/wordpress' before requiring this file. No PHPUnit or mocks.
 * Never run against a production database: this creates temporary fixtures.
 */

if ((!defined('INFINITY_SEO_TESTING') || !INFINITY_SEO_TESTING) && '1' !== getenv('INFINITY_SEO_TESTING')) {
    throw new RuntimeException('Use a disposable WordPress installation and explicitly enable INFINITY_SEO_TESTING.');
}
if (!defined('ABSPATH')) {
    $infinity_test_root = defined('WP_TEST_ROOT') ? WP_TEST_ROOT : getenv('WP_TEST_ROOT');
    if (!$infinity_test_root || !is_file($infinity_test_root . '/wp-load.php')) {
        throw new RuntimeException('WP_TEST_ROOT must point to an installed WordPress instance.');
    }
    $_SERVER['HTTP_HOST'] = $_SERVER['HTTP_HOST'] ?? 'localhost';
    $_SERVER['SERVER_NAME'] = $_SERVER['SERVER_NAME'] ?? (parse_url('http://' . $_SERVER['HTTP_HOST'], PHP_URL_HOST) ?: 'localhost');
    $_SERVER['REQUEST_URI'] = '/';
    $_SERVER['REQUEST_METHOD'] = 'GET';
    require $infinity_test_root . '/wp-load.php';
}
if (!function_exists('infinity_seo_meta_tags') || !function_exists('infinity_seo_editor_save')) {
    throw new RuntimeException('Activate the Infinity theme containing seo-metadata.php and seo-editor.php first.');
}

final class Infinity_Metadata_Integration_Test {
    public $assertions = 0;
    public $failures = array();
    public $posts = array();
    public $users = array();
    public $terms = array();

    public function check($condition, $label, $actual = null) {
        $this->assertions++;
        if (!$condition) {
            $message = $label . (null !== $actual ? ' — received ' . var_export($actual, true) : '');
            $this->failures[] = $message;
            echo 'FAIL: ' . $message . "\n";
        }
    }

    public function same($expected, $actual, $label) {
        $this->check($expected === $actual, $label, array('expected' => $expected, 'actual' => $actual));
    }

    public function post($args = array()) {
        $id = wp_insert_post(array_merge(array(
            'post_title' => 'A crystal station activates',
            'post_content' => 'A crystal station lights up.',
            'post_status' => 'publish',
            'post_type' => 'post',
        ), $args), true);
        if (is_wp_error($id)) {
            throw new RuntimeException($id->get_error_message());
        }
        $this->posts[] = $id;
        return $id;
    }

    public function image($label) {
        $source = get_template_directory() . '/screenshot.png';
        $file = wp_upload_bits('infinity-seo-test-' . $label . '.png', null, file_get_contents($source));
        if ($file['error']) {
            throw new RuntimeException($file['error']);
        }
        $id = wp_insert_attachment(array('post_title' => $label, 'post_mime_type' => 'image/png', 'post_status' => 'inherit'), $file['file']);
        $this->posts[] = $id;
        $size = getimagesize($file['file']);
        wp_update_attachment_metadata($id, array(
            'file' => _wp_relative_upload_path($file['file']), 'width' => $size[0], 'height' => $size[1],
        ));
        update_post_meta($id, '_wp_attachment_image_alt', 'Station artwork: ' . $label);
        return $id;
    }

    /** Build a genuine WP_Query, with independent request/Loop state. */
    public function visit($query, $url = '') {
        global $wp_query, $wp_the_query, $post, $wp;
        $_GET = array();
        $_POST = array();
        $_SERVER['REQUEST_URI'] = $url ? (wp_parse_url($url, PHP_URL_PATH) ?: '/') : '/';
        if ($url && wp_parse_url($url, PHP_URL_QUERY)) {
            $_SERVER['REQUEST_URI'] .= '?' . wp_parse_url($url, PHP_URL_QUERY);
        }
        $wp_the_query = new WP_Query($query);
        $wp_query = $wp_the_query;
        $wp->query_vars = $wp_query->query_vars;
        $post = $wp_query->post;
        if ($post) {
            setup_postdata($post);
        }
    }

    public function capture($callback = 'wp_head') {
        ob_start();
        call_user_func($callback);
        return ob_get_clean();
    }

    public function attributes($markup) {
        preg_match_all('/([a-zA-Z_:][a-zA-Z0-9_:.-]*)\s*=\s*([\'"])(.*?)\2/s', $markup, $matches, PREG_SET_ORDER);
        $attrs = array();
        foreach ($matches as $match) {
            $attrs[strtolower($match[1])] = html_entity_decode($match[3], ENT_QUOTES | ENT_HTML5, 'UTF-8');
        }
        return $attrs;
    }

    public function tags($html) {
        preg_match_all('/<meta\b[^>]*>/i', $html, $matches);
        $tags = array();
        foreach ($matches[0] as $markup) {
            $attrs = $this->attributes($markup);
            $key = $attrs['property'] ?? $attrs['name'] ?? '';
            if ($key) {
                $tags[$key][] = $attrs['content'] ?? '';
            }
        }
        return $tags;
    }

    public function value($html, $key) {
        return $this->tags($html)[$key][0] ?? null;
    }

    public function schema($html) {
        preg_match_all('/<script\b([^>]*)>(.*?)<\/script\s*>/is', $html, $matches, PREG_SET_ORDER);
        $nodes = array();
        foreach ($matches as $match) {
            if ('application/ld+json' !== ($this->attributes($match[1])['type'] ?? '')) {
                continue;
            }
            $data = json_decode($match[2], true);
            if (JSON_ERROR_NONE !== json_last_error()) {
                throw new RuntimeException('Invalid JSON-LD: ' . json_last_error_msg());
            }
            $nodes = array_merge($nodes, $data['@graph'] ?? array($data));
        }
        return $nodes;
    }

    public function node($html, $type) {
        foreach ($this->schema($html) as $node) {
            if (in_array($type, (array) ($node['@type'] ?? array()), true)) {
                return $node;
            }
        }
        return array();
    }
}

$infinity_test = new Infinity_Metadata_Integration_Test();
$infinity_option_names = array('blogname', 'blogdescription', 'permalink_structure', 'show_on_front', 'page_on_front', 'page_for_posts', 'infinity_seo_mode', 'infinity_seo_home_description', 'infinity_seo_default_image_id', 'infinity_seo_twitter_site');
$infinity_old_options = array();
foreach ($infinity_option_names as $infinity_option_name) {
    $infinity_old_options[$infinity_option_name] = get_option($infinity_option_name);
}
$infinity_old_user = get_current_user_id();

try {
    update_option('blogname', 'Infinity metadata test');
    update_option('blogdescription', 'Physics and games from our site.');
    update_option('permalink_structure', '/%postname%/');
    update_option('show_on_front', 'posts');
    update_option('page_on_front', 0);
    update_option('page_for_posts', 0);
    update_option('infinity_seo_mode', 'theme');
    update_option('infinity_seo_home_description', '');
    update_option('infinity_seo_default_image_id', 0);
    update_option('infinity_seo_twitter_site', '@elliottelford');
    $GLOBALS['wp_rewrite']->init();

    $author = wp_insert_user(array('user_login' => 'infinity-seo-' . wp_generate_password(8, false), 'user_pass' => wp_generate_password(), 'display_name' => 'Station Author', 'role' => 'author'));
    if (is_wp_error($author)) {
        throw new RuntimeException($author->get_error_message());
    }
    $infinity_test->users[] = $author;
    $admins = get_users(array('role' => 'administrator', 'number' => 1));
    wp_set_current_user($admins[0]->ID);
    $article = $infinity_test->post(array('post_author' => $author, 'post_date' => '2026-01-02 03:04:05'));
    $decoy = $infinity_test->post(array('post_title' => 'Wrong Loop post', 'post_excerpt' => 'Never use this excerpt.', 'post_author' => $admins[0]->ID));
    $static_page_id = $infinity_test->post(array('post_type' => 'page', 'post_title' => 'Station guide'));

    $infinity_test->visit(array('p' => $article), get_permalink($article));
    $html = $infinity_test->capture();
    $infinity_test->same(1, count($infinity_test->tags($html)['description'] ?? array()), 'Exactly one meta description is emitted through wp_head');
    $infinity_test->same('A crystal station lights up.', $infinity_test->value($html, 'description'), 'Content supplies an automatic description');
    $infinity_test->same('article', $infinity_test->value($html, 'og:type'), 'Posts use article Open Graph type');
    $infinity_test->same('summary', $infinity_test->value($html, 'twitter:card'), 'An article without an image uses a summary card');
    $infinity_test->same(null, $infinity_test->value($html, 'og:image'), 'A theme screenshot is not an automatic article image');
    $infinity_test->same('@elliottelford', $infinity_test->value($html, 'twitter:site'), 'The configured social account is emitted');
    $infinity_test->same(get_permalink($article), $infinity_test->value($html, 'og:url'), 'The social URL uses the WordPress canonical identity');
    $infinity_test->check(!empty($infinity_test->node($html, 'BlogPosting')), 'Posts receive BlogPosting structured data');
    wp_update_post(array('ID' => $article, 'post_excerpt' => 'A deliberate editorial excerpt.'));
    $infinity_test->visit(array('p' => $article));
    $infinity_test->same('A deliberate editorial excerpt.', $infinity_test->value($infinity_test->capture(), 'description'), 'An editorial excerpt takes priority over automatic content');

    $description = 'He said "Launch" & Cyl\'s path \\ gate.';
    update_post_meta($article, '_infinity_seo_title', 'Search title for the station');
    update_post_meta($article, '_infinity_seo_description', wp_slash($description));
    update_post_meta($article, '_infinity_social_title', 'Station social title');
    update_post_meta($article, '_infinity_social_description', 'An independent social summary.');
    $GLOBALS['post'] = get_post($decoy);
    setup_postdata($GLOBALS['post']);
    $html = $infinity_test->capture();
    $infinity_test->same($description, $infinity_test->value($html, 'description'), 'Manual description survives attribute escaping and backslashes');
    $infinity_test->same('Station social title', $infinity_test->value($html, 'og:title'), 'The social title overrides the search title');
    $infinity_test->same('Station social title', $infinity_test->value($html, 'twitter:title'), 'Twitter uses the explicit social title');
    $infinity_test->same('An independent social summary.', $infinity_test->value($html, 'twitter:description'), 'Twitter uses the explicit social description');
    $infinity_test->check(false !== strpos(wp_get_document_title(), 'Search title for the station'), 'The SEO title feeds the existing document title');
    $article_node = $infinity_test->node($html, 'BlogPosting');
    $infinity_test->same('Station Author', $article_node['author']['name'] ?? null, 'Author comes from the queried post despite an unrelated Loop');
    $infinity_test->same('A crystal station activates', $article_node['headline'] ?? null, 'Structured headline retains the actual content title');
    $infinity_test->same(get_the_date(DATE_W3C, $article), $article_node['datePublished'] ?? null, 'Publication date uses the queried post');
    $infinity_test->same(get_the_modified_date(DATE_W3C, $article), $article_node['dateModified'] ?? null, 'Modification date uses the queried post');
    $breadcrumb = $infinity_test->node($html, 'BreadcrumbList');
    $last_crumb = end($breadcrumb['itemListElement']);
    $infinity_test->same(get_permalink($article), $last_crumb['item'] ?? null, 'Breadcrumb identity is independent of the Loop');

    $featured = $infinity_test->image('featured');
    $social = $infinity_test->image('social');
    $default = $infinity_test->image('default');
    update_option('infinity_seo_default_image_id', $default);
    $infinity_test->visit(array('p' => $article), get_permalink($article));
    $html = $infinity_test->capture();
    $infinity_test->same(wp_get_attachment_url($default), $infinity_test->value($html, 'og:image'), 'Site image supplies the social fallback');
    $infinity_test->check(!isset($infinity_test->node($html, 'BlogPosting')['image']), 'A generic site image is not represented as an article image');
    set_post_thumbnail($article, $featured);
    $html = $infinity_test->capture();
    $infinity_test->same(wp_get_attachment_url($featured), $infinity_test->value($html, 'og:image'), 'Featured image takes priority over the site image');
    update_post_meta($article, '_infinity_social_image_id', $social);
    $html = $infinity_test->capture();
    $infinity_test->same(wp_get_attachment_url($social), $infinity_test->value($html, 'og:image'), 'Explicit social image takes priority over featured image');
    $infinity_test->same(wp_get_attachment_url($social), $infinity_test->value($html, 'twitter:image'), 'Twitter and Open Graph share the selected image');
    $infinity_test->same('1200', $infinity_test->value($html, 'og:image:width'), 'Image dimensions come from a real attachment');
    $infinity_test->same('Station artwork: social', $infinity_test->value($html, 'twitter:image:alt'), 'Attachment alt text is included');

    $video_url = home_url('/wp-content/uploads/station-fixture.mp4');
    update_post_meta($article, INFINITY_HEADER_VIDEO_META, $video_url);
    update_post_meta($decoy, INFINITY_HEADER_VIDEO_META, home_url('/wp-content/uploads/wrong-loop-video.mp4'));
    $GLOBALS['post'] = get_post($decoy);
    setup_postdata($GLOBALS['post']);
    $html = $infinity_test->capture();
    $infinity_test->same($video_url, $infinity_test->value($html, 'og:video'), 'Header video Open Graph metadata uses the queried post despite another Loop');
    $video_node = $infinity_test->node($html, 'BlogPosting')['video'] ?? array();
    $infinity_test->same('VideoObject', $video_node['@type'] ?? null, 'The article preserves its header VideoObject');
    $infinity_test->same($video_url, $video_node['contentUrl'] ?? null, 'Structured video points to the queried article video');
    $infinity_test->same($description, $video_node['description'] ?? null, 'Structured video uses the saved article description');

    $etu = $infinity_test->post(array('post_type' => 'page', 'post_title' => 'ETU hub', 'post_name' => 'infinity-test-etu'));
    update_post_meta($etu, '_wp_page_template', 'page-explore-the-universe.php');
    update_post_meta($etu, '_infinity_social_image_id', $social);
    $infinity_test->visit(array('page_id' => $etu), get_permalink($etu));
    $html = $infinity_test->capture();
    $infinity_test->same(wp_get_attachment_url($social), $infinity_test->value($html, 'og:image'), 'An explicit ETU social image beats the existing hub artwork filter');
    $infinity_test->check(!empty($infinity_test->node($html, 'VideoGame')), 'The existing ETU VideoGame entity is preserved');
    update_post_meta($etu, '_infinity_schema_type', 'none');
    $html = $infinity_test->capture();
    $infinity_test->same(array(), $infinity_test->schema($html), 'Schema none also suppresses ETU game and FAQ JSON-LD');
    $infinity_test->check(null !== $infinity_test->value($html, 'og:title'), 'Schema none preserves social metadata');
    delete_post_meta($etu, '_infinity_schema_type');
    delete_post_meta($etu, '_infinity_social_image_id');
    $infinity_test->same(infinity_etu_hub_art(), $infinity_test->value($infinity_test->capture(), 'og:image'), 'Clearing the ETU social override restores hub artwork');

    $parkers_page_id = $infinity_test->post(array('post_type' => 'page', 'post_title' => 'Physics collection'));
    update_post_meta($parkers_page_id, '_wp_page_template', 'page-parkers-physics.php');
    $infinity_test->visit(array('page_id' => $parkers_page_id), get_permalink($parkers_page_id));
    $html = $infinity_test->capture();
    $collection_node = array();
    $page_identities = array();
    foreach ($infinity_test->schema($html) as $node) {
        if (in_array($node['@type'] ?? '', array('WebPage', 'CollectionPage'), true)) {
            $page_identities[] = $node['@id'] ?? '';
        }
        if ('CollectionPage' === ($node['@type'] ?? '') && 'ItemList' === ($node['mainEntity']['@type'] ?? '')) {
            $collection_node = $node;
        }
    }
    $infinity_test->check(!empty($collection_node['mainEntity']['itemListElement']), 'The Parker hub preserves its CollectionPage and simulation ItemList');
    $infinity_test->same(array(get_permalink($parkers_page_id) . '#webpage'), array_values(array_unique($page_identities)), 'The Parker collection and general page graph share one webpage identity');
    update_post_meta($parkers_page_id, '_infinity_schema_type', 'none');
    $infinity_test->same(array(), $infinity_test->schema($infinity_test->capture()), 'Schema none also suppresses the Parker collection emitter');

    $infinity_test->visit(array('page_id' => $static_page_id), get_permalink($static_page_id));
    $html = $infinity_test->capture();
    $infinity_test->same('website', $infinity_test->value($html, 'og:type'), 'Ordinary pages use website Open Graph type');
    $infinity_test->check(!empty($infinity_test->node($html, 'WebPage')) && !$infinity_test->node($html, 'BlogPosting'), 'Ordinary pages are not mislabeled as blog posts');
    register_post_type('infinity_test_public', array('public' => true, 'label' => 'Fixture items'));
    $public_cpt = $infinity_test->post(array('post_type' => 'infinity_test_public'));
    $infinity_test->visit(array('p' => $public_cpt, 'post_type' => 'infinity_test_public'));
    $html = $infinity_test->capture();
    $infinity_test->check(!empty($infinity_test->node($html, 'WebPage')) && !$infinity_test->node($html, 'BlogPosting'), 'Public custom content defaults to a web page rather than an article');
    update_post_meta($article, '_infinity_schema_type', 'Article');
    $infinity_test->visit(array('p' => $article));
    $infinity_test->check(!empty($infinity_test->node($infinity_test->capture(), 'Article')), 'An explicit Article schema choice is honored');
    update_post_meta($article, '_infinity_schema_type', 'none');
    $infinity_test->same(array(), $infinity_test->schema($infinity_test->capture()), 'Schema none suppresses the article graph and breadcrumbs');
    delete_post_meta($article, '_infinity_schema_type');

    update_option('show_on_front', 'page');
    update_option('page_on_front', $static_page_id);
    update_option('infinity_seo_home_description', 'Homepage default summary.');
    $infinity_test->visit(array('page_id' => $static_page_id), home_url('/'));
    $infinity_test->same('Homepage default summary.', $infinity_test->value($infinity_test->capture(), 'description'), 'The configured homepage summary is used');
    update_post_meta($static_page_id, '_infinity_seo_description', 'Homepage page override.');
    $infinity_test->same('Homepage page override.', $infinity_test->value($infinity_test->capture(), 'description'), 'A static homepage override beats the site default');

    $posts_page_id = $infinity_test->post(array('post_type' => 'page', 'post_title' => 'Studio dispatches', 'post_excerpt' => 'Updates from the studio archive.'));
    update_option('page_for_posts', $posts_page_id);
    $posts_page_url = trailingslashit(get_permalink($posts_page_id)) . 'page/2/';
    $infinity_test->visit(array('page_id' => $posts_page_id, 'posts_per_page' => 1, 'paged' => 2), $posts_page_url . '?utm_source=test');
    $GLOBALS['post'] = get_post($decoy);
    setup_postdata($GLOBALS['post']);
    $html = $infinity_test->capture();
    $infinity_test->same('Updates from the studio archive.', $infinity_test->value($html, 'description'), 'A separate posts page uses its own excerpt despite an unrelated Loop');
    $infinity_test->check(false !== strpos($infinity_test->value($html, 'og:title') ?? '', 'Studio dispatches'), 'A separate posts page uses the page title rather than a listed article');
    $infinity_test->same($posts_page_url, $infinity_test->value($html, 'og:url'), 'The separate posts-page canonical retains page two and drops tracking');
    $infinity_test->check(!empty($infinity_test->node($html, 'CollectionPage')) && !$infinity_test->node($html, 'BlogPosting'), 'The separate posts page remains a collection instead of an article');
    update_option('show_on_front', 'posts');
    update_option('page_on_front', 0);
    update_option('page_for_posts', 0);
    update_option('infinity_seo_home_description', '');

    $term = wp_insert_term('Metadata fixtures', 'category', array('slug' => 'infinity-metadata-fixtures', 'description' => 'Articles about station activation.'));
    if (is_wp_error($term)) {
        throw new RuntimeException($term->get_error_message());
    }
    $infinity_test->terms[] = array($term['term_id'], 'category');
    $third = $infinity_test->post(array('post_title' => 'Archive fixture'));
    foreach (array($article, $decoy, $third) as $id) {
        wp_set_post_terms($id, array($term['term_id']), 'category');
    }
    $category_url = get_term_link($term['term_id'], 'category');
    $category_page_url = wp_parse_url($category_url, PHP_URL_QUERY)
        ? add_query_arg('paged', 2, $category_url)
        : trailingslashit($category_url) . 'page/2/';
    $infinity_test->visit(array('cat' => $term['term_id'], 'posts_per_page' => 1, 'paged' => 2), add_query_arg('utm_source', 'test', $category_page_url));
    $html = $infinity_test->capture();
    $infinity_test->same('Articles about station activation.', $infinity_test->value($html, 'description'), 'Archive description comes from the term, not its first post');
    $infinity_test->same($category_page_url, $infinity_test->value($html, 'og:url'), 'Archive canonical preserves page two and omits tracking parameters');
    $infinity_test->check(!empty($infinity_test->node($html, 'CollectionPage')) && !$infinity_test->node($html, 'BlogPosting'), 'Archives receive collection metadata');
    $infinity_test->visit(array('posts_per_page' => 1, 'paged' => 2), home_url('/page/2/?utm_source=test'));
    $html = $infinity_test->capture();
    $infinity_test->same('Physics and games from our site.', $infinity_test->value($html, 'description'), 'The latest-posts homepage never inherits the first post description');
    $infinity_test->same(home_url('/page/2/'), $infinity_test->value($html, 'og:url'), 'Latest-posts pagination has a stable canonical URL');

    $shortcode_calls = 0;
    add_shortcode('infinity_metadata_fixture', function () use (&$shortcode_calls) { $shortcode_calls++; return 'DO NOT EXECUTE'; });
    $safe = $infinity_test->post(array('post_content' => '<p>Readable station summary.</p>[infinity_metadata_fixture]HIDDEN[/infinity_metadata_fixture]<script>secretScript()</script><style>.secret{}</style>'));
    $infinity_test->visit(array('p' => $safe));
    $html = $infinity_test->capture();
    $infinity_test->same(0, $shortcode_calls, 'Generating head metadata never executes shortcodes');
    $infinity_test->same('Readable station summary.', $infinity_test->value($html, 'description'), 'Automatic descriptions omit shortcodes, scripts and styles');
    $attack = '</script><script>alert("unsafe")</script> & Ω';
    $html = $infinity_test->capture(function () use ($attack) { infinity_seo_print_json_ld(array('@context' => 'https://schema.org', '@type' => 'WebPage', 'name' => $attack)); });
    $infinity_test->check(false === strpos($html, '</script><script>'), 'JSON-LD cannot terminate its script element');
    $infinity_test->same($attack, $infinity_test->node($html, 'WebPage')['name'] ?? null, 'Safe JSON encoding preserves the original Unicode text');

    register_post_type('infinity_test_hidden', array('public' => false, 'label' => 'Hidden fixture items'));
    $hidden_type = $infinity_test->post(array('post_type' => 'infinity_test_hidden'));
    $infinity_test->visit(array('p' => $hidden_type, 'post_type' => 'infinity_test_hidden'));
    $infinity_test->same(null, $infinity_test->value($infinity_test->capture(), 'description'), 'Published posts in nonpublic content types do not expose metadata');
    foreach (array('private', 'draft', 'future') as $status) {
        $hidden = $infinity_test->post(array('post_status' => $status, 'post_date' => '2099-01-01 00:00:00', 'post_excerpt' => 'Protected content must stay out of metadata.'));
        $infinity_test->visit(array('p' => $hidden, 'post_status' => $status));
        $html = $infinity_test->capture();
        $infinity_test->check(null === $infinity_test->value($html, 'description') && array() === $infinity_test->schema($html), $status . ' posts emit no descriptive theme metadata');
    }
    $protected = $infinity_test->post(array('post_password' => 'secret', 'post_excerpt' => 'Protected content must stay out of metadata.'));
    update_post_meta($protected, INFINITY_HEADER_VIDEO_META, $video_url);
    $infinity_test->visit(array('p' => $protected));
    $_COOKIE['wp-postpass_' . COOKIEHASH] = wp_hash_password('secret');
    $html = $infinity_test->capture();
    $infinity_test->check(null === $infinity_test->value($html, 'description') && array() === $infinity_test->schema($html), 'Password content is excluded even with an unlock cookie');
    $infinity_test->same(null, $infinity_test->value($html, 'og:video'), 'Password protection also suppresses the existing header-video emitter');
    unset($_COOKIE['wp-postpass_' . COOKIEHASH]);
    foreach (array(array('p' => $article, 'preview' => true), array('s' => 'station'), array('feed' => 'rss2')) as $query) {
        $infinity_test->visit($query);
        $html = $infinity_test->capture();
        $infinity_test->check(null === $infinity_test->value($html, 'description') && array() === $infinity_test->schema($html), 'Preview/search/feed context is excluded: ' . wp_json_encode($query));
    }
    $infinity_test->visit(array('p' => $article, 'embed' => true));
    $infinity_test->same(null, $infinity_test->value($infinity_test->capture(), 'description'), 'Embedded post views do not emit canonical-page metadata');
    $infinity_test->visit(array('attachment_id' => $featured));
    $infinity_test->same(null, $infinity_test->value($infinity_test->capture(), 'description'), 'Attachment pages do not emit article metadata');
    $infinity_test->visit(array('p' => $article));
    $GLOBALS['wp_query']->set_404();
    $infinity_test->same(null, $infinity_test->value($infinity_test->capture(), 'description'), '404 responses do not advertise an unrelated post');

    $infinity_test->visit(array('p' => $article));
    wp_set_current_user($admins[0]->ID);
    $_POST = array('_infinity_seo_description' => 'Unauthorized overwrite');
    infinity_seo_editor_save($article, get_post($article));
    $infinity_test->same($description, get_post_meta($article, '_infinity_seo_description', true), 'Saving without a nonce cannot overwrite metadata');
    $_POST['infinity_seo_nonce'] = 'incorrect-nonce';
    infinity_seo_editor_save($article, get_post($article));
    $infinity_test->same($description, get_post_meta($article, '_infinity_seo_description', true), 'An invalid nonce is rejected even for an administrator');
    wp_set_current_user(0);
    $_POST['infinity_seo_nonce'] = wp_create_nonce('infinity_seo_save_' . $article);
    infinity_seo_editor_save($article, get_post($article));
    $infinity_test->same($description, get_post_meta($article, '_infinity_seo_description', true), 'Saving without edit permission cannot overwrite metadata');
    wp_set_current_user($admins[0]->ID);
    $_POST = array('infinity_seo_nonce' => wp_create_nonce('infinity_seo_save_' . $article), '_infinity_seo_description' => wp_slash('Edited "description" & a \\ path.'), '_infinity_social_image_id' => (string) $social);
    infinity_seo_editor_save($article, get_post($article));
    $infinity_test->same('Edited "description" & a \\ path.', get_post_meta($article, '_infinity_seo_description', true), 'Authorized editor saves preserve quotes and backslashes');
    $infinity_test->same('Station social title', get_post_meta($article, '_infinity_social_title', true), 'A partial save preserves omitted fields');
    $_POST['_infinity_seo_description'] = '';
    $_POST['_infinity_social_image_id'] = '0';
    infinity_seo_editor_save($article, get_post($article));
    $infinity_test->check(!metadata_exists('post', $article, '_infinity_seo_description') && !metadata_exists('post', $article, '_infinity_social_image_id'), 'Clearing overrides deletes metadata and restores automatic values');
    $_POST = array();
    $infinity_test->same(wp_get_attachment_url($featured), $infinity_test->value($infinity_test->capture(), 'og:image'), 'Cleared editor image falls back to featured image');

    update_option('infinity_seo_mode', 'off');
    $html = $infinity_test->capture();
    $infinity_test->check(null === $infinity_test->value($html, 'og:title') && array() === $infinity_test->schema($html), 'Off mode suppresses all theme social and structured metadata');
    update_option('infinity_seo_mode', 'auto');
    $infinity_test->check(null !== $infinity_test->value($infinity_test->capture(), 'og:title'), 'Automatic mode supplies metadata without an SEO plugin');
    // Plugin marker is deliberately last: PHP constants cannot be undefined.
    define('WPSEO_VERSION', 'integration-test');
    $html = $infinity_test->capture();
    $infinity_test->check(null === $infinity_test->value($html, 'og:title') && array() === $infinity_test->schema($html), 'Automatic mode yields to a detected full SEO plugin');
    update_option('infinity_seo_mode', 'theme');
    $infinity_test->check(null !== $infinity_test->value($infinity_test->capture(), 'og:title'), 'Explicit theme ownership can restore suppressed metadata');
} finally {
    $_POST = array();
    remove_shortcode('infinity_metadata_fixture');
    foreach (array_reverse($infinity_test->posts) as $id) {
        if ('attachment' === get_post_type($id)) {
            wp_delete_attachment($id, true);
        } else {
            wp_delete_post($id, true);
        }
    }
    foreach ($infinity_test->terms as $term) {
        wp_delete_term($term[0], $term[1]);
    }
    foreach (array('infinity_test_public', 'infinity_test_hidden') as $type) {
        if (post_type_exists($type)) {
            unregister_post_type($type);
        }
    }
    require_once ABSPATH . 'wp-admin/includes/user.php';
    foreach ($infinity_test->users as $id) {
        wp_delete_user($id);
    }
    foreach ($infinity_old_options as $name => $value) {
        false === $value ? delete_option($name) : update_option($name, $value);
    }
    $GLOBALS['wp_rewrite']->init();
    wp_set_current_user($infinity_old_user);
}

echo sprintf("Infinity SEO integration: %d assertions, %d failures.\n", $infinity_test->assertions, count($infinity_test->failures));
if ($infinity_test->failures) {
    throw new RuntimeException('Infinity metadata integration checks failed.');
}
