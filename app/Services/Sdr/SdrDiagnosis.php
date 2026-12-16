<?php

namespace App\Services\Sdr;

use App\Models\RadarFinding;
use App\Models\Sdr\SdrTarget;

/**
 * O "presente" para a ONG: editais e chamamentos abertos do Radar que
 * combinam com a área e o lugar dela. Só usa editais aprovados no Radar e
 * com prazo em aberto.
 */
class SdrDiagnosis
{
    public function forTarget(SdrTarget $t, int $max = 3): array
    {
        $words = $this->words(implode(' ', (array) ($t->areas ?? [])) . ' ' . $t->snippet);
        if (!$words && !$t->uf) return [];

        $findings = RadarFinding::where('status', 'aprovado')
            ->where(fn ($q) => $q->whereNull('deadline')->orWhere('deadline', '>=', now()->toDateString()))
            ->orderByRaw('deadline IS NULL')->orderBy('deadline')
            ->limit(300)->get();

        $scored = [];
        foreach ($findings as $f) {
            $text = mb_strtolower($f->title . ' ' . $f->object_summary . ' ' . implode(' ', (array) $f->areas) . ' ' . mb_substr((string) $f->excerpt, 0, 1500));
            $score = 0;
            $hits = [];
            foreach ($words as $w) {
                if (str_contains($text, $w)) { $score += 10; $hits[] = $w; }
            }
            if (!$hits) continue;                                   // sem afinidade de área, não serve
            if ($f->source === 'transferegov') $score += 5;         // federal: vale para todo o país
            if ($t->city && str_contains($text, mb_strtolower($t->city))) $score += 25;
            if ($f->deadline) $score += 3;
            $scored[] = [$score, $f, $hits];
        }
        usort($scored, fn ($a, $b) => $b[0] <=> $a[0]);

        return array_map(fn ($x) => [
            'titulo' => SdrAi::s($x[1]->title, 200),
            'resumo' => SdrAi::s($x[1]->object_summary ?: $x[1]->excerpt, 280),
            'prazo'  => $x[1]->deadline?->format('d/m/Y'),
            'valor'  => $x[1]->value_total ? 'R$ ' . number_format((float) $x[1]->value_total, 2, ',', '.') : null,
            'link'   => $x[1]->source_url,
            'combina' => array_values(array_unique(array_slice($x[2], 0, 4))),
        ], array_slice($scored, 0, $max));
    }

    /** Palavras de área (sem as muito genéricas). */
    private function words(string $s): array
    {
        $stop = ['de', 'da', 'do', 'das', 'dos', 'e', 'a', 'o', 'para', 'com', 'em', 'no', 'na', 'que', 'um', 'uma', 'ong', 'osc',
            'associação', 'associacao', 'instituto', 'social', 'projeto', 'projetos', 'organização', 'organizacao', 'sociedade', 'civil', 'entidade'];
        $out = [];
        foreach (preg_split('/[^\p{L}]+/u', mb_strtolower($s)) as $w) {
            if (mb_strlen($w) < 5 || in_array($w, $stop, true)) continue;
            $out[$w] = true;
        }
        return array_slice(array_keys($out), 0, 25);
    }
}
