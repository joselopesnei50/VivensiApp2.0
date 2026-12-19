<?php

namespace App\Services\Billing;

use App\Models\Invoice;
use App\Models\Tenant;
use App\Services\AbacatePayService;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Motor de faturas mensais recorrentes.
 *
 * Regras:
 *   - Tenants com subscription_status != active NÃO geram invoice
 *   - Planos com is_courtesy=true NÃO geram invoice
 *   - Idempotente por (tenant_id, period_start) — unique no DB
 *   - Vencimento default: 5 dias após criação
 *   - Overdue: status muda pra overdue quando due_date < now - 3d
 *   - Ao criar, tenta gerar checkout AbacatePay pra guardar links de pagamento
 */
class InvoiceService
{
    /** A fatura do próximo ciclo é gerada N dias antes do aniversário. */
    public const ISSUE_DAYS_BEFORE      = 5;
    /** Dias de atraso até o painel ficar restrito à tela de faturas. */
    public const BLOCK_DAYS_AFTER_DUE   = 5;
    /**
     * Bloqueio e e-mails de cobrança valem só para faturas com vencimento a
     * partir desta data — faturas antigas em aberto são revisadas à mão
     * (evita bloquear organizações no dia do deploy).
     */
    public const ENFORCE_FROM = '2026-11-10';
    /** Prazo mínimo para pagar uma fatura que nasce com o ciclo já iniciado. */
    private const MIN_DAYS_TO_PAY       = 5;

    /**
     * Gera a fatura do mês corrente pra um tenant (se ainda não existe).
     * Retorna null se skipou (cortesia, sem plano, inativo, etc).
     */
    public function generateForTenant(Tenant $tenant): ?Invoice
    {
        if ($tenant->subscription_status !== 'active') {
            return null;
        }
        // Cancelamento pedido: acesso até o fim do período pago, sem novas faturas.
        if ($tenant->cancel_requested_at) {
            return null;
        }

        $plan = $tenant->plan;
        if (!$plan) {
            return null;
        }
        if ($plan->is_courtesy) {
            return null;
        }
        if ((float) $plan->price <= 0) {
            return null;
        }

        // Fatura em aberto sem link (API fora do ar quando nasceu): tenta de novo.
        $semLink = Invoice::withoutGlobalScopes()->where('tenant_id', $tenant->id)
            ->whereIn('status', [Invoice::STATUS_OPEN, Invoice::STATUS_OVERDUE])
            ->whereNull('abacatepay_billing_url')->orderBy('due_date')->first();
        if ($semLink) {
            $this->tryGenerateAbacateCheckout($semLink, $tenant, $plan);
        }

        // Ciclo pela data da assinatura: o próximo período começa no dia
        // seguinte ao fim do último; gera só a partir de N dias antes.
        $start = $this->nextPeriodStart($tenant);
        if ($start->gt(now()->startOfDay()->addDays(self::ISSUE_DAYS_BEFORE))) {
            return $semLink;
        }

        $periodStart = $start->toDateString();
        $periodEnd   = self::periodEndFor($plan, $start)->toDateString();
        $minDue      = now()->startOfDay()->addDays(self::MIN_DAYS_TO_PAY);
        $dueDate     = ($start->gt($minDue) ? $start : $minDue)->toDateString();
        // Plano + adicionais contratados no momento da geração (uma cobrança só).
        $lines       = app(AddonService::class)->invoiceLines($tenant, $plan);
        $amountCents = array_sum(array_column($lines, 'total_cents'));
        $hasAddons   = count($lines) > 1;

        return DB::transaction(function () use ($tenant, $plan, $periodStart, $periodEnd, $dueDate, $amountCents, $start, $lines, $hasAddons) {
            $existing = Invoice::withoutGlobalScopes()
                ->where('tenant_id', $tenant->id)
                ->whereDate('period_start', $periodStart)
                ->first();

            if ($existing) {
                // Invoice ja existe. Se nao tem link AbacatePay (nasceu quando a
                // API estava fora do ar, ou foi criada por versao antiga do code),
                // tenta recuperar agora — senao cliente fica com fatura sem botao.
                if ($existing->isPayable() && empty($existing->abacatepay_billing_url)) {
                    $this->tryGenerateAbacateCheckout($existing, $tenant, $plan);
                }
                return $existing;
            }

            $invoice = Invoice::create([
                'tenant_id'    => $tenant->id,
                'plan_id'      => $plan->id,
                'amount_cents' => $amountCents,
                'description' => "Assinatura {$plan->name}" . ($hasAddons ? ' + adicionais' : '') . ' — ' . $start->format('d/m/Y') . ' a ' . Carbon::parse($periodEnd)->format('d/m/Y'),
                'items'        => $lines,
                'status'       => Invoice::STATUS_OPEN,
                'period_start' => $periodStart,
                'period_end'   => $periodEnd,
                'due_date'     => $dueDate,
            ]);

            // Tenta pré-gerar checkout AbacatePay pra guardar links de pagamento.
            // Se falhar, invoice fica sem link — cliente vê só "Copiar PIX".
            $this->tryGenerateAbacateCheckout($invoice, $tenant, $plan);

            return $invoice;
        });
    }

