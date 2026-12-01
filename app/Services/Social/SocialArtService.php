<?php

namespace App\Services\Social;

use RuntimeException;

/**
 * Artes dos posts automáticos de Instagram/Facebook no padrão visual da
 * Vivensi (o mesmo da capa do blog): fundo azul-marinho, Poppins, categoria
 * em letras espaçadas, cartões claros e "vivensi.app.br" no rodapé.
 *
 * Formato 1080x1350 (4:5, o maior espaço do feed), JPEG (o Instagram só
 * aceita JPEG por URL). Desenhado com GD em 2x e reduzido, para suavizar.
 *
 * Tipos e dados esperados (o gerador de texto já entrega nesse formato):
 *   dica      categoria, titulo, subtitulo, itens[3..5]                        → 1 imagem
 *   carrossel categoria, titulo, subtitulo, passos[{titulo,texto,vivensi}],
 *             final{titulo, itens[], botao}                                    → 2 + passos imagens
 *   frase     categoria, frase, autor                                          → 1 imagem
 *   data      categoria, dia, mes, nome, texto, icone                          → 1 imagem
 */
class SocialArtService
{
    public const W = 1080;
    public const H = 1350;
    private const S = 2;
    private const M = 84;          // margem lateral

    public const TYPES = [
        'carrossel' => 'Carrossel passo a passo',
        'dica'      => 'Dica com lista',
        'frase'     => 'Frase para refletir',
        'data'      => 'Data do terceiro setor',
    ];

    public const ICONS = ['pessoas', 'coracao', 'calendario', 'documento', 'grafico'];

    private const BG     = [8, 52, 122];
    private const SHADOW = [5, 34, 84];
    private const ACCENT = [96, 165, 250];
    private const STEP   = [86, 150, 245];
    private const NAVY   = [12, 50, 118];
    private const PALE   = [232, 240, 252];
    private const PALE2  = [186, 211, 245];
    private const SUB    = [214, 226, 246];
    private const WHITE  = [255, 255, 255];
    private const GREEN  = [16, 185, 129];

    private $im;
    private string $fonts;
    private array $colors = [];

    public function __construct(?string $fontDir = null)
    {
        $this->fonts = rtrim($fontDir ?? dirname(__DIR__, 3) . '/resources/fonts/poppins', '/');
    }

    public static function available(): bool
    {
        return function_exists('imagettftext') && function_exists('imagejpeg');
    }

    /**
     * Desenha as imagens do post. Devolve a lista de JPEGs (bytes), na ordem.
     *
     * @return string[]
     */
    public function render(string $type, array $d): array
    {
        if (!self::available()) {
            throw new RuntimeException('GD com FreeType não está disponível no servidor.');
        }
        return match ($type) {
            'dica'      => [$this->slide(fn () => $this->drawDica($d))],
            'frase'     => [$this->slide(fn () => $this->drawFrase($d))],
            'data'      => [$this->slide(fn () => $this->drawData($d))],
            'carrossel' => $this->carrossel($d),
            default     => throw new RuntimeException("Tipo de arte desconhecido: {$type}"),
        };
    }

    // ------------------------------------------------------------------ tipos

    private function carrossel(array $d): array
    {
        $passos = array_values(array_slice((array) ($d['passos'] ?? []), 0, 6));
        $total = count($passos) + 2;
        $out = [$this->slide(fn () => $this->drawCapa($d, $total))];
        foreach ($passos as $i => $p) {
            $out[] = $this->slide(fn () => $this->drawPasso((array) $p, $i + 1, count($passos), $i + 2, $total, (string) ($d['categoria'] ?? '')));
        }
        $out[] = $this->slide(fn () => $this->drawFinal((array) ($d['final'] ?? []), $total));
        return $out;
    }

