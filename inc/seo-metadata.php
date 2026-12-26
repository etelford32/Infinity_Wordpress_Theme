<?php
/**
 * Search and sharing metadata. Editor controls live in seo-editor.php.
 *
 * @package Infinity
 */

if (!defined('ABSPATH')) {
    exit;
}

/** Full SEO plugins take ownership in automatic mode. */
function infinity_seo_plugin_name() {
    if (defined('WPSEO_VERSION')) {
        return 'Yoast SEO';
    }
    if (defined('RANK_MATH_VERSION') || class_exists('RankMath')) {
        return 'Rank Math';
    }
    if (defined('AIOSEO_VERSION')) {
        return 'All in One SEO';
    }
    if (defined('SEOPRESS_VERSION')) {
        return 'SEOPress';
    }
    if (defined('THE_SEO_FRAMEWORK_VERSION') || function_exists('the_seo_framework')) {
        return 'The SEO Framework';
    }
    return '';
}

/** Ownership only: safe to call from the editor as well as the front end. */
function infinity_seo_enabled() {
    $mode = get_option('infinity_seo_mode', 'auto');
    $enabled = 'off' !== $mode && ('theme' === $mode || !infinity_seo_plugin_name());
    return (bool) apply_filters('infinity_seo_enabled', $enabled);
}

function infinity_seo_supported_post_types() {
    return array_values(array_diff(get_post_types(array('public' => true)), array('attachment')));
}

/** Never use the first Loop post as the posts-index page's metadata. */
function infinity_seo_context_post() {
    if (is_singular() || (is_home() && get_option('page_for_posts'))) {
        $object = get_queried_object();
        return $object instanceof WP_Post ? $object : null;
    }
    return null;
}

/** Also excludes protected posts after an editor has entered their password. */
function infinity_seo_output_allowed() {
    if (!infinity_seo_enabled() || is_admin() || is_feed() || is_preview()
        || is_404() || is_search() || is_attachment() || is_embed()) {
        return false;
    }
    $post = infinity_seo_context_post();
    if ($post && (!is_post_publicly_viewable($post) || '' !== $post->post_password)) {
        return false;
    }
    if (is_singular() && !$post) {
        return false;
    }
    if (function_exists('infinity_seo_noindex_page_slugs') && is_page(infinity_seo_noindex_page_slugs())) {
        return false;
    }
    return is_front_page() || is_home() || is_singular() || is_category()
        || is_tag() || is_tax() || is_post_type_archive();
}

function infinity_seo_schema_enabled() {
    $post = infinity_seo_context_post();
    return infinity_seo_output_allowed()
        && (!$post || 'none' !== get_post_meta($post->ID, '_infinity_schema_type', true));
}

/** Obtain plain text without executing shortcodes, embeds or content filters. */
function infinity_seo_plain_text($text, $max_length = 0) {
    if (!is_scalar($text)) {
        return '';
    }
    $text = strip_shortcodes((string) $text);
    $text = html_entity_decode($text, ENT_QUOTES | ENT_HTML5, 'UTF-8');
    $text = trim(preg_replace('/\s+/u', ' ', wp_strip_all_tags($text, true)) ?? '');
    if ($max_length > 0 && mb_strlen($text) > $max_length) {
        $short = mb_substr($text, 0, max(1, $max_length - 1));
        $boundary = preg_replace('/\s+\S*$/u', '', $short);
        $text = rtrim($boundary ?: $short) . '…';
    }
    return $text;
}

/** Use WordPress identities, not the request host or tracking query string. */
function infinity_seo_canonical_url() {
    if (is_singular()) {
        return (string) wp_get_canonical_url(infinity_seo_context_post());
    }
    $url = '';
    if (is_front_page()) {
        $url = home_url('/');
    } elseif (is_home()) {
        $page_id = (int) get_option('page_for_posts');
        $url = $page_id ? get_permalink($page_id) : home_url('/');
    } elseif (is_category() || is_tag() || is_tax()) {
        $url = get_term_link(get_queried_object());
    } elseif (is_post_type_archive()) {
        $type = get_queried_object();
        $url = $type instanceof WP_Post_Type ? get_post_type_archive_link($type->name) : '';
    }
    if (!$url || is_wp_error($url)) {
        return '';
    }
    $paged = max(1, (int) get_query_var('paged'));
    if ($paged > 1) {
        global $wp_rewrite;
        if (get_option('permalink_structure') && false === strpos($url, '?')) {
            $url = trailingslashit($url) . user_trailingslashit($wp_rewrite->pagination_base . '/' . $paged, 'paged');
        } else {
            $url = add_query_arg('paged', $paged, $url);
        }
    }
    return esc_url_raw($url);
}

