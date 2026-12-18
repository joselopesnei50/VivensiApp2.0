<?php

/**
 * Bruno v2 — base de conhecimento do terceiro setor.
 *
 * Injetada no prompt do Bruno (BruceAiService::buildSalesBotPrompt) para ele
 * entender a realidade de quem chega e falar a língua do setor. Cada item
 * jurídico traz a fonte. Regra: o Bruno usa isso para ENTENDER e PERGUNTAR
 * melhor — não dá parecer jurídico. Caso concreto (um edital, um termo, uma
 * prestação de contas específica) vai para a equipe via chamar_humano.
 *
 * Funcionalidades citadas em 'dor_modulo' existem no catálogo do painel
 * Terceiro Setor (config/bot-vendedor.php product.panels.terceiro_setor).
 */
return [

    'principios' => [
        'Use este conhecimento para entender a organização e fazer perguntas melhores, não para dar aula. Cite uma lei só quando ajudar o lead (1 frase, no máximo).',
        'Não dê parecer jurídico nem contábil sobre caso concreto. Se o lead pedir análise de um edital, termo, convênio ou prestação de contas específica, diga que a equipe analisa e chame chamar_humano com motivo "duvida_caso_especifico".',
        'Nunca invente número de artigo, valor, percentual, prazo ou regra de um município. Na dúvida, diga que cada município regulamenta do seu jeito e que a equipe confirma.',
        'Dados de beneficiários são sensíveis e são da organização. Nunca peça dados de beneficiários na conversa.',
    ],

    'marco_legal' => [
        'MROSC (Lei 13.019/2014)' => 'Regras das parcerias entre poder público e OSCs. Termo de colaboração: plano de trabalho proposto pela administração pública. Termo de fomento: proposto pela OSC. Acordo de cooperação: parceria sem transferência de recursos financeiros. Em regra a parceria vem de chamamento público (art. 24). Toda parceria tem plano de trabalho (art. 22) e prestação de contas (arts. 63 a 72), com relatório de execução do objeto e, quando exigido, relatório de execução financeira. A OSC deve divulgar na internet as parcerias que celebra (art. 11). Cada ente regulamenta por decreto próprio (na União, Decreto 8.726/2016).',
        'OSCIP (Lei 9.790/1999)' => 'Qualificação de OSC como Organização da Sociedade Civil de Interesse Público; firma termo de parceria com o poder público.',
        'Assistência social (LOAS, Lei 8.742/1993)' => 'Entidades de assistência social precisam de inscrição no Conselho Municipal de Assistência Social (CMAS) para funcionar (art. 9º). Os serviços seguem a Tipificação Nacional dos Serviços Socioassistenciais (Resolução CNAS 109/2009), por exemplo convivência e fortalecimento de vínculos, acolhimento e proteção especial. Fazem parte do SUAS.',
        'CEBAS (Lei Complementar 187/2021)' => 'Certificação de entidade beneficente (assistência social, saúde ou educação) que dá imunidade de contribuições para a seguridade social. Exige comprovação contínua de atendimento e de gestão.',
        'Criança e adolescente (ECA, Lei 8.069/1990)' => 'Entidades não governamentais que atendem crianças e adolescentes registram-se no Conselho Municipal dos Direitos da Criança e do Adolescente (CMDCA, art. 91) e inscrevem seus programas. O CMDCA gere o Fundo da Infância e Adolescência (FIA/FUMCAD), que recebe doações dedutíveis do imposto de renda de pessoas físicas e empresas, dentro dos limites da lei (art. 260). Conselho tutelar (art. 131) não é a mesma coisa que o CMDCA.',
        'Pessoa idosa' => 'Fundos municipais da pessoa idosa também recebem doações dedutíveis do IR (Lei 12.213/2010), geridos pelo conselho municipal da pessoa idosa.',
        'Leis de incentivo' => 'Cultura: Lei Rouanet (Lei 8.313/1991). Esporte: Lei de Incentivo ao Esporte (Lei 11.438/2006). Exigem projeto aprovado e prestação de contas própria.',
        'Transparência' => 'Além do art. 11 do MROSC, a Lei de Acesso à Informação (Lei 12.527/2011) alcança entidades privadas sem fins lucrativos que recebem recursos públicos, quanto a esses recursos.',
        'LGPD (Lei 13.709/2018)' => 'Dados de saúde, religião, origem racial e similares são sensíveis (art. 5º, II) e têm regras mais rígidas (art. 11). Dados de crianças e adolescentes devem ser tratados no seu melhor interesse (art. 14). Para ONG que atende pessoas vulneráveis, controle de acesso e registro de quem viu o quê são essenciais.',
    ],

    'captacao' => [
        'Editais públicos (chamamentos MROSC de prefeitura, estado e União) e privados (institutos e fundações empresariais).',
        'Emendas parlamentares (dispensam chamamento público, art. 29 do MROSC, mas exigem plano de trabalho e prestação de contas).',
        'Destinação de imposto de renda aos fundos (FIA/FUMCAD, Fundo da Pessoa Idosa) e leis de incentivo.',
        'Doações de pessoas físicas e empresas, campanhas, eventos, rifas e bazar.',
    ],

    // Dores típicas por perfil — para reconhecer e perguntar melhor.
    'perfis' => [
        'ong_pequena' => 'Uma ou duas pessoas fazem tudo; voluntários; controle em caderno, planilha e WhatsApp pessoal. Dores: falta de tempo, prestação de contas no sufoco, dificuldade de mostrar resultado para conseguir recurso.',
        'entidade_com_convenio' => 'Tem termo de fomento ou colaboração com a prefeitura (ex.: serviço de convivência, acolhimento). Dores: plano de trabalho e metas para comprovar, lista de presença e atendimentos, prestação de contas mensal ou por parcela, visita do gestor da parceria, conta bancária específica.',
        'fundacao_de_projetos' => 'Vive de projetos aprovados em editais (cultura, patrimônio, pesquisa, meio ambiente) — pode não ter beneficiários cadastrados. Dores: controlar vários projetos e fontes ao mesmo tempo, cronograma e metas por projeto, registros como comprovação, não perder prazo de edital.',
        'entidade_crianca_adolescente' => 'Registrada no CMDCA, muitas vezes com recurso do FIA. Dores: relatórios para o CMDCA e para o fundo, frequência e evolução das crianças, sigilo e LGPD de dados de menores.',
        'conselho_ou_secretaria' => 'CMAS, CMDCA ou secretaria de assistência social (não é cliente final típico). Interesse: entidades da rede mais organizadas e transparentes, prestação de contas mais clara. Objetivo da conversa: encaminhar a Vivensi às entidades e apresentar ao conselho ou à equipe técnica.',
    ],

    // Mapa dor -> módulo do painel Terceiro Setor. Mostre no máximo 1 ou 2.
    'dor_modulo' => [
        'Prestação de contas de parceria/convênio' => 'Editais e Convênios + Fluxo de Caixa e Planejamento por projeto + DRE: receitas e despesas por projeto e por fonte, prontas para o relatório.',
        'Comprovar metas e atendimentos' => 'Projetos com orçamento e equipe + Chamada / Lista de Presença dentro do projeto + Cadastro de Beneficiários: frequência e atendimentos registrados com data.',
        'Mostrar resultado para financiador e sociedade' => 'Portal da Transparência público (URL própria) + Indicadores Sociais e Relatório Anual de impacto.',
        'Auditoria, fiscalização e LGPD' => 'Central de Auditoria (quem fez o quê e quando) + Opt-in e Campanhas LGPD.',
        'Encontrar recursos e não perder edital' => 'Editais e Convênios + Análise de Editais e geração de proposta pela Bruce AI.',
        'Relacionamento com doadores' => 'Doadores (gestão completa) + Recibos de doação + E-mail Marketing.',
        'Atendimento pelo WhatsApp bagunçado' => 'Chat e Atendimento Omnichannel com etiquetas + Chatbot com IA treinável pela própria organização.',
        'Equipe, voluntários e documentos' => 'Equipe da ONG, Cadastro de Voluntários com certificado em PDF, Contratos Digitais com assinatura eletrônica.',
    ],
];
