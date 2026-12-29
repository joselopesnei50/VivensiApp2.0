<?php

// ── Healthcheck ───────────────────────────────────────────────────────────────
Route::get('/ping',   fn () => response()->json(['status' => 'ok', 'ts' => now()->toIso8601String()]))->name('health.ping');
Route::get('/health', [App\Http\Controllers\HealthController::class, 'check'])->name('health.check');

// ── Homepage & soluções ───────────────────────────────────────────────────────
Route::get('/', [App\Http\Controllers\PublicController::class, 'welcome']);
Route::get('/solucoes/terceiro-setor',  [App\Http\Controllers\PublicController::class, 'solutionsNgo'])->name('solutions.ngo');
// Vivensi atende só o Terceiro Setor: as antigas landings redirecionam.
Route::permanentRedirect('/solucoes/gestor-projetos', '/solucoes/terceiro-setor')->name('solutions.manager');
Route::permanentRedirect('/solucoes/pessoa-comum', '/solucoes/terceiro-setor')->name('solutions.common');

// ── Agendamento público ───────────────────────────────────────────────────────
Route::prefix('agendar')->name('booking.')->group(function () {
    Route::get('/',                    [App\Http\Controllers\MeetingBookingController::class, 'index'])->name('index');
    Route::get('/slots',               [App\Http\Controllers\MeetingBookingController::class, 'slots'])->name('slots');
    Route::post('/',                   [App\Http\Controllers\MeetingBookingController::class, 'store'])->name('store')->middleware('throttle:10,1');
    Route::get('/cancelar/{token}',    [App\Http\Controllers\MeetingBookingController::class, 'cancel'])->middleware('no.referrer')->name('cancel');
});

// ── Chat do site com o Bruno ─────────────────────────────────────────────────
// Página de atendimento (link para e-mail, bio, propostas, QR code)
Route::get('/conversar', [App\Http\Controllers\WebChatController::class, 'page'])->name('web_chat.page')->middleware('throttle:60,1');
// Sem login: o visitante se identifica pelo segredo da conversa (X-Chat-Token).
Route::prefix('chat')->name('web_chat.')->group(function () {
    $c = App\Http\Controllers\WebChatController::class;
    Route::post('/iniciar', [$c, 'start'])->name('start')->middleware('throttle:web_chat_start');
    Route::get('/retomar/{conversation}', [$c, 'resume'])->name('resume')->middleware(['signed', 'throttle:web_chat_action', 'no.referrer'])->whereUuid('conversation');
    Route::whereUuid('id')->group(function () use ($c) {
        Route::get('/{id}/mensagens',   [$c, 'messages'])->name('messages')->middleware('throttle:web_chat_poll');
        Route::post('/{id}/mensagens',  [$c, 'send'])->name('send')->middleware('throttle:web_chat_send');
        Route::post('/{id}/humano',     [$c, 'human'])->name('human')->middleware('throttle:web_chat_action');
        Route::get('/{id}/horarios',    [$c, 'slots'])->name('slots')->middleware('throttle:web_chat_action');
        Route::post('/{id}/agendar',    [$c, 'book'])->name('book')->middleware('throttle:web_chat_action');
        Route::post('/{id}/link-email', [$c, 'emailLink'])->name('email_link')->middleware('throttle:web_chat_email');
    });
});

// ── Páginas CMS & LGPD ────────────────────────────────────────────────────────
Route::get('/pagina/{slug}', [App\Http\Controllers\PageController::class, 'show'])->name('public.page');
Route::view('/termos',       'legal.terms')->name('legal.terms');
Route::view('/privacidade',  'legal.privacy')->name('legal.privacy');
// Guia do app (como instalar e usar) — link dos e-mails para os clientes
Route::view('/app',          'public.app-guia')->name('app.guia');
Route::get('/lgpd/status/{code}', [App\Http\Controllers\PublicLgpdController::class, 'status'])->middleware('throttle:30,1')->name('lgpd.public-status');
Route::post('/cookie/accept',  [App\Http\Controllers\CookieConsentController::class, 'accept'])->name('cookie.accept');
Route::post('/cookie/dismiss', [App\Http\Controllers\CookieConsentController::class, 'dismiss'])->name('cookie.dismiss');
Route::post('/cookie/revoke',  [App\Http\Controllers\CookieConsentController::class, 'revoke'])->name('cookie.revoke');

// ── Idioma ────────────────────────────────────────────────────────────────────
Route::get('/lang/{locale}', function ($locale) {
    if (in_array($locale, ['pt_BR', 'es', 'en'])) {
        session()->put('locale', $locale);
    }
    return back();
})->name('lang.switch');

