/* Storefront behaviour. The site works without it except payment, slots and the panchang. */
(function () {
  'use strict';
  var $ = function (s, r) { return (r || document).querySelector(s); };
  var $$ = function (s, r) { return Array.prototype.slice.call((r || document).querySelectorAll(s)); };
  var base = document.body.dataset.base || '';
  var esc = function (s) { var d = document.createElement('div'); d.textContent = s; return d.innerHTML; };

  function toast(msg, bad, link) {
    $$('.toast-msg').forEach(function (t) { t.remove(); });
    var t = document.createElement('div');
    t.className = 'toast-msg' + (bad ? ' bad' : '');
    t.setAttribute('role', 'status');
    t.innerHTML = esc(msg) + (link ? '<a href="' + base + '/cart">View cart</a>' : '');
    document.body.appendChild(t);
    setTimeout(function () { t.remove(); }, 4500);
  }
  function send(form) {
    return fetch(form.action, { method: 'POST', body: new FormData(form), headers: { 'X-Requested-With': 'XMLHttpRequest' }, credentials: 'same-origin' })
      .then(function (r) { return r.json().then(function (d) { d.http = r.status; return d; }); });
  }

  /* Add to cart and wishlist without leaving the page */
  document.addEventListener('submit', function (e) {
    var f = e.target;
    if (f.matches('.js-add') && !(e.submitter && e.submitter.name === 'buy')) {
      e.preventDefault();
      send(f).then(function (d) {
        if (d.ok) { $$('.js-count').forEach(function (b) { b.textContent = d.count; b.hidden = !d.count; }); }
        toast(d.ok ? d.message : d.error, !d.ok, d.ok);
      }).catch(function () { f.submit(); });
    } else if (f.matches('.js-wish')) {
      e.preventDefault();
      send(f).then(function (d) {
        if (d.login) { location.href = d.login; return; }
        if (d.ok) { var b = $('button', f); b.classList.toggle('on', d.on); $('i', b).className = 'bi bi-heart' + (d.on ? '-fill' : ''); b.setAttribute('aria-pressed', d.on); }
        toast(d.ok ? d.message : d.error, !d.ok);
      }).catch(function () { f.submit(); });
    } else if (f.dataset.confirm && !confirm(f.dataset.confirm)) {
      e.preventDefault();
    } else if (f.method === 'post' && !f.dataset.multi) { // stop double submits
      setTimeout(function () { $$('button[type=submit],button:not([type])', f).forEach(function (b) { b.disabled = true; }); }, 0);
    }
  });
  window.addEventListener('pageshow', function (e) { if (e.persisted) { $$('button[disabled]').forEach(function (b) { b.disabled = false; }); } });
  $$('.js-auto').forEach(function (el) { el.addEventListener('change', function () { el.form.requestSubmit(); }); });

  /* Product page */
  $$('.thumbs button').forEach(function (b) { b.addEventListener('click', function () { $('.pdp-main img').src = b.dataset.src; $$('.thumbs button').forEach(function (x) { x.classList.toggle('on', x === b); }); }); });
  $$('input[name=variant][data-price]').forEach(function (r) { r.addEventListener('change', function () { $('#js-price').innerHTML = r.dataset.price; var q = $('.qty'); if (q) { q.max = r.dataset.stock; } }); });
  var pin = $('#js-pin');
  if (pin) {
    pin.addEventListener('submit', function (e) {
      e.preventDefault();
      var out = $('#js-pin-out');
      fetch(base + '/api/pincode/' + encodeURIComponent($('input', pin).value) + '?product=' + pin.dataset.product, { headers: { 'X-Requested-With': 'XMLHttpRequest' } }).then(function (r) { return r.json(); }).then(function (d) { out.textContent = d.message || d.error; out.className = 'small ' + (d.ok ? 'text-success' : 'text-danger'); });
    });
  }

  /* Saved addresses, and shipping for the PIN code typed */
  $$('.js-address').forEach(function (s) {
    s.addEventListener('change', function () {
      var o = s.selectedOptions[0];
      if (!o || !o.dataset.a) { return; }
      var a = JSON.parse(o.dataset.a);
      ['name', 'phone', 'address', 'city', 'state', 'pincode'].forEach(function (k) { var i = s.form.elements[k]; if (i) { i.value = a[k]; } });
      if (s.form.elements.pincode) { s.form.elements.pincode.dispatchEvent(new Event('input')); }
    });
  });
  var quote = $('#js-quote');
  if (quote) {
    var pc = quote.form ? quote.form.elements.pincode : $('input[name=pincode]');
    pc.addEventListener('input', function () {
      if (!/^\d{6}$/.test(pc.value)) { return; }
      fetch(base + '/checkout/quote?pincode=' + pc.value, { headers: { 'X-Requested-With': 'XMLHttpRequest' }, credentials: 'same-origin' }).then(function (r) { return r.json(); }).then(function (d) {
        $('#js-ship').textContent = d.shipping; $('#js-total').textContent = d.total;
        quote.textContent = d.error || d.note || ''; quote.className = 'small mt-2 ' + (d.error ? 'text-danger' : 'muted');
      });
    });
  }

  /* Booking: load free times for the chosen day */
  var date = $('#js-date');
  if (date) {
    var load = function () {
      var out = $('#js-slots');
      if (!date.value) { return; }
      out.innerHTML = '<span class="muted">Checking free times…</span>';
      fetch(base + '/api/slots?pandit=' + date.dataset.pandit + '&service=' + date.dataset.service + '&date=' + date.value + (date.dataset.booking ? '&booking=' + date.dataset.booking : ''), { headers: { 'X-Requested-With': 'XMLHttpRequest' } }).then(function (r) { return r.json(); }).then(function (d) {
        out.innerHTML = d.slots && d.slots.length ? '<div class="opts">' + d.slots.map(function (s) { return '<label><input type="radio" name="time" required value="' + s.value + '"' + (s.value === date.dataset.time ? ' checked' : '') + '><span>' + s.label + '</span></label>'; }).join('') + '</div>' : '<span class="text-danger">No free time on this day. Please try another date.</span>';
      }).catch(function () { out.textContent = 'Could not load times. Please try again.'; });
    };
    date.addEventListener('change', load); load();
  }

  /* Waiting for the gateway to confirm */
  var wait = $('#js-wait');
  if (wait) {
    var n = 0, t = setInterval(function () {
      fetch(wait.dataset.url, { headers: { 'X-Requested-With': 'XMLHttpRequest' }, credentials: 'same-origin' }).then(function (r) { return r.json(); }).then(function (d) { if (d.done) { clearInterval(t); location.href = wait.dataset.next; } });
      if (++n > 20) { clearInterval(t); $('#js-wait-text').textContent = 'Your bank is taking longer than usual. We will email you as soon as it is confirmed, so you can close this page.'; }
    }, 5000);
  }

  /* Panchang and rashifal */
  var P = window.Panchang;
  if (P) {
    var td = P.today(), d = P.day(td[0], td[1], td[2]);
    var rows = function (x) {
      return '<table class="spec"><tr><th>Vaar</th><td>' + x.vaar + '</td></tr><tr><th>Maas</th><td>' + x.maas + ', ' + x.paksha + ' paksha</td></tr><tr><th>Tithi</th><td>' + x.tithi + ' (' + x.tithiHi + ')<br><span class="small muted">till ' + x.tithiEnd + '</span></td></tr><tr><th>Nakshatra</th><td>' + x.nakshatra + '<br><span class="small muted">till ' + x.nakshatraEnd + '</span></td></tr><tr><th>Yog, karan</th><td>' + x.yog + ', ' + x.karan + '</td></tr><tr><th>Chandra rashi</th><td>' + x.moonRashi + '</td></tr><tr><th>Suryoday</th><td>' + x.sunrise + '</td></tr><tr><th>Suryast</th><td>' + x.sunset + '</td></tr>' + (x.vrat.length ? '<tr><th>Vrat</th><td><b>' + x.vrat.join(', ') + '</b></td></tr>' : '') + '</table>';
    };
    var strip = $('#js-today');
    if (strip) { strip.innerHTML = '<span><b>Aaj:</b> ' + d.maas + ' ' + d.paksha + ' ' + d.tithi + '</span><span><b>Nakshatra:</b> ' + d.nakshatra + '</span><span><b>Suryoday:</b> ' + d.sunrise + '</span>' + (d.vrat.length ? '<span><b>Vrat:</b> ' + d.vrat.join(', ') + '</span>' : ''); }
    var panel = $('#js-dock-panel'), open = '';
    var show = function (kind) {
      if (open === kind) { panel.hidden = true; open = ''; return; }
      open = kind; panel.hidden = false;
      if (kind === 'panchang') { panel.innerHTML = '<h3>Aaj ka Panchang</h3><p class="small muted mb-2">Lucknow ke liye</p>' + rows(d) + '<a class="btn btn-line btn-sm mt-3" href="' + base + '/panchang">Poora calendar dekhein</a>'; }
      else {
        var last = 0; try { last = +localStorage.getItem('rashi') || 0; } catch (e) {}
        panel.innerHTML = '<h3>Aaj ka Rashifal</h3><label class="form-label" for="js-rashi">Apni rashi chunein</label><select id="js-rashi" class="form-select">' + P.RASHI.map(function (r, i) { return '<option value="' + i + '"' + (i === last ? ' selected' : '') + '>' + r + '</option>'; }).join('') + '</select><p class="mt-3" id="js-rf"></p><p class="small muted">Chandra aaj ' + d.moonRashi + ' rashi mein hain. ' + P.tip(d.weekday) + '</p><p class="small mb-0">Ye saamanya margdarshan hai. Poori kundli ke liye consult karein: <a href="tel:+91' + panel.dataset.phone + '">' + panel.dataset.phone + '</a></p>';
        var s = $('#js-rashi'), up = function () { $('#js-rf').textContent = P.rashifal(d.moonRashiIndex, +s.value); try { localStorage.setItem('rashi', s.value); } catch (e) {} };
        s.addEventListener('change', up); up();
      }
    };
    $$('[data-dock]').forEach(function (b) {
      b.addEventListener('click', function () { show(b.dataset.dock); });
      if (window.matchMedia('(hover:hover)').matches) { b.addEventListener('mouseenter', function () { if (open !== b.dataset.dock) { show(b.dataset.dock); } }); }
    });
    document.addEventListener('click', function (e) { if (open && !e.target.closest('#js-dock-panel,[data-dock]')) { panel.hidden = true; open = ''; } });
    document.addEventListener('keydown', function (e) { if (e.key === 'Escape' && open) { panel.hidden = true; open = ''; } });

    var cal = $('#js-cal');
    if (cal) {
      var y = td[0], m = td[1];
      var draw = function (sel) {
        var first = new Date(Date.UTC(y, m, 1)), days = new Date(Date.UTC(y, m + 1, 0)).getUTCDate(), h = '';
        ['Ravi', 'Som', 'Mangal', 'Budh', 'Guru', 'Shukra', 'Shani'].forEach(function (x) { h += '<div class="dow">' + x + '</div>'; });
        for (var i = 0; i < first.getUTCDay(); i++) { h += '<div></div>'; }
        for (var k = 1; k <= days; k++) { var x = P.day(y, m, k); h += '<button type="button" data-d="' + k + '" class="' + (x.tithiIndex === 14 ? 'pur ' : '') + (x.tithiIndex === 29 ? 'ama ' : '') + (y === td[0] && m === td[1] && k === td[2] ? 'now ' : '') + (k === sel ? 'sel' : '') + '"><b>' + k + ' ' + (x.paksha === 'Shukla' ? '○' : '●') + '</b>' + x.tithi + '</button>'; }
        cal.innerHTML = h;
        $('#js-cal-title').textContent = first.toLocaleString('en-IN', { month: 'long', year: 'numeric', timeZone: 'UTC' });
        $('#js-cal-day').innerHTML = '<h2>' + sel + ' ' + first.toLocaleString('en-IN', { month: 'long', timeZone: 'UTC' }) + '</h2>' + rows(P.day(y, m, sel));
        $$('button', cal).forEach(function (b) { b.addEventListener('click', function () { draw(+b.dataset.d); }); });
      };
      var go = function (n) { m += n; if (m < 0) { m = 11; y--; } if (m > 11) { m = 0; y++; } draw(1); };
      $('#js-prev').addEventListener('click', function () { go(-1); }); $('#js-next').addEventListener('click', function () { go(1); });
      draw(td[2]);
    }
  }
  $$('[data-share]').forEach(function (b) { if (!navigator.share) { b.hidden = true; return; } b.addEventListener('click', function () { navigator.share({ title: document.title, url: location.href }).catch(function () {}); }); });
  $$('[data-print]').forEach(function (b) { b.addEventListener('click', function () { window.print(); }); });
})();
