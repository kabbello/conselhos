<?php

namespace Modules\Reunioes\Policies;

use App\Models\User;
use Modules\Reunioes\Models\Reuniao;

/**
 * Reuniões: membro comum só vê; Presidente, Secretário e gestor atribuído
 * alteram no próprio conselho; admin_municipal no município.
 */
class ReuniaoPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->pode('view.reunioes');
    }

    public function view(User $user, Reuniao $reuniao): bool
    {
        return $user->podeNoConselho('view.reunioes', $reuniao->conselho);
    }

    public function create(User $user): bool
    {
        return $user->pode('create.reunioes');
    }

    public function update(User $user, Reuniao $reuniao): bool
    {
        return $user->podeNoConselho('update.reunioes', $reuniao->conselho);
    }

    public function delete(User $user, Reuniao $reuniao): bool
    {
        return $reuniao->isAgendada()
            && $user->podeNoConselho('cancelar.reunioes', $reuniao->conselho);
    }

    public function deleteAny(User $user): bool
    {
        return $user->pode('cancelar.reunioes');
    }

    public function cancelar(User $user, Reuniao $reuniao): bool
    {
        return $reuniao->isAgendada()
            && $user->podeNoConselho('cancelar.reunioes', $reuniao->conselho);
    }

    public function registrarPresenca(User $user, Reuniao $reuniao): bool
    {
        return $reuniao->isRealizada()
            && $user->podeNoConselho('registrar-presenca.reunioes', $reuniao->conselho);
    }

    public function notificar(User $user, Reuniao $reuniao): bool
    {
        return $user->podeNoConselho('enviar-comunicacao.reunioes', $reuniao->conselho);
    }

    public function gerenciarLink(User $user, Reuniao $reuniao): bool
    {
        return $user->podeNoConselho('gerenciar-link.reunioes', $reuniao->conselho);
    }

    public function gerenciarAnexos(User $user, Reuniao $reuniao): bool
    {
        return $user->podeNoConselho('gerenciar-anexos.reunioes', $reuniao->conselho);
    }

    public function aprovarAta(User $user, Reuniao $reuniao): bool
    {
        return $reuniao->isRealizada()
            && $user->podeNoConselho('aprovar-ata.reunioes', $reuniao->conselho);
    }
}
