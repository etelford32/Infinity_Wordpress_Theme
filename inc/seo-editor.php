<?php
/**
 * Editable search and social metadata for Classic and Block editors.
 *
 * @package Infinity
 */

if (!defined('ABSPATH')) {
    exit;
}

/** Field definitions shared by registration, rendering and saving. */
function infinity_seo_editor_fields() {
    return array(
        '_infinity_seo_title' => array(
            'label' => __('SEO title', 'infinity'),
            'help'  => __('Optional search and browser title. WordPress adds the site name using its normal title format. The visible post or page title stays the same.', 'infinity'),
        ),
        '_infinity_seo_description' => array(
            'label' => __('Meta description', 'infinity'),
            'help'  => __('Write a short, specific summary. Around 150–160 characters is a useful guide, not a required limit.', 'infinity'),
        ),
        '_infinity_social_title' => array(
            'label' => __('Social title', 'infinity'),
            'help'  => __('Optional title for Open Graph and X / Twitter previews. Defaults to the SEO title.', 'infinity'),
        ),
        '_infinity_social_description' => array(
            'label' => __('Social description', 'infinity'),
            'help'  => __('Optional summary for shared links. Defaults to the meta description.', 'infinity'),
        ),
    );
}

/** Reject compound values before passing text to the shared normalizer. */
function infinity_seo_editor_sanitize_text($value) {
    return is_scalar($value) ? infinity_seo_plain_text((string) $value) : '';
}

function infinity_seo_editor_sanitize_image($value) {
    if (!is_scalar($value)) {
        return 0;
    }
    $id = filter_var($value, FILTER_VALIDATE_INT, array('options' => array('min_range' => 0)));
    return $id && wp_attachment_is_image($id) ? (int) $id : 0;
}

function infinity_seo_editor_schema_choices() {
    return array(
        'auto'        => __('Automatic', 'infinity'),
        'BlogPosting' => __('Blog post', 'infinity'),
        'Article'     => __('Article', 'infinity'),
        'WebPage'     => __('Web page', 'infinity'),
        'none'        => __('No theme JSON-LD on this page', 'infinity'),
    );
}

function infinity_seo_editor_sanitize_schema($value) {
    return is_string($value) && isset(infinity_seo_editor_schema_choices()[$value]) ? $value : 'auto';
}

function infinity_seo_editor_can_edit_meta($allowed, $meta_key, $post_id) {
    return current_user_can('edit_post', $post_id);
}

/** Keep protected editor fields out of public REST responses. */
function infinity_seo_editor_register_meta() {
    foreach (infinity_seo_supported_post_types() as $post_type) {
        foreach (array_keys(infinity_seo_editor_fields()) as $key) {
            register_post_meta($post_type, $key, array(
                'type' => 'string', 'single' => true, 'show_in_rest' => false,
                'sanitize_callback' => 'infinity_seo_editor_sanitize_text',
                'auth_callback' => 'infinity_seo_editor_can_edit_meta',
            ));
        }
        register_post_meta($post_type, '_infinity_social_image_id', array(
            'type' => 'integer', 'single' => true, 'show_in_rest' => false,
            'sanitize_callback' => 'infinity_seo_editor_sanitize_image',
            'auth_callback' => 'infinity_seo_editor_can_edit_meta',
        ));
        register_post_meta($post_type, '_infinity_schema_type', array(
            'type' => 'string', 'single' => true, 'show_in_rest' => false,
            'sanitize_callback' => 'infinity_seo_editor_sanitize_schema',
            'auth_callback' => 'infinity_seo_editor_can_edit_meta',
        ));
    }
}
add_action('init', 'infinity_seo_editor_register_meta', 20);