    private function drawCapa(array $d, int $total): void
    {
        $this->frame((string) ($d['categoria'] ?? ''));
        [$lines, $size] = $this->fit((string) ($d['titulo'] ?? ''), [80, 72, 64, 58, 52], 'Bold', self::W - 2 * self::M, 5);
        $y = 250;
        $y = $this->paragraph($lines, self::M, $y, $size, 'Bold', self::WHITE, 1.16);
        $sub = trim((string) ($d['subtitulo'] ?? ''));
        if ($sub !== '') {
            $this->paragraph(array_slice($this->wrap($sub, 30, 'Regular', self::W - 2 * self::M), 0, 3), self::M, $y + 34, 30, 'Regular', self::SUB, 1.4);
        }
        // pilha de cartões numerados (sugere "arraste")
        $x0 = 520; $y0 = 880;
        foreach ([[2, self::PALE2], [1, [208, 225, 249]], [0, self::PALE]] as [$k, $col]) {
            $ox = $x0 + $k * 56; $oy = $y0 - $k * 46;
            $this->rrect($ox + 14, $oy + 16, $ox + 400 + 14, $oy + 250 + 16, 30, self::SHADOW);
            $this->rrect($ox, $oy, $ox + 400, $oy + 250, 30, $col);
        }
        $this->circle($x0 + 70, $y0 + 70, 34, self::STEP);
        $this->text('01', $x0 + 70, $y0 + 82, 30, 'Bold', self::WHITE, 'm');
        $this->rrect($x0 + 124, $y0 + 52, $x0 + 350, $y0 + 70, 9, self::PALE2);
        $this->rrect($x0 + 124, $y0 + 86, $x0 + 290, $y0 + 102, 8, [208, 225, 249]);
        $this->rrect($x0 + 46, $y0 + 150, $x0 + 350, $y0 + 166, 8, [208, 225, 249]);
        $this->rrect($x0 + 46, $y0 + 186, $x0 + 300, $y0 + 202, 8, [208, 225, 249]);
        $this->swipe($total, 1);
    }

    private function drawPasso(array $p, int $n, int $of, int $page, int $total, string $categoria): void
    {
        $this->frame('Passo ' . $n . ' de ' . $of);
        $this->text(str_pad((string) $n, 2, '0', STR_PAD_LEFT), self::M - 6, 360, 190, 'Bold', self::ACCENT);
        [$lines, $size] = $this->fit((string) ($p['titulo'] ?? ''), [68, 62, 56, 50], 'Bold', self::W - 2 * self::M, 3);
        $y = $this->paragraph($lines, self::M, 440, $size, 'Bold', self::WHITE, 1.18);
        $texto = trim((string) ($p['texto'] ?? ''));
        $viv = trim((string) ($p['vivensi'] ?? ''));
        $maxLines = $viv !== '' ? 7 : 10;
        foreach ([38, 35, 32, 30] as $ts) {
            $tl = $this->wrap($texto, $ts, 'Regular', self::W - 2 * self::M);
            if (count($tl) <= $maxLines) break;
        }
        $y = $this->paragraph($this->ellipsis(array_slice($tl, 0, $maxLines), count($tl) > $maxLines), self::M, $y + 30, $ts, 'Regular', self::SUB, 1.45);
        if ($viv !== '') {
            $vl = array_slice($this->wrap($viv, 30, 'Medium', self::W - 2 * self::M - 80), 0, 2);
            $h = 92 + count($vl) * 43;
            $top = max($y + 50, 1350 - 150 - $h);
            $this->card(self::M, $top, self::W - self::M, $top + $h);
            $this->text('NO VIVENSI', self::M + 40, $top + 52, 20, 'SemiBold', self::STEP);
            $this->paragraph($vl, self::M + 40, $top + 68, 30, 'Medium', self::NAVY, 1.4);
        }
        $this->swipe($total, $page);
    }

    private function drawFinal(array $f, int $total): void
    {
        $this->frame('Vivensi');
        [$lines, $size] = $this->fit((string) ($f['titulo'] ?? 'Sua organização mais organizada em 2027.'), [64, 58, 52, 48], 'Bold', self::W - 2 * self::M, 4);
        $y = $this->paragraph($lines, self::M, 250, $size, 'Bold', self::WHITE, 1.18);
        $itens = array_values(array_filter(array_map(fn ($i) => trim((string) $i), (array) ($f['itens'] ?? []))));
        $itens = array_slice($itens ?: ['Projetos e metas', 'Beneficiários e atendimentos', 'Financeiro e prestação de contas'], 0, 5);
        $h = 70 + count($itens) * 84;
        $top = max($y + 60, 1350 - 330 - $h);
        $this->card(self::M, $top, self::W - self::M, $top + $h);
        foreach ($itens as $i => $it) {
            $cy = $top + 72 + $i * 84;
            $this->circle(self::M + 66, $cy, 24, self::GREEN);
            $this->line(self::M + 55, $cy + 1, self::M + 63, $cy + 10, 6, self::WHITE);
            $this->line(self::M + 63, $cy + 10, self::M + 79, $cy - 9, 6, self::WHITE);
            $this->text($this->cutTo($it, 28, 'SemiBold', self::W - 2 * self::M - 160), self::M + 116, $cy + 11, 28, 'SemiBold', self::NAVY);
        }
        $botao = trim((string) ($f['botao'] ?? '')) ?: 'Conheça no link da bio';
        $bw = $this->width($botao, 30, 'Bold') + 96;
        $by = $top + $h + 70;
        $this->rrect(self::M, $by, self::M + $bw, $by + 92, 46, self::ACCENT);
        $this->text($botao, self::M + $bw / 2, $by + 57, 30, 'Bold', self::BG, 'm');
        $this->pageNo($total, $total);
    }

