<?php

namespace App\Models;

use Filament\Models\Contracts\FilamentUser;
use Filament\Models\Contracts\HasTenants;
use Filament\Panel;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Modules\Composicao\Models\Conselheiro;
use Modules\Conselhos\Models\Conselho;
use Modules\Municipios\Models\Municipio;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Lab404\Impersonate\Models\Impersonate as CanImpersonate;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;
use Spatie\Permission\Traits\HasRoles;

class User extends Authenticatable implements FilamentUser, HasTenants
{
    use CanImpersonate, HasFactory, HasRoles, LogsActivity, Notifiable;

    protected $fillable = [
        'municipio_id',
        'name',
        'email',
        'password',
        'must_reset_password',
    ];

    protected $hidden = [
        'password',
        'remember_token',
    ];

    protected function casts(): array
    {
        return [
            'email_verified_at'   => 'datetime',
            'password'            => 'hashed',
            'must_reset_password' => 'boolean',
        ];
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->logOnly(['name', 'email', 'municipio_id']);
    }

    // ---------- Filament: controle de acesso aos painéis ----------

    public function canAccessPanel(Panel $panel): bool
    {
        return match ($panel->getId()) {
            'admin'  => $this->hasRole('super_admin'),
            // No painel municipal: usuários vinculados a um município, ou super_admin.
            // O acesso granular por conselho é controlado pelas Policies, não aqui.
            'painel' => $this->municipio_id !== null || $this->hasRole('super_admin'),
            default  => false,
        };
    }

    // ---------- Impersonação ----------

    /** Apenas admin_municipal e super_admin podem impersonar outros. */
    public function canImpersonate(): bool
    {
        return $this->hasAnyRole(['super_admin', 'admin_municipal']);
    }

    /** super_admin nunca pode ser impersonado. */
    public function canBeImpersonated(): bool
    {
        return ! $this->hasRole('super_admin');
    }

    // ---------- Filament Multi-tenancy ----------

    /**
     * Municípios aos quais este usuário tem acesso.
     * super_admin vê todos; demais veem apenas o próprio.
     */
    public function getTenants(Panel $panel): Collection
    {
        if ($this->hasRole('super_admin')) {
            return Municipio::where('ativo', true)->get();
        }

        return Municipio::where('id', $this->municipio_id)  // @phpstan-ignore-line
            ->where('ativo', true)
            ->get();
    }

    public function canAccessTenant(Model $tenant): bool
    {
        if ($this->hasRole('super_admin')) {
            return true;
        }

        return (int) $this->municipio_id === (int) $tenant->id;
    }

    // ---------- Relacionamentos ----------

    public function municipio(): BelongsTo
    {
        return $this->belongsTo(Municipio::class);
    }

    public function conselheiro(): HasOne
    {
        return $this->hasOne(Conselheiro::class);
    }

    /**
     * Conselhos sobre os quais este usuário tem papel de gestor_conselho.
     * Apenas vínculos ativos (revogado_em nulo) são considerados.
     */
    public function conselhosSobGestao(): BelongsToMany
    {
        return $this->belongsToMany(
            Conselho::class,
            'user_conselho_gestores',
            'user_id',
            'conselho_id',
        )
        ->withPivot(['atribuido_por', 'atribuido_em', 'revogado_em'])
        ->wherePivotNull('revogado_em');
    }

    /**
     * Verifica se o usuário é gestor ativo do conselho informado.
     * Usado pelas Policies quando o usuário tem o papel gestor_conselho.
     */
    public function gerenciaConselho(int $conselhoId): bool
    {
        return $this->conselhosSobGestao()
            ->where('conselho_id', $conselhoId)
            ->exists();
    }

    // ---------- Escopo de acesso por conselho ----------

    /** @var array<int>|null|false  false = ainda não calculado */
    private array|null|false $conselhoIdsAcessiveisCache = false;

    /**
     * IDs dos conselhos que o usuário pode ver/usar no painel.
     *
     * Retorna null quando o usuário NÃO é restrito a conselhos específicos
     * (vê todos os conselhos do município — o filtro por município continua valendo):
     *   - super_admin, admin_municipal
     *   - papéis municipais sem vínculo a conselho (operador, encarregado_dados, auditor)
     *
     * Retorna a lista de IDs (possivelmente vazia) para usuários vinculados a conselhos:
     *   - gestor_conselho → conselhos sob gestão ativa (+ conselhos onde é conselheiro ativo)
     *   - conselheiro     → conselhos onde possui composição ativa
     *
     * @return array<int>|null
     */
    public function conselhoIdsAcessiveis(): ?array
    {
        if ($this->conselhoIdsAcessiveisCache !== false) {
            return $this->conselhoIdsAcessiveisCache;
        }

        if ($this->hasAnyRole(['super_admin', 'admin_municipal'])) {
            return $this->conselhoIdsAcessiveisCache = null;
        }

        $restrito = $this->hasAnyRole(['gestor_conselho', 'conselheiro']);
        if (! $restrito) {
            return $this->conselhoIdsAcessiveisCache = null;
        }

        $ids = collect();

        if ($this->hasRole('gestor_conselho')) {
            $ids = $ids->merge($this->conselhosSobGestao()->pluck('conselhos.id'));
        }

        if ($this->hasRole('conselheiro') || $this->hasRole('gestor_conselho')) {
            $conselheiro = $this->conselheiro;
            if ($conselheiro) {
                $ids = $ids->merge($conselheiro->composicoesAtivas()->pluck('conselho_id'));
            }
        }

        return $this->conselhoIdsAcessiveisCache = $ids
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->values()
            ->all();
    }

    /** Verifica se o usuário pode acessar dados do conselho informado. */
    public function podeAcessarConselho(?Conselho $conselho): bool
    {
        if (! $conselho) {
            return false;
        }

        if ($this->hasRole('super_admin')) {
            return true;
        }

        if ((int) $this->municipio_id !== (int) $conselho->municipio_id) {
            return false;
        }

        $ids = $this->conselhoIdsAcessiveis();

        return $ids === null || in_array((int) $conselho->id, $ids, true);
    }

}
