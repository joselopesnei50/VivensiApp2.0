<!doctype html>
<html lang="pt-BR">
<head>
<meta charset="utf-8">
<title>Ata da Reunião de Estratégia nº {{ $numero }}</title>
<style>
    @page { margin: 36px 42px 50px; }
    body { font-family: DejaVu Sans, sans-serif; color: #1e293b; font-size: 10.5px; line-height: 1.5; }
    h1 { font-size: 19px; margin: 0 0 4px; color: #141240; }
    h2 { font-size: 12.5px; margin: 20px 0 8px; color: #141240; text-transform: uppercase; letter-spacing: 0.6px; border-bottom: 1.5px solid #c7d2fe; padding-bottom: 4px; }
    .muted { color: #64748b; }
    .box { background: #f5f3ff; border: 1px solid #ddd6fe; border-radius: 6px; padding: 9px 12px; }
    .fala { margin: 0 0 9px; }
    .nome { font-weight: bold; color: #141240; }
    .area { color: #64748b; font-size: 9.5px; }
    .pos { font-size: 9px; font-weight: bold; padding: 1px 6px; border-radius: 8px; }
    .pos-concorda { background: #ecfdf5; color: #047857; }
    .pos-discorda { background: #fef2f2; color: #b91c1c; }
    .pos-complementa { background: #eff6ff; color: #1d4ed8; }
    table.acoes { width: 100%; border-collapse: collapse; }
    table.acoes th { text-align: left; font-size: 9px; color: #64748b; text-transform: uppercase; border-bottom: 1px solid #e2e8f0; padding: 5px 6px; }
    table.acoes td { border-bottom: 1px solid #f1f5f9; padding: 7px 6px; vertical-align: top; }
    .footer { position: fixed; bottom: -30px; left: 0; right: 0; font-size: 8.5px; color: #94a3b8; text-align: center; }
</style>
</head>
<body>
    <div class="footer">Ata gerada pela Sala de Estratégia do Vivensi, com a inteligência da BruceIA · {{ $orgName }} · Apoio à decisão — não substitui aconselhamento profissional.</div>

    <table style="width: 100%; margin-bottom: 14px;">
        <tr>
            <td>
                <div class="muted" style="font-size: 9px; letter-spacing: 1px; text-transform: uppercase;">{{ $orgName }}</div>
                <h1>Ata da Reunião de Estratégia nº {{ $numero }}</h1>
                <div class="muted">{{ $data }} · {{ $gatilho }}</div>
            </td>
            <td style="text-align: right; vertical-align: top;">
                <img src="{{ public_path('img/novalogo.png') }}" style="height: 26px;">
            </td>
        </tr>
    </table>

    <div class="box">
        <span class="nome">Pauta:</span> {{ $pauta ?: 'Reunião geral — diagnóstico do momento.' }}
    </div>

    <p class="muted" style="margin: 8px 0 0;">
        Participantes: Bruce (Estrategista-Chefe), Olga (Financeiro), Maria (Inteligência), Time Vibra (Mobilização) e Sofia (Programas){{ count($conversa) ? ', com perguntas do gestor' : '' }}.
    </p>

    @if($sintese)
        <h2>Síntese e decisão</h2>
        <table style="width: 100%; border-collapse: collapse;">
            <tr>
                <td style="width: 40px; vertical-align: top; padding-top: 2px;">
                    <img src="{{ public_path('img/bruce/bruceia-icone-128.png') }}" style="width: 30px; height: 30px;">
                </td>
                <td>
                    <div class="box" style="background: #fff7ed; border-color: #fed7aa;">
                        <span class="nome">Bruce</span> <span class="area">· BruceIA</span><br>{{ $sintese }}
                    </div>
                </td>
            </tr>
        </table>
    @endif

    @if(count($acoes))
        <h2>Ações propostas</h2>
        <table class="acoes">
            <tr><th style="width: 4%;">#</th><th>Ação</th><th style="width: 13%;">Prazo</th><th style="width: 14%;">Área</th><th style="width: 22%;">Situação</th></tr>
            @foreach($acoes as $i => $a)
                <tr>
                    <td>{{ $i + 1 }}</td>
                    <td>
                        <strong>{{ $a['titulo'] }}</strong>
                        @if($a['descricao'])<div class="muted">{{ $a['descricao'] }}</div>@endif
                    </td>
                    <td>{{ $a['prazo'] ? $a['prazo'] . ' dias' : '—' }}</td>
                    <td>{{ $a['area'] ?? '—' }}</td>
                    <td>{{ $a['status'] }}</td>
                </tr>
            @endforeach
        </table>
    @endif

    <h2>Falas da equipe</h2>
    @foreach($falas as $f)
        <div class="fala">
            <span class="nome">{{ $f['nome'] }}</span> <span class="area">· {{ $f['area'] }}</span><br>
            {{ $f['texto'] }}
        </div>
    @endforeach

    @if(count($debate))
        <h2>Debate</h2>
        @foreach($debate as $d)
            <div class="fala">
                <span class="nome">{{ $d['nome'] }}</span>
                <span class="pos pos-{{ $d['posicao'] }}">{{ $d['rotulo'] }}</span><br>
                {{ $d['texto'] }}
            </div>
        @endforeach
    @endif

    @if(count($conversa))
        <h2>Perguntas e respostas</h2>
        @foreach($conversa as $c)
            <div class="fala" style="{{ $c['gestor'] ? 'color: #312e81;' : '' }}">
                <span class="nome">{{ $c['nome'] }}:</span> {{ $c['texto'] }}
            </div>
        @endforeach
    @endif

    <p class="muted" style="margin-top: 18px;">Reunião completa e decisões: {{ $url }}</p>
</body>
</html>
