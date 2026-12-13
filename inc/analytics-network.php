<?php
/**
 * All four sites in one view: daily GA4 numbers for elliottelford.com,
 * Parker's Physics, Explore the Universe 2175 and Telford Landscaping,
 * for the Analytics overview's trend chart and site cards and the
 * Dashboard widget.
 *
 * It reads the same four GA4 properties as the emailed rollups
 * (tools/ga4-sites.json, tools/ga4-rollup.mjs), with the same kind of
 * credential: a Google service account that has the Viewer role on each
 * property. WordPress signs in as that account and calls the GA4 Data
 * API directly, so no plugin and no Site Kit connection is needed.
 *
 * The key is read only from wp-config.php (or the server environment),
 * never from the database and never through an admin screen:
 *
 *   define('INFINITY_GA_SERVICE_ACCOUNT', '...');  // the JSON key, raw or base64
 *   define('INFINITY_GA_SERVICE_ACCOUNT_FILE', '/path/to/key.json'); // or a file
 *
 * or the GA_SERVICE_ACCOUNT_KEY environment variable, the same value as
 * the GitHub Actions secret. A file must sit outside the web root; on
 * WP Engine, where the SFTP root is the web root, use the constant.
 *
 * The access token lives only in memory for the request that fetched
 * it. Reports are cached for an hour and refreshed hourly by WP-Cron, so
 * pages almost never wait on Google. Errors keep only a short code and
 * the HTTP status, never Google's response body.
 *
 * @package Infinity
 * @since 3.28.0
 */

if (!defined('ABSPATH')) {
    exit;
}

/** Bump when the cached report's shape changes. */
const INFINITY_NET_REPORT_VERSION = 1;

/**
 * The four sites, as in tools/ga4-sites.json (tools/ is not deployed, so
 * the list lives here too; tools/analytics-network-test.php checks the
 * two agree). Colours follow the site, never its rank.
 *
 * @return array key => array(name, domain, match, propertyId, outcomes, hub, color)
 */
function infinity_net_sites() {
    $sites = array(
        'hub' => array(
            'name'       => 'elliottelford.com',
            'domain'     => 'elliottelford.com',
            'match'      => 'elliottelford',
            'propertyId' => '338066556',
            'outcomes'   => array('wishlist_click', 'project_click', 'sign_up'),
            'hub'        => true,
            'color'      => '#257de0',
        ),
        'parkers' => array(
            'name'       => "Parker's Physics",
            'domain'     => 'parkersphysics.com',
            'match'      => 'parkersphysics',
            'propertyId' => '459092653',
            'outcomes'   => array('sign_up'),
            'hub'        => false,
            'color'      => '#f47230',
        ),
        'etu' => array(
            'name'       => 'Explore the Universe 2175',
            'domain'     => 'exploretheuniverse2175.com',
            'match'      => 'exploretheuniverse2175',
            'propertyId' => '517881062',
            'outcomes'   => array('wishlist_steam', 'sign_up'),
            'hub'        => false,
            'color'      => '#6a4ce2',
        ),
        'landscaping' => array(
            'name'       => 'Telford Landscaping',
            'domain'     => 'telfordlandscaping.com',
            'match'      => 'telfordlandscaping',
            'propertyId' => '519122527',
            'outcomes'   => array('generate_lead', 'contact_click'),
            'hub'        => false,
            'color'      => '#008a17',
        ),
    );
    return apply_filters('infinity_net_sites', $sites);
}

/** What each site's outcomes are called on the cards. */
function infinity_net_outcome_label($event) {
    $labels = array(
        'wishlist_click' => __('wishlist clicks', 'infinity'),
        'project_click'  => __('project clicks', 'infinity'),
        'sign_up'        => __('signups', 'infinity'),
        'wishlist_steam' => __('Steam wishlists', 'infinity'),
        'generate_lead'  => __('leads', 'infinity'),
        'contact_click'  => __('contact clicks', 'infinity'),
    );
    return isset($labels[$event]) ? $labels[$event] : str_replace('_', ' ', $event);
}

/* -------------------------------------------------------------------------
 * Credentials and sign-in
 * ---------------------------------------------------------------------- */

/**
 * The service account key, from wp-config.php or the environment.
 *
 * @return array|WP_Error array(client_email, private_key) or why not.
 */
