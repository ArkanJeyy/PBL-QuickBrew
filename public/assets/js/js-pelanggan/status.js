/*
 * Halaman Status Pesanan: perbarui status dari API GET /api/pelanggan/status.php (atribut data-status-api
 * pada <main>) setiap POLL_MS selama pesanan belum selesai/batal, tanpa memuat ulang halaman.
 * Yang diperbarui: kelas & teks kartu status, tiap langkah stepper, kartu estimasi, dan tombol bawah.
 * Tampilan awal tetap dari server (halaman tetap berfungsi tanpa JavaScript). Vanilla JS.
 */
(function () {
  'use strict';

  var POLL_MS = 5000;
  var STATES = ['unpaid', 'progress', 'done', 'cancel'];
  var STEP_STATES = ['done', 'current', 'todo'];
  var SR_TEXT = { done: 'selesai', current: 'sedang berlangsung', todo: 'belum' };

  var main = document.querySelector('[data-status-api]');
  if (!main || typeof window.fetch !== 'function') return;

  var apiUrl = main.getAttribute('data-status-api');
  var state = main.getAttribute('data-status-state') || '';
  var card = main.querySelector('[data-status-card]');
  var titleEl = main.querySelector('[data-status-title]');
  var descEl = main.querySelector('[data-status-desc]');
  var stepEls = main.querySelectorAll('[data-step]');
  var estimateEl = main.querySelector('[data-status-estimate]');
  var estimateValueEl = main.querySelector('[data-status-estimate-value]');
  var actionBar = main.querySelector('[data-status-actions]');
  var actionEls = main.querySelectorAll('[data-status-action]');
  var invoiceAction = main.querySelector('[data-status-invoice]');

  var timer = null;
  var loading = false;
  var stopped = false;

  var isFinal = function (s) { return s === 'done' || s === 'cancel'; };

  var updateStep = function (el, step) {
    var stepState = STEP_STATES.indexOf(step.status) !== -1 ? step.status : 'todo';
    STEP_STATES.forEach(function (s) { el.classList.toggle('status-step--' + s, s === stepState); });
    if (stepState === 'current') {
      el.setAttribute('aria-current', 'step');
    } else {
      el.removeAttribute('aria-current');
    }
    el.querySelector('[data-step-label]').textContent = step.label || '';
    el.querySelector('[data-step-sr]').textContent = ' (' + SR_TEXT[stepState] + ')';
    var timeEl = el.querySelector('[data-step-time]');
    timeEl.textContent = step.time || '';
    timeEl.hidden = !step.time;
  };

  var render = function (data) {
    var view = data.view;
    var newState = STATES.indexOf(view.state) !== -1 ? view.state : state;

    STATES.forEach(function (s) { card.classList.toggle('status-card--' + s, s === newState); });
    // Teks hanya diganti bila berubah, agar pembaca layar (role="status") tidak mengumumkan ulang tiap polling
    if (titleEl.textContent !== view.title) titleEl.textContent = view.title;
    if (descEl.textContent !== view.desc) descEl.textContent = view.desc;

    (view.steps || []).forEach(function (step, i) {
      if (stepEls[i]) updateStep(stepEls[i], step);
    });

    if (estimateEl) {
      estimateEl.hidden = newState !== 'progress' || data.status_pemesanan === 'siap';
      if (view.estimate && estimateValueEl) estimateValueEl.textContent = view.estimate;
    }

    var action = newState === 'unpaid' ? 'unpaid' : (isFinal(newState) ? 'final' : '');
    Array.prototype.forEach.call(actionEls, function (el) {
      el.hidden = el.getAttribute('data-status-action') !== action;
    });
    var invoiceReady = data.status_pembayaran === 'paid';
    if (invoiceAction) invoiceAction.hidden = !invoiceReady;
    if (actionBar) actionBar.hidden = !invoiceReady && action === '';

    state = newState;
    main.setAttribute('data-status-state', state);
    if (isFinal(state)) stop();
  };

  var schedule = function () {
    clearTimeout(timer);
    if (!stopped && !document.hidden) timer = setTimeout(poll, POLL_MS);
  };

  var stop = function () {
    stopped = true;
    clearTimeout(timer);
  };

  var poll = function () {
    if (stopped || loading) return;
    loading = true;
    fetch(apiUrl, { headers: { Accept: 'application/json' }, credentials: 'same-origin', cache: 'no-store' })
      .then(function (res) {
        if (res.status === 403 || res.status === 404) {
          stop(); // tautan tidak valid / pesanan sudah tidak ada: berhenti polling
          return null;
        }
        return res.ok ? res.json() : null; // 429 / 5xx: coba lagi di siklus berikutnya
      })
      .then(function (body) {
        if (body && body.success && body.data && body.data.view) render(body.data);
      })
      .catch(function () { /* jaringan putus: coba lagi di siklus berikutnya */ })
      .then(function () {
        loading = false;
        schedule();
      });
  };

  if (isFinal(state)) return;

  // Jeda saat tab tidak terlihat; saat terlihat lagi langsung ambil status terbaru
  document.addEventListener('visibilitychange', function () {
    if (document.hidden) {
      clearTimeout(timer);
    } else if (!stopped) {
      poll();
    }
  });

  if (!document.hidden) poll();
})();
