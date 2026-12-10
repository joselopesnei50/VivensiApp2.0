<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\EmailCampaign;
use App\Models\User;
use App\Services\BrevoService;
use App\Services\CampaignMail\OwnCampaignDispatcher;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class EmailCampaignController extends Controller
{
    /**
     * Lista todas as campanhas (o super admin vê as de todas as organizações).
     * Filtro: ?origem=vivensi | clientes, ou ?org=<tenant_id>.
     */
    public function index(Request $request)
    {
        $origem = $request->query('origem');
        $org    = (int) $request->query('org');

        $q = EmailCampaign::with(['creator', 'tenant:id,name'])->latest();
        if ($org > 0) {
            $q->where('tenant_id', $org);
        } elseif ($origem === 'vivensi') {
            $q->where(fn ($w) => $this->whereOwn($w));
        } elseif ($origem === 'clientes') {
            $q->where(fn ($w) => $this->whereClient($w));
        }
        $campaigns = $q->paginate(20)->withQueryString();

        // Organizações (clientes) que têm campanhas, para o filtro
        $orgs = \App\Models\Tenant::whereIn('id',
                EmailCampaign::query()->where(fn ($w) => $this->whereClient($w))->select('tenant_id')->distinct()
            )->orderBy('name')->get(['id', 'name']);

        $ownTenantId = $this->ownTenantId();

        return view('admin.email_campaigns.index', compact('campaigns', 'orgs', 'origem', 'org', 'ownTenantId'));
    }

    public function create()
    {
        // Listas salvas do tenant pra dropdown "Destinatarios"
        $contactLists = \App\Models\EmailContactList::where('tenant_id', auth()->user()->tenant_id)
            ->withCount('activeContacts')
            ->orderBy('name')
            ->get();
        return view('admin.email_campaigns.create', compact('contactLists'));
    }

    /**
     * Upload de imagem pra usar no HTML da campanha.
     * Devolve URL publica absoluta (Brevo precisa buscar a imagem por HTTP).
     * Aceita jpg/png/webp/gif, max 5MB. Isolado por tenant no path.
     */
    public function uploadImage(Request $request): \Illuminate\Http\JsonResponse
    {
        $user = $request->user();
        if (!$user || !$user->tenant_id) {
            return response()->json(['error' => 'Sessão sem tenant.'], 401);
        }

        $request->validate([
            // NAO usar mimes: — Excel/apps as vezes mandam mime errado.
            // extensions basta pra o filtro razoavel + finfo checa bytes reais depois.
            'image' => ['required', 'file', 'max:5120', 'mimes:jpg,jpeg,png,webp,gif'],
        ]);

        $file = $request->file('image');

        // Filename previsivel-mas-unico: {tenant}_{uniqid}.{ext}
        // Extensão pelo CONTEÚDO real do arquivo, nunca pelo nome enviado
        // (um PNG com HTML dentro, chamado x.html, viraria página no nosso domínio)
        $ext = \App\Support\SafeImageUpload::extension($file);
        if (! $ext) {
            return response()->json(['error' => 'Envie uma imagem JPG, PNG, WEBP ou GIF.'], 422);
        }
        $name = $user->tenant_id . '_' . uniqid() . '.' . $ext;
        $path = $file->storeAs('email_campaigns_uploads', $name, 'public');

        return response()->json([
            'url' => asset('storage/' . $path),
        ]);
    }

    public function store(Request $request)
    {
        $campaign = EmailCampaign::create($this->campaignAttributes($request) + [
            'created_by' => auth()->id(),
            'status'     => 'draft',
        ]);

        return redirect()->route('admin.email_campaigns.index')
            ->with('success', "Campanha \"{$campaign->name}\" criada como rascunho.");
    }

    /** Editar: só rascunho, ou campanha com erro que ainda não enviou nada. */
    public function edit(EmailCampaign $emailCampaign)
    {
        if ($blocked = $this->blockClientCampaign($emailCampaign)) {
            return $blocked;
        }

        if (!$this->isEditable($emailCampaign)) {
            return redirect()->route('admin.email_campaigns.show', $emailCampaign)
                ->with('error', 'Só é possível editar campanhas que ainda não foram enviadas. Use "Duplicar" para reaproveitar o conteúdo.');
        }

        $contactLists = \App\Models\EmailContactList::where('tenant_id', auth()->user()->tenant_id)
            ->withCount('activeContacts')
            ->orderBy('name')
            ->get();

        return view('admin.email_campaigns.create', [
            'contactLists' => $contactLists,
            'campaign'     => $emailCampaign,
        ]);
    }

    public function update(Request $request, EmailCampaign $emailCampaign)
    {
        if ($blocked = $this->blockClientCampaign($emailCampaign)) {
            return $blocked;
        }

        if (!$this->isEditable($emailCampaign)) {
            return redirect()->route('admin.email_campaigns.show', $emailCampaign)
                ->with('error', 'Esta campanha já foi enviada e não pode mais ser editada.');
        }

        $emailCampaign->update($this->campaignAttributes($request) + [
            'status'        => 'draft',
            'error_message' => null,
        ]);

        return redirect()->route('admin.email_campaigns.show', $emailCampaign)
            ->with('success', 'Campanha atualizada.');
    }

    /** Duplicar: copia conteúdo e público para um novo rascunho. */
    public function duplicate(EmailCampaign $emailCampaign)
    {
        if ($blocked = $this->blockClientCampaign($emailCampaign)) {
            return $blocked;
        }

        $driver = $emailCampaign->delivery_driver ?: config('campaign_mail.default_driver', EmailCampaign::DRIVER_BREVO);
        // Campanha antiga da Brevo vira envio próprio se este for o padrão atual
        if ($driver === EmailCampaign::DRIVER_BREVO && config('campaign_mail.default_driver') === EmailCampaign::DRIVER_OWN) {
            $driver = EmailCampaign::DRIVER_OWN;
        }

        $copy = EmailCampaign::create([
            'created_by'            => auth()->id(),
            'name'                  => mb_substr($emailCampaign->name . ' (cópia)', 0, 255),
            'subject'               => $emailCampaign->subject,
            'html_content'          => $emailCampaign->html_content,
            'sender_name'           => $emailCampaign->sender_name,
            'sender_email'          => $emailCampaign->sender_email,
            'reply_to_email'        => $emailCampaign->reply_to_email,
            'audience_type'         => $emailCampaign->audience_type,
            'manual_emails'         => $emailCampaign->manual_emails,
            'email_contact_list_id' => $emailCampaign->email_contact_list_id,
            'delivery_driver'       => $driver,
            'send_rate_per_minute'  => $emailCampaign->send_rate_per_minute,
            'status'                => 'draft',
        ]);

        return redirect()->route('admin.email_campaigns.edit', $copy)
            ->with('success', 'Campanha duplicada. Revise e salve o rascunho.');
    }

    private function isEditable(EmailCampaign $campaign): bool
    {
        if ($campaign->status === 'draft') {
            return true;
        }
        if ($campaign->status !== 'error' || $campaign->brevo_campaign_id) {
            return false;
        }
        // Erro sem nenhum envio feito (ex.: todos bloqueados, credencial errada)
        return !$campaign->recipients()->whereIn('status', ['sent', 'bounced', 'complained'])->exists();
    }

    /**
     * Valida o formulário (criar/editar) e devolve os atributos da campanha.
     *
     * @throws \Illuminate\Validation\ValidationException
     */
    private function campaignAttributes(Request $request): array
    {
        $validated = $request->validate([
            'name'           => ['required', 'string', 'max:255'],
            // not_regex bloqueia CRLF injection em headers SMTP (Bcc:, From: forjados).
            'subject'        => ['required', 'string', 'max:255', 'not_regex:/[\r\n]/'],
            'html_content'   => ['required', 'string'],
            'sender_name'    => ['nullable', 'string', 'max:100', 'not_regex:/[\r\n]/'],
            'sender_email'   => ['nullable', 'email', 'max:150'],
            'reply_to_email' => ['nullable', 'email', 'max:150'],
            'audience_type'  => ['required', 'in:tenant_admins,all_users,leads,all,manual,none,contact_list'],
            'manual_emails_raw'     => ['nullable', 'string'],
            'email_contact_list_id' => ['nullable', 'integer', 'required_if:audience_type,contact_list'],
            'delivery_driver'       => ['nullable', 'in:own,brevo'],
            'send_rate_per_minute'  => ['nullable', 'integer', 'min:1', 'max:600'],
        ]);

        $driver = $validated['delivery_driver'] ?? config('campaign_mail.default_driver', EmailCampaign::DRIVER_BREVO);

        // Envio próprio: remetente precisa ser de um domínio verificado no SES
        if ($driver === EmailCampaign::DRIVER_OWN) {
            $from = $validated['sender_email'] ?? config('campaign_mail.from.address');
            if (!$from) {
                throw \Illuminate\Validation\ValidationException::withMessages(['sender_email' => 'Informe o e-mail do remetente (ou configure CAMPAIGN_FROM_ADDRESS).']);
            }
            $allowed = config('campaign_mail.allowed_sender_domains', []);
            $domain  = mb_strtolower(substr(strrchr($from, '@') ?: '', 1));
            if (!empty($allowed) && !in_array($domain, array_map('mb_strtolower', $allowed), true)) {
                throw \Illuminate\Validation\ValidationException::withMessages(['sender_email' => 'Para envio próprio, use um remetente de: ' . implode(', ', $allowed) . '.']);
            }
        }

        // Guard: lista precisa ser do mesmo tenant + ter contatos ativos
        $contactListId = null;
        if ($validated['audience_type'] === 'contact_list') {
            $list = \App\Models\EmailContactList::where('tenant_id', auth()->user()->tenant_id)
                ->where('id', $validated['email_contact_list_id'])
                ->first();
            if (!$list) {
                throw \Illuminate\Validation\ValidationException::withMessages(['email_contact_list_id' => 'Lista não encontrada.']);
            }
            $activeCount = $list->activeContacts()->count();
            if ($activeCount === 0) {
                throw \Illuminate\Validation\ValidationException::withMessages(['email_contact_list_id' => 'Esta lista não tem contatos ativos.']);
            }
            $contactListId = $list->id;
        }

        // Cast defensivo: ConvertEmptyStringsToNull middleware transforma campo vazio
        // em null, e $request->input(key, default) so usa default se a chave AUSENTE.
        $manualEmails = $this->parseManualEmailsInput((string) $request->input('manual_emails_raw', ''));

        return [
            'name'                  => $validated['name'],
            'subject'               => $validated['subject'],
            'html_content'          => $validated['html_content'],
            'sender_name'           => $validated['sender_name'] ?? null,
            'sender_email'          => $validated['sender_email'] ?? null,
            'reply_to_email'        => $validated['reply_to_email'] ?? null,
            'audience_type'         => $validated['audience_type'],
            'manual_emails'         => !empty($manualEmails) ? json_encode($manualEmails) : null,
            'email_contact_list_id' => $contactListId,
            'delivery_driver'       => $driver,
            'send_rate_per_minute'  => $validated['send_rate_per_minute'] ?? null,
        ];
    }

    public function show(EmailCampaign $emailCampaign)
    {
        // Auto-busca métricas se enviada e dados têm +30min (ou nunca foram buscados)
        // Envio próprio: métricas vêm da nossa tabela de destinatários
        if ($emailCampaign->usesOwnDelivery() && $emailCampaign->status !== 'draft') {
            app(OwnCampaignDispatcher::class)->refreshStats($emailCampaign);
            $emailCampaign->refresh();
        }

        if ($emailCampaign->status === 'sent' && $emailCampaign->brevo_campaign_id && !$emailCampaign->usesOwnDelivery()) {
            $stale = $emailCampaign->stats_fetched_at === null
                || $emailCampaign->stats_fetched_at->lt(now()->subMinutes(30));

            if ($stale) {
                $stats = app(BrevoService::class)->getBrevoEmailCampaignStats($emailCampaign->brevo_campaign_id);

                if (!empty($stats) && !isset($stats['_no_data'])) {
                    // Brevo retornou métricas reais — salva tudo
                    $emailCampaign->update([
                        'stat_delivered'    => $stats['delivered'],
                        'stat_opens'        => $stats['opens'],
                        'stat_clicks'       => $stats['clicks'],
                        'stat_bounces'      => $stats['bounces'],
                        'stat_unsubscribes' => $stats['unsubscribes'],
                        'stat_spam'         => $stats['spam'],
                        'stats_fetched_at'  => now(),
                    ]);
                    $emailCampaign->refresh();
                } elseif (isset($stats['_no_data'])) {
                    // API respondeu mas ainda sem dados — marca como tentado para não repetir em cada request
                    $emailCampaign->update(['stats_fetched_at' => now()]);
                }
                // Se $stats vazio (falha na API) não atualiza nada — tenta novamente na próxima vez
            }
        }

        $problemRecipients = $emailCampaign->usesOwnDelivery()
            ? $emailCampaign->recipients()
                ->whereIn('status', ['failed', 'bounced', 'complained', 'skipped'])
                ->latest('updated_at')->limit(15)->get(['email', 'status', 'error'])
            : collect();

        // Prospecção da Vivensi: quem clicou e veio conversar (chat ou WhatsApp com o código)
        $chatFunnel = null;
        $engaged    = collect();
        if ($emailCampaign->status !== 'draft' && $emailCampaign->usesOwnDelivery()
            && \App\Services\WebChat\CampaignChatRef::isVivensiCampaign($emailCampaign)) {
            $chatFunnel = \App\Services\WebChat\CampaignChatRef::funnel($emailCampaign);
            $engaged = $emailCampaign->recipients()->whereNotNull('engaged_at')
                ->latest('engaged_at')->limit(20)->get(['id', 'email', 'name', 'engaged_at', 'engaged_channel']);
            $convs = \App\Models\WebChatConversation::whereIn('email_campaign_recipient_id', $engaged->pluck('id'))
                ->latest('id')->get(['id', 'email_campaign_recipient_id', 'meeting_booking_id'])
                ->unique('email_campaign_recipient_id')->keyBy('email_campaign_recipient_id');
            $engaged->each(fn ($r) => $r->setRelation('chat', $convs->get($r->id)));
        }

        $emailCampaign->loadMissing('tenant:id,name');

        return view('admin.email_campaigns.show', [
            'isOwn'             => $this->isOwnCampaign($emailCampaign),
            'campaign'          => $emailCampaign,
            'problemRecipients' => $problemRecipients,
            'chatFunnel'        => $chatFunnel,
            'engaged'           => $engaged,
        ]);
    }

    public function destroy(EmailCampaign $emailCampaign)
    {
        if ($blocked = $this->blockClientCampaign($emailCampaign)) {
            return $blocked;
        }

        if ($emailCampaign->status === 'sent') {
            return back()->with('error', 'Não é possível excluir uma campanha já enviada.');
        }
        $emailCampaign->delete();
        return back()->with('success', 'Campanha excluída.');
    }

    /**
     * Dispara a campanha imediatamente — pipeline completo:
     * 1. Coleta destinatários conforme audience_type
     * 2. Cria lista no Brevo
     * 3. Importa contatos
     * 4. Cria campanha no Brevo
     * 5. Envia agora
     */
    public function send(EmailCampaign $emailCampaign)
    {
        if ($blocked = $this->blockClientCampaign($emailCampaign)) {
            return $blocked;
        }

        // Envio próprio concluído com falhas pode ser reprocessado (só os que falharam)
        $retryFailed = $emailCampaign->usesOwnDelivery() && $emailCampaign->status === 'sent' && $emailCampaign->stat_failed > 0;
        if ($emailCampaign->status === 'sent' && !$retryFailed) {
            return back()->with('error', 'Esta campanha já foi enviada.');
        }

        if ($emailCampaign->status === 'paused') {
            return back()->with('error', 'Campanha pausada — use "Retomar envio".');
        }

        if ($emailCampaign->status === 'sending') {
            return back()->with('error', 'Esta campanha já está sendo enviada.');
        }

        // Colhe destinatarios agora (rapido) e enfileira o disparo lento
        // pro worker de emails — evita nginx 504 em campanhas grandes.
        $contacts = $this->resolveRecipients($emailCampaign->audience_type, $emailCampaign->manual_emails, $emailCampaign->email_contact_list_id);

        if (empty($contacts)) {
            $emailCampaign->update(['status' => 'error', 'error_message' => 'Nenhum destinatário encontrado para o público selecionado.']);
            return back()->with('error', 'Nenhum destinatário encontrado.');
        }

        if ($emailCampaign->usesOwnDelivery()) {
            $queued = app(OwnCampaignDispatcher::class)->start($emailCampaign, $contacts);

            Log::info('EmailCampaign: envio próprio enfileirado (admin)', [
                'campaign_id' => $emailCampaign->id,
                'queued'      => $queued,
            ]);

            $blocked = count(\App\Models\EmailSuppression::lookup(array_column($contacts, 'email')));
            $already = $emailCampaign->recipients()
                ->whereIn('status', ['sent', 'bounced', 'complained', 'skipped'])->count();

            if ($queued === 0) {
                $why = $this->describeSkipped($blocked, $already);
                $emailCampaign->update(['status' => 'error', 'error_message' => "Nada a enviar: {$why}."]);
                return back()->with('error', "Nenhum destinatário novo para enviar: {$why}.");
            }

            $rate = $emailCampaign->send_rate_per_minute ?: config('campaign_mail.rate_per_minute');
            $mins = (int) ceil($queued / max(1, $rate));
            $skip = ($blocked || $already) ? ' Ignorados: ' . $this->describeSkipped($blocked, $already) . '.' : '';
            return back()->with('success', "Envio iniciado para {$queued} destinatário(s), {$rate}/min — previsão de ~{$mins} min.{$skip} Acompanhe o progresso nesta página.");
        }

        $emailCampaign->update(['status' => 'sending', 'error_message' => null]);

        \App\Jobs\SendEmailCampaignJob::dispatch($emailCampaign->id, $contacts)->onQueue('emails');

        Log::info('EmailCampaign: enfileirado (admin)', [
            'campaign_id' => $emailCampaign->id,
            'recipients'  => count($contacts),
        ]);

        return back()->with('success', 'Campanha enfileirada para ' . count($contacts) . ' destinatário(s). O envio roda em segundo plano — acompanhe o status na lista de campanhas.');
    }

    /**
     * Busca métricas atualizadas da campanha no Brevo.
     */
    public function refreshStats(EmailCampaign $emailCampaign)
    {
        if ($emailCampaign->usesOwnDelivery()) {
            app(OwnCampaignDispatcher::class)->refreshStats($emailCampaign);
            return back()->with('success', 'Métricas atualizadas.');
        }

        if (!$emailCampaign->brevo_campaign_id) {
            return back()->with('error', 'Campanha ainda não enviada pelo Brevo.');
        }

        $stats = app(BrevoService::class)->getBrevoEmailCampaignStats($emailCampaign->brevo_campaign_id);

        if (empty($stats)) {
            return back()->with('error', 'Métricas ainda não disponíveis. O Brevo pode levar alguns minutos para processar após o envio. Tente novamente em instantes.');
        }

        $emailCampaign->update([
            'stat_delivered'   => $stats['delivered'],
            'stat_opens'       => $stats['opens'],
            'stat_clicks'      => $stats['clicks'],
            'stat_bounces'     => $stats['bounces'],
            'stat_unsubscribes'=> $stats['unsubscribes'],
            'stat_spam'        => $stats['spam'],
            'stats_fetched_at' => now(),
        ]);

        return back()->with('success', 'Métricas atualizadas com sucesso!');
    }

    /** Pausa uma campanha de envio próprio — o lote em andamento para no próximo destinatário. */
    public function pause(EmailCampaign $emailCampaign)
    {
        if (!$emailCampaign->usesOwnDelivery() || $emailCampaign->status !== 'sending') {
            return back()->with('error', 'Só é possível pausar campanhas de envio próprio em andamento.');
        }
        if (!$this->isOwnCampaign($emailCampaign)) {
            // Pausa de emergência numa campanha de cliente (abuso, spam, erro grave)
            $emailCampaign->update(['status' => 'paused', 'error_message' => 'Pausada pela equipe Vivensi em ' . now()->format('d/m/Y H:i') . '. Fale com o suporte para retomar.']);
            \App\Models\AdminAuditLog::record('email_campaign.emergency_pause', $this->auditContext($emailCampaign));
            return back()->with('success', 'Campanha do cliente pausada. A ação ficou registrada no log do admin.');
        }
        $emailCampaign->update(['status' => 'paused', 'error_message' => 'Pausada manualmente em ' . now()->format('d/m/Y H:i') . '.']);
        return back()->with('success', 'Campanha pausada. Quem ainda não recebeu continua na fila.');
    }

    /** Retoma de onde parou — não reenvia para quem já recebeu. */
    public function resume(EmailCampaign $emailCampaign)
    {
        if (!$emailCampaign->usesOwnDelivery() || $emailCampaign->status !== 'paused') {
            return back()->with('error', 'Esta campanha não está pausada.');
        }
        $emailCampaign->update(['status' => 'sending', 'error_message' => null]);
        \App\Jobs\SendOwnCampaignBatchJob::dispatch($emailCampaign->id)->onQueue('emails');
        if (!$this->isOwnCampaign($emailCampaign)) {
            // Retoma a fila que a própria campanha do cliente montou (não usa o público do admin)
            \App\Models\AdminAuditLog::record('email_campaign.emergency_resume', $this->auditContext($emailCampaign));
            return back()->with('success', 'Envio da campanha do cliente retomado. A ação ficou registrada no log do admin.');
        }
        return back()->with('success', 'Envio retomado.');
    }

    /**
     * Dump do JSON bruto do Brevo para diagnóstico — apenas super admin.
     */
    public function debugStats(EmailCampaign $emailCampaign)
    {
        if (!$emailCampaign->brevo_campaign_id) {
            return response()->json(['error' => 'Campanha sem brevo_campaign_id'], 400);
        }

        $raw = app(BrevoService::class)->getRawBrevoResponse($emailCampaign->brevo_campaign_id);

        return response()->json([
            'campaign_id'       => $emailCampaign->id,
            'brevo_campaign_id' => $emailCampaign->brevo_campaign_id,
            'db_stats' => [
                'stat_delivered'    => $emailCampaign->stat_delivered,
                'stat_opens'        => $emailCampaign->stat_opens,
                'stat_clicks'       => $emailCampaign->stat_clicks,
                'stat_bounces'      => $emailCampaign->stat_bounces,
                'stats_fetched_at'  => $emailCampaign->stats_fetched_at,
            ],
            'brevo_raw' => $raw,
        ], 200, [], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
    }

    // ─── Helpers ──────────────────────────────────────────────────────────────

    /**
     * Organização da Vivensi = a do super admin logado. Campanhas sem
     * organização (criadas por admin sem tenant) também são da Vivensi.
     */
    private function ownTenantId(): ?int
    {
        $id = auth()->user()?->tenant_id;
        return $id ? (int) $id : null;
    }

    public function isOwnCampaign(EmailCampaign $c): bool
    {
        return $c->tenant_id === null || (int) $c->tenant_id === $this->ownTenantId();
    }

    private function whereOwn($q)
    {
        $q->whereNull('tenant_id');
        if ($own = $this->ownTenantId()) {
            $q->orWhere('tenant_id', $own);
        }
        return $q;
    }

    private function whereClient($q)
    {
        $q->whereNotNull('tenant_id');
        if ($own = $this->ownTenantId()) {
            $q->where('tenant_id', '!=', $own);
        }
        return $q;
    }

    /**
     * Campanha de cliente é só leitura no painel admin: editar, duplicar,
     * excluir ou disparar daqui usaria o público do admin (todos os usuários
     * da plataforma) com o conteúdo do cliente.
     */
    private function blockClientCampaign(EmailCampaign $c)
    {
        if ($this->isOwnCampaign($c)) {
            return null;
        }
        $org = optional($c->tenant)->name ?? 'outra organização';
        return redirect()->route('admin.email_campaigns.show', $c)
            ->with('error', "Esta campanha é de {$org}. No painel admin ela é só para consulta: editar, duplicar, excluir e disparar ficam com o próprio cliente.");
    }

    private function auditContext(EmailCampaign $c): array
    {
        return [
            'target_type'   => 'email_campaign',
            'target_id'     => $c->id,
            'target_name'   => $c->name,
            'tenant_id'     => $c->tenant_id,
            'tenant_name'   => optional($c->tenant)->name,
            'subject'       => $c->subject,
            'stat_sent'     => $c->stat_sent,
            'recipient_count' => $c->recipient_count,
        ];
    }

    private function resolveRecipients(string $type, ?string $manualEmailsJson = null, ?int $contactListId = null): array
    {
        $contacts = collect();

        // Lista salva escolhida
        if ($type === 'contact_list' && $contactListId) {
            $rows = \App\Models\EmailContact::where('email_contact_list_id', $contactListId)
                ->where('status', \App\Models\EmailContact::STATUS_ACTIVE)
                ->get(['email', 'name']);
            $contacts = $contacts->merge(
                $rows->map(fn ($c) => ['email' => $c->email, 'name' => $c->name ?? ''])
            );
        }

        // Público baseado em tipo
        if (in_array($type, ['tenant_admins', 'all_users', 'all', 'manual'])) {
            if ($type !== 'manual') {
                $query = User::where('status', 'active')->whereNotNull('email');

                if ($type === 'tenant_admins') {
                    $query->whereIn('id', function ($q) {
                        $q->selectRaw('MIN(id)')->from('users')
                          ->whereNotNull('tenant_id')->groupBy('tenant_id');
                    });
                }

                $contacts = $contacts->merge(
                    $query->get(['email', 'name'])->map(fn($u) => ['email' => $u->email, 'name' => $u->name])
                );
            }
        }

        if (in_array($type, ['leads', 'all'])) {
            $leads = DB::table('landing_page_leads')
                ->whereNotNull('email')->where('email', '!=', '')
                ->get(['email', 'name']);

            $contacts = $contacts->merge(
                $leads->map(fn($l) => ['email' => $l->email, 'name' => $l->name ?? 'Visitante'])
            );
        }

        // E-mails manuais (avulsos) — sempre incluídos se informados
        if ($manualEmailsJson) {
            $manual = json_decode($manualEmailsJson, true) ?? [];
            $contacts = $contacts->merge(collect($manual));
        }

        $deduped = $contacts->unique('email')->filter(fn($c) => filter_var($c['email'], FILTER_VALIDATE_EMAIL))->values();

        // ── Safety net LGPD art. 8/18 (2026-09-29) ────────────────────────────
        // Painel Admin SaaS envia cross-tenant: passa tenantId=0 pra checar
        // TODOS os tenants — se alguem descadastrou em qualquer entidade, nao
        // recebe campanha do admin (mesmo protocolo do NGO/Manager).
        $blocklist = \App\Models\EmailContact::unsubscribedLookup(
            0,
            $deduped->pluck('email')->all()
        );

        return $deduped
            ->reject(fn ($c) => isset($blocklist[mb_strtolower(trim((string) $c['email']))]))
            ->values()
            ->toArray();
    }

    private function describeSkipped(int $blocked, int $already): string
    {
        $parts = [];
        if ($blocked) {
            $parts[] = $blocked . ($blocked === 1 ? ' endereço bloqueado' : ' endereços bloqueados') . ' (bounce, spam ou descadastro)';
        }
        if ($already) {
            $parts[] = $already . ($already === 1 ? ' já recebeu' : ' já receberam') . ' esta campanha';
        }
        return $parts ? implode(' e ', $parts) : 'nenhum endereço válido na lista';
    }

    private function parseManualEmailsInput(string $raw): array
    {
        $lines    = preg_split('/[\n,;]+/', $raw);
        $contacts = [];

        foreach ($lines as $line) {
            $line = trim($line);
            if (!$line) continue;

            // Formato "Nome <email@dominio.com>"
            if (preg_match('/^(.+?)\s*<([^>]+)>\s*$/', $line, $m)) {
                $email = trim($m[2]);
                $name  = trim($m[1]);
            } else {
                $email = $line;
                $name  = '';
            }

            if (filter_var($email, FILTER_VALIDATE_EMAIL)) {
                $contacts[] = ['email' => strtolower($email), 'name' => $name ?: $email];
            }
        }

        return $contacts;
    }
}
