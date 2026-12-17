<?php

namespace App\Services\Sdr;

use App\Models\RadarFinding;
use App\Models\SalesLead;
use App\Models\SalesStage;
use App\Models\Sdr\SdrAction;
use App\Models\Sdr\SdrPlan;
use App\Models\Sdr\SdrTarget;
use App\Models\Tenant;

/**
 * O estrategista: lê os números (funil, respostas, editais abertos, o que já
 * foi feito) e propõe o plano da semana — públicos, cidades, argumentos,
 * buscas e metas. O dono aprova ou pede ajuste.
 */
class SdrPlanner
{
    public function __construct(private SdrAi $ai) {}

    public function propose(?string $feedback = null): SdrPlan
    {
        $facts = $this->facts();
        $last = SdrPlan::orderByDesc('id')->first();
        $pitch = config('sdr.pitch');

        $system = <<<TXT
Você é o SDR estrategista da Vivensi, uma plataforma brasileira de gestão para o terceiro setor.
Seu trabalho: planejar a prospecção da semana para conseguir assinantes. Pense como um vendedor
experiente do terceiro setor: venda resolvendo a dor (recursos, editais, prestação de contas,
acompanhamento dos beneficiários). O objetivo de cada abordagem é ABRIR CONVERSA e mostrar valor
concreto; NÃO é agendar demonstração (a demonstração só acontece se a pessoa pedir).
Escreva curto e direto, como um quadro de plano, não como um relatório: frases curtas, sem rodeios.
Públicos possíveis: "ong" (ONGs, OSCs, associações, institutos — abordadas com um diagnóstico de
editais abertos que combinam com elas) e "orgao" (prefeituras, secretarias de assistência social,
CMDCAs e conselhos — um contrato pode trazer dezenas de OSCs parceiras).
Use só os fatos dados. Não invente números, clientes nem resultados.
TXT;
        $user = "FATOS DA VIVENSI\n" . json_encode($pitch, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT)
            . "\n\nNÚMEROS ATUAIS\n" . json_encode($facts, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT)
            . ($last ? "\n\nPLANO ANTERIOR (resumo)\n" . $last->summary : '')
            . ($feedback ? "\n\nAJUSTE PEDIDO PELO DONO (siga isto)\n" . $feedback : '')
            . <<<TXT


Monte o plano desta semana. JSON:
{"resumo": "UMA frase com a estratégia da semana, até 160 caracteres",
 "leitura": "o que os números mostram, UMA frase, até 180 caracteres",
 "publicos": [{"tipo": "ong|orgao", "descricao": "quem exatamente, até 90 caracteres", "por_que": "motivo, até 120 caracteres"}],
 "argumentos": {"ong": "o gancho para ONGs, até 160 caracteres", "orgao": "o gancho para órgãos públicos, até 160 caracteres", "lead": "como tratar quem já chegou, até 160 caracteres"},
 "buscas": [{"tipo": "ong|orgao", "termo": "o que buscar no Google, ex.: associação assistência social crianças", "local": "Cidade - UF"}],
 "metas": {"organizacoes": 0, "abordagens": 0, "respostas": 0, "conversas": 0},
 "ideias": ["até 3 ideias além da prospecção, cada uma até 120 caracteres"]}
De 4 a 8 buscas, priorizando o interior de São Paulo (Araraquara e região), onde a Vivensi tem relacionamento, sem se limitar a ela.
TXT;

        $raw = $this->ai->json($system, $user, (string) config('sdr.plan_model'), 180);
        $content = $this->normalize($raw);

        $auto = (bool) config('sdr.auto_approve_plan');
        SdrPlan::whereIn('status', $auto ? ['proposto', 'aprovado'] : ['proposto'])->update(['status' => 'substituido']);
        $plan = SdrPlan::create([
            'week_start' => now()->startOfWeek()->toDateString(),
            'status'     => $auto ? 'aprovado' : 'proposto',
            'summary'    => $content['resumo'],
            'content'    => $content + ['fatos' => $facts],
            'feedback'   => $feedback,
            'approved_at' => $auto ? now() : null,
        ]);
        SdrAction::log('plano', ($feedback ? 'Plano refeito com o seu ajuste: ' : 'Plano da semana em uso: ') . $content['resumo'], null, ['plan_id' => $plan->id]);
        return $plan;
    }

