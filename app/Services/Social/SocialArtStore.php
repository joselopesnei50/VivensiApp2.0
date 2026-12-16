<?php

namespace App\Services\Social;

use App\Models\ScheduledPost;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Desenha as imagens de um post automático e grava no disco público,
 * apagando as da versão anterior. Usado pela geração (job), pelo botão
 * "Trocar visual" e pelo "Trocar foto" (que redesenham sem chamar a IA).
 *
 * Visual "foto" e tipo "bastidores": usa as fotos já escolhidas para o post
 * (ai_meta.photos), as que a pessoa escolheu ($photoKeys) ou escolhe no banco
 * de fotos da organização. Sem nenhuma foto, o visual "foto" vira "marca".
 */
class SocialArtStore
{
    public function __construct(private SocialArtService $art, private SocialPhotoLibrary $library) {}

    /** @return array{files: string[], items: array<int, array{url:string,type:string}>, photos: string[], visual: string} */
    public function store(ScheduledPost $post, string $type, array $art, string $visual, ?array $photoKeys = null): array
    {
        $isOrg = ($post->ai_meta['scope'] ?? null) === OrgSocialAutoConfig::SCOPE;
        $tenantId = (int) $post->tenant_id;
        $brand = $isOrg
            ? OrgSocialProfile::brand($tenantId, $post->social_account_id ? (int) $post->social_account_id : null)
            : null;

        $keys = [];
        $bytes = [];
        $need = $isOrg ? SocialArtService::photosNeeded($type, $visual) : 0;
        if ($need > 0) {
            [$keys, $bytes] = $this->photosFor($post, $need, $photoKeys);
            if (!$bytes) {
                if ($type === 'bastidores') {
                    throw new RuntimeException('O banco de fotos da organização está vazio. Envie fotos em "Banco de fotos" para criar o post de bastidores.');
                }
                $visual = 'marca';
            }
        }

        $images = $this->art->render($type, $art, $visual, $brand, $bytes);
        $disk = Storage::disk('public');
        $dir = "tenants/{$tenantId}/social-auto";
        $tag = Str::lower(Str::random(6));
        $files = [];
        $items = [];
        foreach ($images as $i => $jpg) {
            $path = "{$dir}/{$post->id}-{$tag}-" . ($i + 1) . '.jpg';
            $disk->put($path, $jpg);
            $files[] = $path;
            $items[] = ['url' => url($disk->url($path)), 'type' => 'image'];
        }
        foreach ((array) ($post->ai_meta['files'] ?? []) as $old) {
            if (is_string($old) && str_starts_with($old, $dir . '/')) $disk->delete($old);
        }
        if ($keys && $keys !== array_values((array) ($post->ai_meta['photos'] ?? []))) {
            $this->library->markUsed($tenantId, $keys);
        }
        return ['files' => $files, 'items' => $items, 'photos' => $keys, 'visual' => $visual];
    }

    /** Fotos do post: as pedidas, depois as que ele já usava, e o resto do banco. */
    private function photosFor(ScheduledPost $post, int $need, ?array $wanted): array
    {
        $tenantId = (int) $post->tenant_id;
        $cfg = OrgSocialAutoConfig::get($tenantId);
        $chosen = [];
        $try = function (string $key) use (&$chosen, $tenantId, $cfg, $need) {
            if (count($chosen) >= $need || isset($chosen[$key])) return;
            $b = $this->library->bytes($tenantId, $key, $cfg);
            if ($b !== null) $chosen[$key] = $b;
        };
        foreach (array_merge((array) $wanted, (array) ($post->ai_meta['photos'] ?? [])) as $k) {
            $try((string) $k);
        }
        if (count($chosen) < $need) {
            $projectId = !empty($post->ai_meta['project_id']) ? (int) $post->ai_meta['project_id'] : null;
            foreach ($this->library->pick($tenantId, $cfg, $need + 2, $projectId, array_keys($chosen)) as $k) {
                $try($k);
            }
        }
        return [array_keys($chosen), array_values($chosen)];
    }
}
