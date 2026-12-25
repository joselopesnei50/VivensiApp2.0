<?php

namespace App\Services\Blog;

use App\Models\SystemSetting;

/**
 * Configuração da pauta automática do blog (system_settings, JSON).
 */
class BlogAutoConfig
{
    public const KEY = 'blog_auto_config';

    public const MAX_SLOTS = 7;

    public const DAYS = [1 => 'Segunda', 2 => 'Terça', 3 => 'Quarta', 4 => 'Quinta', 5 => 'Sexta', 6 => 'Sábado', 0 => 'Domingo'];

    public static function defaults(): array
    {
        return [
            'enabled' => false,
            'slots' => [['dow' => 2, 'time' => '09:00'], ['dow' => 4, 'time' => '09:00']],
            'horizon' => 30, // sugere temas para os próximos N dias
            'write_ahead' => 5,  // escreve o texto N dias antes da data
        ];
    }

    public static function get(): array
    {
        $raw = SystemSetting::getValue(self::KEY);
        $saved = is_string($raw) ? (json_decode($raw, true) ?: []) : [];

        return array_merge(self::defaults(), array_intersect_key($saved, self::defaults()));
    }

    public static function save(array $cfg): void
    {
        $clean = array_intersect_key(array_merge(self::get(), $cfg), self::defaults());
        $clean['horizon'] = max(7, min(60, (int) $clean['horizon']));
        $clean['write_ahead'] = max(2, min(14, (int) $clean['write_ahead']));
        $clean['enabled'] = (bool) $clean['enabled'];
        SystemSetting::setValue(self::KEY, json_encode($clean, JSON_UNESCAPED_UNICODE), 'blog');
    }

    public static function cleanSlots(array $slots): array
    {
        $out = [];
        foreach ($slots as $s) {
            $dow = isset($s['dow']) && $s['dow'] !== '' ? (int) $s['dow'] : -1;
            $time = (string) ($s['time'] ?? '');
            if (! array_key_exists($dow, self::DAYS) || ! preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $time)) {
                continue;
            }
            $out[$dow.' '.$time] = ['dow' => $dow, 'time' => $time];
        }
        uasort($out, fn ($a, $b) => [($a['dow'] + 6) % 7, $a['time']] <=> [($b['dow'] + 6) % 7, $b['time']]);

        return array_slice(array_values($out), 0, self::MAX_SLOTS);
    }
}
