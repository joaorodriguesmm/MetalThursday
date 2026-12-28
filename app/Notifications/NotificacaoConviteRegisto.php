<?php

declare(strict_types=1);

namespace App\Notifications;

use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use SensitiveParameter;

/**
 * Envia a ligação necessária para aceitar um convite de registo.
 *
 * O envio é imediato e não utiliza a fila de processamento.
 *
 * @since 2.0.0
 */
final class NotificacaoConviteRegisto extends Notification
{
    public function __construct(
        private readonly string $nomeConvidado,
        #[SensitiveParameter]
        private readonly string $ligacaoConvite,
        private readonly ?string $expiracao,
    ) {}

    /**
     * @return list<string>
     */
    public function via(mixed $notificavel): array
    {
        return ['mail'];
    }

    public function toMail(mixed $notificavel): MailMessage
    {
        $mensagem = (new MailMessage)
            ->subject('MetalThursday — Convite de registo')
            ->greeting(
                sprintf('Olá %s!', $this->nomeConvidado),
            )
            ->line(
                'Recebeste um convite para te juntares à comunidade MetalThursday.',
            )
            ->line(
                'Aceita o convite para criares a tua conta e começares a descobrir, partilhar e avaliar música com a comunidade.',
            )
            ->action(
                'Aceitar convite',
                $this->ligacaoConvite,
            );

        if ($this->expiracao !== null) {
            $mensagem->line(
                sprintf(
                    'Este convite é válido até %s.',
                    $this->expiracao,
                ),
            );
        }

        return $mensagem->line(
            'Se não estavas à espera deste convite, podes ignorar esta mensagem.',
        );
    }
}
