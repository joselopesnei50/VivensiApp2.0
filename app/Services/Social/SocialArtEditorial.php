<?php

namespace App\Services\Social;

use RuntimeException;

/**
 * Visuais "Editorial" e "Com foto" e o tipo "Bastidores" das artes dos posts
 * automáticos das organizações (usado pelo SocialArtService).
 *
 *  editorial  fundo branco, título grande em Anton (maiúsculas), as últimas
 *             linhas na cor da organização, rodapé com logo e @;
 *  foto       a foto da organização em destaque (capa do carrossel, dica,
 *             data), em duotone atrás da frase e ao lado dos números; os
 *             slides de passo e o final do carrossel seguem o editorial;
 *  bastidores duas fotos em "polaroides" (ou uma) com título e frase.
 *
 * Coordenadas em 1x (1080 × 1350); o desenho é feito em 2x e reduzido.
 */
trait SocialArtEditorial
{
    /** @var \GdImage[] fotos da organização para este post */
    private array $photos = [];
    /** Paleta dos visuais editorial e foto (sai da cor da organização). */
    private array $e = [];

    public static function editorialPalette(string $hex): array
    {
        $base = preg_match('/^#?([0-9a-f]{6})$/i', $hex, $m)
            ? array_map('hexdec', str_split($m[1], 2)) : [15, 118, 110];
        $white = [255, 255, 255]; $black = [0, 0, 0]; $ink = [22, 22, 28];
        $brand = self::towardRgb($base, $black, $white, 3.0);           // título grande no branco
        $pale = self::mixRgb($white, $base, 0.13);
        $panel = self::towardRgb($base, $black, $white, 4.8);           // fundo do texto sob a foto
        $shade = self::mixRgb($base, $black, 0.86);
        return [
            'brand' => $brand,
            'dark'  => self::towardRgb(self::mixRgb($base, $black, 0.45), $black, $pale, 7.0),
            'pale'  => $pale,
            'pale2' => self::mixRgb($white, $base, 0.30),
            'ink'   => $ink,
            'grey'  => [88, 88, 98],
            'white' => $white,
            'line'  => [232, 230, 236],
            'on'    => self::contrast($brand, $white) >= 3.0 ? $white : $ink,
            'panel' => $panel,
            'panel_soft' => self::towardRgb(self::mixRgb($white, $panel, 0.16), $white, $panel, 4.5),
            'duo_dark'  => self::mixRgb($base, $black, 0.72),
            'duo_light' => self::mixRgb($base, $white, 0.45),
            'shade' => $shade,
            'glow'  => self::towardRgb(self::mixRgb($base, $white, 0.25), $white, $shade, 4.5),
            'frame' => self::mixRgb(self::mixRgb($base, $white, 0.45), $white, 0.4),
        ];
    }

    private static function mixRgb(array $a, array $b, float $t): array
    {
        return array_map(fn ($x, $y) => (int) round($x + ($y - $x) * $t), $a, $b);
    }

    private static function towardRgb(array $c, array $to, array $against, float $min): array
    {
        for ($i = 0; $i < 40 && self::contrast($c, $against) < $min; $i++) $c = self::mixRgb($c, $to, 0.08);
        return $c;
    }

    private function loadPhotos(array $photos): void
    {
        $this->photos = [];
        foreach (array_slice($photos, 0, 3) as $bytes) {
            $im = is_string($bytes) && $bytes !== '' ? @imagecreatefromstring($bytes) : false;
            if (!$im) continue;
            if (!imageistruecolor($im)) imagepalettetotruecolor($im);
            $this->photos[] = $im;
        }
    }

    private function freePhotos(): void
    {
        foreach ($this->photos as $im) imagedestroy($im);
        $this->photos = [];
    }

    // ------------------------------------------------------------------ tipos

    private function renderEditorial(string $type, array $d, string $visual): array
    {
        $foto = $visual === 'foto' && $this->photos;
        $white = $this->e['white'];
        return match ($type) {
            'carrossel' => $this->edCarrossel($d, $foto),
            'dica'      => [$foto ? $this->slide(fn () => $this->fotoDestaque($d, 'dica'), $this->e['panel'])
                                  : $this->slide(fn () => $this->edDica($d), $white)],
            'data'      => [$foto ? $this->slide(fn () => $this->fotoDestaque($d, 'data'), $this->e['panel'])
                                  : $this->slide(fn () => $this->edData($d), $white)],
            'frase'     => [$foto ? $this->slide(fn () => $this->fotoFrase($d), $this->e['shade'])
                                  : $this->slide(fn () => $this->edFrase($d), $white)],
            'numeros'   => [$this->slide(fn () => $this->edNumeros($d, $foto), $white)],
            default     => throw new RuntimeException("Tipo de arte desconhecido: {$type}"),
        };
    }

    private function edCarrossel(array $d, bool $foto): array
    {
        $passos = array_values(array_slice((array) ($d['passos'] ?? []), 0, 6));
        $total = count($passos) + 2;
        $out = [$foto
            ? $this->slide(fn () => $this->fotoDestaque($d, 'capa', $total), $this->e['panel'])
            : $this->slide(fn () => $this->edCapa($d, $total), $this->e['white'])];
        foreach ($passos as $i => $p) {
            $out[] = $this->slide(fn () => $this->edPasso((array) $p, $i + 1, $i + 2, $total), $this->e['white']);
        }
        $out[] = $this->slide(fn () => $this->edFinal((array) ($d['final'] ?? []), $total), $this->e['white']);
        return $out;
    }

