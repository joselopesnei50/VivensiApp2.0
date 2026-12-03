<?php

use App\Models\EmailCampaign;
use App\Models\EmailCampaignRecipient;
use App\Models\MeetingBooking;
use App\Models\SystemSetting;
use App\Models\Tenant;
use App\Models\User;
use App\Models\WebChatConversation;
use App\Services\BruceAiService;
use App\Services\CampaignMail\CampaignRenderer;
use App\Services\WebChat\CampaignChatRef;
use App\Services\WebChat\WebChatService;
use Illuminate\Support\Facades\Queue;

/**
 * Link de atendimento /conversar (chat do Bruno em página própria, sem custo
 * de WhatsApp) e identificação de quem veio das campanhas de e-mail.
 */

uses(\Illuminate\Foundation\Testing\RefreshDatabase::class);

beforeEach(function () {
    $this->brunoTenant = Tenant::factory()->create(['subscription_status' => 'active']);
    SystemSetting::setValue('bruno_sales_bot_tenant_id', (string) $this->brunoTenant->id);
    SystemSetting::setValue('web_chat_enabled', '1');
    $this->withHeaders(['User-Agent' => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/130.0 Safari/537.36']);
});

function clCampaign(string $creatorRole = 'super_admin', array $attrs = []): EmailCampaign
{
    $tenant  = Tenant::factory()->create(['subscription_status' => 'active']);
    $creator = User::factory()->create(['tenant_id' => $tenant->id, 'role' => $creatorRole]);

    return EmailCampaign::withoutGlobalScopes()->create(array_merge([
        'tenant_id'       => $tenant->id,
        'created_by'      => $creator->id,
        'name'            => 'Prospecção CE',
        'subject'         => 'Sua organização está pronta para 2027?',
        'html_content'    => '<html><body><p>Olá!</p><a href="https://vivensi.app.br/conversar">Conversar agora</a> '
                           . '<a href="https://wa.me/5511955027871?text=Ol%C3%A1%21%20(c%C3%B3digo%20{codigo})">WhatsApp</a></body></html>',
        'audience_type'   => 'manual',
        'delivery_driver' => EmailCampaign::DRIVER_OWN,
        'status'          => 'sent',
        'sent_at'         => now()->subDay(),
    ], $attrs));
}

function clRecipient(EmailCampaign $c, string $email = 'contato@instituto.org.br', string $name = 'Instituto Raízes'): EmailCampaignRecipient
{
    return EmailCampaignRecipient::create([
        'email_campaign_id' => $c->id, 'email' => $email, 'name' => $name,
        'token' => \Illuminate\Support\Str::random(32), 'status' => 'sent', 'sent_at' => now()->subDay(),
        'clicked_at' => now(),
    ]);
}

it('o código do destinatário é curto, volta ao id e não aceita adulteração', function () {
    $code = CampaignChatRef::make(12345);

    expect($code)->toMatch('/^[0-9A-Z]+-[0-9A-Z]{5}$/')
        ->and(CampaignChatRef::parse($code))->toBe(12345)
        ->and(CampaignChatRef::parse(strtolower($code)))->toBe(12345)
        ->and(CampaignChatRef::parse('9IX-AAAAA'))->toBeNull()
        ->and(CampaignChatRef::parse(CampaignChatRef::make(12346)))->toBe(12346)
        ->and(CampaignChatRef::parse(substr(CampaignChatRef::make(12346), 0, -5) . substr($code, -5)))->toBeNull()
        ->and(CampaignChatRef::parse('<script>'))->toBeNull();
});

it('a página /conversar abre o chat em tela cheia e, sem chat, mostra WhatsApp e agenda', function () {
    $this->get('/conversar?origem=Instagram')->assertOk()
        ->assertSee('Fale com a', false)
        ->assertSee('vc-embedded', false)
        ->assertSee('data-origin="instagram"', false)
        ->assertDontSee('id="vc-launcher"', false)
        ->assertHeader('X-Robots-Tag', 'noindex');

    SystemSetting::setValue('web_chat_enabled', '0');
    $this->get('/conversar')->assertOk()
        ->assertSee('Falar pelo WhatsApp')
        ->assertSee(route('booking.index'), false)
        ->assertDontSee('vc-embedded', false);
});

it('quem vem do e-mail é reconhecido: saudação própria, campanha gravada e Bruno avisado', function () {
    Queue::fake();
    $campaign  = clCampaign();
    $recipient = clRecipient($campaign);
    $code      = CampaignChatRef::make($recipient->id);

    $this->get('/conversar?ref=' . strtolower($code))->assertOk()
        ->assertSee('data-ref="' . $code . '"', false)
        ->assertSee('O e-mail foi para Instituto Raízes — é você mesmo?', false)
        ->assertSee(rawurlencode('(código ' . $code . ')'), false);

    $res = $this->postJson('/chat/iniciar', ['page_url' => 'https://vivensi.app.br/conversar?ref=' . $code, 'ref' => $code])->assertCreated();
    $c = WebChatConversation::where('public_id', $res->json('conversation.id'))->first();

    expect($c->email_campaign_id)->toBe($campaign->id)
        ->and($c->email_campaign_recipient_id)->toBe($recipient->id)
        ->and($c->origin)->toBe('email')
        ->and($c->visitor_email)->toBeNull()                      // não assume que é a mesma pessoa
        ->and($res->json('messages.0.body'))->toContain('veio pelo nosso e-mail')
        ->and($recipient->refresh()->engaged_channel)->toBe('chat')
        ->and($recipient->engaged_at)->not->toBeNull();

    $captured = null;
    $mock = Mockery::mock(BruceAiService::class);
    $mock->shouldReceive('chat')->andReturnUsing(function (...$args) use (&$captured) {
        $captured = $args[7] ?? ($args['leadContext'] ?? null);
        return ['reply' => 'Oi! Você é do Instituto Raízes?'];
    });
    app()->instance(BruceAiService::class, $mock);

    $this->withHeaders(['X-Chat-Token' => $res->json('conversation.token')])
        ->postJson('/chat/' . $c->public_id . '/mensagens', ['body' => 'Oi, vi o e-mail'])->assertOk();
    app(WebChatService::class)->generateReply($c->id);

    expect($captured['note'])->toContain('CAMPANHA DE E-MAIL')
        ->toContain('Sua organização está pronta para 2027?')
        ->toContain('Instituto Raízes')
        ->toContain('contato@instituto.org.br')
        ->toContain('confirme');
});

it('código de campanha de organização cliente ou inválido não identifica ninguém', function () {
    Queue::fake();
    $clientCampaign = clCampaign('ngo');
    $r = clRecipient($clientCampaign);

    foreach ([CampaignChatRef::make($r->id), 'ZZZ-ZZZZZ'] as $ref) {
        $this->get('/conversar?ref=' . $ref)->assertOk()->assertSee('data-ref=""', false);
        $res = $this->postJson('/chat/iniciar', ['ref' => $ref, 'origem' => 'email'])->assertCreated();
        $c = WebChatConversation::where('public_id', $res->json('conversation.id'))->first();
        expect($c->email_campaign_id)->toBeNull()->and($c->origin)->toBe('email');
    }
    expect($r->refresh()->engaged_at)->toBeNull();
});

it('o e-mail da campanha leva o código no link /conversar e no texto do WhatsApp', function () {
    $campaign  = clCampaign();
    $recipient = clRecipient($campaign);
    $code      = CampaignChatRef::make($recipient->id);
    config(['campaign_mail.tracking.clicks' => false, 'campaign_mail.tracking.opens' => false]);

    $html = app(CampaignRenderer::class)->render($campaign, $recipient)['html'];
    expect($html)->toContain('https://vivensi.app.br/conversar?ref=' . $code . '&amp;origem=email')
        ->toContain('c%C3%B3digo%20' . $code)
        ->not->toContain('{codigo}');

    // Com rastreio de clique: o destino assinado já inclui o código
    config(['campaign_mail.tracking.clicks' => true]);
    $html = app(CampaignRenderer::class)->render($campaign, $recipient)['html'];
    preg_match('~u=([A-Za-z0-9_-]+)~', $html, $m);
    expect(CampaignRenderer::decodeUrl($m[1]))->toContain('/conversar?ref=' . $code);

    // Campanha de cliente: sem código e sem "(código )" sobrando
    $client = clCampaign('ngo', ['html_content' => '<p>Fale conosco (código {codigo}) <a href="https://vivensi.app.br/conversar">chat</a></p>']);
    $cr = clRecipient($client);
    config(['campaign_mail.tracking.clicks' => false]);
    $html = app(CampaignRenderer::class)->render($client, $cr)['html'];
    expect($html)->toContain('Fale conosco <a')->toContain('href="https://vivensi.app.br/conversar"')->not->toContain('?ref=');
});

it('acha o código numa mensagem de WhatsApp', function () {
    $r = clRecipient(clCampaign());
    $code = CampaignChatRef::make($r->id);

    expect(CampaignChatRef::findInText("Olá! Recebi o e-mail da Vivensi e quero saber mais. (código {$code})")?->id)->toBe($r->id)
        ->and(CampaignChatRef::findInText('Olá, código ABC-12345'))->toBeNull()
        ->and(CampaignChatRef::findInText('Oi'))->toBeNull();
});

it('o relatório da campanha mostra o funil até a reunião', function () {
    $campaign = clCampaign('super_admin', ['recipient_count' => 3, 'stat_delivered' => 3, 'stat_opens' => 2, 'stat_clicks' => 2]);
    $a = clRecipient($campaign, 'a@osc.org', 'OSC A');
    $b = clRecipient($campaign, 'b@osc.org', 'OSC B');
    clRecipient($campaign, 'c@osc.org', 'OSC C');
    CampaignChatRef::markEngaged($a, 'chat');
    CampaignChatRef::markEngaged($b, 'whatsapp');
    CampaignChatRef::markEngaged($b, 'chat'); // o primeiro canal vale
    MeetingBooking::create(['name' => 'Bia', 'email' => 'B@osc.org', 'phone' => '11999999999', 'meeting_date' => now()->addDay()->toDateString(), 'meeting_time' => '10:00', 'status' => 'pending']);

    expect(CampaignChatRef::funnel($campaign))->toBe(['conversations' => 2, 'chat' => 1, 'whatsapp' => 1, 'meetings' => 1]);

    $admin = User::withoutGlobalScopes()->find($campaign->created_by);
    $admin->forceFill(['two_factor_confirmed_at' => now()])->save();
    $this->actingAs($admin)->withSession(['2fa_verified' => true])
        ->get(route('admin.email_campaigns.show', $campaign->id))->assertOk()
        ->assertSee('Do e-mail à reunião')
        ->assertSee('Quem veio conversar')
        ->assertSee('OSC B');
});
