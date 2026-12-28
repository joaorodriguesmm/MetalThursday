<?php

declare(strict_types=1);

namespace App\Servicos\Autenticacao;

use App\Models\Autenticacao\Convite;
use App\Notifications\NotificacaoConviteRegisto;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use SensitiveParameter;
use Throwable;

/**
 * Envia convites de registo sem persistir a ligação original.
 *
 * @since 2.0.0
 */
final class ServicoEnvioConvite
{
    /**
     * Devolve verdadeiro quando o envio é concluído, falso perante
     * uma falha e nulo quando não existe destinatário.
     */
    public function enviar(
        Convite $convite,
        #[SensitiveParameter]
        string $ligacaoConvite,
    ): ?bool {
        if ($convite->email_destino === null) {
            return null;
        }

        $mailer = config('mail.default');

        if (! is_string($mailer)) {
            return false;
        }

        $transporte = config(
            'mail.mailers.'.$mailer.'.transport',
        );

        // Nunca escreve a ligação original num mailer de registo.
        // O transporte em memória é permitido apenas nos testes.
        if (
            $transporte !== 'smtp'
            && ! (
                app()->environment('testing')
                && $transporte === 'array'
            )
        ) {
            return false;
        }

        try {
            Notification::route(
                'mail',
                $convite->email_destino,
            )->notifyNow(
                new NotificacaoConviteRegisto(
                    nomeConvidado: $convite->nome_convidado,
                    ligacaoConvite: $ligacaoConvite,
                    expiracao: $convite->expira_em?->format('d/m/Y H:i'),
                ),
            );

            return true;
        } catch (Throwable $excecao) {
            Log::error(
                'Não foi possível enviar o convite de registo por e-mail.',
                [
                    'convite_id' => $convite->id,
                    'excecao' => $excecao::class,
                ],
            );

            return false;
        }
    }
}
