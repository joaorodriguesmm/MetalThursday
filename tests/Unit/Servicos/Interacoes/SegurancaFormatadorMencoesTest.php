<?php

declare(strict_types=1);

namespace Tests\Unit\Servicos\Interacoes;

use App\Servicos\Interacoes\FormatadorMencoes;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class SegurancaFormatadorMencoesTest extends TestCase
{
    #[Test]
    public function metadados_com_tipos_invalidos_degradam_integralmente_para_texto_simples(): void
    {
        $texto = '@Nome e @Outro <img>';
        $valida = ['utilizador_id' => 7, 'inicio' => 0, 'comprimento' => 5];
        $segunda = ['utilizador_id' => 8, 'inicio' => 8, 'comprimento' => 6];

        foreach ([
            [$valida, array_replace($segunda, ['utilizador_id' => '8" onmouseover="alert(1)'])],
            [$valida, array_replace($segunda, ['utilizador_id' => '8'])],
            [$valida, array_replace($segunda, ['inicio' => '8'])],
            [$valida, array_replace($segunda, ['comprimento' => 6.0])],
            [$valida, array_replace($segunda, ['utilizador_id' => true])],
            [$valida, ['utilizador_id' => 8]],
            [$valida, null],
            [$valida, 'inválido'],
            [1 => $valida],
        ] as $mencoes) {
            $html = FormatadorMencoes::renderizar($texto, $mencoes, [7 => '/utilizadores/7/perfil'])->toHtml();
            self::assertSame('@Nome e @Outro &lt;img&gt;', $html);
        }
    }

    #[Test]
    public function enderecos_de_tipos_invalidos_nao_criam_ligacoes(): void
    {
        $mencoes = [['utilizador_id' => 7, 'inicio' => 0, 'comprimento' => 6]];

        foreach ([true, 123, ['/utilizadores/7/perfil'], new \stdClass, null] as $endereco) {
            $html = FormatadorMencoes::renderizar('@<img>', $mencoes, [7 => $endereco])->toHtml();
            self::assertSame('<span class="fw-semibold mencao-utilizador" data-mencao-utilizador="7">@&lt;img&gt;</span>', $html);
        }
    }

    #[Test]
    public function rotulo_com_html_e_atributos_permanece_texto_dentro_de_ligacao_valida(): void
    {
        $texto = '@<img src=x onerror="alert(1)">';
        $html = FormatadorMencoes::renderizar($texto, [
            ['utilizador_id' => 7, 'inicio' => 0, 'comprimento' => mb_strlen($texto, 'UTF-8')],
        ], [7 => '/utilizadores/7/perfil'])->toHtml();

        self::assertStringContainsString('href="/utilizadores/7/perfil"', $html);
        self::assertStringNotContainsString('<img', $html);
        self::assertStringContainsString('&lt;img src=x onerror=&quot;alert(1)&quot;&gt;', $html);
        self::assertSame($texto, html_entity_decode(strip_tags($html), ENT_QUOTES, 'UTF-8'));
    }
}
