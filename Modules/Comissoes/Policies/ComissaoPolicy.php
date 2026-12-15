<?php

namespace Modules\Comissoes\Policies;

use App\Models\User;
use Modules\Comissoes\Models\Comissao;

/**
 * Comissões: membro comum só vê; Presidente, Secretário e gestor atribuído
 * alteram no próprio conselho; admin_municipal no município.
 */
class ComissaoPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->pode('view.comissoes') || $user->pode('create.comissoes');
    }

    public function view(User $user, Comissao $comissao): bool
    {
        return $user->podeNoConselho('view.comissoes', $comissao->conselho)
            || $user->podeNoConselho('update.comissoes', $comissao->conselho);
    }

    public function create(User $user): bool
    {
        return $user->pode('create.comissoes');
    }

    public function update(User $user, Comissao $comissao): bool
    {
        return $user->podeNoConselho('update.comissoes', $comissao->conselho);
    }

    public function delete(User $user, Comissao $comissao): bool
    {
        return $user->podeNoConselho('delete.comissoes', $comissao->conselho);
    }

    public function deleteAny(User $user): bool
    {
        return $user->pode('delete.comissoes');
    }

    public function encerrar(User $user, Comissao $comissao): bool
    {
        return $comissao->isAtiva()
            && $user->podeNoConselho('update.comissoes', $comissao->conselho);
    }
}
