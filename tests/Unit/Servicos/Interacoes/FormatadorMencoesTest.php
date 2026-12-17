<?php

declare(strict_types=1);

namespace Tests\Unit\Servicos\Interacoes;

use App\Servicos\Interacoes\FormatadorMencoes;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class FormatadorMencoesTest extends TestCase
{
    #[Test]
    public function destaca_apenas_ocorrencias_persistidas_e_preserva_unicode(): void
    {
        $texto = '🤘 @Álvaro e @Álvaro, @Álvaro.';
        $html = FormatadorMencoes::renderizar($texto, [
            ['utilizador_id' => 12, 'inicio' => 12, 'comprimento' => 7],
            ['utilizador_id' => 7, 'inicio' => 2, 'comprimento' => 7],
        ])->toHtml();

        self::assertSame($texto, strip_tags($html));
        self::assertSame(2, substr_count($html, 'data-mencao-utilizador='));
        self::assertStringContainsString('data-mencao-utilizador="7">@Álvaro</span> e <span', $html);
        self::assertStringContainsString('data-mencao-utilizador="12">@Álvaro</span>, @Álvaro.', $html);
    }

    #[Test]
    public function escapa_texto_e_rotulos_e_preserva_quebras_de_linha(): void
    {
        $texto = "@<img>\n<script>alert(1)</script> & \"texto\"";
        $html = FormatadorMencoes::renderizar($texto, [
            ['utilizador_id' => 7, 'inicio' => 0, 'comprimento' => 6],
        ])->toHtml();

        self::assertStringContainsString('>@&lt;img&gt;</span><br />', $html);
        self::assertStringContainsString('&lt;script&gt;alert(1)&lt;/script&gt; &amp; &quot;texto&quot;', $html);
        self::assertStringNotContainsString('<img>', $html);
        self::assertStringNotContainsString('<script>', $html);
        self::assertSame($texto, html_entity_decode(strip_tags($html), ENT_QUOTES, 'UTF-8'));

        $html = FormatadorMencoes::renderizar('@<img>', [
            ['utilizador_id' => 7, 'inicio' => 0, 'comprimento' => 6],
        ], [7 => '/utilizadores/7/perfil'])->toHtml();

        self::assertStringContainsString('aria-label="@&lt;img&gt; (abre num novo separador)"', $html);
        self::assertStringContainsString('>@&lt;img&gt;</a>', $html);
        self::assertStringNotContainsString('<img>', $html);
    }

    #[Test]
    public function texto_sem_mencoes_mantem_o_formato_original(): void
    {
        $texto = "@Nome e nome@dominio.pt\n<texto>";
        self::assertSame(nl2br(e($texto)), FormatadorMencoes::renderizar($texto, [])->toHtml());
    }

    #[Test]
    public function dados_inconsistentes_nao_originam_associacoes_visuais(): void
    {
        $texto = '@Nome e @Outro';
        foreach ([
            [['utilizador_id' => 0, 'inicio' => 0, 'comprimento' => 5]],
            [['utilizador_id' => 7, 'inicio' => -1, 'comprimento' => 5]],
            [['utilizador_id' => 7, 'inicio' => 0, 'comprimento' => PHP_INT_MAX]],
            [['utilizador_id' => 7, 'inicio' => 99, 'comprimento' => 5]],
            [['utilizador_id' => 7, 'inicio' => 0, 'comprimento' => 3]],
            [['utilizador_id' => 7, 'inicio' => 1, 'comprimento' => 4]],
            [
                ['utilizador_id' => 7, 'inicio' => 0, 'comprimento' => 5],
                ['utilizador_id' => 8, 'inicio' => 0, 'comprimento' => 5],
            ],
        ] as $mencoes) {
            self::assertSame($texto, FormatadorMencoes::renderizar($texto, $mencoes)->toHtml());
        }
    }

    #[Test]
    public function nao_destaca_enderecos_de_email_ou_fragmentos_multilinha(): void
    {
        self::assertSame('nome@dominio.pt', FormatadorMencoes::renderizar('nome@dominio.pt', [
            ['utilizador_id' => 7, 'inicio' => 4, 'comprimento' => 11],
        ])->toHtml());

        $texto = "@Nome\nOutro";
        self::assertSame(nl2br(e($texto)), FormatadorMencoes::renderizar($texto, [
            ['utilizador_id' => 7, 'inicio' => 0, 'comprimento' => 11],
        ])->toHtml());
    }

    #[Test]
    public function liga_apenas_perfis_disponiveis_e_rejeita_enderecos_invalidos(): void
    {
        $mencoes = [
            ['utilizador_id' => 7, 'inicio' => 0, 'comprimento' => 5],
            ['utilizador_id' => 8, 'inicio' => 8, 'comprimento' => 5],
        ];
        $html = FormatadorMencoes::renderizar('@Nome e @Nome', $mencoes, [7 => '/utilizadores/7/perfil'])->toHtml();
        self::assertStringContainsString('target="_blank" rel="noopener noreferrer" aria-label="@Nome (abre num novo separador)" href="/utilizadores/7/perfil" data-mencao-utilizador="7">@Nome</a>', $html);
        self::assertStringContainsString('data-mencao-utilizador="8">@Nome</span>', $html);

        foreach (['javascript:alert(1)', '//exemplo.pt/utilizadores/7/perfil', '/utilizadores/8/perfil', '/utilizadores/7/perfil?x=1'] as $endereco) {
            $html = FormatadorMencoes::renderizar('@Nome e @Nome', $mencoes, [7 => $endereco])->toHtml();
            self::assertStringNotContainsString('href=', $html);
            self::assertStringNotContainsString('target=', $html);
            self::assertStringNotContainsString('aria-label=', $html);
            self::assertSame(2, substr_count($html, '<span '));
        }
    }
}
