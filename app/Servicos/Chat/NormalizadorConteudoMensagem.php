<?php

declare(strict_types=1);

namespace App\Servicos\Chat;

use App\Models\Chat\Mensagem;

/**
 * Aplica o mesmo contrato de texto aos pedidos HTTP e ao serviço de envio.
 *
 * @since 2.0.0
 */
final class NormalizadorConteudoMensagem
{
    public static function normalizar(string $conteudo): ?string
    {
        if (! mb_check_encoding($conteudo, 'UTF-8')) {
            return null;
        }

        $conteudo = str_replace(["\r\n", "\r"], "\n", $conteudo);

        if (preg_match('/[\x00-\x08\x0B-\x1F\x7F-\x9F]/u', $conteudo) !== 0) {
            return null;
        }

        $normalizado = preg_replace('/\A[\p{Z}\s]+|[\p{Z}\s]+\z/u', '', $conteudo);

        if (
            ! is_string($normalizado)
            || $normalizado === ''
            || mb_strlen($normalizado, 'UTF-8') > Mensagem::COMPRIMENTO_MAXIMO_CONTEUDO
        ) {
            return null;
        }

        return $normalizado;
    }
}
