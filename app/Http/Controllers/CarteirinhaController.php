<?php

namespace App\Http\Controllers;

use App\Models\ClassAttendance;
use App\Models\ClassSession;
use App\Models\Project;
use App\Models\ProjectClass;
use App\Models\ProjectClassEnrollment;
use App\Models\ProjectPerson;
use App\Support\CarteirinhaCode;
use Illuminate\Http\Request;

/**
 * Carteirinha com QR: imprimir as carteirinhas dos participantes e marcar
 * presença lendo a carteirinha com a câmera do celular da equipe.
 * Mesmas regras da chamada feita pela equipe (ClassSessionController).
 */
class CarteirinhaController extends Controller
{
    private const ROLES_READ  = ['manager', 'employee', 'super_admin', 'ngo', 'common'];
    private const ROLES_WRITE = ['manager', 'super_admin', 'ngo', 'common'];

    private function tenantId(): int
    {
        return (int) auth()->user()->tenant_id;
    }

    private function findProject(int $projectId): Project
    {
        return Project::where('id', $projectId)->where('tenant_id', $this->tenantId())->firstOrFail();
    }

    /** Folha para imprimir: todos os participantes ativos, de uma turma ou uma pessoa. */
    public function print(Request $request, int $projectId)
    {
        abort_unless(in_array(auth()->user()->role, self::ROLES_WRITE, true), 403);
        $project = $this->findProject($projectId);

        $turmas = ProjectClass::where('tenant_id', $this->tenantId())->where('project_id', $project->id)->orderBy('name')->get(['id', 'name']);
        $turmaId = (int) $request->query('turma', 0);
        $pessoaId = (int) $request->query('pessoa', 0);

        $q = ProjectPerson::withoutGlobalScopes()->where('tenant_id', $this->tenantId())->where('project_id', $project->id);
        if ($pessoaId) {
            $q->where('id', $pessoaId);
        } else {
            $q->where('enrollment_status', 'ativo');
            if ($turmaId && $turmas->contains('id', $turmaId)) {
                $q->whereIn('id', function ($sub) use ($turmaId) {
                    $sub->select('project_person_id')->from('project_class_enrollments')
                        ->where('tenant_id', $this->tenantId())
                        ->where('project_class_id', $turmaId)
                        ->where('status', ProjectClassEnrollment::STATUS_ATIVO);
                });
            }
        }
        $pessoas = $q->orderBy('name')->get(['id', 'tenant_id', 'name']);

        return view('carteirinhas.print', [
            'project'  => $project,
            'org'      => optional(auth()->user()->tenant)->name,
            'turmas'   => $turmas,
            'turmaId'  => $turmaId,
            'pessoaId' => $pessoaId,
            'cards'    => $pessoas->map(fn ($p) => ['nome' => $p->name, 'url' => CarteirinhaCode::url($p)])->values(),
        ]);
    }

    /** Quem abre o QR com a câmera comum: mostra a pessoa e as aulas de hoje do projeto. */
    public function open(string $code)
    {
        abort_unless(in_array(auth()->user()->role, self::ROLES_READ, true), 403);
        $person = CarteirinhaCode::person($code, $this->tenantId());
        if (!$person) {
            return response()->view('carteirinhas.open', ['person' => null], 404);
        }

        $project = Project::where('tenant_id', $this->tenantId())->find($person->project_id);
        $sessoes = ClassSession::where('tenant_id', $this->tenantId())
            ->where('project_id', $person->project_id)
            ->whereDate('date', today())
            ->orderBy('start_time')->get();
        $marcadas = ClassAttendance::where('project_person_id', $person->id)
            ->whereIn('class_session_id', $sessoes->pluck('id'))->pluck('status', 'class_session_id');

        return view('carteirinhas.open', [
            'person'   => $person,
            'project'  => $project,
            'code'     => CarteirinhaCode::make($person),
            'sessoes'  => $sessoes->map(fn ($s) => [
                'session' => $s,
                'naLista' => $s->rosterQuery()->where('id', $person->id)->exists(),
                'status'  => $marcadas[$s->id] ?? null,
            ]),
            'canWrite' => in_array(auth()->user()->role, self::ROLES_WRITE, true),
        ]);
    }

    /** Marca presença pela carteirinha lida (leitor da aula ou tela da carteirinha). */
    public function mark(Request $request, int $projectId, int $sessionId)
    {
        abort_unless(in_array(auth()->user()->role, self::ROLES_WRITE, true), 403);
        $project = $this->findProject($projectId);
        $session = ClassSession::where('id', $sessionId)->where('tenant_id', $this->tenantId())->firstOrFail();
        abort_if($session->project_id !== $project->id, 404);

        $request->validate(['codigo' => 'required|string|max:300']);
        $person = CarteirinhaCode::person($request->input('codigo'), $this->tenantId());

        $erro = null;
        if (!$person) {
            $erro = 'Carteirinha não reconhecida. Confira se é desta organização.';
        } elseif ((int) $person->project_id !== (int) $project->id) {
            $erro = $person->name . ' é de outro projeto.';
        } elseif (!$session->rosterQuery()->where('id', $person->id)->exists()) {
            $erro = $person->name . ' não está na lista desta aula.';
        }

        $ja = false;
        if (!$erro) {
            $atual = ClassAttendance::where('class_session_id', $session->id)->where('project_person_id', $person->id)->first();
            $ja = $atual && $atual->status === 'presente';
            if (!$ja) {
                ClassAttendance::updateOrCreate(
                    ['class_session_id' => $session->id, 'project_person_id' => $person->id],
                    [
                        'tenant_id'      => $this->tenantId(),
                        'status'         => 'presente',
                        'checked_in_via' => 'professor',
                        'justification'  => null,
                        'checked_in_at'  => now(),
                        'ip_hash'        => hash_hmac('sha256', (string) $request->ip(), (string) config('app.key')),
                    ]
                );
            }
        }

        if (!$request->expectsJson()) {
            return back()->with($erro ? 'error' : 'success', $erro ?: ($ja ? $person->name . ' já estava presente.' : 'Presença de ' . $person->name . ' marcada.'));
        }

        return response()->json([
            'ok'        => !$erro,
            'erro'      => $erro,
            'nome'      => $person && !$erro ? $person->name : null,
            'ja'        => $ja,
            'presentes' => ClassAttendance::where('class_session_id', $session->id)->where('status', 'presente')->count(),
        ], $erro ? 422 : 200);
    }
}
