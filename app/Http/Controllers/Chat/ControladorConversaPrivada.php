<?php

declare(strict_types=1);

namespace App\Http\Controllers\Chat;

use App\Http\Controllers\Controller;
use App\Models\Autenticacao\Utilizador;
use App\Models\Chat\Conversa;
use App\Servicos\Chat\ServicoConversas;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Abre ou cria uma conversa privada sem duplicar as regras de acesso.
 *
 * @since 2.0.0
 */
final class ControladorConversaPrivada extends Controller
{
    use AuthorizesRequests;

    public function __construct(
        private readonly ServicoConversas $conversas,
    ) {}

    public function __invoke(Request $pedido): JsonResponse
    {
        $utilizador = $pedido->user('sessao');

        if (! $utilizador instanceof Utilizador) {
            throw new AuthenticationException('Não foi possível identificar o utilizador autenticado.');
        }

        $this->authorize('viewAny', Conversa::class);

        $pedido->validate([
            'destinatario_id' => ['required', 'integer', 'min:1'],
        ]);

        $destinatarioId = $pedido->integer('destinatario_id');

        abort_if($destinatarioId === $utilizador->id, Response::HTTP_UNPROCESSABLE_ENTITY);

        $destinatario = Utilizador::query()->find($destinatarioId);
        abort_unless($destinatario instanceof Utilizador, Response::HTTP_NOT_FOUND);

        // A autorização de início só se aplica às conversas novas.
        // O serviço revalida o par e a privacidade sob bloqueio.
        $conversa = $this->conversas->obterOuCriarPrivada($utilizador, $destinatario);

        return response()->json(
            [
                'conversa' => [
                    'id' => $conversa->id,
                    'tipo' => $conversa->tipo->value,
                    'nome' => $destinatario->nome,
                ],
            ],
            $conversa->wasRecentlyCreated ? Response::HTTP_CREATED : Response::HTTP_OK,
            ['Cache-Control' => 'no-store, private'],
        );
    }
}
