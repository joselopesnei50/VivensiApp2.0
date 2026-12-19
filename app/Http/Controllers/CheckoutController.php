<?php

namespace App\Http\Controllers;

use App\Models\SubscriptionPlan;
use App\Models\Tenant;
use App\Models\Transaction;
use App\Services\AbacatePayService;
use App\Services\BrevoService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Exception;

class CheckoutController extends Controller
{
    public function __construct(
        protected AbacatePayService $abacate,
        protected BrevoService      $brevo,
    ) {}

    /**
     * Exibe a página de checkout para o plano selecionado.
     */
    public function index($plan_id)
    {
        $plan = SubscriptionPlan::findOrFail($plan_id);
        $user = auth()->user();

        if (!$user->tenant_id) {
            return redirect('/dashboard')->with('error', 'Organização não encontrada para o usuário.');
        }

        $tenant = Tenant::find($user->tenant_id);

        // Cobrança PIX recente em aberto: a tela confere sozinha se já foi paga.
        $pendingPayment = $tenant && Transaction::withoutGlobalScopes()
            ->where('tenant_id', $tenant->id)->where('status', 'pending')
            ->where('external_id', 'like', 'VIVENSI_%')->whereNotNull('gateway_id')
            ->where('created_at', '>', now()->subDay())->exists();

        return view('checkout.index', compact('plan', 'tenant', 'pendingPayment'));
    }

    /**
     * Processa o checkout via AbacatePay.
     */
    public function process(Request $request)
    {
        Log::warning('Checkout: clique em assinar', [
            'user_id' => auth()->id(),
            'plan_id' => $request->input('plan_id'),
            'tem_documento' => $request->filled('document'),
        ]);

        $v = \Illuminate\Support\Facades\Validator::make($request->all(), [
            'plan_id'        => 'required|integer|exists:subscription_plans,id',
            'payment_method' => 'nullable|in:PIX,CARD',
            'document'       => 'nullable|string|max:20',
        ]);
        if ($v->fails()) {
            Log::warning('Checkout: validação falhou', ['user_id' => auth()->id(), 'erros' => $v->errors()->keys()]);
            return back()->withErrors($v)->withInput()
                ->with('error', 'Não foi possível continuar: ' . $v->errors()->first());
        }

        try {
            $user    = auth()->user();
            $tenant  = Tenant::findOrFail($user->tenant_id);
            $plan    = SubscriptionPlan::findOrFail($request->plan_id);
            $gateway = $request->input('gateway', 'abacatepay');

            // Plano precisa estar ativo (nao arquivado/oculto) — evita user POSTar
            // plan_id de plano descontinuado que ficou orfao em subscription_plans.
            if (!$plan->is_active) {
                Log::warning('CheckoutController::process — plan_id inativo POSTed', [
                    'tenant_id' => $tenant->id,
                    'plan_id'   => $plan->id,
                ]);
                return back()->with('error', 'Este plano não está mais disponível para contratação.');
            }

            // Plano cortesia nao entra no fluxo de pagamento — bypass do
            // CheckSubscription trata cortesia direto. Se chegou aqui e o plan_id
            // aponta pra cortesia, e tentativa de burlar o fluxo.
            if ($plan->is_courtesy) {
                Log::warning('CheckoutController::process — tentativa de checkout em plano cortesia', [
                    'tenant_id' => $tenant->id,
                    'plan_id'   => $plan->id,
                ]);
                return redirect('/dashboard')->with('error', 'Este plano nao requer pagamento.');
            }

            // Salvar/atualizar documento do tenant
            if ($request->filled('document')) {
                $tenant->document = preg_replace('/\D/', '', $request->document);
                $tenant->save();
                Cache::forget("tenant.{$tenant->id}");
            }

            $docLen = strlen((string) $tenant->document);
            if (!$tenant->document || !in_array($docLen, [11, 14], true)) {
                Log::warning('Checkout: documento ausente ou inválido', ['tenant_id' => $tenant->id, 'digitos' => $docLen]);
                return back()->withInput()->with('error', 'Informe um CPF (11 dígitos) ou CNPJ (14 dígitos) válido para o faturamento.');
            }

            // AbacatePay é o único gateway ativo.
            return $this->processAbacatePay($request, $tenant, $plan, $user);

        } catch (Exception $e) {
            Log::error('CheckoutController::process exception', ['error' => $e->getMessage()]);
            return back()->with('error', 'Erro ao processar pagamento: ' . $e->getMessage());
        }
    }

    // ─── AbacatePay ────────────────────────────────────────────────────────

