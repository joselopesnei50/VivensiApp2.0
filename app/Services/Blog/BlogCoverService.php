<?php

namespace App\Services\Blog;

use RuntimeException;

/**
 * Capa dos posts do blog no padrão visual da Vivensi (1200x600, PNG).
 *
 * Fundo azul-marinho, categoria em letras espaçadas, título branco em Poppins,
 * subtítulo, "vivensi.app.br" no rodapé e uma ilustração plana à direita.
 * Desenhada com GD em 2x e reduzida, para as formas saírem suaves.
 * Não depende de IA de imagem: o resultado é sempre igual ao padrão.
 */
class BlogCoverService
{
    public const W = 1200;
    public const H = 600;
    private const S = 2; // superamostragem

    /** Ilustrações disponíveis (a IA escolhe uma destas chaves). */
    public const ILLUSTRATIONS = [
        'passos'     => 'Guia passo a passo (lista numerada)',
        'documento'  => 'Documento aprovado (prestação de contas, estatuto, certificação)',
        'escudo'     => 'Proteção (LGPD, compliance, segurança)',
        'grafico'    => 'Crescimento (impacto, doações, indicadores)',
        'pessoas'    => 'Pessoas (voluntários, equipe, conselhos, comunidade)',
        'conversa'   => 'Conversa (WhatsApp, comunicação com doadores)',
        'calendario' => 'Prazos (planejamento, cronograma, editais)',
        'lupa'       => 'Busca (editais, transparência, análise)',
    ];

    // Paleta da capa de referência
    private const BG      = [8, 52, 122];
    private const SHADOW  = [5, 34, 84];
    private const ACCENT  = [96, 165, 250];
    private const STEP    = [86, 150, 245];
    private const NAVY    = [12, 50, 118];
    private const PALE    = [232, 240, 252];
    private const PALE2   = [186, 211, 245];
    private const SUB     = [214, 226, 246];
    private const WHITE   = [255, 255, 255];
    private const GREEN   = [16, 185, 129];

    private $im;
    private string $fonts;
    private array $colors = [];

    public function __construct(?string $fontDir = null)
    {
        $this->fonts = rtrim($fontDir ?? self::defaultFontDir(), '/');
    }

    public static function defaultFontDir(): string
    {
        return dirname(__DIR__, 3) . '/resources/fonts/poppins';
    }

    public static function available(): bool
    {
        return function_exists('imagettftext') && function_exists('imagepng');
    }

    /**
     * Desenha a capa e devolve os bytes do PNG.
     */
    public function render(string $category, string $title, string $subtitle = '', string $illustration = 'passos', string $badge = ''): string
    {
        if (!self::available()) {
            throw new RuntimeException('GD com FreeType não está disponível no servidor.');
        }
        $illustration = isset(self::ILLUSTRATIONS[$illustration]) ? $illustration : 'passos';

        $this->im = imagecreatetruecolor(self::W * self::S, self::H * self::S);
        imagealphablending($this->im, true);
        $this->colors = [];
        $this->rect(0, 0, self::W, self::H, self::BG);

        // faixa de destaque no topo
        $this->rect(72, 0, 136, 8, self::ACCENT);

        $this->drawText($category, $title, $subtitle);
        $this->text('vivensi.app.br', 72, 552, 16, 'SemiBold', self::ACCENT);

        $this->{'ill' . ucfirst($illustration)}($badge);

        $out = imagecreatetruecolor(self::W, self::H);
        imagecopyresampled($out, $this->im, 0, 0, 0, 0, self::W, self::H, self::W * self::S, self::H * self::S);
        ob_start();
        imagepng($out, null, 8);
        $png = (string) ob_get_clean();
        imagedestroy($out);
        imagedestroy($this->im);
        return $png;
    }

