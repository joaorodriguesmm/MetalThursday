<?php

declare(strict_types=1);

namespace Tests\Feature\Database\Migrations;

use App\Enumeracoes\PapelUtilizador;
use App\Models\Autenticacao\Utilizador;
use Illuminate\Database\QueryException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Valida a integridade das denúncias e decisões de moderação.
 */
final class TabelaDenunciasMensagensTest extends TestCase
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
        self::assertTrue(Schema::hasColumns('denuncias_mensagens', [
            'id',
            'mensagem_id',
            'denunciante_id',
            'motivo',
            'detalhes',
            'conteudo_denunciado',
            'versao_mensagem',
            'estado',
            'moderador_id',
            'decidida_em',
            'created_at',
            'updated_at',
        ]));
    }

    #[Test]
    public function aplica_o_estado_pendente_predefinido(): void
    {
        $dados = $this->dadosDenuncia();

        DB::table('denuncias_mensagens')->insert($dados);

        $this->assertDatabaseHas('denuncias_mensagens', [
            ...$dados,
            'estado' => 'pendente',
            'detalhes' => null,
            'moderador_id' => null,
            'decidida_em' => null,
        ]);
    }

    #[Test]
    public function aceita_motivo_outro_com_detalhes(): void
    {
        $dados = [
            ...$this->dadosDenuncia(),
            'motivo' => 'outro',
            'detalhes' => 'Descrição do motivo da denúncia.',
        ];

        DB::table('denuncias_mensagens')->insert($dados);

        $this->assertDatabaseHas('denuncias_mensagens', $dados);
    }

    #[Test]
    public function impede_duplicar_denuncia_da_mesma_mensagem_pelo_mesmo_membro(): void
    {
        $dados = $this->dadosDenuncia();

        DB::table('denuncias_mensagens')->insert($dados);

        $this->expectException(UniqueConstraintViolationException::class);

        DB::table('denuncias_mensagens')->insert($dados);
    }

    #[Test]
    public function permite_denuncias_da_mesma_mensagem_por_membros_distintos(): void
    {
        $dados = $this->dadosDenuncia();

        DB::table('denuncias_mensagens')->insert($dados);

        $outro = Utilizador::factory()->create();

        DB::table('denuncias_mensagens')->insert([
            ...$dados,
            'denunciante_id' => $outro->id,
        ]);

        self::assertSame(
            2,
            DB::table('denuncias_mensagens')
                ->where('mensagem_id', $dados['mensagem_id'])
                ->count(),
        );
    }

    #[Test]
    public function permite_denunciar_mensagens_distintas_pelo_mesmo_membro(): void
    {
        $primeira = $this->dadosDenuncia();
        $segunda = $this->dadosDenuncia(2);

        DB::table('denuncias_mensagens')->insert($primeira);
        DB::table('denuncias_mensagens')->insert([
            ...$segunda,
            'denunciante_id' => $primeira['denunciante_id'],
        ]);

        self::assertSame(
            2,
            DB::table('denuncias_mensagens')
                ->where('denunciante_id', $primeira['denunciante_id'])
                ->count(),
        );
    }

    #[Test]
    #[DataProvider('estadosDecididos')]
    public function permite_decisao_com_moderador_e_data(
        string $estado,
    ): void {
        $dados = $this->dadosDenuncia();
        $identificador = DB::table('denuncias_mensagens')->insertGetId($dados);

        $moderador = Utilizador::factory()
            ->comPapel(PapelUtilizador::SuperAdministrador)
            ->create();

        $momento = now()->startOfSecond();

        DB::table('denuncias_mensagens')
            ->where('id', $identificador)
            ->update([
                'estado' => $estado,
                'moderador_id' => $moderador->id,
                'decidida_em' => $momento,
            ]);

        $this->assertDatabaseHas('denuncias_mensagens', [
            'id' => $identificador,
            'estado' => $estado,
            'moderador_id' => $moderador->id,
            'decidida_em' => $momento,
        ]);
    }

    /**
     * @return array<string, array{string}>
     */
    public static function estadosDecididos(): array
    {
        return [
            'aceite' => ['aceite'],
            'rejeitada' => ['rejeitada'],
        ];
    }

    #[Test]
    public function preserva_conteudo_e_versao_denunciados_apos_edicao_e_eliminacao(): void
    {
        $dados = $this->dadosDenuncia();

        DB::table('denuncias_mensagens')->insert($dados);

        $autor = (int) DB::table('mensagens')
            ->where('id', $dados['mensagem_id'])
            ->value('utilizador_id');

        DB::table('mensagens')
            ->where('id', $dados['mensagem_id'])
            ->update([
                'conteudo' => 'Texto alterado depois da denúncia.',
                'versao' => 2,
                'editado_em' => now(),
            ]);

        $this->assertDatabaseHas('denuncias_mensagens', $dados);

        DB::table('mensagens')
            ->where('id', $dados['mensagem_id'])
            ->update([
                'conteudo' => null,
                'versao' => 3,
                'conteudo_eliminado_em' => now(),
                'eliminado_por_id' => $autor,
            ]);

        $this->assertDatabaseHas('denuncias_mensagens', $dados);

        $this->assertDatabaseHas('mensagens', [
            'id' => $dados['mensagem_id'],
            'conteudo' => null,
            'versao' => 3,
        ]);
    }

    #[Test]
    #[DataProvider('casosInvalidos')]
    public function rejeita_denuncia_invalida(string $caso): void
    {
        $dados = $this->dadosDenuncia();

        $moderador = Utilizador::factory()
            ->comPapel(PapelUtilizador::SuperAdministrador)
            ->create();

        $alteracoes = match ($caso) {
            'motivo_invalido' => ['motivo' => 'invalido'],
            'outro_sem_detalhes' => ['motivo' => 'outro'],
            'outro_detalhes_vazios' => [
                'motivo' => 'outro',
                'detalhes' => '   ',
            ],
            'detalhes_extensos' => ['detalhes' => str_repeat('á', 1001)],
            'conteudo_vazio' => ['conteudo_denunciado' => ''],
            'conteudo_espacos' => ['conteudo_denunciado' => " \n\t "],
            'conteudo_extenso' => ['conteudo_denunciado' => str_repeat('á', 2001)],
            'versao_zero' => ['versao_mensagem' => 0],
            'estado_invalido' => ['estado' => 'invalido'],
            'pendente_com_moderador' => ['moderador_id' => $moderador->id],
            'pendente_com_data' => ['decidida_em' => now()],
            'aceite_sem_moderador' => [
                'estado' => 'aceite',
                'decidida_em' => now(),
            ],
            'rejeitada_sem_data' => [
                'estado' => 'rejeitada',
                'moderador_id' => $moderador->id,
            ],
            'mensagem_inexistente' => ['mensagem_id' => PHP_INT_MAX],
            'denunciante_inexistente' => ['denunciante_id' => PHP_INT_MAX],
            'moderador_inexistente' => [
                'estado' => 'rejeitada',
                'moderador_id' => PHP_INT_MAX,
                'decidida_em' => now(),
            ],
        };

        $this->expectException(QueryException::class);

        DB::table('denuncias_mensagens')->insert(
            array_replace($dados, $alteracoes),
        );
    }

    /**
     * @return array<string, array{string}>
     */
    public static function casosInvalidos(): array
    {
        return [
            'motivo invalido' => ['motivo_invalido'],
            'outro sem detalhes' => ['outro_sem_detalhes'],
            'outro com detalhes vazios' => ['outro_detalhes_vazios'],
            'detalhes extensos' => ['detalhes_extensos'],
            'conteudo vazio' => ['conteudo_vazio'],
            'conteudo com espacos' => ['conteudo_espacos'],
            'conteudo extenso' => ['conteudo_extenso'],
            'versao zero' => ['versao_zero'],
            'estado invalido' => ['estado_invalido'],
            'pendente com moderador' => ['pendente_com_moderador'],
            'pendente com data' => ['pendente_com_data'],
            'aceite sem moderador' => ['aceite_sem_moderador'],
            'rejeitada sem data' => ['rejeitada_sem_data'],
            'mensagem inexistente' => ['mensagem_inexistente'],
            'denunciante inexistente' => ['denunciante_inexistente'],
            'moderador inexistente' => ['moderador_inexistente'],
        ];
    }

    #[Test]
    public function impede_eliminar_fisicamente_mensagem_denunciada(): void
    {
        $dados = $this->dadosDenuncia();

        DB::table('denuncias_mensagens')->insert($dados);

        $this->expectException(QueryException::class);

        DB::table('mensagens')
            ->where('id', $dados['mensagem_id'])
            ->delete();
    }

    #[Test]
    public function impede_eliminar_denunciante_com_denuncia_existente(): void
    {
        $dados = $this->dadosDenuncia();

        DB::table('denuncias_mensagens')->insert($dados);

        $this->expectException(QueryException::class);

        DB::table('utilizadores')
            ->where('id', $dados['denunciante_id'])
            ->delete();
    }

    #[Test]
    public function impede_eliminar_moderador_com_decisao_existente(): void
    {
        $dados = $this->dadosDenuncia();
        $moderador = Utilizador::factory()
            ->comPapel(PapelUtilizador::SuperAdministrador)
            ->create();

        DB::table('denuncias_mensagens')->insert([
            ...$dados,
            'estado' => 'rejeitada',
            'moderador_id' => $moderador->id,
            'decidida_em' => now(),
        ]);

        $this->expectException(QueryException::class);

        DB::table('utilizadores')
            ->where('id', $moderador->id)
            ->delete();
    }

    /**
     * @return array{
     *     mensagem_id: int,
     *     denunciante_id: int,
     *     motivo: string,
     *     conteudo_denunciado: string,
     *     versao_mensagem: int
     * }
     */
    private function dadosDenuncia(int $sequencia = 1): array
    {
        $autor = Utilizador::factory()->create();
        $denunciante = Utilizador::factory()->create();

        $conversa = (int) DB::table('conversas')
            ->where('chave', 'geral')
            ->value('id');

        self::assertGreaterThan(0, $conversa);

        $conteudo = 'Conteúdo da mensagem denunciada.';

        $mensagem = (int) DB::table('mensagens')->insertGetId([
            'conversa_id' => $conversa,
            'utilizador_id' => $autor->id,
            'conteudo' => $conteudo,
            'sequencia' => $sequencia,
            'versao' => $sequencia,
            'chave_submissao' => Str::uuid()->toString(),
            'assinatura_submissao' => hash('sha256', $conteudo),
        ]);

        return [
            'mensagem_id' => $mensagem,
            'denunciante_id' => $denunciante->id,
            'motivo' => 'spam',
            'conteudo_denunciado' => $conteudo,
            'versao_mensagem' => $sequencia,
        ];
    }
}
