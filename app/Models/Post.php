<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Post extends Model
{
    protected $fillable = [
        'title',
        'slug',
        'content',
        'image',
        'is_published',
        'published_at',
        'excerpt',
        'meta_description',
        'tags',
        'cover_meta',
        'ai_status',
        'ai_notes',
    ];

    protected $casts = [
        'is_published' => 'boolean',
        'published_at' => 'datetime',
        'cover_meta'   => 'array',
    ];

    /**
     * Perguntas e respostas da seção "Perguntas frequentes" do texto, para os
     * dados estruturados (FAQPage) que o Google lê.
     *
     * @return array<int,array{q:string,a:string}>
     */
    public function faqItems(): array
    {
        $html = (string) $this->content;
        if (!preg_match('#<h2[^>]*>\s*Perguntas frequentes\s*</h2>(.*?)(?=<h2|$)#isu', $html, $m)) return [];
        preg_match_all('#<h3[^>]*>(.*?)</h3>\s*((?:<p[^>]*>.*?</p>\s*)+)#isu', $m[1], $pairs, PREG_SET_ORDER);
        $out = [];
        foreach ($pairs as $pair) {
            $q = trim(html_entity_decode(strip_tags($pair[1]), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
            $a = trim(preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags($pair[2]), ENT_QUOTES | ENT_HTML5, 'UTF-8')));
            if ($q !== '' && $a !== '') $out[] = ['q' => $q, 'a' => $a];
        }
        return array_slice($out, 0, 8);
    }

    public function comments()
    {
        return $this->hasMany(BlogComment::class);
    }

    public function approvedComments()
    {
        return $this->hasMany(BlogComment::class)->approved()->orderBy('created_at');
    }

    public function shares()
    {
        return $this->hasMany(PostShare::class);
    }

    public function getContentHtmlAttribute(): string
    {
        return $this->content ?? '';
    }
}
