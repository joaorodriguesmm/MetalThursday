<?php

declare(strict_types=1);

namespace App\Servicos\Interacoes;

use Illuminate\Http\Request;

/**
 * Normaliza a paginação e preserva os parâmetros da lista pessoal.
 *
 * Apenas os parâmetros expressamente autorizados são encaminhados
 * entre a listagem, as ocorrências e as ações sobre os guardados.
 *
 * @since 2.0.0
 */
final class ServicoParametrosListaOuvirMaisTarde
{
    private const PARAMETROS = [
        'tipo',
        'ordenacao',
        'pesquisa',
        'por_pagina',
    ];

    /**
     * @return array<string, string>
     */
    public static function preservar(
        Request $pedido,
        bool $ocorrencias = false,
    ): array {
        $parametros = [];

        $chaves = [
            ...self::PARAMETROS,
            $ocorrencias ? 'pagina_lista' : 'page',
        ];

        foreach ($chaves as $chave) {
            $valor = $pedido->query($chave);

            if (
                is_string($valor)
                && mb_check_encoding($valor, 'UTF-8')
                && mb_strlen($valor) <= 100
            ) {
                $parametros[$chave] = $valor;
            }
        }

        return $parametros;
    }

    public static function obterPagina(Request $pedido): int
    {
        $pagina = filter_var(
            $pedido->query('page', 1),
            FILTER_VALIDATE_INT,
            ['options' => [
                'min_range' => 1,
                'max_range' => 1_000_000,
            ]],
        );

        return is_int($pagina) ? $pagina : 1;
    }
}
