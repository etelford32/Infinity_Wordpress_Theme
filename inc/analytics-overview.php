<?php
/**
 * Analytics overview: the top-level Analytics page, and a "Traffic &
 * funnel" widget on the WordPress Dashboard.
 *
 * One screen that answers "how is the site doing?" before the detail
 * pages answer why:
 *
 *   Headline numbers   visits, pageviews, engaged, went deep, converted,
 *                      signups — each with a daily sparkline and the
 *                      change against the period before
 *   Traffic            daily visits and engaged visits, with the
 *                      previous period drawn behind for comparison
 *   The funnel         arrived → engaged → went deep → converted, with
 *                      the share that continues and drops at each step
 *   By channel         the same funnel for search, social, AI assistants...
 *   Projects           block seen → clicked through, per project, and
 *                      which placements send the clicks
 *   Newsletter         signup form seen → signed up, and list size
 *   Landing pages      which entry pages turn visits into conversions
 *   Members            the older simulation-session and subscription
 *                      numbers, when there are any
 *
 * Everything comes from the anonymous first-party RUM events through
 * infinity_aud_report() (inc/analytics-audience.php), so it shares that
 * page's ten-minute cache and its definitions. Charts are plain SVG and
 * CSS: no chart library, nothing loaded from another site.
 *
 * @package Infinity
 * @since 3.27.0
 */

if (!defined('ABSPATH')) {
    exit;
}

/* -------------------------------------------------------------------------
 * Series and small charts
 * ---------------------------------------------------------------------- */

/**
 * One value per day for the period, oldest first, from the report's
 * fdaily rows. Days with no visits are zero.
 *
 * @param array  $fdaily Rows keyed Y-m-d.
 * @param string $field  v (visits), e (engaged), c (converted) or pv.
 * @param int    $days   Period length.
 * @param int    $end    Timestamp of the period's last day.
 * @return array Y-m-d => int
 */
function infinity_overview_series($fdaily, $field, $days, $end) {
    $out = array();
    for ($i = $days - 1; $i >= 0; $i--) {
        $d       = date('Y-m-d', $end - $i * DAY_IN_SECONDS);
        $out[$d] = isset($fdaily[$d][$field]) ? (int) $fdaily[$d][$field] : 0;
    }
    return $out;
}

/** SVG polyline points for values scaled into a w×h box (y grows down). */
function infinity_overview_points(array $values, $w, $h, $max) {
    $n   = count($values);
    $pts = array();
    $i   = 0;
    foreach ($values as $v) {
        $x     = $n > 1 ? $w * $i / ($n - 1) : $w / 2;
        $y     = $h - ($max ? $h * $v / $max : 0);
        $pts[] = round($x, 1) . ',' . round($y, 1);
        $i++;
    }
    return implode(' ', $pts);
}

/** A small trend line for a headline tile. */
function infinity_overview_sparkline(array $values, $color = '#257de0') {
    $max = max(1, max($values ? $values : array(0)));
    $pts = infinity_overview_points(array_values($values), 120, 30, $max);
    return '<svg class="ov-spark" viewBox="0 -2 120 34" preserveAspectRatio="none" aria-hidden="true">'
        . '<polygon points="0,30 ' . esc_attr($pts) . ' 120,30" fill="' . esc_attr($color) . '" opacity=".12"/>'
        . '<polyline points="' . esc_attr($pts) . '" fill="none" stroke="' . esc_attr($color) . '" stroke-width="1.5" vector-effect="non-scaling-stroke" stroke-linejoin="round"/>'
        . '</svg>';
}

/** "▲ 12%" with a colour class for good/bad direction. */
function infinity_overview_delta_html($text, $up_is_good = true) {
    if ('' === $text) {
        return '';
    }
    $class = 'ov-flat';
    if (0 === strpos($text, '▲')) {
        $class = $up_is_good ? 'ov-up' : 'ov-down';
    } elseif (0 === strpos($text, '▼')) {
        $class = $up_is_good ? 'ov-down' : 'ov-up';
    }
    return '<span class="' . esc_attr($class) . '">' . esc_html($text) . '</span>';
}

/**
 * The daily traffic chart: visits and engaged visits for the period,
 * with the previous period's visits dashed behind, and one hover column
 * per day.
 */
function infinity_overview_traffic_chart($visits, $engaged, $prev_visits, $pageviews) {
    $max   = max(1, max(array_merge(array_values($visits), array_values($prev_visits))));
    $w     = 1000;
    $h     = 200;
    $dates = array_keys($visits);
    $pv    = array_values($prev_visits);
    ?>
    <div class="aud-legend">
        <span><i style="background:#257de0"></i><?php esc_html_e('Visits', 'infinity'); ?></span>
        <span><i style="background:#f47230"></i><?php esc_html_e('Engaged visits', 'infinity'); ?></span>
        <span><i class="ov-dash"></i><?php esc_html_e('Visits, previous period', 'infinity'); ?></span>
    </div>
    <div class="ov-chart">
        <div class="ov-yaxis"><span><?php echo esc_html(number_format_i18n($max)); ?></span><span><?php echo esc_html(number_format_i18n(round($max / 2))); ?></span><span>0</span></div>
        <div class="ov-plot">
            <svg viewBox="0 0 <?php echo (int) $w; ?> <?php echo (int) $h; ?>" preserveAspectRatio="none" role="img" aria-label="<?php esc_attr_e('Daily visits, engaged visits and the previous period. Hover a day for its numbers.', 'infinity'); ?>">
                <line x1="0" x2="<?php echo (int) $w; ?>" y1="<?php echo $h / 2; ?>" y2="<?php echo $h / 2; ?>" class="ov-grid"/>
                <polyline points="<?php echo esc_attr(infinity_overview_points($pv, $w, $h, $max)); ?>" fill="none" stroke="#a7aaad" stroke-width="1.5" stroke-dasharray="5 4" vector-effect="non-scaling-stroke"/>
                <polygon points="0,<?php echo (int) $h; ?> <?php echo esc_attr(infinity_overview_points(array_values($visits), $w, $h, $max)); ?> <?php echo (int) $w; ?>,<?php echo (int) $h; ?>" fill="#257de0" opacity=".10"/>
                <polyline points="<?php echo esc_attr(infinity_overview_points(array_values($visits), $w, $h, $max)); ?>" fill="none" stroke="#257de0" stroke-width="2.5" vector-effect="non-scaling-stroke" stroke-linejoin="round"/>
                <polyline points="<?php echo esc_attr(infinity_overview_points(array_values($engaged), $w, $h, $max)); ?>" fill="none" stroke="#f47230" stroke-width="2" vector-effect="non-scaling-stroke" stroke-linejoin="round"/>
            </svg>
            <div class="ov-hover">
                <?php foreach ($dates as $i => $d) :
                    $tip = date_i18n('D j M', strtotime($d)) . "\n"
                        . sprintf(__('Visits: %s', 'infinity'), number_format_i18n($visits[$d])) . "\n"
                        . sprintf(__('Engaged: %s', 'infinity'), number_format_i18n($engaged[$d])) . "\n"
                        . sprintf(__('Pageviews: %s', 'infinity'), number_format_i18n(isset($pageviews[$d]) ? $pageviews[$d] : 0)) . "\n"
                        . sprintf(__('Same day last period: %s', 'infinity'), number_format_i18n(isset($pv[$i]) ? $pv[$i] : 0));
                    ?>
                    <i data-tip="<?php echo esc_attr($tip); ?>"></i>
                <?php endforeach; ?>
            </div>
        </div>
    </div>
    <div class="aud-axis ov-xaxis">
        <span><?php echo esc_html(date_i18n('j M', strtotime(reset($dates)))); ?></span>
        <span><?php echo esc_html(date_i18n('j M', strtotime($dates[(int) floor(count($dates) / 2)]))); ?></span>
        <span><?php echo esc_html(date_i18n('j M', strtotime(end($dates)))); ?></span>
    </div>
    <?php
}

