<?php

declare(strict_types=1);

namespace App\Http\Controllers\Chat;

use App\Http\Controllers\Controller;
use App\Models\Autenticacao\Utilizador;
use App\Models\Chat\Conversa;
use App\Servicos\Chat\ServicoPesquisaMembrosChat;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Expõe a pesquisa de destinatários de novas conversas privadas.
 *
 * @since 2.0.0
 */
final class ControladorPesquisaMembrosChat extends Controller
{
    use AuthorizesRequests;

    public function __construct(
        private readonly ServicoPesquisaMembrosChat $membros,
    ) {}

    public function __invoke(Request $pedido): JsonResponse
    {
        $utilizador = $pedido->user('sessao');

        if (! $utilizador instanceof Utilizador) {
            throw new AuthenticationException('Não foi possível identificar o utilizador autenticado.');
        }

        $this->authorize('viewAny', Conversa::class);

        $pedido->validate([
            'pesquisa' => ['nullable', 'string', 'max:'.ServicoPesquisaMembrosChat::COMPRIMENTO_MAXIMO_PESQUISA],
            'pagina' => ['sometimes', 'integer', 'min:1', 'max:'.ServicoPesquisaMembrosChat::PAGINA_MAXIMA],
            'limite' => ['sometimes', 'integer', 'min:1', 'max:'.ServicoPesquisaMembrosChat::LIMITE_MAXIMO],
        ]);

        $pesquisa = $pedido->input('pesquisa');

        return response()->json(
            $this->membros->pesquisar(
                $utilizador,
                is_string($pesquisa) ? $pesquisa : '',
                $pedido->integer('pagina', 1),
                $pedido->integer('limite', ServicoPesquisaMembrosChat::LIMITE_PREDEFINIDO),
            ),
            Response::HTTP_OK,
            ['Cache-Control' => 'no-store, private'],
        );
    }
}
