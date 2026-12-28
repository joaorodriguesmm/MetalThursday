<?php

declare(strict_types=1);

namespace App\Http\Controllers\Utilizadores;

use App\Http\Controllers\Controller;
use App\Http\Requests\Utilizadores\AtualizarPreferenciasPrivacidadeRequest;
use App\Models\Autenticacao\Utilizador;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Atualiza as preferências de privacidade do membro autenticado.
 *
 * @since 2.0.0
 */
final class ControladorPreferenciasPrivacidade extends Controller
{
    public function atualizar(
        AtualizarPreferenciasPrivacidadeRequest $pedido,
    ): RedirectResponse {
        $utilizador = $pedido->user('sessao');

        if (! $utilizador instanceof Utilizador) {
            throw new AuthenticationException(
                'É necessário iniciar sessão para atualizar as preferências.',
            );
        }

        $partilharDataNascimento = $pedido->boolean(
            'partilhar_data_nascimento',
        );

        $partilharEstatisticas = $pedido->boolean(
            'partilhar_estatisticas_pessoais',
        );

        $partilharMusicasFavoritas = $pedido->boolean(
            'partilhar_musicas_favoritas',
        );

        DB::transaction(static function () use (
            $utilizador,
            $partilharDataNascimento,
            $partilharEstatisticas,
            $partilharMusicasFavoritas,
        ): void {
            $atual = Utilizador::query()
                ->whereKey($utilizador->id)
                ->lockForUpdate()
                ->firstOrFail();

            if (
                ! $atual->temAcessoAtivo()
                || ! $atual->hasVerifiedEmail()
            ) {
                abort(403);
            }

            $atual->partilhar_data_nascimento = $partilharDataNascimento;

            $atual->partilhar_estatisticas_pessoais = $partilharEstatisticas;

            $atual->partilhar_musicas_favoritas = $partilharMusicasFavoritas;

            if ($atual->isDirty() && ! $atual->saveOrFail()) {
                throw new RuntimeException(
                    'Não foi possível guardar as preferências de privacidade.',
                );
            }
        }, 3);

        return to_route('perfil.editar')
            ->with(
                'sucesso',
                'Preferências de privacidade guardadas com sucesso.',
            )
            ->with('separador_perfil', 'privacidade');
    }
}
