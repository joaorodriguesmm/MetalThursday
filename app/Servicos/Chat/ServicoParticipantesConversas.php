<?php

declare(strict_types=1);

namespace App\Servicos\Chat;

use App\Enumeracoes\Chat\TipoConversa;
use App\Models\Autenticacao\Utilizador;
use App\Models\Chat\Conversa;
use App\Models\Chat\Mensagem;
use App\Models\Chat\ParticipanteConversa;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Support\Facades\DB;
use LogicException;
use Symfony\Component\HttpFoundation\Response;

/**
 * Gere o estado individual de leitura, silêncio e arquivo.
 *
 * A existência deste estado não concede acesso a uma conversa.
 * Cada operação revalida o próprio membro antes de alterar o estado.
 *
 * @since 2.0.0
 */
final class ServicoParticipantesConversas
{
    public function __construct(
        private readonly ServicoAcessoChat $acesso,
    ) {}

    public function obterOuCriar(
        Utilizador $utilizador,
        Conversa $conversa,
    ): ParticipanteConversa {
        return $this->executar($utilizador, $conversa);
    }

    /**
     * Inicializa a participação na transação da verificação do e-mail.
     * Uma nova verificação nunca reinicializa um estado existente.
     *
     * A suspensão impede o acesso ao chat, não a confirmação do e-mail
     * nem a preservação do estado individual.
     */
    public function inicializarGeralAposVerificacao(Utilizador $utilizador): void
    {
        if (DB::transactionLevel() === 0 || ! $utilizador->exists) {
            throw new LogicException('A inicialização exige a transação de verificação.');
        }

        $utilizadorAtual = Utilizador::query()->whereKey($utilizador->id)->lockForUpdate()->firstOrFail();

        if (! $utilizadorAtual->hasVerifiedEmail()) {
            throw new LogicException('O endereço de e-mail ainda não está verificado.');
        }

        $geral = Conversa::query()
            ->where('chave', 'geral')
            ->where('tipo', TipoConversa::Coletiva)
            ->lockForUpdate()
            ->firstOrFail();

        $estado = $this->obterOuPrepararEstado($utilizadorAtual->id, $geral);

        if (! $estado->exists) {
            $estado->save();
        }
    }

    /**
     * Regista uma sequência efetivamente existente, sem recuar o cursor.
     */
    public function registarLeitura(
        Utilizador $utilizador,
        Conversa $conversa,
        int $sequencia,
    ): ParticipanteConversa {
        return $this->executar(
            $utilizador,
            $conversa,
            static function (ParticipanteConversa $estado, Conversa $conversaAtual) use ($sequencia): void {
                abort_if($sequencia < 0, Response::HTTP_UNPROCESSABLE_ENTITY);

                if ($sequencia <= $estado->ultima_sequencia_lida) {
                    return;
                }

                $mensagem = Mensagem::query()
                    ->where('conversa_id', $conversaAtual->id)
                    ->where('sequencia', $sequencia)
                    ->lockForUpdate()
                    ->first(['id']);

                abort_unless($mensagem !== null, Response::HTTP_UNPROCESSABLE_ENTITY);

                $estado->ultima_sequencia_lida = $sequencia;
            },
        );
    }

    public function definirSilencio(
        Utilizador $utilizador,
        Conversa $conversa,
        bool $silenciar,
    ): ParticipanteConversa {
        return $this->executar(
            $utilizador,
            $conversa,
            static function (ParticipanteConversa $estado, Conversa $conversaAtual) use ($silenciar): void {
                $estado->silenciada = $silenciar;
            },
        );
    }

    /**
     * A conversa Geral permanece visível; apenas as privadas são arquiváveis.
     */
    public function definirArquivo(
        Utilizador $utilizador,
        Conversa $conversa,
        bool $arquivar,
    ): ParticipanteConversa {
        return $this->executar(
            $utilizador,
            $conversa,
            static function (ParticipanteConversa $estado, Conversa $conversaAtual) use ($arquivar): void {
                abort_unless($conversaAtual->ePrivada(), Response::HTTP_UNPROCESSABLE_ENTITY);

                if ($estado->estaArquivada() !== $arquivar) {
                    $estado->arquivada_em = $arquivar ? CarbonImmutable::now() : null;
                }
            },
        );
    }

    /**
     * @param  (Closure(ParticipanteConversa, Conversa): void)|null  $alteracao
     */
    private function executar(
        Utilizador $utilizador,
        Conversa $conversa,
        ?Closure $alteracao = null,
    ): ParticipanteConversa {
        return DB::transaction(function () use ($utilizador, $conversa, $alteracao): ParticipanteConversa {
            $conversaAtual = $this->acesso->bloquearConversaConsultavel($utilizador, $conversa);

            $estado = $this->obterOuPrepararEstado($utilizador->id, $conversaAtual);

            if ($alteracao !== null) {
                $alteracao($estado, $conversaAtual);
            }

            if (! $estado->exists || $estado->isDirty()) {
                $estado->save();
            }

            return $estado;
        }, 3);
    }

    /**
     * A conversa já se encontra bloqueada na transação atual.
     */
    private function obterOuPrepararEstado(
        int $utilizadorId,
        Conversa $conversa,
    ): ParticipanteConversa {
        $estado = ParticipanteConversa::query()
            ->where('conversa_id', $conversa->id)
            ->where('utilizador_id', $utilizadorId)
            ->lockForUpdate()
            ->first();

        if ($estado !== null) {
            return $estado;
        }

        $estado = new ParticipanteConversa;
        $estado->conversa_id = $conversa->id;
        $estado->utilizador_id = $utilizadorId;
        $estado->ultima_sequencia_lida = $this->obterSequenciaInicial($conversa);

        return $estado;
    }

    /**
     * A primeira entrada na Geral não marca o histórico anterior como novo.
     * Uma conversa privada recuperada sem estado começa na sequência zero.
     */
    private function obterSequenciaInicial(Conversa $conversa): int
    {
        if ($conversa->ePrivada()) {
            return 0;
        }

        $ultimaMensagem = Mensagem::query()
            ->where('conversa_id', $conversa->id)
            ->orderByDesc('sequencia')
            ->lockForUpdate()
            ->first(['id', 'sequencia']);

        return $ultimaMensagem->sequencia ?? 0;
    }
}
