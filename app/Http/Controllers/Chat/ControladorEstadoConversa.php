<?php

declare(strict_types=1);

namespace App\Http\Controllers\Chat;

use App\Http\Controllers\Controller;
use App\Models\Autenticacao\Utilizador;
use App\Models\Chat\Conversa;
use App\Models\Chat\ParticipanteConversa;
use App\Servicos\Chat\ResolvedorConversaChat;
use App\Servicos\Chat\ServicoNotificacoesChat;
use App\Servicos\Chat\ServicoParticipantesConversas;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;

/**
 * Altera exclusivamente o estado individual do membro autenticado.
 *
 * A autorização para consultar a conversa é suficiente para gerir o
 * próprio estado, mesmo quando o envio privado está impedido.
 *
 * @since 2.0.0
 */
final class ControladorEstadoConversa extends Controller
{
    public function __construct(
        private readonly ResolvedorConversaChat $resolvedor,
        private readonly ServicoParticipantesConversas $participantes,
        private readonly ServicoNotificacoesChat $notificacoes,
    ) {}

    public function registarLeitura(Request $pedido, string $conversa): JsonResponse
    {
        $contexto = $this->resolverContexto($pedido, $conversa);

        $pedido->validate([
            'sequencia' => ['required', 'integer', 'min:0'],
        ]);

        $estado = DB::transaction(function () use ($contexto, $pedido): ParticipanteConversa {
            $estado = $this->participantes->registarLeitura(
                $contexto['utilizador'],
                $contexto['conversa'],
                $pedido->integer('sequencia'),
            );

            $this->notificacoes->marcarLidas($contexto['utilizador'], $estado);

            return $estado;
        }, 3);

        return $this->responder($estado);
    }

    public function definirSilencio(Request $pedido, string $conversa): JsonResponse
    {
        $contexto = $this->resolverContexto($pedido, $conversa);

        $pedido->validate([
            'silenciada' => ['required', 'boolean'],
        ]);

        return $this->responder($this->participantes->definirSilencio(
            $contexto['utilizador'],
            $contexto['conversa'],
            $pedido->boolean('silenciada'),
        ));
    }

    public function definirArquivo(Request $pedido, string $conversa): JsonResponse
    {
        $contexto = $this->resolverContexto($pedido, $conversa);

        $pedido->validate([
            'arquivada' => ['required', 'boolean'],
        ]);

        return $this->responder($this->participantes->definirArquivo(
            $contexto['utilizador'],
            $contexto['conversa'],
            $pedido->boolean('arquivada'),
        ));
    }

    /**
     * @return array{utilizador: Utilizador, conversa: Conversa}
     */
    private function resolverContexto(Request $pedido, string $identificador): array
    {
        $utilizador = $pedido->user('sessao');

        if (! $utilizador instanceof Utilizador) {
            throw new AuthenticationException('Não foi possível identificar o utilizador autenticado.');
        }

        return [
            'utilizador' => $utilizador,
            'conversa' => $this->resolvedor->paraConsulta($utilizador, $identificador),
        ];
    }

    private function responder(ParticipanteConversa $estado): JsonResponse
    {
        return response()->json(
            [
                'estado' => [
                    'conversa_id' => $estado->conversa_id,
                    'ultima_sequencia_lida' => $estado->ultima_sequencia_lida,
                    'silenciada' => $estado->silenciada,
                    'arquivada_em' => $estado->arquivada_em?->toIso8601String(),
                ],
            ],
            Response::HTTP_OK,
            ['Cache-Control' => 'no-store, private'],
        );
    }
}
