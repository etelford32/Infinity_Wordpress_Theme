import test from 'node:test';
import assert from 'node:assert/strict';
import { mkdtempSync, readFileSync, writeFileSync, rmSync } from 'node:fs';
import { tmpdir } from 'node:os';
import { join } from 'node:path';
import { spawnSync } from 'node:child_process';
import { articleData, articleSection, articleWindow, picks, summarize } from '../ga4/home-articles.mjs';

const date = d => new Date(d + 'T14:17:00Z');
const range = articleWindow(date('2026-12-27'));
const slug = 'human-bone-anatomy-osteology';
const event = (action, count, type='normal', group='featured/2', id=slug) =>
  ({eventName: 'home_article_' + action, eventCount: count, contentId:id, contentType:'orbit_'+type, contentGroup:group});

test('28 Pacific days, closed dates only, no partial launch day in the baseline', () => {
  assert.equal(articleWindow(date('2026-12-26')), null);
  assert.equal(articleWindow(new Date('2026-12-27T07:59:59Z')), null);
  assert.equal(range.days, 1);
  assert.deepEqual(articleWindow(date('2026-12-26'), true), range);
  assert.deepEqual(articleWindow(date('2027-01-23')), {
    days: 28, current:{startDate:'2026-12-26',endDate:'2027-01-22'}, before:{startDate:'2026-11-27',endDate:'2026-12-24'}
  });
  assert.equal(articleWindow(date('2027-01-24')), null);
  assert.equal(picks.size,10);
});

test('QA, filtered, unassigned, suspected automation and new cards cannot inflate CTR', () => {
  const a = summarize([event('view',12), event('click',3), event('view',11,'automated'),
    event('view',2,'normal','Anatomy/1'),event('click',1,'normal','Anatomy/1'),
    event('view',6,'check'),event('click',1,'check'),event('click',2,'normal','(not set)'),
    event('view',20,'normal','featured/4','another-story'),{eventName:'home_writing_reach',eventCount:14,contentType:'orbit_normal'}],
    [{pagePath:'/',screenPageViews:55},{pagePath:'/'+slug+'/',screenPageViews:4,userEngagementDuration:72},
      {pagePath:'/'+slug,screenPageViews:2,userEngagementDuration:12}], [{pagePath:'/'+slug+'/',screenPageViews:2}]);
  assert.deepEqual(a.featured,{shown:12,clicks:3});
  assert.deepEqual(a.raw,{shown:51,clicks:7});
  assert.equal(a.home,55);
  assert.equal(a.reached,14);
  assert.equal(a.unknown.clicks,2);
  const md=articleSection({...a,range});
  assert.match(md,/Human bone anatomy \| 12 \| 3 \| 25.0% \| 2 \/ 1/);
  assert.match(md,/Human bone anatomy \| 6 \| 2 \| 14/);
  assert.match(md,/both labeled test events for Human bone anatomy/);
  assert.doesNotMatch(md,/another-story/);
});

test('realtime never substitutes for visitor metrics, and partial API rows fail closed', async () => {
  const site = {hub:true,domain:'elliottelford.com',propertyId:'1'};
  const request = async (token,method,url,body) => {
    const result = { dimensionHeaders:body.dimensions, metricHeaders:body.metrics };
    if (url.endsWith(':runRealtimeReport')) {
      assert.equal(body.dimensionFilter, undefined);
      assert.deepEqual(body.dimensions,[{name:'eventName'}]);
      result.rows=['home_article_view','home_article_click'].map((value,i)=>({
        dimensionValues:[{value}],metricValues:[{value:String(9-i*8)}]}));
    } else {
      assert.equal(body.dimensionFilter.andGroup.expressions[0].filter.fieldName, 'hostName');
      assert.equal(body.dateRanges.length,1);
    }
    return result;
  };
  const data = await articleData('test',site,range,true,request);
  assert.deepEqual(data.realtime,{shown:9,clicks:1});
  const report = articleSection(data,true);
  assert.match(report,/9 home_article_view · 1 home_article_click/);
  assert.match(report,/Human bone anatomy \| – \| – \| – \| –/);
  assert.doesNotMatch(report,/0.0%/);
  await assert.rejects(articleData('test',site,range,false,async (...args)=>({...await request(...args),rowCount:5})));
});

test('daily email includes the ten picks once per table and only during the campaign', t => {
  const dir = mkdtempSync(join(tmpdir(),'home-mail-'));
  t.after(()=>rmSync(dir,{recursive:true,force:true}));
  const md=join(dir,'daily.md'), html=join(dir,'preview.html'), mock=join(dir,'date.mjs');
  for (const [day,expected] of [['2026-12-26',false],['2026-12-27',true],['2027-01-23',true],['2027-01-24',false]]) {
    writeFileSync(mock, "const RealDate=Date;globalThis.Date=class extends RealDate{constructor(...a){super(...(a.length?a:["+date(day).getTime()+"]))}};");
    const cli = spawnSync(process.execPath,['--import','./tools/tests/fixtures/mock-google.mjs','--import',mock,
      'tools/ga4-rollup.mjs','--days','1','--compare','lastweek','--home-articles','--out',md],
      {encoding:'utf8',env:{...process.env,GA4_TEST_SCENARIO:'empty'}});
    assert.equal(cli.status,0,cli.stderr);
    assert.doesNotMatch(cli.stdout+cli.stderr,/Human bone|SYNTHETIC/);
    const preview=spawnSync(process.execPath,['tools/ga4-email.mjs',md,'--preview',html],{encoding:'utf8'});
    assert.equal(preview.status,0,preview.stderr);
    const body=readFileSync(html,'utf8');
    for(const name of picks.values()) assert.equal(body.split(name).length-1,expected?2:0);
    assert.equal(body.includes('href="https://elliottelford.com/wp-admin/admin.php?page=infinity-home-articles"'),expected);
    assert.match(body,/Daily rollup/);
    assert.match(body,/Traffic/);
  }
});