function infinity_net_account() {
    $raw = '';
    if (defined('INFINITY_GA_SERVICE_ACCOUNT') && INFINITY_GA_SERVICE_ACCOUNT) {
        $raw = (string) INFINITY_GA_SERVICE_ACCOUNT;
    } elseif (defined('INFINITY_GA_SERVICE_ACCOUNT_FILE') && INFINITY_GA_SERVICE_ACCOUNT_FILE) {
        $file = (string) INFINITY_GA_SERVICE_ACCOUNT_FILE;
        if (!is_readable($file)) {
            return new WP_Error('infinity_net_key_unreadable', __('The key file named in INFINITY_GA_SERVICE_ACCOUNT_FILE cannot be read.', 'infinity'));
        }
        $raw = (string) file_get_contents($file);
    } elseif (getenv('GA_SERVICE_ACCOUNT_KEY')) {
        $raw = (string) getenv('GA_SERVICE_ACCOUNT_KEY');
    }
    $raw = trim($raw);
    if ('' === $raw) {
        return new WP_Error('infinity_net_no_key', __('No Google service account key is configured.', 'infinity'));
    }
    if ('{' !== $raw[0]) {
        $raw = (string) base64_decode($raw, true);
    }
    $acct = json_decode($raw, true);
    if (!is_array($acct) || empty($acct['client_email']) || empty($acct['private_key'])) {
        return new WP_Error('infinity_net_bad_key', __('The service account key is not valid JSON with client_email and private_key.', 'infinity'));
    }
    return array(
        'client_email' => (string) $acct['client_email'],
        'private_key'  => str_replace('\n', "\n", (string) $acct['private_key']),
    );
}

/** Whether a key is configured at all (without checking it works). */
function infinity_net_configured() {
    return !is_wp_error(infinity_net_account());
}

function infinity_net_b64url($s) {
    return rtrim(strtr(base64_encode($s), '+/', '-_'), '=');
}

/**
 * The signed JWT a service account trades for an access token.
 *
 * @param array $acct From infinity_net_account().
 * @param int   $now  Unix time (for tests).
 * @return string|WP_Error
 */
function infinity_net_assertion($acct, $now = null) {
    if (!function_exists('openssl_sign')) {
        return new WP_Error('infinity_net_no_openssl', __('PHP’s OpenSSL extension is needed to sign in to Google.', 'infinity'));
    }
    $now    = null === $now ? time() : (int) $now;
    $head   = infinity_net_b64url(wp_json_encode(array('alg' => 'RS256', 'typ' => 'JWT')));
    $claims = infinity_net_b64url(wp_json_encode(array(
        'iss'   => $acct['client_email'],
        'scope' => 'https://www.googleapis.com/auth/analytics.readonly',
        'aud'   => 'https://oauth2.googleapis.com/token',
        'iat'   => $now,
        'exp'   => $now + 3600,
    )));
    $key = openssl_pkey_get_private($acct['private_key']);
    if (!$key) {
        return new WP_Error('infinity_net_bad_key', __('The service account’s private key could not be read.', 'infinity'));
    }
    $sig = '';
    if (!openssl_sign($head . '.' . $claims, $sig, $key, OPENSSL_ALGO_SHA256)) {
        return new WP_Error('infinity_net_sign_failed', __('Signing in to Google failed.', 'infinity'));
    }
    return $head . '.' . $claims . '.' . infinity_net_b64url($sig);
}

/**
 * POST JSON or a form to Google; the decoded reply or a short error.
 * The infinity_net_pre_request filter can answer instead (tests).
 */
