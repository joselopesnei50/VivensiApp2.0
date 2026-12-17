<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Jobs\Sdr\SdrDailyJob;
use App\Jobs\Sdr\SdrProposePlanJob;
use App\Models\Sdr\SdrAction;
use App\Models\Sdr\SdrPlan;
use App\Models\Sdr\SdrTarget;
use App\Models\SystemSetting;
use App\Services\Sdr\SdrAgent;
use App\Services\Sdr\SdrCrm;
use App\Services\Sdr\SdrPlanner;
use App\Services\Sdr\SdrResearcher;
use App\Services\Sdr\SdrSender;
use Illuminate\Http\Request;
use RuntimeException;

/**
 * Tela do agente SDR (super admin): plano da semana, abordagens para
 * aprovar, organizações encontradas e tudo o que o agente fez.
 */
class SdrController extends Controller
{
    public function index(Request $request, SdrSender $sender)
    {
        $tab = in_array($request->query('aba'), ['aprovar', 'organizacoes', 'atividade', 'plano'], true) ? $request->query('aba') : 'aprovar';
        $kind = array_key_exists((string) $request->query('tipo'), SdrTarget::KINDS) ? $request->query('tipo') : null;
        $status = array_key_exists((string) $request->query('status'), SdrTarget::STATUSES) ? $request->query('status') : null;

        $orgs = SdrTarget::query()
            ->when($kind, fn ($q) => $q->where('kind', $kind))
            ->when($status, fn ($q) => $q->where('status', $status))
            ->orderByDesc('id')->paginate(30)->withQueryString();

        $lastRun = SdrAction::where('type', 'relatorio')->latest('id')->first();
        $lastError = SdrAction::where('type', 'erro')->where('created_at', '>=', now()->subHours(12))->latest('id')->first();

        return view('admin.sdr.index', [
            'tab'      => $tab,
            'enabled'  => SdrAgent::enabled(),
            'busy'     => SdrAgent::busy(),
            'reportPhones' => array_map([\App\Services\Sdr\SdrNotifier::class, 'pretty'], \App\Services\Sdr\SdrNotifier::reportPhones()),
            'botOn'    => (bool) SystemSetting::getValue('bot_enabled', false) && SystemSetting::getValue('bot_instance_name'),
            'lastRun'  => $lastRun,
            'lastError' => $lastError,
            'plan'     => SdrPlan::current(),
            'approved' => SdrPlan::approved(),
            'queue'    => SdrTarget::where('status', 'preparado')->orderByRaw("CASE kind WHEN 'lead' THEN 0 WHEN 'orgao' THEN 1 ELSE 2 END")->orderByDesc('score')->limit(50)->get(),
            'ready'    => SdrTarget::where('status', 'aprovado')->orderByDesc('approved_at')->limit(50)->get(),
            'orgs'     => $orgs,
            'kind'     => $kind,
            'status'   => $status,
            'actions'  => SdrAction::orderByDesc('id')->limit(80)->get(),
            'counts'   => SdrTarget::selectRaw('status, count(*) as n')->groupBy('status')->pluck('n', 'status'),
            'canSend'  => $sender->enabled(),
            'week'     => [
                'encontradas' => SdrTarget::where('created_at', '>=', now()->startOfWeek())->count(),
                'abordadas'   => SdrTarget::where('sent_at', '>=', now()->startOfWeek())->count(),
                'responderam' => SdrTarget::where('status', 'respondeu')->where('updated_at', '>=', now()->startOfWeek())->count(),
            ],
        ]);
    }

    public function toggle(Request $request)
    {
        $on = $request->boolean('enabled');
        SystemSetting::setValue('sdr_enabled', $on ? '1' : '0', 'sdr');
        SdrAction::log('aprovacao', $on ? 'Agente ligado.' : 'Agente desligado.');
        if ($on) {
            SdrAgent::markBusy('rodada');
            SdrDailyJob::dispatch(true);
        }
        return back()->with('success', $on ? 'Agente ligado. Ele já começou: monta o plano da semana e sai pesquisando.' : 'Agente desligado.');
    }

    public function proposePlan(Request $request)
    {
        $data = $request->validate(['feedback' => 'required|string|min:3|max:1500'], [
            'feedback.required' => 'Escreva o que você quer mudar no plano.',
        ]);
        SdrAgent::markBusy('plano');
        SdrProposePlanJob::dispatch(trim($data['feedback']));
        SdrAction::log('plano', 'Ajuste pedido: ' . trim($data['feedback']));
        return redirect()->route('admin.sdr.index', ['aba' => 'plano']);
    }

    public function approvePlan(int $plan, SdrPlanner $planner)
    {
        $p = SdrPlan::where('status', 'proposto')->findOrFail($plan);
        $planner->approve($p, (int) auth()->id());
        return redirect()->route('admin.sdr.index', ['aba' => 'plano'])->with('success', 'Plano aprovado. O agente pesquisa com ele nos próximos dias úteis.');
    }

