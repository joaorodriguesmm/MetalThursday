<?php

declare(strict_types=1);

namespace App\Http\Controllers\Chat;

use App\Http\Controllers\Controller;
use App\Models\Autenticacao\Utilizador;
use App\Models\Chat\Conversa;
use App\Servicos\Chat\ResolvedorConversaChat;
use App\Servicos\Chat\SerializadorMensagensChat;
use App\Servicos\Chat\ServicoConversas;
use App\Servicos\Chat\ServicoHistoricoMensagens;
use App\Servicos\Chat\ServicoListagemConversas;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Expõe a listagem de conversas, a Geral, o histórico e a sincronização incremental.
 *
 * As consultas são novamente autorizadas dentro dos serviços; uma
 * resposta HTTP nunca serializa diretamente os modelos de chat.
 *
 * @since 2.0.0
 */
final class ControladorConsultaChat extends Controller
{
    use AuthorizesRequests;

    public function __construct(
        private readonly ServicoConversas $conversas,
        private readonly ServicoHistoricoMensagens $historico,
        private readonly SerializadorMensagensChat $serializador,
        private readonly ResolvedorConversaChat $resolvedor,
        private readonly ServicoListagemConversas $listagem,
    ) {}

    public function listar(Request $pedido): JsonResponse
    {
        $utilizador = $this->obterUtilizadorAutenticado($pedido);
        $this->authorize('viewAny', Conversa::class);

        $pedido->validate([
            'arquivadas' => ['sometimes', 'boolean'],
            'pagina' => ['sometimes', 'integer', 'min:1', 'max:'.ServicoListagemConversas::PAGINA_MAXIMA],
            'limite' => ['sometimes', 'integer', 'min:1', 'max:'.ServicoListagemConversas::LIMITE_MAXIMO],
        ]);

        return $this->responder($this->listagem->listar(
            $utilizador,
            $pedido->boolean('arquivadas'),
            $pedido->integer('pagina', 1),
            $pedido->integer('limite', ServicoListagemConversas::LIMITE_PREDEFINIDO),
        ));
    }

    public function geral(Request $pedido): JsonResponse
    {
        $utilizador = $this->obterUtilizadorAutenticado($pedido);
        $this->authorize('viewAny', Conversa::class);

        $conversa = $this->conversas->obterGeral($utilizador);

        return $this->responder([
            'conversa' => [
                'id' => $conversa->id,
                'tipo' => $conversa->tipo->value,
                'nome' => $conversa->nome,
            ],
        ]);
    }

    public function historico(Request $pedido, string $conversa): JsonResponse
    {
        $utilizador = $this->obterUtilizadorAutenticado($pedido);
        $conversaAtual = $this->resolvedor->paraConsulta($utilizador, $conversa);

        $pedido->validate([
            'antes_de' => ['sometimes', 'integer', 'min:1'],
            'limite' => ['sometimes', 'integer', 'min:1', 'max:'.ServicoHistoricoMensagens::LIMITE_MAXIMO],
        ]);

        $resultado = $this->historico->obterHistorico(
            $utilizador,
            $conversaAtual,
            $pedido->has('antes_de') ? $pedido->integer('antes_de') : null,
            $pedido->integer('limite', ServicoHistoricoMensagens::LIMITE_PREDEFINIDO),
        );

        return $this->responder([
            ...$resultado,
            'mensagens' => $this->serializador->serializar($resultado['mensagens'], $utilizador),
        ]);
    }

    public function sincronizar(Request $pedido, string $conversa): JsonResponse
    {
        $utilizador = $this->obterUtilizadorAutenticado($pedido);
        $conversaAtual = $this->resolvedor->paraConsulta($utilizador, $conversa);

        $pedido->validate([
            'apos_versao' => ['required', 'integer', 'min:0'],
            'limite' => ['sometimes', 'integer', 'min:1', 'max:'.ServicoHistoricoMensagens::LIMITE_MAXIMO],
        ]);

        $resultado = $this->historico->sincronizar(
            $utilizador,
            $conversaAtual,
            $pedido->integer('apos_versao'),
            $pedido->integer('limite', ServicoHistoricoMensagens::LIMITE_PREDEFINIDO),
        );

        return $this->responder([
            ...$resultado,
            'mensagens' => $this->serializador->serializar($resultado['mensagens'], $utilizador),
        ]);
    }

    private function obterUtilizadorAutenticado(Request $pedido): Utilizador
    {
        $utilizador = $pedido->user('sessao');

        if (! $utilizador instanceof Utilizador) {
            throw new AuthenticationException('Não foi possível identificar o utilizador autenticado.');
        }

        return $utilizador;
    }

    /**
     * @param  array<string, mixed>  $dados
     */
    private function responder(array $dados): JsonResponse
    {
        return response()->json(
            $dados,
            Response::HTTP_OK,
            ['Cache-Control' => 'no-store, private'],
        );
    }
}
