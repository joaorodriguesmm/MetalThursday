<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\Autenticacao\Utilizador;
use App\Models\Chat\Conversa;
use App\Servicos\Chat\ServicoAcessoChat;
use Illuminate\Auth\Access\Response;

/**
 * Autoriza as operações do chat sem exceções administrativas.
 *
 * A autorização para consultar a listagem não concede acesso a
 * conversas privadas de terceiros; a consulta deve ser limitada ao membro.
 *
 * @since 2.0.0
 */
final class PoliticaConversa
{
    public function __construct(
        private readonly ServicoAcessoChat $acesso,
    ) {}

    public function viewAny(Utilizador $utilizador): bool
    {
        return $this->acesso->podeAcederChat($utilizador);
    }

    /**
     * Não revela a existência de uma conversa não acessível.
     */
    public function view(
        Utilizador $utilizador,
        Conversa $conversa,
    ): Response {
        return $this->acesso->podeConsultarConversa($utilizador, $conversa)
            ? Response::allow()
            : Response::denyAsNotFound();
    }

    public function enviarMensagem(
        Utilizador $utilizador,
        Conversa $conversa,
    ): Response {
        if ($this->acesso->podeEnviarMensagem($utilizador, $conversa)) {
            return Response::allow();
        }

        return $this->acesso->podeConsultarConversa($utilizador, $conversa)
            ? Response::deny()
            : Response::denyAsNotFound();
    }

    public function iniciarConversaPrivada(
        Utilizador $utilizador,
        Utilizador $destinatario,
    ): bool {
        return $this->acesso->podeIniciarConversaPrivada($utilizador, $destinatario);
    }
}
