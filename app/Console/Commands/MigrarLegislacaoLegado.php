<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Modules\Documentos\Models\Legislacao;

/**
 * Copia para o R2 os arquivos da Base Legal que ainda estão no sistema antigo
 * (conselhos.perui.be), para que os links não quebrem quando ele for desligado.
 *
 * Uso: php artisan legislacao:migrar-legado [--dry-run]
 */
class MigrarLegislacaoLegado extends Command
{
    protected $signature = 'legislacao:migrar-legado {--dry-run : Só lista o que seria copiado}';

    protected $description = 'Copia para o R2 os arquivos da Base Legal que ainda estão no sistema antigo';

    public function handle(): int
    {
        $leis = Legislacao::with('conselho.municipio')
            ->where('arquivo_url', 'like', '%conselhos.perui.be%')
            ->get();

        if ($leis->isEmpty()) {
            $this->info('Nenhum arquivo pendente no sistema antigo.');

            return self::SUCCESS;
        }

        $falhas = 0;

        foreach ($leis as $lei) {
            $nomeOriginal = rawurldecode(basename(parse_url($lei->arquivo_url, PHP_URL_PATH)));
            $ext = strtolower(pathinfo($nomeOriginal, PATHINFO_EXTENSION)) ?: 'pdf';
            $chave = sprintf('%s/%s/legislacao/%s.%s',
                $lei->conselho->municipio->slug,
                $lei->conselho->slug,
                Str::slug(pathinfo($nomeOriginal, PATHINFO_FILENAME)),
                $ext,
            );

            if ($this->option('dry-run')) {
                $this->line("#{$lei->id} {$nomeOriginal} → {$chave}");

                continue;
            }

            $resp = Http::timeout(60)->get($lei->arquivo_url);
            if (! $resp->ok() || $resp->body() === '') {
                $this->error("#{$lei->id} falhou ao baixar ({$resp->status()}): {$lei->arquivo_url}");
                $falhas++;

                continue;
            }

            $conteudo = $resp->body();
            Storage::disk('r2')->put($chave, $conteudo, [
                'visibility'  => 'public',
                'ContentType' => $resp->header('Content-Type') ?: 'application/octet-stream',
            ]);

            if (Storage::disk('r2')->size($chave) !== strlen($conteudo)) {
                $this->error("#{$lei->id} tamanho diferente após o envio; banco não alterado.");
                $falhas++;

                continue;
            }

            // Atualiza só a URL e o hash; não dispara eventos de log/observers.
            $lei->updateQuietly([
                'arquivo_url'      => Storage::disk('r2')->url($chave),
                'hash_integridade' => hash('sha256', $conteudo),
            ]);

            $this->info("#{$lei->id} OK → {$chave} (" . strlen($conteudo) . ' bytes)');
        }

        return $falhas ? self::FAILURE : self::SUCCESS;
    }
}
