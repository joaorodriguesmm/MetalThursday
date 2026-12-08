<?php

declare(strict_types=1);

namespace App\Servicos\Interacoes;

use App\Models\Interacoes\ConteudoOuvirMaisTarde;
use App\Models\MetalThursday\MetalThursday;
use App\Models\MetalThursday\SeccaoMetalThursday;
use App\Models\Musica\Lancamento;
use App\Models\Musica\Musica;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Gere a persistência dos conteúdos guardados para ouvir mais tarde.
 *
 * As operações recebem o estado pretendido e são idempotentes.
 * O identificador do utilizador deve ser obtido da sessão autenticada
 * pelo chamador, nunca dos dados submetidos pelo cliente.
 *
 * @since 2.0.0
 */
final class ServicoOuvirMaisTarde
{
    private const TENTATIVAS_TRANSACAO = 3;

    public function __construct(
        private readonly ServicoResolucaoOuvirMaisTarde $resolucao,
        private readonly ServicoAcessoInteracoes $acesso,
    ) {}

    /**
     * Define o estado do conteúdo na lista pessoal do utilizador.
     *
     * Não altera audições, avaliações ou notificações.
     *
     * @param  string  $tipoEsperado  Identidade esperada: metal_thursday, lancamento ou musica.
     * @param  int  $identificadorEsperado  Identificador do conteúdo apresentado ao utilizador.
     * @return bool Estado final do conteúdo na lista pessoal.
     *
     * @throws ConflictHttpException Quando a identidade entretanto mudou.
     */
    public function definirEstado(
        MetalThursday|SeccaoMetalThursday $origem,
        int $identificadorUtilizador,
        bool $guardar,
        string $tipoEsperado,
        int $identificadorEsperado,
    ): bool {
        if ($identificadorUtilizador < 1) {
            throw new NotFoundHttpException;
        }

        return DB::transaction(
            function () use (
                $origem,
                $identificadorUtilizador,
                $guardar,
                $tipoEsperado,
                $identificadorEsperado,
            ): bool {
                $conteudo = $this->resolucao
                    ->resolverComBloqueio($origem);

                $this->acesso
                    ->garantirAcessoAtivoComBloqueio(
                        $identificadorUtilizador,
                    );

                $campo = match (true) {
                    $conteudo instanceof MetalThursday => 'metal_thursday_id',
                    $conteudo instanceof Lancamento => 'lancamento_id',
                    $conteudo instanceof Musica => 'musica_id',
                };

                if (
                    $campo !== $tipoEsperado.'_id'
                    || $conteudo->id !== $identificadorEsperado
                ) {
                    throw new ConflictHttpException(
                        'O conteúdo desta secção foi alterado. Recarrega a página antes de tentares novamente.',
                    );
                }

                $registo = ConteudoOuvirMaisTarde::query()
                    ->where('utilizador_id', $identificadorUtilizador)
                    ->where($campo, $conteudo->id)
                    ->lockForUpdate()
                    ->first();

                if (! $guardar) {
                    if ($registo !== null) {
                        $registo->deleteOrFail();
                    }

                    return false;
                }

                if ($registo !== null) {
                    return true;
                }

                $registo = new ConteudoOuvirMaisTarde;

                $registo->utilizador()->associate(
                    $identificadorUtilizador,
                );

                match (true) {
                    $conteudo instanceof MetalThursday => $registo->metalThursday()->associate($conteudo),

                    $conteudo instanceof Lancamento => $registo->lancamento()->associate($conteudo),

                    $conteudo instanceof Musica => $registo->musica()->associate($conteudo),
                };

                $registo->saveOrFail();

                return true;
            },
            self::TENTATIVAS_TRANSACAO,
        );
    }

    /**
     * Remove um registo da lista pessoal sem depender da origem musical.
     *
     * Não distingue registos inexistentes de registos de terceiros.
     */
    public function removerRegisto(
        int $identificadorRegisto,
        int $identificadorUtilizador,
    ): void {
        if (
            $identificadorRegisto < 1
            || $identificadorUtilizador < 1
        ) {
            throw new NotFoundHttpException;
        }

        DB::transaction(
            function () use (
                $identificadorRegisto,
                $identificadorUtilizador,
            ): void {
                $this->acesso
                    ->garantirAcessoAtivoComBloqueio(
                        $identificadorUtilizador,
                    );

                ConteudoOuvirMaisTarde::query()
                    ->where('utilizador_id', $identificadorUtilizador)
                    ->whereKey($identificadorRegisto)
                    ->delete();
            },
            self::TENTATIVAS_TRANSACAO,
        );
    }
}
