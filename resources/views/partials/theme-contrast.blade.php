{{--
    Proteção de leitura (tema claro e escuro).
    Muitas telas têm cores de texto fixas pensadas para um tema só: no tema
    escuro, título escuro sobre fundo escuro; em cartão branco, texto claro.
    Aqui, só o texto que ficou quase invisível contra o fundo que está atrás
    dele troca de cor: para a opção (clara ou escura) que mais contrasta.
    O que já se lê bem não é tocado. Ao trocar de tema, refaz tudo.
--}}
<script>
(function () {
    var MIN_SMALL = 2.2, MIN_BIG = 3; // abaixo disto o texto fica difícil de ler
    var LIGHT = { r: 241, g: 245, b: 249 }, LIGHT_S = '#f1f5f9';
    var DARK = { r: 30, g: 41, b: 59 }, DARK_S = '#1e293b';
    var SEL = 'h1,h2,h3,h4,h5,h6,p,span,label,div,td,th,small,strong,b,em,li,a,dt,dd,legend,figcaption';

    function parse(c) {
        var m = /rgba?\(([^)]+)\)/.exec(c || ''); if (!m) return null;
        var p = m[1].split(/[\s,\/]+/).filter(Boolean).map(Number);
        return { r: p[0], g: p[1], b: p[2], a: p.length > 3 ? p[3] : 1 };
    }
    function lum(c) {
        function f(v) { v /= 255; return v <= 0.03928 ? v / 12.92 : Math.pow((v + 0.055) / 1.055, 2.4); }
        return 0.2126 * f(c.r) + 0.7152 * f(c.g) + 0.0722 * f(c.b);
    }
    function ratio(a, b) { var x = lum(a), y = lum(b); return (Math.max(x, y) + 0.05) / (Math.min(x, y) + 0.05); }
    function bgOf(el) {
        for (var p = el; p && p.nodeType === 1; p = p.parentElement) {
            var cs = getComputedStyle(p);
            if (cs.backgroundImage && cs.backgroundImage !== 'none') return null; // degradê ou imagem: não dá para saber
            var c = parse(cs.backgroundColor);
            if (c && c.a > 0.5) return c;
        }
        return document.documentElement.getAttribute('data-theme') === 'dark' ? { r: 10, g: 15, b: 30 } : { r: 255, g: 255, b: 255 };
    }

    function reset() {
        document.querySelectorAll('[data-vv-c]').forEach(function (el) {
            el.style.removeProperty('color'); el.removeAttribute('data-vv-c');
        });
    }
    function fix() {
        var root = document.querySelector('.main-content');
        if (!root) return;
        root.querySelectorAll(SEL).forEach(function (el) {
            if (el.hasAttribute('data-vv-c')) return;
            var txt = '';
            for (var n = el.firstChild; n; n = n.nextSibling) if (n.nodeType === 3) txt += n.textContent;
            if (txt.trim().length < 2) return;
            var cs = getComputedStyle(el);
            if (cs.display === 'none' || cs.visibility === 'hidden') return;
            var fg = parse(cs.color); if (!fg || fg.a < 0.3) return;
            var bg = bgOf(el); if (!bg) return;
            var size = parseFloat(cs.fontSize) || 14;
            var big = size >= 18 || (size >= 14 && (+cs.fontWeight || 400) >= 700);
            if (ratio(fg, bg) >= (big ? MIN_BIG : MIN_SMALL)) return;
            var useLight = ratio(LIGHT, bg) >= ratio(DARK, bg);
            el.style.setProperty('color', useLight ? LIGHT_S : DARK_S, 'important');
            el.setAttribute('data-vv-c', '1');
        });
    }

    var t;
    function later(ms) { clearTimeout(t); t = setTimeout(fix, ms || 250); }
    function start() {
        fix();
        setTimeout(fix, 900); // conteúdo que chega depois
        var root = document.querySelector('.main-content');
        if (root && window.MutationObserver) new MutationObserver(function () { later(); }).observe(root, { childList: true, subtree: true });
        // trocou o tema: desfaz e refaz depois que as cores novas se aplicam
        if (window.MutationObserver) new MutationObserver(function () { reset(); later(60); })
            .observe(document.documentElement, { attributes: true, attributeFilter: ['data-theme'] });
        document.addEventListener('shown.bs.modal', function () { later(30); });
        document.addEventListener('shown.bs.tab', function () { later(30); });
    }
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', start); else start();
})();
</script>