/**
 * The funnel's steps for a period: label, sessions, and what the step
 * means. Each step is a subset of the one before.
 */
function infinity_overview_funnel_steps($f) {
    return array(
        array(__('Arrived', 'infinity'), $f['visits'], __('Visits from outside the site.', 'infinity')),
        array(__('Engaged', 'infinity'), $f['engaged'], __('Saw 2+ pages, spent 10+ seconds active, or took an action.', 'infinity')),
        array(__('Went deep', 'infinity'), $f['deep'], __('Read an article to the end (75% scrolled, 30+ seconds) or saw 3+ pages.', 'infinity')),
        array(__('Converted', 'infinity'), $f['deep_conv'], __('…and then clicked through to a project or subscribed.', 'infinity')),
    );
}

/** The big funnel: bars scaled to visits, a tick where last period was. */
function infinity_overview_funnel($cur, $prev) {
    $steps  = infinity_overview_funnel_steps($cur);
    $psteps = infinity_overview_funnel_steps($prev);
    $base   = max(1, $cur['visits']);
    $pbase  = $prev['visits'];
    $colors = array('#257de0', '#2370cd', '#1757ac', '#008a17');
    echo '<ol class="ov-funnel">';
    foreach ($steps as $i => $st) {
        $share  = infinity_aud_pct($st[1], $base, 1);
        $pshare = $pbase ? infinity_aud_pct($psteps[$i][1], $pbase, 1) : null;
        if ($i > 0) {
            $before = $steps[$i - 1][1];
            echo '<li class="ov-step-gap"><span>↓ ' . esc_html(sprintf(
                /* translators: 1: percent continuing, 2: number of visits lost */
                __('%1$s%% continue · %2$s drop off', 'infinity'),
                number_format_i18n(infinity_aud_pct($st[1], $before), 0),
                number_format_i18n(max(0, $before - $st[1]))
            )) . '</span></li>';
        }
        $tip = $st[0] . ': ' . number_format_i18n($st[1]) . ' (' . $share . '% ' . __('of visits', 'infinity') . ')';
        if (null !== $pshare) {
            $tip .= "\n" . sprintf(__('Previous period: %s%%', 'infinity'), $pshare);
        }
        echo '<li class="ov-step" data-tip="' . esc_attr($tip) . '">';
        echo '<div class="ov-step-label"><strong>' . esc_html($st[0]) . '</strong><span>' . esc_html($st[2]) . '</span></div>';
        echo '<div class="ov-step-bar"><i style="width:' . esc_attr(max(0.4, $share)) . '%;background:' . esc_attr($colors[$i]) . '"></i>';
        if (null !== $pshare && $i > 0) {
            echo '<b class="ov-prev" style="left:' . esc_attr(min(100, $pshare)) . '%" title="' . esc_attr__('Previous period', 'infinity') . '"></b>';
        }
        echo '</div>';
        echo '<div class="ov-step-num"><strong>' . esc_html(number_format_i18n($st[1])) . '</strong>';
        echo '<span>' . ($i ? esc_html($share . '%') . ' ' : '');
        if ($i && null !== $pshare) {
            echo infinity_overview_delta_html(infinity_aud_delta($share, $pshare, true)); // phpcs:ignore WordPress.Security.EscapeOutput -- escaped in the helper
        } elseif (!$i) {
            echo infinity_overview_delta_html(infinity_aud_delta($st[1], $pbase)); // phpcs:ignore WordPress.Security.EscapeOutput
        }
        echo '</span></div>';
        echo '</li>';
    }
    echo '</ol>';
}

/** A two-step bar: share of $whole that did $part, with a label. */
function infinity_overview_meter($part, $whole, $color = '#257de0') {
    $pct = infinity_aud_pct($part, $whole, 1);
    return '<div class="ov-meter" data-tip="' . esc_attr(number_format_i18n($part) . ' / ' . number_format_i18n($whole)) . '"><i style="width:' . esc_attr(min(100, $pct)) . '%;background:' . esc_attr($color) . '"></i></div>';
}

/** "home_hero_demo" → "Home hero demo". */
function infinity_overview_placement_label($p) {
    if ('article_card' === $p) {
        return __('Project cards in articles', 'infinity');
    }
    if ('(link in text)' === $p) {
        return __('Links in posts and pages', 'infinity');
    }
    return ucfirst(str_replace(array('_', '-'), ' ', $p));
}

/* -------------------------------------------------------------------------
 * The page
 * ---------------------------------------------------------------------- */

