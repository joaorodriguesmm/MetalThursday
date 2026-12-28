<?php

declare(strict_types=1);

namespace App\Http\Controllers\Utilizadores;

use App\Http\Controllers\Controller;
use App\Http\Requests\Utilizadores\AtualizarPreferenciasAudicaoRequest;
use App\Models\Autenticacao\Utilizador;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Atualiza as preferências de audição do utilizador autenticado.
 *
 * @since 2.0.0
 */
final class ControladorPreferenciasAudicao extends Controller
{
    public function atualizar(
        AtualizarPreferenciasAudicaoRequest $pedido,
    ): RedirectResponse {
        $utilizador = $pedido->user('sessao');

        if (! $utilizador instanceof Utilizador) {
            throw new AuthenticationException(
                'É necessário iniciar sessão para atualizar as preferências.',
            );
        }

        $preferencia = $pedido->removerGuardadosAoOuvir();

        DB::transaction(static function () use (
            $utilizador,
            $preferencia,
        ): void {
            $atual = Utilizador::query()
                ->whereKey($utilizador->id)
                ->lockForUpdate()
                ->firstOrFail();

            if (! $atual->temAcessoAtivo()) {
                abort(403);
            }

            $atual->remover_guardados_ao_ouvir = $preferencia;

            if ($atual->isDirty() && ! $atual->saveOrFail()) {
                throw new RuntimeException(
                    'Não foi possível guardar a preferência de audição.',
                );
            }
        }, 3);

        return to_route('perfil.editar')->with(
            'sucesso',
            'Preferências de audição guardadas com sucesso.',
        )->with('separador_perfil', 'preferencias');
    }
}
