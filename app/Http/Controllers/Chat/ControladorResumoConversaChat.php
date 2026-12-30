<?php

declare(strict_types=1);

namespace App\Http\Controllers\Chat;

use App\Http\Controllers\Controller;
use App\Models\Autenticacao\Utilizador;
use App\Servicos\Chat\ResolvedorConversaChat;
use App\Servicos\Chat\ServicoListagemConversas;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final class ControladorResumoConversaChat extends Controller
{
    public function __invoke(
        Request $pedido,
        string $conversa,
        ResolvedorConversaChat $resolvedor,
        ServicoListagemConversas $listagem,
    ): JsonResponse {
        $utilizador = $pedido->user('sessao');

        if (! $utilizador instanceof Utilizador) {
            throw new AuthenticationException('Não foi possível identificar o utilizador autenticado.');
        }

        $alvo = $resolvedor->paraConsulta($utilizador, $conversa);
        $dados = $listagem->listar($utilizador, conversaSelecionada: $alvo->id);
        $resumo = $alvo->eColetiva() ? $dados['geral'] : ($dados['privadas'][0] ?? null);

        abort_if($resumo === null, Response::HTTP_NOT_FOUND);

        return response()->json(['conversa' => $resumo], 200, [
            'Cache-Control' => 'no-store, private',
        ]);
    }
}
