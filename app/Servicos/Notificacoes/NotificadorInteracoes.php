<?php

declare(strict_types=1);

namespace App\Servicos\Notificacoes;

use App\Models\Autenticacao\Utilizador;
use App\Models\Interacoes\Comentario;
use App\Models\MetalThursday\MetalThursday;
use App\Models\MetalThursday\SeccaoMetalThursday;
use App\Notifications\NotificacaoInteracaoUtilizador;
use Illuminate\Contracts\Notifications\Dispatcher as DespachanteNotificacoes;
use Illuminate\Database\Eloquent\Collection as ColecaoEloquent;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use LogicException;

/**
 * Envia notificações pessoais relacionadas com interações dos utilizadores.
 *
 * Só os autores diretamente envolvidos recebem avisos: o autor da
 * publicação para comentários, avaliações e reações aos conteúdos, ou
 * o autor do comentário para respostas e reações. As audições não geram notificações pessoais.
 * O serviço exclui o causador e processa os destinatários por lotes.
 *
 * As permissões de e-mail são carregadas juntamente com cada lote. A
 * determinação dos canais da notificação utiliza, assim, a relação já
 * disponível em memória e não executa consultas adicionais por destinatário.
 *
 * O sujeito e o utilizador responsável são recebidos explicitamente,
 * mantendo o serviço independente do contexto HTTP e do estado global da
 * autenticação.
 *
 * @since 2.0.0
 */
final class NotificadorInteracoes
{
    /**
     * Quantidade máxima de destinatários processados em cada lote.
     *
     * @since 2.0.0
     */
    private const TAMANHO_LOTE =
        200;

    /**
     * Cria o serviço de notificações de interações.
     *
     * @param  DespachanteNotificacoes  $notificacoes  Serviço responsável
     *                                                 pelo envio das
     *                                                 notificações.
     *
     * @since 2.0.0
     */
    public function __construct(
        private readonly DespachanteNotificacoes $notificacoes,
    ) {}

    /**
     * Notifica os utilizadores pessoalmente envolvidos numa interação.
     *
     * O utilizador responsável pela interação é excluído dos destinatários.
     * Apenas autores com acesso ativo recebem a notificação.
     *
     * A notificação é construída antes da consulta dos destinatários, fazendo
     * com que eventuais dados inválidos sejam rejeitados mesmo quando não
     * existem outros utilizadores a notificar.
     *
     * As permissões de e-mail são obtidas numa única consulta adicional por
     * lote. As verificações realizadas por `via()` são depois resolvidas
     * através da coleção carregada em memória.
     *
     * @param  MetalThursday|SeccaoMetalThursday|Comentario  $sujeito  Entidade
     *                                                                 que
     *                                                                 recebeu
     *                                                                 a
     *                                                                 interação.
     * @param  Utilizador  $causador  Utilizador responsável pela interação.
     * @param  string  $acao  Ação realizada.
     * @param  Comentario|null  $comentarioOrigem  Comentário ou resposta criado.
     * @param  bool  $enfileirarNaTransacao  Enfileira na transação atual.
     * @param  list<int>  $excluirDestinatarios  Destinatários já notificados por menção.
     *
     * @throws InvalidArgumentException Quando o sujeito, o utilizador ou a
     *                                  ação não são válidos.
     *
     * @since 2.0.0
     */
    public function notificarOutrosUtilizadores(
        MetalThursday|SeccaoMetalThursday|Comentario $sujeito,
        Utilizador $causador,
        string $acao,
        ?Comentario $comentarioOrigem = null,
        bool $enfileirarNaTransacao = false,
        array $excluirDestinatarios = [],
    ): void {
        $identificadorCausador =
            $this->obterIdentificadorCausador(
                $causador,
            );

        $acaoNormalizada =
            $this->normalizarAcao(
                $acao,
            );

        $notificacao =
            new NotificacaoInteracaoUtilizador(
                $sujeito,
                $causador,
                $acaoNormalizada,
                $comentarioOrigem,
            );

        if ($enfileirarNaTransacao) {
            /*
             * A fila tem de utilizar a mesma ligação transacional.
             * Uma configuração incompatível é rejeitada antes do commit.
             */
            if (
                DB::transactionLevel() < 1
                || config('queue.connections.database.driver') !== 'database'
                || config('queue.connections.database.connection')
                    !== DB::getDefaultConnection()
            ) {
                throw new LogicException(
                    'As notificações transacionais exigem a fila database na mesma ligação MariaDB.',
                );
            }

            $notificacao
                ->onConnection('database')
                ->beforeCommit();
        }

        $destinatariosPessoais = array_values(array_diff(
            $notificacao->obterDestinatariosPessoais(),
            $excluirDestinatarios,
        ));

        if ($destinatariosPessoais === []) {
            return;
        }

        Utilizador::query()
            ->whereIn('utilizadores.id', $destinatariosPessoais)
            ->with([
                'permissoesEmail',
            ])
            ->comAcessoAtivo()
            ->whereKeyNot(
                $identificadorCausador,
            )
            ->reorder(
                'utilizadores.id',
            )
            ->chunkById(
                self::TAMANHO_LOTE,
                function (
                    ColecaoEloquent $destinatarios,
                ) use (
                    $notificacao,
                ): void {
                    if ($destinatarios->isEmpty()) {
                        return;
                    }

                    $this
                        ->notificacoes
                        ->send(
                            $destinatarios,
                            $notificacao,
                        );
                },
                'utilizadores.id',
                'id',
            );
    }