    /**
     * Roda o gerador pra todos tenants active. Chamado pelo command
     * invoices:generate-recurring no scheduler dia 1 às 00:10.
     * Retorna [created, skipped].
     */
    public function generateForAllActive(): array
    {
        $created = 0;
        $skipped = 0;
        Tenant::where('subscription_status', 'active')
            ->with('plan')
            ->orderBy('id')
            ->chunk(100, function ($tenants) use (&$created, &$skipped) {
                foreach ($tenants as $tenant) {
                    try {
                        $invoice = $this->generateForTenant($tenant);
                        if ($invoice) { $created++; } else { $skipped++; }
                    } catch (\Throwable $e) {
                        Log::warning('InvoiceService: falha ao gerar invoice', [
                            'tenant_id' => $tenant->id,
                            'error'     => $e->getMessage(),
                        ]);
                        $skipped++;
                    }
                }
            });
        return ['created' => $created, 'skipped' => $skipped];
    }

    /**
     * Marca invoice como paga. Idempotente — chamar 2x não muda nada.
     * Fonte: 'abacatepay' (webhook), 'pix_manual' (admin), 'manual_admin'
     */
    public function markAsPaid(Invoice $invoice, string $paidVia, ?int $actorUserId = null, ?string $abacatepayChargeId = null): Invoice
    {
        if ($invoice->status === Invoice::STATUS_PAID) {
            return $invoice;
        }
        $result = DB::transaction(function () use ($invoice, $paidVia, $actorUserId, $abacatepayChargeId) {
            $invoice->status         = Invoice::STATUS_PAID;
            $invoice->paid_at        = now();
            $invoice->paid_via       = $paidVia;
            if ($actorUserId)         $invoice->actor_user_id = $actorUserId;
            if ($abacatepayChargeId)  $invoice->abacatepay_charge_id = $abacatepayChargeId;
            $invoice->save();
            \Illuminate\Support\Facades\Cache::forget(self::blockCacheKey($invoice->tenant_id));
            return $invoice;
        });

        if ($paidVia !== Invoice::PAID_VIA_FREE_COURTESY) {
            try {
                app(InvoiceNotifier::class)->send($result, 'paga');
            } catch (\Throwable $e) {
                Log::error('Fatura: falha ao avisar pagamento', ['invoice_id' => $result->id, 'error' => $e->getMessage()]);
            }
        }
        return $result;
    }

    /**
     * Marca invoices vencidas há mais de N dias como overdue.
     * Chamado pelo command invoices:mark-overdue no scheduler diário.
     * Retorna quantidade marcada.
     */
    public function markOverdue(): int
    {
        // Vencida a partir do dia seguinte ao vencimento.
        return Invoice::withoutGlobalScopes()
            ->where('status', Invoice::STATUS_OPEN)
            ->whereDate('due_date', '<', now()->toDateString())
            ->update([
                'status'     => Invoice::STATUS_OVERDUE,
                'updated_at' => now(),
            ]);
    }

    /**
     * Fim do ciclo que começa em $start: plano anual cobre 1 ano, os demais
     * 1 mês. Antes (até 2026-11-25) todo plano virava fatura mensal — um
     * plano anual seria cobrado o valor do ano todo mês.
     */
    public static function periodEndFor(\App\Models\SubscriptionPlan $plan, \Carbon\Carbon $start): \Carbon\Carbon
    {
        $next = ($plan->interval ?? 'monthly') === 'yearly'
            ? $start->copy()->addYearNoOverflow()
            : $start->copy()->addMonthNoOverflow();
        return $next->subDay();
    }

