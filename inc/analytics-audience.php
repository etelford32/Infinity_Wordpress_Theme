<?php
/**
 * Audience & Journeys: Analytics → Audience & Journeys.
 *
 * Site & Speed (inc/analytics-rum.php) counts pages; this page answers
 * the questions behind the counts, from the same anonymous RUM events:
 *
 *   Where do visitors come from?   channels, sources, campaigns
 *   Where do they land, and does   landing pages: engaged rate, bounce,
 *   the page work?                 where they go next
 *   What do they do?               common journeys, session depth
 *   What are they looking for?     site-search terms, zero-result gaps
 *   What do they read?             sections and articles by read-through
 *   When, and who?                 weekday × hour, new vs returning,
 *                                  device, time zone, language
 *   What is broken?                404s and the pages linking to them
 *
 * and turns the period-on-period differences into a short list of plain
 * sentences at the top, "What stands out", so the page can be read in a
 * minute.
 *
 * Everything is counted per session (one browser tab's visit; rum.js
 * keeps the id in sessionStorage). A session is *engaged* when it saw
 * two or more pages, spent 10+ seconds actively on the site, or took an
 * action (subscribed, or clicked out to a project). A *bounce* is a
 * session that was not. A page counts as *read* when the visitor
 * scrolled 75% of it and spent 30+ seconds on it.
 *
 * @package Infinity
 * @since 3.16.0
 */

if (!defined('ABSPATH')) {
    exit;
}

/** Seconds of active time that make a single-page session engaged. */
const INFINITY_AUD_ENGAGED_SECONDS = 10;

/** Bump when the cached report's shape changes, so old copies are ignored. */
const INFINITY_AUD_REPORT_VERSION = 2;

/**
 * Which project a click went to, from its RUM label: either a data-rum
 * label "placement:project:cta" (Steam links get ":steam" appended by
 * rum.js) or a bare outbound host.
 *
 * @param string $target The click event's target.
 * @return array|null array(project, placement, wishlist) or null when the
 *                    click was not to a project.
 */
function infinity_aud_click_project($target) {
    static $hosts = null;
    if (null === $hosts) {
        $hosts = function_exists('infinity_ga_project_hosts') ? infinity_ga_project_hosts() : array();
    }
    $target = strtolower((string) $target);
    $steam  = false !== strpos($target, 'steam');
    if (false !== strpos($target, ':')) {
        $parts = explode(':', $target);
        if (isset($parts[1]) && in_array($parts[1], array('etu', 'parkers', 'landscaping'), true)) {
            return array($parts[1], $parts[0], $steam);
        }
        return null;
    }
    $host = preg_replace('/^www\./', '', $target);
    if ('store.steampowered.com' === $host) {
        return array('etu', '(link in text)', true);
    }
    return isset($hosts[$host]) ? array($hosts[$host], '(link in text)', false) : null;
}

/** Project keys → display names, in the order the dashboards show them. */
function infinity_aud_projects() {
    return array(
        'etu'         => __('Explore the Universe 2175', 'infinity'),
        'parkers'     => __("Parker's Physics", 'infinity'),
        'landscaping' => __('Telford Landscaping', 'infinity'),
    );
}

/**
 * Channels in display order, with labels and chart colours. The order
 * is the validated categorical order (adjacent pairs stay apart for
 * colour-blind readers); colour follows the channel, never its rank.
 */
function infinity_aud_channels() {
    return array(
        'direct'   => array(__('Direct', 'infinity'), '#257de0'),
        'search'   => array(__('Search', 'infinity'), '#f47230'),
        'social'   => array(__('Social', 'infinity'), '#00b894'),
        'ai'       => array(__('AI assistants', 'infinity'), '#f2a600'),
        'referral' => array(__('Other sites', 'infinity'), '#ee7fac'),
        'own'      => array(__('Your sites & Steam', 'infinity'), '#008a17'),
        'email'    => array(__('Email', 'infinity'), '#6a4ce2'),
        'paid'     => array(__('Paid', 'infinity'), '#ec4647'),
    );
}

/* -------------------------------------------------------------------------
 * Aggregation
 * ---------------------------------------------------------------------- */

/**
 * Fold one period's events into session- and page-level aggregates.
 *
 * Rows are read in id order in chunks, and each session's state is kept
 * as it goes, so memory grows with the number of sessions, not events.
 * A session whose first view in the window was reached from another page
 * here began before the window and is left out of session counts.
 *
 * @param string $from Exclusive lower bound, MySQL datetime (site time).
 * @param string $to   Inclusive upper bound.
 * @return array
 */
