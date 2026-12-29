/**
 * GA4 funnel events on top of Site Kit's gtag.js.
 *
 * Site Kit owns the tag and the pageview; this only sends events, and
 * only when gtag (or its dataLayer) is actually on the page — Site Kit
 * leaves it off for logged-in admins, so your own visits stay out.
 *
 * Append ?ga_debug=1 to any URL to flag events for GA4 DebugView.
 */
(function () {
  'use strict';

  var cfg = window.infinityGa || {};
  var hosts = cfg.hosts || {};
  var context = cfg.context || 'other';
  var debug = /[?&]ga_debug=1\b/.test(location.search);

  function send(name, params) {
    params = params || {};
    params.page_context = context;
    if (debug) params.debug_mode = true;
    if (typeof window.gtag === 'function') {
      window.gtag('event', name, params);
    } else if (Array.isArray(window.dataLayer)) {
      // Same shape gtag() pushes, for setups that define it late
      window.dataLayer.push(['event', name, params]);
    }
  }

  function projectForLink(a) {
    var tagged = a.closest('[data-project]');
    if (tagged) return tagged.getAttribute('data-project');
    var host = (a.hostname || '').toLowerCase().replace(/^www\./, '');
    if (hosts[host]) return hosts[host];
    if (host === 'store.steampowered.com' && cfg.steamApp && a.pathname.indexOf('/app/' + cfg.steamApp) === 0) {
      return 'etu';
    }
    return '';
  }

  function placementFor(el) {
    var p = el.closest('[data-placement]');
    if (p) return p.getAttribute('data-placement');
    var sec = el.closest('section[id], [id].widget, aside[id]');
    return context + (sec ? '_' + sec.id : '');
  }

  // Visible label only: decorative layers (aria-hidden) are skipped so
  // stacked type effects don't repeat the label three times
  function text(el) {
    var label = el.getAttribute('aria-label');
    if (!label) {
      label = '';
      var walk = document.createTreeWalker(el, NodeFilter.SHOW_TEXT);
      while (walk.nextNode()) {
        if (!walk.currentNode.parentElement.closest('[aria-hidden="true"]')) label += ' ' + walk.currentNode.nodeValue;
      }
    }
    return label.replace(/\s+/g, ' ').trim().slice(0, 100);
  }

  /* ---- Behavioural readership signal, once per document ------------ */

  function trackEngagement() {
    // Never bootstrap tracking for excluded users or generate real reader
    // events in a test run. Reuse the theme's existing automation guard.
    if (debug || /[?&]orbit_check=1\b/.test(location.search) || window.infinityAutomated || navigator.webdriver ||
        window.infinityReaderTracking) return;
    window.infinityReaderTracking = true;

    var body = context === 'article' && document.querySelector('article.single-post .entry-content');
    var last = performance.now();
    var active = 0, reading = 0, lastAction = -Infinity, scrollUntil = -1;
    var previousY = window.scrollY;
    var scrolled = false, halfway = false, done = false;
    var listeners = [];
    var timer = setInterval(tick, 500);

    function on(target, name, handler) {
      target.addEventListener(name, handler, { passive: true });
      listeners.push(function () { target.removeEventListener(name, handler); });
    }

    function qualify(reason) {
      if (done || window.infinityAutomated || document.hidden) return;
      if (typeof window.gtag !== 'function' && !Array.isArray(window.dataLayer)) return;
      done = true;
      clearInterval(timer);
      listeners.forEach(function (remove) { remove(); });
      // Content type is built into GA4, so a breakdown works immediately.
      send('human_engaged', { engagement_reason: reason, content_type: reason });
    }

    function foreground() {
      return !document.hidden && document.hasFocus();
    }

    // Sample focused time only. Never credit a suspended tab for a long
    // gap between ticks, or count time spent in the header or comments
    // toward article reading. Stop polling once either time threshold
    // is sufficient for the next intentional scroll.
    function tick() {
      var now = performance.now();
      var delta = Math.min(1000, now - last);
      last = now;
      if (!foreground() || done) return;
      active += delta;
      if (body) {
        var rect = body.getBoundingClientRect();
        if (rect.height > 0 && rect.top < innerHeight && rect.bottom > 0) {
          reading += delta;
          if (scrolled && innerHeight - rect.top >= rect.height / 2) halfway = true;
        }
      }
      if (halfway && reading >= 10000) qualify('article_half');
      else if (active >= 15000) {
        clearInterval(timer);
        if (scrolled) qualify('active_scroll');
      }
    }

    function resetClock() {
      last = performance.now();
      scrollUntil = -1;
      previousY = window.scrollY;
    }

    // Scroll events alone also fire on history restoration and scrollTo().
    function scrollInput(e) {
      if (e.isTrusted && foreground()) scrollUntil = performance.now() + 1500;
    }

    function scroll() {
      var distance = Math.abs(window.scrollY - previousY);
      if (performance.now() > scrollUntil || !foreground()) {
        previousY = window.scrollY;
        return;
      }
      if (distance < 24) return;
      scrolled = true;
      tick();
    }

    function action() {
      var now = performance.now();
      if (now - lastAction < 750) return;
      if (isFinite(lastAction)) qualify('interactions');
      lastAction = now;
    }

    function key(e) {
      if (!e.isTrusted || !foreground() || e.repeat || e.isComposing ||
          e.metaKey || e.altKey || e.ctrlKey || /^(Shift|Control|Alt|Meta|CapsLock)$/.test(e.key)) return;
      if (/^(ArrowUp|ArrowDown|PageUp|PageDown|Home|End| )$/.test(e.key)) scrollInput(e);
      action();
    }

    function click(e) {
      if (!e.isTrusted || e.defaultPrevented || document.hidden) return;
      if (e.type === 'auxclick' && e.button !== 1) return;
      var a = e.target.closest && e.target.closest('a[href]');
      if (a && /^https?:$/.test(a.protocol)) {
        if (a.origin !== location.origin && projectForLink(a) &&
            (a.hostname !== 'store.steampowered.com' || a.pathname.split('/')[2] === String(cfg.steamApp))) {
          return qualify(a.hostname === 'store.steampowered.com' ||
            a.closest('[data-cta="demo"]') ? 'demo_link' : 'project_link');
        }
        if (a.origin === location.origin && a.pathname.replace(/\/$/, '') !== location.pathname.replace(/\/$/, '') &&
            ((location.pathname === '/writing/' && a.matches('section li a')) ||
              a.querySelector('.article-title') || a.matches('#picks li a, .post-navigation a, .related-posts a, a[data-type="post"], .fp-card-title a, a.fp-card-media, .fp-lead-title a, .entry-title a, .wp-block-post-title a'))) {
          return qualify('article_navigation');
        }
      }
      // A tap generates a click. Keyboard activation also produces a
      // click (detail 0) and has already been counted on keydown.
      if (e.detail > 0) action();
    }

    on(window, 'click', click);
    on(window, 'auxclick', click);
    on(window, 'keydown', key);
    on(window, 'wheel', scrollInput);
    on(window, 'touchmove', scrollInput);
    on(window, 'scroll', scroll);
    on(window, 'blur', resetClock);
    on(window, 'focus', resetClock);
    on(document, 'visibilitychange', resetClock);
  }
  trackEngagement();

  /* ---- Clicks through to a project -------------------------------- */

  addEventListener('click', function (e) {
    var a = e.target.closest ? e.target.closest('a[href]') : null;
    if (!a) return;

    var intent = a.closest('[data-intent]');
    if (intent) {
      send('project_intent', {
        project: intent.getAttribute('data-project') || '',
        intent: intent.getAttribute('data-intent')
      });
    }

    // In-page anchors are navigation, not conversions
    if (a.host === location.host) return;

    var project = projectForLink(a);
    if (!project) return;

    var ctaEl = a.closest('[data-cta]');
    var params = {
      project: project,
      placement: placementFor(a),
      cta: ctaEl ? ctaEl.getAttribute('data-cta') : 'link',
      link_url: a.href.split('?')[0],
      link_text: text(a),
      outbound: true
    };
    send('project_click', params);

    if (a.hostname === 'store.steampowered.com') {
      send('wishlist_click', params);
    }
  }, { capture: true, passive: true });

  /* ---- Project blocks seen (the top of the funnel) ---------------- */

  // Counted once the block's top reaches the upper 60% of the screen —
  // a ratio threshold would never fire for blocks taller than the
  // viewport, which on phones is all of them.

  var blocks = document.querySelectorAll('[data-project-block]');
  if (blocks.length && 'IntersectionObserver' in window) {
    var io = new IntersectionObserver(function (entries) {
      entries.forEach(function (entry) {
        if (!entry.isIntersecting) return;
        var el = entry.target;
        send('project_impression', {
          project: el.getAttribute('data-project-block'),
          placement: placementFor(el)
        });
        io.unobserve(el);
      });
    }, { rootMargin: '0px 0px -40% 0px' });
    Array.prototype.forEach.call(blocks, function (el) { io.observe(el); });
  }

  /* ---- Newsletter -------------------------------------------------- */

  document.addEventListener('infinity:subscribe', function (e) {
    send('sign_up', {
      method: 'email',
      source: (e.detail && e.detail.source) || 'subscribe-form'
    });
  });
})();