    private function edCapa(array $d, int $total): void
    {
        $e = $this->e;
        $this->circle(self::W, 480, 330, $e['pale']);
        $this->edTop();
        $this->chip((string) ($d['categoria'] ?? ''), self::M, 66, $e['pale'], $e['dark']);
        $this->text("1 / {$total}", self::W - self::M, 101, 26, 'SemiBold', $e['brand'], 'r');
        [$lines, $size] = $this->fitB(mb_strtoupper((string) ($d['titulo'] ?? '')), [150, 136, 122, 110, 98, 88], 'Anton', self::W - 2 * self::M, 4);
        $ry = $this->antonBlock($lines, self::M, 250, $size) + 46;
        $this->rect(self::M, $ry, self::M + 110, $ry + 10, $e['ink']);
        $this->textLines((string) ($d['subtitulo'] ?? ''), self::M, $ry + 44, 36, 'Regular', $e['grey'], 1.5, self::W - 2 * self::M - 60, 3, self::H - 175);
        $this->edFooter(true);
    }

    private function edPasso(array $p, int $n, int $page, int $total): void
    {
        $e = $this->e;
        $this->edTop();
        $this->text(str_pad((string) $n, 2, '0', STR_PAD_LEFT), self::W - self::M + 10, 150 + $this->capH(300, 'Anton'), 300, 'Anton', $e['pale'], 'r');
        $this->chip('Passo ' . $n, self::M, 66, $e['pale'], $e['dark']);
        $this->text("{$page} / {$total}", self::W - self::M, 101, 26, 'SemiBold', $e['brand'], 'r');
        [$lines, $size] = $this->fitB(mb_strtoupper((string) ($p['titulo'] ?? '')), [126, 112, 100, 90, 80], 'Anton', self::W - 2 * self::M, 3);
        $ry = $this->antonBlock($lines, self::M, 300, $size) + 46;
        $this->rect(self::M, $ry, self::M + 110, $ry + 10, $e['ink']);

        $dest = trim((string) ($p['destaque'] ?? $p['vivensi'] ?? ''));
        $dl = $dest !== '' ? array_slice($this->wrap($dest, 32, 'SemiBold', self::W - 2 * self::M - 150), 0, 2) : [];
        $cardH = $dl ? max(116, 44 + count($dl) * 46 + 26) : 0;
        $bottom = self::H - 175 - ($cardH ? $cardH + 40 : 0);
        $top = $ry + 44;
        foreach ([[36, 1.5], [33, 1.5], [30, 1.48]] as [$ts, $lead]) {
            $tl = $this->wrap((string) ($p['texto'] ?? ''), $ts, 'Regular', self::W - 2 * self::M);
            $max = max(1, (int) floor(($bottom - $top) / ($ts * $lead)));
            if (count($tl) <= $max) break;
        }
        $y = $this->paragraph($this->ellipsis(array_slice($tl, 0, $max), count($tl) > $max), self::M, $top, $ts, 'Regular', $e['grey'], $lead);
        if ($dl) {
            $cy = min($y + 40, self::H - 175 - $cardH);
            $this->rrect(self::M, $cy, self::W - self::M, $cy + $cardH, 34, $e['pale']);
            $this->checkIcon(self::M + 34, $cy + ($cardH - 52) / 2, 52);
            $this->paragraph($dl, self::M + 110, $cy + ($cardH - count($dl) * 46) / 2 - 2, 32, 'SemiBold', $e['ink'], 1.44);
        }
        $this->edFooter(true);
    }

    private function edFinal(array $f, int $total): void
    {
        $e = $this->e;
        $this->edTop();
        $this->chip((string) ($this->brand['nome'] ?? 'Faça parte'), self::M, 66, $e['pale'], $e['dark']);
        $this->text("{$total} / {$total}", self::W - self::M, 101, 26, 'SemiBold', $e['brand'], 'r');
        $titulo = trim((string) ($f['titulo'] ?? '')) ?: 'Faça parte desse trabalho.';
        [$lines, $size] = $this->fitB(mb_strtoupper($titulo), [116, 104, 94, 84, 76], 'Anton', self::W - 2 * self::M, 3);
        $ry = $this->antonBlock($lines, self::M, 230, $size) + 46;
        $this->rect(self::M, $ry, self::M + 110, $ry + 10, $e['ink']);

        $itens = array_values(array_filter(array_map(fn ($i) => trim((string) $i), (array) ($f['itens'] ?? []))));
        $itens = $itens ?: ['Doe', 'Seja voluntário', 'Compartilhe este post'];
        $botao = trim((string) ($f['botao'] ?? '')) ?: 'Saiba mais no link da bio';
        $top = $ry + 50;
        $n = min(4, count($itens));
        while ($n > 1 && $top + 36 + $n * 76 + 40 + 88 > self::H - 180) $n--;
        $h = 36 + $n * 76;
        $this->rrect(self::M, $top, self::W - self::M, $top + $h, 34, $e['pale']);
        foreach (array_slice($itens, 0, $n) as $i => $it) {
            $cy = $top + 18 + $i * 76 + 38;
            $this->checkIcon(self::M + 32, $cy - 24, 48);
            $this->text($this->cutTo($it, 32, 'SemiBold', self::W - 2 * self::M - 140), self::M + 104, $cy + 32 * 0.36, 32, 'SemiBold', $e['ink']);
        }
        $by = $top + $h + 40;
        $bw = min(self::W - 2 * self::M, $this->width($botao, 30, 'Bold') + 96);
        $this->rrect(self::M, $by, self::M + $bw, $by + 88, 44, $e['brand']);
        $this->text($this->cutTo($botao, 30, 'Bold', $bw - 60), self::M + $bw / 2, $by + 44 + 30 * 0.36, 30, 'Bold', $e['on'], 'm');
        $this->edFooter(false);
    }

