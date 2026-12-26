<?php
/** Private homepage report. All queries use the hub's existing read-only GA4 access. */
namespace Infinity\Orbit\Analytics;
defined('ABSPATH') || exit;

const FIRST = '2026-12-26';
const LAST = '2027-01-22';
const EVENT_VIEW = 'home_article_view';
const EVENT_CLICK = 'home_article_click';

// Freeze the launch cohort so subsequent homepage edits cannot change the experiment.
const ARTICLES = [
    'leaving-yoga-learning-to-code-and-building-explore-the-universe' => 'From yoga to coding',
    'human-bone-anatomy-osteology' => 'Human bone anatomy',
    'simulating-a-black-hole' => 'Black hole simulation',
    'hinduism-vs-buddhism' => 'Hinduism vs. Buddhism',
    'turbulence-a-transmission-from-a-collapsing-star-system' => 'Turbulence',
    'real-time-magnetosphere-ring-current-simulation' => 'Earth’s magnetosphere',
    'taoism-and-modern-yoga' => 'Taoism and modern yoga',
    'the-6-major-problems-with-hinduism' => 'Caste and Hinduism',
    'recently-constructed-fences-and-gates' => 'Fences and gates',
    'parkers-physics-live-universe-map' => 'Live universe map',
];

function menu() {
    add_submenu_page('infinity-analytics', 'Homepage articles', 'Homepage articles',
        'manage_options', 'infinity-home-articles', __NAMESPACE__ . '\\render', 1);
}
add_action('admin_menu', __NAMESPACE__ . '\\menu', 23);

function within($key, $values) {
    return ['filter' => ['fieldName' => $key, 'inListFilter' => ['values' => $values]]];
}

function window($today, $week = 0) {
    $first = new \DateTimeImmutable(FIRST);
    $start = $week ? $first->modify('+' . (($week - 1) * 7) . ' days') : $first;
    $last = $week ? $start->modify('+6 days')->format('Y-m-d') : LAST;
    if ($today < $start->format('Y-m-d')) return null;
    $end = min($today, $last);
    $days = $start->diff(new \DateTimeImmutable($end))->days + 1;
    // Baseline is offset by 29 days to exclude the partial launch on December 25.
    return ['startDate' => $start->format('Y-m-d'), 'endDate' => $end, 'days' => $days];
}

function report_rows($data, $dimensions, $metrics) {
    if (is_wp_error($data)) return null;
    $rows = $data['rows'] ?? [];
    if (!is_array($rows) || ($data['rowCount'] ?? 0) > count($rows)
        || !empty($data['metadata']['dataLossFromOtherRow']) || !empty($data['metadata']['samplingMetadatas'])
        || array_column($data['dimensionHeaders'] ?? [], 'name') !== $dimensions
        || array_column($data['metricHeaders'] ?? [], 'name') !== $metrics) return null;
    $out = [];
    foreach ($rows as $raw) {
        $row = [];
        foreach ($dimensions as $i => $field) {
            $v = $raw['dimensionValues'][$i]['value'] ?? null;
            if (!is_string($v)) return null;
            $row[$field] = $v;
        }
        foreach ($metrics as $i => $field) {
            $v = $raw['metricValues'][$i]['value'] ?? null;
            if (!is_numeric($v)) return null;
            $row[$field] = (float) $v;
        }
        $out[] = $row;
    }
    return $out;
}

function query($range, $dimensions, $metrics, $filters, $live = false) {
    $token = infinity_net_token();
    if (is_wp_error($token)) return null;
    $property = infinity_net_sites()['hub']['propertyId'];
    $url = 'https://analyticsdata.googleapis.com/v1beta/properties/' . rawurlencode($property);
    $names = static fn($key) => ['name' => $key];
    $body = ['dimensions' => array_map($names, $dimensions), 'metrics' => array_map($names, $metrics),
             'dimensionFilter' => ['andGroup' => ['expressions' => $filters]], 'limit' => '10000'];
    if ($live) {
        // Event names alone keep the realtime call independent of Core filter support.
        unset($body['dimensionFilter']);
    } else $body['dateRanges'] = [['startDate' => $range['startDate'], 'endDate' => $range['endDate']]];
    $data = infinity_net_http($url . ($live ? ':runRealtimeReport' : ':runReport'), $body, $token);
    return report_rows($data, $dimensions, $metrics);
}

function counts($rows) {
    $v = [EVENT_VIEW => 0, EVENT_CLICK => 0];
    if (null === $rows) return array_fill_keys(array_keys($v), null);
    foreach ($rows as $row) $v[$row['eventName']] = ($v[$row['eventName']] ?? 0) + $row['eventCount'];
    return $v;
}

