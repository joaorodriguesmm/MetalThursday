<?php

declare(strict_types=1);

namespace Tests\Feature\Database\Migrations;

use App\Enumeracoes\PapelUtilizador;
use App\Models\Autenticacao\Utilizador;
use App\Models\Chat\Conversa;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

final class ParticipacaoGeralMembrosExistentesTest extends TestCase
{
    use DatabaseMigrations;

    protected function beforeRefreshingDatabase(): void
    {
        self::assertTrue(app()->environment('testing'));
        self::assertSame('mariadb', DB::getDefaultConnection());
        self::assertSame('metalthursday_testes', DB::connection()->getDatabaseName());
    }

    #[Test]
    public function migracao_inicializa_membros_existentes_verificados(): void
    {
        $responsavel = Utilizador::factory()->comPapel(PapelUtilizador::SuperAdministrador)->create();
        $membro = Utilizador::factory()->create();
        $suspenso = Utilizador::factory()->suspensoPor($responsavel)->create();
        $naoVerificado = Utilizador::factory()->naoVerificado()->create();

        $geral = Conversa::query()->where('chave', 'geral')->firstOrFail();

        $migracao = require database_path('migrations/2026_12_29_150100_criar_tabela_participantes_conversas.php');

        self::assertInstanceOf(Migration::class, $migracao);

        $migracao->down();
        $migracao->up();

        foreach ([$responsavel, $membro, $suspenso] as $utilizador) {
            $this->assertDatabaseHas('participantes_conversas', [
                'conversa_id' => $geral->id,
                'utilizador_id' => $utilizador->id,
                'ultima_sequencia_lida' => 0,
                'silenciada' => false,
                'arquivada_em' => null,
            ]);
        }

        $this->assertDatabaseMissing('participantes_conversas', [
            'conversa_id' => $geral->id,
            'utilizador_id' => $naoVerificado->id,
        ]);

        $this->assertDatabaseCount('participantes_conversas', 3);
    }
}
