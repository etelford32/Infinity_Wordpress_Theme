/**
 * Explore the Universe 2175 demo modal (front page).
 *
 * Every [data-etu-demo-open] link is a real link to the demo, so it
 * works with JavaScript off, in a new tab (middle / modified clicks are
 * left alone) and for crawlers. A plain left click opens the modal
 * instead: play the demo, wishlist on Steam, or visit the game's site.
 * Uses the native <dialog>, which brings focus trapping, Esc to close
 * and the inert page behind it for free. Opener clicks are counted by
 * ga-events.js under cta "demo_modal"; the modal's own links carry
 * their own cta (demo / wishlist / website).
 */
(function () {
  'use strict';

  var dialog = document.getElementById('etu-demo-modal');
  var openers = document.querySelectorAll('[data-etu-demo-open]');
  if (!dialog || !openers.length || typeof dialog.showModal !== 'function') return;

  var lastOpener = null;

  function open(ev) {
    if (ev.defaultPrevented || ev.button !== 0 || ev.metaKey || ev.ctrlKey || ev.shiftKey || ev.altKey) return;
    ev.preventDefault();
    lastOpener = ev.currentTarget;
    dialog.showModal();
    document.documentElement.classList.add('etu-demo-modal-open');
    var play = dialog.querySelector('.etu-demo-modal-play');
    if (play) play.focus();
  }

  Array.prototype.forEach.call(openers, function (a) {
    a.addEventListener('click', open);
  });

  // Backdrop click: the dialog element itself is the backdrop area
  dialog.addEventListener('click', function (ev) {
    if (ev.target === dialog) dialog.close();
  });

  Array.prototype.forEach.call(dialog.querySelectorAll('[data-etu-demo-close]'), function (btn) {
    btn.addEventListener('click', function () { dialog.close(); });
  });

  // Leaving for the demo, Steam or the site: close behind the new tab
  Array.prototype.forEach.call(dialog.querySelectorAll('a[href]'), function (a) {
    a.addEventListener('click', function () {
      setTimeout(function () { if (dialog.open) dialog.close(); }, 150);
    });
  });

  dialog.addEventListener('close', function () {
    document.documentElement.classList.remove('etu-demo-modal-open');
    if (lastOpener && document.contains(lastOpener)) {
      // the art link is tabindex=-1; send focus to its visible sibling
      var target = lastOpener.getAttribute('tabindex') === '-1'
        ? (lastOpener.closest('.hero-demo-card') || document).querySelector('.hero-demo-link') || lastOpener
        : lastOpener;
      target.focus();
    }
  });
})();
