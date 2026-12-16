<?php

namespace App\Services\Social;

use App\Models\ProjectTimelineRecord;
use App\Models\SocialPhoto;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Fotos que as artes dos posts automáticos podem usar:
 *  - "up:ID"  foto enviada ao banco de fotos da organização (disco privado);
 *  - "pj:ID"  foto de um registro da linha do tempo de um projeto — só
 *             quando a organização liga essa opção e confirma a autorização.
 *
 * Tudo sempre filtrado pelo tenant: uma organização nunca usa a foto de outra.
 */
class SocialPhotoLibrary
{
    public const MAX_PHOTOS = 80;
    public const MAX_SIDE = 1600;          // a arte tem 1080 px de largura
    private const DIR = 'social-photos';

    /** Fotos disponíveis, das menos usadas para as mais usadas. */
    public function all(int $tenantId, array $cfg): array
    {
        $out = [];
        foreach (SocialPhoto::forTenantUnscoped($tenantId)->orderBy('last_used_at')->orderByDesc('id')->get() as $p) {
            $out[] = ['key' => 'up:' . $p->id, 'label' => $p->label ?: 'Foto do banco', 'project_id' => null,
                'used' => $p->last_used_at, 'source' => 'upload', 'id' => $p->id];
        }
        if (!empty($cfg['project_photos'])) {
            $recs = ProjectTimelineRecord::forTenantUnscoped($tenantId)->whereNotNull('media_path')
                ->with(['project' => fn ($q) => $q->withoutGlobalScopes()])
                ->orderByDesc('date')->orderByDesc('id')->limit(60)->get();
            foreach ($recs as $r) {
                if (!$this->isImagePath((string) $r->media_path)) continue;
                $out[] = ['key' => 'pj:' . $r->id, 'label' => trim(($r->project?->name ? $r->project->name . ' · ' : '') . $r->title),
                    'project_id' => (int) $r->project_id, 'used' => null, 'source' => 'project', 'id' => $r->id,
                    'public_path' => (string) $r->media_path];
            }
        }
        return $out;
    }

    /**
     * Escolhe $n fotos diferentes para um post: primeiro as do projeto do
     * post (se houver), depois as menos usadas. Devolve as chaves.
     */
    public function pick(int $tenantId, array $cfg, int $n, ?int $projectId = null, array $avoid = []): array
    {
        $all = $this->all($tenantId, $cfg);
        if (!$all) return [];
        $usedRecently = $this->recentlyUsedProjectKeys($tenantId);
        // ordem: fotos do projeto do post; que não estão no post atual; que não
        // saíram há pouco; nunca usadas; usadas há mais tempo; mais novas
        $rank = fn ($p) => [
            $projectId && $p['project_id'] === $projectId ? 0 : 1,
            in_array($p['key'], $avoid, true) ? 1 : 0,
            in_array($p['key'], $usedRecently, true) ? 1 : 0,
            $p['used'] ? 1 : 0,
            $p['used'] ? $p['used']->getTimestamp() : 0,
            -$p['id'],
        ];
        usort($all, fn ($a, $b) => $rank($a) <=> $rank($b));
        return array_slice(array_column($all, 'key'), 0, $n);
    }

    /** Conteúdo da foto (JPEG/PNG/WEBP), sempre do mesmo tenant. */
    public function bytes(int $tenantId, string $key, array $cfg): ?string
    {
        [$kind, $id] = array_pad(explode(':', $key, 2), 2, null);
        $id = (int) $id;
        if ($kind === 'up') {
            $p = SocialPhoto::forTenantUnscoped($tenantId)->find($id);
            if (!$p || !Storage::disk('local')->exists($p->path)) return null;
            return Storage::disk('local')->get($p->path);
        }
        if ($kind === 'pj' && !empty($cfg['project_photos'])) {
            $r = ProjectTimelineRecord::forTenantUnscoped($tenantId)->find($id);
            if (!$r || !$this->isImagePath((string) $r->media_path) || !Storage::disk('public')->exists($r->media_path)) return null;
            return Storage::disk('public')->get($r->media_path);
        }
        return null;
    }

    /** Registra o uso (para a próxima escolha preferir outras fotos). */
    public function markUsed(int $tenantId, array $keys): void
    {
        $ids = array_map(fn ($k) => (int) substr($k, 3), array_filter($keys, fn ($k) => str_starts_with((string) $k, 'up:')));
        if ($ids) {
            SocialPhoto::forTenantUnscoped($tenantId)->whereIn('id', $ids)->update([
                'last_used_at' => now(), 'use_count' => \Illuminate\Support\Facades\DB::raw('use_count + 1'),
            ]);
        }
    }

