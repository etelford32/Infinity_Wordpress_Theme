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
  await query(fields.metrics,dims('eventName','contentId','contentGroup','contentType'),[...filters,events]);
  console.log('Reporting queries accepted.');
  const historic = await query(fields.metrics,dims('eventName'),[...filters,events]);
  if (pair(historic)) console.log('Both article event names verified in processed reporting.');
  const limit = process.argv.includes('--wait') ? 32 : 1;
  for (let i=0; i<limit; ++i) {
    const data = await post('runRealtimeReport', {
      ...fields, dimensions:dims('eventName','unifiedScreenName'), dimensionFilter:events,
    });
    const tagged = {rows:data.rows?.filter(r=>r.dimensionValues[1].value==='Homepage article check')};
    if (pair(tagged)) {
      console.log('Confirmed the labelled homepage impression and click in GA4 Realtime.');
      return;
    }
    if (i+1 < limit) await wait(20000);
  }
  console.error('Labelled event pair not verified during the check window.');
  process.exitCode = 2;
}
check().catch(() => { console.error('GA4 verification query unavailable.'); process.exitCode = 1; });