function infinity_render_analytics_page() {
    if (!current_user_can('manage_options')) {
        return;
    }
    $days    = isset($_GET['days']) ? max(1, min(45, (int) $_GET['days'])) : 30;
    $refresh = !empty($_GET['refresh']);
    $report  = infinity_aud_report($days, $refresh);
    $cur     = $report['cur'];
    $prev    = $report['prev'];
    $f       = $cur['funnel'];
    $pf      = $prev['funnel'];
    $base    = admin_url('admin.php?page=infinity-analytics');
    $end     = strtotime(substr($report['at'], 0, 10));
    $chs     = infinity_aud_channels();
    $net     = function_exists('infinity_net_report') ? infinity_net_report($days, $refresh) : null;

    $s_visits  = infinity_overview_series($cur['fdaily'], 'v', $days, $end);
    $s_engaged = infinity_overview_series($cur['fdaily'], 'e', $days, $end);
    $s_conv    = infinity_overview_series($cur['fdaily'], 'c', $days, $end);
    $s_pv      = infinity_overview_series($cur['fdaily'], 'pv', $days, $end);
    $s_prev    = infinity_overview_series($prev['fdaily'], 'v', $days, $end - $days * DAY_IN_SECONDS);

    $tiles = array(
        array(__('Visits', 'infinity'), number_format_i18n($f['visits']), infinity_aud_delta($f['visits'], $pf['visits']), $s_visits, '#257de0',
            __('Sessions from outside the site: one browser tab’s visit, however many pages.', 'infinity')),
        array(__('Pageviews', 'infinity'), number_format_i18n($cur['views']), infinity_aud_delta($cur['views'], $prev['views']), $s_pv, '#257de0',
            $f['visits'] ? sprintf(__('%s pages per visit', 'infinity'), number_format_i18n($cur['page_depth'] / max(1, $cur['sessions']), 1)) : ''),
        array(__('Engaged', 'infinity'), infinity_aud_pct($f['engaged'], $f['visits']) . '%', $pf['visits'] ? infinity_aud_delta(infinity_aud_pct($f['engaged'], $f['visits']), infinity_aud_pct($pf['engaged'], $pf['visits']), true) : '', $s_engaged, '#f47230',
            sprintf(__('%s visits', 'infinity'), number_format_i18n($f['engaged']))),
        array(__('Went deep', 'infinity'), infinity_aud_pct($f['deep'], $f['visits']) . '%', $pf['visits'] ? infinity_aud_delta(infinity_aud_pct($f['deep'], $f['visits']), infinity_aud_pct($pf['deep'], $pf['visits']), true) : '', null, '',
            sprintf(__('%s read an article to the end', 'infinity'), number_format_i18n($f['read']))),
        array(__('Converted', 'infinity'), number_format_i18n($f['converted']), infinity_aud_delta($f['converted'], $pf['converted']), $s_conv, '#008a17',
            sprintf(__('%s%% of visits', 'infinity'), infinity_aud_pct($f['converted'], $f['visits'], 1))),
        array(__('Project click-throughs', 'infinity'), number_format_i18n($f['project']), infinity_aud_delta($f['project'], $pf['project']), null, '',
            $f['wishlist'] ? sprintf(__('%s to Steam', 'infinity'), number_format_i18n($f['wishlist'])) : __('visits that clicked to a project', 'infinity')),
        array(__('Newsletter signups', 'infinity'), number_format_i18n($f['signup']), infinity_aud_delta($f['signup'], $pf['signup']), null, '',
            $cur['newsletter']['saw'] ? sprintf(__('%s%% of visits that saw the form', 'infinity'), infinity_aud_pct($cur['newsletter']['saw_signup'], $cur['newsletter']['saw'], 1)) : ''),
    );

    $best = null;
    foreach ($cur['funnel_ch'] as $k => $row) {
        if ($row['visits'] >= 20 && (!$best || $row['converted'] / $row['visits'] > $best[1])) {
            $best = array($k, $row['converted'] / $row['visits']);
        }
    }
    ?>
    <div class="wrap aud ov">
        <h1><?php esc_html_e('Analytics', 'infinity'); ?></h1>
        <p class="aud-lede"><?php esc_html_e('How many people came, how far they got, and where they went next. Changes are against the period before. Visits from your own logged-in browser count too, unless you browse in a private window.', 'infinity'); ?></p>

        <div class="aud-bar">
            <?php foreach (array(7, 14, 30, 45) as $opt) : ?>
                <a class="button<?php echo $days === $opt ? ' button-primary' : ''; ?>" href="<?php echo esc_url(add_query_arg('days', $opt, $base)); ?>"><?php printf(esc_html__('%d days', 'infinity'), (int) $opt); ?></a>
            <?php endforeach; ?>
            <span class="aud-note">
                <?php printf(esc_html__('Updated %s', 'infinity'), esc_html(mysql2date(get_option('time_format'), $report['at']))); ?>
                · <a href="<?php echo esc_url(add_query_arg(array('days' => $days, 'refresh' => 1), $base)); ?>"><?php esc_html_e('Refresh', 'infinity'); ?></a>
            </span>
            <span class="ov-more">
                <?php esc_html_e('More detail:', 'infinity'); ?>
                <a href="<?php echo esc_url(admin_url('admin.php?page=infinity-audience&days=' . $days)); ?>"><?php esc_html_e('Audience & Journeys', 'infinity'); ?></a> ·
                <a href="<?php echo esc_url(admin_url('admin.php?page=infinity-seo-health')); ?>"><?php esc_html_e('Search & SEO', 'infinity'); ?></a> ·
                <a href="<?php echo esc_url(admin_url('admin.php?page=infinity-rum')); ?>"><?php esc_html_e('Site & Speed', 'infinity'); ?></a>
            </span>
        </div>

        <?php infinity_aud_styles(); infinity_overview_styles(); if (function_exists('infinity_net_styles')) { infinity_net_styles(); } ?>

        <div class="aud-panel ov-trend">
            <h2><?php esc_html_e('Daily trend', 'infinity'); ?></h2>
            <?php if ($net) : ?>
                <p class="aud-help">
                    <?php esc_html_e('All four sites, from their Google Analytics properties. Today is still filling in. Switch the measure with the buttons; hover a day for every site’s numbers.', 'infinity'); ?>
                    <span class="aud-note"><?php printf(esc_html__('Google data from %s', 'infinity'), esc_html(mysql2date(get_option('time_format'), $net['at']))); ?></span>
                </p>
                <?php infinity_net_trend_chart($net); ?>
                <?php infinity_net_site_cards($net); ?>
            <?php else : ?>
                <p class="aud-help"><?php esc_html_e('Visits to this site per day, the engaged ones among them, and the period before drawn dashed behind for comparison. Hover a day for its numbers.', 'infinity'); ?></p>
                <?php infinity_overview_traffic_chart($s_visits, $s_engaged, $s_prev, $s_pv); ?>
                <?php if (function_exists('infinity_net_setup_help')) { infinity_net_setup_help(); } ?>
            <?php endif; ?>
        </div>

        <h2 class="ov-section"><?php printf(esc_html__('%s in detail', 'infinity'), esc_html(preg_replace('/^www\\./', '', (string) wp_parse_url(home_url(), PHP_URL_HOST)))); ?></h2>
        <p class="aud-lede"><?php esc_html_e('From this site’s own visit tracking, which also follows each visit through the funnel. Its counts differ a little from Google Analytics: it counts visitors who block Google, and the two define a session differently.', 'infinity'); ?></p>

        <div class="ov-tiles">
            <?php foreach ($tiles as $t) : ?>
                <div class="aud-card ov-tile">
                    <h3><?php echo esc_html($t[0]); ?></h3>
                    <div class="v"><?php echo esc_html($t[1]); ?> <small><?php echo infinity_overview_delta_html($t[2]); // phpcs:ignore WordPress.Security.EscapeOutput ?></small></div>
                    <?php if ($t[3]) { echo infinity_overview_sparkline($t[3], $t[4]); } // phpcs:ignore WordPress.Security.EscapeOutput ?>
                    <div class="d"><?php echo esc_html($t[5]); ?></div>
                </div>
            <?php endforeach; ?>
        </div>

        <?php if (!$f['visits']) : ?>
            <div class="aud-panel"><p class="aud-help"><?php esc_html_e('No visits recorded in this period yet. Numbers appear here as soon as visitors load pages with the theme active.', 'infinity'); ?></p></div>
        <?php endif; ?>

        <?php if ($net) : ?>
        <div class="aud-panel">
            <h2><?php esc_html_e('Traffic', 'infinity'); ?></h2>
            <p class="aud-help"><?php esc_html_e('Visits per day, the engaged ones among them, and the period before drawn dashed behind for comparison. Hover a day for its numbers.', 'infinity'); ?></p>
            <?php infinity_overview_traffic_chart($s_visits, $s_engaged, $s_prev, $s_pv); ?>
        </div>
        <?php endif; ?>

        <div class="aud-cols">
            <div class="aud-panel">
                <h2><?php esc_html_e('The funnel', 'infinity'); ?></h2>
                <p class="aud-help"><?php esc_html_e('Each step counts the visits that also passed the step above. Bars are shares of all visits; the dark tick marks where the step was last period.', 'infinity'); ?></p>
                <?php infinity_overview_funnel($f, $pf); ?>
                <p class="ov-foot">
                    <?php
                    printf(
                        /* translators: 1: conversions, 2: percent of visits, 3: project clicks, 4: signups */
                        esc_html__('%1$s visits converted in all (%2$s%%): %3$s clicked through to a project and %4$s subscribed.', 'infinity'),
                        esc_html(number_format_i18n($f['converted'])),
                        esc_html(infinity_aud_pct($f['converted'], $f['visits'], 1)),
                        esc_html(number_format_i18n($f['project'])),
                        esc_html(number_format_i18n($f['signup']))
                    );
                    if ($f['converted'] > $f['deep_conv']) {
                        echo ' ' . esc_html(sprintf(__('%s of them converted without going deep first, usually straight from the homepage or a project page.', 'infinity'), number_format_i18n($f['converted'] - $f['deep_conv'])));
                    }
                    ?>
                </p>
            </div>

            <div class="aud-panel">
                <h2><?php esc_html_e('Funnel by channel', 'infinity'); ?></h2>
                <p class="aud-help">
                    <?php esc_html_e('Where visitors came from, and how far each group got.', 'infinity'); ?>
                    <?php if ($best) : ?>
                        <?php printf(esc_html__('%s visitors convert best.', 'infinity'), '<strong>' . esc_html($chs[$best[0]][0]) . '</strong>'); ?>
                    <?php endif; ?>
                </p>
                <?php if ($cur['funnel_ch']) : ?>
                <div class="aud-legend ov-key">
                    <span><i style="background:#257de0;opacity:.25"></i><?php esc_html_e('arrived', 'infinity'); ?></span>
                    <span><i style="background:#257de0;opacity:.5"></i><?php esc_html_e('engaged', 'infinity'); ?></span>
                    <span><i style="background:#257de0;opacity:.8"></i><?php esc_html_e('went deep', 'infinity'); ?></span>
                    <span><i style="background:#1d2327"></i><?php esc_html_e('converted', 'infinity'); ?></span>
                </div>
                <table class="widefat striped aud-t ov-cht">
                    <thead><tr>
                        <th><?php esc_html_e('Channel', 'infinity'); ?></th>
                        <th class="num"><?php esc_html_e('Visits', 'infinity'); ?></th>
                        <th><?php esc_html_e('Arrived → engaged → deep → converted', 'infinity'); ?></th>
                        <th class="num"><?php esc_html_e('Converted', 'infinity'); ?></th>
                    </tr></thead>
                    <tbody>
                    <?php foreach ($cur['funnel_ch'] as $k => $row) :
                        $c   = isset($chs[$k]) ? $chs[$k] : array($k, '#8c8f94');
                        $pv  = isset($prev['funnel_ch'][$k]) ? $prev['funnel_ch'][$k]['visits'] : 0;
                        $tip = $c[0] . "\n"
                            . sprintf(__('Engaged: %s%%', 'infinity'), infinity_aud_pct($row['engaged'], $row['visits'])) . "\n"
                            . sprintf(__('Went deep: %s%%', 'infinity'), infinity_aud_pct($row['deep'], $row['visits'])) . "\n"
                            . sprintf(__('Converted: %s%%', 'infinity'), infinity_aud_pct($row['converted'], $row['visits'], 1));
                        ?>
                        <tr>
                            <td><span class="aud-sw" style="background:<?php echo esc_attr($c[1]); ?>"></span><?php echo esc_html($c[0]); ?></td>
                            <td class="num"><?php echo esc_html(number_format_i18n($row['visits'])); ?> <span class="aud-sub"><?php echo infinity_overview_delta_html(infinity_aud_delta($row['visits'], $pv)); // phpcs:ignore WordPress.Security.EscapeOutput ?></span></td>
                            <td>
                                <div class="ov-mini" data-tip="<?php echo esc_attr($tip); ?>">
                                    <i style="width:100%;background:<?php echo esc_attr($c[1]); ?>;opacity:.25"></i>
                                    <i style="width:<?php echo esc_attr(infinity_aud_pct($row['engaged'], $row['visits'], 1)); ?>%;background:<?php echo esc_attr($c[1]); ?>;opacity:.5"></i>
                                    <i style="width:<?php echo esc_attr(infinity_aud_pct($row['deep'], $row['visits'], 1)); ?>%;background:<?php echo esc_attr($c[1]); ?>;opacity:.8"></i>
                                    <i style="width:<?php echo esc_attr(max($row['converted'] ? 1 : 0, infinity_aud_pct($row['converted'], $row['visits'], 1))); ?>%;background:#1d2327"></i>
                                </div>
                            </td>
                            <td class="num"><strong><?php echo esc_html(infinity_aud_pct($row['converted'], $row['visits'], 1)); ?>%</strong> <span class="aud-sub"><?php echo esc_html(number_format_i18n($row['converted'])); ?></span></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
                <?php endif; ?>
            </div>
        </div>

        <div class="aud-panel">
            <h2><?php esc_html_e('Project funnel', 'infinity'); ?></h2>
            <p class="aud-help"><?php esc_html_e('For each project: visits that saw one of its blocks (a card, hero or call to action at least partly on screen), and visits that clicked through. Clicks from links inside posts count even without a block.', 'infinity'); ?></p>
            <div class="ov-projects">
                <?php foreach (infinity_aud_projects() as $pk => $pname) :
                    $p  = isset($cur['projects'][$pk]) ? $cur['projects'][$pk] + array('saw' => 0, 'saw_click' => 0, 'clicked' => 0, 'clicks' => 0, 'wish' => 0) : array('saw' => 0, 'saw_click' => 0, 'clicked' => 0, 'clicks' => 0, 'wish' => 0);
                    $pp = isset($prev['projects'][$pk]['clicked']) ? $prev['projects'][$pk]['clicked'] : 0;
                    ?>
                    <div class="ov-project">
                        <h3><?php echo esc_html($pname); ?></h3>
                        <div class="ov-pnum"><strong><?php echo esc_html(number_format_i18n($p['clicked'])); ?></strong> <?php esc_html_e('visits clicked through', 'infinity'); ?> <?php echo infinity_overview_delta_html(infinity_aud_delta($p['clicked'], $pp)); // phpcs:ignore WordPress.Security.EscapeOutput ?></div>
                        <?php if ($p['saw']) : ?>
                            <div class="ov-prow"><span><?php esc_html_e('Saw a block', 'infinity'); ?></span><?php echo infinity_overview_meter($p['saw'], max(1, $f['visits']), '#9dc8f7'); // phpcs:ignore WordPress.Security.EscapeOutput ?><b><?php echo esc_html(number_format_i18n($p['saw'])); ?></b></div>
                            <div class="ov-prow"><span><?php esc_html_e('…then clicked', 'infinity'); ?></span><?php echo infinity_overview_meter($p['saw_click'], $p['saw'], '#257de0'); // phpcs:ignore WordPress.Security.EscapeOutput ?><b><?php echo esc_html(infinity_aud_pct($p['saw_click'], $p['saw'], 1)); ?>%</b></div>
                        <?php else : ?>
                            <p class="aud-sub"><?php esc_html_e('Block views are recorded from this version on.', 'infinity'); ?></p>
                        <?php endif; ?>
                        <p class="aud-sub">
                            <?php printf(esc_html(_n('%s click in all', '%s clicks in all', $p['clicks'], 'infinity')), esc_html(number_format_i18n($p['clicks']))); ?>
                            <?php if ('etu' === $pk && $p['wish']) : ?>
                                · <?php printf(esc_html__('%s visits went to Steam', 'infinity'), esc_html(number_format_i18n($p['wish']))); ?>
                            <?php endif; ?>
                        </p>
                    </div>
                <?php endforeach; ?>
            </div>
            <?php if ($cur['placements']) :
                $pmax = max(1, max(array_column($cur['placements'], 'clicks')));
                $pcol = array('etu' => '#6a4ce2', 'parkers' => '#257de0', 'landscaping' => '#008a17');
                ?>
                <h3><?php esc_html_e('Where the clicks come from', 'infinity'); ?></h3>
                <div class="aud-legend">
                    <?php foreach (infinity_aud_projects() as $pk => $pname) : ?>
                        <span><i style="background:<?php echo esc_attr($pcol[$pk]); ?>"></i><?php echo esc_html($pname); ?></span>
                    <?php endforeach; ?>
                </div>
                <div class="ov-bars">
                    <?php foreach ($cur['placements'] as $place => $row) :
                        $tip = infinity_overview_placement_label($place);
                        foreach ($row['p'] as $pk => $n) {
                            $tip .= "\n" . (isset(infinity_aud_projects()[$pk]) ? infinity_aud_projects()[$pk] : $pk) . ': ' . number_format_i18n($n);
                        }
                        ?>
                        <div class="ov-bar" data-tip="<?php echo esc_attr($tip); ?>">
                            <span><?php echo esc_html(infinity_overview_placement_label($place)); ?></span>
                            <div class="ov-bar-track"><div class="ov-bar-fill" style="width:<?php echo esc_attr(round(100 * $row['clicks'] / $pmax, 1)); ?>%">
                                <?php foreach ($row['p'] as $pk => $n) : ?>
                                    <i style="flex-grow:<?php echo (int) $n; ?>;background:<?php echo esc_attr(isset($pcol[$pk]) ? $pcol[$pk] : '#8c8f94'); ?>"></i>
                                <?php endforeach; ?>
                            </div></div>
                            <b><?php echo esc_html(number_format_i18n($row['clicks'])); ?></b>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>

        <div class="aud-cols">
            <div class="aud-panel">
                <h2><?php esc_html_e('Newsletter', 'infinity'); ?></h2>
                <?php
                $nl       = $cur['newsletter'];
                $pnl      = $prev['newsletter'];
                $counts   = wp_count_posts('inf_subscriber');
                $list     = isset($counts->publish) ? (int) $counts->publish : 0;
                $pending  = isset($counts->pending) ? (int) $counts->pending : 0;
                $new_subs = (int) (new WP_Query(array(
                    'post_type' => 'inf_subscriber', 'post_status' => 'publish', 'fields' => 'ids', 'posts_per_page' => 1, 'no_found_rows' => false,
                    'date_query' => array(array('after' => date('Y-m-d H:i:s', strtotime($report['at']) - $days * DAY_IN_SECONDS), 'inclusive' => true)),
                )))->found_posts;
                ?>
                <div class="ov-nl">
                    <div><strong><?php echo esc_html(number_format_i18n($list)); ?></strong><span><?php esc_html_e('confirmed subscribers', 'infinity'); ?></span></div>
                    <div><strong>+<?php echo esc_html(number_format_i18n($new_subs)); ?></strong><span><?php printf(esc_html__('joined in %d days', 'infinity'), (int) $days); ?></span></div>
                    <?php if ($pending) : ?><div><strong><?php echo esc_html(number_format_i18n($pending)); ?></strong><span><?php esc_html_e('waiting to confirm', 'infinity'); ?></span></div><?php endif; ?>
                </div>
                <div class="ov-prow"><span><?php esc_html_e('Saw the signup form', 'infinity'); ?></span><?php echo infinity_overview_meter($nl['saw'], max(1, $f['visits']), '#9dc8f7'); // phpcs:ignore WordPress.Security.EscapeOutput ?><b><?php echo esc_html(number_format_i18n($nl['saw'])); ?></b></div>
                <div class="ov-prow"><span><?php esc_html_e('…and signed up', 'infinity'); ?></span><?php echo infinity_overview_meter($nl['saw_signup'], max(1, $nl['saw']), '#008a17'); // phpcs:ignore WordPress.Security.EscapeOutput ?><b><?php echo esc_html(infinity_aud_pct($nl['saw_signup'], $nl['saw'], 1)); ?>%</b></div>
                <p class="aud-sub">
                    <?php printf(esc_html__('Last period: %1$s saw it, %2$s%% signed up.', 'infinity'), esc_html(number_format_i18n($pnl['saw'])), esc_html(infinity_aud_pct($pnl['saw_signup'], $pnl['saw'], 1))); ?>
                </p>
                <?php if ($cur['signup_src']) : ?>
                    <h3><?php esc_html_e('Signups by form', 'infinity'); ?></h3>
                    <table class="widefat striped aud-t">
                        <tbody>
                        <?php foreach (array_slice($cur['signup_src'], 0, 6, true) as $src => $n) : ?>
                            <tr><td><?php echo esc_html(infinity_overview_placement_label($src)); ?></td><td class="num"><?php echo esc_html(number_format_i18n($n)); ?></td></tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                <?php endif; ?>
            </div>

            <div class="aud-panel">
                <h2><?php esc_html_e('Landing pages that convert', 'infinity'); ?></h2>
                <p class="aud-help"><?php esc_html_e('The pages visits start on, with how many went on to click through to a project or subscribe.', 'infinity'); ?></p>
                <?php
                $land = array_filter($cur['landing'], function ($l) {
                    return $l['sessions'] >= 3;
                });
                $land = array_slice($land, 0, 10, true);
                $cmax = 0;
                foreach ($land as $l) {
                    $cmax = max($cmax, infinity_aud_pct(isset($l['conv']) ? $l['conv'] : 0, $l['sessions'], 1));
                }
                ?>
                <?php if ($land) : ?>
                <table class="widefat striped aud-t">
                    <thead><tr>
                        <th><?php esc_html_e('Landing page', 'infinity'); ?></th>
                        <th class="num"><?php esc_html_e('Visits', 'infinity'); ?></th>
                        <th class="num"><?php esc_html_e('Engaged', 'infinity'); ?></th>
                        <th><?php esc_html_e('Converted', 'infinity'); ?></th>
                    </tr></thead>
                    <tbody>
                    <?php foreach ($land as $path => $l) :
                        $conv = isset($l['conv']) ? $l['conv'] : 0;
                        $rate = infinity_aud_pct($conv, $l['sessions'], 1);
                        ?>
                        <tr>
                            <td><?php infinity_aud_page_cell($path); ?></td>
                            <td class="num"><?php echo esc_html(number_format_i18n($l['sessions'])); ?></td>
                            <td class="num"><?php echo esc_html(infinity_aud_pct($l['engaged'], $l['sessions'])); ?>%</td>
                            <td><div class="ov-inline"><div class="ov-meter" data-tip="<?php echo esc_attr(number_format_i18n($conv) . ' / ' . number_format_i18n($l['sessions'])); ?>"><i style="width:<?php echo esc_attr($cmax ? round(100 * $rate / $cmax, 1) : 0); ?>%;background:#008a17"></i></div><b><?php echo esc_html($rate); ?>%</b></div></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
                <?php else : ?>
                    <p class="aud-sub"><?php esc_html_e('Not enough visits yet.', 'infinity'); ?></p>
                <?php endif; ?>
            </div>
        </div>

        <?php infinity_overview_members_panel($days); ?>
    </div>
    <?php
    infinity_aud_tooltip_script();
}

