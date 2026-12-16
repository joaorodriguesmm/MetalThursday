<?php

declare(strict_types=1);

namespace App\Http\Middleware\MetalThursday;

use App\Models\MetalThursday\MetalThursday;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Mantém uma imagem consistente da base de dados durante a listagem.
 *
 * A transação abrange a paginação, as consultas complementares e a
 * renderização da resposta, incluindo os componentes Blade.
 *
 * Com o isolamento REPEATABLE READ, uma publicação concorrente não
 * altera a imagem temporal utilizada pelo pedido em curso.
 *
 * @since 2.0.0
 */
final class GarantirConsistenciaListagemMetalThursday
{
    /**
     * Executa o pedido de listagem dentro de uma única transação.
     *
     * @param  Closure(Request): Response  $proximo
     *
     * @since 2.0.0
     */
    public function handle(
        Request $pedido,
        Closure $proximo,
    ): Response {
        $ligacao = (new MetalThursday)->getConnection();

        return $ligacao->transaction(
            static fn (): Response => $proximo($pedido),
        );
    }
}