    /**
     * Início do próximo período a faturar:
     *  1. dia seguinte ao fim da última fatura (não cancelada);
     *  2. sem fatura: 1 mês após o 1º pagamento pelo checkout (que cobriu o 1º mês);
     *  3. conta antiga sem nenhum dos dois: início do mês atual (regra anterior).
     */
    public function nextPeriodStart(Tenant $tenant): Carbon
    {
        $last = Invoice::withoutGlobalScopes()->where('tenant_id', $tenant->id)
            ->where('status', '!=', Invoice::STATUS_CANCELED)
            ->orderByDesc('period_end')->first();
        if ($last && $last->period_end) {
            return Carbon::parse($last->period_end)->startOfDay()->addDay();
        }

        $paidAt = \App\Models\Transaction::withoutGlobalScopes()->where('tenant_id', $tenant->id)
            ->where('status', 'paid')->where('external_id', 'like', 'VIVENSI_%')
            ->orderByDesc('paid_at')->value('paid_at');
        if ($paidAt) {
            $first = Carbon::parse($paidAt)->startOfDay();
            return $tenant->plan ? self::periodEndFor($tenant->plan, $first)->addDay() : $first->addMonthNoOverflow();
        }

        return now()->startOfMonth();
    }

    /**
     * 1º pagamento (checkout de assinatura) vira a fatura paga do 1º ciclo:
     * do dia do pagamento até a véspera do mesmo dia no mês seguinte. Idempotente.
     *
     * Antes, cancela as faturas em aberto geradas antes da assinatura do
     * contrato (não valem: a organização ainda não era cliente). Sem isso,
     * uma fatura antiga do mesmo mês "cobria" a data e o pagamento não era
     * registrado em fatura nenhuma.
     */
    public function recordInitialPayment(Tenant $tenant, ?\App\Models\SubscriptionPlan $plan, ?float $amount, ?string $chargeId, ?Carbon $paidAt = null): ?Invoice
    {
        $this->cancelPreContract($tenant);

        $paidAt = $paidAt ? $paidAt->copy() : now();
        $day    = $paidAt->copy()->startOfDay();
        $covering = Invoice::withoutGlobalScopes()->where('tenant_id', $tenant->id)
            ->where('status', '!=', Invoice::STATUS_CANCELED)
            ->whereDate('period_start', '<=', $day->toDateString())
            ->whereDate('period_end', '>=', $day->toDateString())
            ->orderByDesc('id')
            ->first();
        if ($covering && $covering->status === Invoice::STATUS_PAID) {
            return $covering;
        }
        if ($covering && $covering->isPayable()) {
            // Fatura do ciclo atual em aberto: este pagamento é dela.
            return $this->markAsPaid($covering, Invoice::PAID_VIA_ABACATEPAY, null, $chargeId);
        }

        $end = $plan ? self::periodEndFor($plan, $day) : $day->copy()->addMonthNoOverflow()->subDay();
        return Invoice::withoutGlobalScopes()->firstOrCreate(
            ['tenant_id' => $tenant->id, 'period_start' => $day->toDateString()],
            [
                'plan_id'              => $plan?->id ?? $tenant->plan_id,
                'amount_cents'         => (int) round(((float) ($amount ?? $plan?->price ?? 0)) * 100),
                'description'          => 'Assinatura ' . ($plan?->name ?? '') . ' — ' . $day->format('d/m/Y') . ' a ' . $end->format('d/m/Y'),
                'status'               => Invoice::STATUS_PAID,
                'period_end'           => $end->toDateString(),
                'due_date'             => $day->toDateString(),
                'paid_at'              => $paidAt,
                'paid_via'             => Invoice::PAID_VIA_ABACATEPAY,
                'abacatepay_charge_id' => $chargeId,
            ]
        );
    }

    /**
     * Faturas em aberto com vencimento antes da assinatura do contrato.
     *
     * @return \Illuminate\Support\Collection<int, Invoice>
     */
    public function preContractInvoices(Tenant $tenant)
    {
        if (!$tenant->contract_signed_at) {
            return collect();
        }
        return Invoice::withoutGlobalScopes()->where('tenant_id', $tenant->id)
            ->whereIn('status', [Invoice::STATUS_OPEN, Invoice::STATUS_OVERDUE])
            ->whereDate('due_date', '<', Carbon::parse($tenant->contract_signed_at)->toDateString())
            ->orderBy('id')->get();
    }

