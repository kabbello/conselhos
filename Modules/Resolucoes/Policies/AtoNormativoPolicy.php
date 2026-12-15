<?php

namespace Modules\Resolucoes\Policies;

use App\Models\User;
use Modules\Resolucoes\Models\AtoNormativo;

/**
 * Atos normativos: membro comum só vê; Presidente, Secretário e gestor atribuído
 * alteram no próprio conselho; admin_municipal no município.
 */
class AtoNormativoPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->pode('view.atos-normativos');
    }

    public function view(User $user, AtoNormativo $ato): bool
    {
        return $user->podeNoConselho('view.atos-normativos', $ato->conselho);
    }

    public function create(User $user): bool
    {
        return $user->pode('create.atos-normativos');
    }

    public function update(User $user, AtoNormativo $ato): bool
    {
        return $ato->status !== 'REVOGADO'
            && $user->podeNoConselho('update.atos-normativos', $ato->conselho);
    }

    public function delete(User $user, AtoNormativo $ato): bool
    {
        return $user->podeNoConselho('delete.atos-normativos', $ato->conselho);
    }

    public function deleteAny(User $user): bool
    {
        return $user->pode('delete.atos-normativos');
    }

    public function publicar(User $user, AtoNormativo $ato): bool
    {
        return ! $ato->publicado
            && $user->podeNoConselho('publicar.atos-normativos', $ato->conselho);
    }

    public function revogar(User $user, AtoNormativo $ato): bool
    {
        return $ato->isVigente()
            && $user->podeNoConselho('update.atos-normativos', $ato->conselho);
    }
}
