<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use Filament\Facades\Filament;
use Filament\Notifications\Auth\ResetPassword as ResetPasswordNotification;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Modules\Composicao\Models\Conselheiro;

/**
 * Fluxo de primeiro acesso para conselheiros.
 *
 * Regra de segurança: o e-mail deve ter sido previamente cadastrado pelo
 * administrador municipal no registro do conselheiro. O próprio conselheiro
 * NÃO pode associar ou alterar o e-mail por esta rota — isso eliminaria
 * a garantia de identidade e abriria brecha de acesso não autorizado.
 */
class PrimeiroAcessoController extends Controller
{
    public function show()
    {
        return view('auth.primeiro-acesso');
    }

    public function store(Request $request)
    {
        $request->validate([
            'email' => ['required', 'email', 'max:255'],
        ], [
            'email.required' => 'Informe o e-mail cadastrado pelo administrador.',
            'email.email'    => 'Informe um e-mail válido.',
        ]);

        $email = mb_strtolower(trim($request->email));

        // Busca apenas pelo e-mail já registrado pelo admin — sem busca por CPF
        $conselheiro = Conselheiro::where('ativo', true)
            ->where('email', $email)
            ->whereHas('composicoesAtivas')
            ->first();

        // Resposta genérica intencional: não revela se o e-mail existe ou não
        // (previne enumeração de conselheiros cadastrados)
        if (! $conselheiro) {
            return back()->with(
                'sucesso',
                'Se o e-mail informado estiver cadastrado para um conselheiro ativo, você receberá o link de acesso em instantes.'
            );
        }

        $this->criarContaEEnviarLink($conselheiro);

        return back()->with(
            'sucesso',
            'Se o e-mail informado estiver cadastrado para um conselheiro ativo, você receberá o link de acesso em instantes.'
        );
    }

    private function criarContaEEnviarLink(Conselheiro $conselheiro): void
    {
        // A pessoa pode já ter conta (ex.: gestor cadastrado pelo administrador) sem vínculo
        // com a ficha: reaproveita a conta, pois users.email é único.
        $user = $conselheiro->user ?? User::where('email', $conselheiro->email)->first();

        // Conta que já existia só recebe vínculo e papel se for do mesmo município, não for de
        // administrador e não tiver outra ficha. Nos demais casos, apenas envia o link de senha.
        $podeVincular = ! $user || $conselheiro->user_id === $user->id || (
            (int) $user->municipio_id === (int) $conselheiro->municipio_id
            && ! $user->hasAnyRole(['super_admin', 'admin_municipal'])
            && ! $user->conselheiro()->exists()
        );

        if (! $user) {
            $user = User::create([
                'municipio_id'        => $conselheiro->municipio_id,
                'name'                => $conselheiro->nome,
                'email'               => $conselheiro->email,
                'password'            => Hash::make(Str::random(32)),
                'must_reset_password' => true,
            ]);

            $conselheiro->update(['user_id' => $user->id]);

            activity('primeiro-acesso')
                ->causedBy($user)
                ->performedOn($conselheiro)
                ->withProperties(['ip' => request()->ip()])
                ->event('conta_criada')
                ->log("Conta criada para o conselheiro {$conselheiro->nome}");
        } elseif ($podeVincular && $conselheiro->user_id === null) {
            $conselheiro->update(['user_id' => $user->id]);

            activity('primeiro-acesso')
                ->causedBy($user)
                ->performedOn($conselheiro)
                ->withProperties(['ip' => request()->ip()])
                ->event('conta_vinculada')
                ->log("Conta existente vinculada ao conselheiro {$conselheiro->nome}");
        }

        if ($podeVincular && ! $user->hasRole('conselheiro')) {
            $user->assignRole('conselheiro');
        }

        // O link precisa apontar para a redefinição de senha do painel (Filament): a rota padrão
        // "password.reset" não existe neste app, e Password::sendResetLink() sozinho falhava com erro 500.
        $panel = Filament::getPanel('painel');
        Password::broker($panel->getAuthPasswordBroker())->sendResetLink(
            ['email' => $user->email],
            function (User $user, string $token) use ($panel): void {
                $notification = app(ResetPasswordNotification::class, ['token' => $token]);
                $notification->url = $panel->getResetPasswordUrl($token, $user);
                $user->notify($notification);
            },
        );

        activity('primeiro-acesso')
            ->causedBy($user)
            ->performedOn($conselheiro)
            ->withProperties(['ip' => request()->ip()])
            ->event('link_enviado')
            ->log("Link de acesso enviado para {$user->email}");
    }
}
