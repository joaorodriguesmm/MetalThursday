<?php

declare(strict_types=1);

namespace Tests\Feature\Http\Controllers\MetalThursday;

use App\Enumeracoes\PapelUtilizador;
use App\Models\Autenticacao\Utilizador;
use App\Models\MetalThursday\Edicao;
use App\Models\MetalThursday\MetalThursday;
use App\Models\MetalThursday\RascunhoMetalThursday;
use App\Models\MetalThursday\ReservaMetalThursday;
use App\Models\MetalThursday\TipoSeccao;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

final class SegurancaMencoesSeccoesHttpTest extends TestCase
{
    use RefreshDatabase;

    protected function beforeRefreshingDatabase(): void
    {
        self::assertTrue(app()->environment('testing'));
        self::assertSame('metalthursday_testes', DB::connection()->getDatabaseName());
        self::assertSame('metalthursday_testes', DB::selectOne('SELECT DATABASE() AS nome')->nome);
    }

    #[Test]
    public function criacao_administrativa_regista_o_editor_e_nao_o_autor_da_publicacao(): void
    {
        [$administrador, $autor, $destinatario, $dados] = $this->contextoAdministrativo();

        $this->actingAs($administrador, 'sessao')->postJson(route('metal-thursday.guardar'), $dados)
            ->assertCreated();

        $publicacao = MetalThursday::query()->sole();
        self::assertSame($autor->id, $publicacao->autor_id);
        $this->assertDatabaseCount('mencoes_seccoes', 1);
        $this->assertDatabaseHas('mencoes_seccoes', [
            'seccao_metal_thursday_id' => $publicacao->seccoes()->sole()->id,
            'utilizador_id' => $destinatario->id,
            'causador_id' => $administrador->id,
            'removida_em' => null,
        ]);
    }

    #[Test]
    public function criacao_com_segunda_seccao_invalida_reverte_todo_o_pedido(): void
    {
        [$administrador, , , $dados] = $this->contextoAdministrativo();
        $dados['seccoes'][] = array_replace($dados['seccoes'][0], ['descricao' => '@Outro!']);

        $this->actingAs($administrador, 'sessao')->postJson(route('metal-thursday.guardar'), $dados)
            ->assertUnprocessable()->assertJsonValidationErrors('seccoes.1.mencoes');

        $this->assertDatabaseCount('metal_thursdays', 0);
        $this->assertDatabaseCount('seccoes_metal_thursday', 0);
        $this->assertDatabaseCount('mencoes_seccoes', 0);
        $this->assertDatabaseCount('reservas_metal_thursday', 1);
        Notification::assertNothingSent();
    }

    #[Test]
    public function terceiro_nao_pode_remover_mencoes_de_publicacao_alheia(): void
    {
        [$administrador, $autor, $destinatario, $dados] = $this->contextoAdministrativo();
        $this->actingAs($administrador, 'sessao')->postJson(route('metal-thursday.guardar'), $dados)
            ->assertCreated();
        $publicacao = MetalThursday::query()->sole();
        $seccao = $publicacao->seccoes()->sole();
        $dados['seccoes'][0]['id'] = $seccao->id;
        $dados['seccoes'][0]['mencoes'] = [];
        $dados['seccoes'][0]['descricao'] = 'Alteração indevida.';
        Notification::fake();

        $this->actingAs(Utilizador::factory()->create(), 'sessao')
            ->patchJson(route('metal-thursday.atualizar', $publicacao), [
                ...$dados,
                'versao_edicao' => $publicacao->versao_edicao,
            ])->assertForbidden();

        self::assertSame($autor->id, $publicacao->refresh()->autor_id);
        self::assertSame('@Álvaro', $seccao->refresh()->descricao);
        $this->assertDatabaseHas('mencoes_seccoes', [
            'seccao_metal_thursday_id' => $seccao->id,
            'utilizador_id' => $destinatario->id,
            'removida_em' => null,
        ]);
        Notification::assertNothingSent();
    }