    public function cancelPreContract(Tenant $tenant): int
    {
        return $this->cancelAll($this->preContractInvoices($tenant), 'antes do contrato');
    }

    /** Organização sem plano pago (cortesia, grátis ou sem plano) não deve nada. */
    public function hasPaidPlan(Tenant $tenant): bool
    {
        $plan = $tenant->plan;
        return $plan && !$plan->is_courtesy && (float) $plan->price > 0;
    }

    /** @return \Illuminate\Support\Collection<int, Invoice> */
    public function freePlanInvoices(Tenant $tenant)
    {
        if ($this->hasPaidPlan($tenant)) {
            return collect();
        }
        return Invoice::withoutGlobalScopes()->where('tenant_id', $tenant->id)
            ->whereIn('status', [Invoice::STATUS_OPEN, Invoice::STATUS_OVERDUE])
            ->orderBy('id')->get();
    }

    public function cancelForFreePlan(Tenant $tenant): int
    {
        return $this->cancelAll($this->freePlanInvoices($tenant), 'plano sem cobranca');
    }

    private function cancelAll($invoices, string $reason): int
    {
        $n = 0;
        foreach ($invoices as $inv) {
            $inv->status = Invoice::STATUS_CANCELED;
            $inv->save();
            Log::info('Fatura cancelada automaticamente', ['invoice_id' => $inv->id, 'tenant_id' => $inv->tenant_id, 'motivo' => $reason]);
            $n++;
        }
        if ($n && isset($inv)) {
            \Illuminate\Support\Facades\Cache::forget(self::blockCacheKey($inv->tenant_id));
        }
        return $n;
    }

    public static function blockCacheKey(int $tenantId): string
    {
        return "tenant.{$tenantId}.billing_block";
    }

    /** Fatura vencida há BLOCK_DAYS_AFTER_DUE dias ou mais → painel restrito às faturas. */
    public function isBlocked(Tenant $tenant): bool
    {
        return \Illuminate\Support\Facades\Cache::remember(self::blockCacheKey($tenant->id), 300, function () use ($tenant) {
            return Invoice::withoutGlobalScopes()->where('tenant_id', $tenant->id)
                ->whereIn('status', [Invoice::STATUS_OPEN, Invoice::STATUS_OVERDUE])
                ->whereDate('due_date', '<=', now()->subDays(self::BLOCK_DAYS_AFTER_DUE)->toDateString())
                ->whereDate('due_date', '>=', self::ENFORCE_FROM)
                ->exists();
        });
    }

    /** Link de pagamento novo para a fatura (o anterior pode ter expirado). */
    public function freshPaymentUrl(Invoice $invoice): ?string
    {
        $tenant = Tenant::find($invoice->tenant_id);
        $plan = \App\Models\SubscriptionPlan::find($invoice->plan_id) ?? $tenant?->plan;
        if (!$tenant || !$plan || !$invoice->isPayable()) {
            return null;
        }
        $invoice->abacatepay_billing_url = null;
        $this->tryGenerateAbacateCheckout($invoice, $tenant, $plan);
        return $invoice->abacatepay_billing_url;
    }

    /** Confere na AbacatePay se a fatura já foi paga (tela de faturas). */
    public function syncFromGateway(Invoice $invoice): bool
    {
        if (!$invoice->isPayable() || !$invoice->abacatepay_charge_id) {
            return false;
        }
        $checkout = app(AbacatePayService::class)->getCheckout((string) $invoice->abacatepay_charge_id);
        $st = strtoupper((string) ($checkout['status'] ?? ''));
        if (in_array($st, ['PAID', 'COMPLETED', 'APPROVED'], true)) {
            $this->markAsPaid($invoice, Invoice::PAID_VIA_ABACATEPAY, null, $invoice->abacatepay_charge_id);
            return true;
        }
        return false;
    }