    private function edDica(array $d): void
    {
        $e = $this->e;
        $this->edTop();
        $this->chip((string) ($d['categoria'] ?? ''), self::M, 66, $e['pale'], $e['dark']);
        $itens = array_slice(array_values(array_filter(array_map(fn ($i) => trim((string) $i), (array) ($d['itens'] ?? [])))), 0, 5);
        $cardH = $itens ? 36 + count($itens) * 80 : 0;
        $sub = trim((string) ($d['subtitulo'] ?? ''));
        $subL = $sub !== '' ? array_slice($this->wrap($sub, 34, 'Regular', self::W - 2 * self::M), 0, 2) : [];
        $fixed = 56 + ($subL ? 36 + count($subL) * 34 * 1.45 : 0) + ($cardH ? 44 + $cardH : 0);
        $titulo = mb_strtoupper((string) ($d['titulo'] ?? ''));
        foreach ([124, 112, 100, 90, 80, 72, 64] as $size) {
            $lines = $this->wrap($titulo, $size, 'Anton', self::W - 2 * self::M);
            $th = $this->capH($size, 'Anton') + (count($lines) - 1) * $size * 1.18;
            if (count($lines) <= 4 && 200 + $th + $fixed <= self::H - 175) break;
        }
        if (count($lines) <= 4) [$lines] = $this->fitB($titulo, [$size], 'Anton', self::W - 2 * self::M, 4);
        $ry = $this->antonBlock(array_slice($lines, 0, 4), self::M, 200, $size) + 46;
        $this->rect(self::M, $ry, self::M + 110, $ry + 10, $e['ink']);
        $y = $ry + 10;
        if ($subL) $y = $this->paragraph($subL, self::M, $y + 26, 34, 'Regular', $e['grey'], 1.45);
        if ($itens) {
            $top = max($y + 44, self::H - 175 - $cardH);
            $this->rrect(self::M, $top, self::W - self::M, $top + $cardH, 34, $e['pale']);
            foreach ($itens as $i => $it) {
                $cy = $top + 18 + $i * 80 + 40;
                $this->circle(self::M + 58, $cy, 26, $e['brand']);
                $this->text((string) ($i + 1), self::M + 58, $cy + 26 * 0.36, 26, 'Bold', $e['on'], 'm');
                $this->text($this->cutTo($it, 32, 'SemiBold', self::W - 2 * self::M - 140), self::M + 108, $cy + 32 * 0.36, 32, 'SemiBold', $e['ink']);
            }
        }
        $this->edFooter(false);
    }

    private function edFrase(array $d): void
    {
        $e = $this->e;
        $this->rect(0, 0, self::W, self::H, $e['pale']);
        $this->edTop();
        $this->chip((string) ($d['categoria'] ?? 'Para refletir'), self::M, 66, $e['white'], $e['dark']);
        [$lines, $size] = $this->fitB((string) ($d['frase'] ?? ''), [84, 76, 68, 60, 54, 48], 'Serif', self::W - 2 * self::M, 6);
        $top = $this->quoteTop(count($lines) * $size * 1.24, trim((string) ($d['autor'] ?? '')) !== '', 150, self::H - 170);
        $this->text('“', self::M - 8, $top + 0.69 * 380, 380, 'Serif', $e['brand']);
        $y = $this->paragraph($lines, self::M, $top + 110, $size, 'Serif', $e['ink'], 1.24);
        $this->rect(self::M, $y + 34, self::M + 100, $y + 42, $e['brand']);
        $autor = trim((string) ($d['autor'] ?? ''));
        if ($autor !== '') {
            $this->text($this->cutTo($autor, 30, 'SemiBold', self::W - 2 * self::M), self::M, $y + 100, 30, 'SemiBold', $e['grey']);
        }
        $this->edFooter(false, $e['pale2']);
    }

    private function edData(array $d): void
    {
        $e = $this->e;
        $this->edTop();
        $this->chip((string) ($d['categoria'] ?? 'Data do terceiro setor'), self::M, 66, $e['pale'], $e['dark']);
        $dia = (string) ($d['dia'] ?? '');
        $mes = mb_strtoupper('de ' . trim((string) ($d['mes'] ?? '')));
        $base = 190 + $this->capH(300, 'Anton');
        $this->text($dia, self::M - 4, $base, 300, 'Anton', $e['brand']);
        $dx = self::M + $this->width($dia, 300, 'Anton') + 30;
        if ($dx + $this->width($mes, 76, 'Anton') <= self::W - self::M) {
            $this->text($mes, $dx, $base, 76, 'Anton', $e['ink']);
        } else {
            $base += 96;
            $this->text($mes, self::M, $base, 76, 'Anton', $e['ink']);
        }
        [$lines, $size] = $this->fitB((string) ($d['nome'] ?? ''), [66, 60, 54, 48], 'Bold', self::W - 2 * self::M, 3);
        $y = $this->paragraph($lines, self::M, $base + 50, $size, 'Bold', $e['ink'], 1.2);
        $this->rect(self::M, $y + 30, self::M + 110, $y + 40, $e['brand']);
        $this->textLines((string) ($d['texto'] ?? ''), self::M, $y + 70, 34, 'Regular', $e['grey'], 1.5, self::W - 2 * self::M, 4, self::H - 175);
        $this->edFooter(false);
    }