function collect($range) {
    $host = within('hostName', ['elliottelford.com', 'www.elliottelford.com']);
    $events = within('eventName', [EVENT_VIEW, EVENT_CLICK, 'home_writing_reach', 'home_topic_select', 'home_archive_search', 'home_directory_click']);
    $homepage = within('pagePath', ['/']);
    $paths = ['/'];
    foreach (ARTICLES as $key => $name) {
        $paths[] = '/' . $key . '/';
        $paths[] = '/' . $key;
    }
    $match = within('pagePath', $paths);
    $traffic = query($range, ['pagePath'], ['screenPageViews', 'userEngagementDuration'], [$host, $match]);
    $previous = [];
    foreach (['startDate','endDate'] as $key) {
        $previous[$key] = (new \DateTimeImmutable($range[$key]))->modify('-29 days')->format('Y-m-d');
    }
    $before = query($previous, ['pagePath'], ['screenPageViews'], [$host, $match]);
    $detail = query($range, ['eventName', 'contentId', 'contentGroup', 'contentType'], ['eventCount'], [$host, $homepage, $events]);
    $raw = null === $detail ? query($range, ['eventName'], ['eventCount'], [$host, $homepage, $events]) : $detail;
    $paths = [];
    foreach (ARTICLES as $key => $name) {
        $paths[$key] = ['view' => 0, 'click' => 0, 'topic' => 0, 'topic_click' => 0,
                         'pages' => $traffic === null ? null : 0, 'seconds' => 0, 'prior' => $before === null ? null : 0];
    }
    $home = $traffic === null ? null : 0;
    foreach ($traffic ?? [] as $item) {
        $key = trim($item['pagePath'], '/');
        if ($key === '') $home += $item['screenPageViews'];
        elseif (isset($paths[$key])) {
            $paths[$key]['pages'] += $item['screenPageViews'];
            $paths[$key]['seconds'] += $item['userEngagementDuration'];
        }
    }
    foreach ($before ?? [] as $item) {
        $key = trim($item['pagePath'], '/');
        if (isset($paths[$key])) $paths[$key]['prior'] += $item['screenPageViews'];
    }
    $test = $bots = $unassigned = $normal = [];
    foreach ($detail ?? [] as $r) {
        if ('orbit_check' === $r['contentType']) { $test[] = $r; continue; }
        if ('orbit_automated' === $r['contentType']) { $bots[] = $r; continue; }
        $view = EVENT_VIEW === $r['eventName'];
        if (!$view && $r['eventName'] !== EVENT_CLICK) { $normal[] = $r; continue; }
        if ('orbit_normal' !== $r['contentType'] || !preg_match('~^.+/[1-9][0-9]*$~', $r['contentGroup'])
            || !$r['contentId'] || '(not set)' === $r['contentId']) {
            $unassigned[] = $r;
            continue;
        }
        if (!isset($paths[$r['contentId']])) continue;
        $normal[] = $r;
        $default = str_starts_with($r['contentGroup'], 'featured/');
        $metric = $default ? ($view ? 'view' : 'click') : ($view ? 'topic' : 'topic_click');
        $paths[$r['contentId']][$metric] += $r['eventCount'];
    }
    $attributed = !empty(array_filter($normal, static fn($r) => in_array($r['eventName'], [EVENT_VIEW, EVENT_CLICK], true)));
    return ['rows' => $paths, 'before' => $previous, 'home' => $home, 'raw' => counts($raw),
            'ok' => $detail !== null, 'normal' => counts($normal), 'qa' => counts($test),
            'flagged' => counts($bots), 'unknown' => counts($unassigned), 'attributed' => $attributed];
}

function number($v) {
    return null === $v ? '—' : number_format_i18n($v);
}