    private function drawDica(array $d): void
    {
        $this->frame((string) ($d['categoria'] ?? ''));
        $itens = array_values(array_filter(array_map(fn ($i) => trim((string) $i), (array) ($d['itens'] ?? []))));
        $itens = array_slice($itens, 0, 5);
        $h = $itens ? 56 + count($itens) * 92 : 0;
        $cardTop = 1350 - 140 - $h;
        $room = $cardTop - 60 - 190;
        $sub = trim((string) ($d['subtitulo'] ?? ''));
        foreach ([[72, 4], [64, 4], [58, 4], [52, 5], [46, 5]] as [$size, $max]) {
            $lines = $this->wrap((string) ($d['titulo'] ?? ''), $size, 'Bold', self::W - 2 * self::M);
            $subL = $sub !== '' ? array_slice($this->wrap($sub, 28, 'Regular', self::W - 2 * self::M), 0, 3) : [];
            $need = count($lines) * $size * 1.18 + ($subL ? 30 + count($subL) * 28 * 1.4 : 0);
            if (count($lines) <= $max && $need <= $room) break;
        }
        $y = $this->paragraph(array_slice($lines, 0, $max), self::M, 190, $size, 'Bold', self::WHITE, 1.18);
        if ($subL) {
            $this->paragraph($subL, self::M, $y + 30, 28, 'Regular', self::SUB, 1.4);
        }
        if ($itens) {
            $this->card(self::M, $cardTop, self::W - self::M, $cardTop + $h);
            foreach ($itens as $i => $it) {
                $cy = $cardTop + 74 + $i * 92;
                $this->circle(self::M + 66, $cy, 26, self::STEP);
                $this->text((string) ($i + 1), self::M + 66, $cy + 10, 26, 'Bold', self::WHITE, 'm');
                $this->text($this->cutTo($it, 28, 'SemiBold', self::W - 2 * self::M - 160), self::M + 118, $cy + 10, 28, 'SemiBold', self::NAVY);
            }
        }
    }

    private function drawFrase(array $d): void
    {
        $this->frame((string) ($d['categoria'] ?? 'Para refletir'));
        $this->text('“', self::M - 10, 470, 300, 'Bold', self::ACCENT);
        [$lines, $size] = $this->fit((string) ($d['frase'] ?? ''), [66, 60, 54, 48, 44], 'Bold', self::W - 2 * self::M, 7);
        $y = $this->paragraph($lines, self::M, 520, $size, 'Bold', self::WHITE, 1.22);
        $this->rect(self::M, $y + 40, self::M + 110, $y + 48, self::ACCENT);
        $autor = trim((string) ($d['autor'] ?? ''));
        if ($autor !== '') {
            $this->text($this->cutTo($autor, 28, 'Medium', self::W - 2 * self::M), self::M, $y + 110, 28, 'Medium', self::SUB);
        }
    }

    private function drawData(array $d): void
    {
        $this->frame((string) ($d['categoria'] ?? 'Data do terceiro setor'));
        $dia = (string) ($d['dia'] ?? '');
        $this->text($dia, self::M - 6, 420, 220, 'Bold', self::WHITE);
        $dx = self::M + $this->width($dia, 220, 'Bold') + 28;
        $this->spaced(mb_strtoupper('de ' . trim((string) ($d['mes'] ?? ''))), $dx, 400, 34, 'SemiBold', self::ACCENT, 3);
        [$lines, $size] = $this->fit((string) ($d['nome'] ?? ''), [64, 58, 52, 46], 'Bold', self::W - 2 * self::M, 3);
        $y = $this->paragraph($lines, self::M, 520, $size, 'Bold', self::WHITE, 1.18);
        $txt = array_slice($this->wrap((string) ($d['texto'] ?? ''), 30, 'Regular', self::W - 2 * self::M), 0, 5);
        $this->paragraph($txt, self::M, $y + 34, 30, 'Regular', self::SUB, 1.45);
        $icon = in_array($d['icone'] ?? '', self::ICONS, true) ? $d['icone'] : 'calendario';
        $x0 = self::W - self::M - 330; $y0 = 1350 - 140 - 330;
        $this->card($x0, $y0, $x0 + 330, $y0 + 330);
        $this->{'icon' . ucfirst($icon)}($x0 + 165, $y0 + 165);
    }

