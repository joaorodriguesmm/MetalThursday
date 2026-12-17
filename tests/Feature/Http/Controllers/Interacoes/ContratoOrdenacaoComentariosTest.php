<?php

declare(strict_types=1);

namespace Tests\Feature\Http\Controllers\Interacoes;

use App\Models\Autenticacao\Utilizador;
use App\Models\MetalThursday\MetalThursday;
use App\Models\MetalThursday\SeccaoMetalThursday;
use DOMDocument;
use DOMXPath;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

final class ContratoOrdenacaoComentariosTest extends TestCase
{
    use RefreshDatabase;

    protected function beforeRefreshingDatabase(): void
    {
        self::assertTrue(app()->environment('testing'));
        self::assertSame('metalthursday_testes', DB::connection()->getDatabaseName());
        self::assertSame('metalthursday_testes', DB::selectOne('SELECT DATABASE() AS nome')->nome);
    }

    public static function contextos(): array
    {
        return [
            'listagem geral' => [false, false],
            'listagem seccao' => [false, true],
            'detalhes geral' => [true, false],
            'detalhes seccao' => [true, true],
        ];
    }

    #[Test]
    #[DataProvider('contextos')]
    public function disponibiliza_o_contrato_de_ordenacao(
        bool $detalhes,
        bool $seccao,
    ): void {
        $this->withoutVite();

        $utilizador = Utilizador::factory()->create();

        $publicacao = MetalThursday::factory()
            ->comAutor($utilizador)
            ->create();

        $musica = SeccaoMetalThursday::factory()
            ->paraMetalThursday($publicacao)
            ->comDetalhes()
            ->create();

        $comentavel = $seccao ? $musica : $publicacao;

        $comentario = $comentavel->comentarios()->create([
            'utilizador_id' => $utilizador->id,
            'conteudo' => 'Comentario de ensaio da ordenacao.',
            'comentario_pai_id' => null,
        ]);

        $identificador = $seccao
            ? "comentarios-seccao-{$musica->id}"
            : "comentarios-metal-thursday-{$publicacao->id}";

        $enderecoComentarios = route('comentarios.indice', [
            'tipoComentavel' => $seccao
                ? 'seccao-metal-thursday'
                : 'metal-thursday',
            'identificadorComentavel' => $comentavel->id,
        ]);

        $enderecoPagina = $detalhes
            ? route('metal-thursday.detalhes', $publicacao)
            : route('inicio', ['vista' => 'completa']);

        $resposta = $this->actingAs($utilizador, 'sessao')
            ->get($enderecoPagina)
            ->assertOk();

        $html = $resposta->getContent();

        self::assertIsString($html);

        $documento = new DOMDocument;

        self::assertTrue($documento->loadHTML(
            $html,
            LIBXML_NOERROR | LIBXML_NOWARNING | LIBXML_NONET,
        ));

        $xpath = new DOMXPath($documento);

        $contentor = "//*[@id=\"{$identificador}\"]";

        $alternador = "//button[@aria-controls=\"{$identificador}\"]";

        self::assertSame(1.0, $xpath->evaluate("count({$contentor})"));
        self::assertSame(1.0, $xpath->evaluate("count({$alternador})"));

        self::assertSame(
            $detalhes ? 1.0 : 0.0,
            $xpath->evaluate(
                "count({$contentor}//article[@id=\"comentario-{$comentario->id}\"])",
            ),
            'O carregamento inicial dos comentarios deve ser preservado.',
        );

        self::assertSame(
            $detalhes ? 'true' : 'false',
            $xpath->evaluate(
                "string({$contentor}/@data-comentarios-carregados)",
            ),
        );

        self::assertSame(
            'alternar-seccao',
            $xpath->evaluate(
                "string({$alternador}/@data-acao-comentarios)",
            ),
        );

        self::assertSame(
            $enderecoComentarios,
            $xpath->evaluate(
                "string({$alternador}/@data-endereco-comentarios)",
            ),
        );
    }
}
