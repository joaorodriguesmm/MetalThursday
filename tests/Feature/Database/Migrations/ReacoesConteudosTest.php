<?php

declare(strict_types=1);

namespace Tests\Feature\Database\Migrations;

use App\Enumeracoes\Interacoes\TipoReacao;
use App\Models\Autenticacao\Utilizador;
use App\Models\MetalThursday\MetalThursday;
use App\Models\MetalThursday\SeccaoMetalThursday;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

final class ReacoesConteudosTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function garante_integridade_das_reacoes_aos_conteudos(): void
    {
        self::assertSame(
            'metalthursday_testes',
            DB::connection()->getDatabaseName(),
        );

        self::assertTrue(Schema::hasTable('reacoes_conteudos'));

        $utilizador = Utilizador::factory()->create();
        $publicacao = MetalThursday::factory()->create();
        $seccao = SeccaoMetalThursday::factory()
            ->paraMetalThursday($publicacao)->create();

        $dadosPublicacao = [
            'utilizador_id' => $utilizador->id,
            'metal_thursday_id' => $publicacao->id,
            'seccao_metal_thursday_id' => null,
            'tipo_reacao' => 'metal',
            'created_at' => now(),
            'updated_at' => now(),
        ];

        $dadosSeccao = array_replace($dadosPublicacao, [
            'metal_thursday_id' => null,
            'seccao_metal_thursday_id' => $seccao->id,
            'tipo_reacao' => 'adoro',
        ]);

        DB::table('reacoes_conteudos')->insert([
            $dadosPublicacao,
            $dadosSeccao,
        ]);

        $this->assertDatabaseCount('reacoes_conteudos', 2);

        $this->rejeitarRegisto($dadosPublicacao, 1062);
        $this->rejeitarRegisto($dadosSeccao, 1062);

        $this->rejeitarRegisto(array_replace($dadosPublicacao, [
            'metal_thursday_id' => null,
        ]), 4025);

        $this->rejeitarRegisto(array_replace($dadosPublicacao, [
            'seccao_metal_thursday_id' => $seccao->id,
        ]), 4025);

        $this->rejeitarRegisto(array_replace($dadosPublicacao, [
            'metal_thursday_id' => PHP_INT_MAX,
        ]), 1452);

        $this->rejeitarRegisto(array_replace($dadosSeccao, [
            'seccao_metal_thursday_id' => PHP_INT_MAX,
        ]), 1452);

        $this->rejeitarRegisto(array_replace($dadosPublicacao, [
            'utilizador_id' => PHP_INT_MAX,
        ]), 1452);

        $consulta = DB::table('reacoes_conteudos')
            ->where('metal_thursday_id', $publicacao->id);

        foreach (TipoReacao::cases() as $tipo) {
            $consulta->update(['tipo_reacao' => $tipo->value]);

            self::assertSame(
                $tipo->value,
                $consulta->value('tipo_reacao'),
            );
        }

        foreach (['invalida', 'GOSTO', 'gosto '] as $tipoInvalido) {
            try {
                $consulta->update(['tipo_reacao' => $tipoInvalido]);
                self::fail('Foi aceite um tipo de reação inválido.');
            } catch (QueryException $excecao) {
                self::assertSame(4025, $excecao->errorInfo[1] ?? null);
            }
        }

        DB::table('seccoes_metal_thursday')
            ->where('id', $seccao->id)->delete();

        $this->assertDatabaseCount('reacoes_conteudos', 1);

        DB::table('metal_thursdays')
            ->where('id', $publicacao->id)->delete();

        $this->assertDatabaseCount('reacoes_conteudos', 0);
    }

    /**
     * @param  array<string, mixed>  $dados
     */
    private function rejeitarRegisto(array $dados, int $codigo): void
    {
        try {
            DB::table('reacoes_conteudos')->insert($dados);

            self::fail('Foi aceite um registo de reação inválido.');
        } catch (QueryException $excecao) {
            self::assertSame($codigo, $excecao->errorInfo[1] ?? null);
        }
    }
}
