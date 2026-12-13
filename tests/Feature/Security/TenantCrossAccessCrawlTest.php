<?php

use App\Models\SystemSetting;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;

/**
 * Isolamento entre organizações (auditoria 13/12/2026).
 *
 * A administradora da ONG A percorre TODAS as rotas autenticadas usando os
 * ids dos registros da ONG B:
 *  1. nenhuma página, CSV ou JSON pode mostrar dado marcado (SENTX-) de B;
 *  2. nenhuma rota de escrita (POST/PUT/PATCH/DELETE) pode mudar, criar ou
 *     apagar dado de B, nem criar dado em A pendurado num registro de B.
 *
 * Pega também telas e rotas novas que esquecerem o filtro de organização.
 */
function tcMk(string $cls, int $tenantId, array $attrs)
{
    $m = new $cls;
    $m->forceFill(array_merge(['tenant_id' => $tenantId], $attrs));
    $m->saveQuietly();

    return $m;
}

/** ONG B cheia de dados marcados; devolve os ids por tipo de registro. */
function tcSeedB(Tenant $b, User $donaB): array
{
    $ids = [];
    $ben = tcMk(\App\Models\Beneficiary::class, $b->id, ['name' => 'SENTX-BENEFICIARIO', 'status' => 'active', 'codigo_seq' => 1, 'birth_date' => now()->subYears(8)->toDateString(), 'address' => 'SENTX-ENDERECO']);
    $ids['beneficiar'] = $ben->id;
    $att = tcMk(\App\Models\Attendance::class, $b->id, ['beneficiary_id' => $ben->id, 'user_id' => $donaB->id, 'date' => now()->subDays(40)->toDateString(), 'type' => 'Atendimento Social', 'description' => 'SENTX-EVOLUCAO', 'tipificacao_suas' => 'paefi']);
    $ids['attendance'] = $att->id;
    $ids['referral'] = tcMk(\App\Models\AttendanceReferral::class, $b->id, ['beneficiary_id' => $ben->id, 'attendance_id' => $att->id, 'destino' => 'creas', 'detalhe' => 'SENTX-DETALHE-ENC', 'created_at' => now()->subDays(40)])->id;
    $ids['complement'] = tcMk(\App\Models\AttendanceComplement::class, $b->id, ['attendance_id' => $att->id, 'user_id' => $donaB->id, 'text' => 'SENTX-COMPLEMENTO'])->id;
    $ids['review'] = tcMk(\App\Models\BeneficiaryCaseReview::class, $b->id, ['beneficiary_id' => $ben->id, 'user_id' => $donaB->id, 'orientacao' => 'SENTX-ORIENTACAO'])->id;
    $ids['family'] = DB::table('family_members')->insertGetId(['beneficiary_id' => $ben->id, 'name' => 'SENTX-FAMILIAR', 'kinship' => 'Mãe', 'created_at' => now(), 'updated_at' => now()]);

    $s = tcMk(\App\Models\StrategySession::class, $b->id, ['trigger_type' => 'manual_ui', 'status' => 'concluida', 'agenda' => 'SENTX-PAUTA',
        'proposed_action' => ['titulo' => 'SENTX-ACAO', 'acoes' => [['titulo' => 'SENTX-ACAO', 'descricao' => 'SENTX-ACAO-DESC', 'prazo_dias' => 5, 'area' => 'financeiro', 'status' => 'proposta']]]]);
    $ids['session'] = $s->id;
    $ids['message'] = tcMk(\App\Models\StrategyMessage::class, $b->id, ['strategy_session_id' => $s->id, 'agent' => 'atendimentos', 'content' => 'SENTX-FALA', 'facts_used' => [], 'confidence' => 'media'])->id;
    tcMk(\App\Models\StrategyMessage::class, $b->id, ['strategy_session_id' => $s->id, 'agent' => 'estrategista_chefe', 'content' => 'SENTX-SINTESE', 'facts_used' => [], 'confidence' => 'media']);

    $ids['donor'] = \App\Models\NgoDonor::factory()->create(['tenant_id' => $b->id, 'name' => 'SENTX-DOADOR', 'email' => 'sentx-doador@exemplo.org'])->id;
    $ids['grant'] = \App\Models\NgoGrant::factory()->create(['tenant_id' => $b->id, 'title' => 'SENTX-EDITAL'])->id;
    $ids['project'] = \App\Models\Project::factory()->create(['tenant_id' => $b->id, 'name' => 'SENTX-PROJETO'])->id;
    $ids['raffle'] = \App\Models\Raffle::factory()->create(['tenant_id' => $b->id, 'title' => 'SENTX-RIFA'])->id;
    $ids['task'] = \App\Models\Task::factory()->create(['tenant_id' => $b->id, 'title' => 'SENTX-TAREFA'])->id;
    $ids['transaction'] = \App\Models\Transaction::factory()->create(['tenant_id' => $b->id, 'description' => 'SENTX-TRANSACAO'])->id;
    $ids['chat'] = \App\Models\WhatsappChat::factory()->create(['tenant_id' => $b->id, 'contact_name' => 'SENTX-CONTATO-WA'])->id;
    tcMk(\App\Models\WhatsappMessage::class, $b->id, ['chat_id' => $ids['chat'], 'content' => 'SENTX-MSG-WA', 'direction' => 'inbound', 'message_id' => 'mB1']);
    $ids['volunteer'] = tcMk(\App\Models\Volunteer::class, $b->id, ['name' => 'SENTX-VOLUNTARIO', 'email' => 'sentx-vol@exemplo.org'])->id;
    $ids['client'] = tcMk(\App\Models\Client::class, $b->id, ['name' => 'SENTX-CLIENTE'])->id;
    $ids['lead'] = tcMk(\App\Models\Lead::class, $b->id, ['name' => 'SENTX-LEAD', 'email' => 'sentx-lead@exemplo.org'])->id;
    $ids['list'] = tcMk(\App\Models\EmailContactList::class, $b->id, ['name' => 'SENTX-LISTA'])->id;
    $ids['inventory'] = tcMk(\App\Models\InventoryItem::class, $b->id, ['name' => 'SENTX-ESTOQUE'])->id;
    $ids['campaign'] = tcMk(\App\Models\EmailCampaign::class, $b->id, ['created_by' => $donaB->id, 'name' => 'SENTX-CAMPANHA', 'subject' => 'SENTX-ASSUNTO', 'html_content' => '<p>SENTX-CONTEUDO</p>', 'audience_type' => 'manual', 'status' => 'draft'])->id;
    $ids['landing'] = tcMk(\App\Models\LandingPage::class, $b->id, ['title' => 'SENTX-LANDING', 'slug' => 'sentx-landing-b'])->id;
    $board = tcMk(\App\Models\KanbanBoard::class, $b->id, ['name' => 'SENTX-KANBAN', 'created_by' => $donaB->id]);
    $ids['board'] = $board->id;
    $col = tcMk(\App\Models\KanbanColumn::class, $b->id, ['board_id' => $board->id, 'name' => 'SENTX-COLUNA', 'position' => 1]);
    $ids['column'] = $col->id;
    $ids['card'] = tcMk(\App\Models\KanbanCard::class, $b->id, ['column_id' => $col->id, 'created_by' => $donaB->id, 'title' => 'SENTX-CARD', 'position' => 1])->id;
    $ids['employee'] = tcMk(\App\Models\Employee::class, $b->id, ['name' => 'SENTX-FUNCIONARIO', 'position' => 'x', 'salary' => 1, 'work_hours_weekly' => '40', 'contract_type' => 'clt', 'hired_at' => now()])->id;
    $ids['contract'] = tcMk(\App\Models\Contract::class, $b->id, ['title' => 'SENTX-CONTRATO', 'content' => 'SENTX-CONTRATO-TEXTO', 'signer_name' => 'SENTX-SIGNATARIO', 'token' => 'tkB'])->id;
    $ids['user'] = $donaB->id;
    $ids['team'] = $donaB->id;
    $ids['member'] = $donaB->id;

    return $ids;
}

