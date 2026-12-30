<?php

// ── Painel Super Admin ────────────────────────────────────────────────────────
Route::middleware(['auth', 'subscription'])->group(function () {
    Route::prefix('admin')->middleware('super_admin')->group(function () {

        Route::get('/',           [App\Http\Controllers\AdminController::class, 'index'])->name('admin.dashboard');
        Route::get('/health',     [App\Http\Controllers\AdminController::class, 'serverHealth'])->name('admin.health');
        Route::get('/analytics',  [App\Http\Controllers\Admin\AnalyticsController::class, 'index'])->name('admin.analytics');
        Route::get('/custos-ia',         [App\Http\Controllers\Admin\AiCostController::class, 'index'])->name('admin.ai-costs.index');
        Route::post('/custos-ia/saldo',  [App\Http\Controllers\Admin\AiCostController::class, 'refreshBalance'])->name('admin.ai-costs.balance')->middleware('throttle:10,1');
        Route::post('/custos-ia/config', [App\Http\Controllers\Admin\AiCostController::class, 'settings'])->name('admin.ai-costs.settings')->middleware('throttle:20,1');
        Route::get('/live-users', [App\Http\Controllers\AdminController::class, 'liveUsers'])->name('admin.live_users');

        // Bruno Sandbox (teste do bot vendedor)
        Route::get('/bruno',          [App\Http\Controllers\Admin\BrunoSandboxController::class, 'index'])->name('admin.bruno.index');
        Route::post('/bruno/chat',    [App\Http\Controllers\Admin\BrunoSandboxController::class, 'chat'])->name('admin.bruno.chat');
        Route::post('/bruno/clear',   [App\Http\Controllers\Admin\BrunoSandboxController::class, 'clear'])->name('admin.bruno.clear');
        // Chat do site (Bruno no site + atendimento humano)
        // Agente SDR: plano da semana, abordagens para aprovar e atividade
        Route::get('/sdr',                              [App\Http\Controllers\Admin\SdrController::class, 'index'])->name('admin.sdr.index');
        Route::get('/sdr/status',                       [App\Http\Controllers\Admin\SdrController::class, 'status'])->name('admin.sdr.status');
        Route::post('/sdr/relatorios',                  [App\Http\Controllers\Admin\SdrController::class, 'settings'])->name('admin.sdr.settings');
        Route::post('/sdr/ligar',                       [App\Http\Controllers\Admin\SdrController::class, 'toggle'])->name('admin.sdr.toggle');
        Route::post('/sdr/plano',                       [App\Http\Controllers\Admin\SdrController::class, 'proposePlan'])->name('admin.sdr.plan')->middleware('throttle:6,1');
        Route::post('/sdr/plano/{plan}/aprovar',        [App\Http\Controllers\Admin\SdrController::class, 'approvePlan'])->name('admin.sdr.plan.approve')->whereNumber('plan');
        Route::post('/sdr/rodar',                       [App\Http\Controllers\Admin\SdrController::class, 'runNow'])->name('admin.sdr.run')->middleware('throttle:3,1');
        Route::post('/sdr/{target}/aprovar',            [App\Http\Controllers\Admin\SdrController::class, 'approve'])->name('admin.sdr.approve')->whereNumber('target');
        Route::post('/sdr/{target}/enviada',            [App\Http\Controllers\Admin\SdrController::class, 'markSent'])->name('admin.sdr.sent')->whereNumber('target');
        Route::post('/sdr/{target}/respondeu',          [App\Http\Controllers\Admin\SdrController::class, 'replied'])->name('admin.sdr.replied')->whereNumber('target');
        Route::post('/sdr/{target}/descartar',          [App\Http\Controllers\Admin\SdrController::class, 'discard'])->name('admin.sdr.discard')->whereNumber('target');
        Route::post('/sdr/{target}/reescrever',         [App\Http\Controllers\Admin\SdrController::class, 'rewrite'])->name('admin.sdr.rewrite')->whereNumber('target')->middleware('throttle:10,1');

        Route::get('/chat-site',                         [App\Http\Controllers\Admin\WebChatController::class, 'index'])->name('admin.web_chat.index');
        Route::post('/chat-site/config',                 [App\Http\Controllers\Admin\WebChatController::class, 'settings'])->name('admin.web_chat.settings');
        Route::get('/chat-site/{conversation}',          [App\Http\Controllers\Admin\WebChatController::class, 'show'])->name('admin.web_chat.show')->whereNumber('conversation');
        Route::get('/chat-site/{conversation}/poll',     [App\Http\Controllers\Admin\WebChatController::class, 'poll'])->name('admin.web_chat.poll')->whereNumber('conversation');
        Route::post('/chat-site/{conversation}/responder', [App\Http\Controllers\Admin\WebChatController::class, 'reply'])->name('admin.web_chat.reply')->whereNumber('conversation')->middleware('throttle:web_write');
        Route::post('/chat-site/{conversation}/assumir', [App\Http\Controllers\Admin\WebChatController::class, 'assume'])->name('admin.web_chat.assume')->whereNumber('conversation');
        Route::post('/chat-site/{conversation}/devolver', [App\Http\Controllers\Admin\WebChatController::class, 'release'])->name('admin.web_chat.release')->whereNumber('conversation');
        Route::post('/chat-site/{conversation}/encerrar', [App\Http\Controllers\Admin\WebChatController::class, 'close'])->name('admin.web_chat.close')->whereNumber('conversation');

        Route::get('/bruno/metrics',  [App\Http\Controllers\Admin\BrunoMetricsController::class, 'index'])->name('admin.bruno.metrics');

        // Bruno Lessons — CRUD manual de conversas fechadas pra RAG lite
        Route::get('/bruno/lessons',          [App\Http\Controllers\Admin\BrunoLessonController::class, 'index'])->name('admin.bruno.lessons.index');
        Route::get('/bruno/lessons/create',   [App\Http\Controllers\Admin\BrunoLessonController::class, 'create'])->name('admin.bruno.lessons.create');
        Route::post('/bruno/lessons',         [App\Http\Controllers\Admin\BrunoLessonController::class, 'store'])->name('admin.bruno.lessons.store')->middleware('throttle:20,1');
        Route::get('/bruno/lessons/{lesson}/edit', [App\Http\Controllers\Admin\BrunoLessonController::class, 'edit'])->name('admin.bruno.lessons.edit');
        Route::put('/bruno/lessons/{lesson}', [App\Http\Controllers\Admin\BrunoLessonController::class, 'update'])->name('admin.bruno.lessons.update')->middleware('throttle:30,1');
        Route::delete('/bruno/lessons/{lesson}', [App\Http\Controllers\Admin\BrunoLessonController::class, 'destroy'])->name('admin.bruno.lessons.destroy')->middleware('throttle:20,1');

        // Destine seu IR — página pública + CRUD das 25 entidades parceiras
        Route::get(   '/destine-ir',                      [App\Http\Controllers\Admin\DestineIrController::class, 'edit'])->name('admin.destine-ir.edit');
        Route::put(   '/destine-ir',                      [App\Http\Controllers\Admin\DestineIrController::class, 'update'])->name('admin.destine-ir.update')->middleware('throttle:30,1');
        Route::post(  '/destine-ir/video',                [App\Http\Controllers\Admin\DestineIrController::class, 'uploadVideo'])->name('admin.destine-ir.video')->middleware('throttle:10,1');
        Route::post(  '/destine-ir/poster',               [App\Http\Controllers\Admin\DestineIrController::class, 'uploadPoster'])->name('admin.destine-ir.poster')->middleware('throttle:10,1');
        Route::post(  '/destine-ir/og-image',             [App\Http\Controllers\Admin\DestineIrController::class, 'uploadOgImage'])->name('admin.destine-ir.og-image')->middleware('throttle:10,1');
        Route::post(  '/destine-ir/partners',             [App\Http\Controllers\Admin\DestineIrController::class, 'storePartner'])->name('admin.destine-ir.partners.store')->middleware('throttle:30,1');
        Route::put(   '/destine-ir/partners/{partner}',   [App\Http\Controllers\Admin\DestineIrController::class, 'updatePartner'])->name('admin.destine-ir.partners.update')->middleware('throttle:30,1');
        Route::delete('/destine-ir/partners/{partner}',   [App\Http\Controllers\Admin\DestineIrController::class, 'destroyPartner'])->name('admin.destine-ir.partners.destroy')->middleware('throttle:20,1');
        Route::get(   '/destine-ir/metrics',              [App\Http\Controllers\Admin\DestineIrController::class, 'metrics'])->name('admin.destine-ir.metrics');
        Route::get(   '/destine-ir/signups',               [App\Http\Controllers\Admin\DestineIrController::class, 'signups'])->name('admin.destine-ir.signups');
        Route::get(   '/destine-ir/signups.csv',           [App\Http\Controllers\Admin\DestineIrController::class, 'signupsCsv'])->name('admin.destine-ir.signups.csv');
        Route::post(  '/destine-ir/signups/{signup}/notified', [App\Http\Controllers\Admin\DestineIrController::class, 'markSignupNotified'])->name('admin.destine-ir.signups.notified')->middleware('throttle:30,1');

        // Bruno Handoffs — inbox pro time humano assumir leads escalados pelo Bruno
        Route::get('/bruno/handoffs',                     [App\Http\Controllers\Admin\BrunoHandoffController::class, 'index'])->name('admin.bruno.handoffs.index');
        Route::get('/bruno/handoffs/{handoff}',           [App\Http\Controllers\Admin\BrunoHandoffController::class, 'show'])->name('admin.bruno.handoffs.show');
        Route::post('/bruno/handoffs/{handoff}/assume',   [App\Http\Controllers\Admin\BrunoHandoffController::class, 'assume'])->name('admin.bruno.handoffs.assume')->middleware('throttle:30,1');
        Route::post('/bruno/handoffs/{handoff}/resolve',  [App\Http\Controllers\Admin\BrunoHandoffController::class, 'resolve'])->name('admin.bruno.handoffs.resolve')->middleware('throttle:30,1');

        // WhatsApp Cloud API — Consumo / Faturamento (Fase 5.1 tracking)
        Route::get('/whatsapp-billing', [App\Http\Controllers\Admin\WhatsappBillingController::class, 'index'])->name('admin.whatsapp.billing');

        // Faturas — gestão consolidada
        Route::get( '/faturas',                     [App\Http\Controllers\Admin\InvoicesController::class, 'index'])->name('admin.invoices.index');
        Route::post('/faturas/{invoice}/pay',       [App\Http\Controllers\Admin\InvoicesController::class, 'markPaid'])->name('admin.invoices.mark-paid');
        Route::post('/faturas/{invoice}/cancel',    [App\Http\Controllers\Admin\InvoicesController::class, 'cancel'])->name('admin.invoices.cancel');

        // Conformidade: editor de thresholds globais
        Route::get('/conformidade', [App\Http\Controllers\Admin\ConformidadeAdminController::class, 'index'])->name('admin.conformidade.index');
        Route::put('/conformidade/regra/{regra}', [App\Http\Controllers\Admin\ConformidadeAdminController::class, 'update'])->name('admin.conformidade.regra.update');

        // Radar de Editais — curadoria
        Route::get('/radar',                       [App\Http\Controllers\Admin\RadarAdminController::class, 'index'])->name('admin.radar.index');
        Route::get('/radar/qualidade',             [App\Http\Controllers\Admin\RadarAdminController::class, 'qualidade'])->name('admin.radar.qualidade');
        Route::put('/radar/{finding}/aprovar',     [App\Http\Controllers\Admin\RadarAdminController::class, 'aprovar'])->name('admin.radar.aprovar');
        Route::put('/radar/{finding}/rejeitar',    [App\Http\Controllers\Admin\RadarAdminController::class, 'rejeitar'])->name('admin.radar.rejeitar');

        // Tenants
        Route::get('/tenants',             [App\Http\Controllers\AdminController::class, 'tenants'])->name('admin.tenants.index');
        Route::get('/tenants/create',      [App\Http\Controllers\AdminController::class, 'createTenant'])->name('admin.tenants.create');
        Route::post('/tenants',            [App\Http\Controllers\AdminController::class, 'storeTenant'])->name('admin.tenants.store');
        Route::get('/tenants/{id}',        [App\Http\Controllers\AdminController::class, 'showTenant'])->name('admin.tenants.show');
        Route::get('/tenants/{id}/contrato-adesao', [App\Http\Controllers\AdminController::class, 'downloadAdesaoContract'])->name('admin.tenants.adesao-pdf');
        Route::post('/tenants/{id}/suspend',  [App\Http\Controllers\AdminController::class, 'suspendTenant'])->name('admin.tenants.suspend');
        Route::post('/tenants/{id}/activate', [App\Http\Controllers\AdminController::class, 'activateTenant'])->name('admin.tenants.activate');
        Route::delete('/tenants/{id}',     [App\Http\Controllers\AdminController::class, 'destroyTenant'])->name('admin.tenants.destroy');
        Route::post('/tenants/{id}/email-quota', [App\Http\Controllers\AdminController::class, 'updateEmailQuota'])->name('admin.tenants.email_quota');
        Route::post('/tenants/{id}/change-plan',  [App\Http\Controllers\AdminController::class, 'changeTenantPlan'])->name('admin.tenants.change_plan');
        Route::post('/tenants/{id}/custom-domain-addon', [App\Http\Controllers\AdminController::class, 'toggleCustomDomainAddon'])->name('admin.tenants.custom_domain_addon');

        // Academy
        Route::resource('academy', App\Http\Controllers\Admin\AcademyController::class, ['as' => 'admin'])->except(['show']);
        Route::post('academy/{id}/destaque', [App\Http\Controllers\Admin\AcademyController::class, 'feature'])->whereNumber('id')->name('admin.academy.feature');
        Route::post('academy/{id}/mover',    [App\Http\Controllers\Admin\AcademyController::class, 'move'])->whereNumber('id')->name('admin.academy.move');
        Route::get('academy/{course}/modules',      [App\Http\Controllers\Admin\AcademyModuleController::class, 'index'])->name('admin.academy.modules.index');
        Route::post('academy/{course}/modules',     [App\Http\Controllers\Admin\AcademyModuleController::class, 'storeModule'])->name('admin.academy.modules.store');
        Route::put('academy/modules/{id}',          [App\Http\Controllers\Admin\AcademyModuleController::class, 'updateModule'])->name('admin.academy.modules.update');
        Route::delete('academy/modules/{id}',       [App\Http\Controllers\Admin\AcademyModuleController::class, 'destroyModule'])->name('admin.academy.modules.destroy');
        Route::post('academy/modules/{module}/lessons', [App\Http\Controllers\Admin\AcademyModuleController::class, 'storeLesson'])->name('admin.academy.lessons.store');
        Route::put('academy/lessons/{id}',          [App\Http\Controllers\Admin\AcademyModuleController::class, 'updateLesson'])->name('admin.academy.lessons.update');
        Route::delete('academy/lessons/{id}',       [App\Http\Controllers\Admin\AcademyModuleController::class, 'destroyLesson'])->name('admin.academy.lessons.destroy');

        // Equipe interna
        Route::get('/team',       [App\Http\Controllers\Admin\AdminTeamController::class, 'index'])->name('admin.team.index');
        Route::get('/team/{id}',  [App\Http\Controllers\Admin\AdminTeamController::class, 'profile'])->name('admin.team.profile');
        Route::post('/team',      [App\Http\Controllers\Admin\AdminTeamController::class, 'store'])->name('admin.team.store');
        Route::delete('/team/{id}', [App\Http\Controllers\Admin\AdminTeamController::class, 'destroy'])->name('admin.team.destroy');

        // Configurações do sistema
        Route::get('/settings',  [App\Http\Controllers\AdminSettingsController::class, 'index']);
        Route::post('/settings', [App\Http\Controllers\AdminSettingsController::class, 'store'])->middleware('throttle:20,1');

        // Logs & Suporte
        Route::get('/email-logs',  [App\Http\Controllers\AdminController::class, 'emailLogs'])->name('admin.email_logs');
        Route::get('/audit-logs',  [App\Http\Controllers\AdminController::class, 'auditLogs'])->name('admin.audit_logs');
        Route::get('/chat',       [App\Http\Controllers\InternalChatController::class, 'index'])->name('admin.chat');
        Route::get('/support',    [App\Http\Controllers\SupportController::class, 'adminIndex'])->name('admin.support.index');

        // Bot de Gestão Interna
        Route::get('/bot',                   [App\Http\Controllers\Admin\BotController::class, 'index'])->name('admin.bot');
        Route::post('/bot/settings',         [App\Http\Controllers\Admin\BotController::class, 'save'])->name('admin.bot.save');
        Route::post('/bot/atendimento',      [App\Http\Controllers\Admin\BotController::class, 'saveAtendimento'])->name('admin.bot.atendimento.save');
        Route::post('/bot/users/{id}/phone', [App\Http\Controllers\Admin\BotController::class, 'updateUserPhone'])->name('admin.bot.user.phone');
        Route::post('/bot/instance/create',  [App\Http\Controllers\Admin\BotController::class, 'createInstance'])->name('admin.bot.instance.create')->middleware('throttle:5,1');
        Route::get('/bot/instance/qr',       [App\Http\Controllers\Admin\BotController::class, 'getQrCode'])->name('admin.bot.instance.qr');
        Route::get('/bot/instance/status',   [App\Http\Controllers\Admin\BotController::class, 'getInstanceStatus'])->name('admin.bot.instance.status');

        // Planos de Assinatura
        // Adicionais (número extra no bot, pacote de e-mails)
        Route::get('/adicionais', [App\Http\Controllers\Admin\AddonController::class, 'index'])->name('admin.addons.index');
        Route::post('/adicionais/catalogo/{addon}', [App\Http\Controllers\Admin\AddonController::class, 'updateCatalog'])->whereNumber('addon')->name('admin.addons.catalog');
        Route::post('/adicionais/organizacao/{tenant}/{addon}', [App\Http\Controllers\Admin\AddonController::class, 'setTenantQuantity'])->whereNumber('tenant')->whereNumber('addon')->name('admin.addons.tenant');

        Route::resource('/plans', App\Http\Controllers\Admin\SubscriptionPlanController::class)->except(['show'])->names([
            'index'   => 'admin.plans.index',
            'create'  => 'admin.plans.create',
            'store'   => 'admin.plans.store',
            'edit'    => 'admin.plans.edit',
            'update'  => 'admin.plans.update',
            'destroy' => 'admin.plans.destroy',
        ]);

        // CMS Blog
        Route::get('/blog-pauta',                           [App\Http\Controllers\Admin\BlogPautaController::class, 'index'])->name('admin.blog.pauta.index');
        Route::post('/blog-pauta/config',                   [App\Http\Controllers\Admin\BlogPautaController::class, 'saveConfig'])->name('admin.blog.pauta.config');
        Route::post('/blog-pauta/sugerir',                  [App\Http\Controllers\Admin\BlogPautaController::class, 'suggest'])->name('admin.blog.pauta.suggest')->middleware('throttle:4,1');
        Route::post('/blog-pauta/aprovar-todas',            [App\Http\Controllers\Admin\BlogPautaController::class, 'approveAll'])->name('admin.blog.pauta.approve-all');
        Route::post('/blog-pauta',                          [App\Http\Controllers\Admin\BlogPautaController::class, 'store'])->name('admin.blog.pauta.store');
        Route::post('/blog-pauta/{pauta}/editar',           [App\Http\Controllers\Admin\BlogPautaController::class, 'update'])->whereNumber('pauta')->name('admin.blog.pauta.update');
        Route::get('/blog-pauta/{pauta}/previa',            [App\Http\Controllers\Admin\BlogPautaController::class, 'preview'])->whereNumber('pauta')->name('admin.blog.pauta.preview');
        Route::post('/blog-pauta/{pauta}/aprovar',          [App\Http\Controllers\Admin\BlogPautaController::class, 'approve'])->whereNumber('pauta')->name('admin.blog.pauta.approve');
        Route::post('/blog-pauta/{pauta}/descartar',        [App\Http\Controllers\Admin\BlogPautaController::class, 'discard'])->whereNumber('pauta')->name('admin.blog.pauta.discard');
        Route::post('/blog-pauta/{pauta}/escrever',         [App\Http\Controllers\Admin\BlogPautaController::class, 'write'])->whereNumber('pauta')->name('admin.blog.pauta.write')->middleware('throttle:6,1');
        Route::post('/blog-pauta/{pauta}/aprovar-texto',    [App\Http\Controllers\Admin\BlogPautaController::class, 'approveText'])->whereNumber('pauta')->name('admin.blog.pauta.approve-text');
        Route::post('/blog-pauta/{pauta}/desagendar',       [App\Http\Controllers\Admin\BlogPautaController::class, 'unschedule'])->whereNumber('pauta')->name('admin.blog.pauta.unschedule');
        Route::get('/blog-comentarios',                     [App\Http\Controllers\Admin\BlogCommentController::class, 'index'])->name('admin.blog.comments.index');
        Route::post('/blog-comentarios/{comment}/aprovar',  [App\Http\Controllers\Admin\BlogCommentController::class, 'approve'])->name('admin.blog.comments.approve');
        Route::post('/blog-comentarios/{comment}/recusar',  [App\Http\Controllers\Admin\BlogCommentController::class, 'reject'])->name('admin.blog.comments.reject');
        Route::post('/blog-comentarios/{comment}/responder',[App\Http\Controllers\Admin\BlogCommentController::class, 'reply'])->name('admin.blog.comments.reply');
        Route::delete('/blog-comentarios/{comment}',        [App\Http\Controllers\Admin\BlogCommentController::class, 'destroy'])->name('admin.blog.comments.destroy');
        Route::get('/blog-metrics',        [App\Http\Controllers\Admin\BlogController::class, 'metrics'])->name('admin.blog.metrics');
        Route::get('/blog-metrics/{post}', [App\Http\Controllers\Admin\BlogController::class, 'postMetrics'])->name('admin.blog.post_metrics');
        Route::resource('/blog', App\Http\Controllers\Admin\BlogController::class)->except(['show'])->names([
            'index'   => 'admin.blog.index',
            'create'  => 'admin.blog.create',
            'store'   => 'admin.blog.store',
            'edit'    => 'admin.blog.edit',
            'update'  => 'admin.blog.update',
            'destroy' => 'admin.blog.destroy',
        ]);
        Route::post('/blog/ai-draft', [App\Http\Controllers\Admin\BlogAiController::class, 'store'])
            ->name('admin.blog.ai-draft')
            ->middleware('throttle:6,1');
        Route::post('/blog/{post}/ai-retry', [App\Http\Controllers\Admin\BlogAiController::class, 'retry'])
            ->name('admin.blog.ai-retry')
            ->middleware('throttle:6,1');
        Route::post('/blog/{post}/capa', [App\Http\Controllers\Admin\BlogAiController::class, 'cover'])
            ->name('admin.blog.cover')
            ->middleware('throttle:20,1');

        // Redes sociais: posts automáticos com IA (pauta, aprovação, agenda)
        Route::get('/redes-automaticas', [App\Http\Controllers\Admin\SocialAutoController::class, 'index'])->name('admin.social-auto.index');
        Route::post('/redes-automaticas/config', [App\Http\Controllers\Admin\SocialAutoController::class, 'saveConfig'])->name('admin.social-auto.config');
        Route::post('/redes-automaticas/ligar', [App\Http\Controllers\Admin\SocialAutoController::class, 'toggle'])->name('admin.social-auto.toggle');
        Route::post('/redes-automaticas/pauta', [App\Http\Controllers\Admin\SocialAutoController::class, 'planNow'])->name('admin.social-auto.plan')->middleware('throttle:6,1');
        Route::post('/redes-automaticas/avulso', [App\Http\Controllers\Admin\SocialAutoController::class, 'createOne'])->name('admin.social-auto.create')->middleware('throttle:10,1');
        Route::post('/redes-automaticas/{post}/aprovar', [App\Http\Controllers\Admin\SocialAutoController::class, 'approve'])->whereNumber('post')->name('admin.social-auto.approve');
        Route::post('/redes-automaticas/{post}/nova-versao', [App\Http\Controllers\Admin\SocialAutoController::class, 'regenerate'])->whereNumber('post')->name('admin.social-auto.regenerate')->middleware('throttle:10,1');
        Route::post('/redes-automaticas/{post}/visual', [App\Http\Controllers\Admin\SocialAutoController::class, 'restyle'])->whereNumber('post')->name('admin.social-auto.restyle')->middleware('throttle:20,1');
        Route::post('/redes-automaticas/{post}/desaprovar', [App\Http\Controllers\Admin\SocialAutoController::class, 'unapprove'])->whereNumber('post')->name('admin.social-auto.unapprove');
        Route::post('/redes-automaticas/{post}/publicar-de-novo', [App\Http\Controllers\Admin\SocialAutoController::class, 'republish'])->whereNumber('post')->name('admin.social-auto.republish');
        Route::post('/redes-automaticas/{post}/descartar', [App\Http\Controllers\Admin\SocialAutoController::class, 'discard'])->whereNumber('post')->name('admin.social-auto.discard');

        // CMS Páginas
        Route::resource('/pages', App\Http\Controllers\Admin\PageController::class)->only(['index', 'edit', 'update'])->names([
            'index'  => 'admin.pages.index',
            'edit'   => 'admin.pages.edit',
            'update' => 'admin.pages.update',
        ]);

        // CMS Depoimentos
        Route::resource('/testimonials', App\Http\Controllers\Admin\TestimonialController::class)->except(['show'])->names([
            'index'   => 'admin.testimonials.index',
            'create'  => 'admin.testimonials.create',
            'store'   => 'admin.testimonials.store',
            'edit'    => 'admin.testimonials.edit',
            'update'  => 'admin.testimonials.update',
            'destroy' => 'admin.testimonials.destroy',
        ]);

        // Chat interno (API)
        Route::get('/api/chat/messages/{receiverId}', [App\Http\Controllers\InternalChatController::class, 'getMessages']);
        Route::post('/api/chat/send',                 [App\Http\Controllers\InternalChatController::class, 'sendMessage']);

        // LGPD / DPO (Arts. 18–20, 48 — Lei 13.709/2018)
        Route::get('/lgpd',                                  [App\Http\Controllers\Admin\LgpdController::class, 'index'])->name('admin.lgpd.index');
        Route::post('/lgpd/requests/{lgpdRequest}/process',  [App\Http\Controllers\Admin\LgpdController::class, 'processRequest'])->name('admin.lgpd.process');
        Route::post('/lgpd/breaches',                        [App\Http\Controllers\Admin\LgpdController::class, 'storeBreach'])->name('admin.lgpd.breach.store');
        Route::patch('/lgpd/breaches/{breach}/status',       [App\Http\Controllers\Admin\LgpdController::class, 'updateBreachStatus'])->name('admin.lgpd.breach.status');

        // Agenda Executiva
        Route::get('/executive',                     [App\Http\Controllers\Admin\ExecutiveAgendaController::class, 'index'])->name('admin.executive.index');
        Route::post('/executive/tasks',              [App\Http\Controllers\Admin\ExecutiveAgendaController::class, 'storeTask'])->name('admin.executive.task.store');
        Route::patch('/executive/tasks/{task}',      [App\Http\Controllers\Admin\ExecutiveAgendaController::class, 'updateTask'])->name('admin.executive.task.update');
        Route::delete('/executive/tasks/{task}',     [App\Http\Controllers\Admin\ExecutiveAgendaController::class, 'destroyTask'])->name('admin.executive.task.destroy');

        // Agenda de Reuniões
        Route::get('/bookings',                      [App\Http\Controllers\Admin\MeetingBookingController::class, 'index'])->name('admin.bookings.index');
        Route::patch('/bookings/{booking}/status',   [App\Http\Controllers\Admin\MeetingBookingController::class, 'updateStatus'])->name('admin.bookings.status');
        Route::patch('/bookings/{booking}/link',     [App\Http\Controllers\Admin\MeetingBookingController::class, 'updateLink'])->name('admin.bookings.link');

        // Jobs Falhados
        Route::get('/failed-jobs',                       [App\Http\Controllers\Admin\FailedJobsController::class, 'index'])->name('admin.failed-jobs.index');
        Route::post('/failed-jobs/{uuid}/retry',         [App\Http\Controllers\Admin\FailedJobsController::class, 'retry'])->name('admin.failed-jobs.retry');
        Route::post('/failed-jobs/retry-all',            [App\Http\Controllers\Admin\FailedJobsController::class, 'retryAll'])->name('admin.failed-jobs.retry-all');
        Route::delete('/failed-jobs/{uuid}',             [App\Http\Controllers\Admin\FailedJobsController::class, 'destroy'])->name('admin.failed-jobs.destroy');
        Route::delete('/failed-jobs',                    [App\Http\Controllers\Admin\FailedJobsController::class, 'flush'])->name('admin.failed-jobs.flush');

        // Dev Portal (senha separada — middleware dev_auth)
        Route::get('/dev/gate',        [App\Http\Controllers\Admin\DevController::class, 'gate'])->name('admin.dev.gate');
        Route::post('/dev/gate',       [App\Http\Controllers\Admin\DevController::class, 'authenticate'])->name('admin.dev.authenticate')->middleware('throttle:10,1');
        Route::post('/dev/logout',     [App\Http\Controllers\Admin\DevController::class, 'logout'])->name('admin.dev.logout');
        Route::get('/dev',             [App\Http\Controllers\Admin\DevController::class, 'dashboard'])->name('admin.dev.dashboard')->middleware('dev_auth');

        // E-mail Marketing (Brevo Campaigns)
        Route::get('/email-campaigns',               [App\Http\Controllers\Admin\EmailCampaignController::class, 'index'])->name('admin.email_campaigns.index');
        Route::get('/email-campaigns/create',        [App\Http\Controllers\Admin\EmailCampaignController::class, 'create'])->name('admin.email_campaigns.create');
        Route::post('/email-campaigns/upload-image', [App\Http\Controllers\Admin\EmailCampaignController::class, 'uploadImage'])->name('admin.email_campaigns.upload_image')->middleware('throttle:30,1');

        // Listas de contatos reusaveis (Opcao B — completa)
        Route::get('/email-campaigns/lists',                                 [App\Http\Controllers\Admin\EmailContactListController::class, 'index'])->name('admin.email_campaigns.lists.index');
        Route::get('/email-campaigns/lists/create',                          [App\Http\Controllers\Admin\EmailContactListController::class, 'create'])->name('admin.email_campaigns.lists.create');
        Route::post('/email-campaigns/lists',                                [App\Http\Controllers\Admin\EmailContactListController::class, 'store'])->name('admin.email_campaigns.lists.store')->middleware('throttle:20,1');
        Route::get('/email-campaigns/lists/{list}',                          [App\Http\Controllers\Admin\EmailContactListController::class, 'show'])->name('admin.email_campaigns.lists.show');
        Route::post('/email-campaigns/lists/{list}/import-csv',              [App\Http\Controllers\Admin\EmailContactListController::class, 'importCsv'])->name('admin.email_campaigns.lists.import_csv')->middleware('throttle:10,1');
        Route::post('/email-campaigns/lists/{list}/verify',                  [App\Http\Controllers\Admin\EmailContactListController::class, 'verify'])->name('admin.email_campaigns.lists.verify')->middleware('throttle:5,1');
        Route::post('/email-campaigns/lists/{list}/contacts',                [App\Http\Controllers\Admin\EmailContactListController::class, 'addContact'])->name('admin.email_campaigns.lists.contacts.add')->middleware('throttle:60,1');
        Route::delete('/email-campaigns/lists/{list}/contacts/{contact}',    [App\Http\Controllers\Admin\EmailContactListController::class, 'removeContact'])->name('admin.email_campaigns.lists.contacts.remove')->middleware('throttle:60,1');
        Route::delete('/email-campaigns/lists/{list}/bad-contacts',          [App\Http\Controllers\Admin\EmailContactListController::class, 'purgeBad'])->name('admin.email_campaigns.lists.purge_bad')->middleware('throttle:10,1');
        Route::get('/email-campaigns/lists/{list}/export',                   [App\Http\Controllers\Admin\EmailContactListController::class, 'exportCsv'])->name('admin.email_campaigns.lists.export');
        Route::delete('/email-campaigns/lists/{list}',                       [App\Http\Controllers\Admin\EmailContactListController::class, 'destroy'])->name('admin.email_campaigns.lists.destroy')->middleware('throttle:10,1');
        Route::post('/email-campaigns',              [App\Http\Controllers\Admin\EmailCampaignController::class, 'store'])->name('admin.email_campaigns.store');
        Route::get('/email-campaigns/{emailCampaign}',        [App\Http\Controllers\Admin\EmailCampaignController::class, 'show'])->name('admin.email_campaigns.show');
        Route::get('/email-campaigns/{emailCampaign}/edit',       [App\Http\Controllers\Admin\EmailCampaignController::class, 'edit'])->name('admin.email_campaigns.edit');
        Route::put('/email-campaigns/{emailCampaign}',            [App\Http\Controllers\Admin\EmailCampaignController::class, 'update'])->name('admin.email_campaigns.update')->middleware('throttle:30,1');
        Route::post('/email-campaigns/{emailCampaign}/duplicate', [App\Http\Controllers\Admin\EmailCampaignController::class, 'duplicate'])->name('admin.email_campaigns.duplicate')->middleware('throttle:20,1');
        Route::post('/email-campaigns/{emailCampaign}/send',  [App\Http\Controllers\Admin\EmailCampaignController::class, 'send'])->name('admin.email_campaigns.send');
        Route::post('/email-campaigns/{emailCampaign}/pause',  [App\Http\Controllers\Admin\EmailCampaignController::class, 'pause'])->name('admin.email_campaigns.pause')->middleware('throttle:20,1');
        Route::post('/email-campaigns/{emailCampaign}/resume', [App\Http\Controllers\Admin\EmailCampaignController::class, 'resume'])->name('admin.email_campaigns.resume')->middleware('throttle:20,1');
        Route::post('/email-campaigns/{emailCampaign}/stats', [App\Http\Controllers\Admin\EmailCampaignController::class, 'refreshStats'])->name('admin.email_campaigns.stats');
        Route::get('/email-campaigns/{emailCampaign}/debug-stats', [App\Http\Controllers\Admin\EmailCampaignController::class, 'debugStats'])->name('admin.email_campaigns.debug_stats');
        Route::delete('/email-campaigns/{emailCampaign}',     [App\Http\Controllers\Admin\EmailCampaignController::class, 'destroy'])->name('admin.email_campaigns.destroy');

        // Bruce IA — analise pre-envio (F1) e insight pos-envio (F2)
        Route::post('/email-campaigns/ai/analyze',                [App\Http\Controllers\EmailCampaignAiController::class, 'analyze'])->name('admin.email_campaigns.ai.analyze')->middleware('throttle:20,1');
        Route::get('/email-campaigns/{campaign}/ai/insight',      [App\Http\Controllers\EmailCampaignAiController::class, 'insight'])->name('admin.email_campaigns.ai.insight')->middleware('throttle:30,1');

        // Funil Comercial (dados da plataforma — sem tenant_id)
        Route::get('/sales',                              [App\Http\Controllers\Admin\SalesPipelineController::class, 'board'])->name('admin.sales.board');
        Route::post('/sales/leads',                       [App\Http\Controllers\Admin\SalesPipelineController::class, 'store'])->name('admin.sales.leads.store');
        Route::get('/sales/leads/{lead}',                 [App\Http\Controllers\Admin\SalesPipelineController::class, 'show'])->name('admin.sales.leads.show');
        Route::put('/sales/leads/{lead}',                 [App\Http\Controllers\Admin\SalesPipelineController::class, 'update'])->name('admin.sales.leads.update');
        Route::delete('/sales/leads/{lead}',              [App\Http\Controllers\Admin\SalesPipelineController::class, 'destroy'])->name('admin.sales.leads.destroy');
        Route::post('/sales/leads/{lead}/move',           [App\Http\Controllers\Admin\SalesPipelineController::class, 'move'])->name('admin.sales.leads.move');
        Route::post('/sales/leads/{lead}/convert',        [App\Http\Controllers\Admin\SalesPipelineController::class, 'convert'])->name('admin.sales.leads.convert');
        Route::post('/sales/leads/{lead}/note',           [App\Http\Controllers\Admin\SalesPipelineController::class, 'addNote'])->name('admin.sales.leads.note');
        Route::post('/sales/import/bookings',             [App\Http\Controllers\Admin\SalesPipelineController::class, 'importBookings'])->name('admin.sales.import.bookings');
    });
});
