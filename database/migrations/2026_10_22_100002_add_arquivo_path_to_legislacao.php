<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Arquivo enviado pelo painel (lei de criação, decreto de nomeação etc.).
     * Fica no disco r2. O campo arquivo_url continua guardando a URL do sistema antigo.
     */
    public function up(): void
    {
        Schema::table('legislacao', function (Blueprint $table) {
            $table->string('arquivo_path', 500)->nullable()->after('arquivo_url');
        });
    }

    public function down(): void
    {
        Schema::table('legislacao', function (Blueprint $table) {
            $table->dropColumn('arquivo_path');
        });
    }
};