    /** Resultados do mês: números em cartões lado a lado; com fotos, duas fotos embaixo. */
    private function edNumeros(array $d, bool $foto): void
    {
        $e = $this->e;
        $this->edTop();
        $this->brandTag(self::M, 50, 60, $e['ink'], $e['grey'], self::W - 2 * self::M);
        $this->spaced($this->cutTo(mb_strtoupper(trim((string) ($d['categoria'] ?? 'Resultados do mês'))), 24, 'SemiBold', 760), self::M, 214, 24, 'SemiBold', $e['brand'], 6);
        [$lines, $size] = $this->fitB((string) ($d['titulo'] ?? ''), [64, 58, 52, 48], 'Bold', self::W - 2 * self::M, 2);
        $y = $this->paragraph($lines, self::M, 232, $size, 'Bold', $e['ink'], 1.22);

        $itens = array_values(array_slice(array_filter((array) ($d['itens'] ?? []), fn ($i) => is_array($i) && trim((string) ($i['valor'] ?? '')) !== ''), 0, 3));
        $n = max(1, count($itens));
        $gap = 22;
        $cw = (self::W - 2 * self::M - ($n - 1) * $gap) / $n;
        $ch = $foto ? 300 : 340;
        $top = $y + 40;
        foreach ($itens as $k => $it) {
            $x = self::M + $k * ($cw + $gap);
            $this->rrect($x, $top, $x + $cw, $top + $ch, 30, $e['pale']);
            $this->miniIcon($k, $x + 58, $top + 62, 28, $e['brand']);
            $valor = (string) $it['valor'];
            $vs = $n === 1 ? 150 : 98;
            while ($vs > 52 && $this->width($valor, $vs, 'Anton') > $cw - 60) $vs -= 6;
            $this->text($valor, $x + 30, $top + 108 + $this->capH($vs, 'Anton'), $vs, 'Anton', $e['dark']);
            $rl = array_slice($this->wrap((string) ($it['rotulo'] ?? ''), 27, 'Medium', $cw - 60), 0, 2);
            $this->paragraph($rl, $x + 30, $top + $ch - 26 - count($rl) * 36, 27, 'Medium', $e['ink'], 1.33);
        }
        $y = $top + $ch;
        if ($foto) {
            $y += 30;
            $ph = self::H - 80 - $y;
            if (count($this->photos) >= 2) {
                $pw = (self::W - 2 * self::M - $gap) / 2;
                $this->roundPhoto(0, self::M, $y, $pw, $ph, 30);
                $this->roundPhoto(1, self::M + $pw + $gap, $y, $pw, $ph, 30);
            } else {
                $this->roundPhoto(0, self::M, $y, self::W - 2 * self::M, $ph, 30);
            }
            $this->text($this->handle(), self::W - self::M, self::H - 34, 24, 'Medium', $e['grey'], 'r');
            return;
        }
        $this->textLines((string) ($d['texto'] ?? ''), self::M, $y + 40, 32, 'Regular', $e['grey'], 1.5, self::W - 2 * self::M, 3, self::H - 175);
        $this->edFooter(false);
    }

    /**
     * Foto grande no alto, que se funde num painel na cor da organização.
     * $mode: capa (do carrossel), dica ou data.
     */
    private function fotoDestaque(array $d, string $mode, int $total = 1): void
    {
        $e = $this->e;
        if ($mode === 'data') {
            $chipTxt = trim(($d['dia'] ?? '') . ' ' . mb_substr((string) ($d['mes'] ?? ''), 0, 3));
            $side = (string) ($d['categoria'] ?? '');
            $title = (string) ($d['nome'] ?? '');
            $sub = (string) ($d['texto'] ?? '');
        } else {
            $chipTxt = (string) ($d['categoria'] ?? '');
            $side = '';
            $title = (string) ($d['titulo'] ?? '');
            $sub = (string) ($d['subtitulo'] ?? '');
        }
        $itens = $mode === 'dica' ? array_slice(array_values(array_filter(array_map(fn ($i) => trim((string) $i), (array) ($d['itens'] ?? [])))), 0, 5) : [];

        [$tl, $ts] = $this->fitB($title, [62, 56, 50, 46], 'Bold', self::W - 2 * self::M, 3);
        $sl = trim($sub) !== '' ? array_slice($this->wrap($sub, 32, 'Regular', self::W - 2 * self::M), 0, $itens ? 1 : 3) : [];
        $content = 96 + count($tl) * $ts * 1.25 + 24 + 8 + ($sl ? 26 + count($sl) * 48 : 0) + ($itens ? 30 + count($itens) * 62 : 0) + 110;
        $phH = (int) max(440, min(810, self::H - $content + 40));

        $this->photo(0, 0, 0, self::W, $phH, 0.35);
        $this->vgrad(0, $phH - 240, self::W, $phH + 1, $e['panel'], 0.0, 1.0, 2.2);
        $this->vgrad(0, 0, self::W, 200, [0, 0, 0], 0.28, 0.0, 1.0);
        $this->logoPill(self::M - 20, 56);

        $y = $phH - 40;
        $w1 = $chipTxt !== '' ? $this->chip($chipTxt, self::M, $y, $e['white'], $e['dark']) : 0;
        if ($side !== '') {
            $this->text($this->cutTo($side, 28, 'Medium', self::W - 2 * self::M - $w1 - 24), self::M + $w1 + 24, $y + 24 + 28 * 0.36, 28, 'Medium', $e['panel_soft']);
        }
        $y = $this->paragraph($tl, self::M, $y + 84, $ts, 'Bold', $e['white'], 1.25);
        $y += 22;
        $this->rect(self::M, $y, self::M + 90, $y + 8, $e['white']);
        $y += 8;
        if ($sl) $y = $this->paragraph($sl, self::M, $y + 20, 32, 'Regular', $e['panel_soft'], 1.5);
        if ($itens) {
            $y += 30;
            foreach ($itens as $i => $it) {
                $cy = $y + 31 + $i * 62;
                $this->circle(self::M + 22, $cy, 22, $e['white']);
                $this->text((string) ($i + 1), self::M + 22, $cy + 22 * 0.36, 22, 'Bold', $e['panel'], 'm');
                $this->text($this->cutTo($it, 30, 'SemiBold', self::W - 2 * self::M - 70), self::M + 64, $cy + 30 * 0.36, 30, 'SemiBold', $e['white']);
            }
        }
        if ($mode === 'capa') {
            $this->text($this->handle(), self::M, self::H - 64, 26, 'Medium', $e['panel_soft']);
            $cx = self::W - self::M - 40; $cy = self::H - 74;
            $this->text('arraste', $cx - 62, $cy + 24 * 0.36, 24, 'Medium', $e['panel_soft'], 'r');
            $this->arrowButton($cx, $cy, 40, $e['white'], $e['panel']);
        } else {
            $this->text($this->handle(), self::W - self::M, self::H - 64, 26, 'Medium', $e['panel_soft'], 'r');
        }
    }

