<?php

namespace App\Notifications;

use Filament\Notifications\Auth\ResetPassword;
use Illuminate\Notifications\Messages\MailMessage;

/**
 * E-mail com o link de senha, no modelo do sistema e em português.
 * Substitui a notificação do Filament (bind no AppServiceProvider).
 */
class RedefinirSenha extends ResetPassword
{
    /** true quando o pedido veio da tela "Primeiro acesso" */
    public bool $primeiroAcesso = false;

    public function toMail($notifiable): MailMessage
    {
        $minutos = config('auth.passwords.' . config('auth.defaults.passwords') . '.expire');
        $titulo  = $this->primeiroAcesso ? 'Crie sua senha de acesso' : 'Redefinição de senha';

        $dados = [
            'titulo'   => $titulo,
            'saudacao' => "Olá, {$notifiable->name}!",
            'linhas'   => [$this->primeiroAcesso
                ? 'Recebemos o seu pedido de primeiro acesso ao sistema. Clique no botão para criar a sua senha.'
                : 'Recebemos um pedido para redefinir a senha da sua conta. Clique no botão para criar uma nova senha.'],
            'botao'    => [
                'texto' => $this->primeiroAcesso ? 'Criar minha senha' : 'Redefinir senha',
                'url'   => $this->resetUrl($notifiable),
            ],
            'avisos'   => [
                "O link vale por {$minutos} minutos.",
                'Se você não fez este pedido, ignore este e-mail: nada será alterado.',
            ],
        ];

        return (new MailMessage)
            ->subject($titulo . ' - ' . config('app.name'))
            ->view(['mail.mensagem', 'mail.mensagem-texto'], $dados);
    }
}
