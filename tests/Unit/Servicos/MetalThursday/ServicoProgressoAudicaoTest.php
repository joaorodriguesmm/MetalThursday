<?php

declare(strict_types=1);

namespace Tests\Unit\Servicos\MetalThursday;

use App\Servicos\MetalThursday\ServicoProgressoAudicao;
use PHPUnit\Framework\TestCase;

final class ServicoProgressoAudicaoTest extends TestCase
{
    public function test_devolve_nulo_sem_seccoes(): void
    {
        self::assertNull(
            (new ServicoProgressoAudicao)->calcular([]),
        );
    }

    public function test_ignora_seccoes_textuais(): void
    {
        self::assertNull(
            (new ServicoProgressoAudicao)->calcular([
                ['tipo' => 'texto', 'ouvido' => false],
                ['tipo' => 'texto', 'ouvido' => true],
            ]),
        );
    }

    public function test_ignora_tipos_desconhecidos(): void
    {
        self::assertNull(
            (new ServicoProgressoAudicao)->calcular([
                ['tipo' => 'outro', 'ouvido' => true],
            ]),
        );
    }

    public function test_calcula_progresso_inicial(): void
    {
        self::assertSame(
            ['total' => 2, 'ouvidas' => 0, 'percentagem' => 0],
            (new ServicoProgressoAudicao)->calcular([
                ['tipo' => 'lancamento', 'ouvido' => false],
                ['tipo' => 'musica', 'ouvido' => false],
            ]),
        );
    }

    public function test_calcula_progresso_parcial(): void
    {
        self::assertSame(
            ['total' => 3, 'ouvidas' => 2, 'percentagem' => 67],
            (new ServicoProgressoAudicao)->calcular([
                ['tipo' => 'lancamento', 'ouvido' => true],
                ['tipo' => 'musica', 'ouvido' => true],
                ['tipo' => 'musica', 'ouvido' => false],
                ['tipo' => 'texto', 'ouvido' => true],
                ['tipo' => 'texto', 'ouvido' => false],
            ]),
        );
    }

    public function test_calcula_progresso_concluido(): void
    {
        self::assertSame(
            ['total' => 2, 'ouvidas' => 2, 'percentagem' => 100],
            (new ServicoProgressoAudicao)->calcular([
                ['tipo' => 'lancamento', 'ouvido' => true],
                ['tipo' => 'musica', 'ouvido' => true],
                ['tipo' => 'texto', 'ouvido' => false],
            ]),
        );
    }

    public function test_arredondamento_nao_antecipa_conclusao(): void
    {
        $seccoes = array_fill(
            0,
            199,
            ['tipo' => 'musica', 'ouvido' => true],
        );

        $seccoes[] = ['tipo' => 'musica', 'ouvido' => false];

        self::assertSame(
            ['total' => 200, 'ouvidas' => 199, 'percentagem' => 99],
            (new ServicoProgressoAudicao)->calcular($seccoes),
        );
    }

    public function test_arredondamento_nao_oculta_audicao_parcial(): void
    {
        $seccoes = array_fill(
            0,
            200,
            ['tipo' => 'musica', 'ouvido' => false],
        );

        $seccoes[] = ['tipo' => 'musica', 'ouvido' => true];

        self::assertSame(
            ['total' => 201, 'ouvidas' => 1, 'percentagem' => 1],
            (new ServicoProgressoAudicao)->calcular($seccoes),
        );
    }
}
