<?php

declare(strict_types=1);

namespace Tests\Feature\Http\Controllers\Interacoes;

use App\Models\Autenticacao\Utilizador;
use App\Models\Interacoes\Comentario;
use App\Models\MetalThursday\MetalThursday;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

final class ResumoReacoesComentariosTest extends TestCase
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

    private function criarComentario(): Comentario
    {
        $autor = Utilizador::factory()->create();

        return MetalThursday::factory()->create()->comentarios()->create([
            'utilizador_id' => $autor->id,
            'conteudo' => 'Comentário com várias reações.',
            'comentario_pai_id' => null,
        ]);
    }

    #[Test]
    public function devolve_contadores_por_tipo_sem_listar_utilizadores(): void
    {
        Notification::fake();

        $comentario = $this->criarComentario();
        $utilizador = Utilizador::factory()->create();
        $outro = Utilizador::factory()->create();
        $terceiro = Utilizador::factory()->create();

        $comentario->gostos()->createMany([
            ['utilizador_id' => $utilizador->id, 'tipo_reacao' => 'gosto'],
            ['utilizador_id' => $outro->id, 'tipo_reacao' => 'metal'],
            ['utilizador_id' => $terceiro->id, 'tipo_reacao' => 'nao_gosto'],
        ]);

        $consultas = [];

        DB::listen(
            static function (QueryExecuted $consulta) use (&$consultas): void {
                $consultas[] = mb_strtolower($consulta->sql);
            },
        );

        $this->actingAs($utilizador, 'sessao')
            ->postJson(route('gostos.alternar', $comentario), [
                'reacao_desejada' => 'metal',
            ])
            ->assertOk()
            ->assertJsonPath('tipo_reacao', 'metal')
            ->assertJsonPath('numero_reacoes', 3)
            ->assertJsonPath('numero_reacoes_positivas', 2)
            ->assertJsonPath('contagens_reacoes', [
                'gosto' => 0,
                'adoro' => 0,
                'metal' => 2,
                'excelente' => 0,
                'divertido' => 0,
                'surpresa' => 0,
                'nao_gosto' => 1,
            ])
            ->assertJsonMissingPath('conteudo_indicador_html');

        self::assertCount(1, array_filter(
            $consultas,
            static fn (string $sql): bool => str_contains($sql, 'gostos')
                && str_contains($sql, 'count(*)')
                && str_contains($sql, 'group by'),
        ));

        self::assertSame([], array_values(array_filter(
            $consultas,
            static fn (string $sql): bool => str_contains($sql, 'gostos')
                && str_contains($sql, 'join')
                && str_contains($sql, 'utilizadores'),
        )));

        Notification::assertNothingSent();
    }

    #[Test]
    public function lista_utilizadores_por_reacao_preservando_homonimos(): void
    {
        $comentario = $this->criarComentario();

        $primeiro = Utilizador::factory()->create(['nome' => 'Nome repetido']);
        $segundo = Utilizador::factory()->create(['nome' => 'Nome repetido']);
        $terceiro = Utilizador::factory()->create(['nome' => 'Utilizador negativo']);

        $comentario->gostos()->createMany([
            ['utilizador_id' => $primeiro->id, 'tipo_reacao' => 'metal'],
            ['utilizador_id' => $segundo->id, 'tipo_reacao' => 'metal'],
            ['utilizador_id' => $terceiro->id, 'tipo_reacao' => 'nao_gosto'],
        ]);

        $consultas = [];

        DB::listen(
            static function (QueryExecuted $consulta) use (&$consultas): void {
                $consultas[] = mb_strtolower($consulta->sql);
            },
        );

        $this->actingAs($primeiro, 'sessao')
            ->getJson(route('comentarios.utilizadores-gosto', $comentario))
            ->assertOk()
            ->assertJsonPath('utilizadores_por_reacao', [
                'gosto' => [],
                'adoro' => [],
                'metal' => ['Nome repetido', 'Nome repetido'],
                'excelente' => [],
                'divertido' => [],
                'surpresa' => [],
                'nao_gosto' => ['Utilizador negativo'],
            ]);

        self::assertCount(1, array_filter(
            $consultas,
            static fn (string $sql): bool => str_contains($sql, 'gostos'),
        ));
    }
}