function render() {
    if (!current_user_can('manage_options')) wp_die('Access denied.', '', ['response' => 403]);
    $today = wp_date('Y-m-d', null, new \DateTimeZone('America/Los_Angeles'));
    $week = min(4, absint($_GET['week'] ?? 0));
    $range = window($today, $week);
    $base = admin_url('admin.php?page=infinity-home-articles');
    $reload = isset($_GET['reload']) && check_admin_referer('orbit_refresh');
    echo '<div class="wrap"><h1>Homepage articles</h1><p>December 26, 2026 – January 22, 2027 · GA4 · Elliottelford.com</p>';
    foreach ([0 => 'All 28 days', 1 => 'Week 1', 2 => 'Week 2', 3 => 'Week 3', 4 => 'Week 4'] as $i => $name) {
        if (window($today, $i)) printf('<a class="button %s" href="%s">%s</a> ', $week === $i ? 'button-primary' : '', esc_url(add_query_arg('week', $i, $base)), esc_html($name));
    }
    if (!$range || !infinity_net_configured()) {
        echo '<p>' . ($range ? 'GA4 reporting access is unavailable. Check the Analytics overview.' : 'That week has not started.') . '</p></div>';
        return;
    }
    $key = 'infinity_orbit_v1_' . md5(wp_json_encode($range));
    $report = get_transient($key);
    if (!$report || $reload) {
        $report = collect($range);
        $report['time'] = time();
        set_transient($key, $report, 15 * MINUTE_IN_SECONDS);
    }
    $live = get_transient('infinity_orbit_live');
    if (false === $live || $reload) {
        $live = counts(query([], ['eventName'], ['eventCount'], [within('eventName', [EVENT_VIEW, EVENT_CLICK])], true));
        set_transient('infinity_orbit_live', $live, MINUTE_IN_SECONDS);
    }
    $r = $report;
    $f = $r['normal'];
    $fmt = static fn($v) => esc_html(number($v));
    $pair = static fn($a) => $fmt($a[EVENT_VIEW]) . ' / ' . $fmt($a[EVENT_CLICK]);
    $prev = $r['before'];
    $refresh = wp_nonce_url(add_query_arg(['week' => $week, 'reload' => 1], $base), 'orbit_refresh');
    ?>
    <a class="button" href="<?php echo esc_url($refresh); ?>">Refresh GA4</a>
    <p><?php echo esc_html($range['startDate'] . ' to ' . $range['endDate']); ?> · Updated <?php echo esc_html(human_time_diff($r['time'])); ?> ago. Recent days can change as GA4 processes events.</p>
    <style>
      .orbit-kpis{display:grid;grid-template-columns:repeat(auto-fit,minmax(185px,1fr));gap:12px;margin:20px 0}
      .orbit-kpis div{background:#10233c;color:#d5e7fd;border-radius:8px;padding:18px}
      .orbit-kpis b{display:block;font-size:26px;line-height:1.5;color:white}
      .orbit-table{overflow:auto}.orbit-table table{min-width:820px}.orbit-table :is(td,th){text-align:right;font-variant-numeric:tabular-nums;padding:12px}
      .orbit-table :is(th,td):first-child{text-align:left}
    </style>
    <div class="orbit-kpis">
        <div>Homepage views<b><?php echo $fmt($r['home']); ?></b>All traffic</div>
        <div>Reached the picks<b><?php echo $fmt($r['ok'] ? ($f['home_writing_reach'] ?? 0) : null); ?></b>Once per page load</div>
        <div>Card views / clicks<b><?php echo $pair($r['raw']); ?></b>All cards, including checks</div>
        <div>Realtime views / clicks<b><?php echo $pair($live); ?></b>Last 30 min · all cards</div>
    </div>
    <?php if (!$r['ok'] || !$r['attributed']) : ?>
        <div class="notice notice-warning inline"><p><?php echo !$r['ok'] ? 'GA4 card detail unavailable. Check access and refresh.' : 'No attributed visitor card events yet. Check back after GA4 processing.'; ?></p></div>
    <?php endif; ?>
    <h2>Start here · the original ten</h2>
    <div class="orbit-table"><table class="widefat striped"><thead><tr>
        <th>Launch order</th><th>Shown</th><th>Clicks</th><th>CTR</th><th>Topic views / clicks</th><th>Pageviews</th><th>Prior views</th><th>Seconds / view</th>
    </tr></thead><tbody>
    <?php $i = 0; foreach (ARTICLES as $key => $name) :
        $a = $r['rows'][$key]; $known = $r['ok'] && $r['attributed']; ?>
        <tr><td><a href="<?php echo esc_url(home_url('/'.$key.'/')); ?>"><?php echo esc_html(++$i . '. ' . $name); ?></a></td>
        <td><?php echo $fmt($known ? $a['view'] : null); ?></td>
        <td><?php echo $fmt($known ? $a['click'] : null); ?></td>
        <td><?php echo $a['view'] ? esc_html(number_format_i18n(100 * $a['click'] / $a['view'], 1) . '%') : '—'; ?></td>
        <td><?php echo $known ? $fmt($a['topic']) . ' / ' . $fmt($a['topic_click']) : '—'; ?></td>
        <td><?php echo $fmt($a['pages']); ?></td><td><?php echo $fmt($a['prior']); ?></td>
        <td><?php echo $fmt($a['pages'] ? $a['seconds'] / $a['pages'] : null); ?></td></tr>
    <?php endforeach; ?>
    </tbody></table></div>
    <p>Shown counts a card at least 50% visible, or a click that arrives first. Clicks count once per card and section per page load. CTR uses only the initial ten picks. Topic filters are separate.</p>
    <p>Pageviews and foreground seconds per view cover all traffic sources. Prior views cover <?php echo esc_html($prev['startDate'] . ' to ' . $prev['endDate']); ?>, before launch. A dash means unavailable or no denominator.</p>
    <?php if ($r['ok']) : ?>
    <h2>Visitor actions</h2>
    <p>Topic selections <?php echo $fmt($f['home_topic_select'] ?? 0); ?> · Searches <?php echo $fmt($f['home_archive_search'] ?? 0); ?> · Directory clicks <?php echo $fmt($f['home_directory_click'] ?? 0); ?></p>
    <p>Excluded card views / clicks · Test <?php echo $pair($r['qa']); ?> · Suspected automation <?php echo $pair($r['flagged']); ?> · Missing attribution <?php echo $pair($r['unknown']); ?>. Automation flags are estimates. Per-card attribution began during December 26.</p>
    <?php endif; ?>
    </div>
    <?php
}
