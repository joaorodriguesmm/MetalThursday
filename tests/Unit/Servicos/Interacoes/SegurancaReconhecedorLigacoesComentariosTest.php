<?php

declare(strict_types=1);

namespace Tests\Unit\Servicos\Interacoes;

use App\Servicos\Interacoes\ReconhecedorLigacoesComentarios;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class SegurancaReconhecedorLigacoesComentariosTest extends TestCase
{
    #[Test]
    public function rejeita_caracteres_de_controlo_e_de_formatacao(): void
    {
        foreach ([
            "https://example.com/\x00album",
            "https://example.com/\x1Falbum",
            "https://example.com/\x7Falbum",
            "https://example.com/\u{200B}album",
            "https://example.com/\u{202E}album",
            "https://example.com/\u{2066}album",
        ] as $texto) {
            self::assertSame(
                [],
                ReconhecedorLigacoesComentarios::reconhecer($texto),
                bin2hex($texto),
            );
        }
    }

    #[Test]
    public function rejeita_texto_com_codificacao_utf8_invalida(): void
    {
        self::assertSame(
            [],
            ReconhecedorLigacoesComentarios::reconhecer(
                "https://example.com/\xFF",
            ),
        );
    }

    #[Test]
    public function rejeita_enderecos_ambiguos_ou_malformados(): void
    {
        foreach ([
            'https://example.com\@outro.example',
            'https://example.com/%',
            'https://example.com/%2',
            'https://example.com/%GG',
            'https://www..example.com',
            'https://example.com:65536',
            'https://utilizador@example.com',
            'https://utilizador:senha@example.com',
        ] as $texto) {
            self::assertSame(
                [],
                ReconhecedorLigacoesComentarios::reconhecer($texto),
                $texto,
            );
        }
    }

    #[Test]
    public function rejeita_enderecos_numericos_invalidos_no_navegador(): void
    {
        foreach ([
            'https://999.999.999.999/',
            'https://example.123/',
            'http://256.256.256.256/',
        ] as $texto) {
            self::assertSame(
                [],
                ReconhecedorLigacoesComentarios::reconhecer($texto),
                $texto,
            );
        }
    }

    #[Test]
    public function nao_reconhece_fragmentos_de_protocolos_nao_permitidos(): void
    {
        foreach ([
            'javascript:https://example.com',
            'javascript:(https://example.com)',
            'ftp://www.example.com',
            'ftp://example.com/(https://example.org)',
            'data:text/html,https://example.com',
            'mailto:nome@www.example.com',
        ] as $texto) {
            self::assertSame(
                [],
                ReconhecedorLigacoesComentarios::reconhecer($texto),
                $texto,
            );
        }
    }

    #[Test]
    public function preserva_enderecos_validos_com_formatos_distintos(): void
    {
        foreach ([
            'HTTPS://EXAMPLE.COM/album',
            'https://example.com:443/album',
            'https://example.com/?email=nome@dominio.pt',
            'https://example.com/rock%27n%27roll',
            'https://example.com/album_(ao_vivo)',
            'https://192.0.2.1/album',
            'https://[2001:db8::1]/album',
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
    public function preserva_ligacoes_entre_delimitadores_exteriores(): void
    {
        $url = 'https://example.com/album_(ao_vivo)';

        foreach ([
            ['('.$url.').', 1],
            ['['.$url.']', 1],
            ['{'.$url.'}', 1],
            ['«'.$url.'»', 1],
            ['“'.$url.'”', 1],
            ['🤘 '.$url.'!', 2],
        ] as [$texto, $inicio]) {
            self::assertSame([
                [
                    'inicio' => $inicio,
                    'comprimento' => mb_strlen($url, 'UTF-8'),
                    'url' => $url,
                ],
            ], ReconhecedorLigacoesComentarios::reconhecer($texto));
        }
    }
}
