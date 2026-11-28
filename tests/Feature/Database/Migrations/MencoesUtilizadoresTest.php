<?php

declare(strict_types=1);

namespace Tests\Feature\Database\Migrations;

use App\Models\Autenticacao\Utilizador;
use App\Models\MetalThursday\MetalThursday;
use App\Models\MetalThursday\SeccaoMetalThursday;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Valida a integridade relacional das menções de utilizadores.
 *
 * @since 2.0.0
 */
final class MencoesUtilizadoresTest extends TestCase
{
    use RefreshDatabase;

    protected function beforeRefreshingDatabase(): void
    {
        self::assertTrue(app()->environment('testing'));
        self::assertSame('metalthursday_testes', DB::connection()->getDatabaseName());
        self::assertSame('metalthursday_testes', DB::selectOne('SELECT DATABASE() AS nome')->nome);
    }

    #[Test]
    public function guarda_varias_ocorrencias_do_mesmo_destinatario_sem_alterar_o_conteudo(): void
    {
        $contexto = $this->criarContexto();
        $ocorrencias = '[{"inicio":0,"comprimento":5},{"inicio":8,"comprimento":5}]';

        DB::table('mencoes_comentarios')->insert([
            'comentario_id' => $contexto['comentario'],
            'utilizador_id' => $contexto['utilizador'],
            'ocorrencias' => $ocorrencias,
        ]);

        DB::table('mencoes_seccoes')->insert([
            'seccao_metal_thursday_id' => $contexto['seccao'],
            'utilizador_id' => $contexto['utilizador'],
            'ocorrencias' => $ocorrencias,
        ]);

        $this->assertDatabaseCount('mencoes_comentarios', 1);
        $this->assertDatabaseCount('mencoes_seccoes', 1);
        $this->assertDatabaseHas('mencoes_comentarios', [
            'comentario_id' => $contexto['comentario'],
            'utilizador_id' => $contexto['utilizador'],
            'removida_em' => null,
            'notificada_em' => null,
            'ocorrencias' => $ocorrencias,
        ]);
        $this->assertDatabaseHas('comentarios', [
            'id' => $contexto['comentario'],
            'conteudo' => '@Nome e @Nome',
        ]);
        $this->assertDatabaseHas('seccoes_metal_thursday', [
            'id' => $contexto['seccao'],
            'descricao' => '@Nome e @Nome',
        ]);
    }

    #[Test]
    public function preserva_o_historico_ao_remover_e_restaurar_uma_mencao(): void
    {
        $contexto = $this->criarContexto();
        $notificadaEm = '2026-11-26 10:00:00';
        $dados = [
            'comentario_id' => $contexto['comentario'],
            'utilizador_id' => $contexto['utilizador'],
        ];

        $id = DB::table('mencoes_comentarios')->insertGetId([
            ...$dados,
            'ocorrencias' => '[{"inicio":0,"comprimento":5}]',
            'notificada_em' => $notificadaEm,
        ]);

        $consulta = DB::table('mencoes_comentarios')->where('id', $id);
        $consulta->update(['ocorrencias' => '[]', 'removida_em' => now()]);
        $consulta->update([
            'ocorrencias' => '[{"inicio":8,"comprimento":5}]',
            'removida_em' => null,
        ]);

        $this->assertDatabaseCount('mencoes_comentarios', 1);
        $this->assertDatabaseHas('mencoes_comentarios', [
            ...$dados,
            'id' => $id,
            'notificada_em' => $notificadaEm,
            'removida_em' => null,
        ]);
    }

    #[Test]
    public function impede_duplicacao_do_destinatario_num_comentario(): void
    {
        $contexto = $this->criarContexto();
        $dados = [
            'comentario_id' => $contexto['comentario'],
            'utilizador_id' => $contexto['utilizador'],
            'ocorrencias' => '[{"inicio":0,"comprimento":5}]',
        ];
        DB::table('mencoes_comentarios')->insert($dados);

        $this->confirmarViolacao(1062, static fn () => DB::table('mencoes_comentarios')->insert($dados));
    }

