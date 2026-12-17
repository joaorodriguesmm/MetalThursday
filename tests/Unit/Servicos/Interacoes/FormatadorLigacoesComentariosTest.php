<?php

declare(strict_types=1);

namespace Tests\Unit\Servicos\Interacoes;

use App\Servicos\Interacoes\FormatadorMencoes;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class FormatadorLigacoesComentariosTest extends TestCase
{
    #[Test]
    public function apresenta_ligacoes_clicaveis_com_atributos_seguros(): void
    {
        $texto = 'Ouve https://example.com/album.';

        $html = FormatadorMencoes::renderizar(
            $texto,
            [],
            [],
            true,
        )->toHtml();

        self::assertStringContainsString('href="https://example.com/album"', $html);
        self::assertStringContainsString('target="_blank"', $html);
        self::assertStringContainsString('rel="noopener noreferrer ugc"', $html);
        self::assertStringContainsString('>https://example.com/album</a>.', $html);
        self::assertSame($texto, strip_tags($html));
    }

    #[Test]
    public function escapa_enderecos_e_conteudo_html(): void
    {
        $texto = '<script>alert(1)</script> https://example.com/?a=1&b=2';

        $html = FormatadorMencoes::renderizar(
            $texto,
            [],
            [],
            true,
        )->toHtml();

        self::assertStringContainsString('&lt;script&gt;', $html);
        self::assertStringNotContainsString('<script>', $html);
        self::assertStringContainsString('href="https://example.com/?a=1&amp;b=2"', $html);
        self::assertSame(
            $texto,
            html_entity_decode(strip_tags($html), ENT_QUOTES, 'UTF-8'),
        );
    }

    #[Test]
    public function apresenta_ligacoes_e_mencoes_sem_alterar_o_texto(): void
    {
        $texto = "🤘 @Álvaro\nwww.example.com";

        $html = FormatadorMencoes::renderizar(
            $texto,
            [
                [
                    'utilizador_id' => 7,
                    'inicio' => 2,
                    'comprimento' => 7,
                ],
            ],
            [7 => '/utilizadores/7/perfil'],
            true,
        )->toHtml();

        self::assertStringContainsString('href="/utilizadores/7/perfil"', $html);
        self::assertStringContainsString('href="https://www.example.com"', $html);
        self::assertSame(2, substr_count($html, '<a '));
        self::assertSame($texto, strip_tags($html));
    }

    #[Test]
    public function nao_reconhece_ligacoes_por_predefinicao(): void
    {
        $texto = "https://example.com\nwww.example.org";

        self::assertSame(
            nl2br(e($texto)),
            FormatadorMencoes::renderizar($texto, [])->toHtml(),
        );
    }

    #[Test]
    public function preserva_mencoes_que_se_sobrepoem_a_ligacoes(): void
    {
        $texto = 'https://example.com/@Nome';

        $html = FormatadorMencoes::renderizar(
            $texto,
            [
                [
                    'utilizador_id' => 7,
                    'inicio' => mb_strlen('https://example.com/', 'UTF-8'),
                    'comprimento' => 5,
                ],
            ],
            [7 => '/utilizadores/7/perfil'],
            true,
        )->toHtml();

        self::assertStringContainsString('href="/utilizadores/7/perfil"', $html);
        self::assertStringNotContainsString('href="https://', $html);
        self::assertSame(1, substr_count($html, '<a '));
        self::assertSame($texto, strip_tags($html));
    }

    #[Test]
    public function mantem_protocolos_nao_permitidos_como_texto(): void
    {
        $texto = 'javascript:alert(1) ftp://example.com nome@www.example.com';

        self::assertSame(
            nl2br(e($texto)),
            FormatadorMencoes::renderizar($texto, [], [], true)->toHtml(),
        );
    }
}