    // ------------------------------------------------------------------ ícones (centro cx, cy; cabem em ~220px)

    private function iconPessoas(float $cx, float $cy): void
    {
        foreach ([[-80, 10, self::STEP], [80, 10, self::STEP], [0, -14, self::NAVY]] as [$dx, $dy, $c]) {
            $this->circle($cx + $dx, $cy - 52 + $dy, 34, $c);
            $this->rrect($cx + $dx - 52, $cy - 6 + $dy, $cx + $dx + 52, $cy + 100 + $dy, 44, $c);
        }
    }

    private function iconCoracao(float $cx, float $cy): void
    {
        $this->circle($cx - 46, $cy - 30, 56, self::STEP);
        $this->circle($cx + 46, $cy - 30, 56, self::STEP);
        $this->poly([[$cx - 100, $cy - 6], [$cx + 100, $cy - 6], [$cx, $cy + 96]], self::STEP);
        $this->circle($cx - 54, $cy - 44, 14, [150, 195, 252]);
    }

    private function iconCalendario(float $cx, float $cy): void
    {
        $this->rrect($cx - 100, $cy - 80, $cx + 100, $cy + 100, 22, self::PALE2);
        $this->rrect($cx - 100, $cy - 80, $cx + 100, $cy - 30, 22, self::STEP);
        $this->rect($cx - 100, $cy - 50, $cx + 100, $cy - 30, self::STEP);
        foreach ([-56, 56] as $dx) $this->rrect($cx + $dx - 9, $cy - 104, $cx + $dx + 9, $cy - 60, 9, self::NAVY);
        for ($r = 0; $r < 3; $r++) for ($c = 0; $c < 4; $c++) {
            $x = $cx - 66 + $c * 44; $y = $cy - 2 + $r * 34;
            $this->rrect($x - 13, $y - 11, $x + 13, $y + 11, 5, ($r === 1 && $c === 2) ? self::NAVY : self::WHITE);
        }
    }

    private function iconDocumento(float $cx, float $cy): void
    {
        $this->rrect($cx - 80, $cy - 100, $cx + 80, $cy + 100, 18, self::WHITE);
        $this->rrect($cx - 80, $cy - 100, $cx + 80, $cy + 100, 18, self::PALE2);
        $this->rrect($cx - 72, $cy - 92, $cx + 72, $cy + 92, 14, self::WHITE);
        foreach ([-56, -24, 8] as $i => $dy) $this->rrect($cx - 50, $cy + $dy - 7, $cx + ($i === 2 ? 20 : 50), $cy + $dy + 7, 7, self::PALE2);
        $this->circle($cx + 44, $cy + 58, 36, self::GREEN);
        $this->line($cx + 28, $cy + 58, $cx + 40, $cy + 70, 9, self::WHITE);
        $this->line($cx + 40, $cy + 70, $cx + 62, $cy + 44, 9, self::WHITE);
    }

    private function iconGrafico(float $cx, float $cy): void
    {
        foreach ([[-78, 60], [-26, 110], [26, 80], [78, 160]] as $i => [$dx, $h]) {
            $this->rrect($cx + $dx - 20, $cy + 90 - $h, $cx + $dx + 20, $cy + 90, 10, $i === 3 ? self::NAVY : self::STEP);
        }
        $this->rrect($cx - 110, $cy + 92, $cx + 110, $cy + 100, 4, self::PALE2);
    }

    // ------------------------------------------------------------------ moldura

    private function slide(callable $draw): string
    {
        $this->im = imagecreatetruecolor(self::W * self::S, self::H * self::S);
        imagealphablending($this->im, true);
        $this->colors = [];
        $this->rect(0, 0, self::W, self::H, self::BG);
        $draw();
        $out = imagecreatetruecolor(self::W, self::H);
        imagecopyresampled($out, $this->im, 0, 0, 0, 0, self::W, self::H, self::W * self::S, self::H * self::S);
        ob_start();
        imagejpeg($out, null, 90);
        $jpg = (string) ob_get_clean();
        imagedestroy($out);
        imagedestroy($this->im);
        return $jpg;
    }

