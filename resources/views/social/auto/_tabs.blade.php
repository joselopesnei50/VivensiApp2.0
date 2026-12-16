{{--
    Posts com IA: as duas telas (posts automáticos e o antigo Social AI Hub)
    aparecem como abas de um lugar só, para quem usa as duas.
--}}
@php
    $u = auth()->user();
    $saTabs = $u && $u->tenant_id && $u->can('access-social-auto') && $u->can('access-social-ai')
        && \App\Support\TeamAccess::canSee(route('social.auto.index'));
@endphp
@if($saTabs)
<style>
    .sa-tabs{display:flex;gap:6px;flex-wrap:wrap;border-bottom:1px solid var(--ds-border,#e2e8f0);margin-bottom:22px}
    .sa-tabs a{display:inline-flex;align-items:center;gap:8px;padding:10px 16px;font-weight:700;font-size:.92rem;color:var(--ds-text-muted,#64748b);text-decoration:none;border-bottom:3px solid transparent;margin-bottom:-1px}
    .sa-tabs a:hover{color:var(--ds-text,#0f172a)}
    .sa-tabs a.on{color:#4338ca;border-bottom-color:#4f46e5}
    [data-theme="dark"] .sa-tabs:not(.light) a.on{color:#c7d2fe;border-bottom-color:#818cf8}
    .sa-tabs.light{border-bottom-color:#eaecf0}
    .sa-tabs.light a{color:#475569}.sa-tabs.light a:hover{color:#0f172a}
    .sa-tabs.light a.on{color:#4338ca;border-bottom-color:#4f46e5}
</style>
<nav class="sa-tabs {{ !empty($saTabsLight) ? 'light' : '' }}" aria-label="Posts com IA" @isset($saTabsStyle) style="{{ $saTabsStyle }}" @endisset>
    <a href="{{ route('social.auto.index') }}" class="{{ request()->routeIs('social.auto.*') ? 'on' : '' }}" @if(request()->routeIs('social.auto.*')) aria-current="page" @endif><i class="fas fa-robot"></i> Posts automáticos</a>
    <a href="{{ route('social-ai.index') }}" class="{{ request()->is('social-ai*') ? 'on' : '' }}" @if(request()->is('social-ai*')) aria-current="page" @endif><i class="fas fa-wand-magic-sparkles"></i> Criar com imagem de IA</a>
</nav>
@endif