    /**
     * Quadro para o meio do texto: "passos" (lista numerada) ou "checklist"
     * (lista com marcas de conferido). 1200 px de largura, altura conforme o texto.
     *
     * @param array<int,string> $items
     */
    public function renderList(string $kind, string $title, array $items): string
    {
        if (!self::available()) {
            throw new RuntimeException('GD com FreeType não está disponível no servidor.');
        }
        $kind = $kind === 'checklist' ? 'checklist' : 'passos';
        $items = array_values(array_filter(array_map(fn ($i) => trim(preg_replace('/\s+/', ' ', (string) $i)), $items)));
        if (!$items) throw new RuntimeException('Lista vazia.');

        $W = self::W;
        $padX = 72;
        $textX = $padX + 92;
        $textW = $W - $textX - $padX;
        $title = trim(preg_replace('/\s+/', ' ', $title)) ?: ($kind === 'checklist' ? 'Checklist da semana' : 'Passo a passo');

        // mede antes de desenhar
        $titleLines = array_slice($this->wrap($title, 34, 'Bold', $W - 2 * $padX), 0, 2);
        $rows = [];
        foreach ($items as $it) $rows[] = array_slice($this->wrap($it, 24, 'Medium', $textW), 0, 3);
        $headH = 70 + count($titleLines) * 44 + 34;
        $rowsH = array_sum(array_map(fn ($r) => max(64, 22 + count($r) * 34) + 18, $rows));
        $H = (int) ($headH + 40 + $rowsH + 66);

        $this->im = imagecreatetruecolor($W * self::S, $H * self::S);
        imagealphablending($this->im, true);
        $this->colors = [];
        $this->rect(0, 0, $W, $H, self::PALE);

        // cabeçalho azul
        $this->rect(0, 0, $W, $headH, self::BG);
        $this->rect($padX, 0, $padX + 64, 8, self::ACCENT);
        $this->spaced($kind === 'checklist' ? 'CHECKLIST' : 'PASSO A PASSO', $padX, 58, 15, 'SemiBold', self::ACCENT, 4.2);
        $y = 70;
        foreach ($titleLines as $ln) { $y += 44; $this->text($ln, $padX, $y, 34, 'Bold', self::WHITE); }

        // linhas
        $y = $headH + 40;
        foreach ($rows as $i => $lines) {
            $h = max(64, 22 + count($lines) * 34);
            $this->rrect($padX + 6, $y + 6, $W - $padX + 6, $y + $h + 6, 16, self::PALE2);
            $this->rrect($padX, $y, $W - $padX, $y + $h, 16, self::WHITE);
            $cy = $y + $h / 2;
            if ($kind === 'checklist') {
                $this->circle($padX + 46, $cy, 22, self::GREEN);
                $this->line($padX + 36, $cy + 1, $padX + 43, $cy + 9, 6, self::WHITE);
                $this->line($padX + 43, $cy + 9, $padX + 57, $cy - 7, 6, self::WHITE);
            } else {
                $this->circle($padX + 46, $cy, 24, self::STEP);
                $this->text((string) ($i + 1), $padX + 46, $cy + 9, 24, 'Bold', self::WHITE, 'm');
            }
            $ty = $cy - (count($lines) * 34) / 2 + 25;
            foreach ($lines as $ln) { $this->text($ln, $textX, $ty, 24, 'Medium', self::NAVY); $ty += 34; }
            $y += $h + 18;
        }
        $this->text('vivensi.app.br', $padX, $H - 30, 16, 'SemiBold', self::STEP);

        $out = imagecreatetruecolor($W, $H);
        imagecopyresampled($out, $this->im, 0, 0, 0, 0, $W, $H, $W * self::S, $H * self::S);
        ob_start();
        imagepng($out, null, 8);
        $png = (string) ob_get_clean();
        imagedestroy($out);
        imagedestroy($this->im);
        return $png;
    }

    // ------------------------------------------------------------------ texto