function infinity_aud_compute($from, $to) {
    global $wpdb;
    $table = infinity_rum_table();

    $out = array(
        'views' => 0, 'sessions' => 0, 'engaged' => 0, 'eng_seconds' => 0, 'page_depth' => 0,
        'signups' => 0, 'actions' => 0, 'searches' => 0, 'search_zero' => 0, 'search_sessions' => 0,
        'channels' => array(), 'sources' => array(), 'campaigns' => array(),
        'landing' => array(), 'journeys' => array(), 'depth' => array(1 => 0, 2 => 0, 3 => 0, 4 => 0, 5 => 0),
        'devices' => array(), 'visitor' => array(), 'tz' => array(), 'regions' => array(), 'lang' => array(),
        'heat' => array(), 'daily' => array(), 'sections' => array(), 'pages' => array(),
        'terms' => array(), 'notfound' => array(),
        // Funnel: sessions at each step, nested (each step is a subset of
        // the one before). deep = read an article or saw 3+ pages;
        // converted = clicked through to a project or subscribed.
        'funnel' => array('visits' => 0, 'engaged' => 0, 'deep' => 0, 'deep_conv' => 0, 'converted' => 0, 'project' => 0, 'wishlist' => 0, 'signup' => 0, 'read' => 0),
        'funnel_ch' => array(), 'fdaily' => array(), 'projects' => array(), 'placements' => array(),
        'newsletter' => array('saw' => 0, 'saw_signup' => 0, 'signup' => 0), 'signup_src' => array(),
    );

    $start = $wpdb->get_var($wpdb->prepare("SELECT MIN(id) FROM $table WHERE ts > %s", $from));
    $end   = $wpdb->get_var($wpdb->prepare("SELECT MAX(id) FROM $table WHERE ts <= %s", $to));
    if (null === $start || null === $end) {
        return $out;
    }

    // Live sessions only: one idle for this long (in event time) is
    // finished, folded into the totals and dropped, so memory holds a few
    // hours of sessions however long the window is. A tab left open longer
    // than this and closed later loses its last page's active time from
    // the session totals (page totals still count it).
    $idle     = 6 * HOUR_IN_SECONDS;
    $sessions = array();
    $cursor   = (int) $start - 1;
    $chunk    = 5000;
    $finish   = infinity_aud_session_folder($out);

    do {
        $rows = $wpdb->get_results($wpdb->prepare(
            "SELECT id, ts, event, session, path, ref, device, target, scroll_pct, engaged,
                    channel, utm_src, utm_camp, visitor, tz, lang, ctype, section, val
             FROM $table
             WHERE id > %d AND id <= %d AND event IN ('view','exit','search','subscribe','click','seen')
             ORDER BY id ASC LIMIT %d",
            $cursor, (int) $end, $chunk
        ));
        $wpdb->flush();
        foreach ($rows as $r) {
            $cursor = (int) $r->id;
            if ($r->ts <= $from || $r->ts > $to) {
                continue;
            }
            $sid = $r->session;
            if (isset($sessions[$sid])) {
                $sessions[$sid]['last'] = $r->ts;
            }

            switch ($r->event) {
                case 'view':
                    $out['views']++;
                    $vday = substr($r->ts, 0, 10);
                    $out['fdaily'][$vday]['pv'] = (isset($out['fdaily'][$vday]['pv']) ? $out['fdaily'][$vday]['pv'] : 0) + 1;
                    if ('404' === $r->ctype) {
                        $nf = &$out['notfound'][$r->path];
                        $nf['hits'] = (isset($nf['hits']) ? $nf['hits'] : 0) + 1;
                        $key = $r->ref ? $r->ref : ('internal' === $r->channel ? __('(a page on this site)', 'infinity') : __('(direct / unknown)', 'infinity'));
                        $nf['refs'][$key] = (isset($nf['refs'][$key]) ? $nf['refs'][$key] : 0) + 1;
                        unset($nf);
                    }
                    $pg = &$out['pages'][$r->path];
                    $pg['views'] = (isset($pg['views']) ? $pg['views'] : 0) + 1;
                    if ($r->ctype) {
                        $pg['ctype']   = $r->ctype;
                        $pg['section'] = $r->section;
                    }
                    unset($pg);
                    if ($r->ctype) {
                        $sk = $r->ctype . '|' . $r->section;
                        $out['sections'][$sk]['views'] = (isset($out['sections'][$sk]['views']) ? $out['sections'][$sk]['views'] : 0) + 1;
                    }
                    if ('' === $sid) {
                        break;
                    }
                    if (!isset($sessions[$sid])) {
                        // Rows from before channels were stored: infer from
                        // the referrer. Internal views had theirs blanked, so
                        // a legacy session is judged by its first view only.
                        $channel = $r->channel ? $r->channel : infinity_rum_channel($r->ref);
                        $sessions[$sid] = array(
                            'skip'    => 'internal' === $channel,
                            'ts'      => $r->ts,
                            'channel' => $channel,
                            'source'  => $r->utm_src ? $r->utm_src : ($r->ref ? $r->ref : ''),
                            'camp'    => $r->utm_camp,
                            'landing' => $r->path,
                            'lctype'  => $r->ctype,
                            'visitor' => $r->visitor,
                            'device'  => $r->device,
                            'tz'      => $r->tz,
                            'lang'    => $r->lang,
                            'views'   => 0,
                            'paths'   => array(),
                            'eng'     => 0,
                            'acted'   => false,
                            'last'    => $r->ts,
                            'read'    => false,
                            'proj'    => array(),
                            'wish'    => false,
                            'signup'  => false,
                            'saw'     => array(),
                        );
                    }
                    $s = &$sessions[$sid];
                    $s['views']++;
                    // Reloads and back-and-forth to the same page are one step
                    if (count($s['paths']) < 4 && end($s['paths']) !== $r->path) {
                        $s['paths'][] = $r->path;
                    }
                    unset($s);
                    break;

                case 'exit':
                    $eng  = null === $r->engaged ? 0 : (int) $r->engaged;
                    $read = null !== $r->scroll_pct && (int) $r->scroll_pct >= 75 && $eng >= 30;
                    $pg   = &$out['pages'][$r->path];
                    $pg['exits']   = (isset($pg['exits']) ? $pg['exits'] : 0) + 1;
                    $pg['eng_sum'] = (isset($pg['eng_sum']) ? $pg['eng_sum'] : 0) + $eng;
                    $pg['reads']   = (isset($pg['reads']) ? $pg['reads'] : 0) + ($read ? 1 : 0);
                    if ($r->ctype && empty($pg['ctype'])) {
                        $pg['ctype']   = $r->ctype;
                        $pg['section'] = $r->section;
                    }
                    unset($pg);
                    if ($r->ctype) {
                        $sec = &$out['sections'][$r->ctype . '|' . $r->section];
                        $sec['exits']   = (isset($sec['exits']) ? $sec['exits'] : 0) + 1;
                        $sec['eng_sum'] = (isset($sec['eng_sum']) ? $sec['eng_sum'] : 0) + $eng;
                        $sec['reads']   = (isset($sec['reads']) ? $sec['reads'] : 0) + ($read ? 1 : 0);
                        unset($sec);
                    }
                    if (isset($sessions[$sid])) {
                        $sessions[$sid]['eng'] += $eng;
                        $sessions[$sid]['read'] = $sessions[$sid]['read'] || $read;
                    }
                    break;

                case 'search':
                    $out['searches']++;
                    $q  = $r->target;
                    $tm = &$out['terms'][$q];
                    $tm['n']    = (isset($tm['n']) ? $tm['n'] : 0) + 1;
                    $tm['zero'] = (isset($tm['zero']) ? $tm['zero'] : 0) + (null !== $r->val && 0 === (int) $r->val ? 1 : 0);
                    if (null !== $r->val) {
                        $tm['res'] = max(isset($tm['res']) ? $tm['res'] : 0, (int) $r->val);
                    }
                    unset($tm);
                    if (null !== $r->val && 0 === (int) $r->val) {
                        $out['search_zero']++;
                    }
                    if (isset($sessions[$sid])) {
                        $sessions[$sid]['searched'] = true;
                    }
                    break;

                case 'subscribe':
                    $out['signups']++;
                    $src = $r->target ? $r->target : 'subscribe-form';
                    $out['signup_src'][$src] = (isset($out['signup_src'][$src]) ? $out['signup_src'][$src] : 0) + 1;
                    if (isset($sessions[$sid])) {
                        $sessions[$sid]['acted']  = true;
                        $sessions[$sid]['signup'] = true;
                    }
                    break;

                case 'seen':
                    if (isset($sessions[$sid])) {
                        $key = 'subscribe-band' === $r->target ? 'subscribe' : (0 === strpos($r->target, 'project:') ? substr($r->target, 8) : '');
                        if ('' !== $key) {
                            $sessions[$sid]['saw'][$key] = true;
                        }
                    }
                    break;

                case 'click':
                    // Outbound and CTA clicks are actions; picking a search
                    // result is navigation
                    if (isset($sessions[$sid]) && 0 !== strpos($r->target, 'quick-search')) {
                        $sessions[$sid]['acted'] = true;
                        $out['actions']++;
                    }
                    $proj = infinity_aud_click_project($r->target);
                    if ($proj && isset($sessions[$sid]) && !$sessions[$sid]['skip']) {
                        list($pkey, $place, $wish) = $proj;
                        $sessions[$sid]['proj'][$pkey] = true;
                        $sessions[$sid]['wish'] = $sessions[$sid]['wish'] || $wish;
                        $out['projects'][$pkey]['clicks'] = (isset($out['projects'][$pkey]['clicks']) ? $out['projects'][$pkey]['clicks'] : 0) + 1;
                        $pl = &$out['placements'][$place];
                        $pl['clicks'] = (isset($pl['clicks']) ? $pl['clicks'] : 0) + 1;
                        $pl['p'][$pkey] = (isset($pl['p'][$pkey]) ? $pl['p'][$pkey] : 0) + 1;
                        unset($pl);
                    }
                    break;
            }
        }
        if ($rows) {
            $cutoff = date('Y-m-d H:i:s', strtotime(end($rows)->ts) - $idle);
            foreach ($sessions as $sid => $s) {
                if ($s['last'] < $cutoff) {
                    $finish($s);
                    unset($sessions[$sid]);
                }
            }
        }
    } while (count($rows) === $chunk);
    unset($rows);

    foreach ($sessions as $s) {
        $finish($s);
    }
    unset($sessions);

    $by = function ($field) {
        return function ($a, $b) use ($field) {
            return $b[$field] - $a[$field];
        };
    };
    uasort($out['channels'], $by('sessions'));
    uasort($out['sources'], $by('sessions'));
    uasort($out['campaigns'], $by('sessions'));
    uasort($out['landing'], $by('sessions'));
    uasort($out['devices'], $by('sessions'));
    uasort($out['terms'], $by('n'));
    uasort($out['notfound'], $by('hits'));
    uasort($out['placements'], $by('clicks'));
    uasort($out['funnel_ch'], $by('visits'));
    arsort($out['signup_src']);
    ksort($out['fdaily']);
    arsort($out['journeys']);
    arsort($out['tz']);
    arsort($out['regions']);
    arsort($out['lang']);
    ksort($out['daily']);

    // Keep the cached copy small: the tables show the head of each list
    $out['sources']   = array_slice($out['sources'], 0, 40, true);
    $out['campaigns'] = array_slice($out['campaigns'], 0, 20, true);
    $out['landing']   = array_slice($out['landing'], 0, 40, true);
    $out['journeys']  = array_slice($out['journeys'], 0, 15, true);
    $out['terms']     = array_slice($out['terms'], 0, 200, true);
    $out['notfound']  = array_slice($out['notfound'], 0, 20, true);
    $out['placements'] = array_slice($out['placements'], 0, 15, true);
    $out['tz']        = array_slice($out['tz'], 0, 15, true);
    foreach ($out['landing'] as &$l) {
        arsort($l['next']);
        $l['next'] = array_slice($l['next'], 0, 3, true);
        arsort($l['ch']);
    }
    unset($l);
    foreach ($out['notfound'] as &$nf) {
        arsort($nf['refs']);
    }
    unset($nf);

    return $out;
}

/**
 * A function that folds one finished session into the period totals.
 *
 * @param array $out The period's aggregates, updated in place.
 * @return callable
 */
