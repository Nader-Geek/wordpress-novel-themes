/** Shared, dependency-free page ordering; WordPress supplies the media dialog. */
(function () {
  'use strict';
  var t = window.xvComicPages || {};
  document.querySelectorAll('[data-xv-pages-manager]').forEach(function (root) {
    var list = root.querySelector('[data-xv-pages-list]');
    var order = root.querySelector('[data-xv-pages-order]');
    var fileInput = root.querySelector('[data-xv-pages-files]');
    var count = root.querySelector('[data-xv-pages-upload-count]');
    var status = root.querySelector('[data-xv-pages-status]');
    var dialog = root.querySelector('[data-xv-pages-preview]');
    var dirty = false, saving = false, sequence = 0, dragged = null;
    var items = Array.from(list.children).map(function (row) {
      return { id: Number(row.dataset.xvPageId), name: row.dataset.name, src: row.dataset.src, thumb: row.dataset.thumb };
    });
    function key(item) { return item.id ? 'id-' + item.id : item.key; }
    function button(label, action) {
      var el = document.createElement('button');
      el.type = 'button'; el.className = 'xv-comic-page-btn';
      el.textContent = label; el.dataset.pageAction = action;
      return el;
    }
    function synchronize() {
      var files = items.filter(function (item) { return !!item.file; });
      if (fileInput && files.length) {
        try {
          var transfer = new DataTransfer();
          files.forEach(function (item) { transfer.items.add(item.file); });
          fileInput.files = transfer.files;
        } catch (err) { status.textContent = t.filesError || ''; return false; }
      } else if (fileInput) { fileInput.value = ''; }
      count.value = String(files.length);
      order.value = JSON.stringify(items.map(function (item) {
        return item.id || 'upload:' + files.indexOf(item);
      }));
      return true;
    }
    function render(changed, focusKey, focusAction) {
      synchronize();
      list.replaceChildren();
      items.forEach(function (item, index) {
        var row = document.createElement('li');
        row.className = 'xv-comic-page-item'; row.draggable = true; row.dataset.pageKey = key(item);
        var number = document.createElement('span');
        number.className = 'xv-comic-page-number'; number.textContent = String(index + 1);
        var preview = button('', 'preview'); preview.classList.add('xv-comic-page-image-button');
        preview.setAttribute('aria-label', (t.preview || '') + ' ' + (index + 1));
        var image = document.createElement('img'); image.src = item.thumb || item.src;
        image.alt = ''; image.loading = 'lazy'; image.className = 'xv-comic-page-thumb'; preview.append(image);
        var name = document.createElement('span'); name.className = 'xv-comic-page-name';
        name.textContent = item.name || '#' + item.id;
        if (item.file) {
          var pending = document.createElement('small'); pending.textContent = t.pending || '';
          name.append(document.createElement('br'), pending);
        }
        var actions = document.createElement('span'); actions.className = 'xv-comic-page-actions';
        var up = button('↑', 'up'); up.setAttribute('aria-label', (t.up || '') + ': ' + name.textContent); up.disabled = index === 0;
        var down = button('↓', 'down'); down.setAttribute('aria-label', (t.down || '') + ': ' + name.textContent); down.disabled = index === items.length - 1;
        var replace = button(t.replace || 'Replace', 'replace'); replace.hidden = !(window.wp && wp.media);
        var remove = button('×', 'remove'); remove.classList.add('is-danger'); remove.setAttribute('aria-label', (t.remove || '') + ': ' + name.textContent);
        actions.append(up, down, replace, remove); row.append(number, preview, name, actions); list.append(row);
      });
      root.querySelector('[data-xv-pages-empty]').hidden = items.length > 0;
      root.querySelector('[data-xv-pages-total]').textContent = (t.page || 'Page') + ': ' + items.length;
      if (changed) {
        dirty = true; status.textContent = t.changed || '';
        order.dispatchEvent(new Event('change', { bubbles: true }));
      }
      if (focusKey) {
        var row = Array.from(list.children).find(function (child) { return child.dataset.pageKey === focusKey; });
        var target = row && row.querySelector('[data-page-action="' + focusAction + '"]:not(:disabled)');
        if (target) { target.focus(); }
        else if (row) { row.querySelector('button').focus(); }
      }
    }
    function release(item) { if (item && item.file) { URL.revokeObjectURL(item.src); } }
    function chooseMedia(replaceKey) {
      if (!(window.wp && wp.media)) { return; }
      var frame = wp.media({ title: t.mediaTitle, button: { text: t.usePages }, library: { type: 'image' }, multiple: !replaceKey });
      frame.on('open', function () {
        if (replaceKey && frame.content) { frame.content.mode('browse'); }
        // Per-request flag tells WordPress not to shrink very tall comic strips.
        var uploader = frame.uploader && frame.uploader.uploader;
        if (uploader && uploader.param) { uploader.param('xv_comic_page_upload', '1'); }
      });
      frame.on('select', function () {
        var selection = frame.state().get('selection').toJSON();
        var selected = selection.map(function (media) {
          return { id: Number(media.id), name: media.filename || media.title, src: media.url, thumb: media.url };
        });
        if (replaceKey) {
          var at = items.findIndex(function (item) { return key(item) === replaceKey; });
          if (at < 0 || !selected.length) { return; }
          if (items.some(function (item, index) { return index !== at && item.id === selected[0].id; })) { return; }
          release(items[at]); items[at] = selected[0];
        } else {
          selected.forEach(function (item) {
            if (!items.some(function (old) { return old.id === item.id; })) { items.push(item); }
          });
        }
        render(true);
      });
      frame.open();
    }
    var add = root.querySelector('[data-xv-pages-add]');
    if (add) { add.addEventListener('click', function () { chooseMedia(); }); }
    root.querySelector('[data-xv-pages-sort]').addEventListener('click', function () {
      var collator = new Intl.Collator(undefined, { numeric: true, sensitivity: 'base' });
      items.sort(function (a, b) { return collator.compare(a.name || '', b.name || ''); }); render(true);
    });
    root.querySelector('[data-xv-pages-clear]').addEventListener('click', function () {
      if (!items.length || !window.confirm(t.clearAsk)) { return; }
      items.forEach(release); items = []; render(true);
    });
    if (fileInput) {
      fileInput.addEventListener('change', function () {
        var incoming = Array.from(fileInput.files || []);
        // Capability-detect before mixing local files with the persisted order.
        try { new DataTransfer(); } catch (err) { status.textContent = t.filesError || ''; return; }
        incoming.sort(function (a, b) { return a.name.localeCompare(b.name, undefined, { numeric: true }); });
        incoming.forEach(function (file) {
          var src = URL.createObjectURL(file);
          items.push({ key: 'file-' + (++sequence), file: file, name: file.name, src: src, thumb: src });
        });
        render(true);
      });
    }
    list.addEventListener('click', function (event) {
      var action = event.target.closest('[data-page-action]');
      if (!action) { return; }
      var row = action.closest('[data-page-key]');
      var at = items.findIndex(function (item) { return key(item) === row.dataset.pageKey; });
      if (at < 0) { return; }
      var item = items[at], name = action.dataset.pageAction;
      if (name === 'preview') {
        dialog.querySelector('img').src = item.src;
        dialog.querySelector('img').alt = item.name || '';
        if (dialog.showModal) { dialog.showModal(); } else { window.open(item.src, '_blank', 'noopener'); }
        return;
      }
      if (name === 'replace') { chooseMedia(key(item)); return; }
      if (name === 'remove') { release(item); items.splice(at, 1); }
      if (name === 'up' && at > 0) { items.splice(at - 1, 0, items.splice(at, 1)[0]); }
      if (name === 'down' && at < items.length - 1) { items.splice(at + 1, 0, items.splice(at, 1)[0]); }
      render(true, name === 'remove' ? (items[Math.min(at, items.length - 1)] ? key(items[Math.min(at, items.length - 1)]) : null) : key(item), name === 'remove' ? 'preview' : name);
    });
    root.querySelector('[data-xv-pages-close]').addEventListener('click', function () { dialog.close(); });
    dialog.addEventListener('click', function (event) { if (event.target === dialog) { dialog.close(); } });
    list.addEventListener('dragstart', function (event) {
      var row = event.target.closest('[data-page-key]');
      if (!row) { return; }
      dragged = row; row.classList.add('is-dragging');
      event.dataTransfer.effectAllowed = 'move'; event.dataTransfer.setData('text/plain', row.dataset.pageKey);
    });
    list.addEventListener('dragover', function (event) {
      if (!dragged) { return; } event.preventDefault();
      var target = event.target.closest('[data-page-key]');
      if (!target || target === dragged) { return; }
      var rect = target.getBoundingClientRect();
      list.insertBefore(dragged, event.clientY < rect.top + rect.height / 2 ? target : target.nextSibling);
    });
    list.addEventListener('drop', function (event) { if (dragged) { event.preventDefault(); } });
    list.addEventListener('dragend', function () {
      if (!dragged) { return; }
      var map = new Map(items.map(function (item) { return [key(item), item]; }));
      items = Array.from(list.children).map(function (row) { return map.get(row.dataset.pageKey); });
      dragged = null; render(true);
    });
    if (root.closest('form')) { root.closest('form').addEventListener('submit', function (event) { if (!synchronize()) { event.preventDefault(); return; } saving = true; }); }
    window.addEventListener('beforeunload', function (event) { if (dirty && !saving && !document.body.classList.contains('block-editor-page')) { event.preventDefault(); event.returnValue = ''; } });
    render(false);
  });
})();
