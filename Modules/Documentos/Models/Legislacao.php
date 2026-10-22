<?php

namespace Modules\Documentos\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\Storage;
use Modules\Conselhos\Models\Conselho;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

/**
 * Base legal do conselho: leis, decretos, portarias que fundamentam sua criação e funcionamento.
 *
 * Diferente dos atos normativos (que o conselho PRODUZ), a legislação é o arcabouço
 * legal EXTERNO que regula o conselho (ex.: Lei 8.142/90, Decreto Municipal de criação).
 */
class Legislacao extends Model
{
    use LogsActivity, SoftDeletes;

    protected $table = 'legislacao';

    protected $fillable = [
        'conselho_id',
        'tipo_legislacao_id',
        'created_by',
        'titulo',
        'descricao',
        'numero',
        'data',
        'link',
        'publico',
        'arquivo_url',
        'arquivo_path',
        'hash_integridade',
        'legacy_id',
    ];

    protected $casts = [
        'data'    => 'date',
        'publico' => 'boolean',
    ];

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->logOnly(['titulo', 'numero', 'conselho_id', 'arquivo_path', 'hash_integridade']);
    }

    protected static function booted(): void
    {
        // Calcula o SHA-256 do arquivo enviado, para provar que não foi trocado depois.
        static::saved(function (Legislacao $lei) {
            $mudou = $lei->wasRecentlyCreated ? (bool) $lei->arquivo_path : $lei->wasChanged('arquivo_path');
            if (! $mudou) {
                return;
            }
            $hash = null;
            if ($lei->arquivo_path) {
                try {
                    $hash = hash('sha256', Storage::disk('r2')->get($lei->arquivo_path));
                } catch (\Throwable) {
                    $hash = null;
                }
            }
            $lei->updateQuietly(['hash_integridade' => $hash]);
        });
    }

    /** Domínio do sistema antigo, que será desligado. */
    private const DOMINIO_LEGADO = 'conselhos.perui.be';

    /**
     * Endereço para abrir o documento, nesta ordem:
     *   1. arquivo enviado pelo painel;
     *   2. link externo (ex.: site da Câmara);
     *   3. arquivo migrado do sistema antigo (arquivo_url).
     * Links que apontam para o sistema antigo são ignorados quando há uma cópia migrada.
     */
    public function getUrlPublicaAttribute(): ?string
    {
        if ($this->arquivo_path) {
            return Storage::disk('r2')->url($this->arquivo_path);
        }

        $linkLegado = $this->link && str_contains($this->link, self::DOMINIO_LEGADO);
        $arquivoMigrado = $this->arquivo_url && ! str_contains($this->arquivo_url, self::DOMINIO_LEGADO);

        if ($this->link && ! ($linkLegado && $arquivoMigrado)) {
            return $this->link;
        }

        return $this->arquivo_url ?: null;
    }

    public function conselho(): BelongsTo
    {
        return $this->belongsTo(Conselho::class);
    }

    public function tipoLegislacao(): BelongsTo
    {
        return $this->belongsTo(TipoLegislacao::class);
    }

    /**
     * Rótulo formatado: "Lei nº 8.142/1990"
     */
    public function getLabelAttribute(): string
    {
        $tipo = $this->tipoLegislacao?->nome ?? 'Documento';

        return trim("{$tipo} nº {$this->numero}");
    }
}