// ── Portal do Doador ──────────────────────────────────────────────────────────
// no.referrer aplicado em todas as rotas com {token} em URL — Fix 3 do relatório
// de segurança de 2026-07-05. Evita vazamento do token no cabeçalho Referer
// quando o doador clica em links externos dentro do portal.
Route::middleware(['throttle:30,1', 'no.referrer'])->group(function () {
    Route::get('/portal-doador/{token}',         [App\Http\Controllers\DonorPortalController::class, 'show'])->name('donor.portal');
    Route::post('/portal-doador/{token}/update', [App\Http\Controllers\DonorPortalController::class, 'update'])->name('donor.portal.update');
});
Route::middleware(['throttle:10,1', 'no.referrer'])->group(function () {
    Route::get('/portal-doador/{token}/ir-pdf',  [App\Http\Controllers\DonorPortalController::class, 'downloadIrPdf'])->name('donor.portal.pdf');
});

// ── Campanha pública ──────────────────────────────────────────────────────────
Route::get('/c/{slug}', [App\Http\Controllers\CampaignController::class, 'show']);

// ── Descadastro de e-mail marketing (LGPD art. 18) ────────────────────────────
// Token HMAC deterministico do e-mail + tenant. Sem auth. no.referrer evita
// vazar o token no Referer quando o usuario navegar depois.
Route::middleware(['throttle:30,1', 'no.referrer'])->group(function () {
    Route::get('/email/descadastro/{token}',            [App\Http\Controllers\EmailUnsubscribeController::class, 'show'])->name('public.email.unsubscribe');
    Route::post('/email/descadastro/{token}/reativar',  [App\Http\Controllers\EmailUnsubscribeController::class, 'reactivate'])->name('public.email.unsubscribe.reactivate');
    // Descadastro em 1 clique (RFC 8058) — chamado pelo Gmail/Outlook a partir do header List-Unsubscribe
    Route::post('/email/descadastro/{token}/1-clique',  [App\Http\Controllers\CampaignTrackingController::class, 'oneClickUnsubscribe'])->name('public.email.unsubscribe.one_click');
});

// ── Rastreamento das campanhas com envio próprio (pixel de abertura + clique) ─
// Throttle alto: clientes de e-mail (Gmail proxy, Apple MPP) carregam pixels em rajada.
Route::middleware(['throttle:600,1', 'no.referrer'])->group(function () {
    Route::get('/e/o/{token}', [App\Http\Controllers\CampaignTrackingController::class, 'open'])->name('campaign.track.open')->where('token', '[A-Za-z0-9]{40}(\.gif)?');
    Route::get('/e/c/{token}', [App\Http\Controllers\CampaignTrackingController::class, 'click'])->name('campaign.track.click')->where('token', '[A-Za-z0-9]{40}');
});

// ── Blog ──────────────────────────────────────────────────────────────────────
Route::get('/blog',        [App\Http\Controllers\PublicController::class, 'blogIndex'])->name('public.blog.index');
Route::get('/blog/{slug}', [App\Http\Controllers\PublicController::class, 'blogShow'])->name('public.blog.show');
Route::post('/blog/{slug}/comentarios', [App\Http\Controllers\BlogEngagementController::class, 'comment'])
    ->name('public.blog.comment')->middleware('throttle:5,10');
Route::post('/blog/{slug}/compartilhar', [App\Http\Controllers\BlogEngagementController::class, 'share'])
    ->name('public.blog.share')->middleware('throttle:30,1');

// ── Landing Pages públicas ────────────────────────────────────────────────────
Route::get('/robots.txt',      [App\Http\Controllers\LandingPageController::class, 'robots']);
Route::get('/lp-sitemap.xml',  [App\Http\Controllers\LandingPageController::class, 'sitemap']);
Route::get('/lp/{slug}',       [App\Http\Controllers\LandingPageController::class, 'renderPage']);
Route::post('/lp/{slug}/lead', [App\Http\Controllers\LandingPageController::class, 'submitLead'])->middleware('throttle:20,1');

// ── Campanha pública Destine seu IR ──────────────────────────────────────────
// Rota raiz + rota com slug de entidade parceira (rastreio de qual das 25
// entidades trouxe o visitante). Zero form, zero lead, zero oferta de produto.
Route::get('/destine-ir',          [App\Http\Controllers\DestineIrPublicController::class, 'show'])->name('destine-ir.show');
Route::post('/destine-ir/reuniao', [App\Http\Controllers\DestineIrPublicController::class, 'storeMeetingSignup'])->middleware('throttle:5,1')->name('destine-ir.meeting.store');
Route::post('/destine-ir/{slug}/reuniao', [App\Http\Controllers\DestineIrPublicController::class, 'storeMeetingSignup'])->where('slug', '[a-z0-9-]+')->middleware('throttle:5,1')->name('destine-ir.meeting.store.partner');
Route::get('/destine-ir/{slug}',   [App\Http\Controllers\DestineIrPublicController::class, 'show'])->where('slug', '[a-z0-9-]+')->name('destine-ir.partner');

