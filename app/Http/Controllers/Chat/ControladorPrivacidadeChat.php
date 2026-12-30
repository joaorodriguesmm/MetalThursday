<?php

declare(strict_types=1);

namespace App\Http\Controllers\Chat;

use App\Http\Controllers\Controller;
use App\Models\Autenticacao\Utilizador;
use App\Models\Chat\Conversa;
use App\Servicos\Chat\ServicoPrivacidadeChat;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final class ControladorPrivacidadeChat extends Controller
{
    use AuthorizesRequests;

    public function __construct(private readonly ServicoPrivacidadeChat $privacidade) {}

    public function consultar(Request $pedido): JsonResponse
    {
        return $this->responder($this->autor($pedido));
    }

    public function definirPreferencia(Request $pedido): JsonResponse
    {
        $autor = $this->autor($pedido);
        $pedido->validate(['permitir_mensagens_privadas' => ['required', 'boolean']]);
        $this->privacidade->definirPreferencia($autor, $pedido->boolean('permitir_mensagens_privadas'));

        return $this->responder($autor);
    }

    public function definirBloqueio(Request $pedido, string $membro): JsonResponse
    {
        $autor = $this->autor($pedido);
        $id = filter_var($membro, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        abort_if($id === false, Response::HTTP_NOT_FOUND);
        $pedido->validate(['bloqueado' => ['required', 'boolean']]);
        $destinatario = Utilizador::query()->find($id);
        abort_unless($destinatario !== null, Response::HTTP_NOT_FOUND);

        $this->privacidade->definirBloqueio($autor, $destinatario, $pedido->boolean('bloqueado'));

        return $this->responder($autor);
    }

    private function autor(Request $pedido): Utilizador
    {
        $autor = $pedido->user('sessao');
        if (! $autor instanceof Utilizador) {
            throw new AuthenticationException('Não foi possível identificar o utilizador autenticado.');
        }

        $this->authorize('viewAny', Conversa::class);

        return $autor;
    }

    private function responder(Utilizador $autor): JsonResponse
    {
        return response()->json($this->privacidade->consultar($autor), 200, ['Cache-Control' => 'no-store, private']);
    }
}