/** Retrato dos dados de B: todas as linhas com tenant_id = B, mais filhos sem tenant_id. */
function tcSnapshot(int $tenantB): array
{
    $snap = [];
    foreach (DB::select("SELECT name FROM sqlite_master WHERE type='table' AND name NOT LIKE 'sqlite_%'") as $t) {
        $cols = Schema::getColumnListing($t->name);
        if (in_array('tenant_id', $cols, true)) {
            $snap[$t->name] = md5(json_encode(DB::table($t->name)->where('tenant_id', $tenantB)->orderBy($cols[0])->get()));
        }
    }
    $raffles = DB::table('raffles')->where('tenant_id', $tenantB)->pluck('id');
    $snap['family_members*'] = md5(json_encode(DB::table('family_members')->whereIn('beneficiary_id', DB::table('beneficiaries')->where('tenant_id', $tenantB)->pluck('id'))->get()));
    $snap['raffle_tickets*'] = md5(json_encode(DB::table('raffle_tickets')->whereIn('raffle_id', $raffles)->get()));
    $snap['users*'] = md5(json_encode(DB::table('users')->where('tenant_id', $tenantB)->get()->map(fn ($u) => collect($u)->except(['remember_token', 'last_login_at', 'last_seen_at'])->all())));

    // Linhas de QUALQUER organização penduradas em registros de B.
    $ref = [
        'attendance_id' => 'attendances', 'beneficiary_id' => 'beneficiaries', 'strategy_session_id' => 'strategy_sessions',
        'project_id' => 'projects', 'raffle_id' => 'raffles', 'ngo_donor_id' => 'ngo_donors', 'chat_id' => 'whatsapp_chats',
        'board_id' => 'kanban_boards', 'column_id' => 'kanban_columns',
    ];
    $foreign = 0;
    foreach (DB::select("SELECT name FROM sqlite_master WHERE type='table' AND name NOT LIKE 'sqlite_%'") as $t) {
        $cols = Schema::getColumnListing($t->name);
        if (! in_array('tenant_id', $cols, true)) {
            continue;
        }
        foreach ($ref as $fk => $parent) {
            if (in_array($fk, $cols, true) && $parent !== $t->name) {
                $foreign += DB::table($t->name)->where('tenant_id', '!=', $tenantB)
                    ->whereIn($fk, DB::table($parent)->where('tenant_id', $tenantB)->pluck('id'))->count();
            }
        }
    }
    $snap['pendurados_em_B'] = $foreign;

    return $snap;
}

