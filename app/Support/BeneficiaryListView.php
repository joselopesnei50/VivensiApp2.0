<?php

namespace App\Support;

use Carbon\Carbon;
use Illuminate\Support\Str;

/**
 * Pequenos cálculos de apresentação da lista de beneficiários: letra do
 * índice A–Z, iniciais e cor do avatar, e o "último atendimento" em texto
 * curto ("há 2 dias", "há 5 meses").
 */
class BeneficiaryListView
{
    /** Tons do avatar (fundo translúcido + texto), funcionam no claro e no escuro. */
    public const TONES = 6;

    /** A partir de quantos dias sem atendimento o texto fica em alerta. */
    public const ALERT_DAYS = 90;

    /** Letra do índice: A–Z sem acento; qualquer outra coisa vira "#". */
    public static function letter(string $name): string
    {
        $c = strtoupper(substr(Str::ascii(mb_substr(trim($name), 0, 1)), 0, 1));
        return ($c !== '' && ctype_alpha($c)) ? $c : '#';
    }

    /** Até duas iniciais, ignorando "de", "da", "dos"… */
    public static function initials(string $name): string
    {
        $words = array_values(array_filter(preg_split('/\s+/u', trim($name)) ?: [], fn ($w) => mb_strlen($w) > 2 && preg_match('/\pL/u', $w)));
        if (!$words) {
            $words = array_values(array_filter(preg_split('/\s+/u', trim($name)) ?: []));
        }
        $first = $words[0] ?? '?';
        $last  = count($words) > 1 ? $words[count($words) - 1] : '';
        return mb_strtoupper(mb_substr($first, 0, 1) . ($last !== '' ? mb_substr($last, 0, 1) : ''));
    }

    /** Tom do avatar (0..TONES-1), sempre o mesmo para o mesmo nome. */
    public static function tone(string $name): int
    {
        return crc32(mb_strtolower(trim($name))) % self::TONES;
    }

    /**
     * Último atendimento em texto curto.
     *
     * @return array{text:string, tone:string, days:?int}  tone: ok | alerta | nunca
     */
    public static function lastAttendance($date): array
    {
        if (!$date) {
            return ['text' => 'Sem atendimento', 'tone' => 'nunca', 'days' => null];
        }
        $days = max(0, (int) Carbon::parse($date)->startOfDay()->diffInDays(now()->startOfDay(), false));

        $text = match (true) {
            $days === 0 => 'hoje',
            $days === 1 => 'ontem',
            $days < 7   => "há {$days} dias",
            $days < 30  => self::plural(intdiv($days, 7), 'semana', 'semanas'),
            $days < 365 => self::plural(intdiv($days, 30), 'mês', 'meses'),
            default     => self::plural(intdiv($days, 365), 'ano', 'anos'),
        };

        return ['text' => $text, 'tone' => $days >= self::ALERT_DAYS ? 'alerta' : 'ok', 'days' => $days];
    }

    private static function plural(int $n, string $one, string $many): string
    {
        return 'há ' . $n . ' ' . ($n === 1 ? $one : $many);
    }
}
