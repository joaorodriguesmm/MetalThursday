<?php

declare(strict_types=1);

namespace Tests\Feature\Models\Interacoes;

use App\Models\Autenticacao\Utilizador;
use App\Models\MetalThursday\MetalThursday;
use App\Models\Musica\Lancamento;
use App\Models\Musica\Musica;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Valida a integridade referencial e a unicidade da lista pessoal.
 *
 * @since 2.0.0
 */
final class IntegridadeOuvirMaisTardeTest extends TestCase
{
    use RefreshDatabase;

    private const TABELA = 'conteudos_ouvir_mais_tarde';

    protected function beforeRefreshingDatabase(): void
    {
        self::assertTrue(app()->environment('testing'));

        self::assertSame(
            'metalthursday_testes',
            DB::selectOne('SELECT DATABASE() AS nome')->nome,
        );
    }

    /** @return array<string, array{string}> */
    public static function tiposConteudo(): array
    {
        return [
            'MetalThursday' => ['metal_thursday_id'],
            'Lançamento' => ['lancamento_id'],
            'Música' => ['musica_id'],
        ];
    }

    #[Test]
    #[DataProvider('tiposConteudo')]
    public function permite_guardar_conteudo_por_utilizadores_distintos(
        string $campo,
    ): void {
        $primeiro = Utilizador::factory()->create();
        $segundo = Utilizador::factory()->create();

        $identificador = $this->criarConteudo($campo);

        foreach ([$primeiro, $segundo] as $utilizador) {
            DB::table(self::TABELA)->insert([
                'utilizador_id' => $utilizador->id,
                $campo => $identificador,
            ]);
        }

        self::assertSame(
            2,
            DB::table(self::TABELA)
                ->where($campo, $identificador)
                ->count(),
        );
    }

    #[Test]
    #[DataProvider('tiposConteudo')]
    public function rejeita_conteudo_duplicado(
        string $campo,
    ): void {
        $utilizador = Utilizador::factory()->create();

        $dados = [
            'utilizador_id' => $utilizador->id,
            $campo => $this->criarConteudo($campo),
        ];

        DB::table(self::TABELA)->insert($dados);

        $this->expectException(QueryException::class);

        DB::table(self::TABELA)->insert($dados);
    }

    #[Test]
    #[DataProvider('tiposConteudo')]
    public function rejeita_conteudo_inexistente(
        string $campo,
    ): void {
        $utilizador = Utilizador::factory()->create();

        $this->expectException(QueryException::class);

        DB::table(self::TABELA)->insert([
            'utilizador_id' => $utilizador->id,
            $campo => PHP_INT_MAX,
        ]);
    }

    #[Test]
    public function rejeita_utilizador_inexistente(): void
    {
        $musica = Musica::factory()->create();

        $this->expectException(QueryException::class);

        DB::table(self::TABELA)->insert([
            'utilizador_id' => PHP_INT_MAX,
            'musica_id' => $musica->id,
        ]);
    }

    #[Test]
    public function rejeita_registo_sem_conteudo(): void
    {
        $utilizador = Utilizador::factory()->create();

        $this->expectException(QueryException::class);

        DB::table(self::TABELA)->insert([
            'utilizador_id' => $utilizador->id,
        ]);
    }

    /** @return array<string, array{list<string>}> */
    public static function combinacoesInvalidas(): array
    {
        return [
            'MetalThursday e lançamento' => [
                ['metal_thursday_id', 'lancamento_id'],
            ],
            'MetalThursday e música' => [
                ['metal_thursday_id', 'musica_id'],
            ],
            'Lançamento e música' => [
                ['lancamento_id', 'musica_id'],
            ],
            'Todos os tipos' => [
                ['metal_thursday_id', 'lancamento_id', 'musica_id'],
            ],
        ];
    }

    /** @param list<string> $campos */
    #[Test]
    #[DataProvider('combinacoesInvalidas')]
    public function rejeita_varios_conteudos_no_mesmo_registo(
        array $campos,
    ): void {
        $utilizador = Utilizador::factory()->create();

        $dados = ['utilizador_id' => $utilizador->id];

        foreach ($campos as $campo) {
            $dados[$campo] = $this->criarConteudo($campo);
        }

        $this->expectException(QueryException::class);

        DB::table(self::TABELA)->insert($dados);
    }

