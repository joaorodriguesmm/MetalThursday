<?php

declare(strict_types=1);

namespace Tests\Feature\Models\Interacoes;

use App\Enumeracoes\Interacoes\TipoReacaoComentario;
use App\Models\Autenticacao\Utilizador;
use App\Models\Interacoes\Gosto;
use App\Models\MetalThursday\MetalThursday;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

final class TipoReacaoGostoTest extends TestCase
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
    public function converte_e_persiste_o_tipo_de_reacao(): void
    {
        self::assertSame(
            TipoReacaoComentario::Gosto,
            (new Gosto)->tipo_reacao,
        );

        $autor = Utilizador::factory()->create();
        $utilizador = Utilizador::factory()->create();
        $publicacao = MetalThursday::factory()->comAutor($autor)->create();

        $comentario = $publicacao->comentarios()->create([
            'utilizador_id' => $autor->id,
            'conteudo' => 'Comentário para testar o modelo de reações.',
            'comentario_pai_id' => null,
        ]);

        $gosto = $comentario->gostos()->create([
            'utilizador_id' => $utilizador->id,
        ]);

        self::assertSame(TipoReacaoComentario::Gosto, $gosto->tipo_reacao);

        foreach (TipoReacaoComentario::cases() as $tipo) {
            $gosto->update(['tipo_reacao' => $tipo]);

            self::assertSame($tipo, $gosto->refresh()->tipo_reacao);

            $this->assertDatabaseHas('gostos', [
                'id' => $gosto->id,
                'tipo_reacao' => $tipo->value,
            ]);
        }

        $this->assertDatabaseCount('gostos', 1);
    }
}
