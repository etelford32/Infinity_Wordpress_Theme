<?php
/**
 * Front Page — writing first, projects second
 *
 * One path for a new reader: who Elliot is (one line), one lead article
 * he chose, a short mixed list of recent writing, the five topics, then
 * the projects once as a compact list. The subscribe band follows from
 * footer.php. Server-rendered for SEO.
 *
 * Lead article, intro line, wordmark and topic categories are set under
 * Appearance → Customize → Homepage Content.
 *
 * @package Infinity
 * @since 1.1.0
 */

get_header();

$property_urls   = infinity_property_urls();
$etu_site_url    = $property_urls['etu'];
$parkers_url     = $property_urls['parkers'];
$landscaping_url = $property_urls['landscaping'];

$infinity_demo_live = infinity_etu_demo_live();
$infinity_demo_path = $infinity_demo_live ? 'demo' : 'login?mode=signup&redirect=%2Fdemo';

/*
 * The lead article is chosen on purpose: the Customizer's lead post ID,
 * else the newest sticky post, else the newest article.
 */
$infinity_lead_id = (int) get_option('infinity_featured_post_id', 0);
if (!$infinity_lead_id || 'publish' !== get_post_status($infinity_lead_id)) {
    $infinity_sticky  = array_map('intval', (array) get_option('sticky_posts', array()));
    $infinity_lead_id = 0;
    if ($infinity_sticky) {
        $infinity_s = get_posts(array('post__in' => $infinity_sticky, 'posts_per_page' => 1, 'ignore_sticky_posts' => true, 'fields' => 'ids'));
        $infinity_lead_id = $infinity_s ? (int) $infinity_s[0] : 0;
    }
}
$infinity_lead_query = new WP_Query(array(
    'post_type'           => 'post',
    'posts_per_page'      => 1,
    'ignore_sticky_posts' => true,
    'no_found_rows'       => true,
    'post__in'            => $infinity_lead_id ? array($infinity_lead_id) : array(),
));
$infinity_lead_ids = array_map('intval', wp_list_pluck($infinity_lead_query->posts, 'ID'));
// The lead article's pillar grades the black hole's palette
$infinity_lead_pillar = $infinity_lead_ids ? infinity_post_pillar($infinity_lead_ids[0]) : '';

/*
 * Recent writing: the newest posts after the lead, at most two per
 * topic, so one busy topic (a game devlog run) can't fill the list.
 */
$infinity_recent      = array();
$infinity_topic_count = array();
$infinity_pool        = get_posts(array(
    'post_type'           => 'post',
    'posts_per_page'      => 24,
    'ignore_sticky_posts' => true,
    'post__not_in'        => $infinity_lead_ids,
    'no_found_rows'       => true,
));
foreach ($infinity_pool as $infinity_p) {
    $infinity_t = infinity_post_topic($infinity_p);
    $infinity_k = $infinity_t ? $infinity_t : 'other';
    if (($infinity_topic_count[$infinity_k] ?? 0) >= 2) {
        continue;
    }
    $infinity_topic_count[$infinity_k] = ($infinity_topic_count[$infinity_k] ?? 0) + 1;
    $infinity_recent[] = array($infinity_p, $infinity_t);
    if (count($infinity_recent) >= 5) {
        break;
    }
}

$infinity_intro = trim((string) get_option('infinity_home_intro', ''));
if ('' === $infinity_intro) {
    $infinity_intro = get_bloginfo('description');
}
$infinity_show_wordmark = (bool) get_option('infinity_home_wordmark', 0);
$infinity_h1_name = apply_filters('infinity_home_h1', 0 === stripos(str_replace(' ', '', get_bloginfo('name')), 'elliottelford') ? 'Elliot Telford' : get_bloginfo('name'));
$infinity_posts_page = (int) get_option('page_for_posts');
$infinity_all_url    = $infinity_posts_page ? get_permalink($infinity_posts_page) : add_query_arg('s', '', home_url('/'));
?>

