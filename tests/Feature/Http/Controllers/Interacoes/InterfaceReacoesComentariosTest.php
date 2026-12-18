<?php

declare(strict_types=1);

namespace Tests\Feature\Http\Controllers\Interacoes;

use App\Models\Autenticacao\Utilizador;
use App\Models\MetalThursday\MetalThursday;
use DOMDocument;
use DOMXPath;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

final class InterfaceReacoesComentariosTest extends TestCase
{
    use RefreshDatabase {
        refreshDatabase as private atualizarBaseDeDadosTestes;
    }

    public function refreshDatabase(): void
    {
        self::assertTrue(app()->environment('testing'));
        self::assertSame('mariadb', DB::getDefaultConnection());
        self::assertSame('metalthursday_testes', DB::connection()->getDatabaseName());

        $this->atualizarBaseDeDadosTestes();
    }

    #[Test]
    public function apresenta_reacoes_e_oculta_controlos_quando_necessario(): void
    {
        $autor = Utilizador::factory()->create();
        $utilizador = Utilizador::factory()->create();
        $outro = Utilizador::factory()->create();
        $publicacao = MetalThursday::factory()->create();

        $comentario = $publicacao->comentarios()->create([
            'utilizador_id' => $autor->id,
            'conteudo' => 'Comentário com reações.',
            'comentario_pai_id' => null,
        ]);

        $vazio = $publicacao->comentarios()->create([
            'utilizador_id' => $autor->id,
            'conteudo' => 'Comentário sem reações.',
            'comentario_pai_id' => null,
        ]);

        $eliminado = $publicacao->comentarios()->create([
            'utilizador_id' => $autor->id,
            'conteudo' => 'Comentário eliminado.',
            'comentario_pai_id' => null,
        ]);

        $eliminado->forceFill([
            'conteudo_eliminado_em' => now(),
        ])->saveOrFail();

        $comentario->gostos()->createMany([
            ['utilizador_id' => $utilizador->id, 'tipo_reacao' => 'metal'],
            ['utilizador_id' => $outro->id, 'tipo_reacao' => 'nao_gosto'],
        ]);

        $resposta = $this->actingAs($utilizador, 'sessao')
            ->getJson(route('comentarios.indice', [
                'tipoComentavel' => 'metal-thursday',
                'identificadorComentavel' => $publicacao->id,
            ]))
            ->assertOk();

        $html = $resposta->json('comentarios_html');

        self::assertIsString($html);

        $documento = new DOMDocument;

        self::assertTrue($documento->loadHTML(
            $html,
            LIBXML_NOERROR | LIBXML_NOWARNING | LIBXML_NONET,
        ));

        $xpath = new DOMXPath($documento);

        $grupo = "//*[@id='comentario-{$comentario->id}']//*[@data-reacoes-comentario]";
        $grupoVazio = "//*[@id='comentario-{$vazio->id}']//*[@data-reacoes-comentario]";
        $grupoEliminado = "//*[@id='comentario-{$eliminado->id}']//*[@data-reacoes-comentario]";

        self::assertSame(1.0, $xpath->evaluate("count({$grupo})"));
        self::assertSame('metal', $xpath->evaluate("string({$grupo}/@data-tipo-reacao-atual)"));

        $opcoes = "{$grupo}//button[@data-tipo-interacao='definir-reacao']";

        self::assertSame(7.0, $xpath->evaluate("count({$opcoes})"));
        self::assertSame(1.0, $xpath->evaluate("count({$opcoes}[@aria-pressed='true'])"));
        self::assertSame('metal', $xpath->evaluate(
            "string({$opcoes}[@aria-pressed='true']/@data-reacao)",
        ));

        self::assertSame('1', $xpath->evaluate(
            "string({$grupo}//*[@data-contagem-reacao='metal']//*[@data-valor-contagem-reacao])",
        ));

        self::assertSame(2.0, $xpath->evaluate(
            "count({$grupo}//*[@data-contagem-reacao][not(@hidden)])",
        ));

        self::assertSame(1.0, $xpath->evaluate(
            "count({$grupoVazio}//button[@data-abrir-utilizadores-reacoes][@hidden])",
        ));

        self::assertSame(0.0, $xpath->evaluate("count({$grupoEliminado})"));
    }
}
