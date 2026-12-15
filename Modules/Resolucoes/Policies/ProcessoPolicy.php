<?php

namespace Modules\Resolucoes\Policies;

use App\Models\User;
use Modules\Resolucoes\Models\Processo;

/**
 * Processos: membro comum só vê; Presidente, Secretário e gestor atribuído
 * alteram no próprio conselho; admin_municipal no município.
 */
class ProcessoPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->pode('view.processos');
    }

    public function view(User $user, Processo $processo): bool
    {
        return $user->podeNoConselho('view.processos', $processo->conselho);
    }

    public function create(User $user): bool
    {
        return $user->pode('create.processos');
    }

    public function update(User $user, Processo $processo): bool
    {
        return ! $processo->isEncerrado()
            && $user->podeNoConselho('update.processos', $processo->conselho);
    }

    public function delete(User $user, Processo $processo): bool
    {
        return $user->podeNoConselho('delete.processos', $processo->conselho);
    }

    public function deleteAny(User $user): bool
    {
        return $user->pode('delete.processos');
    }

    public function encerrar(User $user, Processo $processo): bool
    {
        return ! $processo->isEncerrado()
            && $user->podeNoConselho('update.processos', $processo->conselho);
    }
}
