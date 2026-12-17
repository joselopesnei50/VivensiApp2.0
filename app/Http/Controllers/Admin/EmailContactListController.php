<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\EmailContact;
use App\Models\EmailContactList;
use App\Services\EmailContactListImportService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

class EmailContactListController extends Controller
{
    /** Status de e-mail ruim: inválido na verificação ou bounce da AWS. */
    private const BAD_STATUSES = [EmailContact::STATUS_INVALID, EmailContact::STATUS_BOUNCED];

    public function index()
    {
        $lists = EmailContactList::where('tenant_id', auth()->user()->tenant_id)
            ->withCount(['contacts', 'activeContacts'])
            ->orderByDesc('updated_at')
            ->paginate(15);
        return view('admin.email_campaigns.lists.index', compact('lists'));
    }

    public function create()
    {
        return view('admin.email_campaigns.lists.create');
    }

    public function store(Request $request, EmailContactListImportService $importer)
    {
        $data = $request->validate([
            'name'             => ['required', 'string', 'max:150'],
            'description'      => ['nullable', 'string', 'max:1000'],
            'tags'             => ['nullable', 'string', 'max:500'],
            'opt_in_confirmed' => ['accepted'],
            'csv'              => ['nullable', 'file', 'max:10240', 'mimes:csv,txt'],
        ], [
            'opt_in_confirmed.accepted' => 'Você precisa confirmar o consentimento LGPD dos contatos antes de subir a lista.',
        ]);

        $list = EmailContactList::create([
            'tenant_id'           => auth()->user()->tenant_id,
            'name'                => $data['name'],
            'description'         => $data['description'] ?? null,
            'tags'                => $this->parseTags($data['tags'] ?? ''),
            'opt_in_confirmed'    => true,
            'opt_in_confirmed_at' => now(),
            'created_by'          => auth()->id(),
        ]);

        $importSummary = null;
        if ($request->hasFile('csv')) {
            $importSummary = $importer->importFromCsv($list, $request->file('csv'));
        }

        Log::info('EmailContactList criada', [
            'list_id'   => $list->id,
            'tenant_id' => $list->tenant_id,
            'user_id'   => auth()->id(),
            'imported'  => $importSummary['imported'] ?? 0,
        ]);

        return redirect()->route('admin.email_campaigns.lists.show', $list)
            ->with('success', $importSummary
                ? "Lista criada. Importados: {$importSummary['imported']} · Duplicados: {$importSummary['duplicates_in_list']} · Inválidos: {$importSummary['invalid_emails']} · Descadastros respeitados: " . ($importSummary['blocked_optout'] ?? 0)
                : 'Lista criada. Adicione contatos manualmente ou faça upload de CSV.');
    }

    public function show(EmailContactList $list, Request $request)
    {
        $this->authorizeSameTenant($list);
        $q = trim((string) $request->query('q', ''));

        $onlyBad = $request->query('filtro') === 'ruins';

        $contactsQuery = EmailContact::where('email_contact_list_id', $list->id);
        if ($onlyBad) {
            $contactsQuery->whereIn('status', self::BAD_STATUSES);
        }
        if ($q !== '') {
            $contactsQuery->where(function ($sub) use ($q) {
                $sub->where('email', 'like', "%{$q}%")
                    ->orWhere('name',  'like', "%{$q}%");
            });
        }
        $contacts = $contactsQuery->orderBy('email')->paginate(50)
            ->appends(array_filter(['q' => $q, 'filtro' => $onlyBad ? 'ruins' : null]));
        $stats = $list->stats();
        $badCount = $stats['invalid'] + $stats['bounced'];

        return view('admin.email_campaigns.lists.show', compact('list', 'contacts', 'stats', 'q', 'onlyBad', 'badCount'));
    }

    /**
     * "Verificar lista": roda em segundo plano. Básica sempre (gratuita);
     * aprofundada pela AWS só quando marcada (US$ 0,01 por e-mail).
     */
    public function verify(Request $request, EmailContactList $list)
    {
        $this->authorizeSameTenant($list);
        $deep = $request->boolean('deep');

        if ($list->verification_status === 'running'
            && $list->verification_started_at
            && $list->verification_started_at->gt(now()->subMinutes(30))) {
            return back()->with('error', 'Esta lista já está sendo verificada. Atualize a página em alguns instantes.');
        }

        $toCheck = EmailContact::where('email_contact_list_id', $list->id)
            ->whereIn('status', [EmailContact::STATUS_ACTIVE, EmailContact::STATUS_INVALID])
            ->count();

        if ($toCheck === 0) {
            return back()->with('error', 'Não há contatos ativos para verificar.');
        }

        $list->forceFill([
            'verification_status'      => 'running',
            'verification_deep'        => $deep,
            'verification_summary'     => null,
            'verification_started_at'  => now(),
            'verification_finished_at' => null,
        ])->save();

        \App\Jobs\VerifyEmailContactListJob::dispatch($list->id, $deep);

        Log::info('EmailContactList: verificação iniciada', ['list_id' => $list->id, 'deep' => $deep, 'contacts' => $toCheck]);

        $cost = $deep ? ' Custo estimado na AWS: US$ ' . number_format($toCheck * 0.01, 2, ',', '.') . '.' : '';
        return back()->with('success', "Verificando {$toCheck} contato(s) em segundo plano.{$cost} Atualize a página para ver o resultado.");
    }

