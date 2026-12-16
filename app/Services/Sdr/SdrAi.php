<?php

namespace App\Services\Sdr;

use App\Services\DeepSeekService;
use RuntimeException;

/** Chamada à IA que devolve JSON (sem cota de organização: é trabalho da Vivensi). */
class SdrAi
{
    public function __construct(private DeepSeekService $deepSeek) {}

    public function json(string $system, string $user, ?string $model = null, int $timeout = 90): array
    {
        $res = $this->deepSeek->chat([
            ['role' => 'system', 'content' => $system . "\n\nResponda SOMENTE com JSON válido, sem texto fora dele."],
            ['role' => 'user', 'content' => $user],
        ], $model ?: (string) config('sdr.model'), null, null, $timeout);

        if (!empty($res['error'])) {
            throw new RuntimeException('IA indisponível: ' . $res['error']);
        }
        $raw = (string) ($res['choices'][0]['message']['content'] ?? '');
        $raw = trim(preg_replace('/^```(?:json)?|```$/m', '', trim($raw)));
        $start = strpos($raw, '{');
        $startArr = strpos($raw, '[');
        if ($startArr !== false && ($start === false || $startArr < $start)) {
            $raw = substr($raw, $startArr, strrpos($raw, ']') - $startArr + 1);
        } elseif ($start !== false) {
            $raw = substr($raw, $start, strrpos($raw, '}') - $start + 1);
        }
        $data = json_decode($raw, true);
        if (!is_array($data)) {
            throw new RuntimeException('A IA não devolveu um JSON válido.');
        }
        return $data;
    }

    /** Texto limpo e cortado. */
    public static function s(mixed $v, int $max): string
    {
        $v = is_scalar($v) ? (string) $v : '';
        $v = trim(preg_replace('/[ \t]+/u', ' ', strip_tags($v)));
        return mb_substr($v, 0, $max);
    }
}
