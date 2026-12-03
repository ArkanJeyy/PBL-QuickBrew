/* Tampilkan invoice pesanan di sesi ini setelah status pembayaran terkonfirmasi. */
(function () {
  'use strict';

  var shortcuts = document.querySelector('[data-invoice-shortcuts]');
  if (!shortcuts || typeof window.fetch !== 'function') return;

  var entries = Array.prototype.slice.call(shortcuts.querySelectorAll('[data-invoice-status]'));
  var pending = entries.slice();
  var timer;
  var loading = false;

  var check = function () {
    clearTimeout(timer);
    if (document.hidden || loading || !pending.length) return;
    loading = true;

    Promise.all(pending.map(function (entry) {
      return fetch(entry.getAttribute('data-invoice-status'), {
        headers: { Accept: 'application/json' },
        credentials: 'same-origin',
        cache: 'no-store'
      }).then(function (response) {
        if (response.status === 403 || response.status === 404) return null;
        return response.ok ? response.json() : {};
      }).then(function (result) {
        if (result === null) return false;
        if (!result.success || !result.data) return true;
        if (result.data.status_pembayaran === 'paid') {
          entry.hidden = false;
          shortcuts.hidden = false;
          return false;
        }
        return result.data.status_pemesanan !== 'batal';
      }).catch(function () { return true; });
    })).then(function (keep) {
      pending = pending.filter(function (entry, index) { return keep[index]; });
      loading = false;
      if (pending.length && !document.hidden) timer = setTimeout(check, 15000);
    });
  };

  document.addEventListener('visibilitychange', check);
  check();
})();
