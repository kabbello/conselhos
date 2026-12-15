<?php

namespace Modules\Documentos\Policies;

use App\Models\User;
use Modules\Documentos\Models\Legislacao;

/**
 * Legislação: membro comum só vê; Presidente, Secretário e gestor atribuído
 * alteram no próprio conselho; admin_municipal no município.
 */
class LegislacaoPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->pode('view.legislacao');
    }

    public function view(User $user, Legislacao $legislacao): bool
    {
        return $user->podeNoConselho('view.legislacao', $legislacao->conselho);
    }

    public function create(User $user): bool
    {
        return $user->pode('create.legislacao');
    }

    public function update(User $user, Legislacao $legislacao): bool
    {
        return $user->podeNoConselho('update.legislacao', $legislacao->conselho);
    }

    public function delete(User $user, Legislacao $legislacao): bool
    {
        return $user->podeNoConselho('delete.legislacao', $legislacao->conselho);
    }

    public function deleteAny(User $user): bool
    {
        return $user->pode('delete.legislacao');
    }
}