    #[Test]
    public function edicao_invalida_na_segunda_seccao_preserva_texto_e_mencoes_da_primeira(): void
    {
        [$administrador, , $destinatario, $dados] = $this->contextoAdministrativo();
        $dados['seccoes'][] = array_replace($dados['seccoes'][0], [
            'descricao' => 'Segunda secção.', 'mencoes' => [],
        ]);
        $this->actingAs($administrador, 'sessao')->postJson(route('metal-thursday.guardar'), $dados)
            ->assertCreated();
        $publicacao = MetalThursday::query()->sole();
        $primeira = $publicacao->seccoes()->where('ordem', 1)->sole();
        $segunda = $publicacao->seccoes()->where('ordem', 2)->sole();
        $historico = (array) DB::table('mencoes_seccoes')->sole();
        $dados['seccoes'][0]['id'] = $primeira->id;
        $dados['seccoes'][0]['descricao'] = 'Texto alterado.';
        $dados['seccoes'][0]['mencoes'] = [];
        $dados['seccoes'][1]['id'] = $segunda->id;
        $dados['seccoes'][1]['descricao'] = '@Álvaro';
        $dados['seccoes'][1]['mencoes'] = [
            ['utilizador_id' => $destinatario->id, 'inicio' => 1, 'comprimento' => 7],
        ];
        Notification::fake();

        $this->patchJson(route('metal-thursday.atualizar', $publicacao), [
            ...$dados,
            'versao_edicao' => $publicacao->versao_edicao,
        ])
            ->assertUnprocessable()->assertJsonValidationErrors('seccoes.1.mencoes');

        self::assertSame('@Álvaro', $primeira->refresh()->descricao);
        self::assertSame('Segunda secção.', $segunda->refresh()->descricao);
        self::assertSame($historico, (array) DB::table('mencoes_seccoes')->sole());
        Notification::assertNothingSent();
    }

    #[Test]
    public function terceiro_nao_pode_alterar_mencoes_de_rascunho_nem_finalizar_reserva_alheia(): void
    {
        Notification::fake();
        $this->travelTo(CarbonImmutable::parse('2026-08-27 12:00:00', 'Europe/Lisbon'));
        $autor = Utilizador::factory()->create();
        $destinatario = Utilizador::factory()->create(['nome' => 'Álvaro']);
        $nomeado = Utilizador::factory()->create();
        $data = CarbonImmutable::parse('2026-09-10');
        Edicao::factory()->comPeriodo($data->startOfMonth(), $data->endOfMonth())->create();
        $tipo = TipoSeccao::factory()->semDetalhes()->create();
        $reserva = ReservaMetalThursday::factory()->comData($data)->comResponsavel($autor)->create();
        $dados = ['proximo_nomeado_id' => $nomeado->id, 'seccoes' => [[
            'tipo_seccao_id' => $tipo->id, 'descricao' => '@Álvaro',
            'mencoes' => [['utilizador_id' => $destinatario->id, 'inicio' => 0, 'comprimento' => 7]],
        ]]];
        $this->actingAs($autor, 'sessao')->post(route('metal-thursday.reservas.rascunho.guardar', $reserva), $dados)
            ->assertSessionHas('sucesso');
        $originais = RascunhoMetalThursday::query()->sole()->dados;
        $dados['seccoes'][0]['mencoes'] = [];
        $this->actingAs(Utilizador::factory()->create(), 'sessao');

        foreach (['metal-thursday.reservas.rascunho.guardar', 'metal-thursday.reservas.guardar'] as $rota) {
            $this->postJson(route($rota, $reserva), $dados)->assertForbidden();
            self::assertSame($originais, RascunhoMetalThursday::query()->sole()->dados);
            self::assertTrue($reserva->refresh()->estaPendente());
        }

        $this->assertDatabaseCount('metal_thursdays', 0);
        $this->assertDatabaseCount('mencoes_seccoes', 0);
        Notification::assertNothingSent();
    }

    /** @return array{Utilizador, Utilizador, Utilizador, array<string, mixed>} */
    private function contextoAdministrativo(): array
    {
        Notification::fake();
        $this->travelTo(CarbonImmutable::parse('2026-01-19 12:00:00', 'Europe/Lisbon'));
        $administrador = Utilizador::factory()->comPapel(PapelUtilizador::SuperAdministrador)->create();
        $autor = Utilizador::factory()->create();
        $destinatario = Utilizador::factory()->create(['nome' => 'Álvaro']);
        Edicao::factory()->comPeriodo(CarbonImmutable::parse('2026-01-01'), CarbonImmutable::parse('2026-01-31'))->create();
        ReservaMetalThursday::factory()->comData(CarbonImmutable::parse('2026-01-22'))->semResponsavel()->create();
        $tipo = TipoSeccao::factory()->semDetalhes()->create();

        return [$administrador, $autor, $destinatario, [
            'data' => '2026-01-19',
            'nome' => null,
            'autor_id' => $autor->id,
            'seccoes' => [[
                'id' => null,
                'tipo_seccao_id' => $tipo->id,
                'descricao' => '@Álvaro',
                'mencoes' => [['utilizador_id' => $destinatario->id, 'inicio' => 0, 'comprimento' => 7]],
            ]],
        ]];
    }
}
