<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Sala de Estratégia — feature flag
    |--------------------------------------------------------------------------
    | Quando true, habilita os comandos artisan e services da Sala de
    | Estratégia. Fase 1.3: sem rota web, sem view. Default false.
    */
    'enabled' => env('STRATEGY_ROOM_ENABLED', false),

    /*
    |--------------------------------------------------------------------------
    | Modelo DeepSeek por agente (otimização de custo)
    |--------------------------------------------------------------------------
    | Os 3 agentes "de dado" (Financeiro/Inteligência/Mobilização) rodam em
    | 'deepseek-v4-flash' por default — são analíticos mas relativamente
    | mecânicos (consultam tool, resumem em 3-4 frases). O Estrategista-Chefe
    | (moderador/síntese) fica em 'deepseek-v4-pro' pra manter profundidade
    | de raciocínio na síntese das 3 falas.
    |
    | Se um agente escorregar demais com -flash (alucinar handle, quebrar
    | JSON), promova só ele pra -pro editando .env:
    |
    |   STRATEGY_MODEL_FINANCEIRO=deepseek-v4-pro
    |
    | Depois: php artisan config:clear (necessário APENAS quando alterar o
    | .env — o cache do config normalmente já está limpo em prod).
    */
    /*
    |--------------------------------------------------------------------------
    | Rodada de debate
    |--------------------------------------------------------------------------
    | Depois das 4 falas, cada agente reage a uma colega (concorda, discorda
    | ou complementa) em 1-2 frases, antes do Bruce sintetizar. Custa 4
    | chamadas curtas (sem ferramentas) e cerca de 15-25 s a mais.
    */
    'debate_round' => (bool) env('STRATEGY_DEBATE_ROUND', true),

    /*
    |--------------------------------------------------------------------------
    | Ata por e-mail
    |--------------------------------------------------------------------------
    | Ao fim de cada reunião com síntese, envia a ata (resumo + PDF) para os
    | destinatários configurados na Sala (ou e-mail do relatório semanal /
    | administrador). Reunião mensal automática: 1ª segunda-feira do mês.
    */
    'ata_email' => (bool) env('STRATEGY_ATA_EMAIL', true),

    'models' => [
        'financeiro'   => env('STRATEGY_MODEL_FINANCEIRO',   'deepseek-v4-flash'),
        'inteligencia' => env('STRATEGY_MODEL_INTELIGENCIA', 'deepseek-v4-flash'),
        'mobilizacao'  => env('STRATEGY_MODEL_MOBILIZACAO',  'deepseek-v4-flash'),
        'programas'    => env('STRATEGY_MODEL_PROGRAMAS',    'deepseek-v4-flash'),
        'marketing'    => env('STRATEGY_MODEL_MARKETING',    'deepseek-v4-flash'),
        'atendimentos' => env('STRATEGY_MODEL_ATENDIMENTOS', 'deepseek-v4-flash'),
        'chefe'        => env('STRATEGY_MODEL_CHEFE',        'deepseek-v4-pro'),
    ],

    /*
    |--------------------------------------------------------------------------
    | Cota diária de debates por tenant (Fase 3)
    |--------------------------------------------------------------------------
    | Cada reunião faz cerca de 20 chamadas de API (falas com consultas, debate
    | e a síntese do Bruce, a única no modelo pro). O throttle de
    | rota (6/h) protege contra rajada; esta cota protege o custo diário.
    | 0 = sem limite.
    */
    'daily_quota' => (int) env('STRATEGY_ROOM_DAILY_QUOTA', 10),

    /*
    | Orientações da Noêmia por caso (cadastro do beneficiário), por organização
    | e por dia. 0 = sem limite.
    */
    'case_review_daily_quota' => (int) env('STRATEGY_CASE_REVIEW_DAILY_QUOTA', 40),

    /*
    |--------------------------------------------------------------------------
    | Trigger automático por queda de health score (Fase 3.1)
    |--------------------------------------------------------------------------
    | Comando strategy:auto-trigger (agendado diário 07:30) grava snapshots
    | de health dos projetos ativos e convoca reunião quando o overall_score
    | de algum projeto cai >= drop_threshold vs o snapshot anterior.
    |
    | Proteções de custo: cooldown por tenant + cap global diário de reuniões
    | automáticas + cota diária normal do tenant. Default OFF — ligar com
    | STRATEGY_ROOM_AUTO_TRIGGER=true no .env do VPS.
    */
    'auto_trigger'                  => env('STRATEGY_ROOM_AUTO_TRIGGER', false),
    'auto_trigger_drop_threshold'   => (int) env('STRATEGY_ROOM_AUTO_DROP_THRESHOLD', 10),
    'auto_trigger_cooldown_days'    => (int) env('STRATEGY_ROOM_AUTO_COOLDOWN_DAYS', 7),
    'auto_trigger_global_daily_cap' => (int) env('STRATEGY_ROOM_AUTO_GLOBAL_CAP', 20),

    /*
    |--------------------------------------------------------------------------
    | Trigger automático por doador recorrente em declínio
    |--------------------------------------------------------------------------
    | Comando strategy:donor-decline-trigger (agendado diário 07:45).
    | Doador recorrente = doou em >= recurring_min_months meses distintos nos
    | últimos 6 meses. Em declínio = sem nenhuma doação há decline_days dias
    | OU (ainda doando) tíquete médio dos últimos 60 dias caiu
    | >= ticket_drop_pct % vs a média do período anterior. Se o tenant tem
    | >= 1 doador nessas condições, convoca reunião
    | (trigger_type=auto_donor_decline).
    |
    | Compartilha o cap global diário e o cooldown do trigger de health.
    | Default OFF — ligar com STRATEGY_ROOM_AUTO_TRIGGER_DONOR=true no .env.
    | ticket_drop_pct=0 desliga só o critério de queda de tíquete.
    */
    'auto_trigger_donor'         => env('STRATEGY_ROOM_AUTO_TRIGGER_DONOR', false),
    'donor_recurring_min_months' => (int) env('STRATEGY_ROOM_DONOR_MIN_MONTHS', 3),
    'donor_decline_days'         => (int) env('STRATEGY_ROOM_DONOR_DECLINE_DAYS', 45),
    'donor_ticket_drop_pct'      => (int) env('STRATEGY_ROOM_DONOR_TICKET_DROP_PCT', 30),
];