    public function approve(SdrPlan $plan, int $userId): void
    {
        SdrPlan::where('status', 'aprovado')->where('id', '!=', $plan->id)->update(['status' => 'substituido']);
        $plan->update(['status' => 'aprovado', 'approved_by' => $userId, 'approved_at' => now()]);
        SdrAction::log('aprovacao', 'Plano da semana aprovado.', null, ['plan_id' => $plan->id]);
    }

    public function normalize(array $r): array
    {
        $s = fn ($v, $n) => SdrAi::s($v, $n);
        $publicos = [];
        foreach (array_slice((array) ($r['publicos'] ?? []), 0, 4) as $p) {
            if (!is_array($p) || !in_array($p['tipo'] ?? '', ['ong', 'orgao'], true)) continue;
            $publicos[] = ['tipo' => $p['tipo'], 'descricao' => $s($p['descricao'] ?? '', 140), 'por_que' => $s($p['por_que'] ?? '', 180)];
        }
        $buscas = [];
        foreach (array_slice((array) ($r['buscas'] ?? []), 0, 8) as $b) {
            if (!is_array($b) || !in_array($b['tipo'] ?? '', ['ong', 'orgao'], true)) continue;
            $termo = $s($b['termo'] ?? '', 90);
            if ($termo === '') continue;
            $buscas[] = ['tipo' => $b['tipo'], 'termo' => $termo, 'local' => $s($b['local'] ?? '', 60)];
        }
        if (!$buscas) {
            throw new \RuntimeException('O plano veio sem buscas. Tente gerar de novo.');
        }
        $arg = (array) ($r['argumentos'] ?? []);
        $metas = (array) ($r['metas'] ?? []);
        return [
            'resumo'   => $s($r['resumo'] ?? '', 220) ?: 'Plano da semana.',
            'leitura'  => $s($r['leitura'] ?? '', 260),
            'publicos' => $publicos,
            'argumentos' => ['ong' => $s($arg['ong'] ?? '', 240), 'orgao' => $s($arg['orgao'] ?? '', 240), 'lead' => $s($arg['lead'] ?? '', 240)],
            'buscas'   => $buscas,
            'metas'    => array_map(fn ($k) => max(0, min(1000, (int) ($metas[$k] ?? 0))), ['organizacoes' => 'organizacoes', 'abordagens' => 'abordagens', 'respostas' => 'respostas', 'conversas' => 'conversas']),
            'ideias'   => array_values(array_filter(array_map(fn ($i) => $s($i, 180), array_slice((array) ($r['ideias'] ?? []), 0, 3)))),
        ];
    }

    /** Números agregados para o estrategista (sem dados pessoais). */
    public function facts(): array
    {
        $since = now()->subDays(30);
        $stages = SalesStage::orderBy('position')->get()->map(fn ($st) => [
            'etapa' => $st->name, 'contatos' => SalesLead::where('stage_id', $st->id)->count(),
        ])->all();
        $sdr = SdrTarget::where('created_at', '>=', $since)->get(['kind', 'status']);
        $byKind = [];
        foreach (array_keys(SdrTarget::KINDS) as $k) {
            $rows = $sdr->where('kind', $k);
            $byKind[$k] = [
                'encontradas' => $rows->count(),
                'abordadas'   => $rows->whereIn('status', ['enviado', 'respondeu'])->count(),
                'responderam' => $rows->where('status', 'respondeu')->count(),
            ];
        }
        $openEditais = RadarFinding::where('status', 'aprovado')
            ->where(fn ($q) => $q->whereNull('deadline')->orWhere('deadline', '>=', now()->toDateString()));
        $areas = (clone $openEditais)->limit(200)->pluck('areas')->flatten()->filter()->countBy()->sortDesc()->take(8)->keys()->all();

        return [
            'assinantes_ativos' => Tenant::withoutGlobalScopes()->where('subscription_status', 'active')->count(),
            'funil_de_vendas'   => $stages,
            'contatos_novos_30_dias' => SalesLead::where('created_at', '>=', $since)->count(),
            'prospeccao_30_dias' => $byKind,
            'editais_abertos'   => (clone $openEditais)->count(),
            'areas_dos_editais' => $areas,
        ];
    }
}
