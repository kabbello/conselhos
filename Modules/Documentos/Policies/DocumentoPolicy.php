<?php

namespace Modules\Documentos\Policies;

use App\Models\User;
use Modules\Documentos\Models\Documento;

/**
 * Documentos: membro comum só vê; Presidente, Secretário e gestor atribuído
 * alteram no próprio conselho; admin_municipal no município (ver User::podeNoConselho).
 */
class DocumentoPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->pode('view.documentos') || $user->pode('view-privados.documentos');
    }

    public function view(User $user, Documento $documento): bool
    {
        $conselho = $documento->conselho;

        if ($documento->publico && $user->podeNoConselho('view.documentos', $conselho)) {
            return true;
        }

        return $user->podeNoConselho('view-privados.documentos', $conselho);
    }

    public function create(User $user): bool
    {
        return $user->pode('create.documentos');
    }

    public function update(User $user, Documento $documento): bool
    {
        return $user->podeNoConselho('update.documentos', $documento->conselho);
    }

    public function delete(User $user, Documento $documento): bool
    {
        return $user->podeNoConselho('delete.documentos', $documento->conselho);
    }

    public function deleteAny(User $user): bool
    {
        return $user->pode('delete.documentos');
    }

    public function publicar(User $user, Documento $documento): bool
    {
        return $user->podeNoConselho('publicar.documentos', $documento->conselho);
    }
}