function infinity_aud_session_folder(&$out) {
    $add = function (&$bucket, $key, $engaged, $extra = array()) {
        if (!isset($bucket[$key])) {
            $bucket[$key] = array('sessions' => 0, 'engaged' => 0);
        }
        $bucket[$key]['sessions']++;
        $bucket[$key]['engaged'] += $engaged ? 1 : 0;
        foreach ($extra as $k => $v) {
            $bucket[$key][$k] = (isset($bucket[$key][$k]) ? $bucket[$key][$k] : 0) + $v;
        }
    };

    $known = infinity_aud_channels();
    return function ($s) use (&$out, $add, $known) {
        if ($s['skip']) {
            return;
        }
        $engaged = $s['views'] >= 2 || $s['eng'] >= INFINITY_AUD_ENGAGED_SECONDS || $s['acted'];
        $steps   = count($s['paths']);
        $ch      = isset($known[$s['channel']]) ? $s['channel'] : 'referral';
        $deep      = $s['read'] || $s['views'] >= 3;
        $projected = !empty($s['proj']);
        $converted = $projected || $s['signup'];

        $out['sessions']++;
        $out['engaged']     += $engaged ? 1 : 0;
        $out['eng_seconds'] += $s['eng'];
        $out['page_depth']  += $s['views'];
        $out['search_sessions'] += empty($s['searched']) ? 0 : 1;
        $out['depth'][min(5, max(1, $s['views']))]++;

        $add($out['channels'], $ch, $engaged, array('views' => $s['views'], 'eng' => $s['eng'], 'new' => 'new' === $s['visitor'] ? 1 : 0));
        $add($out['sources'], $s['source'] ? $s['source'] : '(direct)', $engaged, array('ch_' . $ch => 1));
        if ($s['camp']) {
            $add($out['campaigns'], $s['camp'], $engaged, array('acted' => $s['acted'] ? 1 : 0));
        }

        $land = &$out['landing'][$s['landing']];
        if (!isset($land['sessions'])) {
            $land = array('sessions' => 0, 'engaged' => 0, 'onward' => 0, 'eng' => 0, 'next' => array(), 'ch' => array(), 'ctype' => $s['lctype']);
        }
        $land['sessions']++;
        $land['engaged'] += $engaged ? 1 : 0;
        $land['eng']     += $s['eng'];
        $land['conv']     = (isset($land['conv']) ? $land['conv'] : 0) + ($converted ? 1 : 0);
        $land['ch'][$ch]  = (isset($land['ch'][$ch]) ? $land['ch'][$ch] : 0) + 1;
        if ($steps >= 2) {
            $land['onward']++;
            $land['next'][$s['paths'][1]] = (isset($land['next'][$s['paths'][1]]) ? $land['next'][$s['paths'][1]] : 0) + 1;
            $j = implode(' → ', array_slice($s['paths'], 0, 3)) . ($steps > 3 ? ' → …' : '');
            $out['journeys'][$j] = (isset($out['journeys'][$j]) ? $out['journeys'][$j] : 0) + 1;
        }
        unset($land);

        // Funnel
        $f = array(
            'visits'    => 1,
            'engaged'   => $engaged ? 1 : 0,
            'deep'      => $deep ? 1 : 0,
            'deep_conv' => $deep && $converted ? 1 : 0,
            'converted' => $converted ? 1 : 0,
            'project'   => $projected ? 1 : 0,
            'wishlist'  => $s['wish'] ? 1 : 0,
            'signup'    => $s['signup'] ? 1 : 0,
            'read'      => $s['read'] ? 1 : 0,
        );
        foreach ($f as $k => $v) {
            $out['funnel'][$k] += $v;
            $out['funnel_ch'][$ch][$k] = (isset($out['funnel_ch'][$ch][$k]) ? $out['funnel_ch'][$ch][$k] : 0) + $v;
        }
        $fday = substr($s['ts'], 0, 10);
        foreach (array('v' => 'visits', 'e' => 'engaged', 'c' => 'converted') as $short => $k) {
            $out['fdaily'][$fday][$short] = (isset($out['fdaily'][$fday][$short]) ? $out['fdaily'][$fday][$short] : 0) + $f[$k];
        }
        foreach (array_keys(infinity_aud_projects()) as $pk) {
            $saw     = !empty($s['saw'][$pk]);
            $clicked = !empty($s['proj'][$pk]);
            if (!$saw && !$clicked) {
                continue;
            }
            $pr = &$out['projects'][$pk];
            foreach (array('saw' => $saw, 'saw_click' => $saw && $clicked, 'clicked' => $clicked, 'wish' => $clicked && 'etu' === $pk && $s['wish']) as $k => $v) {
                $pr[$k] = (isset($pr[$k]) ? $pr[$k] : 0) + ($v ? 1 : 0);
            }
            unset($pr);
        }
        if (!empty($s['saw']['subscribe'])) {
            $out['newsletter']['saw']++;
            $out['newsletter']['saw_signup'] += $s['signup'] ? 1 : 0;
        }
        $out['newsletter']['signup'] += $s['signup'] ? 1 : 0;

        $add($out['devices'], $s['device'] ? $s['device'] : 'unknown', $engaged);
        if ($s['visitor']) {
            $add($out['visitor'], $s['visitor'], $engaged, array('views' => $s['views']));
        }
        if ($s['tz']) {
            $out['tz'][$s['tz']] = (isset($out['tz'][$s['tz']]) ? $out['tz'][$s['tz']] : 0) + 1;
            $region = strtok($s['tz'], '/');
            $out['regions'][$region] = (isset($out['regions'][$region]) ? $out['regions'][$region] : 0) + 1;
        }
        if ($s['lang']) {
            $l = substr($s['lang'], 0, 2);
            $out['lang'][$l] = (isset($out['lang'][$l]) ? $out['lang'][$l] : 0) + 1;
        }

        $t   = strtotime($s['ts']);
        $dow = (int) date('w', $t);
        $hr  = (int) date('G', $t);
        $out['heat'][$dow][$hr] = (isset($out['heat'][$dow][$hr]) ? $out['heat'][$dow][$hr] : 0) + 1;
        $day = substr($s['ts'], 0, 10);
        $out['daily'][$day][$ch] = (isset($out['daily'][$day][$ch]) ? $out['daily'][$day][$ch] : 0) + 1;
    };
}

/**
 * The current period and the one before it, cached for ten minutes.
 *
 * @param int  $days    Period length.
 * @param bool $refresh Bypass the cache.
 * @return array array('cur' => ..., 'prev' => ..., 'days' => ..., 'at' => ...)
 */
function infinity_aud_report($days, $refresh = false) {
    $key = 'infinity_aud_' . INFINITY_RUM_DB_VERSION . '_' . INFINITY_AUD_REPORT_VERSION . '_' . $days;
    if (!$refresh) {
        $cached = get_transient($key);
        if (is_array($cached)) {
            return $cached;
        }
    }
    $now  = current_time('timestamp');
    $fmt  = 'Y-m-d H:i:s';
    $data = array(
        'days' => $days,
        'at'   => date($fmt, $now),
        'cur'  => infinity_aud_compute(date($fmt, $now - $days * DAY_IN_SECONDS), date($fmt, $now)),
        'prev' => infinity_aud_compute(date($fmt, $now - 2 * $days * DAY_IN_SECONDS), date($fmt, $now - $days * DAY_IN_SECONDS)),
    );
    set_transient($key, $data, 10 * MINUTE_IN_SECONDS);
    return $data;
}

/* -------------------------------------------------------------------------
 * Labels and formatting
 * ---------------------------------------------------------------------- */

function infinity_aud_pct($part, $whole, $digits = 0) {
    return $whole ? round(100 * $part / $whole, $digits) : 0;
}

function infinity_aud_duration($seconds) {
    $seconds = (int) round($seconds);
    if ($seconds < 60) {
        return $seconds . 's';
    }
    return floor($seconds / 60) . 'm ' . str_pad((string) ($seconds % 60), 2, '0', STR_PAD_LEFT) . 's';
}

/**
 * "▲ 12%" against the previous period, or '' when there is too little
 * to compare. Points (pp) for values that are themselves percentages.
 */
function infinity_aud_delta($cur, $prev, $points = false) {
    if ($points) {
        $d = round($cur - $prev);
        return $d ? ($d > 0 ? '▲ ' : '▼ ') . abs($d) . ' pts' : '— 0 pts';
    }
    if ($prev < 5) {
        return $cur && !$prev ? __('new', 'infinity') : '';
    }
    $d = round(100 * ($cur - $prev) / $prev);
    return $d ? ($d > 0 ? '▲ ' : '▼ ') . abs($d) . '%' : '— 0%';
}

/** A post or page title for a path, when there is one. */
function infinity_aud_title($path) {
    static $memo = array();
    if (isset($memo[$path])) {
        return $memo[$path];
    }
    if ('/' === $path) {
        return $memo[$path] = __('Homepage', 'infinity');
    }
    $id = url_to_postid(home_url($path));
    return $memo[$path] = $id ? html_entity_decode(get_the_title($id), ENT_QUOTES, 'UTF-8') : '';
}

/** "Article · Cosmology", "Page · parkers-physics" … */
function infinity_aud_section_label($key) {
    list($type, $slug) = array_pad(explode('|', $key, 2), 2, '');
    $types = array(
        'home' => __('Homepage', 'infinity'), 'article' => __('Articles', 'infinity'), 'page' => __('Page', 'infinity'),
        'projects' => __('Projects page', 'infinity'), 'archive' => __('Archive', 'infinity'),
        'search' => __('Search results', 'infinity'), '404' => __('Not found (404)', 'infinity'),
    );
    $label = isset($types[$type]) ? $types[$type] : ucfirst($type);
    if (in_array($type, array('home', 'projects', 'search', '404'), true) || $slug === $type) {
        return $label;
    }
    $name = $slug;
    if ('article' === $type || ('archive' === $type && strpos($slug, ':') === false)) {
        $cat = get_category_by_slug($slug);
        if ($cat) {
            $name = $cat->name;
        }
    } elseif ('page' === $type) {
        $page = get_page_by_path($slug);
        if ($page) {
            $name = get_the_title($page);
        }
    }
    return $label . ' · ' . $name;
}

/** "Los Angeles (America)" for America/Los_Angeles. */
function infinity_aud_tz_label($tz) {
    $parts = explode('/', $tz);
    $city  = str_replace('_', ' ', end($parts));
    return count($parts) > 1 ? $city . ' (' . $parts[0] . ')' : $city;
}

/* -------------------------------------------------------------------------
 * "What stands out": plain-language findings
 * ---------------------------------------------------------------------- */

/**
 * Turn the two periods into a few sentences worth acting on, most
 * important first. Each finding has a kind (traffic, opportunity, fix,
 * content, audience) shown as its label.
 *
 * @return array[] array(array('kind' => ..., 'text' => ...), ...)
 */