    /**
     * Guarda uma foto enviada: confere o tipo real, endireita (EXIF), reduz
     * para no máximo 1600 px e grava em JPEG no disco privado.
     */
    public function store(UploadedFile $file, int $tenantId, int $userId, ?string $label = null): SocialPhoto
    {
        if (SocialPhoto::forTenantUnscoped($tenantId)->count() >= self::MAX_PHOTOS) {
            throw new RuntimeException('O banco de fotos já tem ' . self::MAX_PHOTOS . ' fotos. Apague algumas antes de enviar outras.');
        }
        $path = $file->getRealPath();
        $mime = $path ? ((new \finfo(FILEINFO_MIME_TYPE))->file($path) ?: '') : '';
        if (!in_array($mime, ['image/jpeg', 'image/png', 'image/webp'], true)) {
            throw new RuntimeException('Envie fotos em JPG, PNG ou WEBP.');
        }
        $size = @getimagesize($path);
        if ($size && $size[0] * $size[1] > 40_000_000) {
            throw new RuntimeException('Foto grande demais (mais de 40 megapixels). Reduza antes de enviar.');
        }
        $img = @imagecreatefromstring((string) file_get_contents($path));
        if (!$img) {
            throw new RuntimeException('Não deu para abrir uma das fotos.');
        }
        if ($mime === 'image/jpeg' && function_exists('exif_read_data')) {
            $exif = @exif_read_data($path);
            $angle = [3 => 180, 6 => -90, 8 => 90][(int) ($exif['Orientation'] ?? 1)] ?? 0;
            if ($angle) {
                $rot = imagerotate($img, $angle, 0);
                if ($rot) { imagedestroy($img); $img = $rot; }
            }
        }
        [$w, $h] = [imagesx($img), imagesy($img)];
        if ($w < 400 || $h < 400) {
            imagedestroy($img);
            throw new RuntimeException('Foto pequena demais (mínimo de 400 × 400 pixels).');
        }
        $scale = min(1, self::MAX_SIDE / max($w, $h));
        $nw = (int) round($w * $scale); $nh = (int) round($h * $scale);
        $out = imagecreatetruecolor($nw, $nh);
        imagefill($out, 0, 0, imagecolorallocate($out, 255, 255, 255));
        imagecopyresampled($out, $img, 0, 0, 0, 0, $nw, $nh, $w, $h);
        ob_start(); imagejpeg($out, null, 88); $jpg = (string) ob_get_clean();
        imagedestroy($img);

        // miniatura para a tela (a foto inteira só vai para a arte)
        $tw = 360; $th = (int) round($nh * $tw / max(1, $nw));
        $thumb = imagecreatetruecolor($tw, max(1, $th));
        imagecopyresampled($thumb, $out, 0, 0, 0, 0, $tw, max(1, $th), $nw, $nh);
        ob_start(); imagejpeg($thumb, null, 80); $tjpg = (string) ob_get_clean();
        imagedestroy($thumb);
        imagedestroy($out);

        $dest = self::DIR . "/{$tenantId}/" . Str::uuid() . '.jpg';
        Storage::disk('local')->put($dest, $jpg);
        Storage::disk('local')->put(self::thumbPath($dest), $tjpg);

        return SocialPhoto::create([
            'tenant_id' => $tenantId, 'user_id' => $userId, 'path' => $dest,
            'width' => $nw, 'height' => $nh,
            'label' => $label !== null ? mb_substr(trim($label), 0, 120) : null,
            'consent_at' => now(), 'consent_by' => $userId,
        ]);
    }

    public static function thumbPath(string $path): string
    {
        return preg_replace('/\.jpg$/', '-t.jpg', $path);
    }

    public function delete(SocialPhoto $photo): void
    {
        Storage::disk('local')->delete([$photo->path, self::thumbPath($photo->path)]);
        $photo->delete();
    }

    private function isImagePath(string $p): bool
    {
        return (bool) preg_match('/\.(jpe?g|png|webp)$/i', $p);
    }

    /** Fotos de projeto usadas nos últimos posts (não têm contador próprio). */
    private function recentlyUsedProjectKeys(int $tenantId): array
    {
        return \App\Models\ScheduledPost::forTenantUnscoped($tenantId)
            ->where('origin', SocialAutoPlanner::ORIGIN)->whereNotNull('ai_meta->photos')
            ->orderByDesc('id')->limit(12)->get(['ai_meta'])
            ->flatMap(fn ($p) => (array) ($p->ai_meta['photos'] ?? []))
            ->filter(fn ($k) => str_starts_with((string) $k, 'pj:'))->values()->all();
    }
}
