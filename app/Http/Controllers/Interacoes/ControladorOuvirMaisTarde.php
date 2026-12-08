<?php

declare(strict_types=1);

namespace App\Http\Controllers\Interacoes;

use App\Enumeracoes\Interacoes\TipoEntidadeInteracao;
use App\Http\Controllers\Controller;
use App\Models\Autenticacao\Utilizador;
use App\Servicos\Interacoes\ServicoOuvirMaisTarde;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Gere os conteúdos guardados pelo utilizador autenticado.
 *
 * A identidade do proprietário é obtida exclusivamente da sessão.
 * Não são expostos registos nem indicadores de outros utilizadores.
 *
 * @since 2.0.0
 */
final class ControladorOuvirMaisTarde extends Controller
{
    public function __construct(
        private readonly ServicoOuvirMaisTarde $servico,
    ) {}

    /**
     * Remove exclusivamente um registo pertencente ao utilizador autenticado.
     */
    public function removerRegisto(
        string $identificadorRegisto,
    ): Response {
        $utilizador = Auth::guard('sessao')->user();

        if (! $utilizador instanceof Utilizador) {
            throw new AuthenticationException;
        }

        $identificador = filter_var(
            $identificadorRegisto,
            FILTER_VALIDATE_INT,
            [
                'options' => [
                    'min_range' => 1,
                ],
            ],
        );

        if ($identificador === false) {
            throw new NotFoundHttpException;
        }

        $this->servico->removerRegisto(
            $identificador,
            $utilizador->id,
        );

        return response()->noContent()
            ->header('Cache-Control', 'private, no-store');
    }

    public function definirEstado(
        Request $pedido,
        string $tipoOrigem,
        string $identificadorOrigem,
    ): JsonResponse {
        $utilizador = Auth::guard('sessao')->user();

        if (! $utilizador instanceof Utilizador) {
            throw new AuthenticationException;
        }

        $dados = $pedido->validate([
            'estado_desejado' => [
                'required',
                'boolean',
            ],
            'tipo_conteudo' => [
                'required',
                'string',
                'in:metal_thursday,lancamento,musica',
            ],
            'identificador_conteudo' => [
                'required',
                'integer',
                'min:1',
                'max:'.PHP_INT_MAX,
            ],
            'utilizador_id' => ['missing'],
        ]);

        $tipo = TipoEntidadeInteracao::tryFrom($tipoOrigem);

        $identificador = filter_var(
            $identificadorOrigem,
            FILTER_VALIDATE_INT,
            [
                'options' => [
                    'min_range' => 1,
                ],
            ],
        );

        if ($tipo === null || $identificador === false) {
            throw new NotFoundHttpException;
        }

        $classe = $tipo->obterClasseModelo();

        $origem = $classe::query()->findOrFail($identificador);

        $guardado = $this->servico->definirEstado(
            $origem,
            $utilizador->id,
            (bool) $dados['estado_desejado'],
            (string) $dados['tipo_conteudo'],
            (int) $dados['identificador_conteudo'],
        );

        return response()->json([
            'guardado_para_ouvir_mais_tarde' => $guardado,
            'tipo_conteudo' => $dados['tipo_conteudo'],
            'identificador_conteudo' => (int) $dados['identificador_conteudo'],
            'mensagem' => $guardado
                ? 'Conteúdo guardado para ouvir mais tarde.'
                : 'Conteúdo removido da lista para ouvir mais tarde.',
        ])->header('Cache-Control', 'private, no-store');
    }
}
