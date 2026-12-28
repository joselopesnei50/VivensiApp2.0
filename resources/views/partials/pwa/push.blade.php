{{--
    Avisos no celular (Web Push).
    - Convite para ligar (aparece uma vez; "Agora não" esconde por 30 dias).
    - Linha "Avisos no celular" no menu do sininho, para ligar e desligar.
    - Ao abrir o painel, confirma o aparelho para quem está logado (aparelho compartilhado).
    No iPhone, só funciona com o app instalado na Tela de Início (iOS 16.4 ou mais novo).
--}}
@php $pushKey = config('webpush.public_key'); @endphp
@if($pushKey)
<div id="push-invite" class="pwa-install" role="dialog" aria-labelledby="push-invite-title" hidden>
    <button type="button" class="pwa-x" data-push-later aria-label="Fechar">&times;</button>
    <div class="pwa-top">
        <div class="push-bell" aria-hidden="true"><i class="fas fa-bell"></i></div>
        <div>
            <div class="pwa-title" id="push-invite-title">Receber avisos no celular?</div>
            <div class="pwa-sub">A Vivensi avisa quando o suporte responder, uma fatura vencer ou um prazo estiver chegando. Você pode desligar quando quiser.</div>
        </div>
    </div>
    <div class="pwa-actions">
        <button type="button" class="pwa-btn-ghost" data-push-later>Agora não</button>
        <button type="button" class="pwa-btn" data-push-enable>Ligar avisos</button>
    </div>
</div>

