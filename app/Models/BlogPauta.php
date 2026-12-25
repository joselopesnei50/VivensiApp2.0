<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Um tema da pauta do blog com a data em que deve ir ao ar.
 * Só vai ao ar sozinho quando o texto foi aprovado (status "agendada").
 */
class BlogPauta extends Model
{
    public const SUGERIDA = 'sugerida';

    public const APROVADA = 'aprovada';

    public const ESCREVENDO = 'escrevendo';

    public const RASCUNHO = 'rascunho';

    public const AGENDADA = 'agendada';

    public const PUBLICADA = 'publicada';

    public const DESCARTADA = 'descartada';

    public const ERRO = 'erro';

    /** Status que ocupam a data (descartada libera a vaga). */
    public const OCUPAM_VAGA = [self::SUGERIDA, self::APROVADA, self::ESCREVENDO, self::RASCUNHO, self::AGENDADA, self::PUBLICADA, self::ERRO];

    public const LABELS = [
        self::SUGERIDA => 'Sugestão da IA',
        self::APROVADA => 'Tema aprovado',
        self::ESCREVENDO => 'Escrevendo',
        self::RASCUNHO => 'Texto para revisar',
        self::AGENDADA => 'Agendado',
        self::PUBLICADA => 'Publicado',
        self::DESCARTADA => 'Descartado',
        self::ERRO => 'Erro ao escrever',
    ];

    /** Abas da tela da pauta: o que cada etapa pede de você. */
    public const GRUPOS = [
        'aprovar' => [self::SUGERIDA],
        'revisar' => [self::RASCUNHO],
        'producao' => [self::APROVADA, self::ESCREVENDO, self::ERRO],
        'agendados' => [self::AGENDADA],
        'publicados' => [self::PUBLICADA],
    ];

    /** Etapas da barra de progresso (1 a 5). */
    public const ETAPAS = ['Tema', 'Aprovado', 'Texto pronto', 'Agendado', 'Publicado'];

    protected $fillable = [
        'title', 'keyword', 'angle', 'questions', 'reason', 'scheduled_for', 'status', 'source',
        'post_id', 'error', 'approved_at', 'text_approved_at',
    ];

    protected $casts = [
        'questions' => 'array',
        'scheduled_for' => 'datetime',
        'approved_at' => 'datetime',
        'text_approved_at' => 'datetime',
    ];

    public function post(): BelongsTo
    {
        return $this->belongsTo(Post::class);
    }

    public function label(): string
    {
        return self::LABELS[$this->status] ?? $this->status;
    }

    public function group(): string
    {
        foreach (self::GRUPOS as $g => $statuses) {
            if (in_array($this->status, $statuses, true)) {
                return $g;
            }
        }

        return 'outros';
    }

    /** Em que etapa da barra de progresso o tema está (1 a 5). */
    public function step(): int
    {
        return match ($this->status) {
            self::SUGERIDA => 1,
            self::APROVADA, self::ESCREVENDO, self::ERRO => 2,
            self::RASCUNHO => 3,
            self::AGENDADA => 4,
            self::PUBLICADA => 5,
            default => 0,
        };
    }

    /** Data passou e o texto ainda não foi aprovado: não será publicado sozinho. */
    public function isLate(): bool
    {
        return in_array($this->status, [self::SUGERIDA, self::APROVADA, self::ESCREVENDO, self::RASCUNHO, self::ERRO], true)
            && $this->scheduled_for->isPast();
    }
}