    private function drawText(string $category, string $title, string $subtitle): void
    {
        $maxW = 590;
        $title = trim(preg_replace('/\s+/', ' ', $title));
        foreach ([44, 40, 36, 32] as $size) {
            $lines = $this->wrap($title, $size, 'Bold', $maxW);
            if (count($lines) <= 3) break;
        }
        $lines = array_slice($lines, 0, 3);
        $lead = (int) round($size * 1.27);

        $subLines = $subtitle !== '' ? array_slice($this->wrap($subtitle, 19, 'Regular', $maxW), 0, 2) : [];

        // bloco centralizado na vertical, como na referência
        $blockH = 22 + 26 + count($lines) * $lead + ($subLines ? 18 + count($subLines) * 28 : 0);
        $y = (int) round((self::H - $blockH) / 2) + 6;

        $this->spaced(mb_strtoupper(trim($category)), 72, $y + 14, 14, 'SemiBold', self::ACCENT, 4.2);
        $y += 22 + 26;
        foreach ($lines as $ln) {
            $y += $lead;
            $this->text($ln, 72, $y - (int) round($lead * 0.22), $size, 'Bold', self::WHITE);
        }
        if ($subLines) {
            $y += 18;
            foreach ($subLines as $ln) {
                $y += 28;
                $this->text($ln, 72, $y - 6, 19, 'Regular', self::SUB);
            }
        }
    }

    private function font(string $w): string
    {
        $f = "{$this->fonts}/Poppins-{$w}.ttf";
        if (!is_file($f)) throw new RuntimeException("Fonte não encontrada: {$f}");
        return $f;
    }

    private function width(string $s, float $size, string $w): float
    {
        $b = imagettfbbox($size * self::S * 0.75, 0, $this->font($w), $s);
        return ($b[2] - $b[0]) / self::S;
    }

    private function wrap(string $s, float $size, string $w, float $maxW): array
    {
        $out = []; $line = '';
        foreach (explode(' ', $s) as $word) {
            $try = $line === '' ? $word : "$line $word";
            if ($line !== '' && $this->width($try, $size, $w) > $maxW) { $out[] = $line; $line = $word; }
            else $line = $try;
        }
        if ($line !== '') $out[] = $line;
        return $out;
    }

    /** $size em px (como no CSS); GD usa pontos, por isso o 0,75. */
    private function text(string $s, float $x, float $y, float $size, string $w, array $c, string $anchor = 'l'): void
    {
        $sz = $size * self::S * 0.75;
        $x *= self::S;
        if ($anchor === 'm') { $b = imagettfbbox($sz, 0, $this->font($w), $s); $x -= ($b[2] - $b[0]) / 2; }
        imagettftext($this->im, $sz, 0, (int) round($x), (int) round($y * self::S), $this->c($c), $this->font($w), $s);
    }

    private function spaced(string $s, float $x, float $y, float $size, string $w, array $c, float $track): void
    {
        foreach (preg_split('//u', $s, -1, PREG_SPLIT_NO_EMPTY) as $ch) {
            $this->text($ch, $x, $y, $size, $w, $c);
            $x += $this->width($ch, $size, $w) + $track;
        }
    }

    // ------------------------------------------------------------------ formas

    private function c(array $rgb, int $alpha = 0): int
    {
        $k = implode(',', $rgb) . ",$alpha";
        return $this->colors[$k] ??= imagecolorallocatealpha($this->im, $rgb[0], $rgb[1], $rgb[2], $alpha);
    }

    private function rect(float $x0, float $y0, float $x1, float $y1, array $c): void
    {
        $s = self::S;
        imagefilledrectangle($this->im, (int) ($x0 * $s), (int) ($y0 * $s), (int) ($x1 * $s) - 1, (int) ($y1 * $s) - 1, $this->c($c));
    }

    private function rrect(float $x0, float $y0, float $x1, float $y1, float $r, array $c): void
    {
        $r = min($r, ($x1 - $x0) / 2, ($y1 - $y0) / 2);
        $this->rect($x0 + $r, $y0, $x1 - $r, $y1, $c);
        $this->rect($x0, $y0 + $r, $x1, $y1 - $r, $c);
        foreach ([[$x0 + $r, $y0 + $r], [$x1 - $r, $y0 + $r], [$x0 + $r, $y1 - $r], [$x1 - $r, $y1 - $r]] as [$cx, $cy]) {
            $this->circle($cx, $cy, $r, $c);
        }
    }

    private function circle(float $cx, float $cy, float $r, array $c): void
    {
        $s = self::S;
        imagefilledellipse($this->im, (int) round($cx * $s), (int) round($cy * $s), (int) round(2 * $r * $s), (int) round(2 * $r * $s), $this->c($c));
    }