    /** Frase sobre a foto da organização em duotone na cor dela. */
    private function fotoFrase(array $d): void
    {
        $e = $this->e;
        $this->duotonePhoto(0, $e['duo_dark'], $e['duo_light']);
        $this->vgrad(0, 0, self::W, self::H, $e['shade'], 0.18, 0.86, 1.3);
        $fx0 = self::M - 30; $fy0 = 170; $fx1 = self::W - self::M + 30; $fy1 = self::H - 180;
        foreach ([[$fx0, $fy0, $fx1, $fy0 + 3], [$fx0, $fy1 - 3, $fx1, $fy1], [$fx0, $fy0, $fx0 + 3, $fy1], [$fx1 - 3, $fy0, $fx1, $fy1]] as [$a, $b, $c, $dd]) {
            $this->rect($a, $b, $c, $dd, $e['frame']);
        }
        $this->brandTag(self::M, 60, 72, $e['white'], $e['frame'], self::W - 2 * self::M, true, false);
        [$lines, $size] = $this->fitB((string) ($d['frase'] ?? ''), [80, 72, 64, 58, 52], 'Serif', self::W - 2 * self::M - 40, 5);
        $top = $this->quoteTop(count($lines) * $size * 1.28, trim((string) ($d['autor'] ?? '')) !== '', $fy0 + 20, $fy1 - 20);
        $this->text('“', self::M + 4, $top + 0.69 * 380, 380, 'Serif', $e['glow']);
        $y = $this->paragraph($lines, self::M + 10, $top + 110, $size, 'Serif', $e['white'], 1.28);
        $this->rect(self::M + 10, $y + 30, self::M + 100, $y + 37, $e['glow']);
        $autor = trim((string) ($d['autor'] ?? ''));
        if ($autor !== '') {
            $this->text($this->cutTo($autor, 30, 'SemiBold', self::W - 2 * self::M - 40), self::M + 10, $y + 94, 30, 'SemiBold', $e['frame']);
        }
        $this->text($this->handle(), self::W / 2, self::H - 96, 26, 'Medium', $e['frame'], 'm');
    }

    /** Bastidores: uma ou duas fotos em polaroides sobre um fundo pontilhado. */
    private function drawBastidores(array $d): void
    {
        $e = $this->e;
        for ($y = 0, $row = 0; $y < self::H; $y += 46, $row++) {
            for ($x = ($row % 2) * 23; $x < self::W; $x += 46) $this->circle($x, $y, 2.6, $e['pale2']);
        }
        $pillW = $this->logoPill(self::M - 20, 56, 560);
        $hd = $this->handle();
        if ($hd !== ($this->brand['nome'] ?? '')) {
            $room = self::W - self::M - (self::M - 20 + $pillW + 30);
            if ($room > 120) $this->text($this->cutTo($hd, 26, 'Medium', $room), self::W - self::M, 98 + 26 * 0.36, 26, 'Medium', $e['dark'], 'r');
        }
        if (count($this->photos) >= 2) {
            $this->polaroid(1, 430, 470, 7, null, 250, 40);
            $this->polaroid(0, 500, 560, -4, 60, 236);
        } else {
            $this->polaroid(0, 620, 590, -3, null, 220);
        }
        $this->chip((string) ($d['categoria'] ?? 'Bastidores'), self::M, 968, $e['brand'], $e['on']);
        [$lines, $size] = $this->fitB((string) ($d['titulo'] ?? ''), [54, 50, 46, 42], 'Bold', self::W - 2 * self::M, 2);
        $y = $this->paragraph($lines, self::M, 1036, $size, 'Bold', $e['ink'], 1.25);
        $this->textLines((string) ($d['subtitulo'] ?? ''), self::M, $y + 8, 30, 'Regular', $e['grey'], 1.45, self::W - 2 * self::M, 2, self::H - 40);
    }

    // ------------------------------------------------------------------ peças

    private function edTop(): void
    {
        $this->rect(0, 0, self::W, 16, $this->e['brand']);
    }

    /** Etiqueta arredondada com texto em maiúsculas espaçadas. Devolve a largura. */
    private function chip(string $t, float $x, float $y, array $bg, array $fg, float $size = 22, float $maxW = 600): float
    {
        $t = mb_strtoupper(trim(preg_replace('/\s+/u', ' ', $t)));
        if ($t === '') return 0;
        $track = 4;
        while (mb_strlen($t) > 2 && $this->spacedWidth($t, $size, 'SemiBold', $track) > $maxW - 44) {
            $t = rtrim(mb_substr($t, 0, -2)) . '…';
        }
        $tw = $this->spacedWidth($t, $size, 'SemiBold', $track);
        $h = $size + 26;
        $this->rrect($x, $y, $x + $tw + 44, $y + $h, $h / 2, $bg);
        $this->spaced($t, $x + 22, $y + $h / 2 + $size * 0.36, $size, 'SemiBold', $fg, $track);
        return $tw + 44;
    }

    private function spacedWidth(string $s, float $size, string $w, float $track): float
    {
        $chars = preg_split('//u', $s, -1, PREG_SPLIT_NO_EMPTY) ?: [];
        return array_sum(array_map(fn ($c) => $this->width($c, $size, $w), $chars)) + $track * max(0, count($chars) - 1);
    }

