<?php

namespace Modules\Composicao\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Facades\Storage;
use Modules\Municipios\Models\Municipio;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

class Conselheiro extends Model
{
    use HasFactory, LogsActivity, Notifiable, SoftDeletes;

    protected $fillable = [
        'municipio_id',
        'user_id',
        'legacy_id',
        'nome',
        'email',
        'telefone',
        'cpf',
        'foto_path',
        'ativo',
    ];

    protected $hidden = [
        'cpf',
    ];

    protected $casts = [
        'ativo' => 'boolean',
    ];

    public function getFotoUrlAttribute(): ?string
    {
        return $this->foto_path ? Storage::disk('r2')->url($this->foto_path) : null;
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->logOnly(['nome', 'email', 'telefone', 'ativo', 'municipio_id']);
    }

    public function municipio(): BelongsTo
    {
        return $this->belongsTo(Municipio::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(\App\Models\User::class);
    }

    public function composicoes(): HasMany
    {
        return $this->hasMany(Composicao::class);
    }

    /**
     * Conselheiros que o usuário logado pode ver no painel.
     * Usuários vinculados a conselhos (gestor_conselho / conselheiro) veem apenas
     * os conselheiros com composição ativa nos seus conselhos, além dos que ainda
     * não estão vinculados a nenhum conselho (para poderem ser incluídos na composição).
     */
    public function scopeAcessiveis(Builder $query, ?\App\Models\User $user = null): Builder
    {
        $user ??= auth()->user();
        $municipioId = \Filament\Facades\Filament::getTenant()?->id ?? $user?->municipio_id;

        if ($municipioId === null && ! $user?->hasRole('super_admin')) {
            return $query->whereRaw('1 = 0');
        }

        if ($municipioId !== null) {
            $query->where($this->qualifyColumn('municipio_id'), $municipioId);
        }

        $ids = $user?->conselhoIdsAcessiveis();
        if ($ids !== null) {
            $query->where(fn (Builder $q) => $q
                ->whereHas('composicoesAtivas', fn (Builder $c) => $c->whereIn('conselho_id', $ids))
                ->orWhereDoesntHave('composicoesAtivas')
            );
        }

        return $query;
    }

    public function composicoesAtivas(): HasMany
    {
        return $this->hasMany(Composicao::class)->where('ativo', true)->whereNull('deleted_at');
    }
}
