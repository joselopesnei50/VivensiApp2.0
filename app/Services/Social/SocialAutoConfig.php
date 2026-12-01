<?php

namespace App\Services\Social;

use App\Models\SystemSetting;

/**
 * Configuração dos posts automáticos (guardada em system_settings, JSON).
 * Etapa 1: uma configuração só, a da Vivensi (super admin).
 */
class SocialAutoConfig
{
    public const KEY = 'social_auto_config';
    public const MAX_SLOTS = 14;

    public const DAYS = [1 => 'Segunda', 2 => 'Terça', 3 => 'Quarta', 4 => 'Quinta', 5 => 'Sexta', 6 => 'Sábado', 0 => 'Domingo'];

    public static function defaults(): array
    {
        return [
            'enabled'    => false,
            'tenant_id'  => null,     // organização dona das contas Meta (a do super admin)
            'user_id'    => null,     // quem aparece como autor dos posts
            'account_id' => null,     // conta Meta escolhida (null = a primeira ativa)
            'platform'   => 'both',   // both | instagram | facebook
            'horizon'    => 7,        // gera com quantos dias de antecedência
            'dates'      => true,     // datas do terceiro setor
            'blog'       => true,     // transformar posts novos do blog em carrossel
            'visual'     => 'azul',   // azul | claro | indigo | alternar
            'slots'      => [
                ['dow' => 1, 'time' => '09:00', 'type' => 'carrossel'],
                ['dow' => 3, 'time' => '12:00', 'type' => 'dica'],
                ['dow' => 5, 'time' => '18:00', 'type' => 'frase'],
            ],
        ];
    }

    public static function get(): array
    {
        $raw = SystemSetting::getValue(self::KEY);
        $saved = is_string($raw) ? (json_decode($raw, true) ?: []) : [];
        return array_merge(self::defaults(), $saved);
    }

    public static function save(array $cfg): void
    {
        $clean = array_intersect_key(array_merge(self::get(), $cfg), self::defaults());
        SystemSetting::setValue(self::KEY, json_encode($clean, JSON_UNESCAPED_UNICODE), 'social');
    }

    public const VISUALS = ['azul', 'claro', 'indigo', 'alternar'];

    /** Normaliza a lista de horários vinda do formulário. */
    public static function cleanSlots(array $slots): array
    {
        $out = [];
        foreach ($slots as $s) {
            $dow = isset($s['dow']) ? (int) $s['dow'] : -1;
            $time = (string) ($s['time'] ?? '');
            $type = (string) ($s['type'] ?? '');
            if (!array_key_exists($dow, self::DAYS) || !preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $time)) continue;
            if (!isset(SocialArtService::TYPES[$type]) || $type === 'data') $type = 'dica';
            $out[$dow . ' ' . $time] = ['dow' => $dow, 'time' => $time, 'type' => $type];
        }
        uasort($out, fn ($a, $b) => [($a['dow'] + 6) % 7, $a['time']] <=> [($b['dow'] + 6) % 7, $b['time']]);
        return array_slice(array_values($out), 0, self::MAX_SLOTS);
    }
}