    private function handle(): string
    {
        return trim((string) ($this->brand['rodape'] ?? $this->brand['nome'] ?? ''));
    }

    /** Logo (ou a inicial num círculo) + nome e, se houver, o @. Devolve a largura. */
    private function brandTag(float $x, float $y, float $size, array $nameC, array $subC, float $maxW, bool $withSub = true, bool $plain = true): float
    {
        $this->mark($x, $y, $size, !$plain);
        $nome = trim((string) ($this->brand['nome'] ?? ''));
        $sub = $this->handle();
        $sub = $withSub && $sub !== '' && $sub !== $nome ? $sub : '';
        $tx = $x + $size + 16;
        $room = $maxW - $size - 16;
        $ns = $size * ($sub !== '' ? 0.36 : 0.40);
        if ($sub !== '') {
            $this->text($this->cutTo($nome, $ns, 'SemiBold', $room), $tx, $y + $size * 0.30 + $ns * 0.36, $ns, 'SemiBold', $nameC);
            $this->text($this->cutTo($sub, $size * 0.30, 'Regular', $room), $tx, $y + $size * 0.74 + $size * 0.30 * 0.36, $size * 0.30, 'Regular', $subC);
            return $size + 16 + min($room, max($this->width($nome, $ns, 'SemiBold'), $this->width($sub, $size * 0.30, 'Regular')));
        }
        $this->text($this->cutTo($nome, $ns, 'SemiBold', $room), $tx, $y + $size / 2 + $ns * 0.36, $ns, 'SemiBold', $nameC);
        return $size + 16 + min($room, $this->width($nome, $ns, 'SemiBold'));
    }

    /** Selo branco arredondado com o logo e o nome (lê bem sobre foto). Devolve a largura. */
    private function logoPill(float $x, float $y, float $maxW = 620): float
    {
        $size = 58;
        $nome = trim((string) ($this->brand['nome'] ?? ''));
        $nw = min($maxW - $size - 16 - 52, $this->width($nome, 23, 'SemiBold'));
        $w = 18 + $size + 16 + $nw + 34;
        $h = $size + 26;
        $this->rrect($x, $y, $x + $w, $y + $h, $h / 2, $this->e['white']);
        $this->mark($x + 18, $y + 13, $size, false);
        $this->text($this->cutTo($nome, 23, 'SemiBold', $nw + 1), $x + 18 + $size + 16, $y + $h / 2 + 23 * 0.36, 23, 'SemiBold', $this->e['ink']);
        return $w;
    }

    /** Logo da organização no quadrado; sem logo, a inicial num círculo da cor dela. */
    private function mark(float $x, float $y, float $box, bool $whiteBox): void
    {
        if ($this->logo) {
            if ($whiteBox) {
                $this->rrect($x, $y, $x + $box, $y + $box, $box * 0.22, $this->e['white']);
                $pad = $box * 0.12;
            } else {
                $pad = 0;
            }
            $w = imagesx($this->logo); $h = imagesy($this->logo);
            $inner = $box - 2 * $pad;
            $sc = min($inner / max(1, $w), $inner / max(1, $h));
            $dw = $w * $sc; $dh = $h * $sc;
            imagecopyresampled($this->im, $this->logo, (int) round(($x + $pad + ($inner - $dw) / 2) * self::S), (int) round(($y + $pad + ($inner - $dh) / 2) * self::S), 0, 0,
                (int) round($dw * self::S), (int) round($dh * self::S), $w, $h);
            return;
        }
        $this->circle($x + $box / 2, $y + $box / 2, $box / 2, $this->e['brand']);
        $ini = mb_strtoupper(mb_substr(trim((string) ($this->brand['nome'] ?? '')) ?: '•', 0, 1));
        $this->text($ini, $x + $box / 2, $y + $box / 2 + $box * 0.48 * 0.36, $box * 0.48, 'Bold', $this->e['on'], 'm');
    }

    private function edFooter(bool $arrow, ?array $lineC = null): void
    {
        $e = $this->e;
        $y = self::H - 150;
        $this->rect(self::M, $y, self::W - self::M, $y + 2, $lineC ?? $e['line']);
        $this->brandTag(self::M, $y + 34, 60, $e['ink'], $e['grey'], $arrow ? self::W - 2 * self::M - 260 : self::W - 2 * self::M);
        if ($arrow) {
            $cx = self::W - self::M - 40; $cy = $y + 64;
            $this->text('arraste', $cx - 62, $cy + 24 * 0.36, 24, 'Medium', $e['grey'], 'r');
            $this->arrowButton($cx, $cy, 40, $e['brand'], $e['on']);
        }
    }

    private function arrowButton(float $cx, float $cy, float $r, array $bg, array $fg): void
    {
        $this->circle($cx, $cy, $r, $bg);
        $w = $r * 0.13;
        $this->line($cx - $r * 0.36, $cy, $cx + $r * 0.32, $cy, $w, $fg);
        $this->line($cx + $r * 0.04, $cy - $r * 0.3, $cx + $r * 0.36, $cy, $w, $fg);
        $this->line($cx + $r * 0.04, $cy + $r * 0.3, $cx + $r * 0.36, $cy, $w, $fg);
    }

    private function checkIcon(float $x, float $y, float $s): void
    {
        $this->circle($x + $s / 2, $y + $s / 2, $s / 2, $this->e['brand']);
        $w = $s * 0.12;
        $this->line($x + $s * 0.28, $y + $s * 0.52, $x + $s * 0.44, $y + $s * 0.68, $w, $this->e['on']);
        $this->line($x + $s * 0.44, $y + $s * 0.68, $x + $s * 0.73, $y + $s * 0.35, $w, $this->e['on']);
    }