    private function processAbacatePay(Request $request, Tenant $tenant, SubscriptionPlan $plan, $user)
    {
        // Log SEMPRE — usa warning pra passar por LOG_LEVEL=warning (production)
        Log::warning('AbacatePay checkout: iniciando processAbacatePay', [
            'tenant_id'  => $tenant->id,
            'plan_id'    => $plan->id,
            'plan_name'  => $plan->name,
            'product_id' => $plan->abacatepay_product_id ?: 'VAZIO',
            'method'     => $request->input('payment_method', 'PIX'),
        ]);

        if (empty($plan->abacatepay_product_id)) {
            Log::warning('AbacatePay checkout: BLOCKED — plano sem abacatepay_product_id', ['plan_id' => $plan->id]);
            return back()->with('error',
                'Este plano ainda não está configurado para pagamento via AbacatePay. Entre em contato com o suporte.'
            );
        }

        // P0.2 (2026-09-28) — external_id colision-resistant: adiciona sufixo
        // aleatorio 6-char por cima do timestamp. time()-only permitia dois POSTs
        // no mesmo segundo colidirem (e a tabela nao tinha UNIQUE). Mantem prefix
        // VIVENSI_{tenant}_ que o webhook handler ja usa em regex de lookup.
        $externalId    = 'VIVENSI_' . $tenant->id . '_' . time() . '_' . Str::random(6);
        $paymentMethod = $request->input('payment_method', 'PIX');

        // Registrar transação pendente
        $transaction = Transaction::create([
            'tenant_id'   => $tenant->id,
            'plan_id'     => $plan->id,
            'amount'      => $plan->price,
            'description' => 'Assinatura: ' . $plan->name,
            'type'        => 'income',
            'status'      => 'pending',
            'date'        => now()->toDateString(),
            'external_id' => $externalId,
        ]);

        // Usa createCheckout (endpoint /checkouts/create) — cria cobrança avulsa
        // que sabemos que funciona nesta conta AbacatePay hoje (provado pelas
        // cobranças de teste bem-sucedidas em 04/08 madrugada).
        //
        // /subscriptions/create foi tentado mas exige produto com cycle=MONTHLY
        // que a conta Abacate atual não permite cadastrar (modalidade assinatura
        // provavelmente não habilitada). Recorrência mensal fica manual (Vivensi
        // gera invoice mensal + cria novo checkout + envia link — Fase 2 futura).
        //
        // Força methods=['PIX'] porque CARD retorna "not available for this store"
        // na conta atual. Quando Abacate liberar cartão, adicionar 'CARD' aqui.
        $checkout = $this->abacate->createCheckout(
            items: [['id' => $plan->abacatepay_product_id, 'quantity' => 1]],
            externalId: $externalId,
            returnUrl: route('dashboard'),
            completionUrl: route('checkout.success', ['plan' => $plan->id]),
            methods: ['PIX'],
            metadata: [
                'tenant_id'  => $tenant->id,
                'plan_id'    => $plan->id,
                'plan_name'  => $plan->name,
            ],
            // Página de pagamento já com nome, CNPJ e e-mail da instituição.
            customerId: app(\App\Services\Billing\InvoiceService::class)->abacateCustomerId($tenant, $this->abacate),
        );

        if (!$checkout || empty($checkout['url'])) {
            $transaction->update(['status' => 'canceled']);
            Log::warning('AbacatePay subscription checkout falhou', [
                'plan'          => $plan->id,
                'tenant'        => $tenant->id,
                'product_id'    => $plan->abacatepay_product_id,
                'method'        => $paymentMethod,
                'checkout_ret'  => $checkout, // ver o que o service devolveu
            ]);
            return back()->with('error', 'Não foi possível iniciar o pagamento. Tente novamente.');
        }

        Log::warning('AbacatePay checkout: SUCESSO — redirecionando', [
            'tenant'   => $tenant->id,
            'plan'     => $plan->id,
            'checkout_id' => $checkout['id'] ?? null,
            'url'      => $checkout['url'] ?? null,
        ]);

        $transaction->update(['gateway_id' => $checkout['id'] ?? null]);

        // Redirecionar para checkout hospedado pela AbacatePay
        return redirect($checkout['url']);
    }

    /**
     * GET /checkout/status — a tela de pagamento/sucesso consulta aqui a cada
     * poucos segundos. Se ainda não está ativa e há cobrança pendente recente,
     * confere direto na AbacatePay (no máx. 1x a cada 15s por organização) e,
     * se estiver paga, processa na hora — não depende só do webhook.
     */
    public function status()
    {
        $user = auth()->user();
        $tenant = $user?->tenant_id ? Tenant::find($user->tenant_id) : null;
        if (!$tenant) {
            return response()->json(['active' => false]);
        }
        if ($tenant->subscription_status === 'active') {
            return response()->json(['active' => true, 'redirect' => url('/dashboard')]);
        }

        $tx = Transaction::withoutGlobalScopes()
            ->where('tenant_id', $tenant->id)
            ->where('status', 'pending')
            ->where('external_id', 'like', 'VIVENSI_%')
            ->whereNotNull('gateway_id')
            ->where('created_at', '>', now()->subDay())
            ->latest('id')
            ->first();

        if ($tx && Cache::add("checkout.status.{$tenant->id}", 1, 15)) {
            try {
                $checkout = $this->abacate->getCheckout((string) $tx->gateway_id);
                $st = strtoupper((string) ($checkout['status'] ?? ''));
                if (in_array($st, ['PAID', 'COMPLETED', 'APPROVED'], true)) {
                    \App\Jobs\ProcessAbacatePayWebhook::dispatchSync('checkout.completed', [
                        'id'   => 'status_' . $tx->external_id,
                        'data' => ['checkout' => $checkout + ['externalId' => $tx->external_id]],
                    ]);
                    $tenant->refresh();
                }
            } catch (\Throwable $e) {
                Log::error('Checkout status: falha ao conferir na AbacatePay', ['tenant_id' => $tenant->id, 'error' => $e->getMessage()]);
            }
        }

        $active = $tenant->subscription_status === 'active';
        return response()->json(['active' => $active, 'pending_payment' => (bool) $tx, 'redirect' => $active ? url('/dashboard') : null]);
    }

    /**
     * Página de sucesso após pagamento.
     * Recebe ?plan=ID via completionUrl pra disparar Meta Pixel Purchase com value real.
     */
    public function success(\Illuminate\Http\Request $request)
    {
        $planId = (int) $request->query('plan');
        $plan   = $planId ? \App\Models\SubscriptionPlan::find($planId) : null;
        return view('checkout.success', compact('plan'));
    }
}
