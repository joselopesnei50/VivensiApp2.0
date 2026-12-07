<?php

namespace App\Http\Controllers;

use App\Models\Attendance;
use App\Models\AttendanceComplement;
use App\Models\AttendanceReferral;
use App\Models\Beneficiary;
use App\Support\AtendimentoCatalogo;
use App\Support\AuditDownload;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/**
 * Atendimentos vinculados a beneficiarios (rota /ngo/beneficiaries/{id}/attendance/*
 * + /ngo/beneficiaries/attendances/export).
 *
 * Extraido de BeneficiaryController em 2026-07-18. Zero mudanca de logica:
 * mesmo padrao de tenant guard via `Beneficiary::where('tenant_id',...)`
 * + `->where('id', $id)->firstOrFail()` anti-IDOR.
 */
class BeneficiaryAttendanceController extends Controller
{
    public function exportAllAttendancesCsv(Request $request)
    {
        $tenantId = auth()->user()->tenant_id;

        $from = $request->get('from');
        $to = $request->get('to');
        $type = trim((string) $request->get('type', ''));
        $q = trim((string) $request->get('q', ''));
        $benefStatus = trim((string) $request->get('benef_status', ''));

        AuditDownload::log('Beneficiaries:Attendances:All', null, [
            'format' => 'csv',
            'from' => $from,
            'to' => $to,
            'type' => $type,
            'q' => $q,
            'benef_status' => $benefStatus,
        ]);

        $filename = 'atendimentos-ong-' . date('Y-m-d_His') . '.csv';

        return response()->streamDownload(function () use ($tenantId, $from, $to, $type, $q, $benefStatus) {
            $out = fopen('php://output', 'w');
            if ($out === false) return;

            fwrite($out, "\xEF\xBB\xBF");
            \App\Support\Csv::put($out, ['Beneficiário', 'Status', 'NIS', 'CPF', 'Data', 'Tipo', 'Descrição', 'Registrado por']);

            $baseQ = DB::table('attendances as a')
                ->join('beneficiaries as b', 'b.id', '=', 'a.beneficiary_id')
                ->leftJoin('users as u', 'u.id', '=', 'a.user_id')
                ->where('a.tenant_id', $tenantId)
                ->where('b.tenant_id', $tenantId)
                ->select([
                    'b.name as beneficiary_name',
                    'b.status as beneficiary_status',
                    'b.nis as beneficiary_nis',
                    'b.cpf as beneficiary_cpf',
                    'a.date',
                    'a.type',
                    'a.description',
                    DB::raw("COALESCE(u.name, 'Sistema') as user_name"),
                ])
                ->orderByDesc('a.date')
                ->orderByDesc('a.id');

            if (!empty($from)) $baseQ->whereDate('a.date', '>=', $from);
            if (!empty($to)) $baseQ->whereDate('a.date', '<=', $to);
            if ($type !== '') $baseQ->where('a.type', $type);
            if ($benefStatus !== '') $baseQ->where('b.status', $benefStatus);
            if ($q !== '') {
                $baseQ->where(function ($w) use ($q) {
                    $w->where('a.description', 'like', '%' . $q . '%')
                      ->orWhere('a.type', 'like', '%' . $q . '%')
                      ->orWhere('b.name', 'like', '%' . $q . '%');
                });
            }

            $baseQ->chunk(500, function ($rows) use ($out) {
                foreach ($rows as $r) {
                    \App\Support\Csv::put($out, [
                        $r->beneficiary_name,
                        $r->beneficiary_status,
                        $this->decryptPii($r->beneficiary_nis),
                        $this->decryptPii($r->beneficiary_cpf),
                        $r->date,
                        $r->type,
                        $r->description,
                        $r->user_name,
                    ]);
                }
            });

            fclose($out);
        }, $filename, [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }

    public function storeAttendance(Request $request, $id)
    {
        $tenantId = auth()->user()->tenant_id;

        // Ensure beneficiary belongs to current tenant (critical for multi-tenant safety)
        $beneficiary = Beneficiary::where('tenant_id', $tenantId)->where('id', $id)->firstOrFail();

        $destinos = array_keys(AtendimentoCatalogo::ENCAMINHAMENTOS);

        $validated = $request->validate([
            'date' => 'required|date',
            'type' => 'required|string|max:150',
            'description' => 'required|string|max:5000',
            'tipificacao_suas' => ['nullable', 'string', Rule::in(array_keys(AtendimentoCatalogo::tipificacoesPlanas()))],
            'gratuito' => 'nullable|boolean',
            'encaminhamentos' => 'nullable|array',
            'encaminhamentos.*' => ['string', Rule::in($destinos)],
            'encaminhamento_detalhe' => 'nullable|array',
            'encaminhamento_detalhe.*' => 'nullable|string|max:255',
        ], [
            'encaminhamentos.*.in' => 'Encaminhamento inválido.',
        ]);

        $escolhidos = array_values(array_unique($validated['encaminhamentos'] ?? []));
        $detalhes = $validated['encaminhamento_detalhe'] ?? [];

        if (in_array('outros', $escolhidos, true) && trim((string) ($detalhes['outros'] ?? '')) === '') {
            return back()->withInput()->withErrors([
                'encaminhamento_detalhe.outros' => 'Descreva para onde foi o encaminhamento em "Outros".',
            ]);
        }

        DB::transaction(function () use ($validated, $tenantId, $beneficiary, $escolhidos, $detalhes) {
            $attendance = new Attendance([
                'date' => $validated['date'],
                'type' => $validated['type'],
                'description' => $validated['description'],
                'tipificacao_suas' => $validated['tipificacao_suas'] ?? null,
                'gratuito' => (bool) ($validated['gratuito'] ?? false),
            ]);
            $attendance->tenant_id = $tenantId;
            $attendance->beneficiary_id = $beneficiary->id;
            $attendance->user_id = auth()->id();
            $attendance->save();

            foreach ($escolhidos as $destino) {
                $detalhe = trim((string) ($detalhes[$destino] ?? ''));
                AttendanceReferral::create([
                    'tenant_id' => $tenantId,
                    'beneficiary_id' => $beneficiary->id,
                    'attendance_id' => $attendance->id,
                    'destino' => $destino,
                    'detalhe' => $detalhe !== '' ? $detalhe : null,
                ]);
            }
        });

        return redirect()->back()->with('success', 'Atendimento registrado com sucesso!');
    }

    /**
     * A evolução não é editada: o que faltou entra como complemento, com autor
     * e data. A rota PUT antiga responde 405 (removida).
     */
    public function storeComplement(Request $request, $id, $attendanceId)
    {
        $tenantId = auth()->user()->tenant_id;
        $attendance = $this->findAttendance($tenantId, $id, $attendanceId);

        $validated = $request->validate([
            'text' => 'required|string|max:5000',
        ], [
            'text.required' => 'Escreva o complemento.',
        ]);

        AttendanceComplement::create([
            'tenant_id' => $tenantId,
            'attendance_id' => $attendance->id,
            'user_id' => auth()->id(),
            'text' => $validated['text'],
        ]);

        return redirect()->back()->with('success', 'Complemento registrado.');
    }

    /** Registra o retorno de um encaminhamento. Uma vez registrado, não muda. */
    public function storeReferralReturn(Request $request, $id, $referralId)
    {
        $tenantId = auth()->user()->tenant_id;
        $beneficiary = Beneficiary::where('tenant_id', $tenantId)->where('id', $id)->firstOrFail();

        $validated = $request->validate([
            'retorno_obs' => 'nullable|string|max:2000',
        ]);

        // Trava a linha: dois cliques ao mesmo tempo não gravam o retorno duas vezes.
        $registrado = DB::transaction(function () use ($tenantId, $beneficiary, $referralId, $validated) {
            $referral = AttendanceReferral::where('tenant_id', $tenantId)
                ->where('beneficiary_id', $beneficiary->id)
                ->where('id', $referralId)
                ->lockForUpdate()
                ->firstOrFail();

            if ($referral->retorno_em !== null) {
                return false;
            }

            $referral->retorno_em = now();
            $referral->retorno_obs = trim((string) ($validated['retorno_obs'] ?? '')) ?: null;
            $referral->retorno_user_id = auth()->id();
            $referral->save();

            return true;
        });

        return $registrado
            ? redirect()->back()->with('success', 'Retorno do encaminhamento registrado.')
            : redirect()->back()->with('error', 'O retorno deste encaminhamento já foi registrado.');
    }

    /**
     * Excluir uma evolução fica só com a administração da organização e exige
     * motivo, que vai para o log de auditoria junto com a cópia do registro.
     */
    public function destroyAttendance(Request $request, $id, $attendanceId)
    {
        abort_unless(self::canDeleteAttendances(auth()->user()), 403);

        $tenantId = auth()->user()->tenant_id;
        $attendance = $this->findAttendance($tenantId, $id, $attendanceId);

        $validated = $request->validate([
            'motivo' => 'required|string|min:10|max:500',
        ], [
            'motivo.required' => 'Informe o motivo da exclusão.',
            'motivo.min' => 'Descreva o motivo com pelo menos 10 caracteres.',
        ]);

        DB::transaction(function () use ($attendance, $validated) {
            $attendance->recordAudit('exclusao_motivo', null, [
                'motivo' => $validated['motivo'],
                'beneficiary_id' => $attendance->beneficiary_id,
                'date' => optional($attendance->date)->format('Y-m-d'),
                'type' => $attendance->type,
                'description' => $attendance->description,
                'complementos' => $attendance->complements()->pluck('text')->all(),
                'encaminhamentos' => $attendance->referrals()->pluck('destino')->all(),
            ]);
            $attendance->delete();
        });

        return redirect()->back()->with('success', 'Atendimento excluído. O registro e o motivo ficaram no log de auditoria.');
    }

    public static function canDeleteAttendances($user): bool
    {
        return $user !== null && in_array($user->role, ['ngo', 'manager', 'super_admin'], true);
    }

    private function findAttendance(int $tenantId, $beneficiaryId, $attendanceId): Attendance
    {
        $beneficiary = Beneficiary::where('tenant_id', $tenantId)->where('id', $beneficiaryId)->firstOrFail();

        return Attendance::where('tenant_id', $tenantId)
            ->where('beneficiary_id', $beneficiary->id)
            ->where('id', $attendanceId)
            ->firstOrFail();
    }

    public function exportAttendanceCsv(Request $request, $id)
    {
        $tenantId = auth()->user()->tenant_id;
        $beneficiary = Beneficiary::where('tenant_id', $tenantId)->where('id', $id)->firstOrFail();

        $from = $request->get('from');
        $to = $request->get('to');
        $type = trim((string) $request->get('type', ''));
        $q = trim((string) $request->get('q', ''));

        AuditDownload::log('Beneficiaries:Attendances', (int) $beneficiary->id, [
            'format' => 'csv',
            'from' => $from,
            'to' => $to,
            'type' => $type,
            'q' => $q,
        ]);

        $filename = 'atendimentos-' . Str::slug($beneficiary->name) . '-' . date('Y-m-d_His') . '.csv';

        return response()->streamDownload(function () use ($tenantId, $beneficiary, $from, $to, $type, $q) {
            $out = fopen('php://output', 'w');
            if ($out === false) return;

            fwrite($out, "\xEF\xBB\xBF");
            \App\Support\Csv::put($out, ['Data', 'Tipo', 'Tipificação SUAS', 'Descrição', 'Encaminhamentos', 'Complementos', 'Registrado por']);

            $baseQ = Attendance::where('tenant_id', $tenantId)
                ->where('beneficiary_id', $beneficiary->id)
                ->with(['user', 'referrals', 'complements.user']);

            if (!empty($from)) $baseQ->whereDate('date', '>=', $from);
            if (!empty($to)) $baseQ->whereDate('date', '<=', $to);
            if ($type !== '') $baseQ->where('type', $type);
            if ($q !== '') {
                $baseQ->where(function ($w) use ($q) {
                    $w->where('description', 'like', '%' . $q . '%')
                      ->orWhere('type', 'like', '%' . $q . '%');
                });
            }

            $baseQ->orderBy('date', 'desc')->orderBy('id', 'desc')->chunk(500, function ($rows) use ($out) {
                foreach ($rows as $a) {
                    \App\Support\Csv::put($out, [
                        optional($a->date)->format('Y-m-d'),
                        $a->type,
                        $a->tipificacaoLabel(),
                        $a->description,
                        $a->referrals->map(fn ($r) => $r->fullLabel() . ' (' . ($r->retorno_em ? 'retorno em ' . $r->retorno_em->format('d/m/Y') : 'aguardando retorno') . ')')->implode('; '),
                        $a->complements->map(fn ($c) => $c->created_at->format('d/m/Y H:i') . ' ' . ($c->user?->name ?? 'Sistema') . ': ' . $c->text)->implode(' | '),
                        $a->user?->name ?? 'Sistema',
                    ]);
                }
            });

            fclose($out);
        }, $filename, [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }

    public function printAttendance(Request $request, $id)
    {
        $tenantId = auth()->user()->tenant_id;
        $beneficiary = Beneficiary::where('tenant_id', $tenantId)->where('id', $id)->firstOrFail();

        $from = $request->get('from');
        $to = $request->get('to');
        $type = trim((string) $request->get('type', ''));
        $q = trim((string) $request->get('q', ''));

        $baseQ = Attendance::where('tenant_id', $tenantId)
            ->where('beneficiary_id', $beneficiary->id)
            ->with(['user', 'referrals', 'complements.user'])
            ->orderBy('date', 'desc')
            ->orderBy('id', 'desc');

        if (!empty($from)) $baseQ->whereDate('date', '>=', $from);
        if (!empty($to)) $baseQ->whereDate('date', '<=', $to);
        if ($type !== '') $baseQ->where('type', $type);
        if ($q !== '') {
            $baseQ->where(function ($w) use ($q) {
                $w->where('description', 'like', '%' . $q . '%')
                  ->orWhere('type', 'like', '%' . $q . '%');
            });
        }

        $attendances = $baseQ->get();

        $tenant = auth()->user()->tenant;
        $orgName = mb_strtoupper($tenant?->brand_name ?: ($tenant?->name ?? 'Organização Social'));
        $generatedAt = now()->format('d/m/Y H:i');

        return view('ngo.beneficiaries.attendance_print', compact(
            'beneficiary',
            'attendances',
            'orgName',
            'generatedAt',
            'from',
            'to',
            'type',
            'q'
        ));
    }

    /**
     * CPF/NIS vem cifrado do banco (query builder pula o accessor do model).
     * Fallback pro valor cru cobre linhas legadas ainda em plaintext.
     */
    private function decryptPii(?string $value): ?string
    {
        if ($value === null || $value === '') return $value;
        try { return Crypt::decryptString($value); } catch (DecryptException) { return $value; }
    }
}
