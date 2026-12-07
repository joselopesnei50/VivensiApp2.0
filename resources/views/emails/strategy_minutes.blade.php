@extends('emails.layout')

@section('title', 'Ata da reunião de estratégia')

@section('content')
<tr>
    <td style="padding: 36px 40px 0;">
        <div style="display:inline-block;background:#eef2ff;color:#4338ca;font-size:0.7rem;font-weight:700;letter-spacing:.08em;text-transform:uppercase;padding:5px 14px;border-radius:20px;margin-bottom:16px;">
            Sala de Estratégia · {{ $ata['orgName'] }}
        </div>
        <h1 style="margin:0 0 8px;font-size:1.3rem;font-weight:800;color:#0f172a;line-height:1.3;">
            Ata da reunião nº {{ $ata['numero'] }}
        </h1>
        <p style="margin:0 0 18px;font-size:0.9rem;color:#64748b;line-height:1.6;">
            {{ $ata['data'] }} · {{ $ata['gatilho'] }}
        </p>

        <div style="background:#f5f3ff;border:1px solid #ddd6fe;border-radius:12px;padding:14px 16px;margin-bottom:18px;font-size:0.92rem;color:#1e293b;line-height:1.55;">
            <strong>Pauta:</strong> {{ $ata['pauta'] ?: 'Reunião geral — diagnóstico do momento.' }}
        </div>

        @if($ata['sintese'])
            <table role="presentation" cellpadding="0" cellspacing="0" style="margin:0 0 8px;">
                <tr>
                    <td style="vertical-align:middle;padding-right:10px;">
                        <img src="{{ asset('img/bruce/bruceia-icone-128.png') }}" alt="BruceIA" width="32" height="32" style="display:block;border-radius:9px;">
                    </td>
                    <td style="vertical-align:middle;font-size:0.8rem;font-weight:700;color:#c2410c;text-transform:uppercase;letter-spacing:.06em;">
                        O que o Bruce concluiu <span style="color:#94a3b8;font-weight:600;text-transform:none;letter-spacing:0;">· BruceIA</span>
                    </td>
                </tr>
            </table>
            <p style="margin:0 0 20px;font-size:0.95rem;color:#334155;line-height:1.65;">{{ $ata['sintese'] }}</p>
        @endif

        @if(count($ata['acoes']))
            <p style="margin:0 0 8px;font-size:0.8rem;font-weight:700;color:#4338ca;text-transform:uppercase;letter-spacing:.06em;">Ações propostas</p>
            <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="margin-bottom:22px;">
                @foreach($ata['acoes'] as $i => $a)
                    <tr>
                        <td style="padding:10px 12px;border:1px solid #e2e8f0;border-radius:10px;font-size:0.9rem;color:#1e293b;line-height:1.5;">
                            <strong>{{ $i + 1 }}. {{ $a['titulo'] }}</strong><br>
                            <span style="color:#64748b;font-size:0.82rem;">
                                {{ $a['prazo'] ? 'Prazo: ' . $a['prazo'] . ' dias · ' : '' }}{{ $a['status'] }}
                            </span>
                        </td>
                    </tr>
                    <tr><td style="height:8px;"></td></tr>
                @endforeach
            </table>
        @endif

        <p style="margin:0 0 22px;font-size:0.9rem;color:#475569;line-height:1.6;">
            A ata completa, com as falas da equipe e o debate, está no PDF anexo.
        </p>
        <a href="{{ $ata['url'] }}" style="display:inline-block;background:#4f46e5;color:#ffffff;text-decoration:none;font-weight:700;font-size:0.92rem;padding:13px 24px;border-radius:10px;">
            Abrir a reunião e decidir as ações
        </a>
        <p style="margin:24px 0 0;font-size:0.78rem;color:#94a3b8;line-height:1.5;">
            Você recebe esta ata porque está na lista de destinatários da Sala de Estratégia da sua organização no Vivensi. A Sala apoia a decisão e não substitui aconselhamento profissional.
        </p>
    </td>
</tr>
@endsection
