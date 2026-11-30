/* ===========================================================
   BisaUntung.com — tombol pilihan tema terang / gelap.
   Tema awal sudah dipasang sebelum halaman tergambar oleh skrip
   kecil di <head>; berkas ini hanya mengurus tombol dan simpanan.
   =========================================================== */
(function () {
  'use strict';

  var KUNCI = 'bu-tema';
  var AKAR = document.documentElement;

  function simpan(t) {
    try { localStorage.setItem(KUNCI, t); } catch (e) { /* mode privat: tema tetap berlaku sesi ini */ }
  }

  function label(t) {
    return t === 'gelap' ? 'Ganti ke tema terang' : 'Ganti ke tema gelap';
  }

  function terapkan(t) {
    AKAR.setAttribute('data-tema', t);
    var gelap = t === 'gelap';
    var tombol = document.querySelectorAll('[data-tema-toggle]');
    for (var i = 0; i < tombol.length; i++) {
      tombol[i].setAttribute('aria-pressed', gelap ? 'true' : 'false');
      tombol[i].setAttribute('title', label(t));
      tombol[i].setAttribute('aria-label', label(t));
    }
  }

  function sekarang() {
    return AKAR.getAttribute('data-tema') === 'gelap' ? 'gelap' : 'terang';
  }

  function pasang() {
    var tombol = document.querySelectorAll('[data-tema-toggle]');
    for (var i = 0; i < tombol.length; i++) {
      tombol[i].addEventListener('click', function (ev) {
        ev.preventDefault();
        var t = sekarang() === 'gelap' ? 'terang' : 'gelap';
        terapkan(t);
        simpan(t);
      });
    }
    terapkan(sekarang());
  }

  // Sinkron antar-tab bila pengguna mengubah tema di tab lain.
  window.addEventListener('storage', function (ev) {
    if (ev.key !== KUNCI) { return; }
    if (ev.newValue === 'terang' || ev.newValue === 'gelap') { terapkan(ev.newValue); }
  });

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', pasang);
  } else {
    pasang();
  }
})();