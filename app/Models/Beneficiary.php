<?php

namespace App\Models;

use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Crypt;
use App\Traits\BelongsToTenant;
use App\Traits\HasAttachments;

class Beneficiary extends Model
{
    use \App\Traits\Auditable;
    use HasFactory, BelongsToTenant, HasAttachments;

    protected $fillable = [
        'tenant_id',
        'name',
        'cpf',
        'nis',
        'birth_date',
        'gender',
        'race_color',
        'education',
        'phone',
        'address',
        'address_zip',
        'address_street',
        'address_number',
        'address_complement',
        'address_neighborhood',
        'address_city',
        'address_state',
        'latitude',
        'longitude',
        'status',
    ];

    protected $hidden = ['cpf', 'nis', 'birth_date', 'cpf_bidx', 'nis_bidx'];

    protected $casts = [
        'birth_date'    => 'date',
        'consent_at'    => 'date',   // termo LGPD assinado (null = pendente ou revogado)
        'image_consent' => 'boolean',
    ];

    /** Histórico do termo de consentimento LGPD (mais recente primeiro). */
    public function consents()
    {
        return $this->hasMany(BeneficiaryConsent::class)->latest('id');
    }

    // ── Encryption accessors/mutators ────────────────────────────────────────

    public function getCpfAttribute(?string $value): ?string
    {
        if ($value === null || $value === '') return $value;
        try { return Crypt::decryptString($value); } catch (DecryptException) { return $value; }
    }

    public function setCpfAttribute(?string $value): void
    {
        if ($value === null || $value === '') {
            $this->attributes['cpf'] = $value;
            $this->attributes['cpf_bidx'] = null;
            return;
        }
        $this->attributes['cpf'] = Crypt::encryptString($value);
        $this->attributes['cpf_bidx'] = hash_hmac('sha256', $value, config('app.key'));
    }

    public function getNisAttribute(?string $value): ?string
    {
        if ($value === null || $value === '') return $value;
        try { return Crypt::decryptString($value); } catch (DecryptException) { return $value; }
    }

    public function setNisAttribute(?string $value): void
    {
        if ($value === null || $value === '') {
            $this->attributes['nis'] = $value;
            $this->attributes['nis_bidx'] = null;
            return;
        }
        $this->attributes['nis'] = Crypt::encryptString($value);
        $this->attributes['nis_bidx'] = hash_hmac('sha256', $value, config('app.key'));
    }

    // ─────────────────────────────────────────────────────────────────────────

    /**
     * Documento mascarado para listagens (LGPD): mostra só parte do número.
     * CPF 123.456.789-09 → ***.456.789-**; NIS → •••••••4567.
     */
    public function maskedDocument(): ?string
    {
        $nis = preg_replace('/\D/', '', (string) $this->nis);
        if ($nis !== '') {
            return 'NIS ' . str_repeat('•', max(0, strlen($nis) - 4)) . substr($nis, -4);
        }
        $cpf = preg_replace('/\D/', '', (string) $this->cpf);
        if (strlen($cpf) === 11) {
            return '***.' . substr($cpf, 3, 3) . '.' . substr($cpf, 6, 3) . '-**';
        }
        if ($cpf !== '') {
            return str_repeat('•', max(0, strlen($cpf) - 3)) . substr($cpf, -3);
        }
        return null;
    }

    public function familyMembers()
    {
        return $this->hasMany(FamilyMember::class);
    }

    public function attendances()
    {
        return $this->hasMany(Attendance::class);
    }

    // Vinculos ao projeto (opt-in via form de ProjectPerson). Podem existir
    // varios (um por projeto que o beneficiario participa).
    public function projectMemberships()
    {
        return $this->hasMany(ProjectPerson::class);
    }

    protected static function booted(): void
    {
        // Ao excluir o beneficiario, apenas quebra o link em cada ProjectPerson
        // — o cadastro do projeto e o historico de chamada da turma sao
        // preservados. Redundante com a FK nullOnDelete em MySQL, mas garante
        // o comportamento em drivers que nao propagam ON DELETE (ex: SQLite
        // ao alterar tabela) e em codigo que use ->forceDelete diretamente.
        static::deleting(function (self $beneficiary) {
            ProjectPerson::where('tenant_id', $beneficiary->tenant_id)
                ->where('beneficiary_id', $beneficiary->id)
                ->update(['beneficiary_id' => null]);
        });

        // Código do beneficiário (B-00042): próximo número da organização.
        // Gravado depois do insert, com nova tentativa se dois cadastros
        // simultâneos pegarem o mesmo número (índice único tenant+seq).
        static::created(function (self $beneficiary) {
            if ($beneficiary->codigo_seq || ! $beneficiary->tenant_id) {
                return;
            }
            for ($try = 0; $try < 5; $try++) {
                $next = (int) static::withoutGlobalScopes()
                    ->where('tenant_id', $beneficiary->tenant_id)
                    ->max('codigo_seq') + 1;
                try {
                    static::withoutGlobalScopes()
                        ->where('id', $beneficiary->id)
                        ->update(['codigo_seq' => $next]);
                    $beneficiary->codigo_seq = $next;
                    $beneficiary->syncOriginalAttribute('codigo_seq');
                    return;
                } catch (\Illuminate\Database\QueryException $e) {
                    // número já usado por outro cadastro simultâneo: tenta o próximo
                }
            }
        });
    }

    /** Código exibido e usado como pseudônimo: B-00042. */
    public function getCodigoAttribute(): ?string
    {
        return self::formatCodigo($this->codigo_seq);
    }

    public static function formatCodigo($seq): ?string
    {
        return $seq ? 'B-' . str_pad((string) (int) $seq, 5, '0', STR_PAD_LEFT) : null;
    }

    /** "B-00042", "b42", "B 42" → 42. Outro texto → null. */
    public static function parseCodigo(string $q): ?int
    {
        if (preg_match('/^\s*b[\s\-]*0*(\d{1,9})\s*$/i', $q, $m)) {
            return (int) $m[1];
        }
        return null;
    }
}
