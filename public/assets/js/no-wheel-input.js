/*
 * Scroll mouse tidak boleh mengubah nominal. Browser menaikkan/menurunkan nilai input angka
 * yang sedang aktif saat roda mouse diputar di atasnya. Fokusnya dilepas lebih dulu, jadi
 * nilainya tetap dan halaman tergulir biasa. Berlaku untuk semua form, termasuk yang dimuat
 * belakangan (modal, live.js).
 */
(function () {
  'use strict';

  document.addEventListener('wheel', function (event) {
    var field = document.activeElement;
    if (field && field === event.target && field.type === 'number') field.blur();
  }, { capture: true, passive: true });
})();
