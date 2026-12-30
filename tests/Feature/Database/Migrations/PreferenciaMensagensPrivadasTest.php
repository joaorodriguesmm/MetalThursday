<?php

declare(strict_types=1);

namespace Tests\Feature\Database\Migrations;

use App\Models\Autenticacao\Utilizador;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Valida a preferência de privacidade na própria base de dados.
 */
final class PreferenciaMensagensPrivadasTest extends TestCase
{
    use RefreshDatabase;

    protected function beforeRefreshingDatabase(): void
    {
        self::assertTrue(app()->environment('testing'));

        self::assertSame(
            'metalthursday_testes',
            DB::connection()->getDatabaseName(),
        );

        self::assertSame(
            'metalthursday_testes',
            DB::selectOne('SELECT DATABASE() AS nome')->nome,
        );
    }

    #[Test]
    public function possui_a_preferencia_e_permite_mensagens_por_predefinicao(): void
    {
        self::assertTrue(
            Schema::hasColumn('utilizadores', 'permitir_mensagens_privadas'),
        );

        $utilizador = Utilizador::factory()->create();

        $this->assertDatabaseHas('utilizadores', [
            'id' => $utilizador->id,
            'permitir_mensagens_privadas' => true,
        ]);
    }

    #[Test]
    public function permite_desativar_e_reativar_a_preferencia_individualmente(): void
    {
        $primeiro = Utilizador::factory()->create();
        $segundo = Utilizador::factory()->create();

        DB::table('utilizadores')
            ->where('id', $primeiro->id)
            ->update(['permitir_mensagens_privadas' => false]);

        $this->assertDatabaseHas('utilizadores', [
            'id' => $primeiro->id,
            'permitir_mensagens_privadas' => false,
        ]);

        $this->assertDatabaseHas('utilizadores', [
            'id' => $segundo->id,
            'permitir_mensagens_privadas' => true,
        ]);

        DB::table('utilizadores')
            ->where('id', $primeiro->id)
            ->update(['permitir_mensagens_privadas' => true]);

        $this->assertDatabaseHas('utilizadores', [
            'id' => $primeiro->id,
            'permitir_mensagens_privadas' => true,
        ]);
    }

    #[Test]
    public function rejeita_valor_de_preferencia_invalido(): void
    {
        $utilizador = Utilizador::factory()->create();

        $this->expectException(QueryException::class);

        DB::table('utilizadores')
            ->where('id', $utilizador->id)
            ->update(['permitir_mensagens_privadas' => 2]);
    }

    #[Test]
    public function rejeita_preferencia_nula(): void
    {
        $utilizador = Utilizador::factory()->create();

        $this->expectException(QueryException::class);

        DB::table('utilizadores')
            ->where('id', $utilizador->id)
            ->update(['permitir_mensagens_privadas' => null]);
    }
}
