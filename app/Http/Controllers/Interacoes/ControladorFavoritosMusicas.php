<?php

declare(strict_types=1);

namespace App\Http\Controllers\Interacoes;

use App\Http\Controllers\Controller;
use App\Models\Autenticacao\Utilizador;
use App\Models\MetalThursday\SeccaoMetalThursday;
use App\Servicos\Interacoes\ServicoFavoritosMusicas;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Gere os favoritos de músicas do utilizador autenticado.
 *
 * @since 2.0.0
 */
final class ControladorFavoritosMusicas extends Controller
{
    public function __construct(
        private readonly ServicoFavoritosMusicas $servico,
    ) {}

    public function definirEstado(
        Request $pedido,
        string $identificadorSeccao,
    ): JsonResponse {
        $utilizador = $this->obterUtilizador();

        $dados = $pedido->validate([
            'estado_desejado' => ['required', 'boolean'],
            'musica_id' => ['required', 'integer', 'min:1', 'max:'.PHP_INT_MAX],
            'utilizador_id' => ['missing'],
        ]);

        $origem = SeccaoMetalThursday::query()->findOrFail(
            $this->normalizarIdentificador($identificadorSeccao),
        );

        $identificadorMusica = (int) $dados['musica_id'];

        $favorita = $this->servico->definirEstado(
            $origem,
            $utilizador->id,
            $identificadorMusica,
            (bool) $dados['estado_desejado'],
        );

        return response()->json([
            'musica_id' => $identificadorMusica,
            'favorita' => $favorita,
            'mensagem' => $favorita
                ? 'Música adicionada aos favoritos.'
                : 'Música removida dos favoritos.',
        ])->header('Cache-Control', 'private, no-store');
    }

    public function removerRegisto(
        Request $pedido,
        string $identificadorRegisto,
    ): Response {
        $utilizador = $this->obterUtilizador();

        $pedido->validate([
            'utilizador_id' => ['missing'],
        ]);

        $this->servico->removerRegisto(
            $this->normalizarIdentificador($identificadorRegisto),
            $utilizador->id,
        );

        return response()->noContent()
            ->header('Cache-Control', 'private, no-store');
    }

    private function obterUtilizador(): Utilizador
    {
        $utilizador = Auth::guard('sessao')->user();

        if (! $utilizador instanceof Utilizador) {
            throw new AuthenticationException;
        }

        return $utilizador;
    }

    private function normalizarIdentificador(string $valor): int
    {
        $identificador = filter_var(
            $valor,
            FILTER_VALIDATE_INT,
            [
                'options' => ['min_range' => 1],
            ],
        );

        if ($identificador === false) {
            throw new NotFoundHttpException;
        }

        return $identificador;
    }
}