/** Explain ownership without claiming a detected plugin's modules are enabled. */
function infinity_seo_editor_status() {
    $plugin = infinity_seo_plugin_name();
    $mode   = get_option('infinity_seo_mode', 'auto');
    if ('auto' === $mode && $plugin) {
        /* translators: %s: SEO plugin name. */
        return sprintf(__('Detected: %s. Automatic mode leaves metadata to that plugin. Infinity fields remain saved but inactive.', 'infinity'), $plugin);
    }
    if (!infinity_seo_enabled()) {
        return $plugin
            /* translators: %s: SEO plugin name. */
            ? sprintf(__('Infinity metadata is off. Detected plugin: %s; its own settings still apply.', 'infinity'), $plugin)
            : __('Infinity metadata is off. These fields remain saved for later use.', 'infinity');
    }
    if ($plugin) {
        /* translators: %s: SEO plugin name. */
        return sprintf(__('Infinity is selected. Also detected: %s. Disable that plugin’s overlapping metadata before using Theme mode to avoid duplicate tags.', 'infinity'), $plugin);
    }
    return __('Infinity supplies meta descriptions, Open Graph, X / Twitter Cards and JSON-LD structured data.', 'infinity');
}

function infinity_seo_editor_add_meta_boxes() {
    foreach (infinity_seo_supported_post_types() as $post_type) {
        add_meta_box('infinity-seo', __('SEO & Social Sharing', 'infinity'), 'infinity_seo_editor_render', $post_type, 'normal', 'default', array(
            '__block_editor_compatible_meta_box' => true,
        ));
    }
}
add_action('add_meta_boxes', 'infinity_seo_editor_add_meta_boxes');

function infinity_seo_editor_render($post) {
    wp_nonce_field('infinity_seo_save_' . $post->ID, 'infinity_seo_nonce');
    echo '<div class="infinity-seo-fields">';
    echo '<p><strong>' . esc_html__('Metadata provider', 'infinity') . '</strong><br>' . esc_html(infinity_seo_editor_status()) . '</p>';
    echo '<p>' . esc_html__('Leave fields empty for automatic values. Save or Update this post to apply changes. Public metadata is omitted from drafts, previews, private and password-protected content.', 'infinity') . '</p>';
    foreach (infinity_seo_editor_fields() as $key => $field) {
        $value = infinity_seo_editor_sanitize_text(get_post_meta($post->ID, $key, true));
        $description = false !== strpos($key, 'description');
        echo '<p><label for="' . esc_attr($key) . '"><strong>' . esc_html($field['label']) . '</strong></label><br>';
        if ($description) {
            printf('<textarea class="widefat" rows="3" id="%1$s" name="%1$s" aria-describedby="%1$s-help %1$s-count" data-infinity-seo-count>%2$s</textarea>', esc_attr($key), esc_textarea($value));
            echo '<span class="description" id="' . esc_attr($key) . '-count"></span><br>';
        } else {
            printf('<input class="widefat" type="text" id="%1$s" name="%1$s" value="%2$s" aria-describedby="%1$s-help">', esc_attr($key), esc_attr($value));
        }
        echo '<span class="description" id="' . esc_attr($key) . '-help">' . esc_html($field['help']) . '</span></p>';
    }
    $image_id = infinity_seo_editor_sanitize_image(get_post_meta($post->ID, '_infinity_social_image_id', true));
    echo '<p><strong>' . esc_html__('Social image', 'infinity') . '</strong><br>';
    echo '<span class="description">' . esc_html__('Choose a page-specific image. A landscape image around 1200 × 630 pixels works well. Clearing it restores the featured image, then template artwork (such as the ETU hub), then the site default. Edit image alt text in the Media Library.', 'infinity') . '</span></p>';
    printf('<input type="hidden" id="infinity-social-image-id" name="_infinity_social_image_id" value="%d">', $image_id);
    echo '<div id="infinity-seo-image-preview">';
    if ($image_id) {
        echo wp_get_attachment_image($image_id, 'medium', false, array('style' => 'width:280px;max-width:100%;height:auto;'));
    }
    echo '</div><p><button type="button" class="button" data-infinity-seo-choose aria-controls="infinity-seo-image-preview">' . esc_html__('Choose social image', 'infinity') . '</button> ';
    echo '<button type="button" class="button' . ($image_id ? '' : ' hidden') . '" data-infinity-seo-remove aria-controls="infinity-seo-image-preview"' . ($image_id ? '' : ' hidden') . '>' . esc_html__('Remove override', 'infinity') . '</button></p>';
    $schema = infinity_seo_editor_sanitize_schema(get_post_meta($post->ID, '_infinity_schema_type', true));
    echo '<p><label for="_infinity_schema_type"><strong>' . esc_html__('Structured data type', 'infinity') . '</strong></label><br>';
    echo '<select id="_infinity_schema_type" name="_infinity_schema_type" aria-describedby="infinity-seo-schema-help">';
    foreach (infinity_seo_editor_schema_choices() as $value => $label) {
        printf('<option value="%s"%s>%s</option>', esc_attr($value), selected($schema, $value, false), esc_html($label));
    }
    echo '</select><br><span class="description" id="infinity-seo-schema-help">' . esc_html__('Automatic chooses the appropriate type for the content. JSON-LD is generated from your saved content; no JSON editing is needed. “No theme JSON-LD” also disables theme hub and breadcrumb JSON-LD for this page.', 'infinity') . '</span></p></div>';
}