    /** Ícones pequenos dos cartões de números: pessoas, coração, gráfico. */
    private function miniIcon(int $k, float $cx, float $cy, float $s, array $c): void
    {
        switch ($k % 3) {
            case 0:
                $this->circle($cx, $cy - $s * 0.42, $s * 0.36, $c);
                $this->rrect($cx - $s * 0.7, $cy + $s * 0.05, $cx + $s * 0.7, $cy + $s * 0.95, $s * 0.42, $c);
                break;
            case 1:
                $this->circle($cx - $s * 0.45, $cy - $s * 0.25, $s * 0.52, $c);
                $this->circle($cx + $s * 0.45, $cy - $s * 0.25, $s * 0.52, $c);
                $this->poly([[$cx - $s * 0.94, $cy - $s * 0.05], [$cx + $s * 0.94, $cy - $s * 0.05], [$cx, $cy + $s * 0.95]], $c);
                break;
            default:
                foreach ([[-0.66, 0.9], [0, 1.4], [0.66, 1.9]] as [$dx, $hh]) {
                    $this->rrect($cx + $dx * $s - $s * 0.22, $cy + $s * 0.95 - $hh * $s, $cx + $dx * $s + $s * 0.22, $cy + $s * 0.95, $s * 0.1, $c);
                }
        }
    }

    // ------------------------------------------------------------------ texto

    /** Como fit(), mas com as linhas equilibradas (sem palavra sozinha na última linha). */
    private function fitB(string $s, array $sizes, string $w, float $maxW, int $maxLines): array
    {
        [$lines, $size] = $this->fit($s, $sizes, $w, $maxW, $maxLines);
        $n = count($lines);
        if ($n < 2 || str_ends_with((string) end($lines), '…')) return [$lines, $size];
        $txt = trim(preg_replace('/\s+/u', ' ', $s));
        [$lo, $hi] = [$maxW * 0.45, $maxW];
        for ($k = 0; $k < 14; $k++) {
            $mid = ($lo + $hi) / 2;
            if (count($this->wrap($txt, $size, $w, $mid)) <= $n) $hi = $mid; else $lo = $mid;
        }
        return [$this->wrap($txt, $size, $w, $hi + 1), $size];
    }

    /** Título em Anton: as últimas linhas na cor da marca. Devolve a base da última linha. */
    private function antonBlock(array $lines, float $x, float $top, float $size, float $lead = 1.18): float
    {
        $n = count($lines);
        $from = $n >= 2 ? (int) ceil($n / 2) : $n;
        $base = $top + $this->capH($size, 'Anton');
        foreach ($lines as $i => $ln) {
            $this->text($ln, $x, $base, $size, 'Anton', $i >= $from ? $this->e['brand'] : $this->e['ink']);
            if ($i < $n - 1) $base += $size * $lead;
        }
        return $base;
    }

    /** Topo do bloco aspas + frase + traço + autor, centrado entre $y0 e $y1. */
    private function quoteTop(float $textH, bool $autor, float $y0, float $y1): float
    {
        $h = 110 + $textH + 42 + ($autor ? 64 : 0);
        return max($y0, $y0 + ($y1 - $y0 - $h) / 2);
    }

    /** Altura da letra maiúscula (para alinhar o topo do texto). */
    private function capH(float $size, string $w): float
    {
        $b = imagettfbbox($size * self::S * 0.75, 0, $this->font($w), 'H');
        return ($b[1] - $b[7]) / self::S;
    }

    /** Parágrafo com no máximo $maxLines linhas e sem passar de $maxY. */
    private function textLines(string $s, float $x, float $top, float $size, string $w, array $c, float $lead, float $maxW, int $maxLines, float $maxY): float
    {
        $s = trim($s);
        if ($s === '') return $top;
        $lines = $this->wrap($s, $size, $w, $maxW);
        $fit = (int) max(0, min($maxLines, floor(($maxY - $top) / ($size * $lead))));
        if ($fit < 1) return $top;
        return $this->paragraph($this->ellipsis(array_slice($lines, 0, $fit), count($lines) > $fit), $x, $top, $size, $w, $c, $lead);
    }

    // ------------------------------------------------------------------ fotos

    /** Copia a foto $i cortada para preencher o retângulo (pixels do destino). */
    private function photoInto($dst, int $i, float $dx, float $dy, float $dw, float $dh, float $fy = 0.4): void
    {
        $src = $this->photos[$i % count($this->photos)];
        $sw = imagesx($src); $sh = imagesy($src);
        $r = max($dw / $sw, $dh / $sh);
        $cw = $dw / $r; $ch = $dh / $r;
        imagecopyresampled($dst, $src, (int) round($dx), (int) round($dy), (int) round(($sw - $cw) / 2), (int) round(($sh - $ch) * $fy),
            (int) round($dw), (int) round($dh), (int) round($cw), (int) round($ch));
    }

    private function photo(int $i, float $x, float $y, float $w, float $h, float $fy = 0.4): void
    {
        $this->photoInto($this->im, $i, $x * self::S, $y * self::S, $w * self::S, $h * self::S, $fy);
    }

    /** Foto em duas cores (escura → clara) ocupando a arte toda. */
    private function duotonePhoto(int $i, array $dark, array $light): void
    {
        $tmp = imagecreatetruecolor(self::W, self::H);
        $this->photoInto($tmp, $i, 0, 0, self::W, self::H, 0.5);
        imagefilter($tmp, IMG_FILTER_GRAYSCALE);
        imagefilter($tmp, IMG_FILTER_CONTRAST, -14);
        if (defined('IMG_EFFECT_MULTIPLY')) {
            // cinza × (clara − escura) + escura = duotone
            imagelayereffect($tmp, IMG_EFFECT_MULTIPLY);
            imagefilledrectangle($tmp, 0, 0, self::W - 1, self::H - 1,
                imagecolorallocate($tmp, max(0, $light[0] - $dark[0]), max(0, $light[1] - $dark[1]), max(0, $light[2] - $dark[2])));
            imagelayereffect($tmp, IMG_EFFECT_NORMAL);
        }
        imagefilter($tmp, IMG_FILTER_COLORIZE, $dark[0], $dark[1], $dark[2]);
        imagecopyresampled($this->im, $tmp, 0, 0, 0, 0, self::W * self::S, self::H * self::S, self::W, self::H);
        imagedestroy($tmp);
    }