function infinity_net_http($url, $body, $token = '') {
    $pre = apply_filters('infinity_net_pre_request', null, $url, $body);
    if (null !== $pre) {
        return $pre;
    }
    $args = array('timeout' => 15, 'redirection' => 0);
    if ($token) {
        $args['headers'] = array('Authorization' => 'Bearer ' . $token, 'Content-Type' => 'application/json');
        $args['body']    = wp_json_encode($body);
    } else {
        $args['body'] = $body;
    }
    $res = wp_remote_post($url, $args);
    if (is_wp_error($res)) {
        return new WP_Error('infinity_net_network', __('Could not reach Google.', 'infinity'));
    }
    $code = (int) wp_remote_retrieve_response_code($res);
    $data = json_decode(wp_remote_retrieve_body($res), true);
    if ($code < 200 || $code >= 300 || !is_array($data)) {
        // Google's message is not passed on: it can name the account,
        // the property or the request. The status says enough.
        $why = 403 === $code ? __('Google refused access (HTTP 403): the service account needs the Viewer role on this property.', 'infinity')
            : (401 === $code || 400 === $code ? sprintf(__('Google rejected the sign-in (HTTP %d): check the service account key.', 'infinity'), $code)
            : sprintf(__('Google answered HTTP %d.', 'infinity'), $code));
        return new WP_Error('infinity_net_http_' . $code, $why, array('status' => $code));
    }
    return $data;
}

/**
 * An access token for this request (kept in memory only).
 *
 * @param bool $reset Forget the token (tests, or a key changed mid-request).
 */
function infinity_net_token($reset = false) {
    static $token = null;
    if ($reset) {
        $token = null;
    }
    if (null !== $token) {
        return $token;
    }
    $acct = infinity_net_account();
    if (is_wp_error($acct)) {
        return $token = $acct;
    }
    $jwt = infinity_net_assertion($acct);
    if (is_wp_error($jwt)) {
        return $token = $jwt;
    }
    $data = infinity_net_http('https://oauth2.googleapis.com/token', array(
        'grant_type' => 'urn:ietf:params:oauth:grant-type:jwt-bearer',
        'assertion'  => $jwt,
    ));
    if (is_wp_error($data)) {
        return $token = $data;
    }
    if (empty($data['access_token']) || !is_string($data['access_token'])) {
        return $token = new WP_Error('infinity_net_no_token', __('Google did not return an access token.', 'infinity'));
    }
    return $token = $data['access_token'];
}

/**
 * One GA4 runReport, as rows of dimension and metric values.
 *
 * @return array|WP_Error List of array(dims..., metrics...).
 */
function infinity_net_run_report($property, $body) {
    $token = infinity_net_token();
    if (is_wp_error($token)) {
        return $token;
    }
    $data = infinity_net_http('https://analyticsdata.googleapis.com/v1beta/properties/' . rawurlencode($property) . ':runReport', $body, $token);
    if (is_wp_error($data)) {
        return $data;
    }
    $dims = array_map(function ($h) {
        return isset($h['name']) ? $h['name'] : '';
    }, isset($data['dimensionHeaders']) ? (array) $data['dimensionHeaders'] : array());
    $mets = array_map(function ($h) {
        return isset($h['name']) ? $h['name'] : '';
    }, isset($data['metricHeaders']) ? (array) $data['metricHeaders'] : array());
    $out = array();
    foreach (isset($data['rows']) ? (array) $data['rows'] : array() as $r) {
        $row = array();
        foreach ($dims as $i => $d) {
            $row[$d] = isset($r['dimensionValues'][$i]['value']) ? (string) $r['dimensionValues'][$i]['value'] : '';
        }
        foreach ($mets as $i => $m) {
            $row[$m] = isset($r['metricValues'][$i]['value']) ? (float) $r['metricValues'][$i]['value'] : 0.0;
        }
        $out[] = $row;
    }
    if (isset($data['rowCount']) && (int) $data['rowCount'] > count($out)) {
        return new WP_Error('infinity_net_truncated', __('Google returned only part of the report.', 'infinity'));
    }
    return $out;
}

/* -------------------------------------------------------------------------
 * The report
 * ---------------------------------------------------------------------- */

/**
 * Daily numbers for every site over $days and the $days before, ending
 * today (today is partial in GA4 for a few hours).
 *
 * @return array array('days', 'at', 'dates' => [Y-m-d...], 'sites' => key => array(
 *     'daily' => Y-m-d => array(sessions, users, engaged, views, outcomes),
 *     'cur' => totals, 'prev' => totals, 'outcomes' => event => [cur, prev],
 *     'from_hub' => [cur, prev] | null, 'error' => string|null))
 */
