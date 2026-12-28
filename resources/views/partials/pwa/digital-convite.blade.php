{{--
    Convite de um toque, logo depois de entrar com a senha:
    "Entrar com a digital da próxima vez?"
    - Só aparece em aparelho com digital/rosto e que ainda não ativou.
    - "Agora não" (ou cancelar no celular) esconde por 30 dias.
    - Se o celular não aceitar, avisa numa frase e não volta mais neste aparelho.
    Usa o visual dos outros convites do app (.pwa-install).
--}}
@if(session()->pull('convite_digital'))
<div id="digital-convite" class="pwa-install" role="dialog" aria-labelledby="digital-convite-title" hidden>
    <button type="button" class="pwa-x" data-dc-later aria-label="Fechar">&times;</button>
    <div class="pwa-top">
        <div class="pwa-icon" style="display:flex;align-items:center;justify-content:center;background:rgba(109,40,217,.1);border-color:transparent;">
            <i class="fas fa-fingerprint" style="font-size:1.6rem;color:#6d28d9;"></i>
        </div>
        <div>
            <div class="pwa-title" id="digital-convite-title">Entrar com a digital da próxima vez?</div>
            <div class="pwa-sub" data-dc-sub>Sem digitar e-mail e senha. A digital fica só no seu celular.</div>
        </div>
    </div>
    <div class="pwa-actions" data-dc-actions>
        <button type="button" class="pwa-btn-ghost" data-dc-later>Agora não</button>
        <button type="button" class="pwa-btn" data-dc-ok>Ativar</button>
    </div>
</div>
<script src="{{ asset('js/biometria.js') }}?v={{ @filemtime(public_path('js/biometria.js')) }}"></script>
<script>
(function () {
    var KEY = 'vv-convite-digital';   // 'nunca' ou data (ms) até quando esconder
    var box = document.getElementById('digital-convite');
    if (!box || !window.VivensiBiometria || VivensiBiometria.ativadoAqui()) return;
    try {
        var v = localStorage.getItem(KEY);
        if (v === 'nunca' || (v && Date.now() < parseInt(v, 10))) return;
    } catch (e) {}

    var sub = box.querySelector('[data-dc-sub]'), acts = box.querySelector('[data-dc-actions]');
    function guarda(v) { try { localStorage.setItem(KEY, v); } catch (e) {} }
    function fecha() { box.hidden = true; }
    function depois() { guarda(String(Date.now() + 30 * 864e5)); fecha(); }
    function fim(titulo, txt, nunca) {
        box.querySelector('#digital-convite-title').textContent = titulo;
        sub.textContent = txt;
        acts.innerHTML = '<button type="button" class="pwa-btn" data-dc-close>Ok</button>';
        acts.querySelector('[data-dc-close]').onclick = fecha;
        if (nunca) guarda('nunca');
    }

    box.querySelectorAll('[data-dc-later]').forEach(function (b) { b.onclick = depois; });
    box.querySelector('[data-dc-ok]').onclick = function () {
        this.disabled = true;
        VivensiBiometria.ativar().then(function () {
            fim('Digital ativada', 'Na próxima vez, toque em "Entrar com digital ou rosto" na tela de entrada.');
            setTimeout(fecha, 4000);
        }).catch(function (e) {
            if (e.message === 'Cancelado.') return depois();
            if (e.message === 'Este aparelho já está ativado.') return fecha();
            fim('Digital não disponível', e.naoAceitou ? VivensiBiometria.NAO_ACEITOU : e.message, !!e.naoAceitou);
        });
    };

    // espera os outros convites (instalar, avisos) e janelas abertas saírem da frente
    VivensiBiometria.suportado().then(function (ok) {
        if (!ok) return;
        var tries = 0;
        (function show() {
            setTimeout(function () {
                var other = document.querySelector('#pwa-install:not([hidden]), #push-invite:not([hidden]), .modal.show, .shepherd-element, .offcanvas.show');
                // espera até uns 2 minutos (ex.: tour do painel)
                if (other) { if (++tries < 40) show(); return; }
                box.hidden = false;
            }, tries ? 3000 : 2500);
        })();
    });
})();
</script>
@endif