    private function ring(float $cx, float $cy, float $r, float $w, array $c, array $inside): void
    {
        $this->circle($cx, $cy, $r, $c);
        $this->circle($cx, $cy, $r - $w, $inside);
    }

    private function line(float $x0, float $y0, float $x1, float $y1, float $w, array $c): void
    {
        // linha grossa com pontas redondas, feita de círculos (GD não suaviza linhas grossas)
        $n = max(1, (int) ceil(hypot($x1 - $x0, $y1 - $y0) / 1.5));
        for ($i = 0; $i <= $n; $i++) {
            $t = $i / $n;
            $this->circle($x0 + ($x1 - $x0) * $t, $y0 + ($y1 - $y0) * $t, $w / 2, $c);
        }
    }

    private function poly(array $pts, array $c): void
    {
        $flat = [];
        foreach ($pts as [$x, $y]) { $flat[] = (int) round($x * self::S); $flat[] = (int) round($y * self::S); }
        imagefilledpolygon($this->im, $flat, $this->c($c));
    }

    /** Cartão branco com sombra, como na referência. Devolve [x0,y0,x1,y1]. */
    private function card(float $x0 = 680, float $y0 = 90, float $x1 = 1100, float $y1 = 450): array
    {
        $this->rrect($x0 + 12, $y0 + 12, $x1 + 12, $y1 + 12, 18, self::SHADOW);
        $this->rrect($x0, $y0, $x1, $y1, 18, self::WHITE);
        // cabeçalho do cartão
        $this->rrect($x0 + 28, $y0 + 28, $x0 + 188, $y0 + 42, 7, self::NAVY);
        $this->rrect($x0 + 28, $y0 + 52, $x0 + 138, $y0 + 60, 4, self::PALE2);
        return [$x0, $y0, $x1, $y1];
    }

    private function badge(string $label, float $cx = 1075, float $cy = 425): void
    {
        $this->circle($cx + 4, $cy + 6, 56, self::SHADOW);
        $this->ring($cx, $cy, 56, 14, self::ACCENT, self::WHITE);
        if ($label === '✓') {
            $this->line($cx - 17, $cy + 1, $cx - 5, $cy + 14, 9, self::GREEN);
            $this->line($cx - 5, $cy + 14, $cx + 19, $cy - 12, 9, self::GREEN);
        } elseif ($label !== '') {
            $size = mb_strlen($label) <= 2 ? 22 : 17;
            $this->text($label, $cx, $cy + $size * 0.36, $size, 'Bold', self::NAVY, 'm');
        }
    }

    private function bars(float $x, float $y, float $w1, float $w2): void
    {
        $this->rrect($x, $y, $x + $w1, $y + 9, 4.5, self::NAVY);
        $this->rrect($x, $y + 19, $x + $w2, $y + 25, 3, self::PALE2);
    }

    // ------------------------------------------------------------------ ilustrações

    private function illPassos(string $badge): void
    {
        [$x0, $y0] = $this->card();
        $this->rect($x0 + 58, $y0 + 108, $x0 + 63, $y0 + 300, self::STEP);
        $this->rect($x0 + 58, $y0 + 300, $x0 + 63, $y0 + 320, self::PALE2);
        foreach ([0, 1, 2, 3] as $i) {
            $cy = $y0 + 108 + $i * 62; $done = $i < 3;
            if ($done) $this->circle($x0 + 60, $cy, 22, self::STEP);
            else $this->ring($x0 + 60, $cy, 22, 3, self::PALE, self::WHITE);
            $this->text((string) ($i + 1), $x0 + 60, $cy + 6, 16, 'Bold', $done ? self::WHITE : self::PALE2, 'm');
            $this->rrect($x0 + 100, $cy - 20, $x0 + 390, $cy + 20, 10, $done ? self::PALE : self::WHITE);
            if (!$done) $this->rrect($x0 + 100, $cy - 20, $x0 + 102, $cy + 20, 1, self::PALE);
            if ($done) $this->bars($x0 + 116, $cy - 10, [140, 120, 150][$i], [90, 100, 80][$i]);
            else { $this->rrect($x0 + 116, $cy - 10, $x0 + 226, $cy - 1, 4.5, self::PALE2); $this->rrect($x0 + 116, $cy + 9, $x0 + 186, $cy + 15, 3, self::PALE); }
        }
        $this->badge($badge ?: 'R$');
    }

