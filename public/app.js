'use strict';
(() => {
  const $ = (id) => document.getElementById(id);
  const store = {
    get(k) { try { return localStorage.getItem(k); } catch { return null; } },
    set(k, v) { try { localStorage.setItem(k, v); } catch {} },
    del(k) { try { localStorage.removeItem(k); } catch {} },
  };
  let cfg = { needKey: false, linkTtls: [3600, 86400, 604800, 2592000], linkTtlDefault: 86400, fileMax: 0, fileTtls: {} };

  const dur = (s) => s >= 86400 ? `${Math.round(s / 86400)} day${s >= 172800 ? 's' : ''}`
    : s >= 3600 ? `${Math.round(s / 3600)} h` : `${Math.round(s / 60)} min`;
  const size = (b) => { const u = ['B', 'KB', 'MB', 'GB']; let i = 0;
    while (b >= 1024 && i < 3) { b /= 1024; i++; } return `${i ? b.toFixed(1) : b} ${u[i]}`; };

  function showErr(msg) { const e = $('err'); e.textContent = msg || ''; e.hidden = !msg; }

  // ---------- tabs ----------
  function tab(name) {
    document.querySelectorAll('[data-tab]').forEach((b) => b.setAttribute('aria-selected', b.dataset.tab === name));
    document.querySelectorAll('[data-panel]').forEach((p) => { p.hidden = p.dataset.panel !== name; });
    store.set('hop_tab', name);
  }
  document.querySelectorAll('[data-tab]').forEach((b) => b.addEventListener('click', () => tab(b.dataset.tab)));
  tab(store.get('hop_tab') || 'link');

  // ---------- key ----------
  const headers = () => { const k = store.get('hop_key'); return k ? { 'X-Hop-Key': k } : {}; };
  function askKey() {
    $('keyErr').hidden = true; $('keyIn').value = '';
    $('keyDlg').showModal();
  }
  $('keyBtn').addEventListener('click', askKey);
  $('keyForm').addEventListener('submit', async (ev) => {
    ev.preventDefault();
    const k = $('keyIn').value.trim();
    const r = await fetch('api/key', { method: 'POST', headers: { 'X-Hop-Key': k } }).catch(() => null);
    if (r && r.ok) { store.set('hop_key', k); $('keyDlg').close(); showErr(''); }
    else { $('keyErr').hidden = false; }
  });

  // ---------- result ----------
  function showResult(r) {
    showErr('');
    const box = $('result');
    $('code').textContent = r.code;
    $('short').textContent = r.url.replace(/^https?:\/\//, '');
    $('short').href = r.url;
    const when = new Date(r.expires * 1000).toLocaleString(undefined,
      { weekday: 'short', day: 'numeric', month: 'short', hour: '2-digit', minute: '2-digit' });
    $('exp').textContent = `Void after ${when}`;
    $('exp').dataset.kind = r.kind;
    $('qr').textContent = '';
    if (window.QRCode) new QRCode($('qr'), { text: r.url, width: 400, height: 400, correctLevel: QRCode.CorrectLevel.M });
    $('share').hidden = !navigator.share;
    $('share').onclick = () => navigator.share({ url: r.url }).catch(() => {});
    $('copy').onclick = async () => {
      try { await navigator.clipboard.writeText(r.url); $('copy').textContent = 'Copied'; }
      catch { $('copy').textContent = 'Copy blocked, long-press the link'; }
      setTimeout(() => { $('copy').textContent = 'Copy link'; }, 1800);
    };
    box.hidden = false; $('actions').hidden = false;
    box.style.animation = 'none'; void box.offsetWidth; box.style.animation = '';
    box.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
  }

  async function handle(resp) {
    let data = {};
    try { data = await resp.json(); } catch {}
    if (resp.status === 403 && cfg.needKey) { askKey(); throw new Error('This server needs the upload key. Enter it, then try again.'); }
    if (!resp.ok) throw new Error(data.error || `Error ${resp.status}`);
    return data;
  }

  // ---------- link ----------
  $('linkForm').addEventListener('submit', async (ev) => {
    ev.preventDefault();
    const btn = ev.submitter; btn.disabled = true; showErr('');
    try {
      const r = await fetch('api/link', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json', ...headers() },
        body: JSON.stringify({ url: $('url').value.trim(), ttl: +$('ttl').value }),
      });
      showResult(await handle(r));
      $('url').value = '';
    } catch (e) { showErr(e.message); }
    btn.disabled = false;
  });

  // ---------- file ----------
  let picked = null;
  function ttlFor(bytes) {
    for (const [max, ttl] of Object.entries(cfg.fileTtls).sort((a, b) => a[0] - b[0])) if (bytes <= +max) return ttl;
    return 0;
  }
  function pick(f) {
    picked = f || null;
    $('dropText').textContent = f ? f.name : 'Drop a file here, or choose one';
    if (!f) { $('dropHint').textContent = cfg.fileMax ? `Up to ${size(cfg.fileMax)}. Smaller files are kept longer.` : ''; return; }
    if (cfg.fileMax && f.size > cfg.fileMax) { $('dropHint').textContent = `${size(f.size)} is over the ${size(cfg.fileMax)} limit. Choose a smaller file.`; return; }
    $('dropHint').textContent = `${size(f.size)}, kept for ${dur(ttlFor(f.size))}`;
  }
  $('file').addEventListener('change', () => pick($('file').files[0]));
  const drop = $('drop');
  ['dragenter', 'dragover'].forEach((t) => drop.addEventListener(t, (e) => { e.preventDefault(); drop.classList.add('over'); }));
  ['dragleave', 'drop'].forEach((t) => drop.addEventListener(t, () => drop.classList.remove('over')));
  drop.addEventListener('drop', (e) => { e.preventDefault(); if (e.dataTransfer.files[0]) { tab('file'); pick(e.dataTransfer.files[0]); } });
  // dropping anywhere on the page works too
  document.addEventListener('dragover', (e) => e.preventDefault());
  document.addEventListener('drop', (e) => { e.preventDefault(); if (e.dataTransfer.files[0]) { tab('file'); pick(e.dataTransfer.files[0]); } });

  $('fileForm').addEventListener('submit', (ev) => {
    ev.preventDefault();
    if (!picked) { showErr('Choose a file to upload first.'); return; }
    if (cfg.fileMax && picked.size > cfg.fileMax) { showErr('That file is over the size limit.'); return; }
    const btn = ev.submitter; btn.disabled = true; showErr('');
    const fd = new FormData();
    fd.append('file', picked, picked.name);
    if ($('pass').value) fd.append('pass', $('pass').value);
    const xhr = new XMLHttpRequest();
    xhr.open('POST', 'api/file');
    for (const [k, v] of Object.entries(headers())) xhr.setRequestHeader(k, v);
    const prog = $('prog'); prog.hidden = false; prog.value = 0;
    xhr.upload.onprogress = (e) => { if (e.lengthComputable) prog.value = e.loaded / e.total; };
    xhr.onloadend = async () => {
      prog.hidden = true; btn.disabled = false;
      const resp = new Response(xhr.responseText || '{}', { status: xhr.status || 599 });
      try { showResult(await handle(resp)); pick(null); $('file').value = ''; $('pass').value = ''; }
      catch (e) { showErr(xhr.status ? e.message : 'The upload did not reach the server. Check the connection and try again.'); }
    };
    xhr.send(fd);
  });

  // ---------- boot ----------
  async function boot() {
    try { cfg = { ...cfg, ...(await (await fetch('api/config')).json()) }; } catch {}
    const sel = $('ttl'); sel.textContent = '';
    for (const t of cfg.linkTtls) { const o = new Option(dur(t), t); o.selected = t === cfg.linkTtlDefault; sel.add(o); }
    pick(null);
    $('keyBtn').hidden = !cfg.needKey;
    if (cfg.needKey && !store.get('hop_key')) askKey();

    // result handed over from the share target (/share redirects to /#r=… or /#e=…)
    const h = new URLSearchParams(location.hash.slice(1));
    if (h.get('r')) { try { const r = JSON.parse(h.get('r')); tab(r.kind); showResult(r); } catch {} }
    if (h.get('e')) { showErr(h.get('e')); if (cfg.needKey && h.get('e').includes('key')) askKey(); }
    if (location.hash) history.replaceState(null, '', location.pathname);
  }
  boot();

  // ---------- install ----------
  const standalone = () => matchMedia('(display-mode: standalone)').matches || navigator.standalone === true;
  const ios = /iphone|ipad|ipod/i.test(navigator.userAgent)
    || (navigator.platform === 'MacIntel' && navigator.maxTouchPoints > 1);
  const dismissed = () => +(store.get('hop_install_hidden') || 0) > Date.now();
  let deferred = null;

  function offer(text, withButton) {
    if (standalone() || dismissed()) return;
    $('installText').textContent = text;
    $('installBtn').hidden = !withButton;
    $('install').hidden = false;
  }
  window.addEventListener('beforeinstallprompt', (e) => {
    e.preventDefault();               // keep Chrome's mini-bar away; show our own offer instead
    deferred = e;
    offer('Install hop to share links and files to it from any app.', true);
  });
  $('installBtn').addEventListener('click', async () => {
    if (!deferred) return;
    deferred.prompt();
    await deferred.userChoice.catch(() => null);
    deferred = null;
    $('install').hidden = true;
  });
  $('installClose').addEventListener('click', () => {
    $('install').hidden = true;
    store.set('hop_install_hidden', String(Date.now() + 30 * 86400e3));   // ask again in a month
  });
  window.addEventListener('appinstalled', () => {
    deferred = null;
    $('installText').textContent = 'hop is installed. Share a link or a file to hop from any app.';
    $('installBtn').hidden = true;
    $('installClose').textContent = 'OK';
    $('install').hidden = false;
  });
  // iOS has no install prompt (and no share target), but hop still works from the home screen
  if (ios && !standalone()) offer('To keep hop on your home screen, tap Share, then Add to Home Screen.', false);

  // ---------- updates ----------
  if ('serviceWorker' in navigator) {
    const ready = (w) => {
      $('update').hidden = false;
      $('updateBtn').onclick = () => { $('updateBtn').disabled = true; w.postMessage('skipWaiting'); };
    };
    let reloading = false;
    navigator.serviceWorker.addEventListener('controllerchange', () => {
      if (reloading) return;
      reloading = true;
      location.reload();
    });
    navigator.serviceWorker.register('sw.js').then((reg) => {
      if (reg.waiting && navigator.serviceWorker.controller) ready(reg.waiting);
      reg.addEventListener('updatefound', () => {
        const w = reg.installing;
        if (!w) return;
        w.addEventListener('statechange', () => {
          // installed while a page is already controlled = an update, not the first install
          if (w.state === 'installed' && navigator.serviceWorker.controller) ready(w);
        });
      });
      // look for a new version when the app comes back to the front, and every hour while open
      const check = () => reg.update().catch(() => {});
      document.addEventListener('visibilitychange', () => { if (document.visibilityState === 'visible') check(); });
      setInterval(check, 3600e3);
    }).catch(() => {});
  }
})();