function infinity_aud_insights($cur, $prev, $days) {
    $out      = array();
    $channels = infinity_aud_channels();
    $chname   = function ($k) use ($channels) {
        return isset($channels[$k]) ? $channels[$k][0] : $k;
    };
    $n = $cur['sessions'];
    if ($n < 1) {
        return $out;
    }

    // 1. Traffic up or down, and which channel moved it
    if ($prev['sessions'] >= 20) {
        $d = round(100 * ($n - $prev['sessions']) / $prev['sessions']);
        if (abs($d) >= 10) {
            $driver = '';
            $best   = 0;
            foreach (array_keys($channels) as $k) {
                $c = isset($cur['channels'][$k]) ? $cur['channels'][$k]['sessions'] : 0;
                $p = isset($prev['channels'][$k]) ? $prev['channels'][$k]['sessions'] : 0;
                if (($d > 0 && $c - $p > $best) || ($d < 0 && $p - $c > $best)) {
                    $best   = abs($c - $p);
                    $driver = $k;
                }
            }
            $out[] = array('kind' => __('Traffic', 'infinity'), 'text' => sprintf(
                /* translators: 1: up/down, 2: percent, 3: days, 4: visits now, 5: visits before, 6: channel, 7: change */
                __('Visits were %1$s %2$d%% on the previous %3$d days (%4$s vs %5$s), mostly %6$s (%7$s visits).', 'infinity'),
                $d > 0 ? __('up', 'infinity') : __('down', 'infinity'), abs($d), $days,
                number_format_i18n($n), number_format_i18n($prev['sessions']),
                $driver ? sprintf(__('from %s', 'infinity'), $chname($driver)) : '', ($d > 0 ? '+' : '−') . number_format_i18n($best)
            ));
        }
    }

    // 2. A source that wasn't there before
    foreach ($cur['sources'] as $src => $row) {
        if ('(direct)' === $src || $row['sessions'] < 5) {
            continue;
        }
        if (empty($prev['sources'][$src]) || $prev['sources'][$src]['sessions'] * 3 <= $row['sessions']) {
            $before = empty($prev['sources'][$src]) ? 0 : $prev['sources'][$src]['sessions'];
            $out[]  = array('kind' => __('Traffic', 'infinity'), 'text' => sprintf(
                /* translators: 1: source, 2: visits, 3: visits before, 4: engaged rate */
                __('%1$s sent %2$s visits, up from %3$s, and %4$d%% of them engaged. Worth finding the post or link that did it and doing more of that.', 'infinity'),
                $src, number_format_i18n($row['sessions']), number_format_i18n($before), infinity_aud_pct($row['engaged'], $row['sessions'])
            ));
            break;
        }
    }

    // 3. AI assistants
    if (!empty($cur['channels']['ai']) && $cur['channels']['ai']['sessions'] >= 3) {
        $top = '';
        foreach ($cur['sources'] as $src => $row) {
            if (!empty($row['ch_ai'])) {
                $top = $src;
                break;
            }
        }
        $out[] = array('kind' => __('Audience', 'infinity'), 'text' => sprintf(
            /* translators: 1: visits, 2: percent, 3: top source */
            __('AI assistants sent %1$s visits (%2$s%% of traffic), most from %3$s. Those visitors arrive with a question: clear, quotable explanations at the top of a page earn more of them.', 'infinity'),
            number_format_i18n($cur['channels']['ai']['sessions']), infinity_aud_pct($cur['channels']['ai']['sessions'], $n, 1), $top ? $top : '—'
        ));
    }

    // 4. A landing page that loses people, 5. one that keeps them
    $site_bounce = 100 - infinity_aud_pct($cur['engaged'], $n);
    $min_land    = max(15, (int) round($n * 0.03));
    $worst       = null;
    $best        = null;
    foreach ($cur['landing'] as $path => $l) {
        if ($l['sessions'] < $min_land) {
            continue;
        }
        $bounce = 100 - infinity_aud_pct($l['engaged'], $l['sessions']);
        if ($bounce >= $site_bounce + 15 && (!$worst || $l['sessions'] * $bounce > $worst[1]['sessions'] * $worst[2])) {
            $worst = array($path, $l, $bounce);
        }
        if (!$best || $bounce < $best[2]) {
            $best = array($path, $l, $bounce);
        }
    }
    if ($worst) {
        $top_ch = key($worst[1]['ch']);
        $out[]  = array('kind' => __('Fix', 'infinity'), 'text' => sprintf(
            /* translators: 1: page, 2: bounce, 3: site bounce, 4: visits, 5: channel */
            __('%1$s loses visitors: %2$d%% leave without engaging, against %3$d%% site-wide, across %4$s landings, mostly from %5$s. Check the first screen answers what brought them and offers an obvious next step.', 'infinity'),
            $worst[0], $worst[2], $site_bounce, number_format_i18n($worst[1]['sessions']), $chname($top_ch)
        ));
    }
    if ($best && $best !== $worst && $best[2] + 10 <= $site_bounce) {
        $out[] = array('kind' => __('Opportunity', 'infinity'), 'text' => sprintf(
            /* translators: 1: page, 2: engaged %, 3: onward % */
            __('%1$s is your best landing page: %2$d%% of visitors engage and %3$d%% go on to another page. Point more links, posts and campaigns at it.', 'infinity'),
            $best[0], 100 - $best[2], infinity_aud_pct($best[1]['onward'], $best[1]['sessions'])
        ));
    }

    // 6. Content gap: searches with nothing to show
    foreach ($cur['terms'] as $q => $t) {
        if ($t['zero'] >= 2 && $t['zero'] * 2 >= $t['n']) {
            $out[] = array('kind' => __('Content', 'infinity'), 'text' => sprintf(
                /* translators: 1: query, 2: times */
                __('Visitors searched for “%1$s” %2$d times and found nothing. That is a post (or a synonym in an existing one) people are asking for.', 'infinity'),
                $q, $t['n']
            ));
            break;
        }
    }

    // 7. Mobile vs desktop
    $mob = isset($cur['devices']['mobile']) ? $cur['devices']['mobile'] : null;
    $dsk = isset($cur['devices']['desktop']) ? $cur['devices']['desktop'] : null;
    if ($mob && $dsk && $mob['sessions'] >= 30 && $dsk['sessions'] >= 30) {
        $em = infinity_aud_pct($mob['engaged'], $mob['sessions']);
        $ed = infinity_aud_pct($dsk['engaged'], $dsk['sessions']);
        if (abs($em - $ed) >= 15) {
            $out[] = array('kind' => __('Fix', 'infinity'), 'text' => sprintf(
                /* translators: 1: worse device, 2: rate, 3: better device, 4: rate, 5: share */
                __('%1$s visitors engage much less (%2$d%%) than %3$s visitors (%4$d%%), and they are %5$d%% of traffic. Try the top landing pages on that screen size.', 'infinity'),
                $em < $ed ? __('Mobile', 'infinity') : __('Desktop', 'infinity'), min($em, $ed),
                $em < $ed ? __('desktop', 'infinity') : __('mobile', 'infinity'), max($em, $ed),
                infinity_aud_pct($em < $ed ? $mob['sessions'] : $dsk['sessions'], $n)
            ));
        }
    }

    // 8. Most-read section
    $top_sec = null;
    foreach ($cur['sections'] as $key => $s) {
        if (empty($s['exits']) || $s['exits'] < 20 || 0 === strpos($key, '404')) {
            continue;
        }
        $avg = $s['eng_sum'] / $s['exits'];
        if (!$top_sec || $avg > $top_sec[1]) {
            $top_sec = array($key, $avg, infinity_aud_pct($s['reads'], $s['exits']));
        }
    }
    if ($top_sec) {
        $out[] = array('kind' => __('Content', 'infinity'), 'text' => sprintf(
            /* translators: 1: section, 2: duration, 3: read % */
            __('%1$s holds attention longest: %2$s on average, and %3$d%% of views are read to the end.', 'infinity'),
            infinity_aud_section_label($top_sec[0]), infinity_aud_duration($top_sec[1]), $top_sec[2]
        ));
    }

    // 9. Returning visitors
    $nv = isset($cur['visitor']['new']) ? $cur['visitor']['new']['sessions'] : 0;
    $rv = isset($cur['visitor']['ret']) ? $cur['visitor']['ret']['sessions'] : 0;
    if ($nv + $rv >= 30) {
        $share = infinity_aud_pct($rv, $nv + $rv);
        $pn    = isset($prev['visitor']['new']) ? $prev['visitor']['new']['sessions'] : 0;
        $pr    = isset($prev['visitor']['ret']) ? $prev['visitor']['ret']['sessions'] : 0;
        $was   = $pn + $pr >= 30 ? sprintf(__(' (%d%% the period before)', 'infinity'), infinity_aud_pct($pr, $pn + $pr)) : '';
        $out[] = array('kind' => __('Audience', 'infinity'), 'text' => sprintf(
            /* translators: 1: share, 2: previous, 3: pages per returning visit, 4: per new visit */
            __('%1$d%% of visits are from people who have been here before%2$s. Returning visitors see %3$s pages a visit, new ones %4$s.', 'infinity'),
            $share, $was,
            $rv ? number_format_i18n($cur['visitor']['ret']['views'] / $rv, 1) : '—',
            $nv ? number_format_i18n($cur['visitor']['new']['views'] / $nv, 1) : '—'
        ));
    }

    // 10. Broken links
    foreach ($cur['notfound'] as $path => $nf) {
        if ($nf['hits'] >= 3) {
            $out[] = array('kind' => __('Fix', 'infinity'), 'text' => sprintf(
                /* translators: 1: path, 2: hits, 3: referrer */
                __('%1$s was requested %2$d times but does not exist; the most common way in was %3$s. A redirect would keep those visitors.', 'infinity'),
                $path, $nf['hits'], key($nf['refs'])
            ));
            break;
        }
    }

    // 11. Busiest time
    if ($n >= 50) {
        $peak = array(0, 0, 0);
        foreach ($cur['heat'] as $dow => $hours) {
            foreach ($hours as $h => $c) {
                if ($c > $peak[2]) {
                    $peak = array($dow, $h, $c);
                }
            }
        }
        global $wp_locale;
        $out[] = array('kind' => __('Audience', 'infinity'), 'text' => sprintf(
            /* translators: 1: weekday, 2: hour, 3: hour */
            __('The busiest hour is %1$s %2$s–%3$s (site time). Publish and share a little before it.', 'infinity'),
            $wp_locale->get_weekday($peak[0]), date_i18n('ga', mktime($peak[1], 0)), date_i18n('ga', mktime(($peak[1] + 1) % 24, 0))
        ));
    }

    return $out;
}

/* -------------------------------------------------------------------------
 * Admin page
 * ---------------------------------------------------------------------- */

function infinity_aud_admin_menu() {
    add_submenu_page(
        'infinity-analytics',
        __('Audience & Journeys', 'infinity'),
        __('Audience & Journeys', 'infinity'),
        'manage_options',
        'infinity-audience',
        'infinity_aud_render_page'
    );
}
add_action('admin_menu', 'infinity_aud_admin_menu', 19);

