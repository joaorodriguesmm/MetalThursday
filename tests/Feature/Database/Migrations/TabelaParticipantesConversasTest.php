<?php

declare(strict_types=1);

namespace Tests\Feature\Database\Migrations;

use App\Models\Autenticacao\Utilizador;
use Illuminate\Database\QueryException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Valida o armazenamento do estado individual das conversas.
 */
final class TabelaParticipantesConversasTest extends TestCase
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
            Schema::hasColumns('participantes_conversas', [
                'id',
                'conversa_id',
                'utilizador_id',
                'ultima_sequencia_lida',
                'silenciada',
                'arquivada_em',
                'created_at',
                'updated_at',
            ]),
        );
    }

    #[Test]
    public function aplica_os_valores_predefinidos(): void
    {
        $dados = $this->dadosParticipacao();

        DB::table('participantes_conversas')->insert($dados);

        $this->assertDatabaseHas('participantes_conversas', [
            ...$dados,
            'ultima_sequencia_lida' => 0,
            'silenciada' => false,
            'arquivada_em' => null,
        ]);
    }

    #[Test]
    public function impede_duplicar_uma_participacao(): void
    {
        $dados = $this->dadosParticipacao();

        DB::table('participantes_conversas')->insert($dados);

        $this->expectException(
            UniqueConstraintViolationException::class,
        );

        DB::table('participantes_conversas')->insert($dados);
    }

    #[Test]
    public function permite_estado_independente_para_cada_participante(): void
    {
        $primeiro = $this->dadosParticipacao();
        $segundo = $this->dadosParticipacao();

        DB::table('participantes_conversas')->insert([
            ...$primeiro,
            'ultima_sequencia_lida' => 5,
            'silenciada' => true,
        ]);

        DB::table('participantes_conversas')->insert($segundo);

        $this->assertDatabaseHas('participantes_conversas', [
            ...$primeiro,
            'ultima_sequencia_lida' => 5,
            'silenciada' => true,
        ]);

        $this->assertDatabaseHas('participantes_conversas', [
            ...$segundo,
            'ultima_sequencia_lida' => 0,
            'silenciada' => false,
        ]);
    }

    #[Test]
    public function permite_o_mesmo_utilizador_em_conversas_distintas(): void
    {
        $dados = $this->dadosParticipacao();
        $outro = Utilizador::factory()->create();

        $conversa = $this->criarConversaPrivada(
            $dados['utilizador_id'],
            $outro->id,
        );

        DB::table('participantes_conversas')->insert([
            $dados,
            [
                'conversa_id' => $conversa,
                'utilizador_id' => $dados['utilizador_id'],
            ],
        ]);

        self::assertSame(
            2,
            DB::table('participantes_conversas')
                ->where('utilizador_id', $dados['utilizador_id'])
                ->count(),
        );
    }

    #[Test]
    public function permite_arquivar_e_recuperar_o_estado_da_conversa(): void
    {
        $dados = $this->dadosParticipacao();
        $momento = now()->startOfSecond();

        DB::table('participantes_conversas')->insert([
            ...$dados,
            'arquivada_em' => $momento,
        ]);

        $this->assertDatabaseHas('participantes_conversas', [
            ...$dados,
            'arquivada_em' => $momento,
        ]);

        DB::table('participantes_conversas')
            ->where($dados)
            ->update(['arquivada_em' => null]);

        $this->assertDatabaseHas('participantes_conversas', [
            ...$dados,
            'arquivada_em' => null,
        ]);
    }

    #[Test]
    public function rejeita_participacao_em_conversa_inexistente(): void
    {
        $dados = $this->dadosParticipacao();

        $this->expectException(QueryException::class);

        DB::table('participantes_conversas')->insert([
            ...$dados,
            'conversa_id' => PHP_INT_MAX,
        ]);
    }

    #[Test]
    public function rejeita_participacao_de_utilizador_inexistente(): void
    {
        $dados = $this->dadosParticipacao();

        $this->expectException(QueryException::class);

        DB::table('participantes_conversas')->insert([
            ...$dados,
            'utilizador_id' => PHP_INT_MAX,
        ]);
    }

    #[Test]
    public function rejeita_estado_de_silenciamento_invalido(): void
    {
        $dados = $this->dadosParticipacao();

        $this->expectException(QueryException::class);

        DB::table('participantes_conversas')->insert([
            ...$dados,
            'silenciada' => 2,
        ]);
    }

    #[Test]
    public function rejeita_sequencia_de_leitura_negativa(): void
    {
        $dados = $this->dadosParticipacao();

        $this->expectException(QueryException::class);

        DB::table('participantes_conversas')->insert([
            ...$dados,
            'ultima_sequencia_lida' => -1,
        ]);
    }

    #[Test]
    public function elimina_apenas_o_estado_individual_quando_utilizador_e_eliminado(): void
    {
        $primeiro = $this->dadosParticipacao();
        $segundo = $this->dadosParticipacao();

        DB::table('participantes_conversas')->insert([
            $primeiro,
            $segundo,
        ]);

        DB::table('utilizadores')
            ->where('id', $primeiro['utilizador_id'])
            ->delete();

        $this->assertDatabaseMissing(
            'participantes_conversas',
            $primeiro,
        );

        $this->assertDatabaseHas(
            'participantes_conversas',
            $segundo,
        );

        $this->assertDatabaseHas('conversas', [
            'id' => $primeiro['conversa_id'],
            'chave' => 'geral',
        ]);
    }

    #[Test]
    public function elimina_o_estado_individual_quando_a_conversa_e_eliminada(): void
    {
        $primeiro = Utilizador::factory()->create();
        $segundo = Utilizador::factory()->create();

        $conversa = $this->criarConversaPrivada(
            $primeiro->id,
            $segundo->id,
        );

        $dados = [
            'conversa_id' => $conversa,
            'utilizador_id' => $primeiro->id,
        ];

        DB::table('participantes_conversas')->insert($dados);

        DB::table('conversas')
            ->where('id', $conversa)
            ->delete();

        $this->assertDatabaseMissing(
            'participantes_conversas',
            $dados,
        );

        $this->assertDatabaseHas('utilizadores', [
            'id' => $primeiro->id,
        ]);

        $this->assertDatabaseHas('utilizadores', [
            'id' => $segundo->id,
        ]);
    }

    /**
     * @return array{conversa_id: int, utilizador_id: int}
     */
    private function dadosParticipacao(): array
    {
        $utilizador = Utilizador::factory()->create();

        $conversa = (int) DB::table('conversas')
            ->where('chave', 'geral')
            ->value('id');

        self::assertGreaterThan(0, $conversa);

        return [
            'conversa_id' => $conversa,
            'utilizador_id' => $utilizador->id,
        ];
    }

    private function criarConversaPrivada(
        int $primeiro,
        int $segundo,
    ): int {
        $inferior = min($primeiro, $segundo);
        $superior = max($primeiro, $segundo);

        return (int) DB::table('conversas')->insertGetId([
            'tipo' => 'privada',
            'chave' => "privada:{$inferior}:{$superior}",
            'nome' => null,
            'utilizador_inferior_id' => $inferior,
            'utilizador_superior_id' => $superior,
        ]);
    }
}