function infinity_net_compute($days) {
    $now   = current_time('timestamp');
    $end   = strtotime(date('Y-m-d', $now));
    $start = $end - (2 * $days - 1) * DAY_IN_SECONDS;
    $split = date('Y-m-d', $end - ($days - 1) * DAY_IN_SECONDS);
    $range = array(array('startDate' => date('Y-m-d', $start), 'endDate' => date('Y-m-d', $end)));
    $dates = array();
    for ($i = $days - 1; $i >= 0; $i--) {
        $dates[] = date('Y-m-d', $end - $i * DAY_IN_SECONDS);
    }
    $zero = array('sessions' => 0, 'users' => 0, 'engaged' => 0, 'views' => 0, 'outcomes' => 0);
    $ymd  = function ($d) {
        return substr($d, 0, 4) . '-' . substr($d, 4, 2) . '-' . substr($d, 6, 2);
    };
    $sites = infinity_net_sites();
    $hub   = '';
    foreach ($sites as $k => $s) {
        if (!empty($s['hub'])) {
            $hub = $s['match'];
        }
    }

    $out = array('days' => $days, 'at' => date('Y-m-d H:i:s', $now), 'dates' => $dates, 'sites' => array());
    foreach ($sites as $key => $site) {
        $r = array('daily' => array(), 'cur' => $zero, 'prev' => $zero, 'outcomes' => array(), 'from_hub' => null, 'error' => null);

        $traffic = infinity_net_run_report($site['propertyId'], array(
            'dateRanges' => $range,
            'dimensions' => array(array('name' => 'date')),
            'metrics'    => array(array('name' => 'sessions'), array('name' => 'activeUsers'), array('name' => 'engagedSessions'), array('name' => 'screenPageViews')),
            'limit'      => 400,
        ));
        if (is_wp_error($traffic)) {
            $r['error'] = $traffic->get_error_message();
            $out['sites'][$key] = $r;
            if (in_array($traffic->get_error_code(), array('infinity_net_no_key', 'infinity_net_bad_key', 'infinity_net_key_unreadable', 'infinity_net_no_openssl', 'infinity_net_http_400', 'infinity_net_http_401'), true)) {
                // Sign-in failed: every other site would fail the same way
                foreach (array_diff_key($sites, $out['sites']) as $k2 => $unused) {
                    $out['sites'][$k2] = array('error' => $r['error']) + $r;
                }
                break;
            }
            continue;
        }
        foreach ($traffic as $row) {
            $d      = $ymd($row['date']);
            $period = $d >= $split ? 'cur' : 'prev';
            $vals   = array('sessions' => (int) $row['sessions'], 'users' => (int) $row['activeUsers'], 'engaged' => (int) $row['engagedSessions'], 'views' => (int) $row['screenPageViews']);
            $r['daily'][$d] = $vals + array('outcomes' => 0);
            foreach ($vals as $m => $v) {
                $r[$period][$m] += $v;
            }
        }

        if (!empty($site['outcomes'])) {
            $events = infinity_net_run_report($site['propertyId'], array(
                'dateRanges'      => $range,
                'dimensions'      => array(array('name' => 'date'), array('name' => 'eventName')),
                'metrics'         => array(array('name' => 'eventCount')),
                'dimensionFilter' => array('filter' => array('fieldName' => 'eventName', 'inListFilter' => array('values' => array_values($site['outcomes'])))),
                'limit'           => 2000,
            ));
            if (!is_wp_error($events)) {
                foreach ($site['outcomes'] as $ev) {
                    $r['outcomes'][$ev] = array(0, 0);
                }
                foreach ($events as $row) {
                    $d      = $ymd($row['date']);
                    $n      = (int) $row['eventCount'];
                    $period = $d >= $split ? 'cur' : 'prev';
                    $r['outcomes'][$row['eventName']][$period === 'cur' ? 0 : 1] += $n;
                    $r[$period]['outcomes'] += $n;
                    if (!isset($r['daily'][$d])) {
                        $r['daily'][$d] = $zero;
                    }
                    $r['daily'][$d]['outcomes'] += $n;
                }
            }
        }

        if (empty($site['hub']) && $hub) {
            $from = infinity_net_run_report($site['propertyId'], array(
                'dateRanges'      => $range,
                'dimensions'      => array(array('name' => 'date')),
                'metrics'         => array(array('name' => 'sessions')),
                'dimensionFilter' => array('filter' => array('fieldName' => 'sessionSource', 'stringFilter' => array('matchType' => 'CONTAINS', 'value' => $hub, 'caseSensitive' => false))),
                'limit'           => 400,
            ));
            if (!is_wp_error($from)) {
                $r['from_hub'] = array(0, 0);
                foreach ($from as $row) {
                    $r['from_hub'][$ymd($row['date']) >= $split ? 0 : 1] += (int) $row['sessions'];
                }
            }
        }
        $out['sites'][$key] = $r;
    }
    return $out;
}

