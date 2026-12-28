<?php

declare(strict_types=1);

namespace App\Http\Controllers\Utilizadores;

use App\Http\Controllers\Controller;
use App\Http\Requests\Utilizadores\AtualizarPerfilMembroRequest;
use App\Models\Autenticacao\Utilizador;
use App\Servicos\Utilizadores\ServicoAtualizacaoPerfilMembro;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Http\RedirectResponse;

/**
 * Gere a atualização das informações comunitárias do próprio membro.
 *
 * @since 2.0.0
 */
final class ControladorPerfilMembroEdicao extends Controller
{
    public function atualizar(
        AtualizarPerfilMembroRequest $pedido,
        ServicoAtualizacaoPerfilMembro $servico,
    ): RedirectResponse {
        $utilizador = $pedido->user('sessao');

        if (! $utilizador instanceof Utilizador) {
            throw new AuthenticationException(
                'É necessário iniciar sessão para atualizar o perfil de membro.',
            );
        }

        $servico->atualizar(
            $utilizador,
            ...$pedido->obterDados(),
        );

        return to_route('perfil.editar')
            ->with(
                'sucesso',
                'Informações pessoais atualizadas com sucesso.',
            )
            ->with('separador_perfil', 'informacoes-pessoais');
    }
}
