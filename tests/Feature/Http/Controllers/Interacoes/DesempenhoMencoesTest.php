<?php

declare(strict_types=1);

namespace Tests\Feature\Http\Controllers\Interacoes;

use App\Models\Autenticacao\Utilizador;
use App\Models\Interacoes\Comentario;
use App\Models\MetalThursday\MetalThursday;
use App\Models\MetalThursday\SeccaoMetalThursday;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

final class DesempenhoMencoesTest extends TestCase
{
    use RefreshDatabase;

    protected function beforeRefreshingDatabase(): void
    {
        self::assertTrue(app()->environment('testing'));
        self::assertSame('metalthursday_testes', DB::connection()->getDatabaseName());
        self::assertSame('metalthursday_testes', DB::selectOne('SELECT DATABASE() AS nome')->nome);
    }

    #[Test]
    public function carrega_mencoes_em_lote_nas_paginas_de_comentarios_e_respostas(): void
    {
        $autor = Utilizador::factory()->create();
        $destinatario = Utilizador::factory()->create(['nome' => 'Álvaro']);
        $publicacao = MetalThursday::factory()->comAutor($autor)->create();
        $pai = $this->criarComentario($publicacao, $autor, $destinatario);

        for ($indice = 0; $indice < 20; $indice++) {
            $this->criarComentario($publicacao, $autor, $destinatario);
        }

        for ($indice = 0; $indice < 21; $indice++) {
            $this->criarComentario($publicacao, $autor, $destinatario, $pai);
        }

        $this->actingAs($autor, 'sessao');
        $destaque = 'data-mencao-utilizador="'.$destinatario->id.'"';

        foreach ([1 => 20, 2 => 1] as $pagina => $total) {
            DB::enableQueryLog();
            DB::flushQueryLog();

            try {
                $resposta = $this->getJson(route('comentarios.indice', [
                    'tipoComentavel' => 'metal-thursday',
                    'identificadorComentavel' => $publicacao->id,
                    'pagina' => $pagina,
                ]))->assertOk();

                $html = $resposta->json('comentarios_html');
                self::assertIsString($html);
                self::assertSame($total, substr_count($html, $destaque));
                self::assertCount(1, $this->consultasMencoes());

                DB::flushQueryLog();

                $resposta = $this->getJson(route('comentarios.respostas.indice', [
                    'comentario' => $pai->id,
                    'pagina' => $pagina,
                ]))->assertOk()->assertJsonCount($total, 'respostas');

                foreach ($resposta->json('respostas') as $dados) {
                    self::assertStringContainsString($destaque, $dados['comentario_html']);
                }

                self::assertCount(1, $this->consultasMencoes());
            } finally {
                DB::disableQueryLog();
                DB::flushQueryLog();
            }
        }
    }

    #[Test]
    public function vista_simplificada_nao_consulta_mencoes_e_vista_completa_carrega_em_lote(): void
    {
        $this->withoutVite();
        $autor = Utilizador::factory()->create();
        $destinatario = Utilizador::factory()->create(['nome' => 'Álvaro']);
        $publicacao = MetalThursday::factory()->comAutor($autor)->create();

        for ($ordem = 1; $ordem <= 5; $ordem++) {
            $seccao = SeccaoMetalThursday::factory()->paraMetalThursday($publicacao)
                ->naOrdem($ordem)->create(['descricao' => '@Álvaro']);

            DB::table('mencoes_seccoes')->insert([
                'seccao_metal_thursday_id' => $seccao->id,
                'utilizador_id' => $destinatario->id,
                'ocorrencias' => $this->ocorrencias(),
            ]);
        }

        $this->actingAs($autor, 'sessao');

        DB::enableQueryLog();
        DB::flushQueryLog();

        try {
            $this->get(route('inicio', ['vista' => 'simplificada']))
                ->assertOk()->assertDontSeeHtml('data-mencao-utilizador=');

            self::assertCount(0, $this->consultasMencoes());

            DB::flushQueryLog();

            $resposta = $this->get(route('inicio', ['vista' => 'completa']))->assertOk();
            self::assertSame(5, substr_count($resposta->getContent(), 'data-mencao-utilizador="'.$destinatario->id.'"'));
            self::assertCount(1, $this->consultasMencoes());
        } finally {
            DB::disableQueryLog();
            DB::flushQueryLog();
        }
    }

    private function criarComentario(
        MetalThursday $publicacao,
        Utilizador $autor,
        Utilizador $destinatario,
        ?Comentario $pai = null,
    ): Comentario {
        $comentario = $publicacao->comentarios()->create([
            'utilizador_id' => $autor->id,
            'conteudo' => '@Álvaro',
            'comentario_pai_id' => $pai?->id,
        ]);

        DB::table('mencoes_comentarios')->insert([
            'comentario_id' => $comentario->id,
            'utilizador_id' => $destinatario->id,
            'ocorrencias' => $this->ocorrencias(),
        ]);

        return $comentario;
    }

    private function ocorrencias(): string
    {
        return json_encode([['inicio' => 0, 'comprimento' => 7, 'texto' => '@Álvaro']], JSON_THROW_ON_ERROR);
    }

    private function consultasMencoes(): array
    {
        return array_values(array_filter(DB::getQueryLog(), static function (array $consulta): bool {
            $sql = strtolower($consulta['query']);

            return str_contains($sql, 'mencoes_comentarios') || str_contains($sql, 'mencoes_seccoes');
        }));
    }
}
