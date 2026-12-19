<?php

use App\Models\Invoice;
use App\Models\SubscriptionPlan;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

/**
 * A cobrança da fatura sai ligada ao cliente da instituição na AbacatePay
 * (nome, CNPJ, e-mail): a página de pagamento vem preenchida e o pagador não
 * precisa digitar CPF/CNPJ para gerar o QR Code.
 */

beforeEach(function () {
    Cache::flush();
    $this->plan = SubscriptionPlan::forceCreate([
        'name' => 'Terceiro Setor', 'price' => 349.90, 'is_active' => true, 'is_courtesy' => false,
        'target_audience' => 'ngo', 'abacatepay_product_id' => 'prod_x',
    ]);
    $this->mkTenant = function (?string $doc) {
        $t = Tenant::factory()->create(['type' => 'ngo', 'name' => 'Conselho Comunitário Teste', 'plan_id' => $this->plan->id, 'subscription_status' => 'active', 'document' => $doc]);
        $u = User::factory()->create(['tenant_id' => $t->id, 'role' => 'ngo', 'status' => 'active', 'email' => 'conselho_' . uniqid() . '@example.org']);
        $inv = Invoice::withoutGlobalScopes()->create([
            'tenant_id' => $t->id, 'plan_id' => $this->plan->id, 'amount_cents' => 34990, 'description' => 'Assinatura',
            'status' => 'open', 'period_start' => now()->toDateString(), 'period_end' => now()->addMonth()->toDateString(), 'due_date' => now()->toDateString(),
        ]);
        return [$t, $u, $inv];
    };
});

it('reaproveita o cliente que já existe na AbacatePay e manda o customerId na cobrança', function () {
    Http::fake([
        '*customers/get*'    => Http::response(['success' => true, 'data' => ['id' => 'cust_existente', 'taxId' => '04213444000166']]),
        '*customers/create*' => Http::response(['success' => true, 'data' => ['id' => 'cust_novo']]),
        '*checkouts/create*' => Http::response(['success' => true, 'data' => ['id' => 'bill_1', 'url' => 'https://app.abacatepay.com/pay/bill_1']]),
    ]);
    [$t, $u, $inv] = ($this->mkTenant)('04.213.444/0001-66');

    $this->actingAs($u)->post(route('client.invoices.pay', $inv->id))
        ->assertRedirect('https://app.abacatepay.com/pay/bill_1');

    Http::assertSent(fn (Request $r) => str_contains($r->url(), 'customers/get') && str_contains($r->url(), 'taxId=04213444000166'));
    Http::assertNotSent(fn (Request $r) => str_contains($r->url(), 'customers/create'));
    Http::assertSent(fn (Request $r) => str_contains($r->url(), 'checkouts/create') && ($r['customerId'] ?? null) === 'cust_existente');
});

it('cria o cliente com os dados da instituição quando ainda não existe, e guarda para as próximas faturas', function () {
    Http::fake([
        '*customers/get*'    => Http::response(['success' => false, 'error' => 'Customer not found'], 404),
        '*customers/create*' => Http::response(['success' => true, 'data' => ['id' => 'cust_novo']]),
        '*checkouts/create*' => Http::response(['success' => true, 'data' => ['id' => 'bill_2', 'url' => 'https://app.abacatepay.com/pay/bill_2']]),
    ]);
    [$t, $u, $inv] = ($this->mkTenant)('04.213.444/0001-66');

    $this->actingAs($u)->post(route('client.invoices.pay', $inv->id));
    $this->actingAs($u)->post(route('client.invoices.pay', $inv->id)); // 2ª vez: usa o guardado

    Http::assertSent(fn (Request $r) => str_contains($r->url(), 'customers/create')
        && $r['taxId'] === '04213444000166'
        && $r['name'] === 'Conselho Comunitário Teste'
        && $r['email'] === $u->email);
    expect(collect(Http::recorded())->filter(fn ($p) => str_contains($p[0]->url(), 'customers/create'))->count())->toBe(1);
    Http::assertSent(fn (Request $r) => str_contains($r->url(), 'checkouts/create') && ($r['customerId'] ?? null) === 'cust_novo');
});

it('sem CNPJ cadastrado, ou se a AbacatePay falhar no cliente, a cobrança sai como antes', function () {
    Http::fake([
        '*customers/*'       => Http::response(['success' => false], 500),
        '*checkouts/create*' => Http::response(['success' => true, 'data' => ['id' => 'bill_3', 'url' => 'https://app.abacatepay.com/pay/bill_3']]),
    ]);

    [$t1, $u1, $inv1] = ($this->mkTenant)(null);
    $this->actingAs($u1)->post(route('client.invoices.pay', $inv1->id))->assertRedirect('https://app.abacatepay.com/pay/bill_3');

    [$t2, $u2, $inv2] = ($this->mkTenant)('04.213.444/0001-66');
    $this->actingAs($u2)->post(route('client.invoices.pay', $inv2->id))->assertRedirect('https://app.abacatepay.com/pay/bill_3');

    Http::assertSent(fn (Request $r) => str_contains($r->url(), 'checkouts/create') && !isset($r['customerId']));
});

it('se a AbacatePay recusar a cobrança com o cliente, tenta de novo sem ele e o link sai', function () {
    Http::fake([
        '*customers/get*'    => Http::response(['success' => true, 'data' => ['id' => 'cust_apagado']]),
        '*checkouts/create*' => function (Request $r) {
            return isset($r['customerId'])
                ? Http::response(['success' => false, 'error' => 'Customer not found'], 404)
                : Http::response(['success' => true, 'data' => ['id' => 'bill_4', 'url' => 'https://app.abacatepay.com/pay/bill_4']]);
        },
    ]);
    [$t, $u, $inv] = ($this->mkTenant)('04.213.444/0001-66');

    $this->actingAs($u)->post(route('client.invoices.pay', $inv->id))
        ->assertRedirect('https://app.abacatepay.com/pay/bill_4');
});
