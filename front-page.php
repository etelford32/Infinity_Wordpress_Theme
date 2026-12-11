<?php
/**
 * Front Page — content-first homepage
 *
 * Server-rendered for SEO. Surfaces the site's real content pillars
 * (health & anatomy, science, travel) plus the three showcased
 * destinations: Explore the Universe 2175 (Steam), Parker's Physics
 * (the interactive sandbox), and Telford Landscaping.
 *
 * Section categories are configurable under
 * Appearance → Customize → Homepage Content.
 *
 * @package Infinity
 * @since 1.1.0
 */

get_header();

$property_urls   = infinity_property_urls();
$steam_url       = $property_urls['steam'];
$etu_site_url    = $property_urls['etu'];
$parkers_url     = $property_urls['parkers'];
$landscaping_url = $property_urls['landscaping'];
$steam_label     = get_option('infinity_steam_label', 'Explore the Universe');

/*
 * ETU marketing art: a Customizer-uploaded image (infinity_etu_band_art)
 * wins; otherwise the official MEGABOT key art bundled with the theme.
 * The Steam CDN header and the old generic key art are no longer used,
 * so what shows is always the game's own marketing art. The app window
 * uses a second official image so the page doesn't repeat the hero
 * card, with the official ETU lettering on top.
 */
$infinity_etu_over  = get_option('infinity_etu_band_art', '');
$infinity_etu_art   = infinity_etu_hub_art();
$infinity_etu_win   = $infinity_etu_over ? $infinity_etu_over : infinity_etu_img('megabot-crimson-eye.webp');
$infinity_etu_chain = array(INFINITY_URI . '/assets/img/etu-key-art.jpg');
$infinity_etu_onerror = "var q=(this.dataset.alt||'').split('|').filter(Boolean);if(q.length){this.dataset.alt=q.slice(1).join('|');this.src=q[0];}else{this.remove();}";
$infinity_etu_video   = infinity_etu_video_url();

/*
 * The free demo is the game's front door. Once the release moment has
 * passed it links straight to the demo; before that it links to the
 * demo-day sign-up. The hero card shows the link itself, and a click
 * opens the demo modal (wishlist + site) — the link still works with
 * JavaScript off or in a new tab.
 */
$infinity_demo_live = infinity_etu_demo_live();
$infinity_demo_path = $infinity_demo_live ? 'demo' : 'login?mode=signup&redirect=%2Fdemo';
$infinity_demo_host = preg_replace('#^https?://(www\.)?#', '', untrailingslashit($etu_site_url));

/*
 * The five newest articles. The newest leads the page in the hero,
 * above the fold, and all five are listed in the Latest section right
 * beneath it. Sticky posts are ignored here so "latest" always means
 * the most recent; a sticky or hand-picked post gets the Featured
 * slot further down instead.
 */
$infinity_lead_query = new WP_Query(array(
    'post_type'           => 'post',
    'posts_per_page'      => 5,
    'ignore_sticky_posts' => true,
    'no_found_rows'       => true,
));
$infinity_lead_ids = array_map('intval', wp_list_pluck($infinity_lead_query->posts, 'ID'));
// The lead article's pillar grades the black hole's palette
$infinity_lead_pillar = $infinity_lead_ids ? infinity_post_pillar($infinity_lead_ids[0]) : '';
?>

