<?php

declare(strict_types=1);

namespace App\Servicos\Utilizadores;

use App\Models\Autenticacao\Utilizador;

/**
 * Obtém ligações para perfis comunitários sem consultas adicionais.
 *
 * A conta deve estar ativa e possuir um endereço de e-mail verificado.
 *
 * @since 2.0.0
 */
final class ServicoLigacaoPerfilMembro
{
    public static function obterEndereco(
        ?Utilizador $utilizador,
    ): ?string {
        if ($utilizador === null) {
            return null;
        }

        $atributos = $utilizador->getAttributes();

        if (
            ! array_key_exists('id', $atributos)
            || ! array_key_exists('suspenso_em', $atributos)
            || ! array_key_exists('email_verified_at', $atributos)
        ) {
            return null;
        }

        if (
            $utilizador->id < 1
            || ! $utilizador->temAcessoAtivo()
            || ! $utilizador->hasVerifiedEmail()
        ) {
            return null;
        }

        return route('utilizadores.perfil', $utilizador->id);
    }
}