function infinity_aud_render_page() {
    if (!current_user_can('manage_options')) {
        return;
    }
    $days    = isset($_GET['days']) ? max(1, min(45, (int) $_GET['days'])) : 30;
    $refresh = !empty($_GET['refresh']);
    $report  = infinity_aud_report($days, $refresh);
    $cur     = $report['cur'];
    $prev    = $report['prev'];
    $n       = $cur['sessions'];
    $chs     = infinity_aud_channels();
    $base    = admin_url('admin.php?page=infinity-audience');

    $eng_rate  = infinity_aud_pct($cur['engaged'], $n);
    $peng_rate = infinity_aud_pct($prev['engaged'], $prev['sessions']);
    $ret       = isset($cur['visitor']['ret']) ? $cur['visitor']['ret']['sessions'] : 0;
    $vis_known = $ret + (isset($cur['visitor']['new']) ? $cur['visitor']['new']['sessions'] : 0);
    $pret      = isset($prev['visitor']['ret']) ? $prev['visitor']['ret']['sessions'] : 0;
    $pvis      = $pret + (isset($prev['visitor']['new']) ? $prev['visitor']['new']['sessions'] : 0);

    $cards = array(
        array(__('Visits', 'infinity'), number_format_i18n($n), infinity_aud_delta($n, $prev['sessions']),
            __('Sessions: one browser tab’s visit, however many pages.', 'infinity')),
        array(__('Engaged visits', 'infinity'), $eng_rate . '%', $prev['sessions'] ? infinity_aud_delta($eng_rate, $peng_rate, true) : '',
            __('2+ pages, 10+ seconds active, or an action (signup, click-through to a project).', 'infinity')),
        array(__('Pages per visit', 'infinity'), $n ? number_format_i18n($cur['page_depth'] / $n, 1) : '—', '', ''),
        array(__('Active time per visit', 'infinity'), $n ? infinity_aud_duration($cur['eng_seconds'] / $n) : '—', '',
            __('Seconds with the tab visible and the visitor scrolling, typing or tapping.', 'infinity')),
        array(__('Returning visitors', 'infinity'), $vis_known ? infinity_aud_pct($ret, $vis_known) . '%' : '—',
            $vis_known && $pvis ? infinity_aud_delta(infinity_aud_pct($ret, $vis_known), infinity_aud_pct($pret, $pvis), true) : '',
            __('Share of visits from browsers that have been here before.', 'infinity')),
        array(__('Site searches', 'infinity'), number_format_i18n($cur['searches']), infinity_aud_delta($cur['searches'], $prev['searches']),
            __('Searches visitors settled on, in quick search or on the results page.', 'infinity'),
            $cur['searches'] ? sprintf(__('%d%% found nothing', 'infinity'), infinity_aud_pct($cur['search_zero'], $cur['searches'])) : ''),
        array(__('Actions', 'infinity'), number_format_i18n($cur['actions'] + $cur['signups']), infinity_aud_delta($cur['actions'] + $cur['signups'], $prev['actions'] + $prev['signups']),
            __('Signups plus outbound and CTA clicks.', 'infinity')),
    );

    $insights = infinity_aud_insights($cur, $prev, $days);
    ?>
    <div class="wrap aud">
        <h1><?php esc_html_e('Audience & Journeys', 'infinity'); ?></h1>
        <p class="aud-lede"><?php esc_html_e('Where visitors come from, where they land, what they look for and read, and where they leave. Changes are against the period before.', 'infinity'); ?></p>

        <div class="aud-bar">
            <?php foreach (array(7, 14, 30, 45) as $opt) : ?>
                <a class="button<?php echo $days === $opt ? ' button-primary' : ''; ?>" href="<?php echo esc_url(add_query_arg('days', $opt, $base)); ?>"><?php printf(esc_html__('%d days', 'infinity'), (int) $opt); ?></a>
            <?php endforeach; ?>
            <span class="aud-note">
                <?php printf(esc_html__('Updated %s', 'infinity'), esc_html(mysql2date(get_option('time_format'), $report['at']))); ?>
                · <a href="<?php echo esc_url(add_query_arg(array('days' => $days, 'refresh' => 1), $base)); ?>"><?php esc_html_e('Refresh', 'infinity'); ?></a>
            </span>
        </div>

        <?php infinity_aud_styles(); ?>

        <div class="aud-cards">
            <?php foreach ($cards as $c) : ?>
                <div class="aud-card"<?php echo $c[3] ? ' title="' . esc_attr($c[3]) . '"' : ''; ?>>
                    <h3><?php echo esc_html($c[0]); ?></h3>
                    <div class="v"><?php echo esc_html($c[1]); ?></div>
                    <div class="d"><?php echo esc_html(trim($c[2] . (empty($c[4]) ? '' : ' · ' . $c[4]), ' ·')); ?></div>
                </div>
            <?php endforeach; ?>
        </div>

        <?php if (!$n) : ?>
            <div class="notice notice-info inline"><p><?php esc_html_e('No visits recorded in this period yet. The collector only counts logged-out visitors, so browse the site in a private window to check it is working.', 'infinity'); ?></p></div>
        <?php endif; ?>

        <?php if ($insights) : ?>
            <section class="aud-panel">
                <h2><?php esc_html_e('What stands out', 'infinity'); ?></h2>
                <ul class="aud-insights">
                    <?php foreach ($insights as $i) : ?>
                        <li><span class="aud-kind aud-kind-<?php echo esc_attr(sanitize_title($i['kind'])); ?>"><?php echo esc_html($i['kind']); ?></span> <?php echo esc_html($i['text']); ?></li>
                    <?php endforeach; ?>
                </ul>
            </section>
        <?php endif; ?>

        <section class="aud-panel">
            <h2><?php esc_html_e('Where visitors come from', 'infinity'); ?></h2>
            <?php infinity_aud_daily_chart($cur['daily'], $days, $report['at']); ?>
            <div class="aud-cols">
                <div>
                    <h3><?php esc_html_e('Channels', 'infinity'); ?></h3>
                    <table class="widefat striped aud-t">
                        <thead><tr>
                            <th><?php esc_html_e('Channel', 'infinity'); ?></th>
                            <th class="num"><?php esc_html_e('Visits', 'infinity'); ?></th>
                            <th class="num"><?php esc_html_e('Share', 'infinity'); ?></th>
                            <th class="num"><?php esc_html_e('Engaged', 'infinity'); ?></th>
                            <th class="num"><?php esc_html_e('Pages', 'infinity'); ?></th>
                            <th class="num"><?php esc_html_e('New', 'infinity'); ?></th>
                            <th class="num"><?php esc_html_e('vs before', 'infinity'); ?></th>
                        </tr></thead>
                        <tbody>
                        <?php foreach ($cur['channels'] as $k => $c) :
                            $p = isset($prev['channels'][$k]) ? $prev['channels'][$k]['sessions'] : 0; ?>
                            <tr>
                                <td><span class="aud-sw" style="background:<?php echo esc_attr($chs[$k][1]); ?>"></span><?php echo esc_html($chs[$k][0]); ?></td>
                                <td class="num"><?php echo esc_html(number_format_i18n($c['sessions'])); ?></td>
                                <td class="num"><?php echo esc_html(infinity_aud_pct($c['sessions'], $n)); ?>%</td>
                                <td class="num"><?php echo esc_html(infinity_aud_pct($c['engaged'], $c['sessions'])); ?>%</td>
                                <td class="num"><?php echo esc_html(number_format_i18n($c['views'] / $c['sessions'], 1)); ?></td>
                                <td class="num"><?php echo esc_html(infinity_aud_pct($c['new'], $c['sessions'])); ?>%</td>
                                <td class="num aud-dl"><?php echo esc_html(infinity_aud_delta($c['sessions'], $p)); ?></td>
                            </tr>
                        <?php endforeach; ?>
                        <?php if (!$cur['channels']) : ?><tr><td colspan="7"><?php esc_html_e('No data yet.', 'infinity'); ?></td></tr><?php endif; ?>
                        </tbody>
                    </table>
                    <p class="aud-help"><?php esc_html_e('Direct includes apps that hide where a click came from (many chat and social apps do). Tag links you share with ?utm_source=…&utm_medium=…&utm_campaign=… to see them by name.', 'infinity'); ?></p>
                </div>
                <div>
                    <h3><?php esc_html_e('Top sources', 'infinity'); ?></h3>
                    <table class="widefat striped aud-t">
                        <thead><tr>
                            <th><?php esc_html_e('Source', 'infinity'); ?></th>
                            <th class="num"><?php esc_html_e('Visits', 'infinity'); ?></th>
                            <th class="num"><?php esc_html_e('Engaged', 'infinity'); ?></th>
                            <th class="num"><?php esc_html_e('vs before', 'infinity'); ?></th>
                        </tr></thead>
                        <tbody>
                        <?php foreach (array_slice($cur['sources'], 0, 12, true) as $src => $c) :
                            $p = isset($prev['sources'][$src]) ? $prev['sources'][$src]['sessions'] : 0; ?>
                            <tr>
                                <td><?php echo esc_html('(direct)' === $src ? __('(none: typed, bookmarked or hidden)', 'infinity') : $src); ?></td>
                                <td class="num"><?php echo esc_html(number_format_i18n($c['sessions'])); ?></td>
                                <td class="num"><?php echo esc_html(infinity_aud_pct($c['engaged'], $c['sessions'])); ?>%</td>
                                <td class="num aud-dl"><?php echo esc_html(infinity_aud_delta($c['sessions'], $p)); ?></td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                    <?php if ($cur['campaigns']) : ?>
                        <h3><?php esc_html_e('Campaigns (utm_campaign)', 'infinity'); ?></h3>
                        <table class="widefat striped aud-t">
                            <thead><tr>
                                <th><?php esc_html_e('Campaign', 'infinity'); ?></th>
                                <th class="num"><?php esc_html_e('Visits', 'infinity'); ?></th>
                                <th class="num"><?php esc_html_e('Engaged', 'infinity'); ?></th>
                                <th class="num"><?php esc_html_e('Took action', 'infinity'); ?></th>
                            </tr></thead>
                            <tbody>
                            <?php foreach ($cur['campaigns'] as $camp => $c) : ?>
                                <tr>
                                    <td><?php echo esc_html($camp); ?></td>
                                    <td class="num"><?php echo esc_html(number_format_i18n($c['sessions'])); ?></td>
                                    <td class="num"><?php echo esc_html(infinity_aud_pct($c['engaged'], $c['sessions'])); ?>%</td>
                                    <td class="num"><?php echo esc_html(infinity_aud_pct($c['acted'], $c['sessions'])); ?>%</td>
                                </tr>
                            <?php endforeach; ?>
                            </tbody>
                        </table>
                    <?php endif; ?>
                </div>
            </div>
        </section>

        <section class="aud-panel">
            <h2><?php esc_html_e('Where they land, and what happens next', 'infinity'); ?></h2>
            <p class="aud-help"><?php esc_html_e('The first page of each visit. Bounced = left without engaging. A high bounce on a page people reach from search usually means the page doesn’t match what they searched for, or the answer is too far down.', 'infinity'); ?></p>
            <table class="widefat striped aud-t">
                <thead><tr>
                    <th><?php esc_html_e('Landing page', 'infinity'); ?></th>
                    <th class="num"><?php esc_html_e('Visits', 'infinity'); ?></th>
                    <th><?php esc_html_e('Arrived from', 'infinity'); ?></th>
                    <th class="num"><?php esc_html_e('Bounced', 'infinity'); ?></th>
                    <th class="num"><?php esc_html_e('Went on', 'infinity'); ?></th>
                    <th class="num"><?php esc_html_e('Active time', 'infinity'); ?></th>
                    <th><?php esc_html_e('Most common next page', 'infinity'); ?></th>
                </tr></thead>
                <tbody>
                <?php foreach (array_slice($cur['landing'], 0, 15, true) as $path => $l) :
                    $bounce = 100 - infinity_aud_pct($l['engaged'], $l['sessions']);
                    $next   = $l['next'] ? key($l['next']) : ''; ?>
                    <tr>
                        <td><?php infinity_aud_page_cell($path); ?><?php if ('404' === $l['ctype']) : ?><span class="aud-sub aud-flag"><?php esc_html_e('Page not found', 'infinity'); ?></span><?php endif; ?></td>
                        <td class="num"><?php echo esc_html(number_format_i18n($l['sessions'])); ?></td>
                        <td><?php infinity_aud_mix($l['ch'], $l['sessions']); ?></td>
                        <td class="num<?php echo $n && $bounce >= 100 - $eng_rate + 15 && $l['sessions'] >= 10 ? ' aud-flag' : ''; ?>"><?php echo esc_html($bounce); ?>%</td>
                        <td class="num"><?php echo esc_html(infinity_aud_pct($l['onward'], $l['sessions'])); ?>%</td>
                        <td class="num"><?php echo esc_html(infinity_aud_duration($l['eng'] / $l['sessions'])); ?></td>
                        <td><?php if ($next) : ?><?php infinity_aud_page_cell($next); ?> <span class="aud-sub"><?php echo esc_html(sprintf(__('%d%% of those who went on', 'infinity'), infinity_aud_pct($l['next'][$next], $l['onward']))); ?></span><?php else : ?>—<?php endif; ?></td>
                    </tr>
                <?php endforeach; ?>
                <?php if (!$cur['landing']) : ?><tr><td colspan="7"><?php esc_html_e('No data yet.', 'infinity'); ?></td></tr><?php endif; ?>
                </tbody>
            </table>

            <div class="aud-cols">
                <div>
                    <h3><?php esc_html_e('Common journeys', 'infinity'); ?></h3>
                    <p class="aud-help"><?php esc_html_e('The first three pages of visits that saw more than one.', 'infinity'); ?></p>
                    <table class="widefat striped aud-t">
                        <tbody>
                        <?php foreach ($cur['journeys'] as $j => $c) : ?>
                            <tr><td class="aud-path"><?php echo esc_html($j); ?></td><td class="num"><?php echo esc_html(number_format_i18n($c)); ?></td></tr>
                        <?php endforeach; ?>
                        <?php if (!$cur['journeys']) : ?><tr><td><?php esc_html_e('No multi-page visits yet.', 'infinity'); ?></td></tr><?php endif; ?>
                        </tbody>
                    </table>
                </div>
                <div>
                    <h3><?php esc_html_e('How deep visits go', 'infinity'); ?></h3>
                    <table class="widefat aud-t aud-depth">
                        <tbody>
                        <?php foreach ($cur['depth'] as $d => $c) :
                            $pct = infinity_aud_pct($c, $n); ?>
                            <tr>
                                <td><?php echo esc_html(5 === $d ? __('5+ pages', 'infinity') : sprintf(_n('%d page', '%d pages', $d, 'infinity'), $d)); ?></td>
                                <td><div class="aud-meter" data-tip="<?php echo esc_attr(sprintf('%s: %s (%s%%)', 5 === $d ? '5+' : $d, number_format_i18n($c), $pct)); ?>"><i style="width:<?php echo esc_attr($pct); ?>%"></i></div></td>
                                <td class="num"><?php echo esc_html($pct); ?>%</td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </section>

        <section class="aud-panel">
            <h2><?php esc_html_e('What they look for', 'infinity'); ?></h2>
            <p class="aud-help"><?php printf(
                esc_html__('%1$s searches in %2$s visits (%3$s%% of visits). Searches that find nothing are the clearest signal of content people want and can’t find.', 'infinity'),
                esc_html(number_format_i18n($cur['searches'])), esc_html(number_format_i18n($cur['search_sessions'])), esc_html(infinity_aud_pct($cur['search_sessions'], $n, 1))
            ); ?></p>
            <?php
            $zero = array_filter($cur['terms'], function ($t) {
                return $t['zero'] > 0;
            });
            ?>
            <div class="aud-cols">
                <div>
                    <h3><?php esc_html_e('Top searches', 'infinity'); ?></h3>
                    <table class="widefat striped aud-t">
                        <thead><tr><th><?php esc_html_e('Search', 'infinity'); ?></th><th class="num"><?php esc_html_e('Times', 'infinity'); ?></th><th class="num"><?php esc_html_e('Results', 'infinity'); ?></th></tr></thead>
                        <tbody>
                        <?php foreach (array_slice($cur['terms'], 0, 15, true) as $q => $t) : ?>
                            <tr>
                                <td><a href="<?php echo esc_url(add_query_arg('s', rawurlencode($q), home_url('/'))); ?>" target="_blank" rel="noopener"><?php echo esc_html($q); ?></a></td>
                                <td class="num"><?php echo esc_html(number_format_i18n($t['n'])); ?></td>
                                <td class="num<?php echo $t['zero'] ? ' aud-flag' : ''; ?>"><?php echo isset($t['res']) ? esc_html($t['res'] ? number_format_i18n($t['res']) : __('none', 'infinity')) : '—'; ?></td>
                            </tr>
                        <?php endforeach; ?>
                        <?php if (!$cur['terms']) : ?><tr><td colspan="3"><?php esc_html_e('No searches yet.', 'infinity'); ?></td></tr><?php endif; ?>
                        </tbody>
                    </table>
                </div>
                <div>
                    <h3><?php esc_html_e('Searches that found nothing', 'infinity'); ?></h3>
                    <table class="widefat striped aud-t">
                        <tbody>
                        <?php foreach (array_slice($zero, 0, 15, true) as $q => $t) : ?>
                            <tr><td><?php echo esc_html($q); ?></td><td class="num"><?php echo esc_html(sprintf(_n('%d time', '%d times', $t['zero'], 'infinity'), $t['zero'])); ?></td></tr>
                        <?php endforeach; ?>
                        <?php if (!$zero) : ?><tr><td><?php esc_html_e('None: every search found something.', 'infinity'); ?></td></tr><?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </section>

        <section class="aud-panel">
            <h2><?php esc_html_e('What they read', 'infinity'); ?></h2>
            <p class="aud-help"><?php esc_html_e('Read = scrolled 75% of the page and spent 30+ seconds on it. Views alone say a title worked; reads say the page did.', 'infinity'); ?></p>
            <?php
            $sections = array_filter($cur['sections'], function ($s) {
                return !empty($s['views']);
            });
            uasort($sections, function ($a, $b) {
                return $b['views'] - $a['views'];
            });
            $articles = array_filter($cur['pages'], function ($p) {
                return isset($p['ctype']) && !in_array($p['ctype'], array('home', 'archive', 'search', '404', 'projects'), true) && !empty($p['exits']);
            });
            uasort($articles, function ($a, $b) {
                return $b['reads'] - $a['reads'] ?: (isset($b['views']) ? $b['views'] : 0) - (isset($a['views']) ? $a['views'] : 0);
            });
            ?>
            <div class="aud-cols">
                <div>
                    <h3><?php esc_html_e('By section', 'infinity'); ?></h3>
                    <table class="widefat striped aud-t">
                        <thead><tr><th><?php esc_html_e('Section', 'infinity'); ?></th><th class="num"><?php esc_html_e('Views', 'infinity'); ?></th><th class="num"><?php esc_html_e('Active time', 'infinity'); ?></th><th class="num"><?php esc_html_e('Read', 'infinity'); ?></th></tr></thead>
                        <tbody>
                        <?php foreach (array_slice($sections, 0, 15, true) as $key => $s) : ?>
                            <tr>
                                <td><?php echo esc_html(infinity_aud_section_label($key)); ?></td>
                                <td class="num"><?php echo esc_html(number_format_i18n($s['views'])); ?></td>
                                <td class="num"><?php echo empty($s['exits']) ? '—' : esc_html(infinity_aud_duration($s['eng_sum'] / $s['exits'])); ?></td>
                                <td class="num"><?php echo empty($s['exits']) ? '—' : esc_html(infinity_aud_pct($s['reads'], $s['exits'])) . '%'; ?></td>
                            </tr>
                        <?php endforeach; ?>
                        <?php if (!$sections) : ?><tr><td colspan="4"><?php esc_html_e('Sections appear for views recorded from this version on.', 'infinity'); ?></td></tr><?php endif; ?>
                        </tbody>
                    </table>
                </div>
                <div>
                    <h3><?php esc_html_e('Most-read pages', 'infinity'); ?></h3>
                    <table class="widefat striped aud-t">
                        <thead><tr><th><?php esc_html_e('Page', 'infinity'); ?></th><th class="num"><?php esc_html_e('Views', 'infinity'); ?></th><th class="num"><?php esc_html_e('Reads', 'infinity'); ?></th><th class="num"><?php esc_html_e('Read rate', 'infinity'); ?></th></tr></thead>
                        <tbody>
                        <?php foreach (array_slice($articles, 0, 12, true) as $path => $p) : ?>
                            <tr>
                                <td><?php infinity_aud_page_cell($path); ?></td>
                                <td class="num"><?php echo esc_html(number_format_i18n(isset($p['views']) ? $p['views'] : 0)); ?></td>
                                <td class="num"><?php echo esc_html(number_format_i18n($p['reads'])); ?></td>
                                <td class="num"><?php echo esc_html(infinity_aud_pct($p['reads'], $p['exits'])); ?>%</td>
                            </tr>
                        <?php endforeach; ?>
                        <?php if (!$articles) : ?><tr><td colspan="4"><?php esc_html_e('No data yet.', 'infinity'); ?></td></tr><?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </section>

        <section class="aud-panel">
            <h2><?php esc_html_e('When and who', 'infinity'); ?></h2>
            <div class="aud-cols">
                <div>
                    <h3><?php esc_html_e('Visits by weekday and hour (site time)', 'infinity'); ?></h3>
                    <?php infinity_aud_heatmap($cur['heat']); ?>
                </div>
                <div>
                    <h3><?php esc_html_e('Devices', 'infinity'); ?></h3>
                    <table class="widefat striped aud-t">
                        <thead><tr><th><?php esc_html_e('Device', 'infinity'); ?></th><th class="num"><?php esc_html_e('Visits', 'infinity'); ?></th><th class="num"><?php esc_html_e('Share', 'infinity'); ?></th><th class="num"><?php esc_html_e('Engaged', 'infinity'); ?></th></tr></thead>
                        <tbody>
                        <?php foreach ($cur['devices'] as $dev => $c) : ?>
                            <tr><td><?php echo esc_html(ucfirst($dev)); ?></td><td class="num"><?php echo esc_html(number_format_i18n($c['sessions'])); ?></td><td class="num"><?php echo esc_html(infinity_aud_pct($c['sessions'], $n)); ?>%</td><td class="num"><?php echo esc_html(infinity_aud_pct($c['engaged'], $c['sessions'])); ?>%</td></tr>
                        <?php endforeach; ?>
                        <?php foreach (array('new' => __('New visitors', 'infinity'), 'ret' => __('Returning visitors', 'infinity')) as $k => $label) :
                            if (empty($cur['visitor'][$k])) {
                                continue;
                            }
                            $c = $cur['visitor'][$k]; ?>
                            <tr><td><?php echo esc_html($label); ?></td><td class="num"><?php echo esc_html(number_format_i18n($c['sessions'])); ?></td><td class="num"><?php echo esc_html(infinity_aud_pct($c['sessions'], $vis_known)); ?>%</td><td class="num"><?php echo esc_html(infinity_aud_pct($c['engaged'], $c['sessions'])); ?>%</td></tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                    <h3><?php esc_html_e('Where in the world', 'infinity'); ?></h3>
                    <p class="aud-help"><?php esc_html_e('From the browser’s time zone, not an IP address: the zone’s main city, so nearby places count there too.', 'infinity'); ?></p>
                    <table class="widefat striped aud-t">
                        <tbody>
                        <?php $tz_total = array_sum($cur['regions']);
                        foreach (array_slice($cur['tz'], 0, 10, true) as $tz => $c) : ?>
                            <tr><td><?php echo esc_html(infinity_aud_tz_label($tz)); ?></td><td class="num"><?php echo esc_html(number_format_i18n($c)); ?></td><td class="num"><?php echo esc_html(infinity_aud_pct($c, $tz_total)); ?>%</td></tr>
                        <?php endforeach; ?>
                        <?php if (!$cur['tz']) : ?><tr><td><?php esc_html_e('Appears for visits recorded from this version on.', 'infinity'); ?></td></tr><?php endif; ?>
                        </tbody>
                    </table>
                    <?php if ($cur['lang']) : ?>
                        <p class="aud-help"><strong><?php esc_html_e('Languages:', 'infinity'); ?></strong>
                            <?php
                            $lang_total = array_sum($cur['lang']);
                            $bits       = array();
                            foreach (array_slice($cur['lang'], 0, 6, true) as $l => $c) {
                                $bits[] = $l . ' ' . infinity_aud_pct($c, $lang_total) . '%';
                            }
                            echo esc_html(implode(' · ', $bits));
                            ?>
                        </p>
                    <?php endif; ?>
                </div>
            </div>
        </section>

        <section class="aud-panel">
            <h2><?php esc_html_e('Broken links people hit', 'infinity'); ?></h2>
            <table class="widefat striped aud-t">
                <thead><tr><th><?php esc_html_e('Missing page', 'infinity'); ?></th><th class="num"><?php esc_html_e('Hits', 'infinity'); ?></th><th><?php esc_html_e('Linked from', 'infinity'); ?></th></tr></thead>
                <tbody>
                <?php foreach (array_slice($cur['notfound'], 0, 10, true) as $path => $nf) : ?>
                    <tr>
                        <td class="aud-path"><?php echo esc_html($path); ?></td>
                        <td class="num"><?php echo esc_html(number_format_i18n($nf['hits'])); ?></td>
                        <td><?php
                            $refs = array();
                            foreach (array_slice($nf['refs'], 0, 3, true) as $r => $c) {
                                $refs[] = $r . ' (' . $c . ')';
                            }
                            echo esc_html(implode(', ', $refs));
                        ?></td>
                    </tr>
                <?php endforeach; ?>
                <?php if (!$cur['notfound']) : ?><tr><td colspan="3"><?php esc_html_e('No missing pages hit. 404s are recorded from this version on.', 'infinity'); ?></td></tr><?php endif; ?>
                </tbody>
            </table>
        </section>

        <p class="aud-help" style="margin-top:20px">
            <?php printf(
                esc_html__('Anonymous and cookieless: no IP addresses, user agents or identifiers are stored. “Returning” is a yes/no flag in the visitor’s browser, location comes from the browser’s time zone, and search terms that look like an email address or phone number are dropped. Only logged-out visitors are counted; events are pruned after %d days.', 'infinity'),
                (int) INFINITY_RUM_RETENTION_DAYS
            ); ?>
        </p>
    </div>
    <?php
    infinity_aud_tooltip_script();
}

