{{-- Estilos dos gráficos do perfil (tela de Beneficiários e Relatório Anual). --}}
@once
<style>
    .pb-wrap{margin-bottom:18px}
    .pb-wrap>summary{list-style:none;cursor:pointer;display:flex;align-items:flex-start;justify-content:space-between;gap:12px}
    .pb-wrap>summary::-webkit-details-marker{display:none}
    .pb-wrap h4{margin:0;font-size:1.05rem;font-weight:800;color:var(--ds-text)}
    .pb-sub{color:var(--ds-text-muted);font-size:.82rem;margin-top:2px}
    .pb-actions{display:flex;align-items:center;gap:8px;flex-shrink:0}
    .pb-pdf{font-size:.78rem;font-weight:700;color:#4f46e5;background:rgba(79,70,229,.08);border:1px solid rgba(79,70,229,.25);border-radius:999px;padding:4px 12px;white-space:nowrap;cursor:pointer}
    .pb-pdf:hover{background:rgba(79,70,229,.14)}
    .pb-pdf:disabled{opacity:.7;cursor:wait}
    [data-theme="dark"] .pb-pdf{color:#a5b4fc;background:rgba(129,140,248,.12);border-color:rgba(129,140,248,.3)}
    .pb-toggle{font-size:.78rem;font-weight:700;color:var(--ds-text-muted);border:1px solid var(--ds-border);border-radius:999px;padding:4px 12px;white-space:nowrap}
    .pb-wrap:not([open]) .pb-toggle .pb-hide,.pb-wrap[open] .pb-toggle .pb-show{display:none}
    .pb-hi{display:grid;grid-template-columns:repeat(3,1fr);gap:12px;margin:14px 0}
    .pb-hic{border-radius:14px;padding:12px 14px;display:flex;align-items:center;gap:12px}
    .pb-hic b{font-size:1.5rem;font-weight:800;line-height:1}
    .pb-hic span{font-size:.8rem;color:var(--ds-text);line-height:1.25}
    .pb-grid{display:grid;grid-template-columns:1fr 1fr;gap:14px}
    .pb-card{background:var(--ds-surface);border:1px solid var(--ds-border-light, var(--ds-border));border-radius:16px;padding:16px 18px;min-width:0}
    .pb-card h5{margin:0 0 10px;font-size:.76rem;text-transform:uppercase;letter-spacing:.05em;color:var(--ds-text-muted);font-weight:800}
    .pb-row{display:flex;align-items:center;gap:18px}
    .pb-legs{flex:1;min-width:0}
    .pb-item{display:flex;align-items:center;gap:8px;font-size:.85rem;color:var(--ds-text);padding:4px 6px;margin:0 -6px;border-radius:8px;text-decoration:none}
    a.pb-item:hover{background:var(--vv-surface-soft)}
    .pb-dot{width:10px;height:10px;border-radius:3px;flex-shrink:0}
    .pb-lab{flex:1;min-width:0;overflow:hidden;text-overflow:ellipsis;white-space:nowrap}
    .pb-item strong{min-width:28px;text-align:right}
    .pb-pct{color:var(--ds-text-faint, var(--ds-text-muted));font-size:.78rem;width:36px;text-align:right}
    .pb-hl{width:150px;flex:none;overflow:hidden;text-overflow:ellipsis;white-space:nowrap}
    .pb-track{flex:1;height:12px;background:var(--vv-surface-soft);border-radius:6px;overflow:hidden;min-width:40px}
    .pb-track i{display:block;height:100%;border-radius:6px}
    .pb-vb{display:flex;align-items:flex-end;justify-content:space-between;gap:10px;height:170px;padding:0 4px}
    .pb-vcol{flex:1;display:flex;flex-direction:column;align-items:center;gap:6px;text-decoration:none;border-radius:8px;padding-top:4px}
    a.pb-vcol:hover .pb-vbar{filter:brightness(1.15)}
    .pb-vbar{width:100%;max-width:46px;min-height:3px;border-radius:8px 8px 3px 3px;background:linear-gradient(180deg,#6366f1,#4f46e5)}
    .pb-vv{font-size:.8rem;font-weight:800;color:var(--ds-text)}
    .pb-vp::before{content:"· "}
    .pb-vl{font-size:.76rem;color:var(--ds-text-muted)}
    .pb-note{font-size:.74rem;color:var(--ds-text-faint, var(--ds-text-muted));margin-top:8px}
    .pb-svgtxt{fill:var(--ds-text)}
    .pb-svgmut{fill:var(--ds-text-muted)}
    @media (max-width: 900px){.pb-grid,.pb-hi{grid-template-columns:1fr}.pb-hl{width:110px}}
    @media (max-width: 600px){.pb-row{flex-direction:column;align-items:stretch;gap:8px}.pb-row svg{align-self:center}.pb-vb{height:auto;min-height:190px;gap:6px;padding:0}.pb-vv{font-size:.72rem;text-align:center;line-height:1.25}.pb-vp{display:block}.pb-vp::before{content:none}.pb-wrap>summary{flex-wrap:wrap}}
</style>
@endonce
