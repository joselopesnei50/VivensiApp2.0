<?php

namespace App\Services\Social;

use App\Models\ScheduledPost;
use App\Models\SocialAutoSetting;
use Carbon\CarbonInterface;

/**
 * Posts automáticos no painel do cliente: configuração de cada organização.
 * Mesmo formato da configuração da Vivensi (SocialAutoConfig), com "scope"
 * = org — o gerador escreve como a organização e a arte usa a marca dela.
 *
 * Limite: 3 posts novos por semana (segunda a domingo) por organização,
 * contando a pauta e os avulsos. Cada post aceita até 2 versões novas.
 */
class OrgSocialAutoConfig
{
    public const SCOPE = 'org';
    public const WEEKLY_LIMIT = 3;
    public const MAX_SLOTS = 3;
    public const MAX_VERSIONS = 3;          // a original + 2 "gerar outra versão"
    public const VISUALS = ['marca', 'marca_clara', 'editorial', 'foto', 'alternar'];
    public const SLOT_TYPES = ['carrossel', 'dica', 'frase', 'bastidores'];

    public static function defaults(): array
    {
        return [
            'enabled'    => false,
            'user_id'    => null,       // quem ligou: autor dos posts
            'account_id' => null,       // conta Meta (null = a primeira ativa)
            'platform'   => 'both',
            'horizon'    => 7,
            'dates'      => true,       // datas do terceiro setor
            'numbers'    => true,       // projetos e números da organização
            'visual'     => 'marca',
            'project_photos' => false,  // usar as fotos da linha do tempo dos projetos nas artes
            'slots'      => [
                ['dow' => 2, 'time' => '10:00', 'type' => 'carrossel'],
                ['dow' => 4, 'time' => '18:00', 'type' => 'dica'],
                ['dow' => 6, 'time' => '10:00', 'type' => 'frase'],
            ],
        ];
    }

    public static function get(int $tenantId): array
    {
        $row = SocialAutoSetting::where('tenant_id', $tenantId)->first();
        $saved = (array) ($row?->settings ?? []);
        $cfg = array_merge(self::defaults(), array_intersect_key($saved, self::defaults()));
        $cfg['enabled'] = (bool) ($row?->enabled ?? false);
        $cfg['tenant_id'] = $tenantId;
        $cfg['scope'] = self::SCOPE;
        return $cfg;
    }

    public static function save(int $tenantId, array $changes): array
    {
        $cfg = array_intersect_key(array_merge(self::get($tenantId), $changes), self::defaults());
        $enabled = (bool) $cfg['enabled'];
        unset($cfg['enabled']);
        SocialAutoSetting::updateOrCreate(['tenant_id' => $tenantId], ['enabled' => $enabled, 'settings' => $cfg]);
        return self::get($tenantId);
    }

    /** @return int[] organizações com os posts automáticos ligados */
    public static function enabledTenantIds(): array
    {
        return SocialAutoSetting::where('enabled', true)->orderBy('tenant_id')->pluck('tenant_id')->map(fn ($id) => (int) $id)->all();
    }

    /** Posts novos criados nesta semana (segunda 00h até agora). */
    public static function usedThisWeek(int $tenantId, ?CarbonInterface $now = null): int
    {
        $now ??= now();
        return ScheduledPost::forTenantUnscoped($tenantId)
            ->where('origin', SocialAutoPlanner::ORIGIN)
            ->where('ai_meta->scope', self::SCOPE)
            ->where('created_at', '>=', $now->copy()->startOfWeek())
            ->where('status', '!=', 'gen_error')
            ->count();
    }

    public static function remainingThisWeek(int $tenantId, ?CarbonInterface $now = null): int
    {
        return max(0, self::WEEKLY_LIMIT - self::usedThisWeek($tenantId, $now));
    }

    /** Normaliza os horários do formulário (no máximo 3, um por dia/horário). */
    public static function cleanSlots(array $slots): array
    {
        $out = [];
        foreach ($slots as $s) {
            $dow = isset($s['dow']) && $s['dow'] !== '' ? (int) $s['dow'] : -1;
            $time = (string) ($s['time'] ?? '');
            $type = (string) ($s['type'] ?? '');
            if (!array_key_exists($dow, SocialAutoConfig::DAYS) || !preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $time)) continue;
            if (!in_array($type, self::SLOT_TYPES, true)) $type = 'dica';
            $out[$dow . ' ' . $time] = ['dow' => $dow, 'time' => $time, 'type' => $type];
        }
        uasort($out, fn ($a, $b) => [($a['dow'] + 6) % 7, $a['time']] <=> [($b['dow'] + 6) % 7, $b['time']]);
        return array_slice(array_values($out), 0, self::MAX_SLOTS);
    }
}
