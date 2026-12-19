<?php

declare(strict_types=1);

namespace Tests\Feature\Http\Controllers\Interacoes;

use App\Enumeracoes\Interacoes\TipoReacao;
use App\Models\Autenticacao\Utilizador;
use App\Models\MetalThursday\Edicao;
use App\Models\MetalThursday\MetalThursday;
use App\Models\MetalThursday\SeccaoMetalThursday;
use Carbon\CarbonImmutable;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

final class SegurancaReacoesConteudosTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function exige_autenticacao_para_escrever_e_consultar_reacoes(): void
    {
        self::assertSame(
            'metalthursday_testes',
            DB::connection()->getDatabaseName(),
        );

        $metalThursday = MetalThursday::factory()->create();
        $endereco = "/reacoes-conteudos/metal-thursday/{$metalThursday->id}";

        $this->postJson($endereco, [
            'reacao_desejada' => 'metal',
        ])->assertUnauthorized();

        $this->getJson("{$endereco}/utilizadores")
            ->assertUnauthorized();

        $this->assertDatabaseCount('reacoes_conteudos', 0);
    }

    #[Test]
    public function impede_interacoes_em_conteudos_ainda_nao_publicados(): void
    {
        Notification::fake();

        $utilizador = Utilizador::factory()->create();
        $data = CarbonImmutable::today()->addWeek();

        $edicao = Edicao::factory()
            ->comPeriodo($data->startOfMonth(), $data->endOfMonth())
            ->create();

        $metalThursday = MetalThursday::factory()
            ->comData($data)
            ->comEdicao($edicao)
            ->create();

        $seccao = SeccaoMetalThursday::factory()
            ->paraMetalThursday($metalThursday)
            ->comDetalhes()
            ->create();

        $this->actingAs($utilizador, 'sessao');

        foreach ([
            "/reacoes-conteudos/metal-thursday/{$metalThursday->id}",
            "/reacoes-conteudos/seccao-metal-thursday/{$seccao->id}",
        ] as $endereco) {
            $this->postJson($endereco, [
                'reacao_desejada' => 'metal',
            ])->assertNotFound();

            $this->getJson("{$endereco}/utilizadores")
                ->assertNotFound();
        }

        $this->assertDatabaseCount('reacoes_conteudos', 0);

        Notification::assertNothingSent();
    }

    #[Test]
    public function impede_interacoes_em_conteudos_eliminados(): void
    {
        Notification::fake();

        $utilizador = Utilizador::factory()->create();
        $metalThursday = MetalThursday::factory()->create();

        $seccao = SeccaoMetalThursday::factory()
            ->paraMetalThursday($metalThursday)
            ->comDetalhes()
            ->create();

        $seccao->delete();

        $this->actingAs($utilizador, 'sessao');

        $enderecoSeccao = "/reacoes-conteudos/seccao-metal-thursday/{$seccao->id}";

        $this->postJson($enderecoSeccao, [
            'reacao_desejada' => 'metal',
        ])->assertNotFound();

        $this->getJson("{$enderecoSeccao}/utilizadores")
            ->assertNotFound();

        $metalThursday->delete();

        $enderecoPublicacao = "/reacoes-conteudos/metal-thursday/{$metalThursday->id}";

        $this->postJson($enderecoPublicacao, [
            'reacao_desejada' => 'metal',
        ])->assertNotFound();

        $this->getJson("{$enderecoPublicacao}/utilizadores")
            ->assertNotFound();

        $this->assertDatabaseCount('reacoes_conteudos', 0);

        Notification::assertNothingSent();
    }

    #[Test]
    public function impede_reacoes_em_seccoes_exclusivamente_textuais(): void
    {
        Notification::fake();

        $utilizador = Utilizador::factory()->create();
        $metalThursday = MetalThursday::factory()->create();

        $seccao = SeccaoMetalThursday::factory()
            ->paraMetalThursday($metalThursday)
            ->create();

        $this->actingAs($utilizador, 'sessao');

        $endereco = "/reacoes-conteudos/seccao-metal-thursday/{$seccao->id}";

        $this->postJson($endereco, [
            'reacao_desejada' => 'metal',
        ])->assertNotFound();

        $this->postJson($endereco, [
            'reacao_desejada' => 'nenhuma',
        ])->assertNotFound();

        $this->getJson("{$endereco}/utilizadores")
            ->assertNotFound();

        $this->assertDatabaseCount('reacoes_conteudos', 0);

        Notification::assertNothingSent();
    }

    #[Test]
    public function revalida_a_suspensao_com_bloqueios_na_ordem_correta(): void
    {
        Notification::fake();

        $utilizador = Utilizador::factory()->create();
        $responsavel = Utilizador::factory()->create();
        $metalThursday = MetalThursday::factory()->create();

        $seccao = SeccaoMetalThursday::factory()
            ->paraMetalThursday($metalThursday)
            ->comDetalhes()
            ->create();

        $seccao->reacoes()->create([
            'utilizador_id' => $utilizador->id,
            'tipo_reacao' => TipoReacao::Metal,
        ]);

        $this->actingAs($utilizador, 'sessao');

        $suspenso = false;
        $bloqueios = [];
        $nivelInicial = DB::transactionLevel();

        $tabelas = [
            $metalThursday->getTable(),
            $seccao->getTable(),
            $utilizador->getTable(),
        ];

        DB::listen(static function (QueryExecuted $consulta) use (
            &$suspenso,
            &$bloqueios,
            $tabelas,
            $nivelInicial,
            $utilizador,
            $responsavel,
        ): void {
            $sql = mb_strtolower($consulta->sql);

            if (
                DB::transactionLevel() <= $nivelInicial
                || ! str_contains($sql, 'for update')
            ) {
                return;
            }

            foreach ($tabelas as $tabela) {
                if (str_contains($sql, "from `{$tabela}`")) {
                    $bloqueios[] = $tabela;
                }
            }

            if (
                ! $suspenso
                && str_contains($sql, "from `{$tabelas[0]}`")
            ) {
                $afetados = DB::table('utilizadores')
                    ->where('id', $utilizador->id)
                    ->update([
                        'suspenso_em' => now(),
                        'motivo_suspensao' => 'Suspensão durante interação de teste.',
                        'suspenso_por_id' => $responsavel->id,
                    ]);

                $suspenso = $afetados === 1;
            }
        });

        $this->postJson(
            "/reacoes-conteudos/seccao-metal-thursday/{$seccao->id}",
            ['reacao_desejada' => 'adoro'],
        )->assertForbidden();

        self::assertTrue($suspenso);
        self::assertSame($tabelas, array_slice($bloqueios, 0, 3));

        $this->assertDatabaseHas('reacoes_conteudos', [
            'utilizador_id' => $utilizador->id,
            'seccao_metal_thursday_id' => $seccao->id,
            'tipo_reacao' => 'metal',
        ]);

        Notification::assertNothingSent();
    }
}
