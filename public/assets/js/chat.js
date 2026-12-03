/**
 * Skytama Billing — chat privat 1-on-1 (tanpa WebSocket).
 * Polling GET pesan/{id}/baru?after=ID tiap 4 detik saat tab terlihat (jeda makin panjang bila
 * gagal / tab tersembunyi). Isi pesan selalu dipasang lewat textContent (anti-XSS).
 *
 * Gambar: dikompres di browser sebelum diunggah (WebP, fallback JPEG) sampai <= 250 KB —
 * sisi terpanjang <= 1600 px, kualitas diturunkan bertahap, lalu dimensi diperkecil bila perlu.
 * Server tetap mengompres ulang (jaminan batas + EXIF/lokasi dibuang).
 *
 * Balas pesan (kutipan + lompat ke pesan asli), data tertaut ("Bahas via chat"), dan pesan
 * suara yang direkam terkompres (Opus 16 kbps mono) dengan pemutar sendiri.
 */
(function () {
  'use strict';

  const csrf = () => document.querySelector('meta[name="csrf-token"]')?.content || '';
  const json = { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' };

  // ── Kompres gambar di browser ─────────────────────────────────────────
  const MAX_BYTES = 250 * 1024 - 64; // sisakan ruang untuk enkripsi file di server
  const MAX_SIDE = 1600;
  const QUALITIES = [0.78, 0.68, 0.58, 0.48, 0.4];

  const formatSize = (bytes) => (bytes >= 1048576 ? `${(bytes / 1048576).toFixed(1)} MB` : `${Math.max(1, Math.round(bytes / 1024))} KB`);

  const decode = async (file) => {
    if (window.createImageBitmap) {
      try { return await createImageBitmap(file, { imageOrientation: 'from-image' }); } catch (e) { /* coba <img> */ }
    }
    return new Promise((resolve, reject) => {
      const url = URL.createObjectURL(file);
      const img = new Image();
      img.onload = () => { URL.revokeObjectURL(url); resolve(img); };
      img.onerror = () => { URL.revokeObjectURL(url); reject(new Error('Gambar tidak bisa dibaca browser.')); };
      img.src = url;
    });
  };

  const toBlob = (canvas, type, quality) => new Promise((resolve) => canvas.toBlob(resolve, type, quality));

  // Browser lama (Safari < 14) tidak bisa membuat WebP → JPEG berlatar putih.
  const WEBP = (() => { try { const c = document.createElement('canvas'); c.width = c.height = 1; return c.toDataURL('image/webp').startsWith('data:image/webp'); } catch (e) { return false; } })();

  const compressImage = async (file) => {
    const source = await decode(file);
    const w0 = source.width || source.naturalWidth;
    const h0 = source.height || source.naturalHeight;
    const type = WEBP ? 'image/webp' : 'image/jpeg';
    let side = Math.min(MAX_SIDE, Math.max(w0, h0));
    for (;;) {
      const scale = Math.min(1, side / Math.max(w0, h0));
      const canvas = document.createElement('canvas');
      canvas.width = Math.max(1, Math.round(w0 * scale));
      canvas.height = Math.max(1, Math.round(h0 * scale));
      const ctx = canvas.getContext('2d');
      if (!WEBP) { ctx.fillStyle = '#fff'; ctx.fillRect(0, 0, canvas.width, canvas.height); }
      ctx.drawImage(source, 0, 0, canvas.width, canvas.height);
      for (const q of QUALITIES) {
        const blob = await toBlob(canvas, type, q);
        if (!blob) throw new Error('Gambar tidak bisa dikompres di browser ini.');
        if (blob.size <= MAX_BYTES) return { blob, width: canvas.width, height: canvas.height, type };
      }
      if (side <= 160) throw new Error('Gambar tidak bisa dikompres di bawah 250 KB.');
      side = Math.floor(side * 0.8);
    }
  };


  // ── Pesan suara: rekam terkompres ─────────────────────────────────────
  // Mono + Opus 16 kbps (WebM/Ogg) ≈ 120 KB per menit; Safari memakai AAC (MP4) bitrate rendah.
  const VOICE_MAX_SECONDS = 300;
  const VOICE_BITRATE = 16000;
  const VOICE_TYPES = ['audio/webm;codecs=opus', 'audio/ogg;codecs=opus', 'audio/mp4;codecs=mp4a.40.2', 'audio/mp4'];
  const voiceType = () => (window.MediaRecorder && MediaRecorder.isTypeSupported ? VOICE_TYPES.find((t) => MediaRecorder.isTypeSupported(t)) : null);
  const clock = (s) => `${Math.floor(s / 60)}:${String(Math.floor(s % 60)).padStart(2, '0')}`;

  const Recorder = {
    init(thread) {
      this.thread = thread;
      this.bar = thread.form.querySelector('[data-chat-recorder]');
      this.compose = thread.form.querySelector('[data-chat-compose]');
      this.startBtn = thread.form.querySelector('[data-rec-start]');
      if (!this.bar || !this.startBtn) return;
      this.timeEl = this.bar.querySelector('[data-rec-time]');
      this.startBtn.addEventListener('click', () => this.start());
      this.bar.querySelector('[data-rec-cancel]').addEventListener('click', () => this.stop(false));
      this.bar.querySelector('[data-rec-send]').addEventListener('click', () => this.stop(true));
    },

    async start() {
      const type = voiceType();
      if (!type || !navigator.mediaDevices?.getUserMedia) {
        const why = window.isSecureContext ? 'Browser ini belum mendukung rekam suara.' : 'Rekam suara butuh koneksi HTTPS.';
        if (window.SkyToast) window.SkyToast.show(why, { type: 'warning' });
        return;
      }
      try {
        this.stream = await navigator.mediaDevices.getUserMedia({
          audio: { channelCount: 1, echoCancellation: true, noiseSuppression: true, autoGainControl: true },
        });
      } catch (e) {
        if (window.SkyToast) window.SkyToast.show('Izin mikrofon ditolak. Aktifkan di pengaturan browser.', { type: 'warning' });
        return;
      }
      this.chunks = [];
      this.type = type;
      this.rec = new MediaRecorder(this.stream, { mimeType: type, audioBitsPerSecond: VOICE_BITRATE });
      this.rec.ondataavailable = (e) => { if (e.data.size) this.chunks.push(e.data); };
      this.rec.start(1000);
      this.startedAt = Date.now();
      this.bar.hidden = false;
      this.compose.classList.add('d-none');
      this.timeEl.textContent = '0:00';
      this.tick = setInterval(() => {
        const s = (Date.now() - this.startedAt) / 1000;
        this.timeEl.textContent = clock(s);
        if (s >= VOICE_MAX_SECONDS) this.stop(true);
      }, 250);
    },

    stop(send) {
      if (!this.rec) return;
      clearInterval(this.tick);
      const rec = this.rec;
      const seconds = Math.max(1, Math.min(VOICE_MAX_SECONDS, Math.round((Date.now() - this.startedAt) / 1000)));
      this.rec = null;
      rec.onstop = () => {
        this.stream.getTracks().forEach((t) => t.stop()); // lepaskan mikrofon
        this.bar.hidden = true;
        this.compose.classList.remove('d-none');
        if (!send) return;
        const blob = new Blob(this.chunks, { type: this.type.split(';')[0] });
        this.chunks = [];
        if (blob.size < 200) { if (window.SkyToast) window.SkyToast.show('Rekaman terlalu pendek.', { type: 'warning' }); return; }
        const ext = blob.type.includes('ogg') ? 'ogg' : (blob.type.includes('mp4') ? 'm4a' : 'webm');
        this.thread.send({ voice: { blob, seconds, name: `pesan-suara.${ext}` } });
      };
      rec.stop();
    },
  };

  // ── Pemutar pesan suara (durasi dari server; WebM rekaman browser tidak menyimpan durasi) ──
  const Player = {
    current: null,
    init(root) {
      root.addEventListener('click', (e) => {
        const play = e.target.closest('[data-voice-play]');
        const speed = e.target.closest('[data-voice-speed]');
        if (play) this.toggle(play.closest('.chat-voice'));
        if (speed) {
          const box = speed.closest('.chat-voice');
          const next = { '1': 1.5, '1.5': 2, '2': 1 }[box.dataset.rate || '1'];
          box.dataset.rate = String(next);
          speed.textContent = `${next}x`;
          if (box._audio) box._audio.playbackRate = next;
        }
      });
    },
    toggle(box) {
      if (this.current && this.current !== box) this.pause(this.current);
      if (!box._audio) {
        const audio = new Audio(box.dataset.voiceUrl);
        audio.preload = 'auto';
        const total = parseInt(box.dataset.duration || '0', 10) || 1;
        audio.addEventListener('timeupdate', () => {
          box.querySelector('[data-voice-bar]').style.width = `${Math.min(100, (audio.currentTime / total) * 100)}%`;
          box.querySelector('[data-voice-time]').textContent = clock(audio.currentTime);
        });
        audio.addEventListener('ended', () => {
          this.icon(box, false);
          box.querySelector('[data-voice-bar]').style.width = '0';
          box.querySelector('[data-voice-time]').textContent = clock(total);
        });
        audio.addEventListener('error', () => {
          this.icon(box, false);
          if (window.SkyToast) window.SkyToast.show('Pesan suara tidak bisa diputar di browser ini.', { type: 'danger' });
        });
        box._audio = audio;
      }
      if (box._audio.paused) {
        box._audio.playbackRate = parseFloat(box.dataset.rate || '1');
        box._audio.play().catch(() => {});
        this.icon(box, true);
        this.current = box;
      } else {
        this.pause(box);
      }
    },
    pause(box) { box._audio?.pause(); this.icon(box, false); },
    icon(box, playing) {
      const btn = box.querySelector('[data-voice-play]');
      btn.querySelector('i').className = `bx ${playing ? 'bx-pause' : 'bx-play'}`;
      btn.setAttribute('aria-label', playing ? 'Jeda pesan suara' : 'Putar pesan suara');
    },
  };

  // ── Cari user untuk mulai chat ─────────────────────────────────────────
  const Search = {
    init() {
      const root = document.querySelector('[data-chat-search]');
      if (!root) return;
      const input = root.querySelector('input');
      const menu = root.querySelector('[data-chat-results]');
      const ref = root.dataset.ref ? `?ref=${encodeURIComponent(root.dataset.ref)}` : '';
      let timer = null;
      input.addEventListener('input', () => {
        clearTimeout(timer);
        timer = setTimeout(async () => {
          const q = input.value.trim();
          if (q.length < 2) { menu.classList.remove('show'); return; }
          try {
            const res = await fetch(`${root.dataset.url}?q=${encodeURIComponent(q)}`, { headers: json, credentials: 'same-origin' });
            const { users } = await res.json();
            menu.innerHTML = '';
            if (!users.length) {
              const empty = document.createElement('span');
              empty.className = 'dropdown-item-text small text-muted';
              empty.textContent = 'User tidak ditemukan.';
              menu.appendChild(empty);
            }
            users.forEach((u) => {
              const form = document.createElement('form');
              form.method = 'POST';
              form.action = u.url + ref; // bawa data yang dibahas ke percakapan
              form.innerHTML = '<input type="hidden" name="_token"><button type="submit" class="dropdown-item"><span class="d-block"></span><small class="text-muted"></small></button>';
              form.querySelector('input').value = csrf();
              form.querySelector('span').textContent = u.name;
              form.querySelector('small').textContent = u.role || '';
              menu.appendChild(form);
            });
            menu.classList.add('show');
          } catch (e) { menu.classList.remove('show'); }
        }, 300);
      });
      document.addEventListener('click', (e) => { if (!root.contains(e.target)) menu.classList.remove('show'); });
    },
  };

  // ── Percakapan ─────────────────────────────────────────────────────────
  const el = (tag, className, text) => {
    const node = document.createElement(tag);
    if (className) node.className = className;
    if (text !== undefined && text !== null) node.textContent = text;
    return node;
  };

  const Thread = {
    init() {
      this.box = document.querySelector('[data-chat]');
      if (!this.box) return;
      this.form = document.querySelector('[data-chat-form]');
      this.input = this.form.querySelector('textarea');
      this.lastId = parseInt(this.box.dataset.lastId || '0', 10);
      this.readUpTo = parseInt(this.box.dataset.readUpTo || '0', 10);
      this.otherName = this.box.dataset.otherName || 'Lawan bicara';
      this.failures = 0;
      this.image = null; // {blob, width, height, type}
      this.fileInput = this.form.querySelector('[data-chat-image]');
      this.preview = this.form.querySelector('[data-chat-preview]');
      this.replying = this.form.querySelector('[data-chat-replying]');
      this.refChip = this.form.querySelector('[data-chat-ref-chip]');
      this.scrollBottom();
      this.box.querySelectorAll('img').forEach((img) => img.addEventListener('load', () => this.scrollBottom(), { once: true }));

      this.fileInput.addEventListener('change', () => { if (this.fileInput.files[0]) this.pick(this.fileInput.files[0]); });
      this.preview.querySelector('[data-chat-preview-remove]').addEventListener('click', () => this.clearImage());
      // Tempel gambar dari clipboard (screenshot) langsung ke kotak pesan.
      this.input.addEventListener('paste', (e) => {
        const item = [...(e.clipboardData?.items || [])].find((i) => i.type.startsWith('image/'));
        if (item) { e.preventDefault(); this.pick(item.getAsFile()); }
      });

      // Balas pesan & lompat ke pesan yang dikutip.
      this.box.addEventListener('click', (e) => {
        const reply = e.target.closest('[data-reply]');
        const jump = e.target.closest('[data-jump]');
        if (reply) this.startReply(reply.closest('.chat-row'));
        if (jump) { e.preventDefault(); this.jumpTo(jump.dataset.jump); }
      });
      this.replying.querySelector('[data-chat-replying-cancel]').addEventListener('click', () => this.cancelReply());
      this.refChip?.querySelector('[data-chat-ref-cancel]').addEventListener('click', () => this.clearRef());

      this.form.addEventListener('submit', (e) => { e.preventDefault(); this.send(); });
      this.input.addEventListener('keydown', (e) => {
        if (e.key === 'Enter' && !e.shiftKey && !e.isComposing) { e.preventDefault(); this.send(); }
        if (e.key === 'Escape' && !this.replying.hidden) this.cancelReply();
      });
      this.input.addEventListener('input', () => {
        this.input.style.height = 'auto';
        this.input.style.height = Math.min(this.input.scrollHeight, 140) + 'px';
      });
      Player.init(this.box);
      Recorder.init(this);
      document.addEventListener('visibilitychange', () => { if (!document.hidden) this.poll(); });
      this.schedule();
    },

    schedule() {
      clearTimeout(this.timer);
      const base = document.hidden ? 30000 : 4000;
      this.timer = setTimeout(() => this.poll(), Math.min(60000, base * Math.pow(2, this.failures)));
    },

    async poll() {
      if (this.busy) return;
      this.busy = true;
      try {
        const res = await fetch(`${this.box.dataset.pollUrl}?after=${this.lastId}`, { headers: json, credentials: 'same-origin', cache: 'no-store' });
        if (res.status === 401 || res.status === 419 || res.redirected) { this.failures = 5; return; }
        if (!res.ok) throw new Error('HTTP ' + res.status);
        const data = await res.json();
        data.messages.forEach((m) => this.append(m));
        this.markRead(data.read_up_to);
        this.presence(data.presence);
        this.failures = 0;
      } catch (e) {
        this.failures = Math.min(this.failures + 1, 4);
      } finally {
        this.busy = false;
        this.schedule();
      }
    },

    async pick(file) {
      const info = this.preview.querySelector('[data-chat-preview-info]');
      const img = this.preview.querySelector('[data-chat-preview-img]');
      this.preview.hidden = false;
      this.image = null;
      img.removeAttribute('src');
      info.textContent = `Mengompres ${formatSize(file.size)}…`;
      this.fileInput.value = ''; // file asli tidak ikut terkirim
      this.compressing = true;
      try {
        const result = await compressImage(file);
        this.image = result;
        if (img.dataset.url) URL.revokeObjectURL(img.dataset.url);
        img.dataset.url = URL.createObjectURL(result.blob);
        img.src = img.dataset.url;
        info.textContent = `${result.width}×${result.height} · ${formatSize(file.size)} → ${formatSize(result.blob.size)}`;
        this.input.focus();
      } catch (e) {
        this.clearImage();
        if (window.SkyToast) window.SkyToast.show(e.message || 'Gambar tidak bisa diproses.', { type: 'danger' });
      } finally {
        this.compressing = false;
      }
    },

    clearImage() {
      this.image = null;
      this.fileInput.value = '';
      const img = this.preview.querySelector('[data-chat-preview-img]');
      if (img.dataset.url) { URL.revokeObjectURL(img.dataset.url); delete img.dataset.url; }
      img.removeAttribute('src');
      this.preview.hidden = true;
    },

    startReply(row) {
      if (!row) return;
      const mine = row.classList.contains('chat-mine');
      const text = row.querySelector('.chat-text')?.textContent
        || (row.querySelector('.chat-voice') ? 'Pesan suara' : (row.querySelector('.chat-image') ? 'Foto' : 'Pesan'));
      this.replying.querySelector('[data-chat-replying-who]').textContent = `Membalas ${mine ? 'Anda' : this.otherName}`;
      this.replying.querySelector('[data-chat-replying-text]').textContent = text.slice(0, 120);
      this.replying.querySelector('[data-chat-reply-input]').value = row.dataset.id;
      this.replying.hidden = false;
      this.input.focus();
    },

    cancelReply() {
      this.replying.hidden = true;
      this.replying.querySelector('[data-chat-reply-input]').value = '';
    },

    clearRef() {
      this.refChip?.remove();
      this.refChip = null;
      const url = new URL(window.location.href);
      if (url.searchParams.has('ref')) { url.searchParams.delete('ref'); history.replaceState(null, '', url); }
    },

    jumpTo(id) {
      const row = this.box.querySelector(`[data-id="${CSS.escape(String(id))}"]`);
      if (!row) { if (window.SkyToast) window.SkyToast.show('Pesan asli sudah tidak tampil (terlalu lama).', { type: 'info', timeout: 3000 }); return; }
      row.scrollIntoView({ behavior: 'smooth', block: 'center' });
      row.classList.add('is-highlight');
      setTimeout(() => row.classList.remove('is-highlight'), 1600);
    },

    async send(extra = {}) {
      const body = this.input.value.trim();
      const voice = extra.voice || null;
      if ((!body && !this.image && !voice) || this.sending || this.compressing) return;
      this.sending = true;
      const button = this.form.querySelector('button[type="submit"]');
      button.disabled = true;
      try {
        const fd = new FormData();
        fd.set('_token', csrf());
        const replyTo = this.replying.querySelector('[data-chat-reply-input]').value;
        if (replyTo) fd.set('reply_to', replyTo);
        if (this.refChip) {
          fd.set('ref_type', this.refChip.querySelector('[name="ref_type"]').value);
          fd.set('ref_id', this.refChip.querySelector('[name="ref_id"]').value);
        }
        if (voice) {
          // Pesan suara dikirim sendiri; teks yang sedang diketik tetap di kotak pesan.
          fd.set('voice', voice.blob, voice.name);
          fd.set('voice_duration', String(voice.seconds));
        } else {
          fd.set('body', body);
          if (this.image) fd.set('image', this.image.blob, this.image.type === 'image/webp' ? 'foto.webp' : 'foto.jpg');
        }
        const res = await fetch(this.form.action, { method: 'POST', body: fd, headers: { ...json, 'X-CSRF-TOKEN': csrf() }, credentials: 'same-origin' });
        const data = await res.json().catch(() => ({}));
        if (!res.ok) throw new Error(data.message || (data.errors && Object.values(data.errors)[0][0]) || 'Pesan tidak terkirim.');
        this.append(data.message);
        this.cancelReply();
        this.clearRef(); // data tertaut cukup menempel di satu pesan; balasan berikutnya mengutipnya
        if (!voice) {
          this.clearImage();
          this.input.value = '';
          this.input.style.height = 'auto';
        }
      } catch (e) {
        if (window.SkyToast) window.SkyToast.show(e.message || 'Pesan tidak terkirim. Coba lagi.', { type: 'danger' });
      } finally {
        this.sending = false;
        button.disabled = false;
        this.input.focus();
      }
    },

    // Sama dengan resources/views/chat/_message.blade.php.
    render(m) {
      const row = el('div', `chat-row ${m.mine ? 'chat-mine' : 'chat-theirs'}`);
      row.dataset.id = m.id;
      row.id = `pesan-${m.id}`;
      const bubble = el('div', 'chat-bubble');
      row.appendChild(bubble);

      if (m.reply) {
        const quote = el('a', 'chat-quote');
        quote.href = `#pesan-${m.reply.id}`;
        quote.dataset.jump = m.reply.id;
        quote.appendChild(el('strong', 'd-block', m.reply.mine ? 'Anda' : this.otherName));
        if (m.reply.ref_label) {
          const ref = el('span', 'd-block chat-quote-ref', ` ${m.reply.ref_label}`);
          ref.prepend(el('i', 'bx bx-link'));
          quote.appendChild(ref);
        }
        quote.appendChild(el('span', 'chat-quote-text', m.reply.snippet));
        bubble.appendChild(quote);
      }
      if (m.ref) {
        const card = el('div', `chat-ref ${m.ref.accessible ? '' : 'is-locked'}`);
        const title = el('div', 'fw-semibold small', m.ref.label);
        title.prepend(el('i', `bx ${m.ref.accessible ? 'bx-link' : 'bx-lock-alt'} me-1`));
        card.appendChild(title);
        Object.entries(m.ref.summary || {}).forEach(([k, v]) => {
          const line = el('div', 'small');
          line.appendChild(el('span', 'opacity-75', `${k}:`));
          line.append(` ${v}`);
          card.appendChild(line);
        });
        if (m.ref.accessible) {
          const links = el('div', 'd-flex gap-2 mt-1 small');
          if (m.ref.url) { const a = el('a', '', 'Buka data'); a.href = m.ref.url; links.appendChild(a); }
          const d = el('a', '', 'Diskusi'); d.href = m.ref.discuss_url; links.appendChild(d);
          card.appendChild(links);
        }
        bubble.appendChild(card);
      }
      if (m.image) {
        const link = el('a', 'chat-image');
        link.href = m.image.url;
        link.target = '_blank';
        link.rel = 'noopener';
        link.setAttribute('aria-label', 'Buka gambar ukuran penuh (tab baru)');
        const img = el('img');
        img.src = m.image.url;
        img.alt = m.mine ? 'Gambar dari Anda' : `Gambar dari ${this.otherName}`;
        if (m.image.width) { img.width = m.image.width; img.height = m.image.height; }
        link.appendChild(img);
        bubble.appendChild(link);
      }
      if (m.voice) {
        const v = el('div', 'chat-voice');
        v.dataset.voiceUrl = m.voice.url;
        v.dataset.duration = m.voice.duration;
        const play = el('button', 'btn btn-sm btn-icon chat-voice-play');
        play.type = 'button';
        play.dataset.voicePlay = '';
        play.setAttribute('aria-label', 'Putar pesan suara');
        play.appendChild(el('i', 'bx bx-play'));
        const track = el('span', 'chat-voice-track');
        const bar = el('span', 'chat-voice-bar');
        bar.dataset.voiceBar = '';
        track.appendChild(bar);
        const time = el('small', 'chat-voice-time', clock(m.voice.duration));
        time.dataset.voiceTime = '';
        const speed = el('button', 'btn btn-sm chat-voice-speed', '1x');
        speed.type = 'button';
        speed.dataset.voiceSpeed = '';
        speed.setAttribute('aria-label', 'Kecepatan putar');
        v.append(play, track, time, speed);
        bubble.appendChild(v);
      }
      if (m.body) bubble.appendChild(el('div', 'chat-text', m.body));

      const meta = el('small', 'chat-meta', `${m.time} `);
      meta.title = `${m.date} ${m.time}`;
      if (m.mine) {
        const mark = el('i', 'bx bx-check');
        mark.dataset.readMark = '';
        mark.setAttribute('aria-label', 'Terkirim');
        meta.appendChild(mark);
      }
      bubble.appendChild(meta);

      const replyBtn = el('button', 'btn btn-sm btn-icon chat-reply-btn');
      replyBtn.type = 'button';
      replyBtn.dataset.reply = m.id;
      replyBtn.title = 'Balas';
      replyBtn.setAttribute('aria-label', 'Balas pesan ini');
      replyBtn.appendChild(el('i', 'bx bx-reply'));
      row.appendChild(replyBtn);
      return row;
    },

    append(m) {
      if (!m || this.box.querySelector(`[data-id="${m.id}"]`)) return;
      this.box.querySelector('[data-chat-empty]')?.remove();
      const nearBottom = this.box.scrollHeight - this.box.scrollTop - this.box.clientHeight < 120;
      const row = this.render(m);
      row.querySelectorAll('img').forEach((img) => img.addEventListener('load', () => { if (m.mine || nearBottom) this.scrollBottom(); }, { once: true }));
      this.box.appendChild(row);
      this.lastId = Math.max(this.lastId, m.id);
      if (m.mine || nearBottom) this.scrollBottom();
    },

    markRead(upTo) {
      if (!upTo) return;
      this.box.querySelectorAll('.chat-mine').forEach((row) => {
        const mark = row.querySelector('[data-read-mark]');
        if (mark && parseInt(row.dataset.id, 10) <= upTo) {
          mark.className = 'bx bx-check-double';
          mark.setAttribute('aria-label', 'Dibaca');
        }
      });
    },

    // Status online lawan bicara (diperbarui tiap polling).
    presence(p) {
      if (!p) return;
      const label = document.querySelector('[data-chat-presence]');
      const avatar = document.querySelector('[data-chat-presence-avatar]');
      if (label) { label.textContent = p.label; label.classList.toggle('is-online', !!p.online); }
      if (avatar) avatar.classList.toggle('avatar-online', !!p.online);
    },

    scrollBottom() { this.box.scrollTop = this.box.scrollHeight; },
  };

  document.addEventListener('DOMContentLoaded', () => { Search.init(); Thread.init(); });
})();
