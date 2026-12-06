<?php

declare(strict_types=1);

namespace Tests\Unit\Enumeracoes;

use App\Enumeracoes\EstadoAudicaoMetalThursday;
use PHPUnit\Framework\TestCase;

final class EstadoAudicaoMetalThursdayTest extends TestCase
{
    public function test_reconhece_os_estados_publicos(): void
    {
        self::assertSame(
            EstadoAudicaoMetalThursday::Todas,
            EstadoAudicaoMetalThursday::tentarCriar('todas'),
        );

        self::assertSame(
            EstadoAudicaoMetalThursday::PorOuvir,
            EstadoAudicaoMetalThursday::tentarCriar('por_ouvir'),
        );

        self::assertSame(
            EstadoAudicaoMetalThursday::Parcial,
            EstadoAudicaoMetalThursday::tentarCriar('parcial'),
        );

        self::assertSame(
            EstadoAudicaoMetalThursday::Ouvidas,
            EstadoAudicaoMetalThursday::tentarCriar('ouvidas'),
        );
    }

    public function test_normaliza_espacos_e_maiusculas(): void
    {
        self::assertSame(
            EstadoAudicaoMetalThursday::Parcial,
            EstadoAudicaoMetalThursday::tentarCriar(' PARCIAL '),
        );

        self::assertSame(
            EstadoAudicaoMetalThursday::PorOuvir,
            EstadoAudicaoMetalThursday::tentarCriar(' POR_OUVIR '),
        );
    }

    public function test_rejeita_valores_invalidos_e_estruturados(): void
    {
        foreach ([
            null,
            true,
            false,
            1,
            0,
            1.5,
            [],
            ['parcial'],
            new \stdClass,
            '',
            ' ',
            'sim',
            'nao',
            'ouvido',
            'desconhecido',
            "parcial' OR 1=1",
        ] as $valor) {
            self::assertNull(
                EstadoAudicaoMetalThursday::tentarCriar($valor),
            );
        }
    }

    public function test_devolve_etiquetas_portuguesas(): void
    {
        self::assertSame(
            'Todas',
            EstadoAudicaoMetalThursday::Todas->rotulo(),
        );

        self::assertSame(
            'Por ouvir',
            EstadoAudicaoMetalThursday::PorOuvir->rotulo(),
        );

        self::assertSame(
            'Parcialmente ouvidas',
            EstadoAudicaoMetalThursday::Parcial->rotulo(),
        );

        self::assertSame(
            'Ouvidas',
            EstadoAudicaoMetalThursday::Ouvidas->rotulo(),
        );
    }

    public function test_disponibiliza_opcoes_ordenadas_para_a_interface(): void
    {
        self::assertSame([
            ['identificador' => 'todas', 'nome' => 'Todas'],
            ['identificador' => 'por_ouvir', 'nome' => 'Por ouvir'],
            ['identificador' => 'parcial', 'nome' => 'Parcialmente ouvidas'],
            ['identificador' => 'ouvidas', 'nome' => 'Ouvidas'],
        ], EstadoAudicaoMetalThursday::opcoes());
    }
}