/**
 * The older member numbers (simulation sessions, accounts, paid
 * subscriptions), shown only when there is something to show.
 */
function infinity_overview_members_panel($days) {
    if (!function_exists('infinity_get_analytics_dashboard')) {
        return;
    }
    $a    = infinity_get_analytics_dashboard($days);
    $subs = isset($a['subscriptions']) && is_array($a['subscriptions']) ? $a['subscriptions'] : array();
    if (!$a['simulations']['totalSessions'] && !$a['users']['premium'] && !$a['users']['newInRange']) {
        return;
    }
    ?>
    <div class="aud-panel">
        <h2><?php esc_html_e('Members & simulations', 'infinity'); ?></h2>
        <p class="aud-help"><?php esc_html_e('Accounts on this site and simulation sessions played by logged-in members.', 'infinity'); ?></p>
        <div class="aud-cards">
            <?php
            $cards = array(
                array(__('Simulation sessions', 'infinity'), number_format_i18n($a['simulations']['totalSessions'])),
                array(__('Players', 'infinity'), number_format_i18n($a['simulations']['uniqueUsers'])),
                array(__('Avg. session', 'infinity'), infinity_aud_duration($a['simulations']['avgDuration'])),
                array(__('New accounts', 'infinity'), number_format_i18n($a['users']['newInRange'])),
                array(__('Premium members', 'infinity'), number_format_i18n($a['users']['premium']) . ' / ' . number_format_i18n($a['users']['total'])),
                array(__('Monthly revenue', 'infinity'), '$' . number_format_i18n(isset($subs['monthly_revenue']) ? $subs['monthly_revenue'] : 0, 2)),
            );
            foreach ($cards as $c) :
                ?>
                <div class="aud-card"><h3><?php echo esc_html($c[0]); ?></h3><div class="v"><?php echo esc_html($c[1]); ?></div></div>
            <?php endforeach; ?>
        </div>
        <?php if ($a['topSimulations']) :
            $smax = max(1, max(array_map(function ($s) {
                return (int) $s->play_count;
            }, $a['topSimulations'])));
            ?>
            <h3><?php esc_html_e('Most played', 'infinity'); ?></h3>
            <div class="ov-bars">
                <?php foreach ($a['topSimulations'] as $sim) : ?>
                    <div class="ov-bar" data-tip="<?php echo esc_attr(sprintf(__('%1$s plays by %2$s players, %3$s on average', 'infinity'), number_format_i18n($sim->play_count), number_format_i18n($sim->unique_users), infinity_aud_duration($sim->avg_duration))); ?>">
                        <span><a href="<?php echo esc_url($sim->permalink); ?>"><?php echo esc_html($sim->title); ?></a></span>
                        <div class="ov-bar-track"><div class="ov-bar-fill" style="width:<?php echo esc_attr(round(100 * $sim->play_count / $smax, 1)); ?>%"><i style="flex-grow:1;background:#257de0"></i></div></div>
                        <b><?php echo esc_html(number_format_i18n($sim->play_count)); ?></b>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </div>
    <?php
}

