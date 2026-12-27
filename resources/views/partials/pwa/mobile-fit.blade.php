{{--
    Ajuste para celular (tela de até 768 px). No computador não faz nada.
    Muitas telas foram desenhadas para o computador: no celular, a linha do
    título com os botões ou uma tabela ficava mais larga que a tela e o
    excesso era cortado. Aqui, só quando algo não cabe:
      - a linha que não cabe passa a quebrar (os botões descem);
      - a tabela que não cabe pode ser arrastada para o lado.
--}}
<style>
    .vv-tscroll { overflow-x: auto; -webkit-overflow-scrolling: touch; max-width: 100%; }
    .vv-tscroll > table { margin-bottom: 0; }
</style>
<script>
(function () {
    var MAX = 768;
    function scroller(el, stop) {
        for (var p = el.parentElement; p && p !== stop; p = p.parentElement) {
            var o = getComputedStyle(p).overflowX;
            if (o === 'auto' || o === 'scroll') return true;
        }
        return false;
    }
    function fit() {
        if (window.innerWidth > MAX) return;
        var main = document.querySelector('.main-content');
        if (!main) return;

        // 1) linhas que não cabem: deixa quebrar (de fora para dentro, até 3 passadas)
        for (var pass = 0; pass < 3; pass++) {
            var changed = false;
            main.querySelectorAll('*').forEach(function (el) {
                if (el.dataset.vvWrap || el.closest('table, .vv-tscroll, .modal, .offcanvas, .dropdown-menu')) return;
                var cs = getComputedStyle(el);
                if (!/flex/.test(cs.display) || cs.flexWrap !== 'nowrap' || !/^row/.test(cs.flexDirection)) return;
                if (cs.overflowX === 'auto' || cs.overflowX === 'scroll') return; // já rola de lado (abas, pílulas)
                if (el.children.length < 2) return;
                var parent = el.parentElement;
                var tooWide = parent && el.offsetWidth > parent.clientWidth + 2; // o próprio grupo é mais largo que o espaço
                if (el.scrollWidth <= el.clientWidth + 2 && !tooWide) return;
                el.style.flexWrap = 'wrap';
                if (tooWide) { el.style.maxWidth = '100%'; el.style.flexShrink = '1'; el.style.minWidth = '0'; }
                if (cs.rowGap === 'normal' || cs.rowGap === '0px') el.style.rowGap = '10px';
                el.dataset.vvWrap = '1';
                changed = true;
            });
            if (!changed) break;
        }

        // 2) tabelas que não cabem: arrastar para o lado
        main.querySelectorAll('table').forEach(function (t) {
            if (t.dataset.vvT || scroller(t, main)) return;
            var parent = t.parentElement;
            if (!parent || t.offsetWidth <= parent.clientWidth + 2) return;
            var box = document.createElement('div');
            box.className = 'vv-tscroll';
            parent.insertBefore(box, t);
            box.appendChild(t);
            t.dataset.vvT = '1';
        });
    }

    var timer;
    function later() { clearTimeout(timer); timer = setTimeout(fit, 250); }
    function start() {
        fit();
        setTimeout(fit, 900); // conteúdo que chega depois (gráficos, listas)
        var main = document.querySelector('.main-content');
        if (main && window.MutationObserver) new MutationObserver(later).observe(main, { childList: true, subtree: true });
        window.addEventListener('resize', later);
    }
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', start); else start();
})();
</script>