    private function frame(string $categoria): void
    {
        $this->rect(self::M, 0, self::M + 80, 10, self::ACCENT);
        $cat = mb_strtoupper(trim($categoria));
        if ($cat !== '') {
            $this->spaced($this->cutTo($cat, 21, 'SemiBold', self::W - 2 * self::M - 120), self::M, 122, 21, 'SemiBold', self::ACCENT, 5);
        }
        $this->text('vivensi.app.br', self::M, self::H - 70, 22, 'SemiBold', self::ACCENT);
    }

    private function swipe(int $total, int $page): void
    {
        $this->pageNo($total, $page);
        $label = 'arraste para o lado';
        $w = $this->width($label, 22, 'SemiBold');
        $x = self::W - self::M - 56 - $w - 70;
        $this->text($label, $x, self::H - 70, 22, 'SemiBold', self::SUB);
        $ax = $x + $w + 16; $ay = self::H - 78;
        $this->line($ax, $ay, $ax + 34, $ay, 5, self::SUB);
        $this->line($ax + 22, $ay - 11, $ax + 34, $ay, 5, self::SUB);
        $this->line($ax + 22, $ay + 11, $ax + 34, $ay, 5, self::SUB);
    }

    private function pageNo(int $total, int $page): void
    {
        $this->text($page . '/' . $total, self::W - self::M, self::H - 70, 22, 'SemiBold', self::ACCENT, 'r');
    }

    private function card(float $x0, float $y0, float $x1, float $y1): void
    {
        $this->rrect($x0 + 14, $y0 + 16, $x1 + 14, $y1 + 16, 30, self::SHADOW);
        $this->rrect($x0, $y0, $x1, $y1, 30, self::PALE);
    }

    // ------------------------------------------------------------------ texto

    /** Escolhe o maior corpo em que o texto cabe em até $maxLines linhas. */
    private function fit(string $s, array $sizes, string $w, float $maxW, int $maxLines): array
    {
        $s = trim(preg_replace('/\s+/u', ' ', $s));
        foreach ($sizes as $size) {
            $lines = $this->wrap($s, $size, $w, $maxW);
            if (count($lines) <= $maxLines) return [$lines, $size];
        }
        $lines = $this->wrap($s, end($sizes), $w, $maxW);
        return [$this->ellipsis(array_slice($lines, 0, $maxLines), true), end($sizes)];
    }

    /** Escreve as linhas a partir do topo $y; devolve o y do fim do bloco. */
    private function paragraph(array $lines, float $x, float $y, float $size, string $w, array $c, float $lead): float
    {
        $lh = $size * $lead;
        foreach ($lines as $ln) {
            $y += $lh;
            $this->text($ln, $x, $y - $lh * 0.24, $size, $w, $c);
        }
        return $y;
    }

    private function ellipsis(array $lines, bool $cut): array
    {
        if ($cut && $lines) {
            $lines[count($lines) - 1] = rtrim($lines[count($lines) - 1], " ,.;:") . '…';
        }
        return $lines;
    }

    private function cutTo(string $s, float $size, string $w, float $maxW): string
    {
        if ($this->width($s, $size, $w) <= $maxW) return $s;
        while (mb_strlen($s) > 1 && $this->width($s . '…', $size, $w) > $maxW) {
            $s = mb_substr($s, 0, -1);
        }
        return rtrim($s) . '…';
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
        foreach (preg_split('/\s+/u', trim($s)) ?: [] as $word) {
            if ($word === '') continue;
            $try = $line === '' ? $word : "$line $word";
            if ($line !== '' && $this->width($try, $size, $w) > $maxW) { $out[] = $line; $line = $word; }
            else $line = $try;
        }
        if ($line !== '') $out[] = $line;
        return $out;
    }

    private function text(string $s, float $x, float $y, float $size, string $w, array $c, string $anchor = 'l'): void
    {
        $sz = $size * self::S * 0.75;
        $x *= self::S;
        if ($anchor !== 'l') {
            $b = imagettfbbox($sz, 0, $this->font($w), $s);
            $x -= ($b[2] - $b[0]) / ($anchor === 'm' ? 2 : 1);
        }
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

    private function c(array $rgb): int
    {
        $k = implode(',', $rgb);
        return $this->colors[$k] ??= imagecolorallocate($this->im, $rgb[0], $rgb[1], $rgb[2]);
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

    private function line(float $x0, float $y0, float $x1, float $y1, float $w, array $c): void
    {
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
}
