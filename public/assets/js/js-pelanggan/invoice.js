(function () {
  'use strict';

  var tombol = document.querySelector('[data-receipt-print]');
  if (!tombol) return;

  tombol.addEventListener('click', function () {
    window.print();
  });
  tombol.hidden = false;
})();