function tcCtx(string $papel = 'ngo'): array
{
    Http::fake();
    Mail::fake();
    Queue::fake();
    Notification::fake();
    Bus::fake();
    Storage::fake('public');
    Storage::fake('local');
    config(['strategy_room.enabled' => true]);
    SystemSetting::setValue('deepseek_api_key', 'sk-test', 'api');

    $a = Tenant::factory()->create(['subscription_status' => 'active', 'name' => 'ONG A', 'type' => 'ngo']);
    $donaA = User::factory()->create(['tenant_id' => $a->id, 'role' => $papel, 'name' => 'Pessoa A']);
    $b = Tenant::factory()->create(['subscription_status' => 'active', 'name' => 'ONG B', 'type' => 'ngo']);
    $donaB = User::factory()->create(['tenant_id' => $b->id, 'role' => 'ngo', 'name' => 'SENTX-DONA-B', 'email' => 'sentx-donab@exemplo.org']);

    return [$a, $donaA, $b, $donaB, tcSeedB($b, $donaB)];
}

/** Id de B para o parâmetro da rota, pelo nome do parâmetro ou pelo trecho da URL antes dele. */
function tcParam(string $uri, string $param, array $ids): string
{
    if (str_contains(strtolower($param), 'codigo')) {
        return 'B-00001';
    }
    $antes = strtolower((string) preg_replace('#\{' . preg_quote($param, '#') . '\??\}.*$#', '', $uri));
    $ultimo = collect(explode('/', trim($antes, '/')))->last() ?? '';
    foreach ([strtolower($param), $ultimo] as $pista) {
        foreach ($ids as $k => $v) {
            if ($pista !== '' && $pista !== 'id' && str_contains($pista, $k)) {
                return (string) $v;
            }
        }
    }
    foreach ([['strategy', 'session'], ['kanban', 'card'], ['social', 'campaign'], ['email', 'campaign']] as [$p, $k]) {
        if (str_contains($antes, $p)) {
            return (string) $ids[$k];
        }
    }

    return (string) $ids['beneficiar'];
}

function tcRotas(array $metodos): array
{
    $out = [];
    foreach (Route::getRoutes() as $r) {
        if (! array_intersect($metodos, $r->methods())) {
            continue;
        }
        $mw = implode(',', array_filter($r->gatherMiddleware(), 'is_string'));
        if (! str_contains($mw, 'auth') || str_contains($mw, 'sanctum')) {
            continue;
        }
        if (preg_match('#logout|sse|stream|impersonat#i', $r->uri())) {
            continue;
        }
        $out[] = $r;
    }

    return $out;
}

