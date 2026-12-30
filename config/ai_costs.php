<?php

/*
| Preços das IAs em dólar por 1 milhão de tokens. O custo é calculado e gravado
| no momento da chamada: mudar um preço aqui vale só para as próximas.
|
| DeepSeek: api-docs.deepseek.com/quick_start/pricing (conferido em 30/12/2026).
|   "peak" vale em dias úteis, 01h–04h e 06h–10h UTC (22h–01h e 03h–07h em Brasília).
| Gemini: tabela paga (padrão) do Google. Na faixa gratuita o custo real é zero.
*/
return [
    'prices' => [
        'deepseek-flash' => [
            'cached' => 0.003, 'input' => 0.15, 'output' => 0.60,
            'peak'   => ['cached' => 0.006, 'input' => 0.30, 'output' => 1.20],
        ],
        'deepseek-v4-pro' => [
            'cached' => 0.022, 'input' => 0.66, 'output' => 1.98,
            'peak'   => ['cached' => 0.044, 'input' => 1.32, 'output' => 3.96],
        ],
        'gemini-2.5-flash'      => ['cached' => 0.03, 'input' => 0.30, 'audio' => 1.00, 'output' => 2.50],
        'gemini-2.5-flash-lite' => ['cached' => 0.01, 'input' => 0.10, 'audio' => 0.30, 'output' => 0.40],
    ],

    // O Gemini desta plataforma usa a faixa gratuita do Google: conta as chamadas,
    // mas com custo zero. Dá para mudar na tela Custos de IA.
    'gemini_free' => true,

    // Horas UTC (início incluído, fim excluído), de segunda a sexta
    'deepseek_peak_utc' => [[1, 4], [6, 10]],

    // Avisa os super admins quando o saldo da DeepSeek ficar abaixo disso (US$)
    'low_balance_usd' => 2.0,

    'keep_days' => 400,
];
