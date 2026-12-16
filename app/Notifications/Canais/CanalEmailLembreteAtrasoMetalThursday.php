<?php

declare(strict_types=1);

namespace App\Notifications\Canais;

use App\Models\Autenticacao\Utilizador;
use App\Notifications\NotificacaoLembreteAtrasoMetalThursday;
use Illuminate\Mail\SentMessage;
use Illuminate\Notifications\Channels\MailChannel;
use Illuminate\Support\Facades\DB;
use LogicException;

/**
 * Impede entregas repetidas de lembretes de atraso no mesmo dia civil.
 *
 * @since 2.0.0
 */
final class CanalEmailLembreteAtrasoMetalThursday
{
    public function __construct(
        private readonly MailChannel $canalEmail,
    ) {}

    /**
     * Envia o lembrete sob um bloqueio exclusivo por destinatário.
     *
     * Uma entrega falhada não atualiza a data da última entrega.
     * A transação não é repetida automaticamente, pois inclui uma
     * operação externa de envio de correio.
     */
    public function send(
        Utilizador $destinatario,
        NotificacaoLembreteAtrasoMetalThursday $notificacao,
    ): ?SentMessage {
        $fusoHorario = config('app.timezone');

        if (! is_string($fusoHorario)) {
            throw new LogicException(
                'O fuso horário da aplicação não é válido.',
            );
        }

        return DB::transaction(
            function () use (
                $destinatario,
                $notificacao,
                $fusoHorario,
            ): ?SentMessage {
                $identificador = $destinatario->getKey();

                DB::table('entregas_lembretes_atrasos')->upsert(
                    [
                        [
                            'utilizador_id' => $identificador,
                            'data_ultima_entrega' => null,
                        ],
                    ],
                    ['utilizador_id'],
                    ['utilizador_id'],
                );

                $entrega = DB::table('entregas_lembretes_atrasos')
                    ->where('utilizador_id', $identificador)
                    ->lockForUpdate()
                    ->first();

                if ($entrega === null) {
                    throw new LogicException(
                        'Não foi possível bloquear o registo de entrega.',
                    );
                }

                $data = now($fusoHorario)->toDateString();

                if (
                    is_string($entrega->data_ultima_entrega)
                    && $entrega->data_ultima_entrega >= $data
                ) {
                    return null;
                }

                $utilizadorAtual = Utilizador::query()->find(
                    $identificador,
                );

                if (
                    ! $utilizadorAtual instanceof Utilizador
                    || ! $notificacao->shouldSend(
                        $utilizadorAtual,
                        'mail',
                    )
                ) {
                    return null;
                }

                $mensagem = $this->canalEmail->send(
                    $utilizadorAtual,
                    $notificacao,
                );

                if (! $mensagem instanceof SentMessage) {
                    return null;
                }

                DB::table('entregas_lembretes_atrasos')
                    ->where('utilizador_id', $identificador)
                    ->update([
                        'data_ultima_entrega' => $data,
                    ]);

                return $mensagem;
            },
            1,
        );
    }
}
