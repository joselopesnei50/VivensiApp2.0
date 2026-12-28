<?php

// ── Projetos & Tarefas ────────────────────────────────────────────────────────
Route::middleware(['auth', 'subscription'])->group(function () {
    // Projetos
    Route::get('/projects',              [App\Http\Controllers\ProjectController::class, 'index']);
    Route::get('/projects/archived',     [App\Http\Controllers\ProjectController::class, 'archived'])->name('projects.archived');
    Route::get('/projects/create',       [App\Http\Controllers\ProjectController::class, 'create']);
    Route::post('/projects',             [App\Http\Controllers\ProjectController::class, 'store'])->middleware('throttle:web_write');
    Route::get('/projects/details/{id}', [App\Http\Controllers\ProjectController::class, 'show'])->name('projects.show');
    Route::get('/projects/{id}',         [App\Http\Controllers\ProjectController::class, 'show']);
    Route::get('/projects/{id}/edit',    [App\Http\Controllers\ProjectController::class, 'edit']);
    Route::put('/projects/{id}',         [App\Http\Controllers\ProjectController::class, 'update']);
    Route::post('/projects/{id}/archive',   [App\Http\Controllers\ProjectController::class, 'archive'])->name('projects.archive')->middleware('throttle:web_write');
    Route::post('/projects/{id}/unarchive', [App\Http\Controllers\ProjectController::class, 'unarchive'])->name('projects.unarchive')->middleware('throttle:web_write');
    Route::post('/projects/{id}/members',             [App\Http\Controllers\ProjectController::class, 'addMember']);
    Route::post('/projects/{id}/members/credential',  [App\Http\Controllers\ProjectController::class, 'addMemberCredential']);
    Route::post('/projects/{id}/members/credenciado', [App\Http\Controllers\ProjectController::class, 'addMemberCredenciado'])->name('projects.members.credenciado');
    Route::delete('/projects/{id}/members/{memberId}', [App\Http\Controllers\ProjectController::class, 'removeMember']);
    Route::post('/projects/people/global',            [App\Http\Controllers\ProjectController::class, 'storeGlobalPerson'])->name('projects.people.store.global');
    Route::post('/projects/people/import',            [App\Http\Controllers\ProjectController::class, 'importPeople'])->name('projects.people.import.global');
    Route::post('/projects/{id}/people',              [App\Http\Controllers\ProjectController::class, 'storePerson'])->name('projects.people.store');
    Route::delete('/projects/{id}/people/{personId}', [App\Http\Controllers\ProjectController::class, 'destroyPerson'])->name('projects.people.destroy');
    // Detalhes completos do inscrito (2026-08-06) — Manager nao tem modulo
    // Beneficiarios, entao precisa de endpoint proprio pra ver todos os campos
    // + custom fields do landing lead (match por phone).
    Route::get('/projects/{id}/people/{personId}',    [App\Http\Controllers\ProjectController::class, 'showPerson'])->name('projects.people.show');
    Route::post('/projects/{id}/broadcast',           [App\Http\Controllers\ProjectController::class, 'createBroadcastList'])->name('projects.broadcast.create');
    Route::get('/projects/{id}/kanban',               [App\Http\Controllers\TaskController::class, 'kanban']);
    Route::get('/projects/{id}/export-pdf',           [App\Http\Controllers\ProjectController::class, 'exportPdf'])->name('projects.export.pdf')->middleware('throttle:web_export');

    // Timeline
    Route::post('/projects/{id}/timeline',              [App\Http\Controllers\ProjectTimelineController::class, 'store'])->name('projects.timeline.store');
    Route::delete('/projects/{id}/timeline/{recordId}', [App\Http\Controllers\ProjectTimelineController::class, 'destroy'])->name('projects.timeline.destroy');

    // Diário de Evolução (Logs)
    Route::post('/projects/{id}/logs',            [App\Http\Controllers\ProjectLogController::class, 'store'])->name('projects.logs.store');
    Route::delete('/projects/{id}/logs/{logId}',  [App\Http\Controllers\ProjectLogController::class, 'destroy'])->name('projects.logs.destroy');
    Route::post('/projects/{id}/logs/summary',    [App\Http\Controllers\ProjectLogController::class, 'generateSummary'])->name('projects.logs.summary')->middleware('throttle:web_ai');
    Route::get('/projects/{id}/logs/summary-status', [App\Http\Controllers\ProjectLogController::class, 'summaryStatus'])->name('projects.logs.summary-status');

    // Planejamento estrategico (Fase 1 — atras de feature flag
    // PROJECT_PLANNING_ENABLED, controlado em config/planning.php)
    Route::get('/projects/{id}/planning',                            [App\Http\Controllers\ProjectPlanningController::class, 'show'])->name('projects.planning.show');
    Route::put('/projects/{id}/planning',                            [App\Http\Controllers\ProjectPlanningController::class, 'updateOverview'])->name('projects.planning.update')->middleware('throttle:web_write');
    Route::post('/projects/{id}/planning/goals',                     [App\Http\Controllers\ProjectPlanningController::class, 'storeGoal'])->name('projects.planning.goals.store')->middleware('throttle:web_write');
    Route::put('/projects/{id}/planning/goals/{goalId}',             [App\Http\Controllers\ProjectPlanningController::class, 'updateGoal'])->name('projects.planning.goals.update')->middleware('throttle:web_write');
    Route::delete('/projects/{id}/planning/goals/{goalId}',          [App\Http\Controllers\ProjectPlanningController::class, 'destroyGoal'])->name('projects.planning.goals.destroy')->middleware('throttle:web_write');
    Route::post('/projects/{id}/planning/milestones',                [App\Http\Controllers\ProjectPlanningController::class, 'storeMilestone'])->name('projects.planning.milestones.store')->middleware('throttle:web_write');
    Route::put('/projects/{id}/planning/milestones/{milestoneId}',   [App\Http\Controllers\ProjectPlanningController::class, 'updateMilestone'])->name('projects.planning.milestones.update')->middleware('throttle:web_write');
    Route::delete('/projects/{id}/planning/milestones/{milestoneId}',[App\Http\Controllers\ProjectPlanningController::class, 'destroyMilestone'])->name('projects.planning.milestones.destroy')->middleware('throttle:web_write');

    // ── Etapas de Projeto (project_stages) ────────────────────────────────
    // Rotas com paths fixos ANTES de {stageId} — evita Laravel confundir
    // "reorder" com um id na rota /{stageId} (padrao ja provado em transactions
    // /export, inventory/import, assets/import).
    Route::get(   '/projects/{project}/stages',                       [App\Http\Controllers\ProjectStageController::class, 'index'])->name('projects.stages.index');
    Route::post(  '/projects/{project}/stages/reorder',               [App\Http\Controllers\ProjectStageController::class, 'reorder'])->name('projects.stages.reorder')->middleware('throttle:web_write');
    Route::post(  '/projects/{project}/stages',                       [App\Http\Controllers\ProjectStageController::class, 'store'])->name('projects.stages.store')->middleware('throttle:web_write');
    Route::post(  '/projects/{project}/stages/{stageId}/complete',    [App\Http\Controllers\ProjectStageController::class, 'complete'])->name('projects.stages.complete')->middleware('throttle:web_write');
    Route::get(   '/projects/{project}/stages/{stageId}',             [App\Http\Controllers\ProjectStageController::class, 'show'])->name('projects.stages.show');
    Route::put(   '/projects/{project}/stages/{stageId}',             [App\Http\Controllers\ProjectStageController::class, 'update'])->name('projects.stages.update')->middleware('throttle:web_write');
    Route::delete('/projects/{project}/stages/{stageId}',             [App\Http\Controllers\ProjectStageController::class, 'destroy'])->name('projects.stages.destroy')->middleware('throttle:web_write');

    // ── Lista de Presenca (class_sessions) ────────────────────────────────
    Route::get('/class-sessions',                                              [App\Http\Controllers\ClassSessionController::class, 'indexAll'])->name('class-sessions.index-all');
    Route::get('/projects/{project}/class-sessions',                           [App\Http\Controllers\ClassSessionController::class, 'index'])->name('class-sessions.index');
    Route::get('/projects/{project}/class-sessions/create',                    [App\Http\Controllers\ClassSessionController::class, 'create'])->name('class-sessions.create');
    Route::post('/projects/{project}/class-sessions',                          [App\Http\Controllers\ClassSessionController::class, 'store'])->name('class-sessions.store')->middleware('throttle:web_write');
    Route::get('/projects/{project}/class-sessions/{session}',                 [App\Http\Controllers\ClassSessionController::class, 'show'])->name('class-sessions.show');
    Route::get('/projects/{project}/class-sessions/{session}/edit',            [App\Http\Controllers\ClassSessionController::class, 'edit'])->name('class-sessions.edit');
    Route::put('/projects/{project}/class-sessions/{session}',                 [App\Http\Controllers\ClassSessionController::class, 'update'])->name('class-sessions.update')->middleware('throttle:web_write');
    Route::delete('/projects/{project}/class-sessions/{session}',              [App\Http\Controllers\ClassSessionController::class, 'destroy'])->name('class-sessions.destroy')->middleware('throttle:web_write');
    Route::post('/projects/{project}/class-sessions/{session}/attendance',     [App\Http\Controllers\ClassSessionController::class, 'saveAttendance'])->name('class-sessions.save-attendance')->middleware('throttle:web_write');
    Route::post('/projects/{project}/class-sessions/{session}/token/generate', [App\Http\Controllers\ClassSessionController::class, 'generateToken'])->name('class-sessions.token.generate')->middleware('throttle:web_write');
    // Carteirinha com QR: imprimir e marcar presença lendo a carteirinha
    Route::get('/projects/{project}/carteirinhas',                               [App\Http\Controllers\CarteirinhaController::class, 'print'])->name('carteirinhas.print');
    Route::post('/projects/{project}/class-sessions/{session}/carteirinha',      [App\Http\Controllers\CarteirinhaController::class, 'mark'])->name('carteirinhas.mark')->middleware('throttle:120,1');
    Route::get('/carteirinha/{code}',                                            [App\Http\Controllers\CarteirinhaController::class, 'open'])->name('carteirinhas.open')->where('code', '[0-9]{1,10}-[a-f0-9]{12}');
    Route::get('/projects/{project}/class-sessions/{session}/presencas',       [App\Http\Controllers\ClassSessionController::class, 'presencas'])->name('class-sessions.presencas')->middleware('throttle:60,1');
    Route::post('/projects/{project}/class-sessions/{session}/token/revoke',   [App\Http\Controllers\ClassSessionController::class, 'revokeToken'])->name('class-sessions.token.revoke')->middleware('throttle:web_write');
    Route::get('/projects/{project}/attendance/report',                        [App\Http\Controllers\AttendanceReportController::class, 'show'])->name('attendance.report');
    Route::get('/projects/{project}/attendance/report.csv',                    [App\Http\Controllers\AttendanceReportController::class, 'exportReport'])->name('attendance.report.csv')->middleware('throttle:web_export');
    Route::get('/projects/{project}/class-sessions/{session}/export.csv',      [App\Http\Controllers\AttendanceReportController::class, 'exportSession'])->name('class-sessions.export.csv')->middleware('throttle:web_export');

    // ── Turmas (project_classes) — camada persistente que agrupa chamadas ────
    Route::get(   '/projects/{project}/classes',                                      [App\Http\Controllers\ProjectClassController::class, 'index'])->name('projects.classes.index');
    Route::get(   '/projects/{project}/classes/create',                               [App\Http\Controllers\ProjectClassController::class, 'create'])->name('projects.classes.create');
    Route::post(  '/projects/{project}/classes',                                      [App\Http\Controllers\ProjectClassController::class, 'store'])->name('projects.classes.store')->middleware('throttle:web_write');
    Route::get(   '/projects/{project}/classes/{classId}',                              [App\Http\Controllers\ProjectClassController::class, 'show'])->name('projects.classes.show');
    Route::get(   '/projects/{project}/classes/{classId}/edit',                         [App\Http\Controllers\ProjectClassController::class, 'edit'])->name('projects.classes.edit');
    Route::put(   '/projects/{project}/classes/{classId}',                              [App\Http\Controllers\ProjectClassController::class, 'update'])->name('projects.classes.update')->middleware('throttle:web_write');
    Route::delete('/projects/{project}/classes/{classId}',                              [App\Http\Controllers\ProjectClassController::class, 'destroy'])->name('projects.classes.destroy')->middleware('throttle:web_write');
    Route::post(  '/projects/{project}/classes/{classId}/enrollments/bulk',             [App\Http\Controllers\ProjectClassController::class, 'enrollBulk'])->name('projects.classes.enroll-bulk')->middleware('throttle:web_write');
    Route::delete('/projects/{project}/classes/{classId}/enrollments/{enrollmentId}',     [App\Http\Controllers\ProjectClassController::class, 'unenroll'])->name('projects.classes.unenroll')->middleware('throttle:web_write');
    Route::post(  '/projects/{project}/classes/{classId}/generate-sessions',            [App\Http\Controllers\ProjectClassController::class, 'generateSessions'])->name('projects.classes.generate-sessions')->middleware('throttle:web_write');

    // Tarefas
    Route::get('/tasks',             [App\Http\Controllers\TaskController::class, 'index']);
    Route::get('/tasks/calendar',    [App\Http\Controllers\TaskController::class, 'calendar'])->name('tasks.calendar');
    Route::get('/tasks/create',      [App\Http\Controllers\TaskController::class, 'create']);
    Route::post('/tasks',            [App\Http\Controllers\TaskController::class, 'store'])->middleware('throttle:web_write');
    Route::post('/api/tasks/update-status', [App\Http\Controllers\TaskController::class, 'updateStatus']);
    Route::post('/api/tasks/update',        [App\Http\Controllers\TaskController::class, 'updateTask']);
    Route::post('/api/tasks/create',        [App\Http\Controllers\TaskController::class, 'createApi']);

    // Transações Financeiras
    Route::prefix('transactions')->group(function () {
        Route::get('/',              [App\Http\Controllers\TransactionController::class, 'index']);
        Route::get('/create',        [App\Http\Controllers\TransactionController::class, 'create']);
        // Rotas com paths fixos ANTES das rotas com {id} — evita Laravel
        // interpretar "export" como id na rota /{id} de baixo (causa 404).
        Route::get('/export',        [App\Http\Controllers\TransactionController::class, 'export'])->name('transactions.export')->middleware('throttle:web_export');
        Route::post('/',             [App\Http\Controllers\TransactionController::class, 'store'])->middleware('throttle:web_write');
        Route::get('/{id}/attachment', [App\Http\Controllers\TransactionController::class, 'downloadAttachment'])->name('transactions.attachment');
        Route::get('/{id}',          [App\Http\Controllers\TransactionController::class, 'show']);
        Route::put('/{id}',          [App\Http\Controllers\TransactionController::class, 'update'])->middleware('throttle:web_write');
        Route::post('/{id}/approve', [App\Http\Controllers\TransactionController::class, 'approve'])->name('transactions.approve')->middleware('throttle:web_write');
        Route::post('/{id}/reject',  [App\Http\Controllers\TransactionController::class, 'reject'])->name('transactions.reject')->middleware('throttle:web_write');
        Route::delete('/{id}',       [App\Http\Controllers\TransactionController::class, 'destroy'])->middleware('throttle:web_write');
    });
});
