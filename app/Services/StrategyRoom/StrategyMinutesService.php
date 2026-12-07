<?php

namespace App\Services\StrategyRoom;

use App\Models\StrategyMessage;
use App\Models\StrategySession;
use App\Models\Tenant;
use App\Models\User;
use Barryvdh\DomPDF\Facade\Pdf;

/**
 * Ata da reunião da Sala de Estratégia: quem recebe, o conteúdo e o PDF.
 *
 * O mesmo conteúdo serve ao PDF anexo e ao corpo do e-mail.
 */
class StrategyMinutesService
{
    public const MAX_RECIPIENTS = 10;

    /**
     * Quem recebe a ata: a lista configurada na Sala; se vazia, o e-mail do
     * relatório semanal; se também vazio, o primeiro administrador.
     *
     * @return string[]
     */
    public function recipients(Tenant $tenant): array
    {
        $lista = self::cleanEmails((array) ($tenant->strategy_ata_emails ?? []));
        if ($lista) {
            return $lista;
        }

        if ($tenant->report_email && filter_var($tenant->report_email, FILTER_VALIDATE_EMAIL)) {
            return [mb_strtolower(trim($tenant->report_email))];
        }

        $admin = User::withoutGlobalScopes()
            ->where('tenant_id', $tenant->id)
            ->whereIn('role', ['ngo', 'manager', 'super_admin'])
            ->orderBy('id')
            ->first();

        return $admin && $admin->email ? [mb_strtolower($admin->email)] : [];
    }

    /**
     * Normaliza uma lista de e-mails (texto livre ou array): separa por
     * vírgula, ponto e vírgula ou linha, valida, tira repetidos.
     *
     * @return string[]
     */
    public static function cleanEmails(array|string $raw): array
    {
        $parts = is_array($raw) ? $raw : preg_split('/[\s,;]+/u', $raw);

        return collect($parts)
            ->map(fn ($e) => mb_strtolower(trim((string) $e)))
            ->filter(fn ($e) => $e !== '' && filter_var($e, FILTER_VALIDATE_EMAIL))
            ->unique()
            ->take(self::MAX_RECIPIENTS)
            ->values()
            ->all();
    }

    /** Dados da ata (PDF e e-mail). */
    public function data(StrategySession $session): array
    {
        $tenant   = Tenant::find((int) $session->tenant_id);
        $messages = StrategyMessage::withoutGlobalScopes()
            ->where('strategy_session_id', $session->id)
            ->orderBy('created_at')->orderBy('id')
            ->get();

        $firstQ = $messages->firstWhere('agent', 'gestor');
        $reuniao   = $firstQ ? $messages->filter(fn ($m) => $m->id < $firstQ->id) : $messages;
        $conversa  = $firstQ ? $messages->filter(fn ($m) => $m->id >= $firstQ->id) : collect();

        $falas = $reuniao->filter(fn ($m) => $m->agent !== 'estrategista_chefe' && !DebateReactionService::isReaction($m));
        $debate = $reuniao->filter(fn ($m) => DebateReactionService::isReaction($m));
        $sintese = $reuniao->firstWhere('agent', 'estrategista_chefe');

        $proposed = is_array($session->proposed_action) ? $session->proposed_action : [];
        $acoes = is_array($proposed['acoes'] ?? null) ? $proposed['acoes'] : [];
        if (!$acoes && !empty($proposed['titulo'])) {
            $acoes = [[
                'titulo' => $proposed['titulo'], 'descricao' => $proposed['descricao'] ?? '',
                'status' => $session->kanban_card_id ? 'aprovada' : 'proposta',
            ]];
        }

        $gatilho = match ($session->trigger_type) {
            'manual_ui'          => 'Convocada pelo painel',
            'mensal'             => 'Reunião mensal automática',
            'auto_health_drop'   => 'Automática · queda na nota de um projeto',
            'auto_donor_decline' => 'Automática · doadores em declínio',
            default              => 'Convocada pelo sistema',
        };

        $text = fn ($m) => trim(preg_replace('/`([^`]+)`/u', '$1', strip_tags(StrategyLabels::renderContent((string) $m->content))));

        return [
            'session'   => $session,
            'orgName'   => $tenant ? ($tenant->brand_name ?: $tenant->name) : 'Organização',
            'numero'    => $session->id,
            'data'      => $session->created_at?->timezone(config('app.timezone'))->format('d/m/Y \à\s H:i'),
            'gatilho'   => $gatilho,
            'pauta'     => $session->agenda,
            'falas'     => $falas->map(fn ($m) => ['nome' => StrategyLabels::persona($m->agent), 'area' => StrategyLabels::ROLES[$m->agent] ?? '', 'texto' => $text($m)])->values()->all(),
            'debate'    => $debate->map(function ($m) use ($text) {
                $f = (array) $m->facts_used;
                $pos = substr((string) collect($f)->first(fn ($x) => is_string($x) && str_starts_with($x, 'reacao:')), 7);
                return ['nome' => StrategyLabels::persona($m->agent), 'posicao' => $pos, 'rotulo' => StrategyLabels::reactionLabel($pos, (string) ($f[0] ?? '')), 'texto' => $text($m)];
            })->values()->all(),
            'sintese'   => $sintese ? $text($sintese) : null,
            'acoes'     => array_map(fn ($a) => [
                'titulo'    => (string) ($a['titulo'] ?? ''),
                'descricao' => (string) ($a['descricao'] ?? ''),
                'prazo'     => $a['prazo_dias'] ?? null,
                'area'      => !empty($a['area']) ? StrategyLabels::persona($a['area']) : null,
                'status'    => match ($a['status'] ?? 'proposta') {
                    'aprovada'   => 'Aprovada · tarefa no Kanban',
                    'descartada' => 'Descartada',
                    default      => 'Aguardando decisão',
                },
            ], $acoes),
            'conversa'  => $conversa->map(fn ($m) => [
                'nome'  => $m->agent === 'gestor' ? 'Pergunta do gestor' : StrategyLabels::persona($m->agent),
                'texto' => $text($m),
                'gestor' => $m->agent === 'gestor',
            ])->values()->all(),
            'url'       => route('strategy-room.show', $session->id),
        ];
    }

    /** PDF da ata (binário). */
    public function pdf(StrategySession $session): string
    {
        return Pdf::loadView('strategy-room.ata_pdf', $this->data($session))
            ->setPaper('a4')
            ->output();
    }

    public static function filename(StrategySession $session): string
    {
        return 'ata-reuniao-estrategia-' . $session->id . '-' . ($session->created_at?->format('Y-m-d') ?? 'data') . '.pdf';
    }
}