    /** Degradê vertical de uma cor, da opacidade $a0 (topo) até $a1 (base). */
    private function vgrad(float $x0, float $y0, float $x1, float $y1, array $c, float $a0, float $a1, float $pow = 1.0): void
    {
        $s = self::S;
        $top = (int) round($y0 * $s); $h = (int) round(($y1 - $y0) * $s);
        $l = (int) round($x0 * $s); $r = (int) round($x1 * $s) - 1;
        imagealphablending($this->im, true);
        for ($i = 0; $i < $h; $i++) {
            $t = $h > 1 ? $i / ($h - 1) : 1;
            $a = $a0 + ($a1 - $a0) * ($a1 >= $a0 ? $t ** $pow : 1 - (1 - $t) ** $pow);
            if ($a <= 0.004) continue;
            $col = imagecolorallocatealpha($this->im, $c[0], $c[1], $c[2], (int) round(127 * (1 - min(1, $a))));
            imageline($this->im, $l, $top + $i, $r, $top + $i, $col);
        }
    }

    /** Foto com cantos arredondados. */
    private function roundPhoto(int $i, float $x, float $y, float $w, float $h, float $r): void
    {
        $s = self::S;
        $pw = (int) round($w * $s); $ph = (int) round($h * $s);
        if ($pw < 2 || $ph < 2) return;
        $tmp = imagecreatetruecolor($pw, $ph);
        $this->photoInto($tmp, $i, 0, 0, $pw, $ph, 0.35);
        imagealphablending($tmp, false);
        imagesavealpha($tmp, true);
        $clear = imagecolorallocatealpha($tmp, 0, 0, 0, 127);
        $R = (int) round($r * $s);
        for ($yy = 0; $yy < $R; $yy++) {
            for ($xx = 0; $xx < $R; $xx++) {
                $dx = $R - $xx - 0.5; $dy = $R - $yy - 0.5;
                if ($dx * $dx + $dy * $dy <= $R * $R) continue;
                imagesetpixel($tmp, $xx, $yy, $clear);
                imagesetpixel($tmp, $pw - 1 - $xx, $yy, $clear);
                imagesetpixel($tmp, $xx, $ph - 1 - $yy, $clear);
                imagesetpixel($tmp, $pw - 1 - $xx, $ph - 1 - $yy, $clear);
            }
        }
        imagealphablending($this->im, true);
        imagecopy($this->im, $tmp, (int) round($x * $s), (int) round($y * $s), 0, 0, $pw, $ph);
        imagedestroy($tmp);
    }

    /**
     * Foto em moldura de polaroide, com fita adesiva e sombra suave, girada.
     * $x null = encostada à direita (a $right px da borda).
     */
    private function polaroid(int $i, float $w, float $h, float $angle, ?float $x, float $y, float $right = 40): void
    {
        $s = self::S; $pad = 22; $bottom = 90;
        $cw = $w + 2 * $pad; $ch = $h + $pad + $bottom;
        $card = imagecreatetruecolor((int) round($cw * $s), (int) round($ch * $s));
        imagealphablending($card, true);
        imagefilledrectangle($card, 0, 0, imagesx($card) - 1, imagesy($card) - 1, imagecolorallocate($card, 255, 255, 255));
        $this->photoInto($card, $i, $pad * $s, $pad * $s, $w * $s, $h * $s, 0.3);
        $tw = 180 * $s; $th = 56 * $s; $p2 = $this->e['pale2'];
        imagefilledrectangle($card, (int) round(($cw * $s - $tw) / 2), 0, (int) round(($cw * $s + $tw) / 2), (int) $th,
            imagecolorallocatealpha($card, $p2[0], $p2[1], $p2[2], 24));
        $rot = imagerotate($card, $angle, imagecolorallocatealpha($card, 0, 0, 0, 127));
        imagedestroy($card);
        if (!$rot) return;
        imagesavealpha($rot, true);
        $rw = imagesx($rot) / $s; $rh = imagesy($rot) / $s;
        $x ??= self::W - $right - $rw;

        // sombra: o cartão girado, em camadas cada vez maiores e mais fracas
        $t = deg2rad($angle);
        $cx = $x + $rw / 2 + 10; $cy = $y + $rh / 2 + 24;
        $sh = $this->e['dark'];
        for ($k = 10; $k >= 1; $k--) {
            $a = $cw / 2 + $k * 3; $b = $ch / 2 + $k * 3;
            $pts = [];
            foreach ([[-$a, -$b], [$a, -$b], [$a, $b], [-$a, $b]] as [$px, $py]) {
                $pts[] = (int) round(($cx + $px * cos($t) + $py * sin($t)) * $s);
                $pts[] = (int) round(($cy - $px * sin($t) + $py * cos($t)) * $s);
            }
            imagefilledpolygon($this->im, $pts, imagecolorallocatealpha($this->im, $sh[0], $sh[1], $sh[2], 121));
        }
        imagealphablending($this->im, true);
        imagecopy($this->im, $rot, (int) round($x * $s), (int) round($y * $s), 0, 0, imagesx($rot), imagesy($rot));
        imagedestroy($rot);
    }
}