/**
 * The cached report: an hour when it worked, ten minutes when it did not
 * (so a fixed key shows up soon without hammering Google meanwhile).
 *
 * @return array|null null when no key is configured.
 */
function infinity_net_report($days, $refresh = false) {
    if (!infinity_net_configured()) {
        return null;
    }
    $key = 'infinity_net_' . INFINITY_NET_REPORT_VERSION . '_' . (int) $days;
    if (!$refresh) {
        $cached = get_transient($key);
        if (is_array($cached)) {
            return $cached;
        }
    }
    $data  = infinity_net_compute((int) $days);
    $fails = count(array_filter(array_column($data['sites'], 'error')));
    set_transient($key, $data, $fails ? 10 * MINUTE_IN_SECONDS : HOUR_IN_SECONDS);
    return $data;
}

/** Keep the overview's and widget's periods warm, so pages don't wait on Google. */
function infinity_net_schedule() {
    if (infinity_net_configured() && !wp_next_scheduled('infinity_net_refresh')) {
        wp_schedule_event(time() + 60, 'hourly', 'infinity_net_refresh');
    }
}
add_action('admin_init', 'infinity_net_schedule');

function infinity_net_do_refresh() {
    foreach (array(7, 30) as $days) {
        infinity_net_report($days, true);
    }
}
add_action('infinity_net_refresh', 'infinity_net_do_refresh');

/* -------------------------------------------------------------------------
 * Rendering
 * ---------------------------------------------------------------------- */

/**
 * The trend chart: one line per site, for sessions, users or outcomes
 * (buttons switch between them), with a hover column per day listing
 * every site.
 */
