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

final class ControladorReacoesComentariosTest extends TestCase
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

    private function criarComentario(Utilizador $autor): Comentario
    {
        return MetalThursday::factory()->create()->comentarios()->create([
            'utilizador_id' => $autor->id,
            'conteudo' => 'Comentário para testar reações.',
            'comentario_pai_id' => null,
        ]);
    }

    #[Test]
    public function define_altera_e_remove_reacao_de_forma_idempotente(): void
    {
        Notification::fake();

        $autor = Utilizador::factory()->create();
        $utilizador = Utilizador::factory()->create();
        $comentario = $this->criarComentario($autor);
        $url = route('gostos.alternar', $comentario);

        $this->actingAs($utilizador, 'sessao');

        foreach (['metal', 'metal', 'adoro', 'nao_gosto'] as $tipo) {
            $this->postJson($url, ['reacao_desejada' => $tipo])
                ->assertOk()
                ->assertJsonPath('tipo_reacao', $tipo);

            $this->assertDatabaseHas('gostos', [
                'comentario_id' => $comentario->id,
                'utilizador_id' => $utilizador->id,
                'tipo_reacao' => $tipo,
            ]);

            $this->assertDatabaseCount('gostos', 1);
        }

        foreach ([1, 2] as $tentativa) {
            $this->postJson($url, ['reacao_desejada' => 'nenhuma'])
                ->assertOk()
                ->assertJsonStructure(['tipo_reacao'])
                ->assertJsonPath('tipo_reacao', null);

            $this->assertDatabaseCount('gostos', 0);
        }

        Notification::assertCount(1);
    }

    #[Test]
    public function reacao_negativa_nao_gera_notificacao(): void
    {
        Notification::fake();

        $autor = Utilizador::factory()->create();
        $utilizador = Utilizador::factory()->create();
        $comentario = $this->criarComentario($autor);

        $this->actingAs($utilizador, 'sessao')
            ->postJson(route('gostos.alternar', $comentario), [
                'reacao_desejada' => 'nao_gosto',
            ])
            ->assertOk()
            ->assertJsonPath('tipo_reacao', 'nao_gosto');

        $this->assertDatabaseHas('gostos', [
            'comentario_id' => $comentario->id,
            'utilizador_id' => $utilizador->id,
            'tipo_reacao' => 'nao_gosto',
        ]);

        Notification::assertNothingSent();
    }

    #[Test]
    public function rejeita_reacoes_invalidas_sem_alterar_dados(): void
    {
        Notification::fake();

        $autor = Utilizador::factory()->create();
        $utilizador = Utilizador::factory()->create();
        $comentario = $this->criarComentario($autor);

        $comentario->gostos()->create([
            'utilizador_id' => $utilizador->id,
            'tipo_reacao' => 'metal',
        ]);

        $url = route('gostos.alternar', $comentario);
        $this->actingAs($utilizador, 'sessao');

        foreach ([null, '', true, 1, [], 'invalida', 'METAL', '🤘'] as $valor) {
            $this->postJson($url, ['reacao_desejada' => $valor])
                ->assertUnprocessable()
                ->assertJsonValidationErrors('reacao_desejada');
        }

        $this->postJson($url, [
            'reacao_desejada' => 'metal',
            'estado_desejado' => true,
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('reacao_desejada');

        $this->assertDatabaseHas('gostos', [
            'comentario_id' => $comentario->id,
            'utilizador_id' => $utilizador->id,
            'tipo_reacao' => 'metal',
        ]);

        $this->assertDatabaseCount('gostos', 1);

        Notification::assertNothingSent();
    }
}
