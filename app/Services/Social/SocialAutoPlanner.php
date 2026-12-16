<?php

namespace App\Services\Social;

use App\Jobs\GenerateAutoSocialPostJob;
use App\Models\Post;
use App\Models\ScheduledPost;
use App\Models\SocialAccount;
use Carbon\Carbon;
use Carbon\CarbonInterface;
use RuntimeException;

/**
 * Preenche a pauta: para cada horário dos próximos dias que ainda não tem
 * post automático, cria o post (status "generating") e manda gerar em fila.
 * Datas do terceiro setor ocupam o horário do dia (ou 09:00 se não houver).
 * Nada é publicado sem aprovação: o job deixa o post "pending_approval".
 *
 * Serve à Vivensi (Super Admin, SocialAutoConfig) e às organizações do
 * painel do cliente (OrgSocialAutoConfig, scope "org", limite semanal).
 */
class SocialAutoPlanner
{
    public const ORIGIN = 'auto';
    public const MAX_PER_RUN = 10;

    /** Horários previstos entre agora (+1h) e o horizonte, já com o tipo de cada um. */
    public function upcomingSlots(array $cfg, CarbonInterface $now): array
    {
        $from = $now->copy()->addHour();
        $to = $now->copy()->addDays(max(1, min(30, (int) $cfg['horizon'])))->endOfDay();
        $slots = [];
        for ($d = $from->copy()->startOfDay(); $d <= $to; $d->addDay()) {
            foreach ($cfg['slots'] as $s) {
                if ((int) $s['dow'] !== (int) $d->dayOfWeek) continue;
                [$h, $m] = array_map('intval', explode(':', $s['time']));
                $at = $d->copy()->setTime($h, $m);
                if ($at < $from || $at > $to) continue;
                $slots[$at->format('Y-m-d H:i')] = ['at' => $at, 'type' => $s['type'], 'data' => null];
            }
        }
        if (!empty($cfg['dates'])) {
            foreach (SocialDates::between($from, $to) as $day => $info) {
                $sameDay = array_filter(array_keys($slots), fn ($k) => str_starts_with($k, $day));
                $key = $sameDay ? reset($sameDay) : $day . ' 09:00';
                $at = Carbon::createFromFormat('Y-m-d H:i', $key);
                if ($at < $from) continue;
                $slots[$key] = ['at' => $at, 'type' => 'data', 'data' => $info];
            }
        }
        ksort($slots);
        return $slots;
    }

    /** Cria os posts que faltam na pauta. Devolve quantos foram criados. */
    public function plan(?CarbonInterface $now = null, ?array $cfg = null): int
    {
        $cfg ??= SocialAutoConfig::get();
        if (empty($cfg['enabled'])) return 0;
        $now ??= now();
        $isOrg = $this->isOrg($cfg);
        $limit = $isOrg ? OrgSocialAutoConfig::remainingThisWeek((int) $cfg['tenant_id'], $now) : self::MAX_PER_RUN;
        if ($limit < 1) return 0;
        $account = $this->account($cfg);

        $taken = ScheduledPost::forTenantUnscoped((int) $cfg['tenant_id'])
            ->where('origin', self::ORIGIN)
            ->where('scheduled_at', '>=', $now->copy()->startOfDay())
            ->get(['ai_meta'])
            ->map(fn ($p) => $p->ai_meta['slot'] ?? null)->filter()->all();

        $created = 0;
        foreach ($this->upcomingSlots($cfg, $now) as $key => $slot) {
            if (in_array($key, $taken, true)) continue;
            if ($created >= min($limit, self::MAX_PER_RUN)) break;
            $this->create($cfg, $account, $slot['type'], $slot['at'], $key, $slot['data']);
            $created++;
        }
        return $created;
    }

    /** Pauta de todas as organizações com os posts automáticos ligados. */
    public function planOrgs(?CarbonInterface $now = null): array
    {
        $out = ['posts' => 0, 'erros' => []];
        foreach (OrgSocialAutoConfig::enabledTenantIds() as $tenantId) {
            try {
                $out['posts'] += $this->plan($now, OrgSocialAutoConfig::get($tenantId));
            } catch (\Throwable $e) {
                $out['erros'][$tenantId] = $e->getMessage(); // uma organização com problema não trava as outras
            }
        }
        return $out;
    }