    private function illDocumento(string $badge): void
    {
        [$x0, $y0] = $this->card(720, 80, 1060, 460);
        $y = $y0 + 96;
        foreach ([260, 230, 270, 180, 250, 210, 240] as $i => $w) {
            $this->rrect($x0 + 28, $y, $x0 + 28 + $w, $y + 10, 5, $i % 3 === 0 ? self::PALE2 : self::PALE);
            $y += 30;
        }
        // assinatura
        $pts = [];
        for ($i = 0; $i <= 40; $i++) { $u = $i / 40; $pts[] = [$x0 + 40 + $u * 150, $y0 + 330 + sin($u * 14) * 9 - $u * 8]; }
        for ($i = 1; $i < count($pts); $i++) $this->line($pts[$i - 1][0], $pts[$i - 1][1], $pts[$i][0], $pts[$i][1], 3.5, self::NAVY);
        $this->rect($x0 + 32, $y0 + 348, $x0 + 210, $y0 + 350, self::PALE2);
        $this->badge($badge ?: '✓', 1060, 440);
    }

    private function illEscudo(string $badge): void
    {
        [$x0, $y0] = $this->card();
        $cx = $x0 + 210; $cy = $y0 + 215;
        $shield = [[$cx, $cy - 110], [$cx + 95, $cy - 72], [$cx + 85, $cy + 30], [$cx, $cy + 112], [$cx - 85, $cy + 30], [$cx - 95, $cy - 72]];
        $this->poly($shield, self::STEP);
        $inner = [[$cx, $cy - 86], [$cx + 72, $cy - 56], [$cx + 64, $cy + 22], [$cx, $cy + 86], [$cx - 64, $cy + 22], [$cx - 72, $cy - 56]];
        $this->poly($inner, self::ACCENT);
        // cadeado
        $this->ring($cx, $cy - 20, 26, 9, self::WHITE, self::ACCENT);
        $this->rect($cx - 35, $cy - 20, $cx + 35, $cy - 8, self::ACCENT);
        $this->rrect($cx - 38, $cy - 12, $cx + 38, $cy + 44, 8, self::WHITE);
        $this->circle($cx, $cy + 12, 8, self::NAVY);
        $this->rect($cx - 3, $cy + 14, $cx + 3, $cy + 30, self::NAVY);
        $this->badge($badge ?: '✓');
    }

    private function illGrafico(string $badge): void
    {
        [$x0, $y0] = $this->card();
        $base = $y0 + 320;
        $this->rect($x0 + 40, $base, $x0 + 390, $base + 3, self::PALE2);
        foreach ([70, 110, 95, 160, 205] as $i => $h) {
            $bx = $x0 + 62 + $i * 66;
            $this->rrect($bx, $base - $h, $bx + 40, $base, 8, $i === 4 ? self::STEP : self::PALE);
        }
        $pts = [[$x0 + 82, $base - 100], [$x0 + 148, $base - 140], [$x0 + 214, $base - 125], [$x0 + 280, $base - 190], [$x0 + 346, $base - 235]];
        for ($i = 1; $i < count($pts); $i++) $this->line($pts[$i - 1][0], $pts[$i - 1][1], $pts[$i][0], $pts[$i][1], 6, self::NAVY);
        foreach ($pts as [$px, $py]) $this->ring($px, $py, 9, 4, self::NAVY, self::WHITE);
        $this->badge($badge ?: 'R$');
    }

