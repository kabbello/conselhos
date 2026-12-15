<?php

namespace Modules\Composicao\Policies;

use App\Models\User;
use Modules\Composicao\Models\Composicao;
use Modules\Conselhos\Models\Conselho;

/**
 * Composição dos conselhos.
 *
 * - Ver: membros ativos do conselho, quem o edita e a administração (lista já filtrada por conselho).
 * - Adicionar, editar, promover, encerrar mandato: Presidente, Secretário ou gestor atribuído
 *   do próprio conselho; admin_municipal no município; super_admin sempre (Gate::before).
 * - Apagar linhas da composição: só admin_municipal (para encerrar, use "Encerrar mandato").
 */
class ComposicaoPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->municipio_id !== null;
    }

    public function view(User $user, Composicao|Conselho $alvo): bool
    {
        $conselho = $alvo instanceof Conselho ? $alvo : $alvo->conselho;

        return $user->podeAcessarConselho($conselho);
    }

    public function create(User $user, ?Conselho $conselho = null): bool
    {
        return $conselho
            ? $user->podeNoConselho('create.composicao', $conselho)
            : $user->pode('create.composicao');
    }

    public function update(User $user, Composicao $composicao): bool
    {
        return $user->podeNoConselho('update.composicao', $composicao->conselho);
    }

    public function inativar(User $user, Composicao $composicao): bool
    {
        return $user->podeNoConselho('inativar.composicao', $composicao->conselho);
    }

    public function promover(User $user, Composicao|Conselho $alvo): bool
    {
        $conselho = $alvo instanceof Conselho ? $alvo : $alvo->conselho;

        return $user->podeNoConselho('promover.composicao', $conselho);
    }

    public function importar(User $user, Conselho $conselho): bool
    {
        return $user->podeNoConselho('importar.composicao', $conselho);
    }

    public function delete(User $user, Composicao $composicao): bool
    {
        return ! $user->restritoAConselhos()
            && $user->hasRole('admin_municipal')
            && (int) $user->municipio_id === (int) $composicao->conselho?->municipio_id;
    }

    public function deleteAny(User $user): bool
    {
        return $user->hasRole('admin_municipal');
    }

    public function forceDelete(User $user, Composicao $composicao): bool
    {
        return false;
    }

    public function restore(User $user, Composicao $composicao): bool
    {
        return $this->delete($user, $composicao);
    }
}
