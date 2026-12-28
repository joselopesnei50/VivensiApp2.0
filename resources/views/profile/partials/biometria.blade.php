{{-- Entrar com digital ou rosto (WebAuthn). A digital nunca sai do aparelho. --}}
<div id="biometria" style="background: white; border-radius: 20px; padding: 28px 32px; border: 1px solid #e2e8f0; box-shadow: 0 2px 15px rgba(0,0,0,0.06); margin-top: 28px;">
    <div style="display:flex; align-items:center; gap:12px; flex-wrap:wrap; justify-content:space-between;">
        <div style="display:flex; align-items:center; gap:12px; min-width:0;">
            <div style="width:40px; height:40px; background:rgba(109,40,217,0.1); border-radius:12px; display:flex; align-items:center; justify-content:center; flex-shrink:0;">
                <i class="fas fa-fingerprint" style="color:#6d28d9; font-size:1.2rem;"></i>
            </div>
            <div style="min-width:0;">
                <h4 style="margin:0; font-weight:900; font-size:1rem; color:#1e293b;">Entrar com digital ou rosto</h4>
                <p style="margin:2px 0 0; font-size:0.82rem; color:#64748b;">Entre sem digitar a senha, usando o desbloqueio do seu celular ou computador. A digital e o rosto ficam só no aparelho.</p>
            </div>
        </div>
        <button type="button" id="bioAtivar" class="btn btn-sm" style="display:none; background:#6d28d9; color:#fff; font-weight:700; border-radius:10px; padding:8px 16px;">
            <i class="fas fa-plus me-1"></i> Ativar neste aparelho
        </button>
    </div>

    <div id="bioAviso" style="display:none; margin-top:14px; font-size:0.82rem; padding:10px 14px; border-radius:10px;"></div>
    <p id="bioSemSuporte" style="display:none; margin:14px 0 0; font-size:0.8rem; color:#94a3b8;">
        Este aparelho ou navegador não tem digital ou reconhecimento de rosto disponível. Abra a Vivensi no celular para ativar.
    </p>

    @if($passkeys->isNotEmpty())
    <div style="margin-top:18px; display:flex; flex-direction:column; gap:8px;">
        @foreach($passkeys as $pk)
        <div style="display:flex; align-items:center; gap:12px; padding:10px 14px; background:#f8fafc; border:1px solid #e2e8f0; border-radius:12px;">
            <i class="fas fa-mobile-screen" style="color:#64748b;"></i>
            <div style="flex:1; min-width:0;">
                <div style="font-size:0.85rem; font-weight:700; color:#1e293b;">{{ $pk->name ?: 'Aparelho' }}</div>
                <div style="font-size:0.72rem; color:#94a3b8;">
                    Ativado {{ $pk->created_at?->diffForHumans() }}
                    @if($pk->last_used_at) · última entrada {{ $pk->last_used_at->diffForHumans() }} @endif
                </div>
            </div>
            <form method="POST" action="{{ route('passkey.destroy', $pk->id) }}" onsubmit="return confirm('Remover este aparelho? Ele não vai mais entrar com digital ou rosto.');" style="margin:0;">
                @csrf @method('DELETE')
                <button type="submit" class="btn btn-sm btn-outline-danger" style="border-radius:8px;" title="Remover"><i class="fas fa-trash-can"></i><span class="d-none d-sm-inline ms-1">Remover</span></button>
            </form>
        </div>
        @endforeach
    </div>
    @endif
</div>

<script src="{{ asset('js/biometria.js') }}?v={{ @filemtime(public_path('js/biometria.js')) }}"></script>
<script>
(function () {
    var btn = document.getElementById('bioAtivar'), aviso = document.getElementById('bioAviso'), sem = document.getElementById('bioSemSuporte');
    var temAqui = @json($passkeys->isNotEmpty());
    if (!window.VivensiBiometria) return;
    // se não há nenhum aparelho cadastrado, a marca local não vale mais
    if (!temAqui) { try { localStorage.removeItem('vv-passkey'); } catch (e) {} }
    function mostra(txt, ok) {
        aviso.textContent = txt;
        aviso.style.display = 'block';
        aviso.style.background = ok ? '#ecfdf5' : '#fef2f2';
        aviso.style.color = ok ? '#065f46' : '#991b1b';
    }
    VivensiBiometria.suportado().then(function (ok) {
        if (!ok) { sem.style.display = 'block'; return; }
        btn.style.display = 'inline-flex';
        if (temAqui && VivensiBiometria.ativadoAqui()) btn.innerHTML = '<i class="fas fa-rotate me-1"></i> Ativar de novo neste aparelho';
        btn.addEventListener('click', function () {
            btn.disabled = true;
            aviso.style.display = 'none';
            VivensiBiometria.ativar().then(function () {
                mostra('Pronto! Na próxima vez, toque em "Entrar com digital ou rosto" na tela de entrada.', true);
                setTimeout(function () { location.reload(); }, 1800);
            }).catch(function (e) {
                btn.disabled = false;
                if (e.message !== 'Cancelado.') mostra(e.message, e.message === 'Este aparelho já está ativado.');
            });
        });
    });
})();
</script>
