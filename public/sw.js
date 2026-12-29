/*
 * Service worker do app Vivensi (PWA).
 *
 * Regra de ouro: NUNCA guardar páginas (HTML) nem respostas com dados.
 * O sistema é multi-entidade: uma página guardada poderia mostrar dados de
 * uma entidade a quem entrar depois no mesmo aparelho. Por isso:
 *   - páginas: sempre da rede; sem conexão, mostra /offline.html;
 *   - só arquivos estáticos (CSS, JS, fontes, imagens do sistema) ficam
 *     guardados, e mesmo eles vêm primeiro da rede (versão sempre nova).
 */
const VERSION = 'v5';
const STATIC_CACHE = 'vivensi-static-' + VERSION;
const OFFLINE_URL = '/offline.html';
const PRECACHE = [OFFLINE_URL, '/js/despesas-offline.js', '/img/app/icon-192.png', '/img/favicon.png'];
const STATIC_PATHS = ['/css/', '/js/', '/fonts/', '/img/', '/vendor/', '/build/'];

self.addEventListener('install', (event) => {
  event.waitUntil(caches.open(STATIC_CACHE).then((c) => c.addAll(PRECACHE)).then(() => self.skipWaiting()));
});

self.addEventListener('activate', (event) => {
  event.waitUntil(
    caches.keys()
      .then((keys) => Promise.all(keys.filter((k) => k.startsWith('vivensi-') && k !== STATIC_CACHE).map((k) => caches.delete(k))))
      .then(() => self.clients.claim())
  );
});

// ── Compartilhar para a Vivensi (Android) ──────────────────────────────────
// O celular envia a foto ou o PDF para /compartilhar. Os arquivos ficam só
// neste aparelho (caixa "share-inbox", até 30 min) e a pessoa escolhe na
// tela seguinte onde eles entram. Nada vai para o servidor sem ela salvar.
const SHARE_CACHE = 'share-inbox';
async function receiveShare(req) {
  try {
    const fd = await req.formData();
    const files = fd.getAll('arquivos').filter((f) => f && typeof f === 'object' && f.size > 0).slice(0, 5);
    const c = await caches.open(SHARE_CACHE);
    for (const k of await c.keys()) await c.delete(k);
    const meta = { at: Date.now(), files: [] };
    for (let i = 0; i < files.length; i++) {
      const f = files[i];
      await c.put('/compartilhar/arquivo/' + i, new Response(f, { headers: { 'Content-Type': f.type || 'application/octet-stream' } }));
      meta.files.push({ name: f.name || ('arquivo-' + (i + 1)), type: f.type || '', size: f.size });
    }
    await c.put('/compartilhar/meta', new Response(JSON.stringify(meta), { headers: { 'Content-Type': 'application/json' } }));
    return Response.redirect('/compartilhar?recebido=' + files.length, 303);
  } catch (e) {
    return Response.redirect('/compartilhar?erro=1', 303);
  }
}

self.addEventListener('fetch', (event) => {
  const req = event.request;
  if (req.method === 'POST') {
    const u = new URL(req.url);
    if (u.origin === self.location.origin && u.pathname === '/compartilhar') event.respondWith(receiveShare(req));
    return;
  }
  if (req.method !== 'GET') return;
  const url = new URL(req.url);
  if (url.origin !== self.location.origin) return;

  // Páginas: rede sempre; sem conexão, a página offline (nada é guardado).
  if (req.mode === 'navigate') {
    event.respondWith(fetch(req).catch(() => caches.match(OFFLINE_URL)));
    return;
  }

  // Arquivos estáticos do sistema: rede primeiro, cópia guardada só se cair a conexão.
  if (STATIC_PATHS.some((p) => url.pathname.startsWith(p))) {
    event.respondWith(
      fetch(req)
        .then((res) => {
          if (res.ok && res.type === 'basic') {
            const copy = res.clone();
            caches.open(STATIC_CACHE).then((c) => c.put(req, copy));
          }
          return res;
        })
        .catch(() => caches.match(req))
    );
  }
  // Todo o resto (API, uploads, /storage, Livewire...) segue direto, sem passar por aqui.
});

// ── Avisos no celular (Web Push) ────────────────────────────────────────────
self.addEventListener('push', (event) => {
  let d = {};
  try { d = event.data ? event.data.json() : {}; } catch (e) { d = { title: 'Vivensi', body: event.data ? event.data.text() : '' }; }
  const title = d.title || 'Vivensi';
  event.waitUntil(self.registration.showNotification(title, {
    body: d.body || '',
    icon: d.icon || '/img/app/icon-192.png',
    badge: d.badge || '/img/app/badge-96.png',
    tag: d.tag || undefined,
    lang: 'pt-BR',
    data: { url: d.url || '/dashboard' },
  }).then(() => {
    // número de avisos não lidos no ícone (iPhone e app no computador)
    if (typeof d.unread === 'number' && self.navigator && self.navigator.setAppBadge) {
      return (d.unread > 0 ? self.navigator.setAppBadge(d.unread) : self.navigator.clearAppBadge()).catch(() => {});
    }
  }));
});

self.addEventListener('notificationclick', (event) => {
  event.notification.close();
  const path = (event.notification.data && event.notification.data.url) || '/dashboard';
  const target = new URL(path, self.location.origin);
  if (target.origin !== self.location.origin) return;
  event.waitUntil((async () => {
    const wins = await self.clients.matchAll({ type: 'window', includeUncontrolled: true });
    for (const w of wins) {
      if (new URL(w.url).origin === self.location.origin && 'focus' in w) {
        try { await w.navigate(target.href); } catch (e) {}
        return w.focus();
      }
    }
    return self.clients.openWindow(target.href);
  })());
});