function infinity_overview_styles() {
    ?>
    <style>
        .ov-section{font-size:18px;margin:26px 0 0}
        .ov-key{font-size:12px;color:var(--ink2)}
        .ov .aud-cols>*{min-width:0}
        .ov .aud-panel{overflow-x:auto}
        .ov-step-num span{white-space:nowrap}
        .ov-more{margin-left:auto;color:var(--ink2)}
        .ov-tiles{display:grid;grid-template-columns:repeat(auto-fit,minmax(140px,1fr));gap:12px;margin:16px 0}
        .ov-tile .v small{font-size:12px;font-weight:500;margin-left:4px}
        .ov-spark{display:block;width:100%;height:30px;margin:6px 0 2px}
        .ov-up{color:#00801b}.ov-down{color:#b32d2e}.ov-flat{color:var(--ink2)}
        .ov-dash{display:inline-block;width:14px;height:0!important;border-top:2px dashed #a7aaad;border-radius:0!important;vertical-align:3px!important}
        .ov-chart{display:flex;gap:8px;height:220px}
        .ov-yaxis{display:flex;flex-direction:column;justify-content:space-between;font-size:11px;color:var(--ink2);text-align:right;min-width:30px;padding-bottom:0}
        .ov-plot{position:relative;flex:1;border-bottom:1px solid var(--line)}
        .ov-plot svg{position:absolute;inset:0;width:100%;height:100%;overflow:visible}
        .ov-grid{stroke:#f0f0f1;stroke-width:1;vector-effect:non-scaling-stroke}
        .ov-hover{position:absolute;inset:0;display:flex}
        .ov-hover i{flex:1}
        .ov-hover i:hover{background:rgba(37,125,224,.08)}
        .ov-xaxis{margin-left:38px}
        .ov-funnel{list-style:none;margin:10px 0 0;padding:0}
        .ov-step{display:grid;grid-template-columns:minmax(150px,30%) 1fr 92px;gap:12px;align-items:center;margin:0}
        .ov-step-label strong{display:block;font-size:14px}
        .ov-step-label span{display:block;color:var(--ink2);font-size:12px;line-height:1.35}
        .ov-step-bar{position:relative;background:#f0f0f1;border-radius:4px;height:30px}
        .ov-step-bar i{display:block;height:100%;border-radius:4px}
        .ov-prev{position:absolute;top:-3px;bottom:-3px;width:2px;background:#1d2327;margin-left:-1px}
        .ov-step-num{text-align:right;font-variant-numeric:tabular-nums}
        .ov-step-num strong{display:block;font-size:17px}
        .ov-step-num>span{font-size:12px;color:var(--ink2)}
        .ov-step-gap{color:var(--ink2);font-size:12px;padding:5px 0 5px calc(min(30%,9999px) + 12px)}
        .ov-step-gap span{display:inline-block}
        .ov-foot{color:var(--ink2);margin-top:14px;line-height:1.5}
        .ov-mini{position:relative;height:14px;background:#f6f7f7;border-radius:3px;min-width:140px}
        .ov-mini i{position:absolute;left:0;top:0;bottom:0;border-radius:3px}
        .ov-projects{display:grid;grid-template-columns:repeat(auto-fit,minmax(240px,1fr));gap:16px;margin-top:8px}
        .ov-project{border:1px solid var(--line);border-radius:6px;padding:4px 14px 10px}
        .ov-project h3{font-size:14px;margin:10px 0 6px}
        .ov-pnum{margin:0 0 8px}
        .ov-pnum strong{font-size:22px;margin-right:4px}
        .ov-prow{display:grid;grid-template-columns:130px 1fr 56px;gap:8px;align-items:center;margin:6px 0;font-size:13px}
        .ov-prow b{text-align:right;font-variant-numeric:tabular-nums}
        .ov-meter{background:#f0f0f1;border-radius:4px;height:12px;overflow:hidden;min-width:60px;flex:1}
        .ov-meter i{display:block;height:100%;border-radius:4px}
        .ov-inline{display:flex;gap:8px;align-items:center}
        .ov-inline b{min-width:44px;text-align:right;font-variant-numeric:tabular-nums}
        .ov-bars{margin-top:6px}
        .ov-bar{display:grid;grid-template-columns:minmax(140px,24%) 1fr 56px;gap:10px;align-items:center;padding:4px 0}
        .ov-bar>span{overflow:hidden;text-overflow:ellipsis;white-space:nowrap}
        .ov-bar b{text-align:right;font-variant-numeric:tabular-nums}
        .ov-bar-track{height:14px}
        .ov-bar-fill{display:flex;gap:2px;height:100%;min-width:3px}
        .ov-bar-fill i{display:block;height:100%}
        .ov-bar-fill i:first-child{border-radius:3px 0 0 3px}.ov-bar-fill i:last-child{border-radius:0 3px 3px 0}.ov-bar-fill i:only-child{border-radius:3px}
        .ov-nl{display:flex;gap:28px;margin:6px 0 12px;flex-wrap:wrap}
        .ov-nl strong{display:block;font-size:22px}
        .ov-nl span{color:var(--ink2);font-size:12px}
        @media (max-width:782px){.ov-step{grid-template-columns:1fr 70px}.ov-step-bar{grid-column:1/-1;grid-row:2}.ov-step-gap{padding-left:0}.ov-more{margin-left:0}}
    </style>
    <?php
}

/* -------------------------------------------------------------------------
 * WordPress Dashboard widget
 * ---------------------------------------------------------------------- */

function infinity_overview_register_widget() {
    if (!current_user_can('manage_options') || !function_exists('infinity_aud_report')) {
        return;
    }
    wp_add_dashboard_widget('infinity_traffic_funnel', __('Traffic & funnel, last 7 days', 'infinity'), 'infinity_overview_render_widget');

    // First in the left column, where it is seen without scrolling
    global $wp_meta_boxes;
    $normal = isset($wp_meta_boxes['dashboard']['normal']['core']) ? $wp_meta_boxes['dashboard']['normal']['core'] : array();
    if (isset($normal['infinity_traffic_funnel'])) {
        $mine = array('infinity_traffic_funnel' => $normal['infinity_traffic_funnel']);
        $wp_meta_boxes['dashboard']['normal']['core'] = $mine + $normal;
    }
}
add_action('wp_dashboard_setup', 'infinity_overview_register_widget');

function infinity_overview_render_widget() {
    $report = infinity_aud_report(7);
    $cur    = $report['cur'];
    $prev   = $report['prev'];
    $f      = $cur['funnel'];
    $pf     = $prev['funnel'];
    $end    = strtotime(substr($report['at'], 0, 10));
    $series = infinity_overview_series($cur['fdaily'], 'v', 7, $end);
    $chs    = infinity_aud_channels();
    $steps  = infinity_overview_funnel_steps($f);
    $base   = max(1, $f['visits']);
    $top    = $cur['funnel_ch'] ? array_key_first($cur['funnel_ch']) : '';
    ?>
    <style>
        .ovw-top{display:flex;gap:16px;align-items:flex-end;margin-bottom:10px}
        .ovw-top div{flex:1}
        .ovw-num{font-size:26px;font-weight:600;line-height:1.1}
        .ovw-num small{font-size:12px;font-weight:500;margin-left:4px}
        .ovw-sub{color:#646970;font-size:12px}
        .ovw-spark{width:140px;height:40px;flex:none!important}
        .ovw-spark .ov-spark{display:block;width:100%;height:40px}
        .ovw-row{display:grid;grid-template-columns:86px 1fr 70px;gap:8px;align-items:center;margin:5px 0;font-size:13px}
        .ovw-row b{text-align:right;font-variant-numeric:tabular-nums}
        .ovw-bar{background:#f0f0f1;border-radius:3px;height:12px;overflow:hidden}
        .ovw-bar i{display:block;height:100%;border-radius:3px}
        .ovw-mix{display:flex;gap:2px;height:8px;margin:10px 0 4px}
        .ovw-mix i{display:block;height:100%;min-width:2px}
        .ovw-mix i:first-child{border-radius:3px 0 0 3px}.ovw-mix i:last-child{border-radius:0 3px 3px 0}
        .ovw-up{color:#00801b}.ovw-down{color:#b32d2e}
        #infinity_traffic_funnel .ovw-h{font-size:13px;font-weight:600;margin:16px 0 4px}
        .ovw-site{display:grid;grid-template-columns:1fr 80px 92px;gap:8px;align-items:center;font-size:13px;padding:3px 0;border-top:1px solid #f0f0f1}
        .ovw-site i{display:inline-block;width:9px;height:9px;border-radius:2px;margin-right:6px}
        .ovw-site b{text-align:right;font-variant-numeric:tabular-nums;white-space:nowrap}
        .ovw-site em{grid-column:2/4;text-align:right}
        .ovw-sitespark .ov-spark{display:block;width:80px;height:20px}
        .ovw-foot{margin:10px 0 0;display:flex;justify-content:space-between;flex-wrap:wrap;gap:6px}
    </style>
    <div class="ovw-top">
        <div>
            <div class="ovw-num"><?php echo esc_html(number_format_i18n($f['visits'])); ?>
                <small><?php echo wp_kses(str_replace(array('ov-up', 'ov-down', 'ov-flat'), array('ovw-up', 'ovw-down', 'ovw-sub'), infinity_overview_delta_html(infinity_aud_delta($f['visits'], $pf['visits']))), array('span' => array('class' => true))); ?></small>
            </div>
            <div class="ovw-sub"><?php printf(esc_html__('visits · %s pageviews · %s conversions in all', 'infinity'), esc_html(number_format_i18n($cur['views'])), esc_html(number_format_i18n($f['converted']))); ?></div>
        </div>
        <div class="ovw-spark"><?php echo infinity_overview_sparkline($series); // phpcs:ignore WordPress.Security.EscapeOutput ?></div>
    </div>
    <?php
    $colors = array('#257de0', '#2370cd', '#1757ac', '#008a17');
    foreach ($steps as $i => $st) :
        $share = infinity_aud_pct($st[1], $base, 1);
        ?>
        <div class="ovw-row" title="<?php echo esc_attr($st[2]); ?>">
            <span><?php echo esc_html($st[0]); ?></span>
            <div class="ovw-bar"><i style="width:<?php echo esc_attr(max(0.5, $share)); ?>%;background:<?php echo esc_attr($colors[$i]); ?>"></i></div>
            <b><?php echo esc_html(number_format_i18n($st[1])); ?><?php echo $i ? ' <span class="ovw-sub">' . esc_html($share . '%') . '</span>' : ''; ?></b>
        </div>
    <?php endforeach; ?>
    <?php if ($cur['funnel_ch']) : ?>
        <div class="ovw-mix" title="<?php esc_attr_e('Visits by channel', 'infinity'); ?>">
            <?php foreach ($cur['funnel_ch'] as $k => $row) :
                $c = isset($chs[$k]) ? $chs[$k] : array($k, '#8c8f94');
                ?>
                <i style="flex-grow:<?php echo (int) $row['visits']; ?>;background:<?php echo esc_attr($c[1]); ?>" title="<?php echo esc_attr($c[0] . ': ' . number_format_i18n($row['visits'])); ?>"></i>
            <?php endforeach; ?>
        </div>
        <div class="ovw-sub">
            <?php printf(esc_html__('Most visits from %1$s (%2$s%%) · %3$s project click-throughs · %4$s signups', 'infinity'),
                esc_html(isset($chs[$top]) ? $chs[$top][0] : $top),
                esc_html(infinity_aud_pct($cur['funnel_ch'][$top]['visits'], $base)),
                esc_html(number_format_i18n($f['project'])),
                esc_html(number_format_i18n($f['signup']))); ?>
        </div>
    <?php endif; ?>
    <?php
    $net = function_exists('infinity_net_report') ? infinity_net_report(7) : null;
    if ($net) :
        ?>
        <h3 class="ovw-h"><?php esc_html_e('All your sites, sessions', 'infinity'); ?></h3>
        <?php foreach (infinity_net_sites() as $key => $site) :
            $r = isset($net['sites'][$key]) ? $net['sites'][$key] : null;
            ?>
            <div class="ovw-site">
                <span><i style="background:<?php echo esc_attr($site['color']); ?>"></i><?php echo esc_html($site['name']); ?></span>
                <?php if (!$r || $r['error']) : ?>
                    <em class="ovw-sub" title="<?php echo esc_attr($r ? $r['error'] : ''); ?>"><?php esc_html_e('unavailable', 'infinity'); ?></em>
                <?php else :
                    $series = array();
                    foreach ($net['dates'] as $d) {
                        $series[$d] = isset($r['daily'][$d]['sessions']) ? $r['daily'][$d]['sessions'] : 0;
                    }
                    ?>
                    <span class="ovw-sitespark"><?php echo infinity_overview_sparkline($series, $site['color']); // phpcs:ignore WordPress.Security.EscapeOutput ?></span>
                    <b><?php echo esc_html(number_format_i18n($r['cur']['sessions'])); ?> <?php echo wp_kses(str_replace(array('ov-up', 'ov-down', 'ov-flat'), array('ovw-up', 'ovw-down', 'ovw-sub'), infinity_overview_delta_html(infinity_aud_delta($r['cur']['sessions'], $r['prev']['sessions']))), array('span' => array('class' => true))); ?></b>
                <?php endif; ?>
            </div>
        <?php endforeach; ?>
    <?php endif; ?>
    <p class="ovw-foot">
        <a class="button button-primary" href="<?php echo esc_url(admin_url('admin.php?page=infinity-analytics&days=7')); ?>"><?php esc_html_e('Open Analytics', 'infinity'); ?></a>
        <a href="<?php echo esc_url(admin_url('admin.php?page=infinity-audience&days=7')); ?>"><?php esc_html_e('Audience & Journeys', 'infinity'); ?> →</a>
    </p>
    <?php
}