    private function illPessoas(string $badge): void
    {
        [$x0, $y0] = $this->card();
        $people = [[$x0 + 110, self::STEP], [$x0 + 210, self::NAVY], [$x0 + 310, self::ACCENT]];
        foreach ($people as $i => [$cx, $col]) {
            $cy = $y0 + 175 + ($i === 1 ? -12 : 0);
            $this->circle($cx, $cy, 34, $col);
            $this->rrect($cx - 52, $cy + 46, $cx + 52, $cy + 140, 40, $col);
            $this->rect($cx - 52, $cy + 112, $cx + 52, $cy + 140, $col);
        }
        $this->rect($x0, $y0 + 310, $x0 + 420, $y0 + 360, self::WHITE);
        $this->rrect($x0 + 40, $y0 + 300, $x0 + 380, $y0 + 312, 6, self::PALE);
        $this->bars($x0 + 40, $y0 + 324, 200, 140);
        $this->badge($badge);
        if ($badge === '') $this->heartBadge();
    }

    private function illConversa(string $badge): void
    {
        [$x0, $y0] = $this->card();
        $bub = function (float $x, float $y, float $w, bool $mine) {
            $c = $mine ? self::STEP : self::PALE;
            $this->rrect($x, $y, $x + $w, $y + 56, 18, $c);
            $tail = $mine ? [[$x + $w - 26, $y + 50], [$x + $w + 4, $y + 64], [$x + $w - 6, $y + 40]] : [[$x + 26, $y + 50], [$x - 4, $y + 64], [$x + 6, $y + 40]];
            $this->poly($tail, $c);
            $this->rrect($x + 20, $y + 16, $x + $w * 0.7, $y + 25, 4.5, $mine ? self::WHITE : self::NAVY);
            $this->rrect($x + 20, $y + 33, $x + $w * 0.45, $y + 39, 3, $mine ? self::PALE2 : self::PALE2);
        };
        $bub($x0 + 32, $y0 + 88, 250, false);
        $bub($x0 + 140, $y0 + 170, 250, true);
        $bub($x0 + 32, $y0 + 252, 210, false);
        $this->badge($badge);
        if ($badge === '') $this->heartBadge();
    }

    private function heartBadge(): void
    {
        $cx = 1075; $cy = 425;
        $this->circle($cx - 9, $cy - 5, 11, [236, 72, 153]);
        $this->circle($cx + 9, $cy - 5, 11, [236, 72, 153]);
        $this->poly([[$cx - 19, $cy - 1], [$cx + 19, $cy - 1], [$cx, $cy + 20]], [236, 72, 153]);
    }

    private function illCalendario(string $badge): void
    {
        [$x0, $y0] = $this->card();
        $gx = $x0 + 40; $gy = $y0 + 90; $cw = 48; $ch = 40;
        foreach (range(0, 6) as $c) $this->rrect($gx + $c * $cw + 8, $gy, $gx + $c * $cw + 36, $gy + 8, 4, self::PALE2);
        $n = 1;
        for ($r = 0; $r < 5; $r++) {
            for ($c = 0; $c < 7; $c++, $n++) {
                if ($n > 31) continue;
                $x = $gx + $c * $cw; $y = $gy + 24 + $r * $ch;
                $hot = $n === 18;
                if ($hot) $this->circle($x + 22, $y + 16, 18, self::STEP);
                $this->text((string) $n, $x + 22, $y + 22, 14, $hot ? 'Bold' : 'Medium', $hot ? self::WHITE : self::NAVY, 'm');
            }
        }
        $this->badge($badge ?: '✓');
    }

    private function illLupa(string $badge): void
    {
        [$x0, $y0] = $this->card();
        $y = $y0 + 96;
        foreach ([300, 260, 320, 240, 290, 200] as $i => $w) {
            $this->rrect($x0 + 32, $y, $x0 + 32 + $w, $y + 10, 5, $i === 2 ? self::PALE2 : self::PALE);
            $y += 34;
        }
        $cx = $x0 + 250; $cy = $y0 + 200;
        $this->line($cx + 58, $cy + 58, $cx + 118, $cy + 118, 26, self::NAVY);
        $this->ring($cx, $cy, 84, 18, self::NAVY, self::PALE);
        $this->rrect($cx - 46, $cy - 16, $cx + 46, $cy - 4, 6, self::STEP);
        $this->rrect($cx - 46, $cy + 8, $cx + 20, $cy + 16, 4, self::PALE2);
        $this->badge($badge ?: 'R$');
    }
}