/* -------------------------------------------------------------------------
 * Pieces
 * ---------------------------------------------------------------------- */

/** A path with its post title above it, linked to the live page. */
function infinity_aud_page_cell($path) {
    $title = infinity_aud_title($path);
    echo '<a class="aud-page" href="' . esc_url(home_url($path)) . '" target="_blank" rel="noopener">';
    if ($title && '/' !== $path) {
        echo '<span>' . esc_html($title) . '</span><code>' . esc_html($path) . '</code>';
    } else {
        echo '<span>' . esc_html($title ? $title : $path) . '</span>';
    }
    echo '</a>';
}

/** A thin stacked bar of the channels a page's visitors came from. */
function infinity_aud_mix($mix, $total) {
    $chs = infinity_aud_channels();
    echo '<div class="aud-mix">';
    foreach ($chs as $k => $c) {
        if (empty($mix[$k])) {
            continue;
        }
        $pct = infinity_aud_pct($mix[$k], $total, 1);
        printf(
            '<i style="flex-basis:%1$s%%;background:%2$s" data-tip="%3$s"></i>',
            esc_attr($pct), esc_attr($c[1]), esc_attr(sprintf('%s: %s (%s%%)', $c[0], number_format_i18n($mix[$k]), round($pct)))
        );
    }
    echo '</div>';
    $top = key($mix);
    if ($top && isset($chs[$top])) {
        echo '<span class="aud-sub">' . esc_html(sprintf(__('mostly %s', 'infinity'), $chs[$top][0])) . '</span>';
    }
}

