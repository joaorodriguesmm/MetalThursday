<?php

declare(strict_types=1);

namespace Tests\Unit\Enumeracoes;

use App\Enumeracoes\Interacoes\TipoReacaoComentario;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class TipoReacaoComentarioTest extends TestCase
{
    #[Test]
    public function define_exatamente_os_tipos_de_reacao_aprovados(): void
    {
        self::assertTrue(enum_exists(TipoReacaoComentario::class));

        $tipos = [];

        foreach (TipoReacaoComentario::cases() as $tipo) {
            $tipos[$tipo->value] = [
                $tipo->emoji(),
                $tipo->designacao(),
                $tipo->ePositiva(),
            ];
        }

        self::assertSame([
            'gosto' => ['👍', 'Gosto', true],
            'adoro' => ['❤️', 'Adoro', true],
            'metal' => ['🤘', 'Metal', true],
            'excelente' => ['🔥', 'Excelente', true],
            'divertido' => ['😂', 'Divertido', true],
            'surpresa' => ['😮', 'Surpresa', true],
            'nao_gosto' => ['👎', 'Não gosto', false],
        ], $tipos);
    }
}
