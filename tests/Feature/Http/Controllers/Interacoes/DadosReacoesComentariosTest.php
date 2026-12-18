<?php

declare(strict_types=1);

namespace Tests\Feature\Http\Controllers\Interacoes;

use App\Models\Autenticacao\Utilizador;
use App\Models\Interacoes\Comentario;
use App\Models\MetalThursday\MetalThursday;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

final class DadosReacoesComentariosTest extends TestCase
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

    /**
     * @return array{Comentario, Comentario}
     */
    private function criarConversa(Utilizador $autor): array
    {
        $publicacao = MetalThursday::factory()->create();

        $pai = $publicacao->comentarios()->create([
            'utilizador_id' => $autor->id,
            'conteudo' => 'Comentário principal.',
            'comentario_pai_id' => null,
        ]);

        $resposta = $publicacao->comentarios()->create([
            'utilizador_id' => $autor->id,
            'conteudo' => 'Resposta ao comentário.',
            'comentario_pai_id' => $pai->id,
        ]);

        return [$pai, $resposta];
    }

    #[Test]
    public function serializa_reacoes_das_respostas_e_dos_comentarios_editados(): void
    {
        $autor = Utilizador::factory()->create();
        $outro = Utilizador::factory()->create();

        [$pai, $resposta] = $this->criarConversa($autor);

        $resposta->gostos()->createMany([
            ['utilizador_id' => $autor->id, 'tipo_reacao' => 'nao_gosto'],
            ['utilizador_id' => $outro->id, 'tipo_reacao' => 'metal'],
        ]);

        $this->actingAs($autor, 'sessao')
            ->getJson(route('comentarios.respostas.indice', $pai))
            ->assertOk()
            ->assertJsonPath('respostas.0.comentario.tipo_reacao', 'nao_gosto')
            ->assertJsonPath('respostas.0.comentario.numero_reacoes', 2)
            ->assertJsonPath('respostas.0.comentario.numero_reacoes_positivas', 1)
            ->assertJsonPath('respostas.0.comentario.contagens_reacoes.metal', 1);

        $this->patchJson(route('comentarios.atualizar', $resposta), [
            'conteudo' => 'Resposta atualizada.',
        ])
            ->assertOk()
            ->assertJsonPath('comentario.tipo_reacao', 'nao_gosto')
            ->assertJsonPath('comentario.numero_reacoes', 2)
            ->assertJsonPath('comentario.numero_reacoes_positivas', 1)
            ->assertJsonPath('comentario.contagens_reacoes.nao_gosto', 1);
    }

    #[Test]
    public function nao_expoe_reacoes_de_comentario_eliminado(): void
    {
        $autor = Utilizador::factory()->create();
        [$pai] = $this->criarConversa($autor);

        $pai->gostos()->create([
            'utilizador_id' => $autor->id,
            'tipo_reacao' => 'metal',
        ]);

        $this->actingAs($autor, 'sessao')
            ->deleteJson(route('comentarios.eliminar', $pai))
            ->assertOk()
            ->assertJsonPath('modo_eliminacao', 'marcador')
            ->assertJsonPath('comentario.conteudo_eliminado', true)
            ->assertJsonStructure(['comentario' => ['tipo_reacao']])
            ->assertJsonPath('comentario.tipo_reacao', null)
            ->assertJsonPath('comentario.numero_reacoes', 0)
            ->assertJsonPath('comentario.numero_reacoes_positivas', 0)
            ->assertJsonPath('comentario.contagens_reacoes', [
                'gosto' => 0,
                'adoro' => 0,
                'metal' => 0,
                'excelente' => 0,
                'divertido' => 0,
                'surpresa' => 0,
                'nao_gosto' => 0,
            ]);
    }
}
