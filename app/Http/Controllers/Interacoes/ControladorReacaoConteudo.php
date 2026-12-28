<?php

declare(strict_types=1);

namespace App\Http\Controllers\Interacoes;

use App\Enumeracoes\Interacoes\TipoEntidadeInteracao;
use App\Enumeracoes\Interacoes\TipoReacao;
use App\Http\Controllers\Controller;
use App\Models\Autenticacao\Utilizador;
use App\Models\Interacoes\ReacaoConteudo;
use App\Models\MetalThursday\MetalThursday;
use App\Models\MetalThursday\SeccaoMetalThursday;
use App\Servicos\Interacoes\ServicoAcessoInteracoes;
use App\Servicos\Interacoes\ServicoDisponibilidadeInteracoes;
use App\Servicos\Interacoes\ServicoResumoReacoes;
use App\Servicos\Notificacoes\NotificadorInteracoes;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use LogicException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Gere as reações aos MetalThursdays e às respetivas secções.
 *
 * @since 2.0.0
 */
final class ControladorReacaoConteudo extends Controller
{
    private const TENTATIVAS_TRANSACAO = 3;

    public function __construct(
        private readonly ServicoAcessoInteracoes $servicoAcessoInteracoes,
        private readonly ServicoDisponibilidadeInteracoes $servicoDisponibilidadeInteracoes,
        private readonly ServicoResumoReacoes $servicoResumoReacoes,
        private readonly NotificadorInteracoes $notificadorInteracoes,
    ) {}

    /**
     * Define explicitamente a reação pretendida pelo utilizador.
     *
     * A publicação é bloqueada antes da secção e do utilizador,
     * respeitando a ordem utilizada pelas restantes interações.
     */
    public function definir(
        Request $pedido,
        string $tipoReagivel,
        int $identificadorReagivel,
    ): JsonResponse {
        $utilizador = Auth::guard('sessao')->user();

        if (! $utilizador instanceof Utilizador) {
            throw new AuthenticationException;
        }

        $dados = $pedido->validate([
            'reacao_desejada' => [
                'required',
                'string',
                'prohibits:estado_desejado',
                Rule::in([
                    ...array_column(TipoReacao::cases(), 'value'),
                    'nenhuma',
                ]),
            ],
        ]);

        $valor = $dados['reacao_desejada'];

        if (! is_string($valor)) {
            throw new LogicException('Tipo de reação inválido.');
        }

        $tipoReacao = TipoReacao::tryFrom($valor);

        $conteudo = $this->resolverConteudo(
            $tipoReagivel,
            $identificadorReagivel,
        );

        $resultado = DB::transaction(
            function () use ($conteudo, $utilizador, $tipoReacao): array {
                $publicacaoBloqueada = $this->servicoDisponibilidadeInteracoes
                    ->obterMetalThursdayPublicadaComBloqueio($conteudo);

                $conteudoBloqueado = $publicacaoBloqueada;

                if ($conteudo instanceof SeccaoMetalThursday) {
                    $conteudoBloqueado = SeccaoMetalThursday::query()
                        ->whereKey($conteudo->id)
                        ->lockForUpdate()
                        ->firstOrFail();

                    if ($conteudoBloqueado->metal_thursday_id !== $publicacaoBloqueada->id) {
                        throw new NotFoundHttpException;
                    }
                }

                $this->servicoDisponibilidadeInteracoes
                    ->garantirSuporteInteracoesConteudo(
                        $conteudoBloqueado,
                        true,
                    );

                $this->servicoAcessoInteracoes
                    ->garantirAcessoAtivoComBloqueio($utilizador->id);

                $reacao = $conteudoBloqueado->reacoes()
                    ->where('utilizador_id', $utilizador->id)
                    ->first();

                if ($reacao instanceof ReacaoConteudo) {
                    if ($tipoReacao === null) {
                        $reacao->deleteOrFail();
                    } elseif ($reacao->tipo_reacao !== $tipoReacao) {
                        $reacao->tipo_reacao = $tipoReacao;
                        $reacao->saveOrFail();
                    }
                } elseif ($tipoReacao !== null) {
                    $conteudoBloqueado->reacoes()->create([
                        'utilizador_id' => $utilizador->id,
                        'tipo_reacao' => $tipoReacao,
                    ]);

                    $this->notificadorInteracoes->notificarOutrosUtilizadores(
                        $conteudoBloqueado,
                        $utilizador,
                        'gostou',
                        enfileirarNaTransacao: true,
                    );
                }

                return $this->servicoResumoReacoes->obterResumo(
                    $conteudoBloqueado->reacoes()->getQuery()->toBase(),
                    $tipoReacao,
                );
            },
            self::TENTATIVAS_TRANSACAO,
        );

        return response()->json($resultado);
    }

    /**
     * Obtém os utilizadores agrupados por reação.
     */
    public function listarUtilizadores(
        string $tipoReagivel,
        int $identificadorReagivel,
    ): JsonResponse {
        $conteudo = $this->resolverConteudo(
            $tipoReagivel,
            $identificadorReagivel,
        );

        $this->servicoDisponibilidadeInteracoes
            ->obterMetalThursdayPublicada($conteudo);

        $this->servicoDisponibilidadeInteracoes
            ->garantirSuporteInteracoesConteudo($conteudo);

        $dados = $this->servicoResumoReacoes->obterUtilizadores(
            $conteudo->reacoes()->getQuery()->toBase(),
            'reacoes_conteudos',
        );

        return response()->json([
            'utilizadores_por_reacao' => $dados['utilizadores_por_reacao'],
            'perfis_por_reacao' => $dados['perfis_por_reacao'],
        ]);
    }

    private function resolverConteudo(
        string $tipo,
        int $identificador,
    ): MetalThursday|SeccaoMetalThursday {
        $tipoEntidade = TipoEntidadeInteracao::deSlug($tipo);

        if ($tipoEntidade === null || $identificador < 1) {
            throw new NotFoundHttpException;
        }

        $classeModelo = $tipoEntidade->obterClasseModelo();

        return $classeModelo::query()->findOrFail($identificador);
    }
}