    #[Test]
    public function permite_guardar_conteudos_de_tipos_distintos(): void
    {
        $utilizador = Utilizador::factory()->create();

        foreach ([
            'metal_thursday_id',
            'lancamento_id',
            'musica_id',
        ] as $campo) {
            DB::table(self::TABELA)->insert([
                'utilizador_id' => $utilizador->id,
                $campo => $this->criarConteudo($campo),
            ]);
        }

        self::assertSame(
            3,
            DB::table(self::TABELA)
                ->where('utilizador_id', $utilizador->id)
                ->count(),
        );
    }

    #[Test]
    public function preserva_guardado_apos_eliminacao_logica(): void
    {
        $utilizador = Utilizador::factory()->create();
        $musica = Musica::factory()->create();

        DB::table(self::TABELA)->insert([
            'utilizador_id' => $utilizador->id,
            'musica_id' => $musica->id,
        ]);

        $musica->deleteOrFail();

        self::assertSame(
            1,
            DB::table(self::TABELA)
                ->where('musica_id', $musica->id)
                ->count(),
        );
    }

    #[Test]
    public function elimina_guardado_apos_eliminacao_fisica_da_musica(): void
    {
        $utilizador = Utilizador::factory()->create();
        $musica = Musica::factory()->create();

        DB::table(self::TABELA)->insert([
            'utilizador_id' => $utilizador->id,
            'musica_id' => $musica->id,
        ]);

        $musica->forceDelete();

        self::assertSame(
            0,
            DB::table(self::TABELA)
                ->where('musica_id', $musica->id)
                ->count(),
        );
    }

    /** @return array<string, array{string}> */
    public static function restantesTiposConteudo(): array
    {
        return [
            'MetalThursday' => ['metal_thursday_id'],
            'Lançamento' => ['lancamento_id'],
        ];
    }

    #[Test]
    #[DataProvider('restantesTiposConteudo')]
    public function protege_guardados_perante_eliminacao_do_conteudo(
        string $campo,
    ): void {
        $utilizador = Utilizador::factory()->create();

        $conteudo = match ($campo) {
            'metal_thursday_id' => MetalThursday::factory()->create(),
            'lancamento_id' => Lancamento::factory()->create(),
        };

        DB::table(self::TABELA)->insert([
            'utilizador_id' => $utilizador->id,
            $campo => $conteudo->id,
        ]);

        $conteudo->deleteOrFail();

        self::assertSame(
            1,
            DB::table(self::TABELA)
                ->where($campo, $conteudo->id)
                ->count(),
        );

        $conteudo->restore();

        self::assertSame(
            1,
            DB::table(self::TABELA)
                ->where($campo, $conteudo->id)
                ->count(),
        );

        $conteudo->forceDelete();

        self::assertSame(
            0,
            DB::table(self::TABELA)
                ->where($campo, $conteudo->id)
                ->count(),
        );
    }

    #[Test]
    public function elimina_apenas_guardados_do_utilizador_eliminado(): void
    {
        $primeiro = Utilizador::factory()->create();
        $segundo = Utilizador::factory()->create();

        $musica = Musica::factory()->create();
        $lancamento = Lancamento::factory()->create();
        $metalThursday = MetalThursday::factory()->create();

        foreach ([$primeiro, $segundo] as $utilizador) {
            foreach ([
                'musica_id' => $musica->id,
                'lancamento_id' => $lancamento->id,
                'metal_thursday_id' => $metalThursday->id,
            ] as $campo => $identificador) {
                DB::table(self::TABELA)->insert([
                    'utilizador_id' => $utilizador->id,
                    $campo => $identificador,
                ]);
            }
        }

        self::assertSame(6, DB::table(self::TABELA)->count());

        DB::table('utilizadores')
            ->where('id', $primeiro->id)
            ->delete();

        self::assertSame(
            0,
            DB::table(self::TABELA)
                ->where('utilizador_id', $primeiro->id)
                ->count(),
        );

        self::assertSame(
            3,
            DB::table(self::TABELA)
                ->where('utilizador_id', $segundo->id)
                ->count(),
        );

        $this->assertDatabaseHas('musicas', [
            'id' => $musica->id,
        ]);

        $this->assertDatabaseHas('lancamentos', [
            'id' => $lancamento->id,
        ]);

        $this->assertDatabaseHas('metal_thursdays', [
            'id' => $metalThursday->id,
        ]);
    }

