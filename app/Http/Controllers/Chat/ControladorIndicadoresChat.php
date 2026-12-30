<?php

declare(strict_types=1);

namespace App\Http\Controllers\Chat;

use App\Http\Controllers\Controller;
use App\Models\Autenticacao\Utilizador;
use App\Servicos\Chat\ServicoContagemChat;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class ControladorIndicadoresChat extends Controller
{
    public function __invoke(Request $pedido, ServicoContagemChat $contagem): JsonResponse
    {
        $utilizador = $pedido->user('sessao');

        if (! $utilizador instanceof Utilizador) {
            throw new AuthenticationException('Não foi possível identificar o utilizador autenticado.');
        }

        return response()->json($contagem->contar($utilizador), 200, [
            'Cache-Control' => 'no-store, private',
        ]);
    }
}