<style>
    .push-bell { width: 52px; height: 52px; border-radius: 14px; flex: none; display: flex; align-items: center; justify-content: center;
        background: #eef2ff; color: #4f46e5; font-size: 1.3rem; }
    [data-theme="dark"] .push-bell { background: #1e1b4b; color: #a5b4fc; }
    #push-row { display: none; align-items: center; gap: 12px; padding: 12px 20px; border-top: 1px solid rgba(255,255,255,0.06); cursor: default; }
    #push-row .ic { width: 32px; height: 32px; border-radius: 9px; background: rgba(129,140,248,.15); color: #a5b4fc; display: flex; align-items: center; justify-content: center; flex: none; }
    #push-row .tx { flex: 1; min-width: 0; }
    #push-row .t { color: #fff; font-size: .82rem; font-weight: 800; }
    #push-row .s { color: rgba(255,255,255,.5); font-size: .72rem; line-height: 1.35; }
    #push-row button { border: 0; border-radius: 999px; font-size: .74rem; font-weight: 800; padding: 7px 13px; flex: none; }
    #push-row button.on { background: #4f46e5; color: #fff; }
    #push-row button.off { background: rgba(255,255,255,.08); color: #e2e8f0; }
</style>

<script>
(function () {
    var KEY = @json($pushKey);
    var LATER = 'vivensi-push-later';
    var csrf = (document.querySelector('meta[name="csrf-token"]') || {}).content || '';
    var ua = navigator.userAgent || '';
    var isIOS = /iphone|ipad|ipod/i.test(ua) || (navigator.platform === 'MacIntel' && navigator.maxTouchPoints > 1);
    var standalone = window.matchMedia('(display-mode: standalone)').matches || window.navigator.standalone === true;
    var supported = 'serviceWorker' in navigator && 'PushManager' in window && 'Notification' in window;

    function u8(b64) {
        var pad = '='.repeat((4 - b64.length % 4) % 4);
        var raw = atob((b64 + pad).replace(/-/g, '+').replace(/_/g, '/'));
        var out = new Uint8Array(raw.length);
        for (var i = 0; i < raw.length; i++) out[i] = raw.charCodeAt(i);
        return out;
    }
    function sameKey(sub) {
        try {
            var k = sub.options && sub.options.applicationServerKey;
            if (!k) return true;
            var a = new Uint8Array(k), b = u8(KEY);
            if (a.length !== b.length) return false;
            for (var i = 0; i < a.length; i++) if (a[i] !== b[i]) return false;
            return true;
        } catch (e) { return true; }
    }
    function post(url, body) {
        return fetch(url, { method: 'POST', credentials: 'same-origin',
            headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': csrf, 'X-Requested-With': 'XMLHttpRequest' },
            body: JSON.stringify(body || {}) });
    }
    function encoding() {
        var list = (window.PushManager && PushManager.supportedContentEncodings) || ['aesgcm'];
        return list.indexOf('aes128gcm') >= 0 ? 'aes128gcm' : 'aesgcm';
    }
    function save(sub) {
        var j = sub.toJSON();
        return post(@json(route('push.subscribe', [], false)), { endpoint: j.endpoint, keys: j.keys, contentEncoding: encoding() });
    }
    function reg() { return navigator.serviceWorker.ready; }
    var SYNCED = @json(session()->has(\App\Http\Controllers\PushSubscriptionController::SESSION_KEY));
    function current() { return reg().then(function (r) { return r.pushManager.getSubscription(); }); }

    function subscribe() {
        return reg().then(function (r) {
            return r.pushManager.getSubscription().then(function (old) {
                if (old && sameKey(old)) return old;
                return (old ? old.unsubscribe() : Promise.resolve()).then(function () {
                    return r.pushManager.subscribe({ userVisibleOnly: true, applicationServerKey: u8(KEY) });
                });
            });
        });
    }

    function enable() {
        return Notification.requestPermission().then(function (p) {
            if (p !== 'granted') { render(); return false; }
            return subscribe().then(save).then(function (res) {
                if (!res.ok) throw new Error('save');
                post(@json(route('push.test', [], false)));
                render();
                return true;
            });
        }).catch(function () { render('erro'); return false; });
    }
    function disable() {
        return current().then(function (sub) {
            if (!sub) return;
            return post(@json(route('push.unsubscribe', [], false)), { endpoint: sub.endpoint }).then(function () { return sub.unsubscribe(); });
        }).then(function () { render(); });
    }

    // linha no menu do sininho
    function render(err) {
        var row = document.getElementById('push-row');
        if (!row) return;
        var s = row.querySelector('.s'), b = row.querySelector('button');
        if (!supported) {
            if (isIOS && !standalone) {
                row.style.display = 'flex'; b.hidden = true;
                s.textContent = 'No iPhone, instale o app (Compartilhar → Adicionar à Tela de Início) para receber avisos.';
            }
            return;
        }
        row.style.display = 'flex';
        if (Notification.permission === 'denied') {
            b.hidden = true;
            s.textContent = 'Bloqueados neste navegador. Libere as notificações da Vivensi nas configurações do site.';
            return;
        }
        current().then(function (sub) {
            var on = !!sub && Notification.permission === 'granted';
            b.hidden = false;
            b.className = on ? 'off' : 'on';
            b.textContent = on ? 'Desligar' : 'Ligar';
            s.textContent = err ? 'Não deu para ligar agora. Tente de novo.' : (on ? 'Ligados neste aparelho.' : 'Desligados neste aparelho.');
        });
    }

    // para a tela de Avisos poder ligar/desligar este aparelho
    window.VivensiPush = {
        supported: supported, isIOS: isIOS, standalone: standalone,
        enable: function () { return enable().then(function (r) { document.dispatchEvent(new Event('vivensi-push')); return r; }); },
        disable: function () { return disable().then(function () { document.dispatchEvent(new Event('vivensi-push')); }); },
        current: current,
    };

    document.addEventListener('DOMContentLoaded', function () {
        var row = document.getElementById('push-row');
        if (row) {
            row.addEventListener('click', function (e) { e.stopPropagation(); });
            row.querySelector('button').addEventListener('click', function (e) {
                e.stopPropagation();
                var btn = e.currentTarget; btn.disabled = true;
                (btn.classList.contains('off') ? disable() : enable()).finally(function () { btn.disabled = false; });
            });
        }
        render();
        if (!supported) return;

        // confirma o aparelho para quem está logado agora, uma vez a cada login.
        // Vale pela sessão do servidor (não pela do app): ao sair, o servidor
        // esquece o aparelho; ao entrar de novo, mesmo sem fechar o app, ele
        // volta a ser cadastrado para quem entrou.
        if (Notification.permission === 'granted') {
            if (SYNCED) return;
            current().then(function (sub) {
                if (!sub) return;
                (sameKey(sub) ? Promise.resolve(sub) : subscribe()).then(save);
            });
            return;
        }

        // convite: só se ainda não decidiu, não adiou e o convite de instalar não está na tela
        if (Notification.permission !== 'default') return;
        try { var until = parseInt(localStorage.getItem(LATER) || '0', 10); if (until && Date.now() < until) return; } catch (e) {}
        var box = document.getElementById('push-invite');
        var tries = 0;
        (function wait() {
            setTimeout(function () {
                var install = document.getElementById('pwa-install');
                var busy = document.querySelector('.modal.show, .shepherd-element, .offcanvas.show') || (install && !install.hidden);
                if (busy) { if (++tries < 12) wait(); return; }
                box.hidden = false;
            }, tries ? 5000 : 8000);
        })();
        box.querySelectorAll('[data-push-later]').forEach(function (b) {
            b.addEventListener('click', function () {
                box.hidden = true;
                try { localStorage.setItem(LATER, String(Date.now() + 30 * 24 * 3600 * 1000)); } catch (e) {}
            });
        });
        box.querySelector('[data-push-enable]').addEventListener('click', function () {
            box.hidden = true;
            enable();
        });
    });
})();
</script>
@endif
