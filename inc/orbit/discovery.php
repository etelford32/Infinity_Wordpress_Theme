<?php
/** Article SEO defaults and contextual links for Infinity. */
namespace ElliotTelford\ArticleDiscovery;
defined( 'ABSPATH' ) || exit;

function rules() {
    static $map;
    if ( ! isset( $map ) ) {
        $map = json_decode( file_get_contents( __DIR__ . '/articles.json' ), true ) ?: array();
    }
    return $map;
}

function current_rule() {
    if ( ! function_exists( 'infinity_seo_output_allowed' ) || ! is_singular( 'post' ) ||
         ! infinity_seo_output_allowed() || ! is_main_query() || is_feed() || is_preview() ||
         ( defined( 'REST_REQUEST' ) && REST_REQUEST ) ) {
        return false;
    }
    $post = get_queried_object();
    if ( ! ( $post instanceof \WP_Post ) || 'publish' !== $post->post_status || '' !== $post->post_password ) {
        return false;
    }
    return rules()[ $post->post_name ] ?? false;
}

// Provide only missing values. Saved editorial metadata always has priority.
function defaults( $value, $post_id, $key, $single ) {
    $keys = array( '_infinity_seo_title' => 'title', '_infinity_seo_description' => 'description' );
    if ( ! isset( $keys[ $key ] ) || ! $single || (int) $post_id !== get_queried_object_id() ||
         ( null !== $value && '' !== $value && false !== $value ) ) {
        return $value;
    }
    $rule = current_rule();
    return $rule ? $rule[ $keys[ $key ] ] : $value;
}

// The original temple photograph is missing. Only change this particular URL.
function replace_temple( $src ) {
    if ( ! is_string( $src ) ) { return $src; }
    $broken = '/wp-content/uploads/2015/06/Akshardham_angled.jpg';
    return wp_parse_url( $src, PHP_URL_PATH ) === $broken ?
        str_replace( 'Akshardham_angled.jpg', 'Akshardham_angled-1024x576.jpg', $src ) : $src;
}
function image_source( $image ) {
    if ( ! $image || ! isset( $image[0] ) || replace_temple( $image[0] ) === $image[0] ) {
        return $image;
    }
    return array( replace_temple( $image[0] ), 1024, 576, true );
}
function image_sizes( $sizes ) {
    if ( ! is_array( $sizes ) ) { return $sizes; }
    foreach ( $sizes as $size => $row ) {
        if ( isset( $row['url'] ) && replace_temple( $row['url'] ) !== $row['url'] ) {
            unset( $sizes[ $size ] );
            $sizes[1024] = array( 'url' => replace_temple( $row['url'] ), 'descriptor' => 'w', 'value' => 1024 );
        }
    }
    return $sizes;
}
function fix_simulation( $html ) {
    if ( ! class_exists( '\WP_HTML_Tag_Processor' ) ) { return $html; }
    $swaps = array(
        "Screenshot-2024-08-27-at-5.33.24\u{202F}AM-edited.png" => array(
            "Screenshot-2024-08-27-at-5.33.24\u{202F}AM-e1724763624159.png",
            'Star particles in the JavaScript black hole simulation', 2585, 1260 ),
        'image_10370_1e-Sagittarius-A-Stars-edited.avif' => array(
            'image_10370_1e-Sagittarius-A-Stars.jpg',
            'Stars near Sagittarius A* at the center of the Milky Way', 1920, 1077 ),
    );
    $parser = new \WP_HTML_Tag_Processor( $html );
    while ( $parser->next_tag( 'IMG' ) ) {
        $src = (string) $parser->get_attribute( 'src' );
        $file = rawurldecode( (string) wp_parse_url( $src, PHP_URL_PATH ) );
        $name = substr( $file, strrpos( $file, '/' ) + 1 );
        if ( ! isset( $swaps[ $name ] ) || '/wp-content/uploads/2024/08/' . $name !== $file ) { continue; }
        list( $new, $alt, $w, $h ) = $swaps[ $name ];
        $parser->set_attribute( 'src', substr( $src, 0, strrpos( $src, '/' ) + 1 ) . rawurlencode( $new ) );
        $parser->remove_attribute( 'srcset' );
        $parser->remove_attribute( 'sizes' );
        $parser->set_attribute( 'width', $w );
        $parser->set_attribute( 'height', $h );
        if ( ! $parser->get_attribute( 'alt' ) ) { $parser->set_attribute( 'alt', $alt ); }
    }
    return $parser->get_updated_html();
}
function improve( $content ) {
    $rule = current_rule();
    if ( ! $rule || ! in_the_loop() || (int) get_the_ID() !== get_queried_object_id() ) {
        return $content;
    }
    if ( 'simulating-a-black-hole' === get_post_field( 'post_name', get_the_ID() ) ) {
        $content = fix_simulation( $content );
    }
    $next = get_page_by_path( $rule['next'], OBJECT, 'post' );
    if ( ! $next || 'post' !== $next->post_type || 'publish' !== $next->post_status ||
        '' !== $next->post_password || ! is_post_publicly_viewable( $next ) ) { return $content; }
    $href = get_permalink( $next );
    if ( ! $href || false !== strpos( $content, $href ) ) { return $content; }
    return $content . sprintf( '<p class="et-next-article"><strong>Read next</strong> &nbsp; <a href="%s">%s</a></p>',
        esc_url( $href ), esc_html( $rule['label'] ) );
}

function register() {
    if ( ! current_rule() ) { return; }
    add_filter( 'default_post_metadata', __NAMESPACE__ . '\\defaults', 20, 4 );
    add_filter( 'the_content', __NAMESPACE__ . '\\improve', 55 );
    if ( 'the-6-major-problems-with-hinduism' === get_queried_object()->post_name ) {
        add_filter( 'wp_get_attachment_image_src', __NAMESPACE__ . '\\image_source', 20 );
        add_filter( 'wp_calculate_image_srcset', __NAMESPACE__ . '\\image_sizes', 20 );
    }
}
add_action( 'wp', __NAMESPACE__ . '\\register', 12 );
