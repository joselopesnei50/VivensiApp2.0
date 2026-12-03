<?php

namespace App\Services\Social;

use App\Models\ScheduledPost;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Desenha as imagens de um post automático e grava no disco público,
 * apagando as da versão anterior. Usado pela geração (job) e pelo botão
 * "Trocar visual" (que redesenha sem chamar a IA).
 */
class SocialArtStore
{
    public function __construct(private SocialArtService $art) {}

    /** @return array{files: string[], items: array<int, array{url:string,type:string}>} */
    public function store(ScheduledPost $post, string $type, array $art, string $visual): array
    {
        $brand = ($post->ai_meta['scope'] ?? null) === OrgSocialAutoConfig::SCOPE
            ? OrgSocialProfile::brand((int) $post->tenant_id, $post->social_account_id ? (int) $post->social_account_id : null)
            : null;
        $images = $this->art->render($type, $art, $visual, $brand);
        $disk = Storage::disk('public');
        $dir = "tenants/{$post->tenant_id}/social-auto";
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
        return ['files' => $files, 'items' => $items];
    }
}
