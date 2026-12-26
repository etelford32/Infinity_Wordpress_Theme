/** Fixed launch cohort. The regular report includes only closed Pacific dates. */
import { api, DATA_API } from './google.mjs';
import { rows, table } from './report.mjs';

export const picks = new Map([
  ['leaving-yoga-learning-to-code-and-building-explore-the-universe', 'From yoga to coding'],
  ['human-bone-anatomy-osteology', 'Human bone anatomy'],
  ['simulating-a-black-hole', 'Black hole simulation'],
  ['hinduism-vs-buddhism', 'Hinduism vs. Buddhism'],
  ['turbulence-a-transmission-from-a-collapsing-star-system', 'Turbulence'],
  ['real-time-magnetosphere-ring-current-simulation', 'Earth’s magnetosphere'],
  ['taoism-and-modern-yoga', 'Taoism and modern yoga'],
  ['the-6-major-problems-with-hinduism', 'Caste and Hinduism'],
  ['recently-constructed-fences-and-gates', 'Fences and gates'],
  ['parkers-physics-live-universe-map', 'Live universe map'],
]);
const startDate = '2026-12-26', last = '2027-01-22';
const shift = (iso, days) => new Date(Date.parse(iso) + days * 86400000).toISOString().slice(0,10);
const pacific = date => date.toLocaleDateString('sv-SE', { timeZone: 'America/Los_Angeles' });
export function articleWindow(now = new Date(), today = false) {
  const endDate = shift(pacific(now), today ? 0 : -1);
  if (endDate < startDate || endDate > last) return null;
  return {
    days: 1 + (Date.parse(endDate) - Date.parse(startDate)) / 86400000,
    current: { startDate, endDate },
    // Dec 25 was a partial launch day. Match the WordPress comparison.
    before: { startDate: shift(startDate,-29), endDate: shift(endDate,-29) },
  };
}

const view = 'home_article_view', click = 'home_article_click', reach = 'home_writing_reach';
const list = (...names) => names.map(name => ({ name }));
const within = (fieldName, values) => ({ filter: { fieldName, inListFilter: { values } } });
const sum = (arr, field) => arr.reduce((n, row) => n + row[field], 0);
const pair = () => ({ shown: 0, clicks: 0 });
const add = (bucket, row) => { bucket[row.eventName === view ? 'shown' : 'clicks'] += row.eventCount; };
const rate = p => p.shown ? (100 * p.clicks / p.shown).toFixed(1) + '%' : '–';
const counts = p => p.shown + ' / ' + p.clicks;

export function summarize(detail, traffic, before) {
  const cards = new Map([...picks].map(([slug, name]) =>
    [slug, { name, featured: pair(), topic: pair(), check: pair(), views: 0, seconds: 0, prior: 0 }]));
  const report = { cards: [...cards.values()], home: 0, reached: 0, featured: pair(), topic: pair(),
    raw: pair(), check: pair(), automated: pair(), unknown: pair(), other: pair() };
  for (const row of detail) {
    if (row.eventName === reach && row.contentType === 'orbit_normal') report.reached += row.eventCount;
    if (![view,click].includes(row.eventName)) continue;
    add(report.raw, row);
    const card = cards.get(row.contentId);
    const placement = /^(.+)\/[1-9]\d*$/.exec(row.contentGroup);
    if (row.contentType === 'orbit_check') {
      add(report.check, row);
      if (card && placement) add(card.check, row);
    } else if (row.contentType === 'orbit_automated') add(report.automated, row);
    else if (row.contentType !== 'orbit_normal' || !placement || !row.contentId || row.contentId === '(not set)') add(report.unknown, row);
    else if (!card) add(report.other, row);
    else {
      const section = placement[1] === 'featured' ? 'featured' : 'topic';
      add(card[section], row);
      add(report[section], row);
    }
  }
  const find = path => cards.get(path.replace(/^\/|\/$/g,''));
  for (const row of traffic) {
    if (row.pagePath === '/') report.home += row.screenPageViews;
    const card = find(row.pagePath);
    if (card) { card.views += row.screenPageViews; card.seconds += row.userEngagementDuration; }
  }
  for (const row of before) {
    const card = find(row.pagePath);
    if (card) card.prior += row.screenPageViews;
  }
  return report;
}

