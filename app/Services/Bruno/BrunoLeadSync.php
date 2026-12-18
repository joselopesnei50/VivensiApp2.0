<?php

namespace App\Services\Bruno;

use App\Models\KanbanCard;
use App\Models\Lead;
use App\Models\Tenant;
use App\Models\WhatsappChat;
use App\Services\KanbanService;
use Illuminate\Support\Facades\Log;

/**
 * Sincroniza estado do CRM (Lead + Kanban) a partir de uma conversa que o
 * Bruno (sales_bot) acabou de processar. Idempotente: pode ser chamado a
 * cada turno sem duplicar registros.
 *
 * Fluxo:
 * - Garante que existe um Lead vinculado ao WhatsappChat (cria se não há).
 * - Atualiza tags + meta do Lead com a qualificação mais recente.
 * - Quando qualification === 'quente', cria um KanbanCard na primeira coluna
 *   do board default do tenant (ou sub-board comercial, se existir). Idem
 *   idempotente: não cria card duplicado pro mesmo chat.
 *
 * Falhas são logadas (warning) mas nunca propagadas — sincronização não pode
 * quebrar o envio da resposta ao lead.
 */
class BrunoLeadSync
{
    public static function syncFromChat(WhatsappChat $chat, ?array $qualification, ?array $diagnosis = null): void
    {
        try {
            $lead = self::ensureLead($chat);
            self::applyAdReferral($lead, $chat);

            if ($qualification && !empty($qualification['qualification'])) {
                self::updateLeadTags($lead, $qualification);

                if ($qualification['qualification'] === 'quente') {
                    self::ensureKanbanCard($chat, $lead, $qualification);
                }
            }

            if ($diagnosis) {
                self::applyDiagnosis($lead, $diagnosis);
            }
        } catch (\Throwable $e) {
            Log::warning('BrunoLeadSync falhou', [
                'err'     => $e->getMessage(),
                'chat_id' => $chat->id,
            ]);
        }
    }

    /**
     * Bruno v2 — grava o diagnóstico estruturado (perfil, dor, impacto,
     * urgência, decisor, estágio, resumo) em lead.meta.diagnostico. Mescla com
     * o que já havia: só sobrescreve campos que vieram preenchidos.
     */
    private static function applyDiagnosis(Lead $lead, array $diagnosis): void
    {
        $meta  = is_array($lead->meta) ? $lead->meta : [];
        $atual = is_array($meta['diagnostico'] ?? null) ? $meta['diagnostico'] : [];
        $novo  = array_merge($atual, array_filter($diagnosis, fn ($v) => $v !== null && $v !== ''));
        if ($novo === $atual) {
            return;
        }
        $novo['atualizado_em'] = now()->toIso8601String();
        $lead->update(['meta' => array_merge($meta, ['diagnostico' => $novo])]);
    }

    private static function ensureLead(WhatsappChat $chat): Lead
    {
        $lead = Lead::where('whatsapp_chat_id', $chat->id)->first();
        if ($lead) {
            return $lead;
        }

        return Lead::create([
            'tenant_id'           => $chat->tenant_id,
            'whatsapp_chat_id'    => $chat->id,
            'name'                => $chat->contact_name ?: 'Lead WhatsApp',
            'phone'               => $chat->contact_phone,
            'phone_normalized'    => preg_replace('/\D/', '', (string) $chat->contact_phone),
            'status'              => Lead::STATUS_PENDING,
            'consent_origin'      => 'whatsapp_bruno',
            'consent_at'          => now(),
            'last_interaction_at' => now(),
            'tags'                => ['bruno', 'whatsapp_inbound'],
            'meta'                => ['source' => 'bruno_sales_bot'],
        ]);
    }

    /**
     * Conversa veio de um anúncio de clique para o WhatsApp: marca o lead com
     * a tag `anuncio_meta` e guarda qual anúncio. Idempotente.
     */
    private static function applyAdReferral(Lead $lead, WhatsappChat $chat): void
    {
        $ref = $chat->ad_referral;
        if (empty($ref) || !is_array($ref)) {
            return;
        }

        $tags = is_array($lead->tags) ? $lead->tags : [];
        $meta = is_array($lead->meta) ? $lead->meta : [];
        $adMeta = array_filter([
            'source_type' => $ref['source_type'] ?? null,
            'source_id'   => $ref['source_id'] ?? null,
            'headline'    => $ref['headline'] ?? null,
            'at'          => $chat->ad_referral_at?->toIso8601String(),
        ]);

        if (in_array('anuncio_meta', $tags, true) && ($meta['ad_referral'] ?? null) === $adMeta) {
            return;
        }

        $lead->update([
            'tags' => array_values(array_unique(array_merge($tags, ['anuncio_meta']))),
            'meta' => array_merge($meta, ['ad_referral' => $adMeta]),
        ]);
    }

    private static function updateLeadTags(Lead $lead, array $qualification): void
    {
        $q = $qualification['qualification'];
        $tags = is_array($lead->tags) ? $lead->tags : [];

        // Remove tags antigas de qualification (qual:frio, qual:morno, qual:quente)
        // e adiciona a nova classificação.
        $tags = array_values(array_filter($tags, fn ($t) => !is_string($t) || !str_starts_with($t, 'qual:')));
        $tags = array_values(array_unique(array_merge($tags, ['bruno', 'qual:' . $q])));

        $lead->update([
            'tags'                => $tags,
            'last_interaction_at' => now(),
            'meta'                => array_merge(is_array($lead->meta) ? $lead->meta : [], [
                'qualification' => $q,
                'intent'        => $qualification['intent']      ?? null,
                'summary'       => $qualification['summary']     ?? null,
                'next_action'   => $qualification['next_action'] ?? null,
                'confidence'    => $qualification['confidence']  ?? null,
            ]),
        ]);
    }

    private static function ensureKanbanCard(WhatsappChat $chat, Lead $lead, array $qualification): void
    {
        $existing = KanbanCard::where('tenant_id', $chat->tenant_id)
            ->where('whatsapp_chat_id', $chat->id)
            ->first();
        if ($existing) {
            return;
        }

        $tenant = Tenant::find($chat->tenant_id);
        if (!$tenant) {
            return;
        }

        $kanban = app(KanbanService::class);
        $board  = $kanban->ensureDefaultBoard($tenant);
        $column = $board->columns()->orderBy('position')->first();
        if (!$column) {
            return;
        }

        $title = '🔥 ' . ($lead->name ?: ($chat->contact_phone ?: 'Lead Bruno'));
        $description = $qualification['summary'] ?? 'Lead classificado como quente pelo Bruno.';
        if (!empty($qualification['next_action'])) {
            $description .= "\n\nPróxima ação sugerida: " . $qualification['next_action'];
        }

        $kanban->createCard($column, [
            'title'            => $title,
            'description'      => $description,
            'whatsapp_chat_id' => $chat->id,
            'meta'             => [
                'source'        => 'bruno_sales_bot',
                'lead_id'       => $lead->id,
                'qualification' => $qualification,
            ],
        ]);
    }
}
