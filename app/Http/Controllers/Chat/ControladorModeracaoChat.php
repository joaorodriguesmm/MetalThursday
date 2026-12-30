<?php

declare(strict_types=1);

namespace App\Http\Controllers\Chat;

use App\Enumeracoes\Chat\EstadoDenunciaMensagem;
use App\Enumeracoes\Chat\MotivoDenunciaMensagem;
use App\Http\Controllers\Controller;
use App\Models\Autenticacao\Utilizador;
use App\Servicos\Chat\ResolvedorConversaChat;
use App\Servicos\Chat\ServicoModeracaoChat;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\Rule;

final class ControladorModeracaoChat extends Controller
{
    public function __construct(
        private readonly ServicoModeracaoChat $moderacao,
        private readonly ResolvedorConversaChat $resolvedor,
    ) {}

    public function denunciar(Request $pedido, string $conversa, string $mensagem): JsonResponse
    {
        $autor = $this->autor($pedido);
        $atual = $this->resolvedor->paraConsulta($autor, $conversa);
        $pedido->validate([
            'versao' => ['required', 'integer', 'min:1'],
            'motivo' => ['required', Rule::enum(MotivoDenunciaMensagem::class)],
            'detalhes' => ['nullable', 'required_if:motivo,outro', 'string', 'max:1000'],
        ]);

        $motivo = $pedido->enum('motivo', MotivoDenunciaMensagem::class);
        abort_unless($motivo instanceof MotivoDenunciaMensagem, 422);
        $detalhes = $pedido->input('detalhes');
        abort_unless($detalhes === null || is_string($detalhes), 422);

        $criada = $this->moderacao->denunciar(
            $autor, $atual, $this->identificador($mensagem), $pedido->integer('versao'), $motivo, $detalhes,
        );

        return response()->json(['criada' => $criada], $criada ? 201 : 200, ['Cache-Control' => 'no-store, private']);
    }

    public function listar(Request $pedido): Response
    {
        $moderador = $this->autor($pedido);
        $pedido->validate(['estado' => ['sometimes', Rule::enum(EstadoDenunciaMensagem::class)]]);
        $estado = $pedido->enum('estado', EstadoDenunciaMensagem::class) ?? EstadoDenunciaMensagem::Pendente;
        abort_unless($estado instanceof EstadoDenunciaMensagem, 422);

        return response()->view('chat.moderacao', [
            'estado' => $estado,
            'denuncias' => $this->moderacao->listar($moderador, $estado),
            'pendentes' => $this->moderacao->contarPendentes($moderador),
        ], 200, ['Cache-Control' => 'no-store, private']);
    }

    public function decidir(Request $pedido, string $denuncia): RedirectResponse
    {
        $moderador = $this->autor($pedido);
        $pedido->validate(['estado' => ['required', Rule::in(['aceite', 'rejeitada'])]]);
        $estado = $pedido->enum('estado', EstadoDenunciaMensagem::class);
        abort_unless($estado instanceof EstadoDenunciaMensagem, 422);

        $eliminada = $this->moderacao->decidir($moderador, $this->identificador($denuncia), $estado);
        $mensagem = $estado === EstadoDenunciaMensagem::Rejeitada
            ? 'Denúncia rejeitada.'
            : ($eliminada ? 'Denúncia aceite e conteúdo eliminado.' : 'Denúncia aceite. A versão denunciada já não está em vigor.');

        return redirect()->route('chat.moderacao.indice')->with('estado_moderacao', $mensagem);
    }

    private function autor(Request $pedido): Utilizador
    {
        $autor = $pedido->user('sessao');
        if (! $autor instanceof Utilizador) {
            throw new AuthenticationException('Não foi possível identificar o utilizador autenticado.');
        }

        return $autor;
    }

    private function identificador(string $valor): int
    {
        $id = filter_var($valor, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        abort_if($id === false, 404);

        return $id;
    }
}