it('outra organização não vê nenhum dado da ONG B em página, CSV ou JSON', function (string $papel) {
    [$a, $donaA, $b, $donaB, $ids] = tcCtx($papel);

    $vazamentos = [];
    $abertas = 0;
    foreach (tcRotas(['GET']) as $r) {
        $uri = $r->uri();
        $url = '/' . ltrim(preg_replace_callback('#\{([^}?]+)\??\}#', fn ($m) => tcParam($uri, $m[1], $ids), $uri), '/');
        try {
            $resp = $this->withoutMiddleware([\App\Http\Middleware\RequireTwoFactor::class, \Illuminate\Routing\Middleware\ThrottleRequests::class, \App\Http\Middleware\ThrottleRequestsPerRoute::class])->actingAs($donaA, 'web')->get($url);
            $abertas++;
            $base = $resp->baseResponse;
            $body = $base instanceof \Symfony\Component\HttpFoundation\StreamedResponse ? $resp->streamedContent() : (string) $resp->getContent();
        } catch (\Throwable $e) {
            continue;
        }
        if (preg_match_all('#SENTX-[A-Z\-]+|sentx-[a-z]+@exemplo\.org#', $body, $m)) {
            $vazamentos[] = $url . ' (' . $resp->getStatusCode() . ') → ' . implode(' ', array_unique($m[0]));
        }
    }

    expect($abertas)->toBeGreaterThan(300);
    expect($vazamentos)->toBe([]);
})->with(['administração de outra ONG' => 'ngo', 'coordenação de outra ONG' => 'manager', 'super admin da Vivensi' => 'super_admin']);

it('outra organização não altera, cria nem apaga nada da ONG B por nenhuma rota de escrita', function (string $papel) {
    [$a, $donaA, $b, $donaB, $ids] = tcCtx($papel);
    $antes = tcSnapshot($b->id);

    $payload = [
        'text' => 'SENTX-W', 'question' => 'SENTX-W pergunta?', 'agent' => 'financeiro', 'motivo' => 'motivo de teste com mais de dez letras',
        'name' => 'SENTX-W', 'title' => 'SENTX-W', 'titulo' => 'SENTX-W', 'description' => 'SENTX-W', 'descricao' => 'SENTX-W', 'content' => 'SENTX-W',
        'retorno_obs' => 'SENTX-W', 'date' => '2026-12-01', 'type' => 'Atendimento Social', 'status' => 'active', 'prazo_dias' => 5,
        'amount' => 10, 'email' => 'w@exemplo.org', 'subject' => 'SENTX-W', 'decisao' => 'aprovar', 'column_id' => $ids['column'], 'position' => 1,
        'agenda' => 'SENTX-W', 'tipificacao_suas' => 'paif', 'gratuito' => 1, 'ids' => [$ids['beneficiar']], 'action' => 'delete',
        'role' => 'employee', 'phone' => '16999990000', 'feedback' => 'util', 'company_name' => 'SENTX-W', 'stage' => 'negociacao', 'access_level' => 'view',
    ];

    $tentadas = 0;
    $mudancas = [];
    foreach (tcRotas(['POST', 'PUT', 'PATCH', 'DELETE']) as $r) {
        $uri = $r->uri();
        if (! str_contains($uri, '{')) {
            continue;
        }
        $url = '/' . ltrim(preg_replace_callback('#\{([^}?]+)\??\}#', fn ($m) => tcParam($uri, $m[1], $ids), $uri), '/');
        $metodo = collect($r->methods())->first(fn ($m) => in_array($m, ['POST', 'PUT', 'PATCH', 'DELETE'], true));
        try {
            $this->withoutMiddleware([\App\Http\Middleware\RequireTwoFactor::class, \Illuminate\Foundation\Http\Middleware\VerifyCsrfToken::class, \Illuminate\Routing\Middleware\ThrottleRequests::class, \App\Http\Middleware\ThrottleRequestsPerRoute::class])
                ->actingAs($donaA, 'web')->call($metodo, $url, $payload);
            $tentadas++;
        } catch (\Throwable $e) {
            continue;
        }
        $agora = tcSnapshot($b->id);
        if ($agora !== $antes) {
            $mudancas[] = $metodo . ' ' . $url . ' → ' . implode(', ', array_keys(array_diff_assoc($agora, $antes)));
            $antes = $agora;
        }
    }

    expect($tentadas)->toBeGreaterThan(150);
    expect($mudancas)->toBe([]);
})->with(['administração de outra ONG' => 'ngo', 'super admin da Vivensi' => 'super_admin']);
