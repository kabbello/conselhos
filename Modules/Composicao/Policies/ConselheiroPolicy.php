<?php

namespace Modules\Composicao\Policies;

use App\Models\User;
use Modules\Composicao\Models\Conselheiro;

/**
 * Cadastro de conselheiros (dados pessoais).
 *
 * - Membro comum: não abre esta tela (vê os colegas pela composição).
 * - Presidente, Secretário ou gestor atribuído: vê e edita conselheiros dos conselhos que edita
 *   e os ainda sem conselho (para incluí-los na composição); pode cadastrar novos.
 * - Apagar: só quem tem delete.conselheiros sem restrição de conselho (admin_municipal).
 */
class ConselheiroPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->pode('view.conselheiros');
    }

    public function view(User $user, Conselheiro $conselheiro): bool
    {
        return $user->pode('view.conselheiros') && $this->alcanca($user, $conselheiro);
    }

    public function create(User $user): bool
    {
        return $user->pode('create.conselheiros');
    }

    public function update(User $user, Conselheiro $conselheiro): bool
    {
        return $user->pode('update.conselheiros') && $this->alcanca($user, $conselheiro);
    }

    public function delete(User $user, Conselheiro $conselheiro): bool
    {
        return ! $user->restritoAConselhos()
            && $user->pode('delete.conselheiros')
            && (int) $user->municipio_id === (int) $conselheiro->municipio_id;
    }

    public function deleteAny(User $user): bool
    {
        return ! $user->restritoAConselhos() && $user->pode('delete.conselheiros');
    }

    private function alcanca(User $user, Conselheiro $conselheiro): bool
    {
        if ($user->hasRole('super_admin')) {
            return true;
        }

        if ((int) $user->municipio_id !== (int) $conselheiro->municipio_id) {
            return false;
        }

        $editaveis = $user->conselhoIdsEditaveis();
        if ($editaveis === null) {
            return true;
        }

        $conselhos = $conselheiro->composicoesAtivas()->pluck('conselho_id')->map(fn ($id) => (int) $id);

        return $conselhos->isEmpty() || $conselhos->intersect($editaveis)->isNotEmpty();
    }
}