    public function importCsv(Request $request, EmailContactList $list, EmailContactListImportService $importer)
    {
        $this->authorizeSameTenant($list);
        $request->validate([
            'csv' => ['required', 'file', 'max:10240', 'mimes:csv,txt'],
        ]);

        $summary = $importer->importFromCsv($list, $request->file('csv'));

        return redirect()->route('admin.email_campaigns.lists.show', $list)
            ->with('success', "Importados: {$summary['imported']} · Duplicados: {$summary['duplicates_in_list']} · Inválidos: {$summary['invalid_emails']} · Descadastros respeitados: " . ($summary['blocked_optout'] ?? 0));
    }

    public function addContact(Request $request, EmailContactList $list)
    {
        $this->authorizeSameTenant($list);
        $data = $request->validate([
            'email' => ['required', 'email:rfc', 'max:255'],
            'name'  => ['nullable', 'string', 'max:200'],
        ]);

        $exists = EmailContact::where('email_contact_list_id', $list->id)
            ->where('email', mb_strtolower($data['email']))
            ->exists();
        if ($exists) {
            return back()->with('error', 'Este e-mail já está na lista.');
        }

        EmailContact::create([
            'email_contact_list_id' => $list->id,
            'tenant_id'             => $list->tenant_id,
            'email'                 => mb_strtolower($data['email']),
            'name'                  => $data['name'] ?? null,
            'status'                => EmailContact::STATUS_ACTIVE,
            'source'                => 'manual',
            'added_at'              => now(),
        ]);

        return back()->with('success', 'Contato adicionado.');
    }

    public function removeContact(EmailContactList $list, EmailContact $contact)
    {
        $this->authorizeSameTenant($list);
        if ($contact->email_contact_list_id !== $list->id) {
            abort(404);
        }

        // E-mail ruim (inválido na verificação ou bounce da AWS) é excluído de
        // verdade: não há opt-out a preservar, e o bounce continua bloqueado
        // pela EmailSuppression global, então nunca volta a receber.
        if (in_array($contact->status, self::BAD_STATUSES, true)) {
            $contact->delete();
            return back()->with('success', 'E-mail ruim excluído da lista.');
        }

        // P3 (2026-09-29) — LGPD art. 8/18: soft-mark 'unsubscribed' em vez
        // de delete. Preserva historico da opt-out e o safety net do
        // resolveRecipients passa a excluir esse email de futuras campanhas
        // do tenant (mesmo se estiver em outra lista).
        if ($contact->status !== EmailContact::STATUS_UNSUBSCRIBED) {
            $contact->update([
                'status'          => EmailContact::STATUS_UNSUBSCRIBED,
                'unsubscribed_at' => now(),
            ]);
        }

        return back()->with('success', 'Contato marcado como descadastrado (LGPD).');
    }

    /**
     * Exclui de uma vez os e-mails ruins da lista: inválidos na verificação e
     * bounces devolvidos pela AWS. Descadastrados ficam (registro LGPD).
     */
    public function purgeBad(EmailContactList $list)
    {
        $this->authorizeSameTenant($list);

        $deleted = EmailContact::where('email_contact_list_id', $list->id)
            ->whereIn('status', self::BAD_STATUSES)
            ->delete();

        return redirect()->route('admin.email_campaigns.lists.show', $list)
            ->with('success', $deleted > 0
                ? "{$deleted} e-mail(s) ruim(ns) excluído(s) da lista."
                : 'Não há e-mails ruins nesta lista.');
    }

    public function exportCsv(EmailContactList $list)
    {
        $this->authorizeSameTenant($list);

        $filename = 'lista_' . preg_replace('/[^a-z0-9]+/i', '_', mb_strtolower($list->name)) . '_' . now()->format('Y-m-d') . '.csv';
        $headers = [
            'Content-Type'        => 'text/csv; charset=UTF-8',
            'Content-Disposition' => "attachment; filename=\"{$filename}\"",
        ];

        $callback = function () use ($list) {
            $out = fopen('php://output', 'w');
            \App\Support\Csv::put($out, ['email', 'name', 'status', 'added_at']);
            EmailContact::where('email_contact_list_id', $list->id)
                ->orderBy('email')
                ->chunk(500, function ($chunk) use ($out) {
                    foreach ($chunk as $c) {
                        \App\Support\Csv::put($out, [$c->email, $c->name, $c->status, $c->added_at?->toIso8601String()]);
                    }
                });
            fclose($out);
        };

        return response()->stream($callback, 200, $headers);
    }

    public function destroy(EmailContactList $list)
    {
        $this->authorizeSameTenant($list);
        $list->delete(); // cascade nos contatos via FK
        return redirect()->route('admin.email_campaigns.lists.index')
            ->with('success', 'Lista removida.');
    }

    private function authorizeSameTenant(EmailContactList $list): void
    {
        if ((int) $list->tenant_id !== (int) auth()->user()->tenant_id) {
            abort(404);
        }
    }

    private function parseTags(string $raw): array
    {
        if (trim($raw) === '') return [];
        $tags = array_filter(array_map(
            fn ($t) => trim(mb_strtolower($t)),
            explode(',', $raw)
        ));
        return array_values(array_unique($tags));
    }
}
