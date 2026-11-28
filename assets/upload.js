/* =============================================================
   Unggah foto: kompres di browser sebelum dikirim.
   -------------------------------------------------------------
   Batas unggah PHP di server ini kecil (2 MB), sedangkan foto dari
   ponsel biasanya 3–8 MB. Skrip ini mengecilkan foto (sisi terpanjang
   maksimal 1600 px, JPEG kualitas 0.82) di sisi pengunjung, sehingga
   unggahan hampir selalu berhasil dan kuota media lebih hemat.

   Pemakaian: <input type="file" name="..." data-compress="1">
   Atribut opsional:
     data-max-dim="1600"   sisi terpanjang (px)
     data-quality="0.82"   kualitas JPEG
   ============================================================= */
(function () {
  'use strict';

  var MAX_DIM = 1600;
  var QUALITY = 0.82;
  var HARD_LIMIT = 1.7 * 1024 * 1024; // di bawah batas PHP 2 MB
  var SKIP_TYPES = ['image/gif'];     // animasi GIF jangan diubah

  function humanSize(b) {
    if (b >= 1024 * 1024) return (b / 1024 / 1024).toFixed(1) + ' MB';
    return Math.round(b / 1024) + ' KB';
  }

  function noteFor(input) {
    var id = 'note-' + (input.name || Math.random().toString(36).slice(2)).replace(/[^\w-]/g, '_');
    var el = document.getElementById(id);
    if (!el) {
      el = document.createElement('span');
      el.id = id;
      el.className = 'upload-note';
      el.style.display = 'block';
      el.style.marginTop = '6px';
      el.style.fontSize = '.76rem';
      el.style.color = 'var(--muted)';
      input.insertAdjacentElement('afterend', el);
    }
    return el;
  }

  function compress(file, maxDim, quality) {
    return new Promise(function (resolve) {
      if (!file || SKIP_TYPES.indexOf(file.type) !== -1) { resolve(file); return; }
      var url = URL.createObjectURL(file);
      var img = new Image();
      img.onload = function () {
        var w = img.naturalWidth, h = img.naturalHeight;
        var scale = Math.min(1, maxDim / Math.max(w, h));
        // Sudah kecil & ringan → pakai apa adanya.
        if (scale === 1 && file.size <= HARD_LIMIT) {
          URL.revokeObjectURL(url);
          resolve(file);
          return;
        }
        var cw = Math.max(1, Math.round(w * scale));
        var ch = Math.max(1, Math.round(h * scale));
        var canvas = document.createElement('canvas');
        canvas.width = cw;
        canvas.height = ch;
        var ctx = canvas.getContext('2d');
        ctx.imageSmoothingQuality = 'high';
        ctx.drawImage(img, 0, 0, cw, ch);
        canvas.toBlob(function (blob) {
          URL.revokeObjectURL(url);
          if (!blob) { resolve(file); return; }
          var name = (file.name || 'foto.jpg').replace(/\.[^.]+$/, '') + '.jpg';
          try {
            resolve(new File([blob], name, { type: 'image/jpeg', lastModified: Date.now() }));
          } catch (e) {
            blob.name = name;
            resolve(blob);
          }
        }, 'image/jpeg', quality);
      };
      img.onerror = function () {
        URL.revokeObjectURL(url);
        resolve(file);
      };
      img.src = url;
    });
  }

  function setFiles(input, files) {
    try {
      var dt = new DataTransfer();
      for (var i = 0; i < files.length; i++) dt.items.add(files[i]);
      input.files = dt.files;
      return true;
    } catch (e) {
      return false;
    }
  }

  function handle(input) {
    if (!input.files || !input.files.length) return;
    var maxDim = parseInt(input.getAttribute('data-max-dim') || MAX_DIM, 10) || MAX_DIM;
    var quality = parseFloat(input.getAttribute('data-quality') || QUALITY) || QUALITY;
    var note = noteFor(input);
    var list = Array.prototype.slice.call(input.files);
    var before = list.reduce(function (a, f) { return a + f.size; }, 0);
    note.textContent = 'Menyiapkan ' + list.length + ' foto…';

    Promise.all(list.map(function (f) { return compress(f, maxDim, quality); }))
      .then(function (results) {
        var ok = setFiles(input, results);
        var after = results.reduce(function (a, f) { return a + (f.size || 0); }, 0);
        var pesan = list.length + ' foto siap diunggah (' + humanSize(before) + ' → ' + humanSize(after) + ').';
        if (!ok) {
          pesan = 'Browser tidak mendukung kompresi; foto dikirim apa adanya.';
        }
        if (after > HARD_LIMIT) {
          pesan += ' Ukuran masih besar — pertimbangkan memilih foto lain.';
          note.style.color = '#B8770A';
        } else {
          note.style.color = 'var(--muted)';
        }
        note.textContent = pesan;
      })
      .catch(function () {
        note.textContent = 'Gagal menyiapkan foto, coba pilih ulang.';
      });
  }

  function init() {
    document.querySelectorAll('input[type="file"][data-compress]').forEach(function (input) {
      if (input.dataset.compressBound) return;
      input.dataset.compressBound = '1';
      input.addEventListener('change', function () { handle(input); });
    });
  }

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', init);
  } else {
    init();
  }
})();
