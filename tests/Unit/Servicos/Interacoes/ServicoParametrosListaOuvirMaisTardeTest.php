<?php

declare(strict_types=1);

namespace Tests\Unit\Servicos\Interacoes;

use App\Servicos\Interacoes\ServicoParametrosListaOuvirMaisTarde;
use Illuminate\Http\Request;
use PHPUnit\Framework\TestCase;

final class ServicoParametrosListaOuvirMaisTardeTest extends TestCase
{
    public function test_preserva_apenas_parametros_autorizados(): void
    {
        $pedido = new Request([
            'tipo' => 'musica',
            'ordenacao' => 'alfabetica_asc',
            'pesquisa' => 'Moonspell',
            'por_pagina' => '20',
            'page' => '3',
            'pagina_lista' => '4',
            'utilizador_id' => '99',
            'redirect' => 'https://example.test',
        ]);

        self::assertSame([
            'tipo' => 'musica',
            'ordenacao' => 'alfabetica_asc',
            'pesquisa' => 'Moonspell',
            'por_pagina' => '20',
            'page' => '3',
        ], ServicoParametrosListaOuvirMaisTarde::preservar($pedido));

        self::assertSame([
            'tipo' => 'musica',
            'ordenacao' => 'alfabetica_asc',
            'pesquisa' => 'Moonspell',
            'por_pagina' => '20',
            'pagina_lista' => '4',
        ], ServicoParametrosListaOuvirMaisTarde::preservar(
            $pedido,
            ocorrencias: true,
        ));
    }

    public function test_rejeita_parametros_invalidos(): void
    {
        $pedido = new Request([
            'tipo' => ['musica'],
            'ordenacao' => "\xFF",
            'pesquisa' => str_repeat('á', 101),
            'por_pagina' => 20,
            'page' => '2',
        ]);

        self::assertSame(
            ['page' => '2'],
            ServicoParametrosListaOuvirMaisTarde::preservar($pedido),
        );
    }

    public function test_normaliza_numero_da_pagina(): void
    {
        foreach ([null, '', '0', '-1', '1.5', 'abc', '1000001', ['2']] as $valor) {
            self::assertSame(
                1,
                ServicoParametrosListaOuvirMaisTarde::obterPagina(
                    new Request(['page' => $valor]),
                ),
            );
        }

        foreach ([1, 2, 1000000] as $pagina) {
            self::assertSame(
                $pagina,
                ServicoParametrosListaOuvirMaisTarde::obterPagina(
                    new Request(['page' => (string) $pagina]),
                ),
            );
        }
    }
}
