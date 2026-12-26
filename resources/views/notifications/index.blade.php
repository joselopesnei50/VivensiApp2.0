@extends('layouts.app')

@section('content')
<div class="header-page" style="margin-bottom: 20px; display:flex; justify-content:space-between; align-items:center; gap: 15px; flex-wrap:wrap;">
    <div>
        <h2 style="margin: 0; color: #2c3e50;">Notificações</h2>
        <p style="color:#64748b; margin:6px 0 0 0;">
            Você tem <strong>{{ $unreadCount }}</strong> não lida(s).
        </p>
    </div>
    <form action="{{ route('notifications.read_all') }}" method="POST">
        @csrf
        <button type="submit" class="btn-outline" style="padding: 8px 12px; border-radius: 10px;">
            <i class="fas fa-check-double"></i> Marcar todas como lidas
        </button>
    </form>
</div>

@if(config('webpush.public_key'))
@php $cats = \App\Services\Push\PushCategories::forUser(auth()->user()); $prefs = auth()->user()->push_prefs ?? []; @endphp
<style>
    .pp-card { background: #fff; color: #0f172a; border: 1px solid #e2e8f0; border-radius: 20px; padding: 20px 22px; margin-bottom: 18px; }
    .pp-head { display: flex; align-items: center; gap: 14px; flex-wrap: wrap; }
    .pp-ic { width: 46px; height: 46px; border-radius: 14px; background: #eef2ff; color: #4f46e5; display: flex; align-items: center; justify-content: center; font-size: 1.2rem; flex: none; }
    .pp-head h3 { margin: 0; font-size: 1.05rem; font-weight: 800; color: #0f172a; }
    .pp-head p { margin: 2px 0 0; font-size: .85rem; color: #64748b; }
    .pp-dev { margin-left: auto; border: 0; border-radius: 999px; padding: 9px 16px; font-weight: 800; font-size: .82rem; background: #4f46e5; color: #fff; }
    .pp-dev.off { background: #f1f5f9; color: #334155; }
    .pp-list { margin-top: 16px; display: grid; grid-template-columns: repeat(auto-fill, minmax(260px, 1fr)); gap: 10px; }
    .pp-item { display: flex; align-items: center; gap: 12px; padding: 12px 14px; border-radius: 14px; border: 1px solid #e2e8f0; background: #f8fafc; cursor: pointer; }
    .pp-item b { display: block; font-size: .9rem; color: #0f172a; }
    .pp-item span { display: block; font-size: .78rem; color: #64748b; margin-top: 2px; line-height: 1.35; }
    .pp-item .tx { flex: 1; min-width: 0; }
    .pp-sw { position: relative; width: 44px; height: 26px; flex: none; }
    .pp-sw input { position: absolute; opacity: 0; inset: 0; margin: 0; cursor: pointer; }
    .pp-sw i { position: absolute; inset: 0; border-radius: 999px; background: #cbd5e1; transition: background .2s; pointer-events: none; }
    .pp-sw i::after { content: ''; position: absolute; top: 3px; left: 3px; width: 20px; height: 20px; border-radius: 50%; background: #fff; box-shadow: 0 1px 3px rgba(0,0,0,.25); transition: transform .2s; }
    .pp-sw input:checked + i { background: #22c55e; }
    .pp-sw input:checked + i::after { transform: translateX(18px); }
    .pp-note { margin: 12px 0 0; font-size: .78rem; color: #94a3b8; }
    .pp-saved { font-size: .78rem; color: #16a34a; font-weight: 700; margin-left: 8px; opacity: 0; transition: opacity .2s; }
    .pp-saved.show { opacity: 1; }
</style>
<div class="pp-card" id="pp-card">
    <div class="pp-head">
        <div class="pp-ic"><i class="fas fa-mobile-screen-button"></i></div>
        <div><h3>Avisos no celular <span class="pp-saved" id="pp-saved">Salvo</span></h3><p id="pp-device">Escolha o que chega no seu celular.</p></div>
        <button type="button" class="pp-dev" id="pp-dev" hidden>Ligar neste aparelho</button>
    </div>
    <div class="pp-list">
        @foreach($cats as $key => [$label, $desc])
            <label class="pp-item">
                <div class="tx"><b>{{ $label }}</b><span>{{ $desc }}</span></div>
                <span class="pp-sw"><input type="checkbox" data-cat="{{ $key }}" aria-label="{{ $label }}" {{ ($prefs[$key] ?? true) !== false ? 'checked' : '' }}><i></i></span>
            </label>
        @endforeach
    </div>
    <p class="pp-note">O sininho continua mostrando todos os avisos. Aqui você escolhe só o que chega no celular.</p>
</div>
<script>
document.addEventListener('DOMContentLoaded', function () {
    var csrf = (document.querySelector('meta[name="csrf-token"]') || {}).content || '';
    var saved = document.getElementById('pp-saved'), t;
    document.querySelectorAll('#pp-card input[data-cat]').forEach(function (cb) {
        cb.addEventListener('change', function () {
            fetch(@json(route('push.preferences', [], false)), { method: 'POST', credentials: 'same-origin',
                headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': csrf },
                body: JSON.stringify({ category: cb.dataset.cat, on: cb.checked }) })
            .then(function (r) { if (!r.ok) throw 0; saved.classList.add('show'); clearTimeout(t); t = setTimeout(function () { saved.classList.remove('show'); }, 1500); })
            .catch(function () { cb.checked = !cb.checked; alert('Não deu para salvar agora. Tente de novo.'); });
        });
    });
    var P = window.VivensiPush, dev = document.getElementById('pp-dev'), txt = document.getElementById('pp-device');
    function state() {
        if (!P || !P.supported) {
            txt.textContent = P && P.isIOS && !P.standalone
                ? 'No iPhone, instale o app (Compartilhar → Adicionar à Tela de Início) para receber avisos.'
                : 'Este navegador não recebe avisos. Use o app instalado ou o Chrome.';
            return;
        }
        if (Notification.permission === 'denied') { txt.textContent = 'Bloqueados neste navegador. Libere as notificações da Vivensi nas configurações do site.'; dev.hidden = true; return; }
        P.current().then(function (sub) {
            var on = !!sub && Notification.permission === 'granted';
            txt.textContent = on ? 'Ligados neste aparelho. Escolha abaixo o que chega.' : 'Desligados neste aparelho.';
            dev.hidden = false; dev.className = 'pp-dev' + (on ? ' off' : ''); dev.textContent = on ? 'Desligar neste aparelho' : 'Ligar neste aparelho';
        });
    }
    dev.addEventListener('click', function () {
        dev.disabled = true;
        (dev.classList.contains('off') ? P.disable() : P.enable()).finally(function () { dev.disabled = false; state(); });
    });
    document.addEventListener('vivensi-push', state);
    state();
});
</script>
@endif
<div class="vivensi-card" style="padding: 0; overflow: hidden;">
    <div style="max-height: 70vh; overflow:auto;">
        @forelse($notifications as $n)
            <div style="padding: 14px 16px; border-bottom: 1px solid #f1f5f9; background: {{ $n->read_at ? 'transparent' : '#f0f4ff' }};">
                <div style="display:flex; justify-content:space-between; align-items:flex-start; gap: 10px;">
                    <div style="flex: 1;">
                        <div style="font-weight: 700; color:#1e293b; margin-bottom: 4px;">{{ $n->title }}</div>
                        <div style="color:#64748b; font-size:0.9rem; line-height:1.4;">{{ $n->message }}</div>
                        <div style="color:#94a3b8; font-size:0.75rem; margin-top: 6px;">
                            {{ $n->created_at?->format('d/m/Y H:i') }}
                            @if($n->read_at) • Lida @endif
                        </div>
                    </div>

                    <div style="display:flex; gap: 8px; flex-wrap:wrap; justify-content:flex-end;">
                        @if(!$n->read_at)
                            <form action="{{ route('notifications.read', $n->id) }}" method="POST" style="display:inline;">
                                @csrf
                                <button type="submit" class="btn-outline" style="padding: 6px 10px; border-radius: 10px; font-size:0.85rem;">
                                    Marcar como lida
                                </button>
                            </form>
                        @endif

                        @if($n->link)
                            <a href="{{ $n->link }}" class="btn-outline" style="padding: 6px 10px; border-radius: 10px; font-size:0.85rem; text-decoration:none;">
                                Abrir
                            </a>
                        @endif
                    </div>
                </div>
            </div>
        @empty
            <div style="padding: 24px; text-align:center; color:#94a3b8;">
                Nenhuma notificação.
            </div>
        @endforelse
    </div>
</div>

<div style="margin-top: 15px;">
    {{ $notifications->links() }}
</div>
@endsection

