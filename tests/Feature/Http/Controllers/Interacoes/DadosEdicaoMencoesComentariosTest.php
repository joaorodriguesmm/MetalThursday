<?php

declare(strict_types=1);

namespace Tests\Feature\Http\Controllers\Interacoes;

use App\Models\Autenticacao\Utilizador;
use App\Models\Interacoes\Comentario;
use App\Models\MetalThursday\MetalThursday;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

final class DadosEdicaoMencoesComentariosTest extends TestCase
{
    use RefreshDatabase;

    protected function beforeRefreshingDatabase(): void
    {
        self::assertTrue(app()->environment('testing'));
        self::assertSame('metalthursday_testes', DB::connection()->getDatabaseName());
        self::assertSame('metalthursday_testes', DB::selectOne('SELECT DATABASE() AS nome')->nome);
    }

    #[Test]
    public function devolve_mencoes_ordenadas_na_criacao_listagem_e_edicao(): void
    {
        Notification::fake();
        $autor = Utilizador::factory()->create();
        $primeiro = Utilizador::factory()->create(['nome' => 'Álvaro']);
        $segundo = Utilizador::factory()->create(['nome' => 'Álvaro']);
        $publicacao = MetalThursday::factory()->create();
        $parametros = ['tipoComentavel' => 'metal-thursday', 'identificadorComentavel' => $publicacao->id];
        $mencoes = [
            ['utilizador_id' => $segundo->id, 'inicio' => 2, 'comprimento' => 7],
            ['utilizador_id' => $primeiro->id, 'inicio' => 12, 'comprimento' => 7],
        ];
        $this->actingAs($autor, 'sessao')->postJson(route('comentarios.guardar', $parametros), [
            'conteudo' => '🤘 @Álvaro e @Álvaro',
            'mencoes' => array_reverse($mencoes),
        ])->assertCreated()->assertJsonPath('comentario.mencoes', $mencoes);

        $comentario = Comentario::query()->sole();
        $html = $this->getJson(route('comentarios.indice', $parametros))->assertOk()->json('comentarios_html');
        self::assertIsString($html);
        self::assertStringContainsString('data-mencoes-originais="'.e(json_encode($mencoes, JSON_THROW_ON_ERROR)).'"', $html);

        $this->patchJson(route('comentarios.atualizar', $comentario), [
            'conteudo' => '🤘 @Álvaro e @Álvaro',
            'mencoes' => [$mencoes[1]],
        ])->assertOk()->assertJsonPath('comentario.mencoes', [$mencoes[1]]);
    }

    #[Test]
    public function devolve_mencoes_das_respostas_e_oculta_as_dos_marcadores(): void
    {
        Notification::fake();
        $autor = Utilizador::factory()->create();
        $destinatario = Utilizador::factory()->create(['nome' => 'Álvaro']);
        $publicacao = MetalThursday::factory()->create();
        $dados = ['conteudo' => '@Álvaro', 'mencoes' => [
            ['utilizador_id' => $destinatario->id, 'inicio' => 0, 'comprimento' => 7],
        ]];
        $this->actingAs($autor, 'sessao')->postJson(route('comentarios.guardar', [
            'tipoComentavel' => 'metal-thursday', 'identificadorComentavel' => $publicacao->id,
        ]), $dados)->assertCreated();
        $pai = Comentario::query()->sole();
        $this->postJson(route('comentarios.respostas.guardar', $pai), $dados)
            ->assertCreated()->assertJsonPath('comentario.mencoes', $dados['mencoes']);
        $this->getJson(route('comentarios.respostas.indice', $pai))->assertOk()
            ->assertJsonPath('respostas.0.comentario.mencoes', $dados['mencoes']);
        $this->deleteJson(route('comentarios.eliminar', $pai))->assertOk()
            ->assertJsonPath('comentario.mencoes', []);
    }
}
