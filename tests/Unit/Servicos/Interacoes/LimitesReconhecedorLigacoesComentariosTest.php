<?php

declare(strict_types=1);

namespace Tests\Unit\Servicos\Interacoes;

use App\Servicos\Interacoes\ReconhecedorLigacoesComentarios;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class LimitesReconhecedorLigacoesComentariosTest extends TestCase
{
    #[Test]
    public function rejeita_ipv4_em_formatos_nao_convencionais(): void
    {
        foreach ([
            'http://127.1/',
            'http://0177.0.0.1/',
            'http://0x7f000001/',
            'http://2130706433/',
            'http://127.0.0.01/',
        ] as $texto) {
            self::assertSame(
                [],
                ReconhecedorLigacoesComentarios::reconhecer($texto),
                $texto,
            );
        }
    }

    #[Test]
    public function nao_reconhece_ligacoes_encostadas_a_outros_fragmentos(): void
    {
        foreach ([
            'textohttps://example.com',
            'texto(www.example.com)',
            'texto[https://example.com]',
            'nome@www.example.com',
            'ftp://example.com/(https://example.org)',
            'javascript:((https://example.com))',
        ] as $texto) {
            self::assertSame(
                [],
                ReconhecedorLigacoesComentarios::reconhecer($texto),
                $texto,
            );
        }
    }

    #[Test]
    public function rejeita_prefixo_www_sem_dominio(): void
    {
        foreach ([
            'www.',
            'www./album',
            'www./?a=1',
            'www.:443/album',
        ] as $texto) {
            self::assertSame(
                [],
                ReconhecedorLigacoesComentarios::reconhecer($texto),
                $texto,
            );
        }
    }

    #[Test]
    public function rejeita_dominios_punycode_invalidos(): void
    {
        self::assertSame(
            [],
            ReconhecedorLigacoesComentarios::reconhecer(
                'https://xn--a.example/',
            ),
        );
    }

    #[Test]
    public function preserva_enderecos_validos_com_codificacao(): void
    {
        foreach ([
            'https://xn--msica-7ua.example/',
            'https://example.com/%C3%A1lbum',
            'https://example.com/album%20novo',
            'https://example.com/?nome=Jo%C3%A3o',
        ] as $url) {
            self::assertSame([
                [
                    'inicio' => 0,
                    'comprimento' => mb_strlen($url, 'UTF-8'),
                    'url' => $url,
                ],
            ], ReconhecedorLigacoesComentarios::reconhecer($url));
        }
    }

    #[Test]
    public function reconhece_ligacao_num_comentario_com_dois_mil_caracteres(): void
    {
        $prefixo = 'https://example.com/';
        $url = $prefixo.str_repeat(
            'a',
            2000 - mb_strlen($prefixo, 'UTF-8'),
        );

        self::assertSame(2000, mb_strlen($url, 'UTF-8'));

        self::assertSame([
            [
                'inicio' => 0,
                'comprimento' => 2000,
                'url' => $url,
            ],
        ], ReconhecedorLigacoesComentarios::reconhecer($url));
    }

    #[Test]
    public function mantem_urls_com_unicode_literal_como_texto(): void
    {
        foreach ([
            'https://música.example/',
            'https://example.com/álbum',
            'https://example.com/?nome=João',
            'https://example.com/🤘',
        ] as $texto) {
            self::assertSame(
                [],
                ReconhecedorLigacoesComentarios::reconhecer($texto),
                $texto,
            );
        }
    }
}
