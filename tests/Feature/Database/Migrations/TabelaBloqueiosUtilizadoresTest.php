<?php

declare(strict_types=1);

namespace Tests\Feature\Database\Migrations;

use App\Models\Autenticacao\Utilizador;
use Illuminate\Database\QueryException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Valida a integridade dos bloqueios das mensagens privadas.
 */
final class TabelaBloqueiosUtilizadoresTest extends TestCase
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
    public function possui_a_estrutura_necessaria(): void
    {
        self::assertTrue(
            Schema::hasColumns('bloqueios_utilizadores', [
                'id',
                'bloqueador_id',
                'bloqueado_id',
                'created_at',
                'updated_at',
            ]),
        );
    }

    #[Test]
    public function permite_criar_bloqueio_valido(): void
    {
        $dados = $this->dadosBloqueio();

        DB::table('bloqueios_utilizadores')->insert($dados);

        $this->assertDatabaseHas('bloqueios_utilizadores', $dados);
    }

    #[Test]
    public function impede_duplicar_bloqueio_do_mesmo_par(): void
    {
        $dados = $this->dadosBloqueio();

        DB::table('bloqueios_utilizadores')->insert($dados);

        $this->expectException(UniqueConstraintViolationException::class);

        DB::table('bloqueios_utilizadores')->insert($dados);
    }

    #[Test]
    public function permite_bloqueios_reciprocos_independentes(): void
    {
        $dados = $this->dadosBloqueio();

        $inverso = [
            'bloqueador_id' => $dados['bloqueado_id'],
            'bloqueado_id' => $dados['bloqueador_id'],
        ];

        DB::table('bloqueios_utilizadores')->insert([
            $dados,
            $inverso,
        ]);

        DB::table('bloqueios_utilizadores')
            ->where($dados)
            ->delete();

        $this->assertDatabaseMissing('bloqueios_utilizadores', $dados);
        $this->assertDatabaseHas('bloqueios_utilizadores', $inverso);
    }

    #[Test]
    public function permite_bloquear_varios_membros(): void
    {
        $dados = $this->dadosBloqueio();
        $terceiro = Utilizador::factory()->create();

        DB::table('bloqueios_utilizadores')->insert([
            $dados,
            [
                'bloqueador_id' => $dados['bloqueador_id'],
                'bloqueado_id' => $terceiro->id,
            ],
        ]);

        self::assertSame(
            2,
            DB::table('bloqueios_utilizadores')
                ->where('bloqueador_id', $dados['bloqueador_id'])
                ->count(),
        );
    }

    #[Test]
    public function impede_bloquear_o_proprio_utilizador(): void
    {
        $utilizador = Utilizador::factory()->create();

        $this->expectException(QueryException::class);

        DB::table('bloqueios_utilizadores')->insert([
            'bloqueador_id' => $utilizador->id,
            'bloqueado_id' => $utilizador->id,
        ]);
    }

    #[Test]
    #[DataProvider('camposUtilizadores')]
    public function rejeita_bloqueio_com_utilizador_inexistente(
        string $campo,
    ): void {
        $dados = $this->dadosBloqueio();

        $this->expectException(QueryException::class);

        DB::table('bloqueios_utilizadores')->insert(
            array_replace($dados, [$campo => PHP_INT_MAX]),
        );
    }

    #[Test]
    #[DataProvider('camposUtilizadores')]
    public function elimina_bloqueio_quando_utilizador_e_eliminado(
        string $campo,
    ): void {
        $dados = $this->dadosBloqueio();

        DB::table('bloqueios_utilizadores')->insert($dados);

        $outro = $campo === 'bloqueador_id'
            ? $dados['bloqueado_id']
            : $dados['bloqueador_id'];

        DB::table('utilizadores')
            ->where('id', $dados[$campo])
            ->delete();

        $this->assertDatabaseMissing('bloqueios_utilizadores', $dados);

        $this->assertDatabaseHas('utilizadores', [
            'id' => $outro,
        ]);
    }

    /**
     * @return array<string, array{string}>
     */
    public static function camposUtilizadores(): array
    {
        return [
            'bloqueador' => ['bloqueador_id'],
            'bloqueado' => ['bloqueado_id'],
        ];
    }

    /**
     * @return array{bloqueador_id: int, bloqueado_id: int}
     */
    private function dadosBloqueio(): array
    {
        $bloqueador = Utilizador::factory()->create();
        $bloqueado = Utilizador::factory()->create();

        return [
            'bloqueador_id' => $bloqueador->id,
            'bloqueado_id' => $bloqueado->id,
        ];
    }
}
