<?php

declare(strict_types=1);

namespace Tests\Feature\Database\Migrations;

use App\Enumeracoes\Interacoes\TipoReacaoComentario;
use App\Models\Autenticacao\Utilizador;
use App\Models\MetalThursday\MetalThursday;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

final class TiposReacaoComentarioTest extends TestCase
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
    public function aceita_apenas_os_tipos_de_reacao_aprovados(): void
    {
        self::assertTrue(Schema::hasColumn('gostos', 'tipo_reacao'));

        $autor = Utilizador::factory()->create();
        $utilizador = Utilizador::factory()->create();
        $publicacao = MetalThursday::factory()->comAutor($autor)->create();

        $comentario = $publicacao->comentarios()->create([
            'utilizador_id' => $autor->id,
            'conteudo' => 'Comentário para testar reações.',
            'comentario_pai_id' => null,
        ]);

        $identificador = DB::table('gostos')->insertGetId([
            'utilizador_id' => $utilizador->id,
            'comentario_id' => $comentario->id,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $consulta = DB::table('gostos')->where('id', $identificador);

        self::assertSame('gosto', $consulta->value('tipo_reacao'));

        foreach (TipoReacaoComentario::cases() as $tipo) {
            $consulta->update(['tipo_reacao' => $tipo->value]);

            self::assertSame($tipo->value, $consulta->value('tipo_reacao'));
        }

        $this->expectException(QueryException::class);

        $consulta->update(['tipo_reacao' => 'invalida']);
    }
}
