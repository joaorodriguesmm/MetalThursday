<?php

declare(strict_types=1);

namespace Tests\Feature\Models\Interacoes;

use App\Enumeracoes\Interacoes\TipoReacaoComentario;
use App\Models\Autenticacao\Utilizador;
use App\Models\Interacoes\Comentario;
use App\Models\MetalThursday\MetalThursday;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

final class ApresentacaoReacoesComentarioTest extends TestCase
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
    public function prepara_reacoes_sem_consultas_individuais_por_comentario(): void
    {
        self::assertTrue(method_exists(Comentario::class, 'obterContagensReacoes'));

        $autor = Utilizador::factory()->create();
        $utilizador = Utilizador::factory()->create();
        $outro = Utilizador::factory()->create();
        $terceiro = Utilizador::factory()->create();
        $publicacao = MetalThursday::factory()->create();

        $primeiro = $publicacao->comentarios()->create([
            'utilizador_id' => $autor->id,
            'conteudo' => 'Comentário com reações.',
            'comentario_pai_id' => null,
        ]);

        $segundo = $publicacao->comentarios()->create([
            'utilizador_id' => $autor->id,
            'conteudo' => 'Comentário sem reações.',
            'comentario_pai_id' => null,
        ]);

        $primeiro->gostos()->createMany([
            ['utilizador_id' => $utilizador->id, 'tipo_reacao' => 'metal'],
            ['utilizador_id' => $outro->id, 'tipo_reacao' => 'metal'],
            ['utilizador_id' => $terceiro->id, 'tipo_reacao' => 'nao_gosto'],
        ]);

        $consultas = [];

        DB::listen(
            static function (QueryExecuted $consulta) use (&$consultas): void {
                $consultas[] = mb_strtolower($consulta->sql);
            },
        );

        $comentarios = Comentario::query()
            ->whereKey([$primeiro->id, $segundo->id])
            ->comDadosApresentacao($utilizador->id)
            ->get()
            ->keyBy('id');

        $comReacoes = $comentarios->get($primeiro->id);
        $semReacoes = $comentarios->get($segundo->id);

        self::assertInstanceOf(Comentario::class, $comReacoes);
        self::assertInstanceOf(Comentario::class, $semReacoes);

        self::assertSame([
            'gosto' => 0,
            'adoro' => 0,
            'metal' => 2,
            'excelente' => 0,
            'divertido' => 0,
            'surpresa' => 0,
            'nao_gosto' => 1,
        ], $comReacoes->obterContagensReacoes());

        self::assertSame(2, $comReacoes->quantidade_reacoes_positivas);
        self::assertSame(
            TipoReacaoComentario::Metal,
            $comReacoes->tipo_reacao_utilizador_autenticado,
        );

        self::assertSame(0, array_sum($semReacoes->obterContagensReacoes()));
        self::assertSame(0, $semReacoes->quantidade_reacoes_positivas);
        self::assertNull($semReacoes->tipo_reacao_utilizador_autenticado);

        self::assertCount(1, array_filter(
            $consultas,
            static fn (string $sql): bool => str_contains($sql, 'gostos'),
        ));
    }
}
