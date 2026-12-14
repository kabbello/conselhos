<?php

namespace Modules\Reunioes\Notifications;

use Illuminate\Notifications\Notification;
use Illuminate\Notifications\Messages\MailMessage;
use Modules\Reunioes\Models\Reuniao;

class ConselheiroNotification extends Notification
{
    public function __construct(
        public readonly string $assunto,
        public readonly string $corpo,
        public readonly ?Reuniao $reuniao = null,
    ) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject($this->assunto)
            ->view(['mail.mensagem', 'mail.mensagem-texto'], [
                'titulo'   => $this->assunto,
                'saudacao' => 'Olá, ' . $notifiable->nome . '!',
                'linhas'   => [$this->corpo],
                'dados'    => $this->reuniao ? [
                    'Reunião'   => $this->reuniao->conselho->nome ?? '',
                    'Data/Hora' => $this->reuniao->data_hora->format('d/m/Y \à\s H:i'),
                    'Local'     => $this->reuniao->local ?: 'A definir',
                ] : [],
            ]);
    }
}