/** Daily visits stacked by channel, with a legend. */
function infinity_aud_daily_chart($daily, $days, $now) {
    $chs   = infinity_aud_channels();
    $end   = strtotime(substr($now, 0, 10));
    $max   = 1;
    $dates = array();
    for ($i = $days - 1; $i >= 0; $i--) {
        $d         = date('Y-m-d', $end - $i * DAY_IN_SECONDS);
        $dates[$d] = isset($daily[$d]) ? $daily[$d] : array();
        $max       = max($max, array_sum($dates[$d]));
    }
    $used = array();
    foreach ($dates as $row) {
        foreach ($row as $k => $v) {
            $used[$k] = true;
        }
    }
    echo '<div class="aud-legend">';
    foreach ($chs as $k => $c) {
        if (!empty($used[$k])) {
            echo '<span><i style="background:' . esc_attr($c[1]) . '"></i>' . esc_html($c[0]) . '</span>';
        }
    }
    echo '</div>';
    echo '<div class="aud-daily" role="img" aria-label="' . esc_attr__('Daily visits by channel; the Channels table below has the same numbers.', 'infinity') . '">';
    foreach ($dates as $d => $row) {
        $total = array_sum($row);
        $tip   = date_i18n('D j M', strtotime($d)) . ': ' . number_format_i18n($total) . ' ' . __('visits', 'infinity');
        foreach ($chs as $k => $c) {
            if (!empty($row[$k])) {
                $tip .= "\n" . $c[0] . ': ' . number_format_i18n($row[$k]);
            }
        }
        echo '<div class="aud-day" data-tip="' . esc_attr($tip) . '"><div class="aud-stack" style="height:' . esc_attr(round(100 * $total / $max, 1)) . '%">';
        foreach (array_reverse($chs, true) as $k => $c) {
            if (!empty($row[$k])) {
                echo '<i style="flex-grow:' . esc_attr($row[$k]) . ';background:' . esc_attr($c[1]) . '"></i>';
            }
        }
        echo '</div></div>';
    }
    echo '</div>';
    $first = array_key_first($dates);
    echo '<div class="aud-axis"><span>' . esc_html(date_i18n('j M', strtotime($first))) . '</span><span>' . esc_html(sprintf(__('peak %s/day', 'infinity'), number_format_i18n($max))) . '</span><span>' . esc_html(date_i18n('j M', $end)) . '</span></div>';
}