    /**
     * Tenta gerar checkout hospedado AbacatePay e salva o link na invoice.
     * Falha silenciosa — cliente sempre pode pagar via PIX manual (chave
     * Vivensi) como fallback.
     *
     * Usa /checkouts/create (único endpoint de cobrança que funciona nesta
     * conta AbacatePay — /transparents/create retorna 422, ver
     * docs/ABACATEPAY_INTEGRATION_STUCK.md) com o produto do plano e
     * externalId 'invoice_<id>_<ts>' — o webhook checkout.completed reconhece
     * o prefixo e marca a invoice como paga.
     */
    /**
     * Cliente da instituição na AbacatePay (nome, CNPJ, e-mail), para a página
     * de pagamento já vir preenchida — o pagador não digita CPF/CNPJ (era onde
     * os clientes travavam ao gerar o QR Code). Sem CNPJ/CPF válido ou se a
     * AbacatePay falhar, segue sem cliente (comportamento anterior).
     */
    public function abacateCustomerId(Tenant $tenant, AbacatePayService $service): ?string
    {
        $doc = preg_replace('/\D/', '', (string) $tenant->document);
        if (!in_array(strlen($doc), [11, 14], true)) {
            return null;
        }
        $cacheKey = "abacatepay:customer:{$tenant->id}:{$doc}";
        if ($id = \Illuminate\Support\Facades\Cache::get($cacheKey)) {
            return $id;
        }

        $email = \App\Models\User::withoutGlobalScopes()
            ->where('tenant_id', $tenant->id)
            ->whereIn('role', ['ngo', 'manager', 'common'])
            ->orderBy('id')
            ->value('email');
        $email = $email ?: ($tenant->report_email ?? null);
        if (!$email) {
            return null;
        }

        try {
            $customer = $service->createOrGetCustomer((string) $tenant->name, (string) $email, $doc);
        } catch (\Throwable $e) {
            $customer = null;
        }
        $id = $customer['id'] ?? null;
        if ($id) {
            \Illuminate\Support\Facades\Cache::forever($cacheKey, $id);
        } else {
            Log::warning('InvoiceService: cliente AbacatePay não resolvido — checkout sem dados pré-preenchidos', ['tenant_id' => $tenant->id]);
        }

        return $id;
    }

    private function tryGenerateAbacateCheckout(Invoice $invoice, Tenant $tenant, \App\Models\SubscriptionPlan $plan): void
    {
        if (empty($plan->abacatepay_product_id)) {
            Log::warning('InvoiceService: plano sem abacatepay_product_id — invoice sem link de pagamento', [
                'invoice_id' => $invoice->id,
                'plan_id'    => $plan->id,
            ]);
            return;
        }

        // Itens do checkout = linhas da fatura (plano + adicionais), para o
        // total cobrado na AbacatePay bater com o valor da fatura.
        $items = [['id' => $plan->abacatepay_product_id, 'quantity' => 1]];
        if (is_array($invoice->items) && count($invoice->items) > 0) {
            $items = [];
            foreach ($invoice->items as $line) {
                if (empty($line['product_id'])) {
                    Log::warning('InvoiceService: item da fatura sem produto na AbacatePay — invoice sem link de pagamento', [
                        'invoice_id' => $invoice->id,
                        'item'       => $line['name'] ?? null,
                    ]);
                    return;
                }
                $items[] = ['id' => $line['product_id'], 'quantity' => max(1, (int) ($line['quantity'] ?? 1))];
            }
        }

        try {
            $service = app(AbacatePayService::class);

            $checkout = $service->createCheckout(
                items: $items,
                externalId: 'invoice_' . $invoice->id . '_' . time(),
                returnUrl: config('app.url') . '/minha-conta/faturas',
                completionUrl: config('app.url') . '/minha-conta/faturas',
                methods: ['PIX'],
                metadata: [
                    'invoice_id' => $invoice->id,
                    'tenant_id'  => $tenant->id,
                    'plan_id'    => $invoice->plan_id,
                    'period'     => (string) $invoice->period_start,
                ],
                customerId: $this->abacateCustomerId($tenant, $service),
            );

            if (!$checkout || empty($checkout['url'])) {
                return; // createCheckout já logou o erro
            }

            $invoice->abacatepay_charge_id   = $checkout['id'] ?? null;
            $invoice->abacatepay_billing_url = $checkout['url'];
            $invoice->save();
        } catch (\Throwable $e) {
            Log::warning('InvoiceService: pré-gerar checkout AbacatePay falhou (não bloqueante)', [
                'invoice_id' => $invoice->id,
                'error'      => $e->getMessage(),
            ]);
        }
    }
}