<div class="front-page front-page-reading">

    <!-- ================= Hero: who, then the lead article ================= -->
    <section class="fp-hero fp-hero-blackhole">
        <canvas id="fp-blackhole" aria-hidden="true" data-bh-holdout="<?php echo (int) get_option('infinity_hero_holdout', 0); ?>"<?php if ($infinity_lead_pillar) : ?> data-bh-tint="<?php echo esc_attr($infinity_lead_pillar); ?>"<?php endif; ?>></canvas>
        <p class="screen-reader-text" aria-live="polite" data-bh-live data-msg="<?php esc_attr_e("Accretion flare: the black hole is feeding.", 'infinity'); ?>"></p>
        <div class="container">
            <div class="fp-hero-inner fp-hero-single">
                <div class="fp-hero-copy">
                    <?php if ($infinity_show_wordmark) : ?>
                    <?php
                    // Display wordmark: capitalize the inner T. Rendered as
                    // layered SVG text: giant soft shadow, dark extrusion,
                    // beveled metal face, then three neon tracer layers whose
                    // dashed strokes roll along the glyph outlines - light
                    // balls with trails that mix where the colors cross.
                    $infinity_wordmark = str_ireplace(array('elliot telford', 'elliottelford'), 'ElliotTelford', get_bloginfo('name'));
                    $infinity_wm_len   = 964;
                    // The wordmark stacks seven copies of the name for its
                    // effects, so it is hidden from crawlers and screen
                    // readers; the heading's text is the plain name once.
                    $infinity_h1_name = apply_filters('infinity_home_h1', 0 === stripos(str_replace(' ', '', get_bloginfo('name')), 'elliottelford') ? 'Elliot Telford' : get_bloginfo('name'));
                    ?>
                    <h1 class="fp-hero-title fp-hero-title-svg">
                        <span class="screen-reader-text"><?php echo esc_html($infinity_h1_name); ?></span>
                        <svg class="fp-wordmark" viewBox="0 0 1000 150" preserveAspectRatio="xMinYMid meet" aria-hidden="true" focusable="false">
                            <defs>
                                <linearGradient id="wm-face-grad" x1="0" y1="0" x2="0" y2="1">
                                    <stop offset="0" stop-color="#ffffff"/>
                                    <stop offset="0.26" stop-color="#f0f2ff"/>
                                    <stop offset="0.5" stop-color="#ccd2f4"/>
                                    <stop offset="0.72" stop-color="#9aa2d6"/>
                                    <stop offset="1" stop-color="#4a5288"/>
                                </linearGradient>
                                <!-- Same brushed metal re-lit for paper: a dark face
                                     with a bright top bevel instead of a white one, so
                                     the wordmark still reads as engraved in light mode
                                     (swapped in by CSS under [data-mode="light"]) -->
                                <linearGradient id="wm-face-grad-light" x1="0" y1="0" x2="0" y2="1">
                                    <stop offset="0" stop-color="#8f9ac4"/>
                                    <stop offset="0.26" stop-color="#5b6699"/>
                                    <stop offset="0.5" stop-color="#39426f"/>
                                    <stop offset="0.72" stop-color="#232a4d"/>
                                    <stop offset="1" stop-color="#121732"/>
                                </linearGradient>
                                <filter id="wm-blur-huge" x="-20%" y="-40%" width="140%" height="200%">
                                    <feGaussianBlur stdDeviation="11"/>
                                </filter>
                                <filter id="wm-blur-soft" x="-20%" y="-40%" width="140%" height="200%">
                                    <feGaussianBlur stdDeviation="2.4"/>
                                </filter>
                                <filter id="wm-bevel" x="-20%" y="-40%" width="140%" height="200%">
                                    <feGaussianBlur in="SourceAlpha" stdDeviation="2.2" result="blur"/>
                                    <feSpecularLighting in="blur" surfaceScale="4" specularConstant="0.68" specularExponent="16" lighting-color="#ffffff" result="spec">
                                        <feDistantLight azimuth="235" elevation="45"/>
                                    </feSpecularLighting>
                                    <feComposite in="spec" in2="SourceAlpha" operator="in" result="specIn"/>
                                    <feComposite in="SourceGraphic" in2="specIn" operator="arithmetic" k1="0" k2="1" k3="1.15" k4="0"/>
                                </filter>
                            </defs>
                            <text class="wm-shadow" x="14" y="122" textLength="<?php echo (int) $infinity_wm_len; ?>" lengthAdjust="spacingAndGlyphs" filter="url(#wm-blur-huge)"><?php echo esc_html($infinity_wordmark); ?></text>
                            <text class="wm-depth" x="13" y="115" textLength="<?php echo (int) $infinity_wm_len; ?>" lengthAdjust="spacingAndGlyphs"><?php echo esc_html($infinity_wordmark); ?></text>
                            <text class="wm-face" filter="url(#wm-bevel)" x="8" y="110" textLength="<?php echo (int) $infinity_wm_len; ?>" lengthAdjust="spacingAndGlyphs"><?php echo esc_html($infinity_wordmark); ?></text>
                            <g class="wm-traces" aria-hidden="true">
                                <text class="wm-trail wm-trail-c" x="8" y="110" textLength="<?php echo (int) $infinity_wm_len; ?>" lengthAdjust="spacingAndGlyphs" filter="url(#wm-blur-soft)"><?php echo esc_html($infinity_wordmark); ?></text>
                                <text class="wm-ball wm-ball-c" x="8" y="110" textLength="<?php echo (int) $infinity_wm_len; ?>" lengthAdjust="spacingAndGlyphs"><?php echo esc_html($infinity_wordmark); ?></text>
                                <text class="wm-trail wm-trail-m" x="8" y="110" textLength="<?php echo (int) $infinity_wm_len; ?>" lengthAdjust="spacingAndGlyphs" filter="url(#wm-blur-soft)"><?php echo esc_html($infinity_wordmark); ?></text>
                                <text class="wm-ball wm-ball-m" x="8" y="110" textLength="<?php echo (int) $infinity_wm_len; ?>" lengthAdjust="spacingAndGlyphs"><?php echo esc_html($infinity_wordmark); ?></text>
                                <text class="wm-trail wm-trail-a" x="8" y="110" textLength="<?php echo (int) $infinity_wm_len; ?>" lengthAdjust="spacingAndGlyphs" filter="url(#wm-blur-soft)"><?php echo esc_html($infinity_wordmark); ?></text>
                                <text class="wm-ball wm-ball-a" x="8" y="110" textLength="<?php echo (int) $infinity_wm_len; ?>" lengthAdjust="spacingAndGlyphs"><?php echo esc_html($infinity_wordmark); ?></text>
                            </g>
                        </svg>
                    </h1>

                    <?php else : ?>
                        <h1 class="fp-hero-name"><?php echo esc_html($infinity_h1_name); ?></h1>
                    <?php endif; ?>
                    <?php if ($infinity_intro) : ?>
                        <p class="fp-hero-intro"><?php echo esc_html($infinity_intro); ?></p>
                    <?php endif; ?>
                    <?php if ($infinity_lead_query->have_posts()) : ?>
                        <?php
                        $infinity_lead_query->the_post();
                        $infinity_lead_min   = infinity_reading_minutes(get_post());
                        $infinity_lead_topic = infinity_post_topic();
                        ?>
                        <article class="fp-lead<?php echo has_post_thumbnail() ? ' fp-lead-has-media' : ''; ?>" aria-labelledby="fp-lead-title" data-bh-stir>
                            <?php if (has_post_thumbnail()) : ?>
                                <a class="fp-lead-media" href="<?php the_permalink(); ?>" aria-hidden="true" tabindex="-1">
                                    <?php
                                    the_post_thumbnail('medium_large', array(
                                        'loading'       => 'eager',
                                        'decoding'      => 'async',
                                        'fetchpriority' => 'high',
                                        'sizes'         => '(min-width: 1100px) 300px, (min-width: 640px) 40vw, 100vw',
                                    ));
                                    ?>
                                </a>
                            <?php endif; ?>
                            <div class="fp-lead-body">
                                <p class="fp-lead-meta">
                                    <span class="fp-lead-badge"><span class="fp-lead-dot" aria-hidden="true"></span><?php esc_html_e('Start here', 'infinity'); ?></span>
                                    <?php if ($infinity_lead_topic && infinity_topic_url($infinity_lead_topic)) : ?>
                                        <a class="fp-lead-cat" href="<?php echo esc_url(infinity_topic_url($infinity_lead_topic)); ?>"><?php echo esc_html(infinity_topic_title($infinity_lead_topic)); ?></a>
                                    <?php endif; ?>
                                </p>
                                <h2 class="fp-lead-title" id="fp-lead-title">
                                    <a href="<?php the_permalink(); ?>"><?php the_title(); ?></a>
                                </h2>
                                <p class="fp-lead-excerpt"><?php echo esc_html(wp_trim_words(get_the_excerpt(), 28, '…')); ?></p>
                                <p class="fp-lead-foot">
                                    <span>
                                        <?php
                                        /* translators: %s: estimated reading time in minutes */
                                        echo esc_html(sprintf(_n('%s min read', '%s min read', $infinity_lead_min, 'infinity'), number_format_i18n($infinity_lead_min)));
                                        ?>
                                    </span>
                                    <span class="fp-lead-cta" aria-hidden="true"><?php esc_html_e('Read', 'infinity'); ?> &rarr;</span>
                                </p>
                            </div>
                        </article>
                        <?php wp_reset_postdata(); ?>
                    <?php endif; ?>
                    <?php
                    // Keyboard / screen-reader route to the backdrop's
                    // click-to-feed. Revealed by blackhole.js only when
                    // the scene is interactive (WebGL, motion allowed).
                    ?>
                    <button type="button" class="bh-feed-btn" data-bh-feed hidden aria-keyshortcuts="ArrowLeft ArrowRight ArrowUp ArrowDown G" title="<?php esc_attr_e('Arrow keys: spin and tilt. G: move the galaxy behind the hole.', 'infinity'); ?>">
                        <span class="bh-feed-icon" aria-hidden="true"></span>
                        <?php esc_html_e('Feed the black hole', 'infinity'); ?>
                    </button>
                </div>
            </div>
        </div>
    </section>

    <!-- ================= Recent writing ================= -->
    <?php if ($infinity_recent) : ?>
    <section class="fp-section fp-recent" id="latest" aria-labelledby="fp-recent-heading">
        <div class="container fp-narrow">
            <h2 class="fp-small-heading" id="fp-recent-heading"><?php esc_html_e('Recent writing', 'infinity'); ?></h2>
            <ul class="fp-recent-list">
                <?php foreach ($infinity_recent as $infinity_r) :
                    list($infinity_rp, $infinity_rt) = $infinity_r;
                ?>
                    <li class="fp-recent-item">
                        <a class="fp-recent-link" href="<?php echo esc_url(get_permalink($infinity_rp)); ?>">
                            <span class="fp-recent-title"><?php echo esc_html(get_the_title($infinity_rp)); ?></span>
                            <span class="fp-recent-meta">
                                <?php if ($infinity_rt) : ?><span class="fp-recent-topic"><?php echo esc_html(infinity_topic_title($infinity_rt)); ?></span><?php endif; ?>
                                <time datetime="<?php echo esc_attr(get_the_date('c', $infinity_rp)); ?>"><?php echo esc_html(get_the_date('M j, Y', $infinity_rp)); ?></time>
                            </span>
                        </a>
                    </li>
                <?php endforeach; ?>
            </ul>
            <a class="fp-section-all" href="<?php echo esc_url($infinity_all_url); ?>"><?php esc_html_e('All writing', 'infinity'); ?> &rarr;</a>
        </div>
    </section>
    <?php endif; ?>

    <!-- ================= Topics ================= -->
    <?php
    $infinity_topic_links = array();
    foreach (array_keys(infinity_topics()) as $infinity_tk) {
        $infinity_tu = infinity_topic_url($infinity_tk);
        if ($infinity_tu) {
            $infinity_topic_links[$infinity_tk] = $infinity_tu;
        }
    }
    if ($infinity_topic_links) :
    ?>
    <section class="fp-section fp-topics" aria-labelledby="fp-topics-heading">
        <div class="container fp-narrow">
            <h2 class="fp-small-heading" id="fp-topics-heading"><?php esc_html_e('Topics', 'infinity'); ?></h2>
            <nav class="fp-topic-chips" aria-labelledby="fp-topics-heading">
                <?php foreach ($infinity_topic_links as $infinity_tk => $infinity_tu) : ?>
                    <a class="fp-topic-chip" href="<?php echo esc_url($infinity_tu); ?>"><?php echo esc_html(infinity_topic_title($infinity_tk)); ?></a>
                <?php endforeach; ?>
            </nav>
        </div>
    </section>
    <?php endif; ?>

    <!-- ================= Projects, once ================= -->
    <?php
    $infinity_projects = array(
        array('parkers', $parkers_url, __("Parker's Physics", 'infinity'), __('Live space-weather and Earth simulations in your browser', 'infinity'), 'primary'),
        array('etu', infinity_etu_site_link($infinity_demo_path, 'home_apps', 'demo'), __('Explore the Universe 2175', 'infinity'), $infinity_demo_live ? __('My space game: free demo out now', 'infinity') : __('My space game: demo coming soon', 'infinity'), 'demo'),
        array('landscaping', $landscaping_url, __('Telford Landscaping', 'infinity'), __('Design-build landscaping in the Sacramento foothills', 'infinity'), 'primary'),
    );
    ?>
    <section class="fp-section fp-projects" id="projects" aria-labelledby="fp-projects-heading">
        <div class="container fp-narrow">
            <h2 class="fp-small-heading" id="fp-projects-heading"><?php esc_html_e('Things I’ve built', 'infinity'); ?></h2>
            <ul class="fp-project-list">
                <?php foreach ($infinity_projects as $infinity_pj) :
                    list($infinity_pk, $infinity_pu, $infinity_pn, $infinity_pd, $infinity_pc) = $infinity_pj;
                    $infinity_href = 'etu' === $infinity_pk ? $infinity_pu : infinity_project_href($infinity_pu, 'home_apps', $infinity_pc);
                ?>
                    <li class="fp-project-item" data-project-block="<?php echo esc_attr($infinity_pk); ?>">
                        <a class="fp-project-link" href="<?php echo esc_url($infinity_href); ?>" target="_blank" rel="noopener"<?php infinity_project_attrs($infinity_pk, 'home_apps', $infinity_pc); ?>>
                            <span class="fp-project-text"><strong><?php echo esc_html($infinity_pn); ?></strong><span><?php echo esc_html($infinity_pd); ?></span></span>
                            <span class="fp-project-arrow" aria-hidden="true">&rarr;</span>
                        </a>
                    </li>
                <?php endforeach; ?>
            </ul>
        </div>
    </section>
</div>

<?php get_footer(); ?>
