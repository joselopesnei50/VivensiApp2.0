<?php

namespace App\Support;

/**
 * Geometria dos gráficos do perfil (rosca em SVG), usada na tela de Beneficiários
 * e no Relatório Anual. Só cálculo: as cores e os rótulos vêm de quem chama.
 */
class ProfileCharts
{
    /**
     * Fatias de uma rosca num quadro de 160 x 160 (centro 80,80).
     *
     * @param  array<int, array{value:int, color:string}+array<string,mixed>>  $slices
     * @return array<int, array{d:string}+array<string,mixed>> só as fatias com valor > 0
     */
    public static function donut(array $slices, int $total, float $R = 62, float $r = 40): array
    {
        $out = [];
        if ($total <= 0) {
            return $out;
        }
        $a0 = -M_PI / 2;
        $cx = 80; $cy = 80;
        $p = fn ($rad, $ang) => sprintf('%.2f %.2f', $cx + $rad * cos($ang), $cy + $rad * sin($ang));
        foreach ($slices as $s) {
            $v = (int) ($s['value'] ?? 0);
            if ($v <= 0) continue;
            $a1 = $v >= $total ? $a0 + 2 * M_PI - 0.0001 : $a0 + $v / $total * 2 * M_PI;
            $big = ($a1 - $a0) > M_PI ? 1 : 0;
            $out[] = $s + ['d' => "M{$p($R, $a0)} A$R $R 0 $big 1 {$p($R, $a1)} L{$p($r, $a1)} A$r $r 0 $big 0 {$p($r, $a0)} Z"];
            $a0 = $a1;
        }
        return $out;
    }

    /** Porcentagem para exibir: "<1" quando há alguém, mas o arredondamento daria 0. */
    public static function pct(int $value, int $total): int|string
    {
        if ($total <= 0) return 0;
        $p = $value / $total * 100;
        return ($value > 0 && round($p) < 1) ? '<1' : (int) round($p);
    }
}