    /** Um post avulso (botão "Gerar um post agora"). */
    public function createOne(string $type, CarbonInterface $at, ?string $tema = null, ?string $visual = null, ?array $cfg = null): ScheduledPost
    {
        $cfg ??= SocialAutoConfig::get();
        if ($this->isOrg($cfg) && OrgSocialAutoConfig::remainingThisWeek((int) $cfg['tenant_id']) < 1) {
            throw new RuntimeException('Sua organização já usou os ' . OrgSocialAutoConfig::WEEKLY_LIMIT . ' posts desta semana. Na segunda-feira o limite renova.');
        }
        $data = null;
        if ($type === 'bastidores' && !$this->hasPhotos($cfg)) {
            throw new RuntimeException('O post de bastidores usa as fotos da organização: envie fotos em "Banco de fotos" primeiro.');
        }
        if ($type === 'data') {
            $data = SocialDates::between($at->copy()->startOfDay(), $at->copy()->endOfDay())[$at->toDateString()] ?? null;
            if (!$data) {
                throw new RuntimeException('Não há data do terceiro setor no dia escolhido. Escolha outro tipo ou outro dia.');
            }
        }
        if ($visual && in_array($visual, $this->isOrg($cfg) ? OrgSocialAutoConfig::VISUALS : SocialAutoConfig::VISUALS, true)) {
            $cfg['visual'] = $visual;
        }
        $preset = [];
        if ($type === 'numeros') {
            $month = $at->copy()->subMonthNoOverflow()->startOfMonth();
            $n = $this->isOrg($cfg) ? OrgSocialProfile::numbers((int) $cfg['tenant_id'], $month) : null;
            if (!$n) {
                throw new RuntimeException('Não há atendimentos registrados em ' . SocialDates::monthName((int) $month->month) . ' de ' . $month->year . ' para o post de resultados.');
            }
            $preset = ['theme' => 'numeros:' . $month->format('Y-m'), 'theme_label' => 'Resultados de ' . $n['periodo'], 'numeros' => $n];
            $tema = null;
        }
        return $this->create($cfg, $this->account($cfg), $type, $at, 'avulso-' . uniqid(), $data, $tema, $preset);
    }

    public function create(array $cfg, SocialAccount $account, string $type, CarbonInterface $at, string $slotKey, ?array $data = null, ?string $temaLivre = null, array $preset = []): ScheduledPost
    {
        $isOrg = $this->isOrg($cfg);
        $tenantId = (int) $cfg['tenant_id'];
        if ($type === 'bastidores' && !$this->hasPhotos($cfg)) {
            $type = 'dica'; // horário de bastidores da pauta sem fotos no banco: sai uma dica
        }
        $meta = ['type' => $type, 'slot' => $slotKey, 'visual' => $this->visual($cfg), 'versions' => 1];
        if ($isOrg) {
            $meta['scope'] = OrgSocialAutoConfig::SCOPE;
        }
        if ($data) {
            $meta['data'] = ['nome' => $data['nome'], 'gancho' => $data['gancho'], 'icone' => $data['icone'],
                'dia' => (string) $data['date']->day, 'mes' => SocialDates::monthName((int) $data['date']->month)];
            $meta['theme'] = 'data:' . $data['date']->format('m-d');
            $meta['theme_label'] = $data['nome'];
        } elseif ($preset) {
            $meta = $preset + $meta;
        } elseif ($temaLivre !== null && trim($temaLivre) !== '') {
            $meta['theme'] = 'livre';
            $meta['theme_label'] = mb_substr(trim($temaLivre), 0, 140);
        } elseif ($isOrg) {
            $meta = $this->orgTheme($cfg, $type, $at) + $meta;
            $type = $meta['type'];
        } elseif ($type === 'carrossel' && !empty($cfg['blog']) && ($blog = $this->freshBlogPost((int) $cfg['tenant_id']))) {
            $meta['blog_post_id'] = $blog->id;
            $meta['theme'] = 'blog:' . $blog->id;
            $meta['theme_label'] = $blog->title;
        } else {
            $meta['theme'] = $this->nextPillar($tenantId, SocialPostGeneratorService::PILLARS, false);
            $meta['theme_label'] = SocialPostGeneratorService::PILLARS[$meta['theme']];
        }

        $post = new ScheduledPost([
            'tenant_id'         => (int) $cfg['tenant_id'],
            'social_account_id' => $account->id,
            'user_id'           => (int) $cfg['user_id'],
            'platform'          => $this->platform($cfg, $account),
            'format'            => 'feed',
            'caption'           => '',
            'media_type'        => 'image',
            'scheduled_at'      => $at,
            'status'            => 'generating',
            'origin'            => self::ORIGIN,
            'ai_meta'           => $meta,
        ]);
        $post->save();
        try {
            GenerateAutoSocialPostJob::dispatch($post->id);
        } catch (\Throwable $e) {
            // fila síncrona ou falha ao enfileirar: o post fica com o erro, visível na tela
            $post->refresh();
            if ($post->status === 'generating') {
                $post->update(['status' => 'gen_error', 'error_message' => mb_substr('Não foi possível gerar o post: ' . $e->getMessage(), 0, 1000)]);
            }
            throw new RuntimeException($e->getMessage(), 0, $e);
        }
        return $post;
    }

