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
 * Valida a estrutura e as restrições de integridade das conversas.
 */
final class TabelaConversasTest extends TestCase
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
            Schema::hasColumns('conversas', [
                'id',
                'tipo',
                'chave',
                'nome',
                'utilizador_inferior_id',
                'utilizador_superior_id',
                'ultima_versao',
                'ultima_atividade_em',
                'created_at',
                'updated_at',
            ]),
        );
    }

    #[Test]
    public function cria_a_conversa_geral_predefinida(): void
    {
        $this->assertDatabaseHas('conversas', [
            'tipo' => 'coletiva',
            'chave' => 'geral',
            'nome' => 'Geral',
            'utilizador_inferior_id' => null,
            'utilizador_superior_id' => null,
            'ultima_versao' => 0,
            'ultima_atividade_em' => null,
        ]);

        self::assertSame(
            1,
            DB::table('conversas')->count(),
        );
    }

    #[Test]
    public function permite_criar_conversa_privada_valida(): void
    {
        $dados = $this->dadosConversaPrivada();

        DB::table('conversas')->insert($dados);

        $this->assertDatabaseHas('conversas', [
            ...$dados,
            'ultima_versao' => 0,
            'ultima_atividade_em' => null,
        ]);
    }

    #[Test]
    public function impede_duplicar_a_conversa_geral(): void
    {
        $this->expectException(
            UniqueConstraintViolationException::class,
        );

        DB::table('conversas')->insert([
            'tipo' => 'coletiva',
            'chave' => 'geral',
            'nome' => 'Geral',
        ]);
    }

    #[Test]
    public function impede_duplicar_uma_conversa_privada(): void
    {
        $dados = $this->dadosConversaPrivada();

        DB::table('conversas')->insert($dados);

        $this->expectException(
            UniqueConstraintViolationException::class,
        );

        DB::table('conversas')->insert($dados);
    }

    #[Test]
    public function permite_conversas_privadas_com_membros_distintos(): void
    {
        $dados = $this->dadosConversaPrivada();

        DB::table('conversas')->insert($dados);

        $terceiro = Utilizador::factory()->create();

        $inferior = min(
            $dados['utilizador_inferior_id'],
            $terceiro->id,
        );

        $superior = max(
            $dados['utilizador_inferior_id'],
            $terceiro->id,
        );

        DB::table('conversas')->insert([
            'tipo' => 'privada',
            'chave' => "privada:{$inferior}:{$superior}",
            'nome' => null,
            'utilizador_inferior_id' => $inferior,
            'utilizador_superior_id' => $superior,
        ]);

        self::assertSame(
            2,
            DB::table('conversas')
                ->where('tipo', 'privada')
                ->count(),
        );
    }

    #[Test]
    #[DataProvider('casosInvalidosConversaPrivada')]
    public function rejeita_conversa_privada_invalida(
        string $caso,
    ): void {
        $dados = $this->dadosConversaPrivada();

        $inferior = $dados['utilizador_inferior_id'];
        $superior = $dados['utilizador_superior_id'];

        $alteracoes = match ($caso) {
            'tipo' => [
                'tipo' => 'invalido',
            ],
            'nome' => [
                'nome' => 'Nome indevido',
            ],
            'inferior_nulo' => [
                'utilizador_inferior_id' => null,
            ],
            'superior_nulo' => [
                'utilizador_superior_id' => null,
            ],
            'mesmo_utilizador' => [
                'chave' => "privada:{$inferior}:{$inferior}",
                'utilizador_superior_id' => $inferior,
            ],
            'ordem_invertida' => [
                'chave' => "privada:{$superior}:{$inferior}",
                'utilizador_inferior_id' => $superior,
                'utilizador_superior_id' => $inferior,
            ],
            'chave_invalida' => [
                'chave' => 'privada:invalida',
            ],
            'utilizador_inexistente' => [
                'chave' => 'privada:'.$inferior.':'.PHP_INT_MAX,
                'utilizador_superior_id' => PHP_INT_MAX,
            ],
        };

        $this->expectException(QueryException::class);

        DB::table('conversas')->insert(
            array_replace($dados, $alteracoes),
        );
    }

    /**
     * @return array<string, array{string}>
     */
    public static function casosInvalidosConversaPrivada(): array
    {
        return [
            'tipo inválido' => ['tipo'],
            'nome indevido' => ['nome'],
            'primeiro participante nulo' => ['inferior_nulo'],
            'segundo participante nulo' => ['superior_nulo'],
            'mesmo participante' => ['mesmo_utilizador'],
            'participantes invertidos' => ['ordem_invertida'],
            'chave inválida' => ['chave_invalida'],
            'utilizador inexistente' => ['utilizador_inexistente'],
        ];
    }

    /**
     * @param  array<string, string|null>  $alteracoes
     */
    #[Test]
    #[DataProvider('alteracoesInvalidasConversaGeral')]
    public function rejeita_alteracao_invalida_da_conversa_geral(
        array $alteracoes,
    ): void {
        $this->expectException(QueryException::class);

        DB::table('conversas')
            ->where('chave', 'geral')
            ->update($alteracoes);
    }

    /**
     * @return array<string, array{array<string, string|null>}>
     */
    public static function alteracoesInvalidasConversaGeral(): array
    {
        return [
            'nome nulo' => [
                ['nome' => null],
            ],
            'nome vazio' => [
                ['nome' => '   '],
            ],
            'chave inválida' => [
                ['chave' => 'outra'],
            ],
            'tipo inválido' => [
                ['tipo' => 'invalido'],
            ],
        ];
    }

    #[Test]
    public function impede_associar_participantes_privados_a_conversa_geral(): void
    {
        $utilizador = Utilizador::factory()->create();

        $this->expectException(QueryException::class);

        DB::table('conversas')
            ->where('chave', 'geral')
            ->update([
                'utilizador_inferior_id' => $utilizador->id,
            ]);
    }

    #[Test]
    public function impede_eliminar_utilizador_com_conversa_privada(): void
    {
        $dados = $this->dadosConversaPrivada();

        DB::table('conversas')->insert($dados);

        $this->expectException(QueryException::class);

        DB::table('utilizadores')
            ->where('id', $dados['utilizador_inferior_id'])
            ->delete();
    }

    /**
     * @return array{
     *     tipo: string,
     *     chave: string,
     *     nome: null,
     *     utilizador_inferior_id: int,
     *     utilizador_superior_id: int
     * }
     */
    private function dadosConversaPrivada(): array
    {
        $primeiro = Utilizador::factory()->create();
        $segundo = Utilizador::factory()->create();

        $inferior = min($primeiro->id, $segundo->id);
        $superior = max($primeiro->id, $segundo->id);

        return [
            'tipo' => 'privada',
            'chave' => "privada:{$inferior}:{$superior}",
            'nome' => null,
            'utilizador_inferior_id' => $inferior,
            'utilizador_superior_id' => $superior,
        ];
    }
}