    /**
     * Obtém o identificador persistido do utilizador causador da interação.
     *
     * Apenas são aceites identificadores inteiros positivos ou
     * representações textuais compostas exclusivamente por algarismos.
     *
     * As representações textuais podem conter apenas espaços ASCII
     * exteriores. Restantes caracteres não são removidos antes da validação.
     *
     * @param  Utilizador  $causador  Utilizador recebido.
     * @return int Identificador persistido.
     *
     * @throws InvalidArgumentException Quando o utilizador não está persistido
     *                                  ou não possui um identificador válido.
     *
     * @since 2.0.0
     */
    private function obterIdentificadorCausador(
        Utilizador $causador,
    ): int {
        if (! $causador->exists) {
            throw new InvalidArgumentException(
                'O utilizador responsável pela interação deve estar persistido.',
            );
        }

        $identificador =
            $causador->getKey();

        if (
            is_int($identificador)
            && $identificador > 0
        ) {
            return $identificador;
        }

        if (is_string($identificador)) {
            $identificadorNormalizado =
                trim(
                    $identificador,
                    ' ',
                );

            if (
                $identificadorNormalizado !== ''
                && ctype_digit(
                    $identificadorNormalizado,
                )
            ) {
                $identificadorInteiro =
                    (int) $identificadorNormalizado;

                if ($identificadorInteiro > 0) {
                    return $identificadorInteiro;
                }
            }
        }

        throw new InvalidArgumentException(
            'O utilizador responsável pela interação deve possuir um identificador válido.',
        );
    }

    /**
     * Normaliza a ação realizada.
     *
     * Espaços consecutivos, tabulações e quebras de linha são convertidos num
     * único espaço. A ação é convertida para minúsculas para corresponder ao
     * contrato utilizado pelas notificações.
     *
     * O limite máximo definitivo continua a ser validado pela própria
     * notificação, evitando duplicar esse contrato neste serviço.
     *
     * @param  string  $acao  Ação recebida.
     * @return string Ação normalizada.
     *
     * @throws InvalidArgumentException Quando a ação não contém texto UTF-8
     *                                  válido, possui caracteres de controlo
     *                                  ou fica vazia depois da normalização.
     *
     * @since 2.0.0
     */
    private function normalizarAcao(
        string $acao,
    ): string {
        if (
            preg_match(
                '//u',
                $acao,
            ) !== 1
        ) {
            throw new InvalidArgumentException(
                'A ação da interação contém texto inválido.',
            );
        }

        if (
            preg_match(
                '/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/',
                $acao,
            ) === 1
        ) {
            throw new InvalidArgumentException(
                'A ação da interação contém caracteres inválidos.',
            );
        }

        $acaoNormalizada =
            preg_replace(
                '/\s+/u',
                ' ',
                mb_strtolower(
                    $acao,
                ),
            );

        if (! is_string($acaoNormalizada)) {
            throw new InvalidArgumentException(
                'Não foi possível normalizar a ação da interação.',
            );
        }

        $acaoNormalizada =
            trim(
                $acaoNormalizada,
            );

        if ($acaoNormalizada === '') {
            throw new InvalidArgumentException(
                'A ação da interação não pode estar vazia.',
            );
        }

        return $acaoNormalizada;
    }
}