    private function isOrg(array $cfg): bool
    {
        return ($cfg['scope'] ?? null) === OrgSocialAutoConfig::SCOPE;
    }

    /** A organização tem foto para as artes (banco de fotos ou, se ligado, fotos dos projetos)? */
    private function hasPhotos(array $cfg): bool
    {
        return $this->isOrg($cfg) && app(SocialPhotoLibrary::class)->all((int) $cfg['tenant_id'], $cfg) !== [];
    }

    /**
     * Assunto de um post de organização: uma vez por mês os resultados do mês
     * anterior (se houver atendimentos); depois, alterna projetos reais e os
     * assuntos gerais. Frases ficam sempre nos assuntos gerais.
     */
    private function orgTheme(array $cfg, string $type, CarbonInterface $at): array
    {
        $tenantId = (int) $cfg['tenant_id'];
        $recent = ScheduledPost::forTenantUnscoped($tenantId)->where('origin', self::ORIGIN)
            ->where('ai_meta->scope', OrgSocialAutoConfig::SCOPE)
            ->where('created_at', '>=', now()->subDays(120))
            ->orderByDesc('id')->limit(40)->get(['ai_meta'])
            ->map(fn ($p) => (string) ($p->ai_meta['theme'] ?? ''))->filter()->values()->all();

        if (!empty($cfg['numbers']) && $type !== 'frase') {
            $month = $at->copy()->subMonthNoOverflow()->startOfMonth();
            $key = 'numeros:' . $month->format('Y-m');
            if ($type !== 'bastidores' && !in_array($key, $recent, true) && ($n = OrgSocialProfile::numbers($tenantId, $month))) {
                return ['type' => 'numeros', 'theme' => $key, 'theme_label' => 'Resultados de ' . $n['periodo'], 'numeros' => $n];
            }
            $lastTwo = array_slice($recent, 0, 2);
            $projects = OrgSocialProfile::projects($tenantId);
            if ($projects->isNotEmpty() && !array_filter($lastTwo, fn ($t) => str_starts_with($t, 'projeto:'))) {
                $seen = array_flip(array_reverse($recent));
                $pick = $projects->sortBy(fn ($p) => $seen['projeto:' . $p->id] ?? -1)->first();
                return ['type' => $type, 'theme' => 'projeto:' . $pick->id, 'theme_label' => 'Projeto ' . $pick->name, 'project_id' => $pick->id];
            }
        }
        $theme = $this->nextPillar($tenantId, SocialPostGeneratorService::ORG_PILLARS, true);
        return ['type' => $type, 'theme' => $theme, 'theme_label' => SocialPostGeneratorService::ORG_PILLARS[$theme]];
    }