export async function articleData(token, site, range, live = false, request = api) {
  if (!token || !site?.hub || site.domain !== 'elliottelford.com' || !/^\d+$/.test(site.propertyId)) throw Error('Missing hub');
  const url = DATA_API + '/properties/' + site.propertyId;
  const host = within('hostName', [site.domain, 'www.' + site.domain]);
  const paths = within('pagePath', ['/', ...[...picks.keys()].flatMap(key => ['/'+key, '/'+key+'/'])]);
  async function read(date, dimensions, metrics, filters) {
    const body = { dimensions, metrics, limit: '10000' };
    if (date) {
      body.dateRanges = [date];
      body.dimensionFilter = { andGroup: { expressions: [host, ...filters] } };
    }
    const data = await request(token, 'POST', url + (date ? ':runReport' : ':runRealtimeReport'), body);
    if (data.metadata?.dataLossFromOtherRow || data.metadata?.samplingMetadatas?.length) throw Error('Missing detail');
    return rows(data, date ? body : { ...body, dateRanges: [] });
  }
  const [events, traffic, previous, recent] = await Promise.all([
    read(range.current, list('eventName','contentId','contentGroup','contentType'), list('eventCount'),
      [within('pagePath',['/']), within('eventName',[view,click,reach])]),
    read(range.current, list('pagePath'), list('screenPageViews','userEngagementDuration'), [paths]),
    read(range.before, list('pagePath'), list('screenPageViews'), [paths]),
    live ? read(null, list('eventName'), list('eventCount')).catch(() => null) : null,
  ]);
  const report = summarize(events, traffic, previous);
  if (recent) {
    report.realtime = pair();
    for (const row of recent) if ([view, click].includes(row.eventName)) add(report.realtime, row);
  }
  return { ...report, range };
}

export const dashboard = 'https://elliottelford.com/wp-admin/admin.php?page=infinity-home-articles';
export function articleSection(r, verify = false) {
  const { range, cards, featured, topic, realtime } = r;
  const known = featured.shown + featured.clicks + topic.shown + topic.clicks > 0;
  const lines = [];
  if (verify) {
    lines.push('# GA4 homepage check — Elliottelford.com',
      realtime ? '**Last 30 minutes** · ' + realtime.shown + ' home_article_view · ' + realtime.clicks + ' home_article_click'
        : '> Realtime is unavailable. The tables use processed data.',
      'Realtime covers all article cards across the property, including test visits. It does not identify individual articles.',
      'The test opened Human bone anatomy from the homepage. Article details can take longer to appear in GA4.');
  }
  lines.push('## Homepage articles · Day ' + range.days + ' of 28',
    range.current.startDate + ' to ' + range.current.endDate + (verify ? ' so far' : '') +
    ' · Pacific time · ' + r.home + ' homepage views · ' + r.reached + ' recorded page loads reaching the picks');
  if (known) {
    lines.push('**' + featured.shown + ' impressions · ' + featured.clicks + ' clicks · ' + rate(featured) + ' CTR** on the ten default picks.');
    if (cards.some(c => c.featured.clicks > c.featured.shown || c.topic.clicks > c.topic.shown))
      lines.push('> Some clicks have no matching impression yet. Recheck after processing before comparing rates.');
  } else lines.push('> No visitor impressions or clicks with an article ID and placement yet. A dash means the result is unavailable.');
  lines.push(table(['Article','Shown','Clicks','CTR','Topic¹'], cards.map((c,i) => [
    (i+1) + '. ' + c.name, known ? c.featured.shown : '–', known ? c.featured.clicks : '–',
    rate(c.featured), known ? counts(c.topic) : '–',
  ])), '_Shown means at least half the card was visible or the visitor clicked first. Each card counts once per section per page load. ¹ Topic shows impressions / clicks after filtering. The default CTR excludes those interactions._',
  '### Article readership · all sources',
  sum(cards,'views') + ' pageviews across the ten articles. Prior covers ' + range.before.startDate + ' to ' + range.before.endDate + '.',
  table(['Article','Views','Prior','Sec / view'], cards.map((c,i) => [
    (i+1) + '. ' + c.name, c.views, c.prior, c.views ? Math.round(c.seconds / c.views) : '–',
  ])), '_Seconds per view uses GA4 engagement time. Views include direct visits, search, tests and other traffic. Changes cannot be attributed to the homepage alone._',
  '### Tracking checks',
  'Processed card impressions / clicks · All ' + counts(r.raw) + ' · Test ' + counts(r.check) +
    ' · Suspected automation ' + counts(r.automated) + ' · Missing labels ' + counts(r.unknown) + ' · Outside the ten ' + counts(r.other) + '.');
  const confirmed = cards.filter(c=>c.check.shown && c.check.clicks).map(c=>c.name);
  if (confirmed.length) lines.push('GA4 recorded both labeled test events for ' + confirmed.join(', ') + '.');
  else if (verify || range.days <= 2) lines.push('The labeled test pair has yet to appear in processed article detail.');
  else lines.push('> Check tracking. Processed GA4 data still lacks a matching test impression and click for the same article.');
  if (r.unknown.shown || r.unknown.clicks) lines.push('Events with missing labels are excluded from the ten rows.');
  lines.push('_Article labels started partway through December 26. Recent figures may change during processing. The daily section ends with January 22 data._',
    dashboard, '');
  return lines.join('\n');
}
