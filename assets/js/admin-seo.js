/** Image selection and helpful counts for the SEO & Social Sharing metabox. */
(function () {
  'use strict';

  function init() {
    var box = document.querySelector('.infinity-seo-fields');
    if (!box) return;
    var strings = window.infinitySeoEditor || {};
    var field = box.querySelector('#infinity-social-image-id');
    var preview = box.querySelector('#infinity-seo-image-preview');
    var choose = box.querySelector('[data-infinity-seo-choose]');
    var remove = box.querySelector('[data-infinity-seo-remove]');
    var frame;

    function announce(message) {
      if (window.wp && wp.a11y) wp.a11y.speak(message);
    }

    function updateImage(image) {
      field.value = image ? image.id : '';
      preview.textContent = '';
      remove.hidden = !image;
      remove.classList.toggle('hidden', !image);
      if (image) {
        var img = document.createElement('img');
        img.src = image.sizes && image.sizes.medium ? image.sizes.medium.url : image.url;
        img.alt = image.alt || '';
        img.style.width = '280px';
        img.style.maxWidth = '100%';
        img.style.height = 'auto';
        preview.appendChild(img);
      }
      field.dispatchEvent(new Event('change', { bubbles: true }));
    }

    choose.addEventListener('click', function () {
      if (!window.wp || !wp.media) return;
      if (!frame) {
        frame = wp.media({
          title: strings.choose,
          button: { text: strings.use },
          library: { type: 'image' },
          multiple: false
        });
        frame.on('open', function () {
          var selection = frame.state().get('selection');
          selection.reset();
          if (field.value) selection.add(wp.media.attachment(Number(field.value)));
        });
        frame.on('select', function () {
          var selected = frame.state().get('selection').first();
          if (!selected) return;
          var image = selected.toJSON();
          if (image.type !== 'image') return;
          updateImage(image);
          announce(strings.selected);
        });
      }
      frame.open();
    });

    remove.addEventListener('click', function () {
      updateImage(null);
      choose.focus();
      announce(strings.removed);
    });

    box.querySelectorAll('[data-infinity-seo-count]').forEach(function (input) {
      var output = document.getElementById(input.id + '-count');
      function updateCount() {
        var count = Array.from(input.value).length;
        output.textContent = strings.count.replace('%d', String(count));
      }
      input.addEventListener('input', updateCount);
      updateCount();
    });
  }

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', init);
  } else {
    init();
  }
})();