<div class="front-page">

    <!-- ================= Hero: black hole ================= -->
    <section class="fp-hero fp-hero-blackhole">
        <canvas id="fp-blackhole" aria-hidden="true" data-bh-holdout="<?php echo (int) get_option('infinity_hero_holdout', 0); ?>"<?php if ($infinity_lead_pillar) : ?> data-bh-tint="<?php echo esc_attr($infinity_lead_pillar); ?>"<?php endif; ?>></canvas>
        <p class="screen-reader-text" aria-live="polite" data-bh-live data-msg="<?php esc_attr_e("Accretion flare: the black hole is feeding.", 'infinity'); ?>"></p>
        <div class="container">
            <div class="fp-hero-inner">
                <div class="fp-hero-copy">
                    <?php
                    // Display wordmark: capitalize the inner T. Rendered as
                    // layered SVG text: giant soft shadow, dark extrusion,
                    // beveled metal face, then three neon tracer layers whose
                    // dashed strokes roll along the glyph outlines - light
                    // balls with trails that mix where the colors cross.
                    $infinity_wordmark = str_ireplace('elliottelford', 'ElliotTelford', get_bloginfo('name'));
                    $infinity_wm_len   = 964;
                    ?>
                    <h1 class="fp-hero-title fp-hero-title-svg">
                        <svg class="fp-wordmark" viewBox="0 0 1000 150" preserveAspectRatio="xMinYMid meet" role="img" aria-label="<?php echo esc_attr($infinity_wordmark); ?>">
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
                    <p class="fp-hero-tagline">
                        <?php
                        $tagline = get_bloginfo('description');
                        echo esc_html($tagline ? $tagline : __('Anatomy, science, and stories from the field — plus a universe to explore.', 'infinity'));
                        ?>
                    </p>
                    <?php if ($infinity_lead_query->have_posts()) : ?>
                        <?php
                        $infinity_lead_query->the_post();
                        $infinity_lead_age  = time() - (int) get_post_time('U', true);
                        $infinity_lead_new  = $infinity_lead_age < 7 * DAY_IN_SECONDS;
                        $infinity_lead_cats = get_the_category();
                        $infinity_lead_min  = infinity_reading_minutes(get_post());
                        ?>
                        <article class="fp-lead<?php echo has_post_thumbnail() ? ' fp-lead-has-media' : ''; ?>" aria-labelledby="fp-lead-title" data-bh-stir>
                            <?php if (has_post_thumbnail()) : ?>
                                <a class="fp-lead-media" href="<?php the_permalink(); ?>" aria-hidden="true" tabindex="-1">
                                    <?php
                                    // The hero image is the LCP candidate now,
                                    // so it loads eagerly and at high priority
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
                                    <span class="fp-lead-badge<?php echo $infinity_lead_new ? ' is-new' : ''; ?>">
                                        <span class="fp-lead-dot" aria-hidden="true"></span>
                                        <?php echo $infinity_lead_new ? esc_html__('New article', 'infinity') : esc_html__('Latest article', 'infinity'); ?>
                                    </span>
                                    <?php if ($infinity_lead_cats) : ?>
                                        <a class="fp-lead-cat" href="<?php echo esc_url(get_category_link($infinity_lead_cats[0])); ?>"><?php echo esc_html($infinity_lead_cats[0]->name); ?></a>
                                    <?php endif; ?>
                                </p>
                                <h2 class="fp-lead-title" id="fp-lead-title">
                                    <a href="<?php the_permalink(); ?>"><?php the_title(); ?></a>
                                </h2>
                                <p class="fp-lead-excerpt"><?php echo esc_html(wp_trim_words(get_the_excerpt(), 28, '…')); ?></p>
                                <p class="fp-lead-foot">
                                    <time datetime="<?php echo esc_attr(get_the_date('c')); ?>"><?php echo esc_html(get_the_date()); ?></time>
                                    <span aria-hidden="true">&middot;</span>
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

                    <nav class="fp-pillar-nav" aria-label="<?php esc_attr_e('Site sections', 'infinity'); ?>">
                        <a href="#health-anatomy"><?php esc_html_e('Health & Anatomy', 'infinity'); ?></a>
                        <a href="#space-simulations"><?php esc_html_e('Space & Simulations', 'infinity'); ?></a>
                        <a href="#mind-philosophy"><?php esc_html_e('Mind & Philosophy', 'infinity'); ?></a>
                        <a href="#travel"><?php esc_html_e('Travel & Experiences', 'infinity'); ?></a>
                        <a href="#explore-the-universe"><?php esc_html_e('The Game', 'infinity'); ?></a>
                        <a href="#landscaping"><?php esc_html_e('Landscaping', 'infinity'); ?></a>
                    </nav>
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

                <aside class="hero-demo-card<?php echo $infinity_demo_live ? ' is-live' : ''; ?>" aria-labelledby="hero-demo-title">
                    <a class="hero-demo-art" href="<?php echo esc_url(infinity_etu_site_link($infinity_demo_path, 'home_hero_demo', 'art')); ?>" target="_blank" rel="noopener" data-etu-demo-open tabindex="-1" aria-hidden="true"<?php infinity_project_attrs('etu', 'home_hero_demo', 'demo_modal_art'); ?>>
                        <img src="<?php echo esc_url(infinity_etu_hub_art()); ?>" alt="" width="1122" height="760" loading="eager" decoding="async">
                        <span class="hero-demo-play" aria-hidden="true"></span>
                    </a>
                    <div class="hero-demo-body">
                        <p class="hero-demo-status">
                            <span class="hero-demo-dot" aria-hidden="true"></span>
                            <?php
                            echo $infinity_demo_live
                                ? esc_html__('Free demo · live now', 'infinity')
                                : esc_html(sprintf(__('Free demo · %s', 'infinity'), infinity_etu_demo_date('M j')));
                            ?>
                        </p>
                        <h2 class="hero-demo-title" id="hero-demo-title"><?php esc_html_e('Explore the Universe 2175', 'infinity'); ?></h2>
                        <a class="hero-demo-link" href="<?php echo esc_url(infinity_etu_site_link($infinity_demo_path, 'home_hero_demo', 'demo')); ?>" target="_blank" rel="noopener" data-etu-demo-open aria-haspopup="dialog"<?php infinity_project_attrs('etu', 'home_hero_demo', 'demo_modal'); ?>>
                            <span class="hero-demo-link-label"><?php echo $infinity_demo_live ? esc_html__('Play the free demo', 'infinity') : esc_html__('Sign up for demo day', 'infinity'); ?> <span aria-hidden="true">&rarr;</span></span>
                            <span class="hero-demo-link-url"><?php echo esc_html($infinity_demo_host . ($infinity_demo_live ? '/demo' : '')); ?></span>
                        </a>
                    </div>
                </aside>
            </div>
        </div>
    </section>

    <!-- ================= Latest articles ================= -->
    <?php if ($infinity_lead_query->have_posts()) : $infinity_lead_query->rewind_posts(); ?>
    <section class="fp-section fp-latest" id="latest" aria-labelledby="fp-latest-heading">
        <div class="container">
            <header class="fp-section-header">
                <div>
                    <p class="fp-kicker"><?php esc_html_e('Fresh off the press', 'infinity'); ?></p>
                    <h2 class="fp-section-title" id="fp-latest-heading"><?php esc_html_e('Latest articles', 'infinity'); ?></h2>
                </div>
                <a class="fp-section-all" href="<?php echo esc_url(get_permalink(get_option('page_for_posts')) ?: home_url('/blog/')); ?>">
                    <?php esc_html_e('All posts', 'infinity'); ?> &rarr;
                </a>
            </header>
            <ol class="fp-latest-grid">
                <?php
                $infinity_li = 0;
                while ($infinity_lead_query->have_posts()) :
                    $infinity_lead_query->the_post();
                    $infinity_li++;
                    $infinity_lcats = get_the_category();
                    $infinity_lmin  = infinity_reading_minutes(get_post());
                ?>
                    <li class="fp-latest-item<?php echo 1 === $infinity_li ? ' is-first' : ''; ?><?php echo has_post_thumbnail() ? ' has-media' : ''; ?>">
                        <article class="fp-latest-card">
                            <?php if (has_post_thumbnail()) : ?>
                                <a class="fp-latest-media" href="<?php the_permalink(); ?>" aria-hidden="true" tabindex="-1">
                                    <?php the_post_thumbnail('medium_large', array('loading' => 'lazy', 'decoding' => 'async', 'sizes' => '(min-width: 1024px) 260px, (min-width: 560px) 50vw, 100vw')); ?>
                                </a>
                            <?php endif; ?>
                            <div class="fp-latest-body">
                                <p class="fp-latest-meta">
                                    <span class="fp-latest-num" aria-hidden="true"><?php echo esc_html(sprintf('%02d', $infinity_li)); ?></span>
                                    <?php if ($infinity_lcats) : ?>
                                        <span class="fp-card-cat"><?php echo esc_html($infinity_lcats[0]->name); ?></span>
                                    <?php endif; ?>
                                    <?php if (time() - (int) get_post_time('U', true) < 7 * DAY_IN_SECONDS) : ?>
                                        <span class="fp-latest-new"><?php esc_html_e('New', 'infinity'); ?></span>
                                    <?php endif; ?>
                                </p>
                                <h3 class="fp-latest-title"><a href="<?php the_permalink(); ?>"><?php the_title(); ?></a></h3>
                                <p class="fp-latest-foot">
                                    <time datetime="<?php echo esc_attr(get_the_date('c')); ?>"><?php echo esc_html(get_the_date()); ?></time>
                                    <span><span aria-hidden="true">&middot;</span>
                                        <?php
                                        /* translators: %s: estimated reading time in minutes */
                                        echo esc_html(sprintf(_n('%s min read', '%s min read', $infinity_lmin, 'infinity'), number_format_i18n($infinity_lmin)));
                                        ?>
                                    </span>
                                </p>
                            </div>
                        </article>
                    </li>
                <?php endwhile; wp_reset_postdata(); ?>
            </ol>
        </div>
    </section>
    <?php endif; ?>

    <!-- ================= Application windows ================= -->
    <?php
    $infinity_hub_etu = infinity_etu_hub_url();
    $infinity_hub_pp  = infinity_parkers_hub_url();
    $infinity_apps    = array(
        array(
            'key'     => 'etu',
            'url'     => $etu_site_url,
            'kicker'  => __('Space action-RPG', 'infinity'),
            'name'    => __('Explore the Universe 2175', 'infinity'),
            'desc'    => __('Quests, bosses, black holes and solar storms in an open galaxy, with Cyl, a crystal AI who learns who you are. Solo or co-op for four.', 'infinity'),
            'badge'   => $infinity_demo_live ? __('Demo live', 'infinity') : __('Demo soon', 'infinity'),
            'cta'     => $infinity_demo_live ? __('Play the free demo', 'infinity') : __('Sign up for demo day', 'infinity'),
            'cta_url' => infinity_etu_site_link($infinity_demo_path, 'home_apps', 'demo'),
            'modal'   => true,
            'alt'     => $infinity_hub_etu ? __('Trailer & factions', 'infinity') : '',
            'alt_url' => $infinity_hub_etu,
            'mono'    => '2175',
            // The game's site refuses embedding, so its window shows
            // the key art until infinity_etu_embed is enabled
            'art'     => $infinity_etu_win,
            'embed'   => (bool) get_option('infinity_etu_embed', 0),
        ),
        array(
            'key'     => 'parkers',
            'url'     => $parkers_url,
            'kicker'  => __('Real-time physics', 'infinity'),
            'name'    => __("Parker's Physics", 'infinity'),
            'desc'    => __('Live Earth weather, aurora forecasts, glaciers watched from orbit and earthquakes crossing a true-radius Earth. Real data, real physics, in your browser.', 'infinity'),
            'badge'   => __('Live', 'infinity'),
            'cta'     => __('Explore Earth live', 'infinity'),
            'cta_url' => infinity_project_href($parkers_url, 'home_apps', 'primary'),
            'modal'   => false,
            'alt'     => __('All simulations', 'infinity'),
            'alt_url' => $infinity_hub_pp ?: home_url('/simulations/'),
            'mono'    => 'PP',
            'art'     => '',
            'embed'   => true,
        ),
        array(
            'key'     => 'landscaping',
            'url'     => $landscaping_url,
            'kicker'  => __('Design-build', 'infinity'),
            'name'    => __('Telford Landscaping', 'infinity'),
            'desc'    => __('Estate-scale landscapes in the Sacramento foothills, with a live 3D design studio and a 30-year growth sim to see your yard mature.', 'infinity'),
            'badge'   => '',
            'cta'     => __('Design your yard', 'infinity'),
            'cta_url' => infinity_project_href($landscaping_url, 'home_apps', 'primary'),
            'modal'   => false,
            'alt'     => '',
            'alt_url' => '',
            'mono'    => 'TL',
            'art'     => '',
            'embed'   => true,
        ),
    );
    ?>
    <section class="fp-section fp-apps" aria-labelledby="fp-apps-heading">
        <div class="container">
            <header class="fp-section-header">
                <div>
                    <p class="fp-kicker"><?php esc_html_e('Built here', 'infinity'); ?></p>
                    <h2 class="fp-section-title" id="fp-apps-heading"><?php esc_html_e('Three apps, one universe', 'infinity'); ?></h2>
                </div>
            </header>
            <div class="app-windows">
                <?php foreach ($infinity_apps as $infinity_app) :
                    $infinity_logo = infinity_property_logo_url($infinity_app['key'], $infinity_app['url']);
                    $infinity_host = preg_replace('#^https?://(www\.)?#', '', untrailingslashit($infinity_app['url']));
                ?>
                <article class="app-window app-window-<?php echo esc_attr($infinity_app['key']); ?> property-card-<?php echo esc_attr($infinity_app['key']); ?>" aria-labelledby="app-<?php echo esc_attr($infinity_app['key']); ?>-name">
                    <div class="app-window-bar" aria-hidden="true">
                        <span class="app-window-dots"><i></i><i></i><i></i></span>
                        <span class="app-window-url"><?php echo esc_html($infinity_host); ?></span>
                        <?php if ($infinity_app['badge']) : ?>
                            <span class="app-window-badge"><?php echo esc_html($infinity_app['badge']); ?></span>
                        <?php endif; ?>
                    </div>
                    <a class="property-live app-window-screen" href="<?php echo esc_url(infinity_project_href($infinity_app['url'], 'home_apps', 'screen')); ?>" target="_blank" rel="noopener" tabindex="-1" aria-hidden="true"<?php infinity_project_attrs($infinity_app['key'], 'home_apps', 'screen'); ?>
                       <?php if ($infinity_app['embed']) : ?>data-preview="<?php echo esc_url($infinity_app['url']); ?>"<?php endif; ?>>
                        <span class="property-live-screen">
                            <span class="property-live-placeholder">
                                <span class="property-live-mono"><?php echo esc_html($infinity_app['mono']); ?></span>
                                <?php if ('etu' === $infinity_app['key'] && $infinity_etu_video) : ?>
                                    <video class="property-live-art property-live-video" muted loop playsinline preload="none" data-lazy-video data-poster="<?php echo esc_url($infinity_etu_art); ?>">
                                        <source src="<?php echo esc_url($infinity_etu_video); ?>" type="video/mp4">
                                    </video>
                                <?php elseif ($infinity_app['art']) : ?>
                                    <img class="property-live-art" src="<?php echo esc_url($infinity_app['art']); ?>" data-alt="<?php echo esc_attr(implode('|', $infinity_etu_chain)); ?>" alt="" loading="lazy" decoding="async" onerror="<?php echo esc_attr($infinity_etu_onerror); ?>">
                                <?php endif; ?>
                                <?php if ('etu' === $infinity_app['key']) : ?>
                                    <img class="app-window-etu-logo" src="<?php echo esc_url(infinity_etu_type('etu-logo')); ?>" alt="" width="760" height="356" loading="lazy" decoding="async" onerror="this.remove();">
                                <?php elseif ($infinity_logo) : ?>
                                    <img class="property-live-logo" src="<?php echo esc_url($infinity_logo); ?>" alt="" loading="lazy" decoding="async" onerror="this.remove();">
                                <?php endif; ?>
                            </span>
                        </span>
                    </a>
                    <div class="app-window-body">
                        <p class="property-card-kicker"><?php echo esc_html($infinity_app['kicker']); ?></p>
                        <h3 class="app-window-name" id="app-<?php echo esc_attr($infinity_app['key']); ?>-name"><?php echo esc_html($infinity_app['name']); ?></h3>
                        <p class="app-window-desc"><?php echo esc_html($infinity_app['desc']); ?></p>
                        <div class="app-window-actions">
                            <a class="app-window-cta" href="<?php echo esc_url($infinity_app['cta_url']); ?>" target="_blank" rel="noopener"<?php echo $infinity_app['modal'] ? ' data-etu-demo-open aria-haspopup="dialog"' : ''; ?><?php infinity_project_attrs($infinity_app['key'], 'home_apps', $infinity_app['modal'] ? 'demo_modal' : 'primary'); ?>>
                                <?php echo esc_html($infinity_app['cta']); ?> <span aria-hidden="true">&rarr;</span>
                            </a>
                            <?php if ($infinity_app['alt'] && $infinity_app['alt_url']) : ?>
                                <a class="app-window-alt" href="<?php echo esc_url($infinity_app['alt_url']); ?>"><?php echo esc_html($infinity_app['alt']); ?></a>
                            <?php endif; ?>
                        </div>
                    </div>
                </article>
                <?php endforeach; ?>
            </div>
        </div>
    </section>

    <!-- ================= Featured article ================= -->
    <?php
    /*
     * The hero already carries the newest posts, so this slot is only
     * for something chosen on purpose: the Customizer's Featured Post
     * ID, else the newest sticky post. Neither may repeat a hero post,
     * and with neither set the section is skipped entirely.
     */
    $infinity_shown_ids = $infinity_lead_ids;
    $featured_id        = (int) get_option('infinity_featured_post_id', 0);
    $featured_pick      = array();
    if ($featured_id && !in_array($featured_id, $infinity_lead_ids, true)) {
        $featured_pick = array($featured_id);
    } elseif (!$featured_id) {
        $featured_pick = array_values(array_diff(array_map('intval', (array) get_option('sticky_posts', array())), $infinity_lead_ids));
    }
    $featured_query = new WP_Query(array(
        'post_type'           => 'post',
        'posts_per_page'      => 1,
        'ignore_sticky_posts' => true,
        'no_found_rows'       => true,
        // array(0) matches nothing, so an empty pick renders no section
        'post__in'            => $featured_pick ? $featured_pick : array(0),
        'orderby'             => $featured_id ? 'post__in' : 'date',
    ));
    if ($featured_query->have_posts()) :
        while ($featured_query->have_posts()) : $featured_query->the_post();
            $infinity_shown_ids[] = get_the_ID();
    ?>
    <section class="fp-section fp-featured" aria-labelledby="fp-featured-heading">
        <div class="container">
            <p class="fp-kicker" id="fp-featured-heading"><?php esc_html_e('Featured', 'infinity'); ?></p>
            <article class="fp-featured-card">
                <?php if (has_post_thumbnail()) : ?>
                    <a class="fp-featured-media" href="<?php the_permalink(); ?>" aria-hidden="true" tabindex="-1">
                        <?php the_post_thumbnail('large', array('loading' => 'lazy', 'decoding' => 'async')); ?>
                    </a>
                <?php endif; ?>
                <div class="fp-featured-body">
                    <?php $cats = get_the_category(); if ($cats) : ?>
                        <a class="fp-card-cat" href="<?php echo esc_url(get_category_link($cats[0])); ?>">
                            <?php echo esc_html($cats[0]->name); ?>
                        </a>
                    <?php endif; ?>
                    <h2 class="fp-featured-title">
                        <a href="<?php the_permalink(); ?>"><?php the_title(); ?></a>
                    </h2>
                    <p class="fp-featured-excerpt"><?php echo esc_html(wp_trim_words(get_the_excerpt(), 40)); ?></p>
                    <a class="fp-readmore" href="<?php the_permalink(); ?>">
                        <?php esc_html_e('Read the article', 'infinity'); ?> &rarr;
                    </a>
                </div>
            </article>
        </div>
    </section>
    <?php
        endwhile;
        wp_reset_postdata();
    endif;
    ?>

    <!-- ================= Content pillars ================= -->
    <?php
    $pillars = array(
        array(
            'id'     => 'health-anatomy',
            'rotate' => false,
            'title'  => __('Health & Anatomy', 'infinity'),
            'intro'  => __('Osteology, nutrition, and how the human body is put together.', 'infinity'),
            'slugs'  => get_option('infinity_pillar_health_slugs', 'anatomy,osteology,health,nutrition,fitness,medicine,wellness,body'),
            'count'  => 4,
        ),
        array(
            'id'     => 'space-simulations',
            'rotate' => false,
            'title'  => __('Space & Simulations', 'infinity'),
            'intro'  => __('Black holes, orbital mechanics, and simulations you can run yourself.', 'infinity'),
            'slugs'  => get_option('infinity_pillar_space_slugs', 'space,astronomy,astrophysics,simulations,physics,cosmos,universe,satellites,black-holes'),
            'count'  => 3,
        ),
        array(
            'id'     => 'mind-philosophy',
            'rotate' => true,
            'title'  => __('Mind & Philosophy', 'infinity'),
            'intro'  => __('Eastern philosophy, contemplative practice, and the big questions.', 'infinity'),
            'slugs'  => get_option('infinity_pillar_mind_slugs', 'philosophy,religion,buddhism,hinduism,yoga,mind,meditation,spirituality,psychology'),
            'count'  => 3,
        ),
        array(
            'id'     => 'science',
            'rotate' => true,
            'title'  => __('Science & Discovery', 'infinity'),
            'intro'  => __('Recent research, big ideas, and the occasional world-eating fungus.', 'infinity'),
            'slugs'  => get_option('infinity_pillar_science_slugs', 'science,biology,nature,technology,research,mushrooms,fungi,discovery'),
            'count'  => 3,
        ),
        array(
            'id'     => 'travel',
            'rotate' => true,
            'title'  => __('Travel & Experiences', 'infinity'),
            'intro'  => __('Field notes, journeys, and stories from the road.', 'infinity'),
            'slugs'  => get_option('infinity_pillar_travel_slugs', 'travel,experiences,adventures,journeys,field-notes,life,blog'),
            'count'  => 3,
        ),
    );

    foreach ($pillars as $pillar) :
        $pillar_query = infinity_fp_query($pillar['slugs'], $pillar['count'], $infinity_shown_ids, !empty($pillar['rotate']));
        if (!$pillar_query->have_posts()) {
            continue;
        }
        $pillar_link = infinity_fp_first_category_link($pillar['slugs']);
    ?>
    <section class="fp-section" id="<?php echo esc_attr($pillar['id']); ?>" aria-labelledby="<?php echo esc_attr($pillar['id']); ?>-heading">
        <div class="container">
            <header class="fp-section-header">
                <div>
                    <h2 class="fp-section-title" id="<?php echo esc_attr($pillar['id']); ?>-heading"><?php echo esc_html($pillar['title']); ?></h2>
                    <p class="fp-section-intro"><?php echo esc_html($pillar['intro']); ?></p>
                </div>
                <?php if ($pillar_link) : ?>
                    <a class="fp-section-all" href="<?php echo esc_url($pillar_link); ?>">
                        <?php esc_html_e('View all', 'infinity'); ?> &rarr;
                    </a>
                <?php endif; ?>
            </header>
            <div class="fp-grid fp-grid-<?php echo (int) $pillar['count']; ?>">
                <?php while ($pillar_query->have_posts()) : $pillar_query->the_post(); $infinity_shown_ids[] = get_the_ID(); ?>
                    <article class="fp-card">
                        <?php if (has_post_thumbnail()) : ?>
                            <a class="fp-card-media" href="<?php the_permalink(); ?>" aria-hidden="true" tabindex="-1">
                                <?php the_post_thumbnail('medium_large', array('loading' => 'lazy', 'decoding' => 'async')); ?>
                            </a>
                        <?php endif; ?>
                        <div class="fp-card-body">
                            <?php $cats = get_the_category(); if ($cats) : ?>
                                <span class="fp-card-cat"><?php echo esc_html($cats[0]->name); ?></span>
                            <?php endif; ?>
                            <h3 class="fp-card-title">
                                <a href="<?php the_permalink(); ?>"><?php the_title(); ?></a>
                            </h3>
                            <time class="fp-card-date" datetime="<?php echo esc_attr(get_the_date('c')); ?>">
                                <?php echo esc_html(get_the_date()); ?>
                            </time>
                        </div>
                    </article>
                <?php endwhile; wp_reset_postdata(); ?>
            </div>
        </div>
    </section>
    <?php endforeach; ?>

    <!-- ================= Explore the Universe 2175 ================= -->
    <section class="fp-section fp-band fp-band-steam" id="explore-the-universe" aria-labelledby="fp-steam-heading">
        <div class="container">
            <div class="fp-band-inner">
                <div class="fp-band-media<?php echo $infinity_etu_video ? ' fp-band-media-video' : ''; ?>">
                    <?php if ($infinity_etu_video) : ?>
                        <video
                            class="fp-etu-video"
                            muted
                            loop
                            playsinline
                            preload="none"
                            data-preload="metadata"
                            data-lazy-video
                            data-poster="<?php echo esc_url($infinity_etu_art); ?>"
                            aria-label="<?php echo esc_attr(sprintf(__('%s teaser video', 'infinity'), $steam_label)); ?>"
                        >
                            <source src="<?php echo esc_url($infinity_etu_video); ?>" type="video/mp4">
                        </video>
                        <span class="fp-video-badge" aria-hidden="true">&#9654; <?php esc_html_e('Teaser', 'infinity'); ?></span>
                    <?php else : ?>
                        <img
                            src="<?php echo esc_url($infinity_etu_art); ?>"
                            data-alt="<?php echo esc_attr(implode('|', $infinity_etu_chain)); ?>"
                            alt="<?php echo esc_attr(sprintf(__('%s key art', 'infinity'), $steam_label)); ?>"
                            loading="lazy"
                            decoding="async"
                            onerror="<?php echo esc_attr($infinity_etu_onerror); ?>"
                        >
                    <?php endif; ?>
                </div>
                <div class="fp-band-copy">
                    <p class="fp-kicker"><?php esc_html_e('Now on Steam', 'infinity'); ?></p>
                    <h2 class="fp-section-title" id="fp-steam-heading"><?php echo esc_html($steam_label); ?> 2175</h2>
                    <p class="fp-section-intro">
                        <?php esc_html_e('Discover new worlds. Chart a course for the unknown. Escape MEGABOT\'s influence and be the hero in a galaxy at war, in a new galaxy every run, built on the same real physics as the simulations on this site. The free demo is out now: fly it, then wishlist it on Steam.', 'infinity'); ?>
                    </p>
                    <div class="fp-band-actions">
                        <?php infinity_etu_wishlist_cta(array('campaign' => 'homepage_band')); ?>
                        <a class="fp-btn-secondary" href="<?php echo esc_url(infinity_etu_site_link($infinity_demo_path, 'home_etu_band', 'demo')); ?>" target="_blank" rel="noopener"<?php infinity_project_attrs('etu', 'home_etu_band', 'demo'); ?>>
                            <?php echo $infinity_demo_live ? esc_html__('Play the free demo', 'infinity') : esc_html__('Sign up for demo day', 'infinity'); ?> &rarr;
                        </a>
                    </div>
                    <?php if (infinity_etu_hub_url()) : ?>
                        <a class="fp-etu-hub-link" href="<?php echo esc_url(infinity_etu_hub_url()); ?>"><?php esc_html_e('Trailer, bosses, factions and the demo countdown: the full game page', 'infinity'); ?> &rarr;</a>
                    <?php endif; ?>
                    <p class="fp-steam-hype">
                        <?php esc_html_e('Every wishlist moves the launch algorithm — if the simulations on this site light you up, this is the button that funds more of them.', 'infinity'); ?>
                    </p>

                </div>
            </div>
        </div>
    </section>

    <!-- ================= Parker's Physics ================= -->
    <section class="fp-section fp-band fp-band-sandbox" id="parkers-physics" aria-labelledby="fp-sandbox-heading">
        <div class="container">
            <div class="fp-band-inner fp-band-reverse">
                <div class="fp-band-copy">
                    <p class="fp-kicker"><?php esc_html_e('The sandbox', 'infinity'); ?></p>
                    <h2 class="fp-section-title" id="fp-sandbox-heading"><?php esc_html_e("Parker's Physics", 'infinity'); ?></h2>
                    <p class="fp-section-intro">
                        <?php esc_html_e('A real-time Earth weather simulation: live cloud layers, precipitation rates, temperature and wind analysis, barometrics, storm fronts, and the aurora itself — with predictive analytics reaching two weeks out. All riding real physics, right in your browser.', 'infinity'); ?>
                    </p>
                    <div class="fp-band-actions">
                        <a class="fp-btn-primary fp-btn-big" href="<?php echo esc_url(infinity_project_href($parkers_url, 'home_parkers_band', 'primary')); ?>" target="_blank" rel="noopener"<?php infinity_project_attrs('parkers', 'home_parkers_band', 'primary'); ?>>
                            <?php esc_html_e('Explore Earth Weather in Real-Time', 'infinity'); ?> &rarr;
                        </a>
                        <a class="fp-btn-secondary fp-btn-big" href="<?php echo esc_url(infinity_parkers_hub_url() ?: home_url('/simulations/')); ?>">
                            <?php esc_html_e('Browse all the simulations', 'infinity'); ?>
                        </a>
                    </div>
                    <?php infinity_render_feature_grid('parkers', __("Parker's Physics features", 'infinity'), 'home_parkers_band'); ?>
                </div>
                <?php $infinity_pp_logo = infinity_parkers_logo_big(); ?>
                <div class="fp-band-media pp-stage<?php echo $infinity_pp_logo ? '' : ' pp-no-logo'; ?>" aria-hidden="true">
                    <?php if ($infinity_pp_logo) : ?>
                        <img class="pp-backdrop" src="<?php echo esc_url($infinity_pp_logo); ?>" alt="" loading="lazy" decoding="async" onerror="this.closest('.pp-stage').classList.add('pp-no-logo'); this.remove();">
                    <?php endif; ?>
                    <canvas id="pp-blackhole"></canvas>
                    <span class="pp-holo-mono">PP</span>
                </div>
            </div>
        </div>
    </section>

    <!-- ================= Telford Landscaping ================= -->
    <section class="fp-section fp-band fp-band-landscaping" id="landscaping" aria-labelledby="fp-landscaping-heading">
        <div class="container">
            <div class="fp-band-inner">
                <div class="fp-band-copy">
                    <p class="fp-kicker"><?php esc_html_e('Off screen', 'infinity'); ?></p>
                    <h2 class="fp-section-title" id="fp-landscaping-heading"><?php esc_html_e('Telford Landscaping', 'infinity'); ?></h2>
                    <p class="fp-section-intro">
                        <?php esc_html_e('The analog side of the operation — real dirt, real stone, real results. Project write-ups will land here on the blog.', 'infinity'); ?>
                    </p>
                    <div class="fp-band-actions">
                        <a class="fp-btn-secondary fp-btn-big" href="<?php echo esc_url(infinity_project_href($landscaping_url, 'home_landscaping_band', 'primary')); ?>" target="_blank" rel="noopener"<?php infinity_project_attrs('landscaping', 'home_landscaping_band', 'primary'); ?>>
                            <?php esc_html_e('Visit TelfordLandscaping.com', 'infinity'); ?> &rarr;
                        </a>
                    </div>
                    <?php infinity_render_feature_grid('landscaping', __('Telford Landscaping features', 'infinity'), 'home_landscaping_band'); ?>
                </div>
            </div>
        </div>
    </section>

    <!-- ================= Category tag globe ================= -->
    <?php
    $infinity_globe_cats = get_categories(array(
        'orderby' => 'count',
        'order'   => 'DESC',
        'number'  => 26,
    ));
    if (count($infinity_globe_cats) >= 5) :
        $infinity_total_posts = (int) wp_count_posts()->publish;
        $infinity_max_count   = max(array_map(function ($c) { return (int) $c->count; }, $infinity_globe_cats));
    ?>
    <section class="fp-section fp-tagverse" id="explore-everything" aria-labelledby="fp-tagverse-heading">
        <div class="container">
            <header class="fp-section-header fp-tagverse-header">
                <div>
                    <p class="fp-kicker"><?php esc_html_e('The archive runs deep', 'infinity'); ?></p>
                    <h2 class="fp-section-title" id="fp-tagverse-heading"><?php esc_html_e('Explore everything', 'infinity'); ?></h2>
                    <p class="fp-section-intro">
                        <?php printf(esc_html__('%1$s articles across %2$s worlds of interest — grab the cloud, give it a spin, pick a door.', 'infinity'), number_format_i18n($infinity_total_posts), number_format_i18n(count($infinity_globe_cats))); ?>
                    </p>
                </div>
            </header>
            <div class="tag-globe" id="tag-globe" aria-label="<?php esc_attr_e('Browse categories', 'infinity'); ?>">
                <?php foreach ($infinity_globe_cats as $infinity_gi => $infinity_gcat) :
                    $infinity_weight = $infinity_max_count > 0 ? (int) $infinity_gcat->count / $infinity_max_count : 0.5;
                ?>
                    <a class="tag-globe-item tag-globe-hue-<?php echo (int) ($infinity_gi % 4); ?>"
                       style="--w: <?php echo esc_attr(round($infinity_weight, 3)); ?>;"
                       href="<?php echo esc_url(get_category_link($infinity_gcat)); ?>">
                        <?php echo esc_html($infinity_gcat->name); ?><span class="tag-globe-count"><?php echo (int) $infinity_gcat->count; ?></span>
                    </a>
                <?php endforeach; ?>
            </div>
        </div>
    </section>
    <?php endif; ?>

    <!-- ================= Demo modal ================= -->
    <?php
    /*
     * Opened by any [data-etu-demo-open] link on this page. Emphasis,
     * top to bottom: the demo the visitor just asked for, the Steam
     * wishlist (the launch lever), then the game's site as a quiet link.
     */
    ?>
    <dialog class="etu-demo-modal" id="etu-demo-modal" aria-labelledby="etu-demo-modal-title" aria-describedby="etu-demo-modal-desc">
        <div class="etu-demo-modal-panel">
            <button type="button" class="etu-demo-modal-close" data-etu-demo-close aria-label="<?php esc_attr_e('Close', 'infinity'); ?>">
                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" aria-hidden="true"><path d="M6 6l12 12M18 6L6 18" stroke="currentColor" stroke-width="2.2" stroke-linecap="round"/></svg>
            </button>
            <div class="etu-demo-modal-art" aria-hidden="true">
                <img src="<?php echo esc_url(infinity_etu_hub_art()); ?>" alt="" width="1122" height="760" loading="lazy" decoding="async">
                <img class="etu-demo-modal-logo" src="<?php echo esc_url(infinity_etu_type('etu-logo')); ?>" alt="" width="760" height="356" loading="lazy" decoding="async">
            </div>
            <div class="etu-demo-modal-body">
                <p class="hero-demo-status">
                    <span class="hero-demo-dot" aria-hidden="true"></span>
                    <?php echo $infinity_demo_live ? esc_html__('Free demo · live now', 'infinity') : esc_html(sprintf(__('Free demo · %s', 'infinity'), infinity_etu_demo_date('l, M j'))); ?>
                </p>
                <h2 class="etu-demo-modal-title" id="etu-demo-modal-title"><?php echo $infinity_demo_live ? esc_html__('Fly the free demo', 'infinity') : esc_html__('Get ready for demo day', 'infinity'); ?></h2>
                <p class="etu-demo-modal-desc" id="etu-demo-modal-desc">
                    <?php esc_html_e('Explore the Universe 2175: an open-galaxy space action-RPG. Escape MEGABOT, rebel against the robots and chart a new galaxy every run.', 'infinity'); ?>
                </p>

                <a class="etu-demo-modal-play" href="<?php echo esc_url(infinity_etu_site_link($infinity_demo_path, 'home_demo_modal', 'demo')); ?>" target="_blank" rel="noopener"<?php infinity_project_attrs('etu', 'home_demo_modal', 'demo'); ?>>
                    <span class="etu-demo-modal-play-icon" aria-hidden="true"></span>
                    <span><?php echo $infinity_demo_live ? esc_html__('Play the free demo', 'infinity') : esc_html__('Sign up for demo day', 'infinity'); ?></span>
                </a>

                <div class="etu-demo-modal-wishlist">
                    <?php infinity_etu_wishlist_cta(array('size' => 'md', 'campaign' => 'homepage_demo_modal')); ?>
                    <p class="etu-demo-modal-note"><?php esc_html_e('Every wishlist boosts launch visibility on Steam.', 'infinity'); ?></p>
                </div>

                <a class="etu-demo-modal-site" href="<?php echo esc_url(infinity_project_href($etu_site_url, 'home_demo_modal', 'website')); ?>" target="_blank" rel="noopener"<?php infinity_project_attrs('etu', 'home_demo_modal', 'website'); ?>>
                    <?php printf(esc_html__('Visit %s', 'infinity'), esc_html($infinity_demo_host)); ?> <span aria-hidden="true">&rarr;</span>
                </a>
            </div>
        </div>
    </dialog>

</div>

<?php get_footer(); ?>
