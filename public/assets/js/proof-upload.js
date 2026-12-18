/*
 * Unggah bukti bayar yang ramah HP: <input type="file" data-proof-upload data-max-mb="5">.
 *
 * - File dibaca SAAT DIPILIH lalu diganti salinannya di memori. Chrome Android tidak perlu membaca file
 *   asli lagi saat form dikirim, jadi tidak ada ERR_UPLOAD_FILE_CHANGED (izin Google Photos / WhatsApp
 *   kedaluwarsa, pindah aplikasi, foto diedit setelah dipilih).
 * - Foto (JPG/PNG/WEBP/HEIC) diperkecil ke sisi terpanjang 1600 px, JPEG kualitas 0,8 (umumnya < 1 MB),
 *   sehingga tetap lolos batas upload server yang kecil. PDF dikirim apa adanya.
 * - Pratinjau + ukuran, pesan jelas bila gagal / terlalu besar, tombol kirim terkunci selama memproses
 *   dan berubah menjadi "Mengirim…" saat form dikirim.
 * Tanpa dukungan DataTransfer (browser lama) input dibiarkan seperti biasa.
 */
(function () {
  'use strict';

  var MAX_DIM = 1600;
  var QUALITY = 0.8;
  var canReplace = (function () {
    try { return typeof DataTransfer === 'function' && !!new DataTransfer().items; } catch (e) { return false; }
  })();

  function formatSize(bytes) {
    return bytes >= 1048576 ? (bytes / 1048576).toFixed(1).replace('.', ',') + ' MB' : Math.max(1, Math.round(bytes / 1024)) + ' KB';
  }

  function isImage(file) {
    return /^image\//.test(file.type) || /\.(jpe?g|png|webp|heic|heif)$/i.test(file.name);
  }

  function baseName(name) {
    return (name || 'bukti').replace(/\.[^.]+$/, '').replace(/[^\w\-]+/g, '_').slice(0, 60) || 'bukti';
  }

  function loadImage(blob) {
    if (window.createImageBitmap) {
      return createImageBitmap(blob, { imageOrientation: 'from-image' }).catch(function () { return createImageBitmap(blob); });
    }
    return new Promise(function (resolve, reject) {
      var url = URL.createObjectURL(blob);
      var img = new Image();
      img.onload = function () { URL.revokeObjectURL(url); resolve(img); };
      img.onerror = function () { URL.revokeObjectURL(url); reject(new Error('decode')); };
      img.src = url;
    });
  }

  function compress(blob, name) {
    return loadImage(blob).then(function (img) {
      var w = img.width, h = img.height;
      var scale = Math.min(1, MAX_DIM / Math.max(w, h));
      var canvas = document.createElement('canvas');
      canvas.width = Math.round(w * scale);
      canvas.height = Math.round(h * scale);
      var ctx = canvas.getContext('2d');
      ctx.fillStyle = '#fff'; // PNG transparan → latar putih
      ctx.fillRect(0, 0, canvas.width, canvas.height);
      ctx.drawImage(img, 0, 0, canvas.width, canvas.height);
      if (img.close) img.close();
      return new Promise(function (resolve, reject) {
        canvas.toBlob(function (out) {
          out ? resolve(new File([out], baseName(name) + '.jpg', { type: 'image/jpeg', lastModified: Date.now() })) : reject(new Error('encode'));
        }, 'image/jpeg', QUALITY);
      });
    });
  }

  function setup(input) {
    var form = input.form;
    var maxBytes = (parseFloat(input.dataset.maxMb) || 5) * 1048576;
    var status = document.createElement('div');
    status.className = 'proof-upload-status small mt-2';
    status.setAttribute('role', 'status');
    status.setAttribute('aria-live', 'polite');
    input.insertAdjacentElement('afterend', status);
    var state = 'empty'; // empty | working | ready | error

    function show(kind, html) {
      status.className = 'proof-upload-status small mt-2 ' + (kind === 'error' ? 'text-danger' : kind === 'ok' ? 'text-success' : 'text-muted');
      status.innerHTML = html;
    }

    function fail(message) {
      state = 'error';
      input.value = '';
      input.classList.add('is-invalid');
      show('error', '<i class="bx bx-error-circle me-1" aria-hidden="true"></i>' + message);
    }

    function ready(file, note) {
      var dt = new DataTransfer();
      dt.items.add(file);
      input.files = dt.files;
      state = 'ready';
      input.classList.remove('is-invalid');
      var preview = '';
      if (/^image\//.test(file.type)) {
        preview = '<img src="' + URL.createObjectURL(file) + '" alt="Pratinjau bukti" class="d-block rounded border mb-1" style="max-height:140px;max-width:100%">';
      }
      show('ok', preview + '<i class="bx bx-check-circle me-1" aria-hidden="true"></i>Bukti siap dikirim · ' + formatSize(file.size) + (note ? ' <span class="text-muted">(' + note + ')</span>' : ''));
    }

    input.addEventListener('change', function () {
      var original = input.files && input.files[0];
      if (!original) { state = 'empty'; show('', ''); return; }
      if (!canReplace) { state = 'ready'; return; }

      state = 'working';
      show('', '<span class="spinner-border spinner-border-sm me-1" aria-hidden="true"></span>Menyiapkan bukti…');

      // Baca isi file sekarang juga (sebelum izin akses dari galeri / aplikasi lain hilang).
      original.arrayBuffer().then(function (buffer) {
        var copy = new Blob([buffer], { type: original.type });
        if (!isImage(original)) {
          if (copy.size > maxBytes) {
            fail('Ukuran file ' + formatSize(copy.size) + ', maksimal ' + formatSize(maxBytes) + '. Kirim foto / screenshot bukti saja.');
            return;
          }
          ready(new File([copy], original.name, { type: original.type || 'application/pdf', lastModified: Date.now() }));
          return;
        }
        return compress(copy, original.name).then(function (small) {
          if (small.size >= copy.size && copy.size <= maxBytes && /^image\/(jpeg|png|webp)$/.test(original.type)) {
            ready(new File([copy], original.name, { type: original.type, lastModified: Date.now() }));
          } else if (small.size > maxBytes) {
            fail('Foto terlalu besar meski sudah diperkecil. Coba kirim screenshot bukti transfer.');
          } else {
            ready(small, 'diperkecil dari ' + formatSize(copy.size));
          }
        }, function () {
          if (copy.size <= maxBytes && /^image\/(jpeg|png|webp)$/.test(original.type)) {
            ready(new File([copy], original.name, { type: original.type, lastModified: Date.now() }));
          } else {
            fail('Format foto tidak bisa dibaca. Kirim screenshot bukti transfer (JPG/PNG) atau PDF.');
          }
        });
      }).catch(function () {
        fail('Foto tidak bisa dibuka. Simpan dulu ke galeri HP, lalu pilih lagi dari Galeri / File Manager.');
      });
    });

    if (form && !form.dataset.proofUploadBound) {
      form.dataset.proofUploadBound = '1';
      form.addEventListener('submit', function (event) {
        var inputs = form.querySelectorAll('input[data-proof-upload]');
        for (var i = 0; i < inputs.length; i++) {
          var s = inputs[i]._proofState && inputs[i]._proofState();
          if (s === 'working') {
            event.preventDefault();
            inputs[i].focus();
            return;
          }
        }
        if (form.dataset.submitting) { event.preventDefault(); return; }
        form.dataset.submitting = '1';
        form.querySelectorAll('button[type="submit"]').forEach(function (button) {
          button.disabled = true;
          button.dataset.originalHtml = button.innerHTML;
          button.innerHTML = '<span class="spinner-border spinner-border-sm me-1" aria-hidden="true"></span>Mengirim…';
        });
      });
      // Kembali ke halaman lewat tombol back (bfcache): aktifkan tombol lagi.
      window.addEventListener('pageshow', function () {
        delete form.dataset.submitting;
        form.querySelectorAll('button[type="submit"]').forEach(function (button) {
          button.disabled = false;
          if (button.dataset.originalHtml) button.innerHTML = button.dataset.originalHtml;
        });
      });
    }

    input._proofState = function () { return state; };
  }

  document.querySelectorAll('input[type="file"][data-proof-upload]').forEach(setup);
})();
