/**
 * RUM collector — pageviews, Core Web Vitals, scroll depth, engaged
 * time, outbound clicks, project blocks seen, subscribe funnel. Anonymous and cookieless:
 * the session id lives in sessionStorage and dies with the tab.
 *
 * Beacons JSON to /wp-json/infinity/v1/rum. Keys are terse to keep
 * beacons under the sendBeacon size limit: e=event, p=path, r=referrer,
 * d=device, s=session, t=target, sc=scroll %, eng=engaged seconds,
 * v=hero experiment arm. A view's t is 'prerender' when the page was
 * prerendered by the speculation rules before the visitor opened it.
 */
(function () {
  'use strict';

  if (!window.infinityRum || !window.infinityRum.endpoint) return;
  // Labelled by the automation guard in inc/ga-events.php: bots stay
  // out of the first-party numbers entirely.
  if (window.infinityAutomated) return;
  var endpoint = window.infinityRum.endpoint;

  // A page prerendered by the speculation rules (inc/speculative-loading.php)
  // may never be shown: hovering a link is not visiting it. Start nothing
  // until the page is activated, and time paint metrics from activation,
  // the moment the visitor actually navigated, not from when the
  // background render began.
  if (document.prerendering) {
    document.addEventListener('prerenderingchange', start, { once: true });
  } else {
    start();
  }

  function start() {
    var session = '';
    try {
      session = sessionStorage.getItem('infRum') || '';
      if (!session) {
        session = Math.random().toString(36).slice(2, 10) + Date.now().toString(36).slice(-4);
        sessionStorage.setItem('infRum', session);
      }
    } catch (e) { /* storage blocked — events still count, sessions won't */ }

    var device = window.innerWidth < 768 ? 'mobile' : window.innerWidth < 1024 ? 'tablet' : 'desktop';
    var cfg = window.infinityRum;
    var ctype = cfg.ctype || '', section = cfg.section || '';

    // New or returning: decided on the session's first view and kept for
    // the rest of it, so a first visit doesn't turn "returning" on page 2.
    var visitor = '';
    try {
      visitor = sessionStorage.getItem('infRumVt') || '';
      if (!visitor) {
        visitor = localStorage.getItem('infRumSeen') ? 'ret' : 'new';
        localStorage.setItem('infRumSeen', '1');
        sessionStorage.setItem('infRumVt', visitor);
      }
    } catch (e) { /* storage blocked */ }

    function send(data) {
      data.s = session;
      data.p = location.pathname;
      if (data.e === 'view' || data.e === 'exit') {
        data.c = ctype;
        data.sec = section;
      }
      var body = JSON.stringify(data);
      if (navigator.sendBeacon) {
        navigator.sendBeacon(endpoint, body);
      } else {
        fetch(endpoint, { method: 'POST', body: body, keepalive: true }).catch(function () {});
      }
    }

    /* ---- Vitals ------------------------------------------------------ */

    var lcp = null, cls = 0, inp = null, fcp = null, ttfb = null;

    var nav = performance.getEntriesByType && performance.getEntriesByType('navigation')[0];
    // activationStart > 0 only on a prerendered page; everything before it
    // happened while the visitor was still on the previous page.
    var act = (nav && nav.activationStart) || 0;
    var prerendered = act > 0;
    function sinceActivation(t) { return Math.round(Math.max(0, t - act)); }
    if (nav && nav.responseStart > 0) ttfb = sinceActivation(nav.responseStart);

    function observe(type, cb, opts) {
      try {
        var po = new PerformanceObserver(function (list) { list.getEntries().forEach(cb); });
        po.observe(Object.assign({ type: type, buffered: true }, opts || {}));
        return po;
      } catch (e) { return null; }
    }

    observe('paint', function (entry) {
      if (entry.name === 'first-contentful-paint') fcp = sinceActivation(entry.startTime);
    });

    observe('largest-contentful-paint', function (entry) {
      lcp = sinceActivation(entry.startTime);
    });

    // CLS with the standard session-window logic (5s windows, 1s gaps)
    var clsWin = 0, clsEntries = [];
    observe('layout-shift', function (entry) {
      if (entry.hadRecentInput) return;
      var first = clsEntries[0], last = clsEntries[clsEntries.length - 1];
      if (clsWin && last && entry.startTime - last.startTime < 1000 && entry.startTime - first.startTime < 5000) {
        clsWin += entry.value;
        clsEntries.push(entry);
      } else {
        clsWin = entry.value;
        clsEntries = [entry];
      }
      if (clsWin > cls) cls = clsWin;
    });

    // INP approximation: worst interaction duration on the page
    observe('event', function (entry) {
      if (entry.interactionId && (inp === null || entry.duration > inp)) {
        inp = Math.round(entry.duration);
      }
    }, { durationThreshold: 40 });

    /* ---- Engagement -------------------------------------------------- */

    var maxScroll = 0, engaged = 0, lastActivity = Date.now();

    function onActivity() { lastActivity = Date.now(); }
    ['pointerdown', 'keydown', 'wheel', 'touchstart'].forEach(function (ev) {
      addEventListener(ev, onActivity, { passive: true, capture: true });
    });

    addEventListener('scroll', function () {
      lastActivity = Date.now();
      var doc = document.documentElement;
      var height = Math.max(1, doc.scrollHeight - window.innerHeight);
      var pct = Math.round(100 * Math.min(1, (window.scrollY || doc.scrollTop) / height));
      if (pct > maxScroll) maxScroll = pct;
    }, { passive: true });

    setInterval(function () {
      if (document.visibilityState === 'visible' && Date.now() - lastActivity < 15000) {
        engaged++;
      }
    }, 1000);

    /* ---- Clicks ------------------------------------------------------ */

    addEventListener('click', function (e) {
      var el = e.target.closest ? e.target.closest('a[href], [data-rum]') : null;
      if (!el) return;
      var label = el.getAttribute('data-rum');
      if (!label && el.host && el.host !== location.host) label = el.host;
      // A Steam link is a wishlist click whatever its label says
      if (label && el.host === 'store.steampowered.com' && label.indexOf('steam') < 0) label += ':steam';
      if (label) send({ e: 'click', d: device, t: label });
    }, { capture: true, passive: true });

    // Subscribe funnel: band scrolled into view + successful signup
    var band = document.getElementById('subscribe');
    if (band && 'IntersectionObserver' in window) {
      var seen = false;
      new IntersectionObserver(function (entries, obs) {
        entries.forEach(function (entry) {
          if (entry.isIntersecting && !seen) {
            seen = true;
            send({ e: 'seen', d: device, t: 'subscribe-band' });
            obs.disconnect();
          }
        });
      }, { threshold: 0.4 }).observe(band);
    }

    // Project funnel: a project block (ETU, Parker's Physics...) came
    // into view. Once per project per page, like ga-events.js.
    var blocks = document.querySelectorAll('[data-project-block]');
    if (blocks.length && 'IntersectionObserver' in window) {
      var seenProject = {};
      var pio = new IntersectionObserver(function (entries) {
        entries.forEach(function (entry) {
          if (!entry.isIntersecting) return;
          var key = entry.target.getAttribute('data-project-block');
          pio.unobserve(entry.target);
          if (!key || seenProject[key]) return;
          seenProject[key] = true;
          send({ e: 'seen', d: device, t: 'project:' + key });
        });
      }, { rootMargin: '0px 0px -40% 0px' });
      Array.prototype.forEach.call(blocks, function (el) { pio.observe(el); });
    }

    document.addEventListener('infinity:subscribe', function (e) {
      send({ e: 'subscribe', d: device, t: (e.detail && e.detail.source) || 'subscribe-form' });
    });

    /* ---- Site search ------------------------------------------------- */

    // A query is sent once it is settled on (quick-search.js fires
    // infinity:search) or when the results page loads. The same query
    // within a minute — quick search submitted through to the results
    // page — counts once.
    function searched(q, n, where) {
      q = String(q || '').replace(/\s+/g, ' ').trim().toLowerCase().slice(0, 60);
      if (q.length < 2 || q.indexOf('@') > -1) return;
      try {
        var last = JSON.parse(sessionStorage.getItem('infRumQ') || 'null');
        if (last && last.q === q && Date.now() - last.at < 60000) return;
        sessionStorage.setItem('infRumQ', JSON.stringify({ q: q, at: Date.now() }));
      } catch (e) { /* no dedupe without storage */ }
      send({ e: 'search', d: device, t: q, n: typeof n === 'number' ? n : null, c: where });
    }
    document.addEventListener('infinity:search', function (e) {
      if (e.detail) searched(e.detail.q, e.detail.n, 'quick');
    });
    if (cfg.search) searched(cfg.search.q, cfg.search.n, 'page');

    /* ---- Homepage hero ----------------------------------------------- */

    // blackhole.js queues hero actions on window.infinityHeroQ (it may
    // run before this deferred script). Drain the queue, then replace it
    // with a live push. Per-pageview caps keep a visitor hammering the
    // hole, or re-opening the lead article, from swamping the table.
    var HERO_CAP = { feed: 10, 'feed-btn': 10, 'lead-click': 3, 'lead-cat': 3, 'also-new': 5, 'pillar-nav': 5, wishlist: 3 };
    var heroCount = {};
    function hero(item) {
      if (!item || typeof item.action !== 'string') return;
      var a = item.action;
      heroCount[a] = (heroCount[a] || 0) + 1;
      if (heroCount[a] > (HERO_CAP[a] || 1)) return;
      var data = { e: 'hero', d: device, t: a, v: item.variant || '' };
      if (typeof item.sec === 'number' && isFinite(item.sec)) data.eng = Math.round(item.sec);
      send(data);
    }
    var heroQueued = window.infinityHeroQ;
    window.infinityHeroQ = { push: hero };
    if (heroQueued && heroQueued.length) heroQueued.forEach(hero);

    /* ---- Beacons ----------------------------------------------------- */

    // Pageview straight away (TTFB rides along). Prerendered views are
    // tagged so the dashboard can show how often prerendering hit.
    var params = new URLSearchParams(location.search);
    var utm = {
      s: params.get('utm_source') || params.get('ref') || '',
      m: params.get('utm_medium') || '',
      c: params.get('utm_campaign') || ''
    };
    var tz = '';
    try { tz = Intl.DateTimeFormat().resolvedOptions().timeZone || ''; } catch (e) { /* old browser */ }
    send({
      e: 'view', d: device, r: document.referrer || '', ttfb: ttfb, t: prerendered ? 'prerender' : '',
      u: (utm.s || utm.m || utm.c) ? utm : undefined,
      vt: visitor, tz: tz, l: (navigator.language || '').slice(0, 8)
    });

    // Exit beacon once, on first hide/leave — carries the vitals that
    // only settle at end of page life
    var exited = false;
    function onExit() {
      if (exited) return;
      exited = true;
      send({
        e: 'exit',
        d: device,
        lcp: lcp,
        cls: Math.round(cls * 1000),
        inp: inp,
        fcp: fcp,
        sc: maxScroll,
        eng: engaged
      });
    }
    addEventListener('visibilitychange', function () {
      if (document.visibilityState === 'hidden') onExit();
    });
    addEventListener('pagehide', onExit);
  }
})();
