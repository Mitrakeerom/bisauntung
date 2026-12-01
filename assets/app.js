/* =============================================================
   BisaUntung.com — interaksi halaman publik & panel pengelola.
   Tanpa dependensi. Semua tautan/aset memakai path relatif.
   ============================================================= */
(function () {
  'use strict';

  var rupiah = function (n) {
    return 'Rp ' + Math.round(n).toString().replace(/\B(?=(\d{3})+(?!\d))/g, '.');
  };

  /* ------------------------------ Menu seluler ------------------------------ */
  var burger = document.getElementById('burger');
  var nav = document.getElementById('nav');

  function tutupMenu() {
    if (!nav || !burger) return;
    nav.classList.remove('is-open');
    burger.setAttribute('aria-expanded', 'false');
  }

  if (burger && nav) {
    burger.addEventListener('click', function () {
      var buka = nav.classList.toggle('is-open');
      burger.setAttribute('aria-expanded', buka ? 'true' : 'false');
    });
    nav.addEventListener('click', function (ev) {
      if (ev.target.closest('a')) tutupMenu();
    });
    document.addEventListener('click', function (ev) {
      if (nav.classList.contains('is-open') && !ev.target.closest('.site-head')) tutupMenu();
    });
    document.addEventListener('keydown', function (ev) {
      if (ev.key === 'Escape') tutupMenu();
    });
  }

  /* --------------------- Jumlah kupon + total & nomor kupon --------------------- */
  document.querySelectorAll('[data-order]').forEach(function (box) {
    var input = box.querySelector('[data-qty-input]');
    if (!input) return;
    var harga = parseInt(box.getAttribute('data-harga') || '0', 10) || 0;
    var maks = parseInt(input.getAttribute('max') || '1', 10) || 1;
    var totalEl = box.querySelector('[data-total]');
    var nomorEl = box.querySelector('[data-nomor-total]');
    var tersedia = [];
    try { tersedia = JSON.parse(box.getAttribute('data-nomor') || '[]'); } catch (e) { tersedia = []; }

    function pad(n) {
      n = String(n);
      while (n.length < 3) { n = '0' + n; }
      return n;
    }

    function baca() {
      var v = parseInt(input.value, 10);
      if (!v || v < 1) v = 1;
      if (v > maks) v = maks;
      input.value = v;
      if (totalEl) totalEl.textContent = rupiah(harga * v);
      if (nomorEl) {
        var ambil = tersedia.slice(0, v);
        if (!ambil.length) {
          nomorEl.textContent = '—';
        } else if (ambil.length === 1) {
          nomorEl.textContent = 'No. ' + pad(ambil[0]);
        } else {
          nomorEl.textContent = 'No. ' + pad(ambil[0]) + '–' + pad(ambil[ambil.length - 1]);
        }
      }
    }

    box.querySelectorAll('[data-qty-step]').forEach(function (btn) {
      btn.addEventListener('click', function () {
        var v = parseInt(input.value, 10) || 1;
        v += parseInt(btn.getAttribute('data-qty-step'), 10) || 0;
        if (v < 1) v = 1;
        if (v > maks) v = maks;
        input.value = v;
        baca();
      });
    });
    input.addEventListener('input', baca);
    input.addEventListener('change', baca);
    baca();
  });

  /* --------------------------- Hitung mundur undian --------------------------- */
  var cds = document.querySelectorAll('[data-countdown]');
  if (cds.length) {
    var dua = function (n) { return (n < 10 ? '0' : '') + n; };
    // Hitung terhadap jam server (data-now), bukan jam perangkat pengunjung.
    var srv = Date.parse(cds[0].getAttribute('data-now') || '');
    var selisih = srv ? srv - Date.now() : 0;
    var sudahMuat = false;
    var tick = function () {
      var now = Date.now() + selisih;
      cds.forEach(function (el) {
        var tujuan = el.getAttribute('data-countdown') || '';
        var t = Date.parse(tujuan);
        var val = el.querySelector('[data-cd-val]');
        if (!t || !val) return;
        var d = Math.max(0, Math.floor((t - now) / 1000));
        if (d === 0) {
          val.textContent = 'sekarang';
          // Muat ulang paling banyak sekali per target agar tidak berulang tanpa henti.
          var kunci = 'cd:' + location.pathname + location.search + ':' + tujuan;
          var pernah = false;
          try { pernah = sessionStorage.getItem(kunci) === '1'; sessionStorage.setItem(kunci, '1'); } catch (e) { pernah = true; }
          if (!pernah && !sudahMuat) {
            sudahMuat = true;
            setTimeout(function () { window.location.reload(); }, 4000);
          }
          return;
        }
        var hari = Math.floor(d / 86400), jam = Math.floor(d % 86400 / 3600), mnt = Math.floor(d % 3600 / 60), dtk = d % 60;
        val.textContent = (hari > 0 ? hari + ' hari ' : '') + dua(jam) + ':' + dua(mnt) + ':' + dua(dtk);
      });
    };
    tick();
    setInterval(tick, 1000);
  }

  /* ------------------------- Pilih nomor kupon sendiri ------------------------- */
  document.querySelectorAll('[data-pick]').forEach(function (box) {
    var form = box.closest('form');
    var order = box.closest('[data-order]');
    var harga = order ? parseInt(order.getAttribute('data-harga') || '0', 10) || 0 : 0;
    var countEl = box.querySelector('[data-pick-count]');
    var msg = box.querySelector('[data-pick-msg]');
    var qtyRow = form ? form.querySelector('[data-qty-row]') : null;
    var totalEl = order ? order.querySelector('[data-total]') : null;
    var maks = parseInt(box.getAttribute('data-maks') || '1', 10) || 1;
    var msgAwal = msg ? msg.textContent : '';

    function pilihan() { return box.querySelectorAll('input[name="nomor[]"]:checked'); }
    function segarkan() {
      var n = pilihan().length;
      if (countEl) countEl.textContent = n;
      if (qtyRow) qtyRow.hidden = n > 0;
      if (totalEl && n > 0) totalEl.textContent = rupiah(harga * n);
      box.querySelectorAll('.pick-n').forEach(function (l) {
        var cb = l.querySelector('input');
        l.classList.toggle('is-on', cb.checked);
        l.classList.toggle('is-off', cb.disabled);
      });
    }
    function pesan(t, buruk) {
      if (!msg) return;
      msg.textContent = t || msgAwal;
      msg.style.color = buruk ? '#FCA5A5' : '';
    }

    box.addEventListener('change', function (ev) {
      var cb = ev.target;
      if (!cb || cb.name !== 'nomor[]') return;
      if (cb.checked && pilihan().length > maks) {
        cb.checked = false;
        pesan('Maksimal ' + maks + ' nomor per pesanan.', true);
        segarkan();
        return;
      }
      var body = new URLSearchParams();
      body.set('csrf', box.getAttribute('data-csrf') || '');
      body.set('p', box.getAttribute('data-p') || '');
      body.set('nomor', cb.value);
      body.set('aksi', cb.checked ? 'tahan' : 'lepas');
      cb.disabled = true;
      fetch('tahan.php', { method: 'POST', body: body, credentials: 'same-origin' })
        .then(function (r) { return r.json(); })
        .then(function (d) {
          var saya = (d.saya || []).map(String);
          var pakai = (d.terpakai || []).map(String);
          box.querySelectorAll('input[name="nomor[]"]').forEach(function (x) {
            x.checked = saya.indexOf(x.value) !== -1;
            x.disabled = pakai.indexOf(x.value) !== -1 && !x.checked;
          });
          pesan(d.ok ? '' : (d.error || 'Nomor tidak bisa dipilih.'), !d.ok);
          segarkan();
        })
        .catch(function () {
          cb.disabled = false;
          pesan('Koneksi terputus. Nomor tetap diperiksa saat pesanan dikirim.', true);
          segarkan();
        });
    });
    segarkan();
  });

  /* ------------------------------ Galeri produk ------------------------------ */
  var main = document.getElementById('pdMain');
  document.querySelectorAll('[data-thumb]').forEach(function (btn) {
    btn.addEventListener('click', function () {
      if (!main) return;
      var src = btn.getAttribute('data-thumb');
      if (src) main.src = src;
      document.querySelectorAll('[data-thumb]').forEach(function (b) { b.classList.remove('is-on'); });
      btn.classList.add('is-on');
    });
  });

  /* ------------------------------ Salin teks ------------------------------ */
  document.querySelectorAll('[data-copy-target]').forEach(function (btn) {
    var asli = btn.innerHTML;
    btn.addEventListener('click', function () {
      var el = document.querySelector(btn.getAttribute('data-copy-target'));
      if (!el) return;
      var teks = (el.textContent || '').trim();
      var selesai = function (ok) {
        btn.innerHTML = ok ? 'Tersalin' : 'Salin manual';
        setTimeout(function () { btn.innerHTML = asli; }, 1800);
      };
      if (navigator.clipboard && navigator.clipboard.writeText) {
        navigator.clipboard.writeText(teks).then(function () { selesai(true); }, function () { selesai(false); });
      } else {
        selesai(false);
      }
    });
  });

  /* --------------------- Kunci login: hitung waktu berjalan --------------------- */
  document.querySelectorAll('[data-lock]').forEach(function (el) {
    var sisa = parseInt(el.getAttribute('data-lock'), 10) || 0;
    if (sisa <= 0) return;
    var tick = function () {
      if (sisa <= 0) {
        el.textContent = 'Kunci selesai — halaman dimuat ulang…';
        location.reload();
        return;
      }
      var m = Math.floor(sisa / 60);
      var s = sisa % 60;
      el.textContent = m + ' menit ' + (s < 10 ? '0' + s : s) + ' detik';
      sisa--;
      setTimeout(tick, 1000);
    };
    tick();
  });

  /* ------------------------ Filter: kirim saat diganti ------------------------ */
  document.querySelectorAll('[data-autosubmit]').forEach(function (el) {
    el.addEventListener('change', function () {
      if (el.form) el.form.submit();
    });
  });

  /* ------------------------------ Lihat password ------------------------------ */
  document.querySelectorAll('[data-toggle-pass]').forEach(function (btn) {
    btn.addEventListener('click', function () {
      var inp = document.querySelector(btn.getAttribute('data-toggle-pass'));
      if (!inp) return;
      var lihat = inp.type === 'password';
      inp.type = lihat ? 'text' : 'password';
      btn.textContent = lihat ? 'Sembunyikan' : 'Lihat';
    });
  });

  /* --------------------------- Pratinjau foto unggahan --------------------------- */
  document.querySelectorAll('input[type="file"][data-prev]').forEach(function (input) {
    var target = document.querySelector(input.getAttribute('data-prev'));
    if (!target) return;
    input.addEventListener('change', function () {
      var file = input.files && input.files[0];
      if (!file || !/^image\//.test(file.type)) return;
      var url = URL.createObjectURL(file);
      target.innerHTML = '';
      var img = document.createElement('img');
      img.src = url;
      img.alt = 'Pratinjau berkas baru';
      target.appendChild(img);
      img.addEventListener('load', function () { URL.revokeObjectURL(url); });
    });
  });

  /* ------------------------------ Slide promo ------------------------------ */
  document.querySelectorAll('[data-slider]').forEach(function (root) {
    var track = root.querySelector('[data-slide-track]');
    if (!track) return;
    var slides = Array.prototype.slice.call(track.querySelectorAll('[data-slide]'));
    if (slides.length < 1) return;

    var dotsBox = root.querySelector('[data-slide-dots]');
    var prevBtn = root.querySelector('[data-slide-prev]');
    var nextBtn = root.querySelector('[data-slide-next]');
    var interval = parseInt(root.getAttribute('data-interval') || '6000', 10) || 6000;
    var kurangiGerak = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
    var cur = 0;
    var timer = null;
    var jeda = false;

    var dots = [];
    if (dotsBox) {
      slides.forEach(function (_, i) {
        var b = document.createElement('button');
        b.type = 'button';
        b.setAttribute('role', 'tab');
        b.setAttribute('aria-label', 'Slide ' + (i + 1));
        b.addEventListener('click', function () { pindah(i); hentikan(); });
        dotsBox.appendChild(b);
        dots.push(b);
      });
    }

    function terapkan() {
      track.style.transform = 'translate3d(' + (-cur * 100) + '%,0,0)';
      slides.forEach(function (sl, i) {
        var aktif = i === cur;
        sl.classList.toggle('is-aktif', aktif);
        sl.setAttribute('aria-hidden', aktif ? 'false' : 'true');
        // tautan pada slide tak aktif tidak ikut ter-fokus keyboard
        sl.querySelectorAll('a,button').forEach(function (el) {
          if (aktif) {
            el.removeAttribute('tabindex');
          } else {
            el.setAttribute('tabindex', '-1');
          }
        });
      });
      dots.forEach(function (d, i) {
        d.classList.toggle('is-on', i === cur);
        d.setAttribute('aria-selected', i === cur ? 'true' : 'false');
      });
    }

    function pindah(i) {
      cur = (i + slides.length) % slides.length;
      terapkan();
    }

    function mulai() {
      if (kurangiGerak || slides.length < 2 || jeda) return;
      hentikan();
      timer = setInterval(function () {
        if (document.hidden) return;
        pindah(cur + 1);
      }, interval);
    }

    function hentikan() {
      if (timer) { clearInterval(timer); timer = null; }
    }

    if (prevBtn) prevBtn.addEventListener('click', function () { pindah(cur - 1); hentikan(); });
    if (nextBtn) nextBtn.addEventListener('click', function () { pindah(cur + 1); hentikan(); });

    root.addEventListener('mouseenter', function () { jeda = true; hentikan(); });
    root.addEventListener('mouseleave', function () { jeda = false; mulai(); });
    root.addEventListener('focusin', function () { jeda = true; hentikan(); });
    root.addEventListener('focusout', function () { jeda = false; mulai(); });
    root.addEventListener('keydown', function (ev) {
      if (ev.key === 'ArrowLeft') { pindah(cur - 1); hentikan(); }
      if (ev.key === 'ArrowRight') { pindah(cur + 1); hentikan(); }
    });

    /* geser dengan jari / mouse */
    var x0 = null;
    var geser = false;
    var lebar = 0;
    root.addEventListener('pointerdown', function (ev) {
      if (ev.pointerType === 'mouse' && ev.button !== 0) return;
      x0 = ev.clientX;
      lebar = root.getBoundingClientRect().width || 1;
      geser = true;
      hentikan();
      track.style.transition = 'none';
    });
    root.addEventListener('pointermove', function (ev) {
      if (!geser || x0 === null) return;
      var d = ev.clientX - x0;
      var persenGeser = (d / lebar) * 100;
      track.style.transform = 'translate3d(' + (-cur * 100 + persenGeser) + '%,0,0)';
    });
    function akhiriGeser(ev) {
      if (!geser) return;
      geser = false;
      track.style.transition = '';
      var d = x0 === null ? 0 : ev.clientX - x0;
      x0 = null;
      if (Math.abs(d) > Math.max(40, lebar * 0.12)) {
        pindah(d < 0 ? cur + 1 : cur - 1);
      } else {
        terapkan();
      }
      jeda = false;
      mulai();
    }
    root.addEventListener('pointerup', akhiriGeser);
    root.addEventListener('pointercancel', akhiriGeser);
    root.addEventListener('pointerleave', function (ev) { if (geser) akhiriGeser(ev); });

    terapkan();
    mulai();
  });

  /* ------------------------- OTP WhatsApp (Fonnte) ------------------------- */
  (function () {
    var form = document.querySelector('form[data-otp]');
    if (!form) return;

    var tombol  = form.querySelector('[data-otp-kirim]');
    var kode    = form.querySelector('[data-otp-kode]');
    var status  = form.querySelector('[data-otp-status]');
    var wa      = form.querySelector('input[name="wa"]');
    var csrf    = form.querySelector('input[name="csrf"]');
    var perkara = form.getAttribute('data-perkara') || 'pesan';
    var terverifikasi = '';
    var sibuk = false;
    var jeda = null;

    function tulis(teks, jenis) {
      if (!status) return;
      status.textContent = teks;
      status.style.color = jenis === 'ok' ? '#F4E3AE' : jenis === 'bad' ? '#FECACA' : '';
    }

    function panggil(aksi, nilai) {
      var data = new URLSearchParams();
      data.set('csrf', csrf ? csrf.value : '');
      data.set('perkara', perkara);
      data.set('aksi', aksi);
      data.set('wa', wa ? wa.value.trim() : '');
      if (nilai) data.set('otp_kode', nilai);
      // Sertakan token Turnstile bila formulir memakai verifikasi keamanan.
      var token = form.querySelector('input[name="cf-turnstile-response"]');
      if (token && token.value) data.set('cf-turnstile-response', token.value);
      return fetch('otp.php', {
        method: 'POST',
        credentials: 'same-origin',
        headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
        body: data
      }).then(function (r) {
        return r.json().catch(function () { return { ok: false, error: 'Balasan server tidak dikenali.' }; });
      });
    }

    function hitungMundur(detik) {
      if (!tombol) return;
      if (jeda) clearInterval(jeda);
      var sisa = Math.max(1, detik | 0);
      tombol.disabled = true;
      tombol.textContent = 'Tunggu ' + sisa + ' detik';
      jeda = setInterval(function () {
        sisa--;
        if (sisa <= 0) {
          clearInterval(jeda); jeda = null;
          tombol.disabled = false;
          tombol.textContent = 'Kirim ulang kode';
          return;
        }
        tombol.textContent = 'Tunggu ' + sisa + ' detik';
      }, 1000);
    }

    function setelUlangTurnstile() {
      // Token Turnstile hanya sekali pakai: minta token baru untuk kirim berikutnya
      // maupun untuk submit formulir utama setelah "Kirim kode".
      if (!window.turnstile || typeof window.turnstile.reset !== 'function') return;
      var w = form.querySelector('.cf-turnstile');
      if (!w) return;
      try { window.turnstile.reset(w); } catch (e) {}
    }

    function kirim(ev) {
      if (ev) ev.preventDefault();
      if (sibuk) return;
      if (!wa || !/^0[0-9]{8,13}$/.test(wa.value.trim())) {
        tulis('Isi nomor WhatsApp yang valid dulu (contoh 081234567890).', 'bad');
        if (wa) wa.focus();
        return;
      }
      var tsInput = form.querySelector('input[name="cf-turnstile-response"]');
      if (form.querySelector('.cf-turnstile') && (!tsInput || !tsInput.value)) {
        tulis('Selesaikan verifikasi keamanan di bawah dulu, lalu kirim kode.', 'bad');
        return;
      }
      sibuk = true;
      tulis('Mengirim kode…', '');
      panggil('kirim').then(function (j) {
        sibuk = false;
        setelUlangTurnstile();
        if (j.ok) {
          tulis(j.pesan || 'Kode dikirim. Periksa WhatsApp Anda.', 'ok');
          hitungMundur(60);
          if (kode) { kode.value = ''; kode.readOnly = false; kode.focus(); }
          terverifikasi = '';
        } else {
          tulis(j.error || 'Kode gagal dikirim. Coba lagi.', 'bad');
          var m = /Tunggu (\d+) detik/.exec(j.error || '');
          if (m) hitungMundur(parseInt(m[1], 10));
        }
      }).catch(function () {
        sibuk = false;
        setelUlangTurnstile();
        tulis('Tidak dapat menghubungi server. Periksa koneksi lalu coba lagi.', 'bad');
      });
    }

    function periksa() {
      if (sibuk || !kode || !wa) return;
      var nilai = (kode.value || '').replace(/\D+/g, '');
      if (nilai.length !== 6) return;
      sibuk = true;
      tulis('Memeriksa kode…', '');
      panggil('cek', nilai).then(function (j) {
        sibuk = false;
        if (j.ok) {
          terverifikasi = wa.value.trim();
          tulis('Nomor WhatsApp terverifikasi.', 'ok');
          kode.readOnly = true;
        } else {
          tulis(j.error || 'Kode OTP salah.', 'bad');
          kode.select();
        }
      }).catch(function () {
        sibuk = false;
        tulis('Tidak dapat memeriksa kode. Coba lagi.', 'bad');
      });
    }

    if (tombol) tombol.addEventListener('click', kirim);
    if (kode) {
      kode.addEventListener('input', function () { kode.readOnly = false; });
      kode.addEventListener('input', periksa);
    }
    if (wa) {
      wa.addEventListener('input', function () {
        if (terverifikasi && wa.value.trim() !== terverifikasi) {
          terverifikasi = '';
          if (kode) { kode.readOnly = false; kode.value = ''; }
          tulis('Nomor berubah — kirim dan masukkan kode OTP lagi.', 'bad');
        }
      });
    }
  })();

  /* ------------------- Cegah submit ganda pada tombol simpan ------------------- */
  document.querySelectorAll('form').forEach(function (form) {
    form.addEventListener('submit', function (ev) {
      // Formulir bisa punya lebih dari satu tombol submit (mis. "Kirim kode" OTP
      // yang menuju otp.php). Yang dinonaktifkan harus tombol yang benar-benar dipakai.
      var daftar = form.querySelectorAll('button[type="submit"]');
      var btn = (ev.submitter && ev.submitter.type === 'submit') ? ev.submitter : daftar[daftar.length - 1];
      if (!btn || btn.dataset.kirim) return;
      btn.dataset.kirim = '1';
      setTimeout(function () { btn.disabled = true; }, 40);
    });
  });
})();
