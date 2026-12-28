{{--
    Despesas lançadas sem internet (ver public/js/despesas-offline.js).
    - Marca de quem é este aparelho (só o número da conta), para a tela
      "Sem conexão" saber de quem é a despesa guardada.
    - Com internet: aviso "despesa guardada sem internet · Completar e enviar".
    - No formulário de despesa: abre preenchido (?rascunho=ID) e, se a internet
      cair na hora de salvar, guarda no celular em vez de perder o lançamento.
    - Depois de salvar com sucesso, a despesa sai do celular.
--}}
@php
    $vvPodeDespesa = auth()->user()->tenant_id && auth()->user()->role !== 'super_admin'
        && \App\Support\TeamAccess::canSee('/transactions/create');
@endphp
<script src="{{ asset('js/despesas-offline.js') }}"></script>
@if($vvPodeDespesa)
<div id="rd-wait" style="display:none;position:fixed;left:12px;right:12px;bottom:calc(92px + env(safe-area-inset-bottom));z-index:10054;background:#fff;color:#0f172a;border:1px solid #e2e8f0;border-radius:18px;padding:12px 14px;align-items:center;gap:12px;box-shadow:0 16px 40px rgba(15,23,42,.25);max-width:520px;margin:0 auto">
    <div style="width:42px;height:42px;border-radius:12px;background:#ecfdf5;color:#059669;display:flex;align-items:center;justify-content:center;flex:none"><i class="fas fa-cloud-arrow-up"></i></div>
    <div style="flex:1;min-width:0"><b style="display:block;font-size:.9rem"></b><span style="font-size:.8rem;color:#64748b">Confira e salve para enviar.</span></div>
    <a href="#" style="background:#10b981;color:#fff;font-weight:800;font-size:.85rem;padding:9px 14px;border-radius:12px;text-decoration:none;flex:none">Completar</a>
</div>
<div id="rd-toast" style="display:none;position:fixed;left:50%;bottom:calc(170px + env(safe-area-inset-bottom));transform:translateX(-50%);z-index:10060;background:#0f172a;color:#fff;padding:12px 18px;border-radius:14px;font-size:.9rem;font-weight:600;box-shadow:0 12px 30px rgba(0,0,0,.3);max-width:calc(100vw - 32px);text-align:center"></div>
@endif
<script>
(function () {
    var USER = @json(auth()->id());
    try { localStorage.setItem('vv-user', JSON.stringify({ id: USER })); } catch (e) {}
    var R = window.VivensiRascunhos;
    if (!R || !('caches' in window) || !@json($vvPodeDespesa)) return;

    var OK_FLASH = @json(session()->has('success'));
    var q = new URLSearchParams(location.search), CREATE = location.pathname === '/transactions/create';
    function toast(msg) {
        var t = document.getElementById('rd-toast'); t.textContent = msg; t.style.display = 'block';
        clearTimeout(toast.t); toast.t = setTimeout(function () { t.style.display = 'none'; }, 6000);
    }

    // salvou com sucesso a despesa que veio do celular: tira do celular
    var enviando = null;
    try { enviando = sessionStorage.getItem('vv-rascunho-enviando'); } catch (e) {}
    if (enviando && !CREATE) {
        try { sessionStorage.removeItem('vv-rascunho-enviando'); } catch (e) {}
        if (OK_FLASH) R.remove(enviando);
    }

    // aviso de despesas guardadas (fora do formulário)
    if (!CREATE && navigator.onLine) {
        R.list(USER).then(function (l) {
            if (OK_FLASH && enviando) l = l.filter(function (r) { return r.id !== enviando; });
            if (!l.length) return;
            var bar = document.getElementById('rd-wait');
            bar.querySelector('b').textContent = l.length === 1 ? '1 despesa guardada sem internet' : l.length + ' despesas guardadas sem internet';
            bar.querySelector('a').href = '/transactions/create?rascunho=' + encodeURIComponent(l[0].id);
            bar.style.display = 'flex';
        }).catch(function () {});
    }
    if (!CREATE) return;

    var form = document.getElementById('transactionForm');
    if (!form) return;

    // 1) abriu uma despesa guardada: preenche o formulário
    var rid = q.get('rascunho');
    if (rid) {
        R.get(rid).then(function (r) {
            if (!r || r.meta.user !== USER) return;
            var f = r.meta.fields || {};
            if (f.type && typeof window.setType === 'function') window.setType(f.type);
            ['description', 'amount', 'date', 'category_id', 'project_id'].forEach(function (k) {
                var el = form.querySelector('[name="' + k + '"]');
                if (el && f[k] != null && f[k] !== '') { el.value = f[k]; el.dispatchEvent(new Event('change', { bubbles: true })); }
            });
            if (r.file) {
                var input = document.getElementById('attachment');
                if (input && input.dataset.camReady) input.dispatchEvent(new CustomEvent('vivensi:file', { detail: r.file }));
                else if (input) { try { var dt = new DataTransfer(); dt.items.add(r.file); input.files = dt.files; input.dispatchEvent(new Event('change', { bubbles: true })); } catch (e) {} }
            }
            form.dataset.rascunho = rid;
            toast('Despesa guardada sem internet. Confira e salve.');
        });
    }

    // 2) internet caiu na hora de salvar: guarda no celular
    form.addEventListener('submit', function (e) {
        if (navigator.onLine) {
            if (form.dataset.rascunho) { try { sessionStorage.setItem('vv-rascunho-enviando', form.dataset.rascunho); } catch (x) {} }
            return;
        }
        e.preventDefault(); e.stopImmediatePropagation();
        var val = function (k) { var el = form.querySelector('[name="' + k + '"]'); return el ? el.value : ''; };
        var input = document.getElementById('attachment');
        var file = input && input.files && input.files[0];
        var antigo = form.dataset.rascunho;
        R.save({ description: val('description'), amount: val('amount'), date: val('date'), type: val('type') || 'expense', category_id: val('category_id'), project_id: val('project_id') }, file)
            .then(function (novo) {
                if (antigo) R.remove(antigo);
                form.dataset.rascunho = novo;
                toast('Sem internet: a despesa ficou guardada neste celular. Quando a internet voltar, é só completar e salvar.');
            })
            .catch(function () { toast('Sem internet e não deu para guardar. Tente de novo.'); });
    }, true);
})();
</script>
