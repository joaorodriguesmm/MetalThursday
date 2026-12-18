<?php

declare(strict_types=1);

namespace Tests\Feature\Database\Migrations;

use App\Models\Autenticacao\Utilizador;
use App\Models\MetalThursday\MetalThursday;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\Test;
use RuntimeException;
use Tests\TestCase;

final class MigracaoTiposReacaoComentarioTest extends TestCase
{
    use DatabaseMigrations {
        runDatabaseMigrations as private executarMigracoesTestes;
    }

    public function runDatabaseMigrations(): void
    {
        self::assertTrue(app()->environment('testing'));
        self::assertSame('mariadb', DB::getDefaultConnection());
        self::assertSame('metalthursday_testes', DB::connection()->getDatabaseName());

        $this->executarMigracoesTestes();
    }

    #[Test]
    public function preserva_gostos_existentes_e_impede_reversao_destrutiva(): void
    {
        $migracao = require database_path(
            'migrations/2026_12_18_150000_adicionar_tipo_reacao_aos_gostos.php',
        );

        self::assertInstanceOf(Migration::class, $migracao);

        if (! method_exists($migracao, 'up') || ! method_exists($migracao, 'down')) {
            self::fail('Métodos da migração indisponíveis.');
        }

        $autor = Utilizador::factory()->create();
        $utilizador = Utilizador::factory()->create();
        $publicacao = MetalThursday::factory()->comAutor($autor)->create();

        $comentario = $publicacao->comentarios()->create([
            'utilizador_id' => $autor->id,
            'conteudo' => 'Comentário com gosto anterior à migração.',
            'comentario_pai_id' => null,
        ]);

        $identificador = null;

        try {
            $migracao->down();

            self::assertFalse(Schema::hasColumn('gostos', 'tipo_reacao'));

            $identificador = DB::table('gostos')->insertGetId([
                'utilizador_id' => $utilizador->id,
                'comentario_id' => $comentario->id,
                'created_at' => now()->subDays(10),
                'updated_at' => now()->subDays(5),
            ]);

            $consulta = DB::table('gostos')->where('id', $identificador);
            $dadosOriginais = $consulta->first();

            $migracao->up();

            self::assertSame('gosto', $consulta->value('tipo_reacao'));
            self::assertEquals(
                $dadosOriginais,
                $consulta->first([
                    'id',
                    'utilizador_id',
                    'comentario_id',
                    'created_at',
                    'updated_at',
                ]),
            );

            $consulta->update(['tipo_reacao' => 'nao_gosto']);

            try {
                $migracao->down();

                self::fail('A reversão destrutiva deveria ter sido impedida.');
            } catch (RuntimeException $erro) {
                self::assertStringContainsString('sem perder', $erro->getMessage());
            }

            self::assertTrue(Schema::hasColumn('gostos', 'tipo_reacao'));
            self::assertSame('nao_gosto', $consulta->value('tipo_reacao'));
            $this->assertDatabaseCount('gostos', 1);
        } finally {
            if (! Schema::hasColumn('gostos', 'tipo_reacao')) {
                $migracao->up();
            }

            if ($identificador !== null) {
                DB::table('gostos')
                    ->where('id', $identificador)
                    ->update(['tipo_reacao' => 'gosto']);
            }
        }
    }
}