function infinity_net_trend_chart($net) {
    $sites   = infinity_net_sites();
    $metrics = array(
        'sessions' => __('Sessions', 'infinity'),
        'users'    => __('Users', 'infinity'),
        'views'    => __('Pageviews', 'infinity'),
        'outcomes' => __('Key events', 'infinity'),
    );
    $w = 1000;
    $h = 200;
    ?>
    <div class="ov-net-bar">
        <div class="aud-legend">
            <?php foreach ($sites as $key => $s) : if (empty($net['sites'][$key]) || $net['sites'][$key]['error']) { continue; } ?>
                <span><i style="background:<?php echo esc_attr($s['color']); ?>"></i><?php echo esc_html($s['name']); ?></span>
            <?php endforeach; ?>
        </div>
        <div class="ov-net-metric" role="group" aria-label="<?php esc_attr_e('Measure', 'infinity'); ?>">
            <?php $first = true; foreach ($metrics as $m => $label) : ?>
                <button type="button" class="button button-small<?php echo $first ? ' button-primary' : ''; ?>" data-metric="<?php echo esc_attr($m); ?>" aria-pressed="<?php echo $first ? 'true' : 'false'; ?>"><?php echo esc_html($label); ?></button>
            <?php $first = false; endforeach; ?>
        </div>
    </div>
    <?php
    $first = true;
    foreach ($metrics as $m => $label) :
        $max = 1;
        foreach ($net['sites'] as $r) {
            foreach ($net['dates'] as $d) {
                $max = max($max, isset($r['daily'][$d][$m]) ? $r['daily'][$d][$m] : 0);
            }
        }
        ?>
        <div class="ov-net-chart" data-metric="<?php echo esc_attr($m); ?>"<?php echo $first ? '' : ' hidden'; ?>>
            <div class="ov-chart">
                <div class="ov-yaxis"><span><?php echo esc_html(number_format_i18n($max)); ?></span><span><?php echo esc_html(number_format_i18n(round($max / 2))); ?></span><span>0</span></div>
                <div class="ov-plot">
                    <svg viewBox="0 0 <?php echo (int) $w; ?> <?php echo (int) $h; ?>" preserveAspectRatio="none" role="img" aria-label="<?php echo esc_attr(sprintf(__('Daily %s for each site. Hover a day for its numbers.', 'infinity'), strtolower($label))); ?>">
                        <line x1="0" x2="<?php echo (int) $w; ?>" y1="<?php echo $h / 2; ?>" y2="<?php echo $h / 2; ?>" class="ov-grid"/>
                        <?php foreach ($sites as $key => $s) :
                            if (empty($net['sites'][$key]) || $net['sites'][$key]['error']) {
                                continue;
                            }
                            $vals = array();
                            foreach ($net['dates'] as $d) {
                                $vals[] = isset($net['sites'][$key]['daily'][$d][$m]) ? $net['sites'][$key]['daily'][$d][$m] : 0;
                            }
                            ?>
                            <polyline points="<?php echo esc_attr(infinity_overview_points($vals, $w, $h, $max)); ?>" fill="none" stroke="<?php echo esc_attr($s['color']); ?>" stroke-width="2.25" vector-effect="non-scaling-stroke" stroke-linejoin="round"/>
                        <?php endforeach; ?>
                    </svg>
                    <div class="ov-hover">
                        <?php foreach ($net['dates'] as $d) :
                            $tip   = date_i18n('D j M', strtotime($d)) . ' · ' . $label;
                            $total = 0;
                            foreach ($sites as $key => $s) {
                                if (empty($net['sites'][$key]) || $net['sites'][$key]['error']) {
                                    continue;
                                }
                                $v      = isset($net['sites'][$key]['daily'][$d][$m]) ? $net['sites'][$key]['daily'][$d][$m] : 0;
                                $total += $v;
                                $tip   .= "\n" . $s['name'] . ': ' . number_format_i18n($v);
                            }
                            $tip .= "\n" . __('All sites', 'infinity') . ': ' . number_format_i18n($total);
                            ?>
                            <i data-tip="<?php echo esc_attr($tip); ?>"></i>
                        <?php endforeach; ?>
                    </div>
                </div>
            </div>
        </div>
    <?php $first = false; endforeach; ?>
    <div class="aud-axis ov-xaxis">
        <span><?php echo esc_html(date_i18n('j M', strtotime(reset($net['dates'])))); ?></span>
        <span><?php echo esc_html(date_i18n('j M', strtotime($net['dates'][(int) floor(count($net['dates']) / 2)]))); ?></span>
        <span><?php echo esc_html(date_i18n('j M', strtotime(end($net['dates'])))); ?></span>
    </div>
    <script>
    (function () {
        var root = document.currentScript.parentNode;
        root.querySelectorAll('.ov-net-metric button').forEach(function (b) {
            b.addEventListener('click', function () {
                root.querySelectorAll('.ov-net-metric button').forEach(function (o) {
                    var on = o === b;
                    o.classList.toggle('button-primary', on);
                    o.setAttribute('aria-pressed', on ? 'true' : 'false');
                });
                root.querySelectorAll('.ov-net-chart').forEach(function (c) {
                    c.hidden = c.getAttribute('data-metric') !== b.getAttribute('data-metric');
                });
            });
        });
    })();
    </script>
    <?php
}

