<?php

declare(strict_types=1);

namespace Tests\Unit\Servicos\Interacoes;

use App\Servicos\Interacoes\ReconhecedorLigacoesComentarios;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class ConsistenciaLigacoesComentariosTest extends TestCase
{
    #[Test]
    public function rejeita_portas_explicitamente_vazias(): void
    {
        foreach ([
            'https://example.com:/album',
            'https://[::1]:/album',
            'www.example.com:/album',
        ] as $texto) {
            self::assertSame(
                [],
                ReconhecedorLigacoesComentarios::reconhecer($texto),
                $texto,
            );
        }
    }

    #[Test]
    public function rejeita_portas_com_mais_de_cinco_algarismos(): void
    {
        foreach ([
            'https://example.com:000443/album',
            'https://[::1]:000443/album',
            'www.example.com:000001/album',
        ] as $texto) {
            self::assertSame(
                [],
                ReconhecedorLigacoesComentarios::reconhecer($texto),
                $texto,
            );
        }
    }

    #[Test]
    public function rejeita_dominios_demasiado_compridos(): void
    {
        $dominio = str_repeat(str_repeat('a', 63).'.', 3)
            .str_repeat('b', 62);

        self::assertSame(254, strlen($dominio));

        foreach ([
            'https://'.$dominio.'/album',
            'https://'.$dominio.'./album',
        ] as $texto) {
            self::assertSame(
                [],
                ReconhecedorLigacoesComentarios::reconhecer($texto),
                $texto,
            );
        }
    }

    #[Test]
    public function preserva_enderecos_validos_nos_limites(): void
    {
        $dominio = str_repeat(str_repeat('a', 63).'.', 3)
            .str_repeat('b', 61);

        self::assertSame(253, strlen($dominio));

        foreach ([
            'https://'.$dominio.'/album',
            'https://'.$dominio.'./album',
            'https://example.com:443/album',
            'https://example.com:00001/album',
            'https://[::1]:443/album',
            'https://[2001:0db8::1]/album',
        ] as $url) {
            self::assertSame([
                [
                    'inicio' => 0,
                    'comprimento' => strlen($url),
                    'url' => $url,
                ],
            ], ReconhecedorLigacoesComentarios::reconhecer($url));
        }
    }
}
