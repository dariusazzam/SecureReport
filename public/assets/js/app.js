(function () {
  'use strict';

  document.querySelectorAll('[data-counter-for]').forEach(function (counter) {
    var targetId = counter.getAttribute('data-counter-for');
    var maxLen = counter.getAttribute('data-max') || '0';
    var field = document.getElementById(targetId);
    if (!field) return;

    function updateCounter() {
      counter.textContent = field.value.length + ' / ' + maxLen;
    }

    updateCounter();
    field.addEventListener('input', updateCounter);
  });

  document.querySelectorAll('[data-single-submit]').forEach(function (form) {
    form.addEventListener('submit', function () {
      var btn = form.querySelector('[data-submit-btn]');
      if (!btn || btn.disabled) return;
      btn.disabled = true;
      var label = btn.querySelector('span');
      if (label) {
        label.textContent = 'Mengirim...';
      } else {
        btn.textContent = 'Mengirim...';
      }
    });
  });

  document.querySelectorAll('[data-copy-target]').forEach(function (btn) {
    btn.addEventListener('click', function () {
      var targetId = btn.getAttribute('data-copy-target');
      var targetEl = document.getElementById(targetId);
      var feedback = document.getElementById('copy-feedback');
      var labelEl = btn.querySelector('[data-copy-label]');
      if (!targetEl) return;

      var text = targetEl.textContent.trim();

      function markCopied() {
        if (labelEl) labelEl.textContent = 'Tersalin';
        if (feedback) feedback.textContent = 'Kode pelacakan berhasil disalin ke clipboard.';
        setTimeout(function () {
          if (labelEl) labelEl.textContent = 'Salin Kode';
        }, 2500);
      }

      if (navigator.clipboard && navigator.clipboard.writeText) {
        navigator.clipboard.writeText(text).then(markCopied).catch(function () {
          fallbackCopy(text, markCopied);
        });
      } else {
        fallbackCopy(text, markCopied);
      }
    });
  });

  function fallbackCopy(text, onDone) {
    var tmp = document.createElement('textarea');
    tmp.value = text;
    tmp.setAttribute('readonly', '');
    tmp.style.position = 'absolute';
    tmp.style.left = '-9999px';
    document.body.appendChild(tmp);
    tmp.select();
    try {
      document.execCommand('copy');
      onDone();
    } finally {
      document.body.removeChild(tmp);
    }
  }

  document.querySelectorAll('[data-password-toggle]').forEach(function (btn) {
    btn.addEventListener('click', function () {
      var targetId = btn.getAttribute('data-password-toggle');
      var input = document.getElementById(targetId);
      var label = btn.querySelector('[data-toggle-label]');
      if (!input) return;

      var isHidden = input.type === 'password';
      input.type = isHidden ? 'text' : 'password';
      btn.setAttribute('aria-pressed', isHidden ? 'true' : 'false');
      btn.setAttribute('aria-label', isHidden ? 'Sembunyikan password' : 'Tampilkan password');
      if (label) {
        label.textContent = isHidden ? 'Tutup' : 'Lihat';
      }
    });
  });

  document.querySelectorAll('[data-toggle-target]').forEach(function (btn) {
    btn.addEventListener('click', function () {
      var targetId = btn.getAttribute('data-toggle-target');
      var target = document.getElementById(targetId);
      if (!target) return;
      target.hidden = !target.hidden;
    });
  });

  document.querySelectorAll('[data-confirm-submit]').forEach(function (form) {
    form.addEventListener('submit', function (event) {
      var msg = form.getAttribute('data-confirm-submit');
      if (msg && !window.confirm(msg)) {
        event.preventDefault();
      }
    });
  });

  var MAX_FILES = 3;
  var MAX_BYTES = 5 * 1024 * 1024;
  var ALLOWED_TYPES = ['image/jpeg', 'image/png'];

  document.querySelectorAll('[data-attachment-widget]').forEach(function (widget) {
    var input = widget.querySelector('[data-attachment-input]');
    var preview = widget.querySelector('[data-attachment-preview]');
    var errBox = widget.querySelector('[data-attachment-error]');
    if (!input || !preview || !errBox) return;

    var selectedFiles = [];

    function syncInputFiles() {
      if (typeof DataTransfer === 'undefined') return;
      var dt = new DataTransfer();
      selectedFiles.forEach(function (file) {
        dt.items.add(file);
      });
      input.files = dt.files;
    }

    function showErr(msg) {
      if (msg) {
        errBox.textContent = msg;
        errBox.hidden = false;
      } else {
        errBox.textContent = '';
        errBox.hidden = true;
      }
    }

    function renderPreview() {
      preview.innerHTML = '';
      selectedFiles.forEach(function (file, index) {
        var card = document.createElement('div');
        card.className = 'upload-preview-item';

        var img = document.createElement('img');
        img.className = 'upload-preview-img';
        img.alt = file.name;
        var objUrl = URL.createObjectURL(file);
        img.src = objUrl;
        img.onload = function () {
          URL.revokeObjectURL(objUrl);
        };

        var meta = document.createElement('div');
        meta.className = 'upload-preview-meta';

        var nameSpan = document.createElement('span');
        nameSpan.className = 'upload-preview-name';
        nameSpan.textContent = file.name;

        var sizeSpan = document.createElement('span');
        sizeSpan.className = 'upload-preview-size';
        sizeSpan.textContent = Math.max(1, Math.round(file.size / 1024)) + ' KB';

        var removeBtn = document.createElement('button');
        removeBtn.type = 'button';
        removeBtn.className = 'upload-remove-btn';
        removeBtn.textContent = 'Hapus';
        removeBtn.addEventListener('click', function () {
          selectedFiles.splice(index, 1);
          syncInputFiles();
          renderPreview();
          showErr('');
        });

        meta.appendChild(nameSpan);
        meta.appendChild(sizeSpan);
        card.appendChild(img);
        card.appendChild(meta);
        card.appendChild(removeBtn);
        preview.appendChild(card);
      });
    }

    input.addEventListener('change', function () {
      showErr('');
      var incoming = Array.prototype.slice.call(input.files || []);
      var nextList = selectedFiles.slice();

      for (var i = 0; i < incoming.length; i++) {
        var f = incoming[i];
        if (nextList.length >= MAX_FILES) {
          showErr('Maksimal 3 gambar per pengiriman.');
          break;
        }
        if (ALLOWED_TYPES.indexOf(f.type) === -1) {
          showErr('Format file "' + f.name + '" tidak didukung. Gunakan JPG, JPEG, atau PNG.');
          continue;
        }
        if (f.size > MAX_BYTES || f.size <= 0) {
          showErr('Ukuran file "' + f.name + '" melebihi batas 5 MB.');
          continue;
        }
        nextList.push(f);
      }

      selectedFiles = nextList;
      syncInputFiles();
      renderPreview();
    });
  });

  var footer = document.querySelector('[data-footer-reveal]');
  var reducedMotion = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
  if (footer && !reducedMotion && 'IntersectionObserver' in window) {
    footer.classList.add('is-reveal-pending');
    var obs = new IntersectionObserver(function (entries) {
      entries.forEach(function (entry) {
        if (entry.isIntersecting) {
          footer.classList.add('is-revealed');
          obs.disconnect();
        }
      });
    }, { threshold: 0.05 });
    obs.observe(footer);
  }
})();
