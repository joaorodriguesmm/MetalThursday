<?php

declare(strict_types=1);

namespace App\Http\Controllers\Chat;

use App\Http\Controllers\Controller;
use App\Http\Requests\Chat\EnviarMensagemRequest;
use App\Servicos\Chat\SerializadorMensagensChat;
use App\Servicos\Chat\ServicoMensagens;
use Illuminate\Http\JsonResponse;
use LogicException;
use Symfony\Component\HttpFoundation\Response;

/**
 * Envia uma mensagem de forma idempotente, sem expor os modelos internos.
 *
 * @since 2.0.0
 */
final class ControladorEnvioMensagem extends Controller
{
    public function __construct(
        private readonly ServicoMensagens $mensagens,
        private readonly SerializadorMensagensChat $serializador,
    ) {}

    public function __invoke(EnviarMensagemRequest $pedido): JsonResponse
    {
        $utilizador = $pedido->obterUtilizador();

        $resultado = $this->mensagens->enviar(
            $utilizador,
            $pedido->obterConversa(),
            $pedido->obterConteudo(),
            $pedido->obterChaveSubmissao(),
            $pedido->obterMensagemRespostaId(),
            $pedido->obterMencoes(),
        );

        $mensagens = $this->serializador->serializar([$resultado['mensagem']], $utilizador);

        return response()->json(
            [
                'mensagem' => $mensagens[0] ?? throw new LogicException('A mensagem não foi serializada.'),
                'submissao_repetida' => ! $resultado['novo'],
            ],
            $resultado['novo'] ? Response::HTTP_CREATED : Response::HTTP_OK,
            ['Cache-Control' => 'no-store, private'],
        );
    }
}