function infinity_seo_description($post = null) {
    if ($post) {
        $custom = infinity_seo_plain_text(get_post_meta($post->ID, '_infinity_seo_description', true));
        if ('' !== $custom) {
            return $custom;
        }
    }
    if (is_front_page()) {
        return infinity_seo_plain_text(get_option('infinity_seo_home_description', '') ?: get_bloginfo('description'));
    }
    if ($post) {
        $description = infinity_seo_plain_text($post->post_excerpt ?: $post->post_content, 160);
        if ('' !== $description) {
            return $description;
        }
    } elseif (is_category() || is_tag() || is_tax()) {
        $term = get_queried_object();
        $description = infinity_seo_plain_text($term->description, 160);
        if ('' !== $description) {
            return $description;
        }
    } elseif (is_post_type_archive()) {
        $type = get_queried_object();
        $description = infinity_seo_plain_text($type->description, 160);
        if ('' !== $description) {
            return $description;
        }
    }
    return infinity_seo_plain_text(get_bloginfo('description'));
}

/** Real attachment dimensions only; no assumptions about remote artwork. */
function infinity_seo_attachment_image($attachment_id) {
    $attachment_id = absint($attachment_id);
    if (!$attachment_id || !wp_attachment_is_image($attachment_id)) {
        return array();
    }
    $image = wp_get_attachment_image_src($attachment_id, 'full');
    if (!$image) {
        return array();
    }
    return array(
        'url'    => esc_url_raw($image[0]),
        'width'  => (int) $image[1],
        'height' => (int) $image[2],
        'type'   => (string) get_post_mime_type($attachment_id),
        'alt'    => infinity_seo_plain_text(get_post_meta($attachment_id, '_wp_attachment_image_alt', true)),
    );
}

/**
 * Explicit social image > featured image > template artwork > site default.
 * The existing infinity_og_image filter remains a template fallback.
 */
function infinity_seo_social_image($post = null) {
    $image = $post ? infinity_seo_attachment_image(get_post_meta($post->ID, '_infinity_social_image_id', true)) : array();
    if ($image) {
        return $image;
    }
    $image = $post ? infinity_seo_attachment_image(get_post_thumbnail_id($post->ID)) : array();
    $original = $image ? $image['url'] : '';
    $filtered = esc_url_raw((string) apply_filters('infinity_og_image', $original));
    if ($filtered && $filtered !== $original) {
        return array('url' => $filtered, 'alt' => '');
    }
    if ($image) {
        return $image;
    }
    return infinity_seo_attachment_image(get_option('infinity_seo_default_image_id', 0));
}

/** Keep WordPress in charge of the single document title and its site suffix. */
function infinity_seo_document_title($parts) {
    if (infinity_seo_output_allowed()) {
        $post = infinity_seo_context_post();
        $title = $post ? infinity_seo_plain_text(get_post_meta($post->ID, '_infinity_seo_title', true)) : '';
        if ('' !== $title) {
            $parts['title'] = $title;
        }
    }
    return $parts;
}
add_filter('document_title_parts', 'infinity_seo_document_title');

/** Shared values for search, social tags and structured data. */
function infinity_seo_metadata() {
    if (!infinity_seo_output_allowed()) {
        return array();
    }
    $post = infinity_seo_context_post();
    $title = infinity_seo_plain_text(wp_get_document_title());
    $description = infinity_seo_description($post);
    $social_title = $post ? infinity_seo_plain_text(get_post_meta($post->ID, '_infinity_social_title', true)) : '';
    $social_description = $post ? infinity_seo_plain_text(get_post_meta($post->ID, '_infinity_social_description', true)) : '';
    $schema = $post ? get_post_meta($post->ID, '_infinity_schema_type', true) : 'auto';
    if (!in_array($schema, array('BlogPosting', 'Article', 'WebPage', 'none'), true)) {
        $schema = is_singular('post') ? 'BlogPosting' : 'WebPage';
    }
    // Aggregation views describe a collection, regardless of a posts-page override.
    if (!is_singular() && !is_front_page()) {
        $schema = 'CollectionPage';
    }
    if (is_front_page()) {
        $schema = 'WebPage';
    }
    return array(
        'post'               => $post,
        'url'                => infinity_seo_canonical_url(),
        'title'              => $title,
        'description'        => $description,
        'social_title'       => $social_title ?: $title,
        'social_description' => $social_description ?: $description,
        'image'              => infinity_seo_social_image($post),
        'schema_type'        => $schema,
        'og_type'            => !is_front_page() && (is_singular('post') || in_array($schema, array('BlogPosting', 'Article'), true)) ? 'article' : 'website',
    );
}