/** Weekday × hour grid, one blue ramp from few visits to many. */
function infinity_aud_heatmap($heat) {
    global $wp_locale;
    $ramp = array('#f0f4f9', '#cce3fd', '#9dc8f7', '#6aabf1', '#338ced', '#2370cd', '#1757ac', '#0e3d7e');
    $max  = 0;
    foreach ($heat as $hours) {
        $max = max($max, max($hours));
    }
    $start = (int) get_option('start_of_week', 1);
    echo '<div class="aud-heat" role="img" aria-label="' . esc_attr__('Visits by weekday and hour of day', 'infinity') . '">';
    echo '<span></span>';
    for ($h = 0; $h < 24; $h++) {
        echo '<span class="aud-hh">' . ($h % 3 === 0 ? esc_html(date_i18n('ga', mktime($h, 0))) : '') . '</span>';
    }
    for ($i = 0; $i < 7; $i++) {
        $dow = ($start + $i) % 7;
        echo '<span class="aud-dd">' . esc_html($wp_locale->get_weekday_abbrev($wp_locale->get_weekday($dow))) . '</span>';
        for ($h = 0; $h < 24; $h++) {
            $c    = isset($heat[$dow][$h]) ? $heat[$dow][$h] : 0;
            $step = $max && $c ? 1 + (int) floor(($c / $max) * (count($ramp) - 1.001)) : 0;
            printf(
                '<i style="background:%1$s" data-tip="%2$s"></i>',
                esc_attr($ramp[min($step, count($ramp) - 1)]),
                esc_attr(sprintf('%s %s–%s: %s', $wp_locale->get_weekday($dow), date_i18n('ga', mktime($h, 0)), date_i18n('ga', mktime(($h + 1) % 24, 0)), number_format_i18n($c)))
            );
        }
    }
    echo '</div>';
    echo '<div class="aud-ramp"><span>' . esc_html__('fewer', 'infinity') . '</span>';
    foreach ($ramp as $col) {
        echo '<i style="background:' . esc_attr($col) . '"></i>';
    }
    echo '<span>' . esc_html(sprintf(__('more (max %s)', 'infinity'), number_format_i18n($max))) . '</span></div>';
}

function infinity_aud_styles() {
    ?>
    <style>
        .aud{--ink:#1d2327;--ink2:#646970;--line:#dcdcde;--surface:#fff;max-width:1400px}
        .aud-lede{color:var(--ink2);margin:4px 0 12px;font-size:14px}
        .aud-bar{display:flex;gap:6px;align-items:center;flex-wrap:wrap}
        .aud-note{color:var(--ink2);margin-left:8px}
        .aud-cards{display:grid;grid-template-columns:repeat(auto-fill,minmax(140px,1fr));gap:12px;margin:16px 0}
        .aud-card{background:var(--surface);border:1px solid var(--line);border-radius:6px;padding:14px}
        .aud-card h3{margin:0 0 6px;font-size:12px;color:var(--ink2);text-transform:uppercase;letter-spacing:.04em}
        .aud-card .v{font-size:26px;font-weight:600;line-height:1.1;color:var(--ink)}
        .aud-card .d{color:var(--ink2);font-size:12px;margin-top:4px;min-height:1em}
        .aud-panel{background:var(--surface);border:1px solid var(--line);border-radius:6px;padding:4px 18px 18px;margin:18px 0}
        .aud-panel h2{font-size:17px;margin:14px 0 6px}
        .aud-panel h3{font-size:13px;margin:16px 0 4px}
        .aud-help{color:var(--ink2);margin:4px 0 8px;max-width:80ch}
        .aud-cols{display:grid;grid-template-columns:1fr 1fr;gap:24px;align-items:start}
        @media (max-width:1100px){.aud-cols{grid-template-columns:1fr}}
        .aud-t td,.aud-t th{vertical-align:middle}
        .aud-t .num{text-align:right;white-space:nowrap;font-variant-numeric:tabular-nums}
        .aud-dl{color:var(--ink2)}
        .aud-flag{font-weight:600;color:#b32d2e}
        .aud-flag::before{content:"⚠ ";font-weight:400}
        .aud-sub{display:block;color:var(--ink2);font-size:12px}
        .aud-page span{display:block}
        .aud-page code{font-size:11px;background:none;padding:0;color:var(--ink2)}
        .aud-path{font-family:Menlo,Consolas,monospace;font-size:12px;word-break:break-all}
        .aud-sw{display:inline-block;width:10px;height:10px;border-radius:2px;margin-right:8px;vertical-align:-1px}
        .aud-insights{margin:6px 0 4px;padding:0;list-style:none}
        .aud-insights li{padding:9px 0;border-top:1px solid #f0f0f1;font-size:14px;line-height:1.5}
        .aud-insights li:first-child{border-top:0}
        .aud-kind{display:inline-block;min-width:86px;font-size:11px;font-weight:600;text-transform:uppercase;letter-spacing:.04em;color:var(--ink2)}
        .aud-kind-fix{color:#b32d2e}.aud-kind-opportunity{color:#00801b}
        .aud-legend{display:flex;flex-wrap:wrap;gap:14px;margin:8px 0;color:var(--ink)}
        .aud-legend i{display:inline-block;width:10px;height:10px;border-radius:2px;margin-right:6px;vertical-align:-1px}
        .aud-daily{display:flex;align-items:flex-end;gap:2px;height:150px;border-bottom:1px solid var(--line);padding-top:6px}
        .aud-day{flex:1;height:100%;display:flex;align-items:flex-end;cursor:default}
        .aud-day:hover{background:#f6f7f7}
        .aud-stack{width:100%;display:flex;flex-direction:column;gap:2px;min-height:2px}
        .aud-stack i{display:block;min-height:1px}
        .aud-stack i:first-child{border-radius:4px 4px 0 0}
        .aud-axis{display:flex;justify-content:space-between;color:var(--ink2);font-size:11px;margin:4px 0 8px}
        .aud-mix{display:flex;gap:2px;height:8px;width:120px;margin:2px 0}
        .aud-mix i{display:block;height:100%;min-width:2px}
        .aud-mix i:first-child{border-radius:4px 0 0 4px}.aud-mix i:last-child{border-radius:0 4px 4px 0}
        .aud-meter{background:#f0f0f1;border-radius:4px;height:12px;overflow:hidden;min-width:140px}
        .aud-meter i{display:block;height:100%;background:#257de0;border-radius:0 4px 4px 0}
        .aud-depth td:first-child{width:90px}
        .aud-heat{display:grid;grid-template-columns:34px repeat(24,minmax(0,1fr));gap:2px;align-items:center}
        .aud-heat i{display:block;aspect-ratio:1;border-radius:2px;min-height:12px}
        .aud-hh{font-size:10px;color:var(--ink2);white-space:nowrap;overflow:visible;width:0}
        .aud-dd{font-size:11px;color:var(--ink2)}
        .aud-ramp{display:flex;align-items:center;gap:2px;margin-top:8px;font-size:11px;color:var(--ink2)}
        .aud-ramp i{width:16px;height:10px;border-radius:2px;display:inline-block}
        .aud-ramp span{margin:0 6px}
        .aud-tip{position:fixed;z-index:100000;pointer-events:none;background:#1d2327;color:#fff;padding:6px 9px;border-radius:4px;font-size:12px;line-height:1.45;white-space:pre-line;max-width:260px;box-shadow:0 2px 8px rgba(0,0,0,.2)}
    </style>
    <?php
}

/** One tooltip for every [data-tip] mark on the page (bars, cells, mixes). */
function infinity_aud_tooltip_script() {
    ?>
    <script>
    (function () {
        var tip = document.createElement('div');
        tip.className = 'aud-tip';
        tip.hidden = true;
        document.body.appendChild(tip);
        var root = document.querySelector('.aud');
        root.addEventListener('pointermove', function (e) {
            var el = e.target.closest('[data-tip]');
            if (!el) { tip.hidden = true; return; }
            tip.textContent = el.getAttribute('data-tip');
            tip.hidden = false;
            var x = e.clientX + 14, y = e.clientY + 14;
            if (x + tip.offsetWidth > innerWidth - 8) x = e.clientX - tip.offsetWidth - 14;
            if (y + tip.offsetHeight > innerHeight - 8) y = e.clientY - tip.offsetHeight - 14;
            tip.style.left = x + 'px';
            tip.style.top = y + 'px';
        });
        root.addEventListener('pointerleave', function () { tip.hidden = true; });
    })();
    </script>
    <?php
}