    #[Test]
    public function impede_duplicacao_do_destinatario_numa_seccao(): void
    {
        $contexto = $this->criarContexto();
        $dados = [
            'seccao_metal_thursday_id' => $contexto['seccao'],
            'utilizador_id' => $contexto['utilizador'],
            'ocorrencias' => '[{"inicio":0,"comprimento":5}]',
        ];
        DB::table('mencoes_seccoes')->insert($dados);

        $this->confirmarViolacao(1062, static fn () => DB::table('mencoes_seccoes')->insert($dados));
    }

    #[Test]
    public function impede_mencoes_com_referencias_inexistentes(): void
    {
        $contexto = $this->criarContexto();
        foreach ([
            'mencoes_comentarios' => ['comentario_id', $contexto['comentario']],
            'mencoes_seccoes' => ['seccao_metal_thursday_id', $contexto['seccao']],
        ] as $tabela => [$coluna, $id]) {
            $this->confirmarViolacao(1452, static fn () => DB::table($tabela)->insert([
                $coluna => $id,
                'utilizador_id' => 999999999,
                'ocorrencias' => '[]',
            ]));
            $this->confirmarViolacao(1452, static fn () => DB::table($tabela)->insert([
                $coluna => 999999999,
                'utilizador_id' => $contexto['utilizador'],
                'ocorrencias' => '[]',
            ]));
        }
    }

    #[Test]
    public function elimina_mencoes_quando_o_conteudo_e_fisicamente_eliminado(): void
    {
        $contexto = $this->criarContexto();
        $this->inserirMencoes($contexto);

        DB::table('comentarios')->where('id', $contexto['comentario'])->delete();
        $this->assertDatabaseCount('mencoes_comentarios', 0);
        $this->assertDatabaseCount('mencoes_seccoes', 1);

        DB::table('seccoes_metal_thursday')->where('id', $contexto['seccao'])->delete();
        $this->assertDatabaseCount('mencoes_seccoes', 0);
    }

    #[Test]
    public function conserva_o_conteudo_quando_o_destinatario_e_fisicamente_eliminado(): void
    {
        $contexto = $this->criarContexto();
        $this->inserirMencoes($contexto);

        DB::table('utilizadores')->where('id', $contexto['utilizador'])->delete();

        $this->assertDatabaseCount('mencoes_comentarios', 0);
        $this->assertDatabaseCount('mencoes_seccoes', 0);
        $this->assertDatabaseHas('comentarios', ['id' => $contexto['comentario'], 'conteudo' => '@Nome e @Nome']);
        $this->assertDatabaseHas('seccoes_metal_thursday', ['id' => $contexto['seccao'], 'descricao' => '@Nome e @Nome']);
    }

    /** @return array{comentario: int, seccao: int, utilizador: int} */
    private function criarContexto(): array
    {
        $autor = Utilizador::factory()->create();
        $destinatario = Utilizador::factory()->create(['nome' => 'Nome']);
        $publicacao = MetalThursday::factory()->comAutor($autor)->create();
        $seccao = SeccaoMetalThursday::factory()->paraMetalThursday($publicacao)->create([
            'descricao' => '@Nome e @Nome',
        ]);
        $comentario = $publicacao->comentarios()->create([
            'utilizador_id' => $autor->id,
            'conteudo' => '@Nome e @Nome',
            'comentario_pai_id' => null,
        ]);

        return ['comentario' => $comentario->id, 'seccao' => $seccao->id, 'utilizador' => $destinatario->id];
    }

    /** @param array{comentario: int, seccao: int, utilizador: int} $contexto */
    private function inserirMencoes(array $contexto): void
    {
        DB::table('mencoes_comentarios')->insert([
            'comentario_id' => $contexto['comentario'],
            'utilizador_id' => $contexto['utilizador'],
            'ocorrencias' => '[{"inicio":0,"comprimento":5}]',
        ]);
        DB::table('mencoes_seccoes')->insert([
            'seccao_metal_thursday_id' => $contexto['seccao'],
            'utilizador_id' => $contexto['utilizador'],
            'ocorrencias' => '[{"inicio":0,"comprimento":5}]',
        ]);
    }

    private function confirmarViolacao(int $codigo, callable $operacao): void
    {
        try {
            $operacao();
        } catch (QueryException $excecao) {
            self::assertSame($codigo, (int) ($excecao->errorInfo[1] ?? 0));

            return;
        }

        self::fail('A base de dados aceitou uma operação inválida.');
    }
}
