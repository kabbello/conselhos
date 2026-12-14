<?php

namespace App\Filament\Painel\Pages;

use Filament\Pages\Auth\Login as BaseLogin;

class Login extends BaseLogin
{
    // O link "Primeiro acesso" entra por render hook no PainelPanelProvider:
    // as telas simples do Filament não desenham getFooter().
}