    public function runNow()
    {
        SdrAgent::markBusy('rodada');
        SdrDailyJob::dispatch(true);
        SdrAction::log('pesquisa', 'Rodada pedida agora pela tela.');
        return back();
    }

    /** Números que recebem os relatórios no WhatsApp. */
    public function settings(Request $request)
    {
        $data = $request->validate(['report_phones' => 'nullable|string|max:120']);
        $raw = trim((string) ($data['report_phones'] ?? ''));
        SystemSetting::setValue('sdr_report_phones', $raw, 'sdr');
        $phones = \App\Services\Sdr\SdrNotifier::reportPhones();
        if ($raw !== '' && !$phones) {
            return back()->with('error', 'Não reconheci o número. Use DDD + número, ex.: 16 95782-9177.');
        }
        return back()->with('success', 'Os relatórios vão para: ' . implode(', ', array_map([\App\Services\Sdr\SdrNotifier::class, 'pretty'], $phones)) . '.');
    }

    /** Para a tela saber quando o agente terminou (atualiza sozinha). */
    public function status()
    {
        return response()->json([
            'busy'    => SdrAgent::busy(),
            'waiting' => SdrTarget::where('status', 'preparado')->count(),
        ]);
    }

    /** Aprovar (com o texto editado). Por e-mail e com envio ligado, já envia. */
    public function approve(Request $request, int $target, SdrSender $sender)
    {
        $t = SdrTarget::whereIn('status', ['preparado', 'aprovado'])->findOrFail($target);
        $data = $request->validate([
            'approach_subject' => 'nullable|string|max:150',
            'approach_body'    => 'required|string|min:20|max:3000',
            'approach_channel' => 'required|in:email,whatsapp,ligacao',
            'email'            => 'nullable|email|max:191',
        ]);
        $t->update([
            'approach_subject' => $data['approach_subject'] ?? $t->approach_subject,
            'approach_body'    => str_replace("\r\n", "\n", $data['approach_body']),
            'approach_channel' => $data['approach_channel'],
            'email'            => $data['email'] ?? $t->email,
            'status'           => 'aprovado',
            'approved_by'      => auth()->id(),
            'approved_at'      => now(),
        ]);
        SdrAction::log('aprovacao', "Abordagem de {$t->name} aprovada.", $t->id);

        if ($t->approach_channel === 'email' && $sender->enabled()) {
            try {
                $sender->send($t, (int) auth()->id());
                return back()->with('success', "E-mail enviado para {$t->name}.");
            } catch (RuntimeException $e) {
                return back()->with('error', "Aprovada, mas não enviou: " . $e->getMessage());
            }
        }
        return back()->with('success', "Aprovada. Copie a mensagem em \"Prontas para enviar\" e marque quando enviar.");
    }

    public function markSent(int $target, SdrSender $sender)
    {
        $t = SdrTarget::whereIn('status', ['aprovado', 'preparado'])->findOrFail($target);
        $sender->markSent($t, (int) auth()->id(), 'Abordagem enviada à mão (' . ($t->approach_channel ?: 'e-mail') . ').');
        return back()->with('success', "{$t->name} marcada como abordada e levada ao funil de vendas.");
    }

    public function replied(int $target, SdrCrm $crm)
    {
        $t = SdrTarget::whereIn('status', ['enviado', 'aprovado'])->findOrFail($target);
        $t->update(['status' => 'respondeu']);
        $crm->attach($t, (int) auth()->id(), 'Respondeu à abordagem do agente SDR.');
        SdrAction::log('envio', "{$t->name} respondeu.", $t->id);
        return back()->with('success', "Ótimo! {$t->name} marcada como \"respondeu\". Siga a conversa pelo funil de vendas.");
    }

    public function discard(Request $request, int $target)
    {
        $t = SdrTarget::findOrFail($target);
        $reason = $request->validate(['reason' => 'nullable|string|max:120'])['reason'] ?? null;
        $t->update(['status' => 'descartado', 'discard_reason' => $reason ?: 'Descartada por você']);
        SdrAction::log('aprovacao', "{$t->name} descartada" . ($reason ? ": {$reason}" : '.'), $t->id);
        return back()->with('success', "{$t->name} descartada. O agente não volta a ela.");
    }

    public function rewrite(int $target, SdrResearcher $researcher)
    {
        $t = SdrTarget::whereIn('status', ['preparado', 'novo', 'aprovado'])->findOrFail($target);
        return $researcher->prepare($t, SdrPlan::approved() ?? SdrPlan::current())
            ? back()->with('success', "Mensagem nova escrita para {$t->name}.")
            : back()->with('error', 'Não deu para reescrever agora. Veja a atividade.');
    }
}
