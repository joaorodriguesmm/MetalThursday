<?php

declare(strict_types=1);

namespace Tests\Feature\Http\Controllers\Interacoes;

use App\Enumeracoes\Interacoes\TipoReacao;
use App\Models\Autenticacao\Utilizador;
use App\Models\MetalThursday\MetalThursday;
use App\Models\MetalThursday\SeccaoMetalThursday;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

final class ResumoReacoesConteudosTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function agrupa_utilizadores_sem_confundir_publicacoes_e_seccoes(): void
    {
        self::assertSame(
            'metalthursday_testes',
            DB::connection()->getDatabaseName(),
        );

        $primeiro = Utilizador::factory()->create(['nome' => 'Nome repetido']);
        $segundo = Utilizador::factory()->create(['nome' => 'Nome repetido']);
        $terceiro = Utilizador::factory()->create(['nome' => 'Utilizador negativo']);

        $metalThursday = MetalThursday::factory()->create();

        $seccao = SeccaoMetalThursday::factory()
            ->paraMetalThursday($metalThursday)
            ->comDetalhes()
            ->create();

        foreach ([$primeiro, $segundo] as $utilizador) {
            $metalThursday->reacoes()->create([
                'utilizador_id' => $utilizador->id,
                'tipo_reacao' => TipoReacao::Metal,
            ]);
        }

        $metalThursday->reacoes()->create([
            'utilizador_id' => $terceiro->id,
            'tipo_reacao' => TipoReacao::NaoGosto,
        ]);

        $seccao->reacoes()->create([
            'utilizador_id' => $primeiro->id,
            'tipo_reacao' => TipoReacao::Adoro,
        ]);

        $consultas = [];

        DB::listen(static function (QueryExecuted $consulta) use (&$consultas): void {
            if (str_contains(mb_strtolower($consulta->sql), 'reacoes_conteudos')) {
                $consultas[] = $consulta->sql;
            }
        });

        $this->actingAs($primeiro, 'sessao')
            ->getJson("/reacoes-conteudos/metal-thursday/{$metalThursday->id}/utilizadores")
            ->assertOk()
            ->assertExactJson([
                'perfis_por_reacao' => [
                    'gosto' => [],
                    'adoro' => [],
                    'metal' => [
                        [
                            'nome' => 'Nome repetido',
                            'endereco' => route('utilizadores.perfil', $primeiro->id),
                        ],
                        [
                            'nome' => 'Nome repetido',
                            'endereco' => route('utilizadores.perfil', $segundo->id),
                        ],
                    ],
                    'excelente' => [],
                    'divertido' => [],
                    'surpresa' => [],
                    'nao_gosto' => [
                        [
                            'nome' => 'Utilizador negativo',
                            'endereco' => route('utilizadores.perfil', $terceiro->id),
                        ],
                    ],
                ],
                'utilizadores_por_reacao' => [
                    'gosto' => [],
                    'adoro' => [],
                    'metal' => ['Nome repetido', 'Nome repetido'],
                    'excelente' => [],
                    'divertido' => [],
                    'surpresa' => [],
                    'nao_gosto' => ['Utilizador negativo'],
                ],
            ]);

        self::assertCount(1, $consultas);

        $this->getJson("/reacoes-conteudos/seccao-metal-thursday/{$seccao->id}/utilizadores")
            ->assertOk()
            ->assertExactJson([
                'perfis_por_reacao' => [
                    'gosto' => [],
                    'adoro' => [
                        [
                            'nome' => 'Nome repetido',
                            'endereco' => route('utilizadores.perfil', $primeiro->id),
                        ],
                    ],
                    'metal' => [],
                    'excelente' => [],
                    'divertido' => [],
                    'surpresa' => [],
                    'nao_gosto' => [],
                ],
                'utilizadores_por_reacao' => [
                    'gosto' => [],
                    'adoro' => ['Nome repetido'],
                    'metal' => [],
                    'excelente' => [],
                    'divertido' => [],
                    'surpresa' => [],
                    'nao_gosto' => [],
                ],
            ]);

        self::assertCount(2, $consultas);
    }
}
