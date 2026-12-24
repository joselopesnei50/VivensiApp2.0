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
