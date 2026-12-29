<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Course extends Model
{
    use HasFactory;

    protected $fillable = [
        'title',
        'slug',
        'description',
        'thumbnail_url',
        'teacher_name',
        'is_active',
        'is_featured',
        'position',
    ];

    protected $casts = [
        'is_active' => 'boolean',
        'is_featured' => 'boolean',
        'position' => 'integer',
    ];

    /** Ordem da lista (escolhida pelo admin); empate: o mais novo primeiro. */
    public function scopeOrdered($query)
    {
        return $query->orderBy('position')->orderByDesc('id');
    }

    /** Posição para um curso novo: o começo da lista. */
    public static function nextTopPosition(): int
    {
        return ((int) static::min('position')) - 1;
    }

    public function modules()
    {
        return $this->hasMany(Module::class)->orderBy('order');
    }

    public function lessons()
    {
        return $this->hasManyThrough(Lesson::class, Module::class);
    }
}
