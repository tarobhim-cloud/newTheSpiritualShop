/* Opens the gateway's own checkout. Only public values reach this file; the server verifies every payment. */
(function () {
  'use strict';
  var el = document.getElementById('js-pay');
  var note = document.getElementById('js-pay-note');
  var btn = document.getElementById('js-pay-btn');
  function fail() { note.textContent = 'The payment window could not open. Check your connection or ad blocker, then try again.'; btn.hidden = false; }
  function open() {
    btn.hidden = true;
    if (el.dataset.gateway === 'cashfree') {
      if (typeof window.Cashfree !== 'function') { return fail(); }
      window.Cashfree({ mode: el.dataset.mode }).checkout({ paymentSessionId: el.dataset.session, redirectTarget: '_self' }).then(function (r) { if (r && r.error) { fail(); } }, fail);
    } else {
      if (typeof window.Razorpay !== 'function') { return fail(); }
      var f = document.getElementById('js-rzp');
      var rz = new window.Razorpay({
        key: el.dataset.key, order_id: el.dataset.order, name: el.dataset.name, description: el.dataset.desc, theme: { color: '#8B1A1A' },
        prefill: { name: el.dataset.cname, email: el.dataset.email, contact: el.dataset.phone },
        handler: function (r) { f.elements.razorpay_payment_id.value = r.razorpay_payment_id; f.elements.razorpay_signature.value = r.razorpay_signature; f.submit(); },
        modal: { ondismiss: function () { note.textContent = 'You closed the payment window. No money has been taken.'; btn.hidden = false; } }
      });
      rz.open();
    }
  }
  btn.addEventListener('click', open);
  window.addEventListener('load', open);
})();
