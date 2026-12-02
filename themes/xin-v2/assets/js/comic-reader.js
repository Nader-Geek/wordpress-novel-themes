/** Comic layout and native swipe scrolling. UI RTL never changes page order. */
(function () {
  'use strict';
  var shell = document.querySelector('[data-xv-comic]');
  if (!shell) { return; }
  var dict = (window.xvData && xvData.i18n) || {};
  var dirs = ['vertical', 'rtl', 'ltr'], fits = ['', 'wide', 'full'];
  var labels = { vertical: dict.dirDown, rtl: dict.dirRtl, ltr: dict.dirLtr };
  var directionKey = 'xv-comic-dir:' + shell.dataset.xvTitle;
  function read(key, fallback) { try { return localStorage.getItem(key) || fallback; } catch (e) { return fallback; } }
  function write(key, value) { try { localStorage.setItem(key, value); } catch (e) {} }
  var saved = read(directionKey, ''), fit = read('xv-comic-fit', '');
  if (dirs.indexOf(saved) >= 0) { shell.dataset.xvDir = saved; }
  if (fits.indexOf(fit) >= 0 && fit) { shell.dataset.xvFit = fit; }
  var scroller = shell.querySelector('[data-xv-comic-pages]');
  var pages = scroller ? Array.from(scroller.querySelectorAll('.xv-comic-page')) : [];
  // URLs are emitted only for open chapters and complete alternate servers.
  var sourceSelect = shell.querySelector('[data-xv-comic-source]');
  var sourceData = shell.querySelector('[data-xv-comic-sources]');
  if (sourceSelect && sourceData) {
    var sources = [];
    try { sources = JSON.parse(sourceData.textContent); } catch (e) {}
    function changeSource(id) {
      var source = sources.find(function (item) { return item.id === id; });
      if (!source || !Array.isArray(source.urls) || source.urls.length !== pages.length) { return; }
      pages.forEach(function (page, index) { page.removeAttribute('srcset'); page.removeAttribute('sizes'); page.src = source.urls[index]; });
      sourceSelect.value = id;
    }
    var preferredSource = read('xv-comic-source', 'default');
    if (preferredSource !== 'default') { changeSource(preferredSource); }
    sourceSelect.addEventListener('change', function () { changeSource(sourceSelect.value); write('xv-comic-source', sourceSelect.value); });
  }
  var current = 0;
  var previous = shell.querySelector('[data-xv-comic-page-prev]');
  var next = shell.querySelector('[data-xv-comic-page-next]');
  function label() {
    var out = shell.querySelector('[data-xv-comic-dir-label]');
    if (out) { out.textContent = labels[shell.dataset.xvDir] || ''; }
    if (scroller) { scroller.scrollLeft = 0; }
    current = 0; pageStatus();
  }
  function pageStatus() {
    var out = shell.querySelector('[data-xv-comic-page-status]');
    if (out) { out.textContent = out.dataset.template.replace('%1$s', String(current + 1)).replace('%2$s', String(pages.length)); }
    if (previous) { previous.disabled = current === 0; }
    if (next) { next.disabled = current >= pages.length - 1; }
  }
  function goPage(index) {
    index = Math.max(0, Math.min(index, pages.length - 1));
    if (!pages[index]) { return; }
    current = index;
    pages[index].scrollIntoView({ block: 'nearest', inline: 'center', behavior: matchMedia('(prefers-reduced-motion: reduce)').matches ? 'auto' : 'smooth' });
    pageStatus();
  }
  shell.addEventListener('click', function (event) {
    if (event.target.closest('[data-xv-comic-dir]')) {
      shell.dataset.xvDir = dirs[(dirs.indexOf(shell.dataset.xvDir) + 1) % dirs.length];
      write(directionKey, shell.dataset.xvDir); label(); return;
    }
    if (event.target.closest('[data-xv-comic-fit]')) {
      var value = fits[(fits.indexOf(shell.dataset.xvFit || '') + 1) % fits.length];
      if (value) { shell.dataset.xvFit = value; } else { delete shell.dataset.xvFit; }
      write('xv-comic-fit', value); return;
    }
    if (event.target.closest('[data-xv-comic-page-prev]')) { goPage(current - 1); }
    if (event.target.closest('[data-xv-comic-page-next]')) { goPage(current + 1); }
  });
  if (scroller) {
    var waiting = false;
    scroller.addEventListener('scroll', function () {
      if (waiting || shell.dataset.xvDir === 'vertical') { return; }
      waiting = true;
      requestAnimationFrame(function () {
        waiting = false;
        var rect = scroller.getBoundingClientRect(), middle = rect.left + rect.width / 2;
        var distance = Infinity;
        pages.forEach(function (page, index) {
          var box = page.getBoundingClientRect(), d = Math.abs(box.left + box.width / 2 - middle);
          if (d < distance) { distance = d; current = index; }
        });
        pageStatus();
      });
    }, { passive: true });
  }
  label();
  document.addEventListener('keydown', function (event) {
    if (event.target.closest('input,textarea,select,button,[contenteditable="true"]') || event.metaKey || event.ctrlKey || event.altKey) { return; }
    if (event.key !== 'ArrowLeft' && event.key !== 'ArrowRight') { return; }
    var rtl = shell.dataset.xvDir === 'rtl';
    var forward = event.key === (rtl ? 'ArrowLeft' : 'ArrowRight');
    if (scroller && scroller.contains(event.target) && shell.dataset.xvDir !== 'vertical') {
      event.preventDefault(); goPage(current + (forward ? 1 : -1)); return;
    }
    var link = shell.querySelector(forward ? '[data-xv-next]' : '[data-xv-prev]');
    if (link) { event.preventDefault(); link.click(); }
  });
  // Reuse the existing account progress endpoint; never send a locked chapter.
  if (pages.length && shell.dataset.xvOpen === '1' && window.xvData && xvData.loggedIn) {
    fetch(xvData.root + 'progress', {
      method: 'POST', credentials: 'same-origin',
      headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': xvData.nonce },
      body: JSON.stringify({ chapter: Number(shell.dataset.xvChapter) })
    }).then(function (response) { return response.json(); }).catch(function () {});
  }
})();
