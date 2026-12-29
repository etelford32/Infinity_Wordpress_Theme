// node --test tools/human-engaged.test.mjs
import { test } from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { runInNewContext } from 'node:vm';

const source = readFileSync(new URL('../assets/js/ga-events.js', import.meta.url), 'utf8');

function fixture({ context = 'article', search = '', automated = false, driver = false } = {}) {
  const events = [], timers = new Set(), listeners = new Map();
  let now = 0;
  const browser = {
    infinityAutomated: automated,
    infinityGa: { context, hosts: { 'parkersphysics.com': 'parkers' }, steamApp: '4094340' },
    navigator: { webdriver: driver },
    location: new URL('https://elliottelford.com/current/' + search),
    gtag: (...args) => events.push(args),
    performance: { now: () => now },
    setInterval: fn => { timers.add(fn); return fn; },
    clearInterval: fn => timers.delete(fn),
    addEventListener(type, fn) {
      if (!listeners.has(type)) listeners.set(type, new Set());
      listeners.get(type).add(fn);
    },
    removeEventListener(type, fn) { listeners.get(type).delete(fn); },
    innerHeight: 600, scrollY: 0
  };
  browser.window = browser;
  browser.document = {
    addEventListener: browser.addEventListener, removeEventListener: browser.removeEventListener,
    hidden: false, hasFocus: () => true, querySelectorAll: () => [],
    querySelector: () => ({ getBoundingClientRect() {
      return { top: 100 - browser.scrollY, bottom: 3100 - browser.scrollY, height: 3000 };
    } })
  };
  runInNewContext(source, browser);
  const emit = (type, fields = {}) => {
    for (const fn of listeners.get(type) || []) fn({ type, isTrusted: true, target: {}, detail: 1, ...fields });
  };
  return {
    browser, events, emit,
    wait(seconds) {
      for (let i = 0; i < seconds * 2; i++) {
        now += 500;
        for (const timer of timers) timer();
      }
    },
    scroll(y, input) {
      if (input) emit(input);
      browser.scrollY = y;
      emit('scroll');
    },
    link(href, article = false, fields = {}) {
      const a = Object.assign(new URL(href, browser.location), {
        closest: selector => selector === 'a[href]' ? a : null,
        getAttribute: () => 'Link', matches: selector => article && selector.includes('.post-navigation'),
        querySelector: () => null
      });
      emit('click', { target: a, ...fields });
    },
    reasons: () => events.filter(e => e[1] === 'human_engaged').map(e => e[2].engagement_reason)
  };
}

test('hidden time, idle time alone and scripted scrolling never qualify', () => {
  const f = fixture({ context: 'home' });
  f.browser.document.hidden = true;
  f.wait(60);
  f.browser.document.hidden = false;
  f.scroll(1500);
  f.wait(14.5);
  f.scroll(1600, 'wheel');
  assert.deepEqual(f.reasons(), []);
  f.wait(0.5);
  assert.deepEqual(f.reasons(), ['active_scroll']);
});

test('article body midpoint needs ten seconds with text in view', () => {
  const f = fixture();
  f.scroll(1001, 'touchmove');
  f.wait(9.5);
  assert.deepEqual(f.reasons(), []);
  f.wait(0.5);
  f.link('https://parkersphysics.com/');
  assert.deepEqual(f.reasons(), ['article_half']);
  assert.equal(f.events[0][2].page_context, 'article');
  assert.equal(f.events[0][2].content_type, 'article_half');
  assert.equal(f.events.at(-1)[1], 'project_click');
});

test('time alone and synthetic input are insufficient, late wheel scroll works', () => {
  const f = fixture();
  f.wait(30);
  f.link('https://parkersphysics.com/', false, { isTrusted: false });
  f.scroll(90);
  assert.deepEqual(f.reasons(), []);
  f.scroll(180, 'wheel');
  assert.deepEqual(f.reasons(), ['active_scroll']);
});

test('tap/click debouncing, key repeat, and duplicate keyboard click', () => {
  const f = fixture();
  f.emit('keydown', { key: 'Enter' });
  f.wait(1);
  f.emit('click', { detail: 0 });
  f.emit('keydown', { key: 'Enter', repeat: true });
  assert.deepEqual(f.reasons(), []);
  f.emit('keydown', { key: 'Tab' });
  assert.deepEqual(f.reasons(), ['interactions']);
  const g = fixture();
  g.emit('click');
  g.emit('click');
  assert.deepEqual(g.reasons(), []);
  g.wait(1);
  g.emit('click');
  assert.deepEqual(g.reasons(), ['interactions']);
});

test('article, project and exact Steam target qualify without losing existing events', () => {
  const f = fixture();
  f.link('#heading', true);
  assert.deepEqual(f.reasons(), []);
  f.link('/another/', true);
  assert.deepEqual(f.reasons(), ['article_navigation']);
  const g = fixture();
  g.link('https://parkersphysics.com/path');
  assert.deepEqual(g.reasons(), ['project_link']);
  const h = fixture();
  h.link('https://store.steampowered.com/app/40943401/');
  assert.deepEqual(h.reasons(), []);
  h.link('https://store.steampowered.com/app/4094340/');
  assert.deepEqual(h.reasons(), ['demo_link']);
  assert.equal(h.events.at(-1)[1], 'wishlist_click');
});

test('automated, debug and homepage checks stay out, no new tag or storage', () => {
  for (const options of [{ automated: true }, { driver: true }, { search: '?ga_debug=1' }, { search: '?orbit_check=1' }]) {
    const f = fixture(options);
    f.link('https://parkersphysics.com/');
    assert.deepEqual(f.reasons(), []);
  }
  const f = fixture();
  delete f.browser.gtag;
  f.link('https://parkersphysics.com/');
  assert.equal(f.browser.dataLayer, undefined);
  f.browser.dataLayer = [];
  f.link('/another/', true);
  assert.equal(f.browser.dataLayer[0][1], 'human_engaged');
});
