<?php

declare(strict_types=1);

namespace App\Servicos\Notificacoes;

use App\Models\Autenticacao\Utilizador;
use App\Models\Interacoes\Comentario;
use App\Models\Interacoes\MencaoComentario;
use App\Models\Interacoes\MencaoSeccao;
use App\Models\MetalThursday\MetalThursday;
use App\Models\MetalThursday\SeccaoMetalThursday;
use App\Notifications\NotificacaoInteracaoUtilizador;
use App\Notifications\NotificacaoMencaoUtilizador;
use Illuminate\Contracts\Notifications\Dispatcher;
use Illuminate\Support\Facades\DB;
use LogicException;

/**
 * Enfileira notificações de menções na mesma transação do conteúdo.
 *
 * O instante notificada_em representa o despacho confirmado na fila, não
 * uma garantia de entrega. A notificação revalida o acesso e a disponibilidade
 * do conteúdo quando o worker processa cada canal.
 *
 * @since 2.0.0
 */
final class NotificadorMencoes
{
    public function __construct(
        private readonly Dispatcher $notificacoes,
    ) {}

    /**
     * Enfileira apenas menções ativas ainda não despachadas.
     *
     * O chamador deve fornecer os destinatários pendentes associados ao
     * causador persistido indicado. Um editor posterior não assume a autoria.
     * Nas publicações futuras não existe despacho nem
     * alteração do histórico. O chamador deve voltar a avaliar as menções
     * quando a publicação estiver disponível.
     *
     * @param  list<int>  $destinatariosPendentes  Identificadores de utilizadores, não de menções.
     * @param  list<int>  $destinatariosAvisoPublicacao  Destinatários cujo aviso geral é substituído pela primeira menção.
     * @return list<int> Identificadores dos utilizadores cujo despacho foi registado.
     */
    public function notificarPendentes(
        Comentario|SeccaoMetalThursday $conteudo,
        Utilizador $causador,
        MetalThursday $publicacao,
        array $destinatariosPendentes,
        array $destinatariosAvisoPublicacao = [],
        ?NotificacaoInteracaoUtilizador $avisoInteracao = null,
    ): array {
        if (DB::transactionLevel() < 1 || ! $conteudo->exists || ! $causador->exists || ! $publicacao->exists) {
            throw new LogicException('O despacho de menções exige conteúdo persistido e uma transação ativa.');
        }

        if ($destinatariosPendentes === []) {
            return [];
        }

        if (config('queue.connections.database.driver') !== 'database'
            || config('queue.connections.database.connection') !== DB::getDefaultConnection()) {
            throw new LogicException('As notificações de menções exigem a fila database na mesma ligação MariaDB.');
        }

        // O savepoint também reverte um despacho parcial se o chamador
        // intercetar uma exceção antes do fim da transação exterior.
        return DB::transaction(function () use ($conteudo, $causador, $publicacao, $destinatariosPendentes, $destinatariosAvisoPublicacao, $avisoInteracao): array {
            $publicacaoAtual = MetalThursday::query()
                ->whereKey($publicacao->id)
                ->lockForUpdate()
                ->first();

            if (! $publicacaoAtual instanceof MetalThursday || ! $publicacaoAtual->estaPublicada()) {
                return [];
            }

            if (! $this->conteudoDisponivel($conteudo, $publicacaoAtual)) {
                return [];
            }

            $mencoes = $conteudo instanceof Comentario
                ? MencaoComentario::query()
                    ->where('comentario_id', $conteudo->id)
                    ->whereIn('utilizador_id', $destinatariosPendentes)
                    ->where('causador_id', $causador->id)
                    ->where('utilizador_id', '!=', $causador->id)
                    ->whereNull('removida_em')
                    ->whereNull('notificada_em')
                    ->orderBy('utilizador_id')
                    ->lockForUpdate()
                    ->get()
                : MencaoSeccao::query()
                    ->where('seccao_metal_thursday_id', $conteudo->id)
                    ->whereIn('utilizador_id', $destinatariosPendentes)
                    ->where('causador_id', $causador->id)
                    ->where('utilizador_id', '!=', $causador->id)
                    ->whereNull('removida_em')
                    ->whereNull('notificada_em')
                    ->orderBy('utilizador_id')
                    ->lockForUpdate()
                    ->get();

            if ($mencoes->isEmpty()) {
                return [];
            }

            $destinatarios = Utilizador::query()
                ->whereIn('id', $mencoes->pluck('utilizador_id')->all())
                ->comAcessoAtivo()
                ->whereNotNull('email_verified_at')
                ->with('permissoesEmail')
                ->orderBy('id')
                ->lockForUpdate()
                ->get()
                ->keyBy('id');

            $enfileirados = [];
            foreach ($mencoes as $mencao) {
                $destinatario = $destinatarios->get($mencao->utilizador_id);
                if (! $destinatario instanceof Utilizador) {
                    continue;
                }

                $notificacao = (new NotificacaoMencaoUtilizador(
                    $mencao,
                    $causador,
                    $publicacaoAtual,
                    substituiAvisoPublicacao: in_array($destinatario->id, $destinatariosAvisoPublicacao, true),
                    avisoInteracao: $avisoInteracao !== null
                        && in_array($destinatario->id, $avisoInteracao->obterDestinatariosPessoais(), true)
                        ? $avisoInteracao
                        : null,
                ))
                    ->onConnection('database')
                    ->beforeCommit();

                $this->notificacoes->send($destinatario, $notificacao);

                $mencao->notificada_em = now();
                if (! $mencao->saveOrFail()) {
                    throw new LogicException('Não foi possível registar o despacho da menção.');
                }

                $enfileirados[] = $destinatario->id;
            }

            return $enfileirados;
        });
    }

    /** Verifica o estado atual do conteúdo e a associação à publicação bloqueada. */
    private function conteudoDisponivel(
        Comentario|SeccaoMetalThursday $conteudo,
        MetalThursday $publicacao,
    ): bool {
        if ($conteudo instanceof SeccaoMetalThursday) {
            return $this->seccaoDisponivel($conteudo->id, $publicacao->id);
        }

        $comentario = Comentario::query()
            ->whereKey($conteudo->id)
            ->whereNull('conteudo_eliminado_em')
            ->lockForUpdate()
            ->first();

        if (! $comentario instanceof Comentario) {
            return false;
        }

        return match ($comentario->tipo_comentavel) {
            'metal_thursday' => $comentario->comentavel_id === $publicacao->id,
            'seccao_metal_thursday' => $this->seccaoDisponivel($comentario->comentavel_id, $publicacao->id),
        };
    }

    private function seccaoDisponivel(int $identificador, int $identificadorPublicacao): bool
    {
        return SeccaoMetalThursday::query()
            ->whereKey($identificador)
            ->where('metal_thursday_id', $identificadorPublicacao)
            ->lockForUpdate()
            ->first(['id']) instanceof SeccaoMetalThursday;
    }
}
