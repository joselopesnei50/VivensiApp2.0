<?php

/*
| Agente SDR da Vivensi (super admin). Liga/desliga pela tela
| (SystemSetting "sdr_enabled"); os limites abaixo seguram custo e volume.
*/
return [
    'model'      => env('SDR_MODEL', 'deepseek-v4-flash'),
    'plan_model' => env('SDR_PLAN_MODEL', 'deepseek-v4-pro'),

    // pesquisa diária
    'daily_searches'     => (int) env('SDR_DAILY_SEARCHES', 3),
    'results_per_search' => (int) env('SDR_RESULTS_PER_SEARCH', 10),
    'daily_new_targets'  => (int) env('SDR_DAILY_NEW_TARGETS', 15),
    'min_score'          => (int) env('SDR_MIN_SCORE', 60),
    'lead_window_days'   => 14,

    // Envio de e-mail: desligado até existir uma caixa só para prospecção.
    // Configure um mailer em config/mail.php (ex.: "prospeccao") e preencha:
    'mailer'       => env('SDR_MAILER'),
    'from_address' => env('SDR_FROM_ADDRESS'),
    'from_name'    => env('SDR_FROM_NAME', 'José Lopes Nei · Vivensi'),
    'daily_send_limit' => (int) env('SDR_DAILY_SEND_LIMIT', 25),

    'signature' => "José Lopes Nei\nFundador da Vivensi\nvivensi.app.br",
    'cta_url'   => 'https://vivensi.app.br/conversar?origem=sdr',

    // O que o agente sabe da Vivensi para argumentar (sem inventar nada além disso)
    'pitch' => [
        'produto' => 'Vivensi: plataforma de gestão para organizações do terceiro setor (ONGs, OSCs, associações, institutos).',
        'modulos' => 'cadastro e acompanhamento de beneficiários (o módulo mais usado), atendimentos e evolução com encaminhamentos, projetos com metas e linha do tempo, finanças e prestação de contas, radar de editais e chamamentos públicos, doadores, voluntários, WhatsApp e e-mail marketing, posts automáticos para redes sociais e uma Sala de Estratégia com agentes de IA.',
        'casos'   => 'O Coletivo Bases faz pela Vivensi a gestão de mais de 600 beneficiários nos projetos de cozinhas solidárias; a OSC Conjer, de mais de 400 beneficiários em vários projetos.',
        'oferta'  => 'R$ 349,90 por mês; plano anual com 2 meses de desconto; configuração gratuita em 2 encontros online; avaliação grátis de 30 dias com implantação assistida.',
        'orgaos'  => 'Para prefeituras, secretarias e conselhos: acompanhar em um só lugar as metas, os atendimentos e a prestação de contas das OSCs parceiras (MROSC, termos de colaboração e fomento), com dados de cada organização separados e seguros.',
    ],
];
