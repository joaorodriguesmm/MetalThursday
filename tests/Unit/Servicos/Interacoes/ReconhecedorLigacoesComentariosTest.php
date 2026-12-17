<?php

declare(strict_types=1);

namespace Tests\Unit\Servicos\Interacoes;

use App\Servicos\Interacoes\ReconhecedorLigacoesComentarios;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class ReconhecedorLigacoesComentariosTest extends TestCase
{
    #[Test]
    public function reconhece_enderecos_http_e_https(): void
    {
        foreach ([
            'http://example.com',
            'https://example.com',
            'https://example.com/album',
        ] as $url) {
            self::assertSame([
                [
                    'inicio' => 0,
                    'comprimento' => mb_strlen($url),
                    'url' => $url,
                ],
            ], ReconhecedorLigacoesComentarios::reconhecer($url));
        }
    }

    #[Test]
    public function reconhece_www_e_utiliza_https(): void
    {
        self::assertSame([
            [
                'inicio' => 2,
                'comprimento' => 15,
                'url' => 'https://www.example.com',
            ],
        ], ReconhecedorLigacoesComentarios::reconhecer('🤘 www.example.com'));
    }

    #[Test]
    public function reconhece_multiplas_ligacoes_com_posicoes_unicode(): void
    {
        $texto = "Álbum 🤘 https://example.com/album\nOutro: www.example.org";

        self::assertSame([
            [
                'inicio' => 8,
                'comprimento' => 25,
                'url' => 'https://example.com/album',
            ],
            [
                'inicio' => 41,
                'comprimento' => 15,
                'url' => 'https://www.example.org',
            ],
        ], ReconhecedorLigacoesComentarios::reconhecer($texto));
    }

    #[Test]
    public function exclui_pontuacao_exterior_e_preserva_parenteses_internos(): void
    {
        foreach ([
            'https://example.com/album.',
            'https://example.com/album,',
            '(https://example.com/album)',
            'https://example.com/album!',
            'https://example.com/album;',
        ] as $texto) {
            self::assertSame([
                [
                    'inicio' => str_starts_with($texto, '(') ? 1 : 0,
                    'comprimento' => 25,
                    'url' => 'https://example.com/album',
                ],
            ], ReconhecedorLigacoesComentarios::reconhecer($texto));
        }

        $url = 'https://example.com/album_(ao_vivo)';

        self::assertSame([
            [
                'inicio' => 0,
                'comprimento' => mb_strlen($url),
                'url' => $url,
            ],
        ], ReconhecedorLigacoesComentarios::reconhecer($url));
    }

    #[Test]
    public function preserva_parametros_fragmentos_e_caracteres_validos(): void
    {
        foreach ([
            'https://example.com/?a=1&b=2#fim',
            'https://example.com/@artista',
            'https://example.com/album%20novo',
        ] as $url) {
            self::assertSame([
                [
                    'inicio' => 0,
                    'comprimento' => mb_strlen($url),
                    'url' => $url,
                ],
            ], ReconhecedorLigacoesComentarios::reconhecer($url));
        }
    }

    #[Test]
    public function ignora_enderecos_invalidos_e_protocolos_nao_permitidos(): void
    {
        foreach ([
            '',
            'Texto sem ligações.',
            'example.com',
            'nome@example.com',
            'nome@www.example.com',
            'ftp://www.example.com',
            'javascript:alert(1)',
            'javascript:https://example.com',
            'data:text/html,teste',
            '//example.com',
            'https://',
            'www.',
            'https://example.com:99999',
            'https://utilizador:senha@example.com',
        ] as $texto) {
            self::assertSame(
                [],
                ReconhecedorLigacoesComentarios::reconhecer($texto),
                $texto,
            );
        }
    }
}
