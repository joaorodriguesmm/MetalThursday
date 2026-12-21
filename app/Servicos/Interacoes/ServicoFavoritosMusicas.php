<?php

declare(strict_types=1);

namespace App\Servicos\Interacoes;

use App\Models\Interacoes\MusicaFavoritaUtilizador;
use App\Models\MetalThursday\SeccaoMetalThursday;
use App\Models\Musica\FaixaLancamento;
use App\Models\Musica\Lancamento;
use App\Models\Musica\Musica;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Gere os favoritos pessoais de músicas sem alterar as restantes interações.
 *
 * A origem é validada na transação, mas o registo pertence à música do
 * catálogo e ao utilizador, independentemente da ocorrência apresentada.
 *
 * @since 2.0.0
 */
final class ServicoFavoritosMusicas
{
    private const TENTATIVAS_TRANSACAO = 3;

    public function __construct(
        private readonly ServicoResolucaoOuvirMaisTarde $resolucao,
        private readonly ServicoAcessoInteracoes $acesso,
    ) {}

    /**
     * Define de forma idempotente o estado de favorito de uma música.
     */
    public function definirEstado(
        SeccaoMetalThursday $origem,
        int $identificadorUtilizador,
        int $identificadorMusica,
        bool $guardar,
    ): bool {
        if ($identificadorUtilizador < 1 || $identificadorMusica < 1) {
            throw new NotFoundHttpException;
        }

        return DB::transaction(
            function () use (
                $origem,
                $identificadorUtilizador,
                $identificadorMusica,
                $guardar,
            ): bool {
                $musica = $this->resolverMusicaComBloqueio(
                    $origem,
                    $identificadorMusica,
                );

                $this->acesso->garantirAcessoAtivoComBloqueio(
                    $identificadorUtilizador,
                );

                $registo = MusicaFavoritaUtilizador::query()
                    ->where('utilizador_id', $identificadorUtilizador)
                    ->where('musica_id', $musica->id)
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

                $registo = new MusicaFavoritaUtilizador;
                $registo->utilizador()->associate($identificadorUtilizador);
                $registo->musica()->associate($musica);
                $registo->saveOrFail();

                return true;
            },
            self::TENTATIVAS_TRANSACAO,
        );
    }

    /**
     * Reutiliza a validação da publicação, secção e conteúdo musical.
     *
     * Para lançamentos, bloqueia também uma faixa correspondente e a
     * música ativa, impedindo alterações concorrentes da associação.
     */
    private function resolverMusicaComBloqueio(
        SeccaoMetalThursday $origem,
        int $identificadorMusica,
    ): Musica {
        $conteudo = $this->resolucao->resolverComBloqueio($origem);

        if ($conteudo instanceof Musica && $conteudo->id === $identificadorMusica) {
            return $conteudo;
        }

        if ($conteudo instanceof Lancamento) {
            $faixa = FaixaLancamento::query()
                ->where('lancamento_id', $conteudo->id)
                ->where('musica_id', $identificadorMusica)
                ->orderBy('id')
                ->lockForUpdate()
                ->first();

            if ($faixa !== null) {
                return Musica::query()
                    ->whereKey($identificadorMusica)
                    ->lockForUpdate()
                    ->firstOrFail();
            }
        }

        throw new ConflictHttpException(
            'A música já não corresponde ao conteúdo desta secção. Recarrega a página antes de tentares novamente.',
        );
    }

    /**
     * Permite remover um favorito mesmo que a origem já esteja indisponível.
     *
     * Não distingue registos inexistentes de registos de terceiros.
     */
    public function removerRegisto(
        int $identificadorRegisto,
        int $identificadorUtilizador,
    ): void {
        if ($identificadorRegisto < 1 || $identificadorUtilizador < 1) {
            throw new NotFoundHttpException;
        }

        DB::transaction(
            function () use ($identificadorRegisto, $identificadorUtilizador): void {
                $this->acesso->garantirAcessoAtivoComBloqueio(
                    $identificadorUtilizador,
                );

                MusicaFavoritaUtilizador::query()
                    ->where('utilizador_id', $identificadorUtilizador)
                    ->whereKey($identificadorRegisto)
                    ->delete();
            },
            self::TENTATIVAS_TRANSACAO,
        );
    }
}