    /** Visual da arte; "alternar" gira entre os estilos, um por post. */
    private function visual(array $cfg): string
    {
        $isOrg = $this->isOrg($cfg);
        $default = $isOrg ? 'marca' : 'azul';
        $v = (string) ($cfg['visual'] ?? $default);
        $styles = array_keys($isOrg ? SocialArtService::BRAND_STYLES : SocialArtService::STYLES);
        if (in_array($v, $styles, true)) return $v;
        if ($v !== 'alternar') return $default;
        if ($isOrg && !$this->hasPhotos($cfg)) {
            $styles = array_values(array_diff($styles, ['foto'])); // sem fotos, alterna entre os outros
        }
        $last = ScheduledPost::forTenantUnscoped((int) $cfg['tenant_id'])->where('origin', self::ORIGIN)
            ->orderByDesc('id')->limit(1)->get(['ai_meta'])->first()?->ai_meta['visual'] ?? null;
        $i = array_search($last, $styles, true);
        return $styles[$i === false ? 0 : ($i + 1) % count($styles)];
    }

    public function account(array $cfg): SocialAccount
    {
        if (empty($cfg['tenant_id']) || empty($cfg['user_id'])) {
            throw new RuntimeException($this->isOrg($cfg)
                ? 'Configuração incompleta: salve a configuração dos posts automáticos.'
                : 'Configuração incompleta: salve a configuração dos posts automáticos no Super Admin.');
        }
        $q = SocialAccount::forTenantUnscoped((int) $cfg['tenant_id'])->where('is_active', true);
        $account = $cfg['account_id'] ? (clone $q)->whereKey($cfg['account_id'])->first() : null;
        $account ??= $q->orderBy('id')->first();
        if (!$account) {
            throw new RuntimeException($this->isOrg($cfg)
                ? 'Nenhuma página do Facebook/Instagram conectada. Conecte em "Redes Sociais".'
                : 'Nenhuma conta do Facebook/Instagram conectada. Conecte em "Contas Meta".');
        }
        return $account;
    }

    private function platform(array $cfg, SocialAccount $account): string
    {
        $p = in_array($cfg['platform'], ['both', 'instagram', 'facebook'], true) ? $cfg['platform'] : 'both';
        if ($p !== 'facebook' && !$account->instagram_business_id) {
            return 'facebook'; // página sem Instagram ligado
        }
        return $p;
    }

    /** Assunto menos usado recentemente (gira pela lista sem repetir). */
    private function nextPillar(int $tenantId, array $pillars, bool $org): string
    {
        $recent = ScheduledPost::forTenantUnscoped($tenantId)
            ->where('origin', self::ORIGIN)
            ->when($org, fn ($q) => $q->where('ai_meta->scope', OrgSocialAutoConfig::SCOPE))
            ->where('created_at', '>=', now()->subDays(120))
            ->orderByDesc('id')->limit(60)->get(['ai_meta'])
            ->map(fn ($p) => $p->ai_meta['theme'] ?? null)->filter()->values()->all();
        $keys = array_keys($pillars);
        $unused = array_values(array_diff($keys, $recent));
        if ($unused) {
            return $unused[array_rand($unused)];
        }
        // todos usados: o que saiu há mais tempo
        $lastSeen = array_flip(array_reverse($recent));
        usort($keys, fn ($a, $b) => ($lastSeen[$a] ?? -1) <=> ($lastSeen[$b] ?? -1));
        return $keys[0];
    }

    /** Post do blog publicado nos últimos 30 dias e ainda não transformado em carrossel. */
    private function freshBlogPost(int $tenantId): ?Post
    {
        $used = ScheduledPost::forTenantUnscoped($tenantId)->where('origin', self::ORIGIN)
            ->get(['ai_meta'])->map(fn ($p) => $p->ai_meta['blog_post_id'] ?? null)->filter()->all();
        return Post::query()->where('is_published', true)
            ->where('published_at', '>=', now()->subDays(30))
            ->where('published_at', '<=', now())
            ->whereNotIn('id', $used ?: [0])
            ->orderByDesc('published_at')->first();
    }
}
