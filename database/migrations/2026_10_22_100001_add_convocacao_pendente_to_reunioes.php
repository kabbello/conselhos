<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Reuniões cadastradas em lote (calendário do ano) nascem sem convocação enviada.
     * Enquanto este campo for true, o sistema não envia avisos automáticos;
     * a convocação sai quando alguém clica em "Enviar convocação".
     */
    public function up(): void
    {
        Schema::table('reunioes', function (Blueprint $table) {
            $table->boolean('convocacao_pendente')->default(false)->after('status');
        });
    }

    public function down(): void
    {
        Schema::table('reunioes', function (Blueprint $table) {
            $table->dropColumn('convocacao_pendente');
        });
    }
};
