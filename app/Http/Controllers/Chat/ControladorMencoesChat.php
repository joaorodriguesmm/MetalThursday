<?php

declare(strict_types=1);

namespace App\Http\Controllers\Chat;

use App\Http\Controllers\Controller;
use App\Models\Autenticacao\Utilizador;
use App\Servicos\Chat\ResolvedorConversaChat;
use App\Servicos\Chat\ServicoMencoesChat;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class ControladorMencoesChat extends Controller
{
    public function __invoke(
        Request $pedido,
        string $conversa,
        ResolvedorConversaChat $resolvedor,
        ServicoMencoesChat $mencoes,
    ): JsonResponse {
        $autor = $pedido->user('sessao');

        if (! $autor instanceof Utilizador) {
            throw new AuthenticationException('Não foi possível identificar o utilizador autenticado.');
        }

        $conversaAtual = $resolvedor->paraEnvio($autor, $conversa);

        $pedido->validate([
            'pesquisa' => ['nullable', 'string', 'max:'.ServicoMencoesChat::MAXIMO_PESQUISA],
        ]);

        $pesquisa = $pedido->input('pesquisa');

        return response()->json([
            'utilizadores' => $mencoes->pesquisar($autor, $conversaAtual, is_string($pesquisa) ? trim($pesquisa) : ''),
        ], 200, ['Cache-Control' => 'no-store, private']);
    }
}
