/* Dashboard behaviour: menu, bulk selection, repeatable rows and the text editor. */
(function () {
  'use strict';
  var $$ = function (s, r) { return Array.prototype.slice.call((r || document).querySelectorAll(s)); };
  var side = document.querySelector('.side'), tog = document.querySelector('.side-toggle');
  if (tog) {
    tog.addEventListener('click', function (e) { e.stopPropagation(); side.classList.toggle('open'); });
    document.addEventListener('click', function (e) { if (!e.target.closest('.side')) { side.classList.remove('open'); } });
    var on = side.querySelector('.on'); if (on) { side.scrollTop = Math.max(0, on.offsetTop - 300); }
  }
  $$('.js-all').forEach(function (a) { a.addEventListener('change', function () { $$('input[name="ids[]"]').forEach(function (c) { c.checked = a.checked; }); }); });

  // Buttons that ask first
  $$('button[data-ask]').forEach(function (b) { b.addEventListener('click', function (e) { if (!confirm(b.dataset.ask)) { e.preventDefault(); } }); });

  // Add and remove rows (attributes, variants)
  $$('[data-add]').forEach(function (b) {
    b.addEventListener('click', function () {
      var t = document.getElementById(b.dataset.add), box = document.querySelector(b.dataset.to), n = t.content.cloneNode(true);
      box.appendChild(n);
      if (b.dataset.names) { b.dataset.names.split('|').forEach(function (x, i) { if (i) { box.appendChild(t.content.cloneNode(true)); } box.lastElementChild.querySelector('input').value = x; }); b.remove(); }
      box.lastElementChild.querySelector('input').focus();
    });
  });
  document.addEventListener('click', function (e) { var b = e.target.closest('[data-del]'); if (b) { b.closest(b.dataset.del).remove(); } });

  // Fields that belong to one product type
  var type = document.getElementById('js-type');
  if (type) {
    var up = function () { $$('[data-for]').forEach(function (x) { x.hidden = x.dataset.for.split(' ').indexOf(type.value) < 0; }); };
    type.addEventListener('change', up); up();
  }

  // Small formatting editor over a textarea
  $$('textarea.js-rte').forEach(function (ta) {
    var bar = document.createElement('div'), ed = document.createElement('div');
    bar.className = 'rte-bar'; ed.className = 'rte'; ed.contentEditable = 'true'; ed.setAttribute('role', 'textbox'); ed.setAttribute('aria-multiline', 'true'); ed.setAttribute('aria-label', ta.dataset.label || 'Text');
    var v = ta.value; ed.innerHTML = /<\w+/.test(v) ? v : v.split(/\n+/).filter(Boolean).map(function (l) { var d = document.createElement('p'); d.textContent = l; return d.outerHTML; }).join('');
    [['Bold', 'bold'], ['Italic', 'italic'], ['Heading', 'formatBlock', 'h2'], ['Small heading', 'formatBlock', 'h3'], ['Paragraph', 'formatBlock', 'p'], ['Bullets', 'insertUnorderedList'], ['Numbers', 'insertOrderedList'], ['Link', 'createLink'], ['Clear', 'removeFormat']].forEach(function (c) {
      var b = document.createElement('button'); b.type = 'button'; b.textContent = c[0];
      b.addEventListener('mousedown', function (e) { e.preventDefault(); });
      b.addEventListener('click', function () { ed.focus(); var x = c[2]; if (c[1] === 'createLink') { x = prompt('Link address'); if (!x) { return; } } document.execCommand(c[1], false, x); });
      bar.appendChild(b);
    });
    ed.addEventListener('paste', function (e) { e.preventDefault(); document.execCommand('insertText', false, (e.clipboardData || window.clipboardData).getData('text/plain')); });
    ta.hidden = true; ta.required = false; ta.before(bar, ed);
    ta.form.addEventListener('submit', function () { ta.value = ed.textContent.trim() || ed.querySelector('img') ? ed.innerHTML : ''; }, true);
  });
  $$('.js-copy').forEach(function (b) { b.addEventListener('click', function () { navigator.clipboard.writeText(b.dataset.copy).then(function () { b.textContent = 'Copied'; }); }); });
})();
