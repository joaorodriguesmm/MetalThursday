<?php

declare(strict_types=1);

namespace App\Http\Controllers\Chat;

use App\Http\Controllers\Controller;
use App\Models\Autenticacao\Utilizador;
use App\Models\Chat\Mensagem;
use App\Servicos\Chat\ResolvedorConversaChat;
use App\Servicos\Chat\SerializadorMensagensChat;
use App\Servicos\Chat\ServicoAlteracaoMensagens;
use App\Servicos\Chat\ServicoMencoesChat;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use LogicException;
use Symfony\Component\HttpFoundation\Response;

final class ControladorAlteracaoMensagens extends Controller
{
    public function __construct(
        private readonly ResolvedorConversaChat $resolvedor,
        private readonly ServicoAlteracaoMensagens $alteracoes,
        private readonly SerializadorMensagensChat $serializador,
    ) {}

    public function editar(Request $pedido, string $conversa, string $mensagem): JsonResponse
    {
        $autor = $this->autor($pedido);
        $atual = $this->resolvedor->paraEnvio($autor, $conversa);
        $id = $this->identificador($mensagem);

        $pedido->validate([
            'versao' => ['required', 'integer', 'min:1'],
            'conteudo' => ['required', 'string', 'max:'.Mensagem::COMPRIMENTO_MAXIMO_CONTEUDO],
            'mencoes' => ['sometimes', 'array', 'max:'.ServicoMencoesChat::MAXIMO_OCORRENCIAS],
            'mencoes.*' => ['required', 'array:utilizador_id,inicio,comprimento'],
            'mencoes.*.utilizador_id' => ['required', 'integer', 'min:1'],
            'mencoes.*.inicio' => ['required', 'integer', 'min:0'],
            'mencoes.*.comprimento' => ['required', 'integer', 'min:2'],
        ]);

        $conteudo = $pedido->input('conteudo');
        $mencoes = $pedido->input('mencoes', []);
        abort_unless(is_string($conteudo) && is_array($mencoes), Response::HTTP_UNPROCESSABLE_ENTITY);

        return $this->responder($autor, $this->alteracoes->editar(
            $autor, $atual, $id, $pedido->integer('versao'), $conteudo, $mencoes,
        ));
    }

    public function eliminar(Request $pedido, string $conversa, string $mensagem): JsonResponse
    {
        $autor = $this->autor($pedido);
        $atual = $this->resolvedor->paraConsulta($autor, $conversa);
        $id = $this->identificador($mensagem);

        $pedido->validate(['versao' => ['required', 'integer', 'min:1']]);

        return $this->responder($autor, $this->alteracoes->eliminar($autor, $atual, $id, $pedido->integer('versao')));
    }

    private function autor(Request $pedido): Utilizador
    {
        $autor = $pedido->user('sessao');
        if (! $autor instanceof Utilizador) {
            throw new AuthenticationException('Não foi possível identificar o utilizador autenticado.');
        }

        return $autor;
    }

    private function identificador(string $mensagem): int
    {
        $id = filter_var($mensagem, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        abort_if($id === false, Response::HTTP_NOT_FOUND);

        return $id;
    }

    private function responder(Utilizador $autor, Mensagem $mensagem): JsonResponse
    {
        $dados = $this->serializador->serializar([$mensagem], $autor);

        return response()->json([
            'mensagem' => $dados[0] ?? throw new LogicException('A mensagem não foi serializada.'),
        ], 200, ['Cache-Control' => 'no-store, private']);
    }
}