function infinity_seo_editor_save($post_id, $post) {
    if ((defined('DOING_AUTOSAVE') && DOING_AUTOSAVE) || wp_is_post_autosave($post_id) || wp_is_post_revision($post_id)) {
        return;
    }
    if (!$post instanceof WP_Post || !in_array($post->post_type, infinity_seo_supported_post_types(), true) || !current_user_can('edit_post', $post_id)) {
        return;
    }
    if (!isset($_POST['infinity_seo_nonce']) || !is_string($_POST['infinity_seo_nonce']) || !wp_verify_nonce(wp_unslash($_POST['infinity_seo_nonce']), 'infinity_seo_save_' . $post_id)) {
        return;
    }
    $sanitizers = array_fill_keys(array_keys(infinity_seo_editor_fields()), 'infinity_seo_editor_sanitize_text');
    $sanitizers['_infinity_social_image_id'] = 'infinity_seo_editor_sanitize_image';
    $sanitizers['_infinity_schema_type'] = 'infinity_seo_editor_sanitize_schema';
    foreach ($sanitizers as $key => $sanitize) {
        // Missing or malformed fields must not wipe metadata on partial saves.
        if (!isset($_POST[$key]) || !is_scalar($_POST[$key])) {
            continue;
        }
        $value = call_user_func($sanitize, wp_unslash($_POST[$key]));
        if ('' === $value || 0 === $value || ('_infinity_schema_type' === $key && 'auto' === $value)) {
            delete_post_meta($post_id, $key);
        } else {
            update_post_meta($post_id, $key, is_string($value) ? wp_slash($value) : $value);
        }
    }
}
add_action('save_post', 'infinity_seo_editor_save', 10, 2);

function infinity_seo_editor_assets($hook) {
    $screen = get_current_screen();
    if (!in_array($hook, array('post.php', 'post-new.php'), true) || !$screen || !in_array($screen->post_type, infinity_seo_supported_post_types(), true)) {
        return;
    }
    wp_enqueue_media();
    wp_enqueue_script('infinity-admin-seo', INFINITY_URI . '/assets/js/admin-seo.js', array('media-editor', 'wp-a11y'), INFINITY_VERSION, true);
    wp_localize_script('infinity-admin-seo', 'infinitySeoEditor', array(
        'choose'   => __('Choose social image', 'infinity'),
        'use'      => __('Use this image', 'infinity'),
        'selected' => __('Social image selected. Save or Update the post to apply.', 'infinity'),
        'removed'  => __('Social image override removed. Save or Update to use the automatic image.', 'infinity'),
        /* translators: %d: character count. */
        'count'    => __('%d characters', 'infinity'),
    ));
}
add_action('admin_enqueue_scripts', 'infinity_seo_editor_assets');