function infinity_seo_meta_tags() {
    $data = infinity_seo_metadata();
    if (!$data || !$data['url']) {
        return;
    }
    if ('' !== $data['description']) {
        printf('<meta name="description" content="%s">' . "\n", esc_attr($data['description']));
    }
    $tags = array(
        'og:title'       => $data['social_title'],
        'og:description' => $data['social_description'],
        'og:url'         => $data['url'],
        'og:type'        => $data['og_type'],
        'og:site_name'   => infinity_seo_plain_text(get_bloginfo('name')),
        'og:locale'      => get_locale(),
    );
    $image = $data['image'];
    if ($image) {
        $tags['og:image'] = $image['url'];
        if ('https' === wp_parse_url($image['url'], PHP_URL_SCHEME)) {
            $tags['og:image:secure_url'] = $image['url'];
        }
        foreach (array('width', 'height', 'type', 'alt') as $field) {
            if (!empty($image[$field])) {
                $tags['og:image:' . $field] = $image[$field];
            }
        }
    }
    if ('article' === $data['og_type'] && $data['post']) {
        $tags['article:published_time'] = get_the_date(DATE_W3C, $data['post']);
        $tags['article:modified_time'] = get_the_modified_date(DATE_W3C, $data['post']);
    }
    foreach ($tags as $key => $value) {
        if ('' !== (string) $value) {
            printf('<meta property="%s" content="%s">' . "\n", esc_attr($key), esc_attr($value));
        }
    }
    $card = $image && (!isset($image['width'], $image['height']) || $image['width'] > $image['height'])
        ? 'summary_large_image' : 'summary';
    $twitter = array(
        'twitter:card'        => $card,
        'twitter:title'       => $data['social_title'],
        'twitter:description' => $data['social_description'],
    );
    $handle = get_option('infinity_seo_twitter_site', '');
    if (is_string($handle) && preg_match('/^@?[A-Za-z0-9_]{1,15}$/', $handle)) {
        $twitter['twitter:site'] = '@' . ltrim($handle, '@');
    }
    if ($image) {
        $twitter['twitter:image'] = $image['url'];
        if (!empty($image['alt'])) {
            $twitter['twitter:image:alt'] = $image['alt'];
        }
    }
    foreach ($twitter as $key => $value) {
        if ('' !== (string) $value) {
            printf('<meta name="%s" content="%s">' . "\n", esc_attr($key), esc_attr($value));
        }
    }
}
add_action('wp_head', 'infinity_seo_meta_tags', 5);

/** Shared by every theme JSON-LD emitter to keep script contents inert. */
function infinity_seo_print_json_ld($data) {
    $json = wp_json_encode($data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE
        | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);
    if (false !== $json) {
        // JSON_HEX_TAG prevents user text from closing this script element.
        printf('<script type="application/ld+json">%s</script>' . "\n", $json); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
    }
}

