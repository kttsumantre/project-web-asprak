/* SIM-LAB Interactive Modules:
   1. Selfie Face Camera (WebRTC + Mobile Capture Fallback)
   2. Digital Signature Pad (Mouse & Touch Retina-Crisp)
   3. Geolocation GPS Detector
   4. Live Attendance Readiness Checklist
   5. Responsive Mobile Drawer & Evidence Modal */
(function () {
  'use strict';

  var I18N = window.SIMLAB_I18N || {};
  function msg(key, fallback, vars) {
    var s = I18N[key] || fallback;
    if (vars) {
      Object.keys(vars).forEach(function (k) {
        s = s.replace('{' + k + '}', vars[k]);
      });
    }
    return s;
  }

  function notifyReadiness() {
    document.dispatchEvent(new CustomEvent('simlab:readiness-check'));
  }

  /* ==================== 1. SELFIE CAMERA WIDGET ==================== */
  function initSelfieWidgets() {
    document.querySelectorAll('[data-selfie-widget]').forEach(function (widget) {
      var video = widget.querySelector('[data-selfie-video]');
      var preview = widget.querySelector('[data-selfie-preview]');
      var idleBox = widget.querySelector('[data-selfie-idle]');
      var faceGuide = widget.querySelector('[data-selfie-guide]');
      var hiddenInput = widget.querySelector('[data-selfie-input]');
      var fileInput = widget.querySelector('[data-selfie-file]');
      var startBtn = widget.querySelector('[data-selfie-start]');
      var captureBtn = widget.querySelector('[data-selfie-capture]');
      var retakeBtn = widget.querySelector('[data-selfie-retake]');
      var statusEl = widget.querySelector('[data-selfie-status]');

      var stream = null;

      function stopStream() {
        if (stream) {
          stream.getTracks().forEach(function (t) { t.stop(); });
          stream = null;
        }
      }

      function setStatus(msg) {
        if (statusEl) statusEl.textContent = msg;
      }

      function showCaptured(dataUrl, label) {
        stopStream();
        if (video) video.style.display = 'none';
        if (faceGuide) faceGuide.style.display = 'none';
        if (idleBox) idleBox.style.display = 'none';
        if (preview) {
          preview.src = dataUrl;
          preview.style.display = 'block';
        }
        if (startBtn) startBtn.style.display = 'none';
        if (captureBtn) captureBtn.style.display = 'none';
        if (retakeBtn) retakeBtn.style.display = 'inline-flex';
        setStatus(label || 'Foto wajah berhasil diambil.');
        notifyReadiness();
      }

      async function startCamera() {
        if (!navigator.mediaDevices || !navigator.mediaDevices.getUserMedia) {
          setStatus(msg('cam_error', 'Kamera tidak dapat diakses langsung.'));
          if (fileInput) fileInput.click();
          return;
        }
        setStatus(msg('cam_opening', 'Membuka kamera depan...'));
        try {
          stopStream();
          stream = await navigator.mediaDevices.getUserMedia({
            video: { facingMode: 'user', width: { ideal: 720 }, height: { ideal: 540 } },
            audio: false
          });
          video.srcObject = stream;
          await video.play();
          if (idleBox) idleBox.style.display = 'none';
          if (preview) preview.style.display = 'none';
          video.style.display = 'block';
          if (faceGuide) faceGuide.style.display = 'block';
          if (startBtn) startBtn.style.display = 'none';
          if (captureBtn) captureBtn.style.display = 'inline-flex';
          if (retakeBtn) retakeBtn.style.display = 'none';
          setStatus(msg('cam_ready', 'Posisikan wajah di dalam bingkai oval, lalu tekan "Ambil Foto".'));
        } catch (err) {
          setStatus(msg('cam_error', 'Kamera tidak dapat diakses langsung.'));
        }
      }

      function capturePhoto() {
        if (!video || !video.videoWidth) return;
        var maxW = 720;
        var scale = Math.min(1, maxW / video.videoWidth);
        var w = Math.round(video.videoWidth * scale);
        var h = Math.round(video.videoHeight * scale);
        var c = document.createElement('canvas');
        c.width = w;
        c.height = h;
        var ctx = c.getContext('2d');
        // Un-mirror capture agar foto tampak natural
        ctx.translate(w, 0);
        ctx.scale(-1, 1);
        ctx.drawImage(video, 0, 0, w, h);
        var dataUrl = c.toDataURL('image/jpeg', 0.85);
        if (hiddenInput) hiddenInput.value = dataUrl;
        if (fileInput) fileInput.value = '';
        showCaptured(dataUrl, msg('cam_captured', 'Foto wajah siap dikirim untuk validasi Asprak.'));
      }

      if (startBtn) startBtn.addEventListener('click', startCamera);
      if (captureBtn) captureBtn.addEventListener('click', capturePhoto);
      if (retakeBtn) {
        retakeBtn.addEventListener('click', function () {
          if (hiddenInput) hiddenInput.value = '';
          if (fileInput) fileInput.value = '';
          notifyReadiness();
          startCamera();
        });
      }

      if (fileInput) {
        fileInput.addEventListener('change', function () {
          var file = fileInput.files && fileInput.files[0];
          if (!file) return;
          var reader = new FileReader();
          reader.onload = function (ev) {
            if (hiddenInput) hiddenInput.value = '';
            showCaptured(ev.target.result, msg('cam_file_ready', 'Foto wajah dari kamera/galeri siap dikirim.'));
          };
          reader.readAsDataURL(file);
        });
      }

      var form = widget.closest('form');
      if (form) {
        form.addEventListener('submit', function (e) {
          var required = widget.getAttribute('data-selfie-required') === '1';
          var hasData = (hiddenInput && hiddenInput.value.length > 50) || (fileInput && fileInput.files && fileInput.files.length > 0);
          if (required && !hasData) {
            e.preventDefault();
            window.openNoticeModal(msg('alert_selfie', 'Mohon ambil foto wajah (selfie) terlebih dahulu sebelum mengirim absensi.'));
            widget.scrollIntoView({ behavior: 'smooth', block: 'center' });
          } else {
            stopStream();
          }
        });
      }

      window.addEventListener('beforeunload', stopStream);
    });
  }

  /* ==================== 2. DIGITAL SIGNATURE PAD ==================== */
  function initSignaturePads() {
    document.querySelectorAll('[data-signature-pad]').forEach(function (container) {
      var canvas = container.querySelector('canvas');
      var hiddenInput = container.querySelector('input[type="hidden"]');
      var clearBtn = container.querySelector('[data-sig-clear]');
      var placeholder = container.querySelector('.signature-placeholder');
      if (!canvas || !hiddenInput) return;

      var ctx = canvas.getContext('2d');
      var drawing = false;
      var hasInk = false;

      function resizeCanvas() {
        var rect = canvas.getBoundingClientRect();
        if (rect.width === 0 || rect.height === 0) return;
        var ratio = Math.max(window.devicePixelRatio || 1, 1);
        canvas.width = Math.round(rect.width * ratio);
        canvas.height = Math.round(rect.height * ratio);
        ctx.scale(ratio, ratio);
        ctx.strokeStyle = '#0f172a';
        ctx.lineWidth = 2.3;
        ctx.lineCap = 'round';
        ctx.lineJoin = 'round';
      }

      resizeCanvas();
      window.addEventListener('resize', function () {
        if (!hasInk) resizeCanvas();
      });

      function getPos(e) {
        var rect = canvas.getBoundingClientRect();
        var pt = e.touches ? e.touches[0] : e;
        return { x: pt.clientX - rect.left, y: pt.clientY - rect.top };
      }

      function start(e) {
        e.preventDefault();
        drawing = true;
        var pos = getPos(e);
        ctx.beginPath();
        ctx.moveTo(pos.x, pos.y);
      }

      function move(e) {
        if (!drawing) return;
        e.preventDefault();
        var pos = getPos(e);
        ctx.lineTo(pos.x, pos.y);
        ctx.stroke();
        hasInk = true;
        if (placeholder) placeholder.style.display = 'none';
      }

      function end() {
        if (!drawing) return;
        drawing = false;
        ctx.closePath();
        if (hasInk) {
          hiddenInput.value = canvas.toDataURL('image/png');
          notifyReadiness();
        }
      }

      canvas.addEventListener('mousedown', start);
      canvas.addEventListener('mousemove', move);
      window.addEventListener('mouseup', end);

      canvas.addEventListener('touchstart', start, { passive: false });
      canvas.addEventListener('touchmove', move, { passive: false });
      canvas.addEventListener('touchend', end);

      if (clearBtn) {
        clearBtn.addEventListener('click', function () {
          ctx.clearRect(0, 0, canvas.width, canvas.height);
          hasInk = false;
          hiddenInput.value = '';
          if (placeholder) placeholder.style.display = '';
          notifyReadiness();
        });
      }

      var form = container.closest('form');
      if (form) {
        form.addEventListener('submit', function (e) {
          var isRequired = container.getAttribute('data-sig-required') === '1';
          if (hasInk) {
            hiddenInput.value = canvas.toDataURL('image/png');
          }
          if (isRequired && !hiddenInput.value) {
            e.preventDefault();
            window.openNoticeModal(msg('alert_sig', 'Mohon bubuhkan tanda tangan digital Anda terlebih dahulu pada kotak tanda tangan.'));
            canvas.scrollIntoView({ behavior: 'smooth', block: 'center' });
          }
        });
      }
    });
  }

  /* ==================== 3. GEOLOCATION GPS ==================== */
  function initGeolocationWidgets() {
    document.querySelectorAll('[data-geo-widget]').forEach(function (widget) {
      var latInput = widget.querySelector('[data-geo-lat]');
      var lngInput = widget.querySelector('[data-geo-lng]');
      var accInput = widget.querySelector('[data-geo-acc]');
      var labelInput = widget.querySelector('[data-geo-label]');
      var statusEl = widget.querySelector('[data-geo-status]');
      var dotEl = widget.querySelector('.geo-dot');
      var mapLinkEl = widget.querySelector('[data-geo-map]');
      var btn = widget.querySelector('[data-geo-btn]');

      function setStatus(text, state) {
        if (statusEl) statusEl.textContent = text;
        if (dotEl) {
          dotEl.classList.remove('ok', 'warn');
          if (state) dotEl.classList.add(state);
        }
      }

      function detectLocation() {
        if (!navigator.geolocation) {
          setStatus(msg('geo_fallback', 'Browser tidak mendukung GPS.'), 'warn');
          return;
        }
        setStatus(msg('geo_detecting', 'Mendeteksi koordinat lokasi GPS Anda...'), '');
        navigator.geolocation.getCurrentPosition(
          function (pos) {
            var lat = pos.coords.latitude.toFixed(6);
            var lng = pos.coords.longitude.toFixed(6);
            var acc = Math.round(pos.coords.accuracy);
            if (latInput) latInput.value = lat;
            if (lngInput) lngInput.value = lng;
            if (accInput) accInput.value = acc;
            if (labelInput && !labelInput.value.trim()) {
              labelInput.value = 'GPS (' + lat + ', ' + lng + ' ±' + acc + 'm)';
            }
            setStatus(msg('geo_detected', 'Lokasi terdeteksi: {lat}, {lng} (±{acc} m)', { lat: lat, lng: lng, acc: acc }), 'ok');
            if (mapLinkEl) {
              mapLinkEl.href = 'https://www.google.com/maps?q=' + lat + ',' + lng;
              mapLinkEl.style.display = 'inline-flex';
            }
            notifyReadiness();
          },
          function (err) {
            var m = msg('geo_fallback', 'Izin GPS belum aktif.');
            if (err && err.code === 1) {
              m = msg('geo_denied', 'Akses lokasi ditolak browser.');
            }
            setStatus(m, 'warn');
          },
          { enableHighAccuracy: true, timeout: 10000, maximumAge: 30000 }
        );
      }

      if (btn) btn.addEventListener('click', detectLocation);
      if (labelInput) labelInput.addEventListener('input', notifyReadiness);
      if (widget.getAttribute('data-geo-auto') === '1') detectLocation();
    });
  }

  /* ==================== 4. LIVE READINESS CHECKLIST ==================== */
  function initAttendanceReadiness() {
    var form = document.querySelector('[data-attendance-form]');
    if (!form) return;

    var tokenEl = form.querySelector('#tokenInput');
    var selfieDataEl = form.querySelector('[data-selfie-input]');
    var selfieFileEl = form.querySelector('[data-selfie-file]');
    var geoLatEl = form.querySelector('[data-geo-lat]');
    var geoLabelEl = form.querySelector('[data-geo-label]');
    var sigEl = form.querySelector('input[name="signature_data"]');
    var submitText = form.querySelector('[data-submit-label]');

    function setPill(key, isOk) {
      var pill = document.querySelector('[data-ready="' + key + '"]');
      if (!pill) return;
      pill.classList.toggle('ok', isOk);
      var dot = pill.querySelector('.readiness-dot');
      if (dot) dot.textContent = isOk ? '✓' : dot.getAttribute('data-step-num');
    }

    function update() {
      var okToken = !!(tokenEl && tokenEl.value.trim().length >= 3);
      var okSelfie = !!((selfieDataEl && selfieDataEl.value.length > 50) || (selfieFileEl && selfieFileEl.files && selfieFileEl.files.length > 0));
      var okGeo = !!((geoLatEl && geoLatEl.value.trim() !== '') || (geoLabelEl && geoLabelEl.value.trim().length >= 3));
      var okSig = !!(sigEl && sigEl.value.length > 50);

      setPill('token', okToken);
      setPill('selfie', okSelfie);
      setPill('geo', okGeo);
      setPill('sig', okSig);

      var count = (okToken ? 1 : 0) + (okSelfie ? 1 : 0) + (okGeo ? 1 : 0) + (okSig ? 1 : 0);
      if (submitText) {
        submitText.textContent = count === 4
          ? msg('ready_all', '4/4 Syarat Lengkap — Kirim Absensi Sekarang')
          : msg('ready_partial', 'Lengkapi Syarat Absensi ({count}/4) lalu Kirim', { count: count });
      }
    }

    if (tokenEl) tokenEl.addEventListener('input', update);
    document.addEventListener('simlab:readiness-check', update);
    update();
  }

  /* ==================== 5. MOBILE DRAWER & MODAL ==================== */
  window.toggleMobileSidebar = function (forceState) {
    var sidebar = document.getElementById('appSidebar');
    var backdrop = document.getElementById('sidebarBackdrop');
    if (!sidebar) return;
    var next = typeof forceState === 'boolean' ? forceState : !sidebar.classList.contains('open');
    sidebar.classList.toggle('open', next);
    if (backdrop) backdrop.classList.toggle('open', next);
    document.body.style.overflow = next ? 'hidden' : '';
  };

  window.openSigModal = function (src, title) {
    var modal = document.getElementById('sigModal');
    if (!modal) return;
    modal.querySelector('#sigModalImg').src = src;
    modal.querySelector('#sigModalTitle').textContent = title || 'Pratinjau Bukti Kehadiran';
    modal.classList.add('open');
  };

  window.closeSigModal = function () {
    var modal = document.getElementById('sigModal');
    if (modal) modal.classList.remove('open');
  };

  /* ==================== 6. GLOBAL CONFIRMATION & NOTICE MODAL ==================== */
  var confirmCallback = null;
  var cancelCallback = null;

  window.openConfirmModal = function (opts) {
    var modal = document.getElementById('simlabConfirmModal');
    if (!modal) return;
    var titleEl = document.getElementById('simlabConfirmTitle');
    var msgEl = document.getElementById('simlabConfirmMessage');
    var okBtn = document.getElementById('simlabConfirmOk');
    var cancelBtn = document.getElementById('simlabConfirmCancel');
    var iconEl = document.getElementById('simlabConfirmIcon');

    var tone = (opts && opts.tone) ? opts.tone : 'danger';
    var okClass = tone === 'danger' ? 'btn btn-danger' : (tone === 'warning' ? 'btn btn-warning' : 'btn btn-primary');

    if (titleEl) titleEl.textContent = (opts && opts.title) || msg('confirm_title', 'Konfirmasi Aksi');
    if (msgEl) msgEl.textContent = (opts && opts.message) || '';
    if (okBtn) {
      okBtn.textContent = (opts && opts.okLabel) || msg('confirm_ok', 'Ya, Lanjutkan');
      okBtn.className = okClass;
    }
    if (cancelBtn) {
      cancelBtn.textContent = (opts && opts.cancelLabel) || msg('confirm_cancel', 'Batal');
      cancelBtn.style.display = (opts && opts.hideCancel) ? 'none' : '';
    }
    if (iconEl) {
      iconEl.className = 'confirm-icon-circle tone-' + tone;
    }

    confirmCallback = (opts && typeof opts.onConfirm === 'function') ? opts.onConfirm : null;
    cancelCallback = (opts && typeof opts.onCancel === 'function') ? opts.onCancel : null;
    modal.classList.add('open');
    if (okBtn) okBtn.focus();
  };

  window.openNoticeModal = function (text, title) {
    window.openConfirmModal({
      title: title || 'Perhatian',
      message: text,
      okLabel: msg('notice_ok', 'Mengerti'),
      tone: 'primary',
      hideCancel: true
    });
  };

  window.closeConfirmModal = function (runCancel) {
    var modal = document.getElementById('simlabConfirmModal');
    if (modal) modal.classList.remove('open');
    var cb = cancelCallback;
    confirmCallback = null;
    cancelCallback = null;
    if (runCancel !== false && typeof cb === 'function') {
      cb();
    }
  };

  function initConfirmModalSystem() {
    var okBtn = document.getElementById('simlabConfirmOk');
    var cancelBtn = document.getElementById('simlabConfirmCancel');
    if (okBtn) {
      okBtn.addEventListener('click', function () {
        var cb = confirmCallback;
        confirmCallback = null;
        cancelCallback = null;
        var modal = document.getElementById('simlabConfirmModal');
        if (modal) modal.classList.remove('open');
        if (typeof cb === 'function') cb();
      });
    }
    if (cancelBtn) {
      cancelBtn.addEventListener('click', function () {
        window.closeConfirmModal(true);
      });
    }

    // Intercept links / buttons with data-confirm
    document.addEventListener('click', function (e) {
      var trigger = e.target.closest('a[data-confirm], button[data-confirm]');
      if (!trigger || trigger.dataset.confirmBypass === '1') return;
      if (trigger.tagName === 'BUTTON' && trigger.type === 'submit' && trigger.form && trigger.form.hasAttribute('data-confirm')) {
        return; // handled by form submit listener below
      }
      e.preventDefault();
      var message = trigger.getAttribute('data-confirm') || '';
      var title = trigger.getAttribute('data-confirm-title') || '';
      var okLabel = trigger.getAttribute('data-confirm-ok') || '';
      var cancelLabel = trigger.getAttribute('data-confirm-cancel') || '';
      var tone = trigger.getAttribute('data-confirm-tone') || 'danger';

      window.openConfirmModal({
        title: title,
        message: message,
        okLabel: okLabel,
        cancelLabel: cancelLabel,
        tone: tone,
        onConfirm: function () {
          if (trigger.tagName === 'A' && trigger.href) {
            window.location.href = trigger.href;
          } else if (trigger.form) {
            trigger.dataset.confirmBypass = '1';
            if (trigger.form.requestSubmit) {
              trigger.form.requestSubmit(trigger);
            } else {
              trigger.form.submit();
            }
          }
        }
      });
    });

    // Intercept forms with data-confirm
    document.addEventListener('submit', function (e) {
      var form = e.target;
      if (!form || !form.hasAttribute || !form.hasAttribute('data-confirm')) return;
      if (form.dataset.confirmBypass === '1') {
        delete form.dataset.confirmBypass;
        return;
      }
      e.preventDefault();
      window.openConfirmModal({
        title: form.getAttribute('data-confirm-title') || '',
        message: form.getAttribute('data-confirm') || '',
        okLabel: form.getAttribute('data-confirm-ok') || '',
        cancelLabel: form.getAttribute('data-confirm-cancel') || '',
        tone: form.getAttribute('data-confirm-tone') || 'danger',
        onConfirm: function () {
          form.dataset.confirmBypass = '1';
          if (form.requestSubmit) {
            form.requestSubmit();
          } else {
            form.submit();
          }
        }
      });
    });

    // Intercept checkboxes with data-confirm-check (e.g., Lock assignment toggle)
    document.addEventListener('change', function (e) {
      var el = e.target;
      if (!el || el.type !== 'checkbox' || !el.hasAttribute('data-confirm-check')) return;
      if (!el.checked) return;
      window.openConfirmModal({
        title: el.getAttribute('data-confirm-title') || 'Kunci Pengumpulan?',
        message: el.getAttribute('data-confirm-check') || '',
        okLabel: el.getAttribute('data-confirm-ok') || 'Ya, Kunci',
        cancelLabel: el.getAttribute('data-confirm-cancel') || '',
        tone: el.getAttribute('data-confirm-tone') || 'warning',
        onCancel: function () {
          el.checked = false;
        }
      });
    });

    document.addEventListener('keydown', function (e) {
      if (e.key === 'Escape') {
        window.closeConfirmModal(true);
        window.closeSigModal();
        window.closeFilePreview();
      }
    });
  }

  /* ==================== 7. IN-BROWSER FILE PREVIEW MODAL ==================== */
  function escapeText(str) {
    return String(str).replace(/[&<>"']/g, function (c) {
      return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
    });
  }

  window.openFilePreview = function (previewUrl, filename, downloadUrl) {
    var modal = document.getElementById('filePreviewModal');
    var titleEl = document.getElementById('filePreviewTitle');
    var metaEl = document.getElementById('filePreviewMeta');
    var dlEl = document.getElementById('filePreviewDownload');
    var bodyEl = document.getElementById('filePreviewBody');
    if (!modal || !bodyEl) return;

    var name = filename || 'Berkas';
    var ext = name.indexOf('.') !== -1 ? name.split('.').pop().toLowerCase() : '';
    var dlHref = downloadUrl || (previewUrl + (previewUrl.indexOf('?') !== -1 ? '&' : '?') + 'download=1');

    if (titleEl) titleEl.textContent = name;
    if (metaEl) metaEl.textContent = ext ? ('Format: .' + ext.toUpperCase()) : 'Pratinjau Berkas';
    if (dlEl) dlEl.href = dlHref;

    var imageExts = ['png', 'jpg', 'jpeg', 'webp'];
    var textExts = ['txt', 'md', 'php', 'html', 'htm', 'css', 'js', 'json', 'sql', 'py', 'csv'];
    var officeExts = ['doc', 'docx', 'ppt', 'pptx', 'xls', 'xlsx'];

    if (imageExts.indexOf(ext) !== -1) {
      bodyEl.innerHTML = '<div class="preview-image-wrap"><img src="' + escapeText(previewUrl) + '" alt="' + escapeText(name) + '"></div>';
    } else if (ext === 'pdf') {
      bodyEl.innerHTML = '<iframe class="preview-iframe" src="' + escapeText(previewUrl) + '" title="' + escapeText(name) + '"></iframe>';
    } else if (textExts.indexOf(ext) !== -1) {
      bodyEl.innerHTML = '<iframe class="preview-iframe preview-iframe-text" src="' + escapeText(previewUrl) + '" title="' + escapeText(name) + '"></iframe>';
    } else if (officeExts.indexOf(ext) !== -1) {
      bodyEl.innerHTML =
        '<div class="preview-fallback">' +
          '<div class="preview-fallback-icon">&#128196;</div>' +
          '<h4>Pratinjau langsung belum tersedia untuk format .' + escapeText(ext.toUpperCase()) + '</h4>' +
          '<p>File Office (<code>' + escapeText(name) + '</code>) tidak dapat ditampilkan langsung di browser tanpa aplikasi eksternal. Silakan klik tombol <strong>Download</strong> di bawah untuk membukanya.</p>' +
          '<a href="' + escapeText(dlHref) + '" class="btn btn-primary" download>&#8681; Download ' + escapeText(name) + '</a>' +
        '</div>';
    } else {
      bodyEl.innerHTML =
        '<div class="preview-fallback">' +
          '<div class="preview-fallback-icon">&#128230;</div>' +
          '<h4>Pratinjau tidak didukung untuk file ini</h4>' +
          '<p>Berkas <code>' + escapeText(name) + '</code> dapat langsung Anda unduh untuk diperiksa di perangkat.</p>' +
          '<a href="' + escapeText(dlHref) + '" class="btn btn-primary" download>&#8681; Download File</a>' +
        '</div>';
    }

    modal.classList.add('open');
  };

  window.closeFilePreview = function () {
    var modal = document.getElementById('filePreviewModal');
    var bodyEl = document.getElementById('filePreviewBody');
    if (modal) modal.classList.remove('open');
    if (bodyEl) bodyEl.innerHTML = '';
  };

  function initFilePreviewLinks() {
    document.addEventListener('click', function (e) {
      var trigger = e.target.closest('[data-preview-url]');
      if (!trigger) return;
      e.preventDefault();
      var url = trigger.getAttribute('data-preview-url') || '';
      var name = trigger.getAttribute('data-preview-name') || trigger.textContent.trim();
      var dlUrl = trigger.getAttribute('data-download-url') || '';
      if (url) {
        window.openFilePreview(url, name, dlUrl);
      }
    });
  }

  window.dismissGuide = function (key) {
    try { localStorage.setItem('simlab_guide_' + key, 'hidden'); } catch (e) {}
    var el = document.querySelector('[data-guide-key="' + key + '"]');
    if (el) el.style.display = 'none';
  };

  window.selectSessionToken = function (token) {
    var input = document.getElementById('tokenInput');
    if (!input) return;
    input.value = token;
    notifyReadiness();
  };

  function restoreGuideState() {
    document.querySelectorAll('[data-guide-key]').forEach(function (el) {
      var key = el.getAttribute('data-guide-key');
      try {
        if (localStorage.getItem('simlab_guide_' + key) === 'hidden') {
          el.style.display = 'none';
        }
      } catch (e) {}
    });
  }

  function initCopyButtons() {
    document.querySelectorAll('[data-copy-text]').forEach(function (btn) {
      btn.addEventListener('click', function () {
        var text = btn.getAttribute('data-copy-text') || '';
        var copiedLabel = btn.getAttribute('data-copied-label') || 'Tersalin!';
        if (!text) return;

        function showCopied() {
          var originalHtml = btn.innerHTML;
          btn.textContent = '✓ ' + copiedLabel;
          btn.disabled = true;
          setTimeout(function () {
            btn.innerHTML = originalHtml;
            btn.disabled = false;
          }, 1800);
        }

        if (navigator.clipboard && navigator.clipboard.writeText) {
          navigator.clipboard.writeText(text).then(showCopied).catch(function () {
            fallbackCopy(text, showCopied);
          });
        } else {
          fallbackCopy(text, showCopied);
        }
      });
    });
  }

  function fallbackCopy(text, cb) {
    var ta = document.createElement('textarea');
    ta.value = text;
    ta.style.position = 'fixed';
    ta.style.opacity = '0';
    document.body.appendChild(ta);
    ta.select();
    try { document.execCommand('copy'); } catch (e) {}
    document.body.removeChild(ta);
    if (cb) cb();
  }

  document.addEventListener('DOMContentLoaded', function () {
    initSelfieWidgets();
    initSignaturePads();
    initGeolocationWidgets();
    initAttendanceReadiness();
    initCopyButtons();
    initConfirmModalSystem();
    initFilePreviewLinks();
    restoreGuideState();
  });
})();