function infinity_seo_editor_sanitize_mode($value) {
    return in_array($value, array('auto', 'theme', 'off'), true) ? $value : 'auto';
}

function infinity_seo_editor_sanitize_twitter($value) {
    if (!is_string($value)) {
        return '';
    }
    return preg_match('/^@?([A-Za-z0-9_]{1,15})$/D', trim($value), $matches) ? '@' . $matches[1] : '';
}

/** Theme-wide defaults, stored as options consistently with other controls. */
function infinity_seo_editor_customize($wp_customize) {
    $wp_customize->add_section('infinity_seo', array(
        'title'       => __('SEO & Social Sharing', 'infinity'),
        'priority'    => 145,
        'description' => esc_html(infinity_seo_editor_status()),
    ));
    $settings = array(
        'infinity_seo_mode' => array('default' => 'auto', 'sanitize_callback' => 'infinity_seo_editor_sanitize_mode'),
        'infinity_seo_home_description' => array('default' => '', 'sanitize_callback' => 'infinity_seo_editor_sanitize_text'),
        'infinity_seo_default_image_id' => array('default' => 0, 'sanitize_callback' => 'infinity_seo_editor_sanitize_image'),
        'infinity_seo_twitter_site' => array('default' => '', 'sanitize_callback' => 'infinity_seo_editor_sanitize_twitter'),
        'infinity_seo_person_name' => array('default' => 'Elliot Telford', 'sanitize_callback' => 'infinity_seo_editor_sanitize_text'),
        'infinity_seo_person_job' => array('default' => 'Computational astrophysicist', 'sanitize_callback' => 'infinity_seo_editor_sanitize_text'),
    );
    foreach ($settings as $name => $args) {
        $wp_customize->add_setting($name, array_merge(array('type' => 'option', 'capability' => 'edit_theme_options', 'transport' => 'refresh'), $args));
    }
    $wp_customize->add_control('infinity_seo_mode', array(
        'section' => 'infinity_seo', 'type' => 'select', 'label' => __('Metadata provider', 'infinity'),
        'description' => __('Automatic yields to recognized SEO plugins. Choose Theme only after disabling overlapping metadata in other plugins. Off disables Infinity metadata; it does not disable plugins.', 'infinity'),
        'choices' => array('auto' => __('Automatic (recommended)', 'infinity'), 'theme' => __('Theme — Infinity', 'infinity'), 'off' => __('Off', 'infinity')),
    ));
    $wp_customize->add_control('infinity_seo_home_description', array(
        'section' => 'infinity_seo', 'type' => 'textarea', 'label' => __('Homepage description', 'infinity'),
        'description' => __('The homepage’s own Meta description takes priority; otherwise use this summary, then the site tagline.', 'infinity'),
    ));
    $wp_customize->add_control(new WP_Customize_Media_Control($wp_customize, 'infinity_seo_default_image_id', array(
        'section' => 'infinity_seo', 'mime_type' => 'image', 'label' => __('Default social image', 'infinity'),
        'description' => __('Used when a page has no social image override or featured image. A landscape image around 1200 × 630 pixels works well.', 'infinity'),
    )));
    $wp_customize->add_control('infinity_seo_twitter_site', array(
        'section' => 'infinity_seo', 'type' => 'text', 'label' => __('X / Twitter username', 'infinity'),
        'description' => __('Optional site account, such as @yourname. Enter a username, not a profile URL.', 'infinity'),
    ));
    $wp_customize->add_control('infinity_seo_person_name', array(
        'section' => 'infinity_seo', 'type' => 'text', 'label' => __('Site owner’s name', 'infinity'),
        'description' => __('Tells search engines who runs this site and links your YouTube channel and project sites to that name. Leave empty to leave it out.', 'infinity'),
    ));
    $wp_customize->add_control('infinity_seo_person_job', array(
        'section' => 'infinity_seo', 'type' => 'text', 'label' => __('Site owner’s job title', 'infinity'),
    ));
}
add_action('customize_register', 'infinity_seo_editor_customize');