    #[Test]
    public function rejeita_atualizacao_que_remove_todos_os_conteudos(): void
    {
        $utilizador = Utilizador::factory()->create();
        $musica = Musica::factory()->create();

        $identificador = DB::table(self::TABELA)->insertGetId([
            'utilizador_id' => $utilizador->id,
            'musica_id' => $musica->id,
        ]);

        try {
            DB::table(self::TABELA)
                ->where('id', $identificador)
                ->update(['musica_id' => null]);

            self::fail('A atualização deveria ter sido rejeitada.');
        } catch (QueryException $erro) {
            self::assertSame(
                '23000',
                (string) $erro->getCode(),
            );
        }

        $this->assertDatabaseHas(self::TABELA, [
            'id' => $identificador,
            'utilizador_id' => $utilizador->id,
            'musica_id' => $musica->id,
        ]);
    }

    #[Test]
    public function rejeita_atualizacao_que_adiciona_segundo_conteudo(): void
    {
        $utilizador = Utilizador::factory()->create();
        $musica = Musica::factory()->create();
        $lancamento = Lancamento::factory()->create();

        $identificador = DB::table(self::TABELA)->insertGetId([
            'utilizador_id' => $utilizador->id,
            'musica_id' => $musica->id,
        ]);

        try {
            DB::table(self::TABELA)
                ->where('id', $identificador)
                ->update(['lancamento_id' => $lancamento->id]);

            self::fail('A atualização deveria ter sido rejeitada.');
        } catch (QueryException $erro) {
            self::assertSame(
                '23000',
                (string) $erro->getCode(),
            );
        }

        $this->assertDatabaseHas(self::TABELA, [
            'id' => $identificador,
            'utilizador_id' => $utilizador->id,
            'musica_id' => $musica->id,
            'lancamento_id' => null,
        ]);
    }

    private function criarConteudo(string $campo): int
    {
        return match ($campo) {
            'metal_thursday_id' => MetalThursday::factory()->create()->id,
            'lancamento_id' => Lancamento::factory()->create()->id,
            'musica_id' => Musica::factory()->create()->id,
        };
    }

    public function test_regras_referenciais_compativeis_com_check(): void
    {
        $restricoes = DB::select(<<<'SQL'
            SELECT
                k.COLUMN_NAME AS coluna,
                r.UPDATE_RULE AS regra_atualizacao,
                r.DELETE_RULE AS regra_eliminacao
            FROM information_schema.REFERENTIAL_CONSTRAINTS AS r
            INNER JOIN information_schema.KEY_COLUMN_USAGE AS k
                ON k.CONSTRAINT_SCHEMA = r.CONSTRAINT_SCHEMA
                AND k.CONSTRAINT_NAME = r.CONSTRAINT_NAME
                AND k.TABLE_NAME = r.TABLE_NAME
            WHERE r.CONSTRAINT_SCHEMA = DATABASE()
                AND r.TABLE_NAME = 'conteudos_ouvir_mais_tarde'
            ORDER BY k.COLUMN_NAME
            SQL);

        self::assertCount(4, $restricoes);

        $regras = [];

        foreach ($restricoes as $restricao) {
            $regras[$restricao->coluna] = [
                $restricao->regra_atualizacao,
                $restricao->regra_eliminacao,
            ];
        }

        self::assertSame([
            'lancamento_id' => ['RESTRICT', 'CASCADE'],
            'metal_thursday_id' => ['RESTRICT', 'CASCADE'],
            'musica_id' => ['RESTRICT', 'CASCADE'],
            'utilizador_id' => ['CASCADE', 'CASCADE'],
        ], $regras);

        $check = DB::selectOne(<<<'SQL'
            SELECT COUNT(*) AS quantidade
            FROM information_schema.TABLE_CONSTRAINTS
            WHERE CONSTRAINT_SCHEMA = DATABASE()
                AND TABLE_NAME = 'conteudos_ouvir_mais_tarde'
                AND CONSTRAINT_NAME = 'ouvir_mais_tarde_conteudo_unico_check'
                AND CONSTRAINT_TYPE = 'CHECK'
            SQL);

        self::assertSame(1, (int) $check->quantidade);
    }
}
