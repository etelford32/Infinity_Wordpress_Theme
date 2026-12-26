/**
 * Read-only GA4 integration check for a real homepage visit with ?orbit_check=1.
 * Only the pass/fail state goes to CI. Never print analytics rows or credentials.
 */
import { readFileSync } from 'node:fs';
import { setTimeout as wait } from 'node:timers/promises';
import { api, DATA_API, getToken, loadAccount } from './google.mjs';

async function check() {
  const {sites} = JSON.parse(readFileSync(new URL('../ga4-sites.json', import.meta.url)));
  const hub = sites.find(s => s.hub && s.domain === 'elliottelford.com');
  if (!/^\d+$/.test(hub?.propertyId)) throw Error();
  const url = DATA_API + '/properties/' + hub.propertyId;
  const token = await getToken(loadAccount());
  const names = ['home_article_view', 'home_article_click'];
  const events = {filter:{fieldName:'eventName', inListFilter:{values:names}}};
  const pair = data => names.every(name => data.rows?.some(r =>
    r.dimensionValues[0].value === name && Number(r.metricValues[0].value) > 0));
  const dims = (...args) => args.map(name => ({name}));
  const fields = {metrics:dims('eventCount')};
  const post = (method, body) => api(token, 'POST', url + ':' + method, body);
  // Exercise the exact dimensions and metrics in the WordPress dashboard.
  const filters = [
    {filter:{fieldName:'hostName', inListFilter:{values:[hub.domain, 'www.' + hub.domain]}}},
    {filter:{fieldName:'pagePath', inListFilter:{values:['/']}}},
  ];
  const reporting = {dateRanges:[{startDate:'yesterday',endDate:'today'}]};
  const query = async (metrics, dimensions, filters) => post('runReport', {
    ...reporting, metrics, dimensions, dimensionFilter:{andGroup:{expressions:filters}}
  });
  await query(dims('screenPageViews','userEngagementDuration'),dims('pagePath'),filters);
  const historic = await query(fields.metrics,dims('eventName','contentId','contentGroup','contentType'),[...filters,events]);
  console.log('Reporting queries accepted.');
  const safeStatus = e => Number.isInteger(e?.status) ? 'HTTP ' + e.status : 'unavailable';
  const checkRows = data => ({rows:(data.rows || []).filter(r=>r.dimensionValues?.[3]?.value==='orbit_check')});
  if (pair(historic)) console.log('Both article event names verified in processed reporting.');
  if (pair(checkRows(historic))) console.log('Labelled pair verified in processed reporting.');
  // Realtime can refuse combinations that are available in core reporting.
  // Always query eventName alone first, independently of page-title support.
  const limit = process.argv.includes('--wait') ? 28 : 1;
  let titleSupported = true, confirmed = false, announced = new Set();
  for (let i=0; i<limit; ++i) {
    let data;
    try {
      data = await post('runRealtimeReport', {...fields,dimensions:dims('eventName')});
    } catch (error) {
      console.error('Realtime event query: ' + safeStatus(error));
      if (i < 2 && i+1 < limit) { await wait(10000); continue; }
      break;
    }
    for (const name of names) {
      if (!announced.has(name) && data.rows?.some(r=>r.dimensionValues?.[0]?.value===name && Number(r.metricValues[0].value)>0)) {
        console.log('Realtime received ' + name);
        announced.add(name);
      }
    }
    if (pair(data)) {
      confirmed = true;
      if (titleSupported) {
        try {
          const split = await post('runRealtimeReport', {...fields,dimensions:dims('eventName','unifiedScreenName')});
          const qa = {rows:split.rows?.filter(r=>r.dimensionValues?.[1]?.value==='Homepage article check')};
          if (pair(qa)) {
            console.log('Confirmed the labelled homepage impression and click in GA4 Realtime.');
            return;
          }
        } catch (e) {
          titleSupported=false;
          console.log('Optional Realtime title breakdown: ' + safeStatus(e));
        }
      }
      if (!titleSupported || i>=3) break;
    }
    if (i+1<limit) await wait(20000);
  }
  if (confirmed) {
    console.log('Verified both event names in Realtime without per-visit attribution.');
    return;
  }
  if (pair(historic)) {
    console.log('Verified processed homepage events only.');
    return;
  }
  console.error('No verified pair in this window.');
  process.exitCode = 2;
}
check().catch(error => {
  console.error('GA4 reporting query unavailable', Number.isInteger(error?.status) ? error.status : '');
  process.exitCode = 1;
});