/** One card per site: sessions with change and sparkline, then what matters there. */
function infinity_net_site_cards($net) {
    echo '<div class="ov-net-cards">';
    foreach (infinity_net_sites() as $key => $s) {
        $r = isset($net['sites'][$key]) ? $net['sites'][$key] : null;
        echo '<div class="aud-card ov-net-card" style="--site:' . esc_attr($s['color']) . '">';
        echo '<h3><a href="' . esc_url('https://' . $s['domain'] . '/') . '" target="_blank" rel="noopener">' . esc_html($s['name']) . '</a></h3>';
        if (!$r || $r['error']) {
            echo '<p class="aud-sub ov-net-err">' . esc_html($r ? $r['error'] : __('No data.', 'infinity')) . '</p></div>';
            continue;
        }
        $series = array();
        foreach ($net['dates'] as $d) {
            $series[$d] = isset($r['daily'][$d]['sessions']) ? $r['daily'][$d]['sessions'] : 0;
        }
        echo '<div class="v">' . esc_html(number_format_i18n($r['cur']['sessions'])) . ' <small>' . infinity_overview_delta_html(infinity_aud_delta($r['cur']['sessions'], $r['prev']['sessions'])) . '</small></div>'; // phpcs:ignore WordPress.Security.EscapeOutput
        echo '<div class="aud-sub">' . esc_html(sprintf(__('sessions · %1$s users · %2$s%% engaged', 'infinity'), number_format_i18n($r['cur']['users']), infinity_aud_pct($r['cur']['engaged'], $r['cur']['sessions']))) . '</div>';
        echo infinity_overview_sparkline($series, $s['color']); // phpcs:ignore WordPress.Security.EscapeOutput
        echo '<ul class="ov-net-list">';
        foreach ($r['outcomes'] as $ev => $n) {
            echo '<li><span>' . esc_html(ucfirst(infinity_net_outcome_label($ev))) . '</span><b>' . esc_html(number_format_i18n($n[0])) . ' ' . infinity_overview_delta_html(infinity_aud_delta($n[0], $n[1])) . '</b></li>'; // phpcs:ignore WordPress.Security.EscapeOutput
        }
        if (null !== $r['from_hub']) {
            echo '<li><span>' . esc_html__('Sessions from elliottelford.com', 'infinity') . '</span><b>' . esc_html(number_format_i18n($r['from_hub'][0])) . ' ' . infinity_overview_delta_html(infinity_aud_delta($r['from_hub'][0], $r['from_hub'][1])) . '</b></li>'; // phpcs:ignore WordPress.Security.EscapeOutput
        }
        echo '</ul></div>';
    }
    echo '</div>';
}

/** How to connect the other sites, shown until a key is configured. */
function infinity_net_setup_help() {
    $acct = infinity_net_account();
    ?>
    <div class="ov-net-setup">
        <h3><?php esc_html_e('Bring in Parker’s Physics, ETU and Telford Landscaping', 'infinity'); ?></h3>
        <?php if (is_wp_error($acct) && 'infinity_net_no_key' !== $acct->get_error_code()) : ?>
            <p class="aud-flag"><?php echo esc_html($acct->get_error_message()); ?></p>
        <?php endif; ?>
        <p><?php esc_html_e('This chart can show all four sites side by side from their GA4 properties, using the same Google service account as the emailed GA4 rollups (it already has the Viewer role on all four). Add its key to wp-config.php, above the “That’s all, stop editing!” line:', 'infinity'); ?></p>
        <pre>define( 'INFINITY_GA_SERVICE_ACCOUNT', '<?php esc_html_e('…the JSON key, or the same base64 text as the GA_SERVICE_ACCOUNT_KEY GitHub secret…', 'infinity'); ?>' );</pre>
        <p class="aud-sub"><?php esc_html_e('On WP Engine, edit wp-config.php over SFTP or SSH. Do not upload the key file into the site’s folders: anything there can be downloaded. The key is only read, never shown or stored in the database, and it can only read analytics.', 'infinity'); ?></p>
    </div>
    <?php
}

function infinity_net_styles() {
    ?>
    <style>
        .ov-net-bar{display:flex;justify-content:space-between;align-items:center;gap:12px;flex-wrap:wrap;margin:4px 0 8px}
        .ov-net-metric{display:flex;gap:4px}
        .ov-net-cards{display:grid;grid-template-columns:repeat(auto-fit,minmax(210px,1fr));gap:12px;margin:16px 0 6px}
        .ov-net-card{border-top:3px solid var(--site)}
        .ov-net-card h3 a{color:inherit;text-decoration:none}
        .ov-net-card .v small{font-size:12px;font-weight:500;margin-left:4px}
        .ov-net-list{margin:6px 0 0;padding:0;list-style:none;font-size:12px}
        .ov-net-list li{display:flex;justify-content:space-between;gap:8px;padding:3px 0;border-top:1px solid #f0f0f1}
        .ov-net-list b{font-weight:600;white-space:nowrap;font-variant-numeric:tabular-nums}
        .ov-net-err{color:#b32d2e}
        .ov-net-setup{border:1px dashed var(--line);border-radius:6px;padding:4px 16px 10px;margin-top:16px;background:#fbfbfc}
        .ov-net-setup h3{font-size:14px}
        .ov-net-setup pre{background:#f6f7f7;padding:8px 10px;border-radius:4px;white-space:pre-wrap;word-break:break-all;font-size:12px}
    </style>
    <?php
}
