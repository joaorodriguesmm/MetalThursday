<?php

declare(strict_types=1);

namespace Tests\Feature\Http\Controllers\Interacoes;

use App\Enumeracoes\Interacoes\TipoReacao;
use App\Models\Autenticacao\Utilizador;
use App\Models\MetalThursday\MetalThursday;
use App\Models\MetalThursday\SeccaoMetalThursday;
use DOMDocument;
use DOMXPath;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

final class InterfaceReacoesConteudosTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function apresenta_reacoes_independentes_na_listagem_e_nos_detalhes(): void
    {
        self::assertSame(
            'metalthursday_testes',
            DB::connection()->getDatabaseName(),
        );

        $utilizador = Utilizador::factory()->create();
        $metalThursday = MetalThursday::factory()->create();

        $seccao = SeccaoMetalThursday::factory()
            ->paraMetalThursday($metalThursday)
            ->comDetalhes()
            ->create();

        $seccaoTextual = SeccaoMetalThursday::factory()
            ->paraMetalThursday($metalThursday)
            ->naOrdem(2)
            ->create();

        $metalThursday->reacoes()->create([
            'utilizador_id' => $utilizador->id,
            'tipo_reacao' => TipoReacao::Metal,
        ]);

        $seccao->reacoes()->create([
            'utilizador_id' => $utilizador->id,
            'tipo_reacao' => TipoReacao::Adoro,
        ]);

        $this->actingAs($utilizador, 'sessao');

        foreach ([
            route('inicio', ['vista' => 'completa']),
            route('metal-thursday.detalhes', $metalThursday),
        ] as $endereco) {
            $resposta = $this->get($endereco)->assertOk();

            $html = $resposta->getContent();

            self::assertIsString($html);

            $documento = new DOMDocument;

            self::assertTrue(
                $documento->loadHTML(
                    $html,
                    LIBXML_NOERROR | LIBXML_NOWARNING,
                ),
            );

            $xpath = new DOMXPath($documento);

            self::assertSame(
                0.0,
                $xpath->evaluate(
                    "count(//div[@data-reacoes-conteudo and @data-tipo-reagivel='seccao-metal-thursday' and @data-identificador-reagivel='{$seccaoTextual->id}'])",
                ),
            );

            foreach ([
                ['metal-thursday', $metalThursday->id, 'metal'],
                ['seccao-metal-thursday', $seccao->id, 'adoro'],
            ] as [$tipo, $identificador, $reacao]) {
                $grupo = "//div[@data-reacoes-conteudo and @data-tipo-reagivel='{$tipo}' and @data-identificador-reagivel='{$identificador}']";

                self::assertSame(1.0, $xpath->evaluate("count({$grupo})"));

                self::assertSame(
                    $reacao,
                    $xpath->evaluate("string({$grupo}/@data-tipo-reacao-atual)"),
                );

                self::assertSame(
                    7.0,
                    $xpath->evaluate("count({$grupo}//button[@data-reacao])"),
                );

                self::assertSame(
                    1.0,
                    $xpath->evaluate("count({$grupo}//button[@data-reacao='{$reacao}' and @aria-pressed='true'])"),
                );

                self::assertSame(
                    1.0,
                    $xpath->evaluate("count({$grupo}//button[@data-abrir-utilizadores-reacoes and not(@hidden)])"),
                );
            }
        }
    }
}