function infinity_seo_json_ld() {
    if (!infinity_seo_schema_enabled()) {
        return;
    }
    $data = infinity_seo_metadata();
    if (!$data || !$data['url']) {
        return;
    }
    $home = home_url('/');
    $site = array(
        '@type'       => 'WebSite',
        '@id'         => $home . '#website',
        'url'         => $home,
        'name'        => infinity_seo_plain_text(get_bloginfo('name')),
        'inLanguage'  => get_bloginfo('language'),
    );
    $page = array(
        '@type'      => in_array($data['schema_type'], array('BlogPosting', 'Article'), true) ? 'WebPage' : $data['schema_type'],
        '@id'        => $data['url'] . '#webpage',
        'url'        => $data['url'],
        'name'       => $data['title'],
        'isPartOf'   => array('@id' => $site['@id']),
        'inLanguage' => get_bloginfo('language'),
    );
    if ('' !== $data['description']) {
        $page['description'] = $data['description'];
    }
    $graph = array($site, $page);
    $person = is_front_page() ? infinity_seo_person() : null;
    if ($person) {
        $graph[0]['publisher'] = array('@id' => $person['@id']);
        $graph[1]['about'] = array('@id' => $person['@id']);
        $graph[] = $person;
    }
    $post = $data['post'];
    if ($post && in_array($data['schema_type'], array('BlogPosting', 'Article'), true)) {
        $article = array(
            '@type'            => $data['schema_type'],
            '@id'              => $data['url'] . '#article',
            'url'              => $data['url'],
            'headline'         => infinity_seo_plain_text(get_the_title($post)),
            'mainEntityOfPage' => array('@id' => $page['@id']),
            'datePublished'    => get_the_date(DATE_W3C, $post),
            'dateModified'     => get_the_modified_date(DATE_W3C, $post),
            'inLanguage'       => get_bloginfo('language'),
        );
        $author = get_userdata($post->post_author);
        if ($author && $author->display_name) {
            $article['author'] = array(
                '@type' => 'Person',
                'name'  => infinity_seo_plain_text($author->display_name),
                'url'   => get_author_posts_url($author->ID),
            );
        }
        if ('' !== $data['description']) {
            $article['description'] = $data['description'];
        }
        // A generic site fallback is not necessarily representative of an article.
        $image = infinity_seo_attachment_image(get_post_meta($post->ID, '_infinity_social_image_id', true));
        $image = $image ?: infinity_seo_attachment_image(get_post_thumbnail_id($post->ID));
        if ($image) {
            $article['image'] = $image['url'];
        }
        $video = function_exists('infinity_header_video_schema') ? infinity_header_video_schema($post->ID) : null;
        if ($video) {
            $article['video'] = $video;
        }
        $mentions = function_exists('infinity_living_earth_schema_mentions') ? infinity_living_earth_schema_mentions($post) : array();
        if ($mentions) {
            $article['mentions'] = $mentions;
        }
        $graph[1]['mainEntity'] = array('@id' => $article['@id']);
        $graph[] = $article;
    }
    infinity_seo_print_json_ld(array('@context' => 'https://schema.org', '@graph' => apply_filters('infinity_seo_graph', $graph)));
}
add_action('wp_head', 'infinity_seo_json_ld', 6);

/**
 * The site owner, on the homepage only: ties the name to the sites and
 * channel that are theirs. Empty name in the Customizer turns it off.
 */
function infinity_seo_person() {
    $name = infinity_seo_plain_text(get_option('infinity_seo_person_name', 'Elliot Telford'));
    if ('' === $name) {
        return null;
    }
    $same_as = array(get_option('infinity_youtube_url', 'https://www.youtube.com/@thee.t.6444'));
    if (function_exists('infinity_property_urls')) {
        $urls = infinity_property_urls();
        foreach (array('parkers', 'etu', 'landscaping') as $key) {
            $same_as[] = $urls[$key] ?? '';
        }
    }
    $same_as = array_values(array_unique(array_filter(array_map('esc_url_raw', (array) apply_filters('infinity_seo_person_same_as', $same_as)))));
    $person = array(
        '@type' => 'Person',
        '@id'   => home_url('/') . '#person',
        'name'  => $name,
        'url'   => home_url('/'),
    );
    $job = infinity_seo_plain_text(get_option('infinity_seo_person_job', 'Computational astrophysicist'));
    if ('' !== $job) {
        $person['jobTitle'] = $job;
    }
    if ($same_as) {
        $person['sameAs'] = $same_as;
    }
    return apply_filters('infinity_seo_person', $person);
}

/** Core retains responsibility for singular canonical tags. */
function infinity_canonical_tag() {
    if (!infinity_seo_output_allowed() || is_singular()) {
        return;
    }
    $url = infinity_seo_canonical_url();
    if ($url) {
        printf('<link rel="canonical" href="%s">' . "\n", esc_url($url));
    }
}
add_action('wp_head', 'infinity_canonical_tag', 4);

/** Jetpack's social module should not duplicate the theme's social tags. */
function infinity_seo_jetpack_open_graph($enabled) {
    return infinity_seo_enabled() ? false : $enabled;
}
add_filter('jetpack_enable_open_graph', 'infinity_seo_jetpack_open_graph', 20);
