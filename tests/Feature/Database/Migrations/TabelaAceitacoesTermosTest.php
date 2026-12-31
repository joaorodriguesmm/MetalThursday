<?php

declare(strict_types=1);

namespace Tests\Feature\Database\Migrations;

use App\Models\Autenticacao\Utilizador;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Valida a persistência do histórico de aceitação dos termos.
 */
final class TabelaAceitacoesTermosTest extends TestCase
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
            Schema::hasColumns('aceitacoes_termos', [
                'id',
                'utilizador_id',
                'versao_termos',
                'versao_normas',
                'idade_minima_confirmada',
                'aceite_em',
            ]),
        );
    }

    #[Test]
    public function nao_atribui_uma_aceitacao_automaticamente(): void
    {
        $utilizador = Utilizador::factory()->create();

        $this->assertDatabaseMissing('aceitacoes_termos', [
            'utilizador_id' => $utilizador->id,
        ]);
    }

    #[Test]
    public function impede_duplicar_as_mesmas_versoes_para_o_utilizador(): void
    {
        $dados = $this->dadosAceitacao();

        DB::table('aceitacoes_termos')->insert($dados);

        $this->expectException(UniqueConstraintViolationException::class);

        DB::table('aceitacoes_termos')->insert($dados);
    }

    #[Test]
    public function conserva_as_aceitacoes_de_versoes_anteriores(): void
    {
        $dados = $this->dadosAceitacao();

        DB::table('aceitacoes_termos')->insert([
            $dados,
            array_replace($dados, ['versao_termos' => '2.0']),
            array_replace($dados, ['versao_normas' => '2.0']),
        ]);

        self::assertSame(
            3,
            DB::table('aceitacoes_termos')
                ->where('utilizador_id', $dados['utilizador_id'])
                ->count(),
        );
    }

    #[Test]
    public function permite_aceitacoes_independentes_de_utilizadores_distintos(): void
    {
        $primeira = $this->dadosAceitacao();
        $segunda = $this->dadosAceitacao();

        DB::table('aceitacoes_termos')->insert([
            $primeira,
            $segunda,
        ]);

        $this->assertDatabaseHas('aceitacoes_termos', $primeira);
        $this->assertDatabaseHas('aceitacoes_termos', $segunda);
    }

    /**
     * @return array{utilizador_id: int, versao_termos: string, versao_normas: string, idade_minima_confirmada: int, aceite_em: string}
     */
    private function dadosAceitacao(): array
    {
        $utilizador = Utilizador::factory()->create();

        return [
            'utilizador_id' => $utilizador->id,
            'versao_termos' => '1.0',
            'versao_normas' => '1.0',
            'idade_minima_confirmada' => 13,
            'aceite_em' => '2026-12-31 08:30:00',
        ];
    }
}