// ── Portal de Transparência público ──────────────────────────────────────────
Route::get('/transparencia/{slug}/docs/{id}',     [App\Http\Controllers\TransparencyController::class, 'downloadDocument'])->middleware('throttle:120,1')->name('transparency.doc');
Route::get('/transparencia/{slug}/dados.csv',     [App\Http\Controllers\TransparencyController::class, 'openDataCsv'])->middleware('throttle:60,1')->name('transparency.opendata');
Route::get('/transparencia/{slug}/relatorio.pdf', [App\Http\Controllers\TransparencyController::class, 'publicReportPdf'])->middleware('throttle:30,1')->name('transparency.report_pdf');
Route::get('/transparencia/{slug}',               [App\Http\Controllers\TransparencyController::class, 'renderPortal'])->name('transparency.portal');

// ── SIC — Serviço de Informação ao Cidadão ───────────────────────────────────
Route::get('/transparencia/{slug}/sic',                          [App\Http\Controllers\SicController::class, 'publicForm'])->name('sic.public.form');
Route::post('/transparencia/{slug}/sic',                         [App\Http\Controllers\SicController::class, 'publicStore'])->middleware('throttle:5,1')->name('sic.public.store');
// Protocolo de 6 caracteres: limite de tentativas contra adivinhação (auditoria 26/11/2026).
Route::get('/transparencia/{slug}/sic/{protocol}',               [App\Http\Controllers\SicController::class, 'publicStatus'])->middleware('throttle:20,1')->name('sic.public.status');
Route::get('/t/{slug}',                           [App\Http\Controllers\TransparencyController::class, 'publicView'])->where('slug', '[a-z0-9\-]+')->middleware('throttle:10,1');

// ── Recibos & Certificados públicos ──────────────────────────────────────────
// no.referrer aplicado nas rotas com {token} — Fix 3 do relatório de segurança.
Route::get('/r/{token}',               [App\Http\Controllers\ReceiptController::class, 'show'])->middleware(['throttle:30,1', 'no.referrer'])->name('public.receipt');
Route::get('/validar-recibo',          [App\Http\Controllers\ReceiptController::class, 'validateForm'])->name('public.receipt.validate');
Route::post('/validar-recibo',         [App\Http\Controllers\ReceiptController::class, 'validateSubmit'])->middleware('throttle:5,1');
// Vivensi Academy — verificação pública do certificado (sem login), pelo código impresso no PDF.
Route::get('/verificar-certificado/{code?}', [App\Http\Controllers\AcademyController::class, 'verify'])
    ->where('code', '[A-Za-z0-9-]{1,40}')->middleware('throttle:30,1')->name('academy.verify');
Route::get('/validar-certificado/{uuid}', [App\Http\Controllers\HumanResourcesController::class, 'publicValidateVolunteerCertificate'])->where('uuid', '[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}')->middleware('throttle:5,1')->name('public.volunteer_certificate.validate');

// ── Assinatura de contratos pública ──────────────────────────────────────────
Route::get('/sign/{token}',  [App\Http\Controllers\ContractController::class, 'showPublic'])->middleware(['throttle:30,1', 'no.referrer'])->name('public.contract');
Route::post('/sign/{token}', [App\Http\Controllers\ContractController::class, 'sign'])->middleware(['throttle:10,1', 'no.referrer']);

// ── Chamada pública (lista de presença via token) ────────────────────────────
Route::get('/chamada/{token}',         [App\Http\Controllers\PublicAttendanceController::class, 'show'])->middleware(['throttle:30,1', 'no.referrer'])->name('public.attendance.show');
Route::post('/chamada/{token}/checkin', [App\Http\Controllers\PublicAttendanceController::class, 'checkin'])->middleware(['throttle:10,1', 'no.referrer'])->name('public.attendance.checkin');
Route::get('/chamada/{token}/ok',       [App\Http\Controllers\PublicAttendanceController::class, 'success'])->middleware(['throttle:30,1', 'no.referrer'])->name('public.attendance.ok');

// ── Rifas públicas ────────────────────────────────────────────────────────────
Route::get('/rifa/{slug}',                       [App\Http\Controllers\PublicRaffleController::class, 'show'])->name('public.raffle.show');
Route::post('/rifa/{slug}/reserve',              [App\Http\Controllers\PublicRaffleController::class, 'reserve'])->middleware('throttle:20,1')->name('public.raffle.reserve');
Route::get('/rifa/{slug}/pedido/{token}',        [App\Http\Controllers\PublicRaffleController::class, 'order'])->where('token', '[A-Za-z0-9]{40}')->middleware('throttle:60,1')->name('public.raffle.order');
// Rota /rifa/ticket/{ticket}/comprovante removida em 2026-08-31 — dead code
// (nenhuma view/email chamava). Fluxo real de comprovante e via WhatsApp
// direto pro NGO. Auditoria 2026-08-29 P3.b.2.

// ── Webhooks de pagamento ─────────────────────────────────────────────────────
Route::post('/openpix/webhook', [App\Http\Controllers\OpenPixWebhookController::class, 'receive'])->name('openpix.webhook');
