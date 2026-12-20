<?php

declare(strict_types=1);

namespace Tests\Feature\Http\Controllers\MetalThursday;

use App\Enumeracoes\PapelUtilizador;
use App\Models\Autenticacao\Utilizador;
use App\Models\MetalThursday\Edicao;
use App\Models\MetalThursday\MetalThursday;
use App\Models\MetalThursday\RascunhoMetalThursday;
use App\Models\MetalThursday\ReservaMetalThursday;
use App\Models\MetalThursday\SeccaoMetalThursday;
use App\Models\MetalThursday\TipoSeccao;
use App\Servicos\Interacoes\ServicoMencoesUtilizadores;
use App\Servicos\MetalThursday\ServicoPersistenciaMetalThursday;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

final class CicloVidaMencoesMetalThursdayTest extends TestCase
{
    use RefreshDatabase;

    protected function beforeRefreshingDatabase(): void
    {
        self::assertTrue(app()->environment('testing'));
        self::assertSame('metalthursday_testes', DB::connection()->getDatabaseName());
        self::assertSame('metalthursday_testes', DB::selectOne('SELECT DATABASE() AS nome')->nome);
    }

    #[Test]
    public function finalizacao_transfere_mencoes_e_cumpre_reserva(): void
    {
        [$autor, $reserva, $dados] = $this->preparar();
        $this->actingAs($autor, 'sessao')->post(route('metal-thursday.reservas.guardar', $reserva), $dados)
            ->assertRedirect(route('inicio'))->assertSessionHas('sucesso');
        self::assertTrue($reserva->refresh()->estaCumprida());
        $this->assertDatabaseCount('rascunhos_metal_thursday', 0);
        $this->assertDatabaseCount('mencoes_seccoes', 1);
        $this->assertDatabaseHas('mencoes_seccoes', ['utilizador_id' => $dados['seccoes'][0]['mencoes'][0]['utilizador_id'], 'notificada_em' => null, 'removida_em' => null]);
    }

    #[Test]
    public function omissao_e_mencao_invalida_preservam_rascunho_e_reserva(): void
    {
        [$autor, $reserva, $dados] = $this->preparar();
        $originais = RascunhoMetalThursday::query()->sole()->dados;
        $omitidos = $dados;
        unset($omitidos['seccoes'][0]['mencoes']);
        $this->actingAs($autor, 'sessao')->postJson(route('metal-thursday.reservas.rascunho.guardar', $reserva), $omitidos)
            ->assertUnprocessable()->assertJsonValidationErrors('seccoes.0.mencoes');
        $invalidos = $dados;
        $invalidos['seccoes'][0]['mencoes'][0]['utilizador_id'] = 999999999;
        foreach ([$omitidos, $invalidos] as $pedido) {
            $this->postJson(route('metal-thursday.reservas.guardar', $reserva), $pedido)
                ->assertUnprocessable()->assertJsonValidationErrors('seccoes.0.mencoes');
            self::assertSame($originais, RascunhoMetalThursday::query()->sole()->dados);
            self::assertTrue($reserva->refresh()->estaPendente());
            $this->assertDatabaseCount('metal_thursdays', 0);
            $this->assertDatabaseCount('mencoes_seccoes', 0);
            $this->assertDatabaseCount('reservas_metal_thursday', 1);
        }
    }

    #[Test]
    public function lista_vazia_explicita_permite_finalizar_sem_mencoes(): void
    {
        [$autor, $reserva, $dados] = $this->preparar();
        $dados['seccoes'][0]['mencoes'] = [];
        $this->actingAs($autor, 'sessao')->post(route('metal-thursday.reservas.guardar', $reserva), $dados)
            ->assertRedirect(route('inicio'))->assertSessionHas('sucesso');
        self::assertTrue($reserva->refresh()->estaCumprida());
        $this->assertDatabaseCount('mencoes_seccoes', 0);
    }

    #[Test]
    public function eliminar_publicacao_desativa_mencoes_sem_afetar_outra_publicacao(): void
    {
        $autor = Utilizador::factory()->create();
        $destinatario = Utilizador::factory()->create(['nome' => 'Álvaro']);
        $this->actingAs($autor, 'sessao');
        $edicao = Edicao::factory()->comPeriodo(CarbonImmutable::parse('2026-01-01'), CarbonImmutable::parse('2026-01-31'))->create();
        $publicacao = MetalThursday::factory()->comAutor($autor)->comEdicao($edicao)->comData(CarbonImmutable::parse('2026-01-08'))->create();
        $seccao = SeccaoMetalThursday::factory()->paraMetalThursday($publicacao)->create(['descricao' => '@Álvaro']);
        $outra = MetalThursday::factory()->comEdicao($edicao)->comData(CarbonImmutable::parse('2026-01-15'))->create();
        $mencoes = [['utilizador_id' => $destinatario->id, 'inicio' => 0, 'comprimento' => 7]];
        DB::transaction(function () use ($autor, $publicacao, $seccao, $outra, $mencoes): void {
            $servico = app(ServicoMencoesUtilizadores::class);
            $servico->sincronizar($seccao, $autor, $mencoes);
            foreach ([$publicacao, $seccao, $outra] as $alvo) {
                $comentario = $alvo->comentarios()->create(['utilizador_id' => $autor->id, 'conteudo' => '@Álvaro']);
                $servico->sincronizar($comentario, $autor, $mencoes);
            }
        });
        $superadministrador = Utilizador::factory()->comPapel(PapelUtilizador::SuperAdministrador)->create();
        $this->actingAs($superadministrador, 'sessao')->deleteJson(route('metal-thursday.eliminar', $publicacao))->assertNoContent();
        $this->assertSoftDeleted('metal_thursdays', ['id' => $publicacao->id]);
        self::assertSame(2, DB::table('mencoes_comentarios')->whereNotNull('removida_em')->count());
        self::assertSame(1, DB::table('mencoes_comentarios')->whereNull('removida_em')->count());
        self::assertSame(1, DB::table('mencoes_seccoes')->whereNotNull('removida_em')->count());
        $this->assertDatabaseCount('mencoes_comentarios', 3);
    }

    #[Test]
    public function eliminar_seccao_desativa_tambem_as_mencoes_dos_comentarios(): void
    {
        $autor = Utilizador::factory()->create();
        $destinatario = Utilizador::factory()->create(['nome' => 'Álvaro']);
        $this->actingAs($autor, 'sessao');
        $edicao = Edicao::factory()->comPeriodo(CarbonImmutable::parse('2026-01-01'), CarbonImmutable::parse('2026-01-31'))->create();
        $tipo = TipoSeccao::factory()->semDetalhes()->create();
        $mencoes = [['utilizador_id' => $destinatario->id, 'inicio' => 0, 'comprimento' => 7]];
        $dados = [
            'edicao_id' => $edicao->id, 'data' => '2026-01-08', 'autor_id' => $autor->id,
            'proximo_nomeado_id' => $destinatario->id, 'seccoes' => [
                ['tipo_seccao_id' => $tipo->id, 'descricao' => '@Álvaro', 'mencoes' => $mencoes],
                ['tipo_seccao_id' => $tipo->id, 'descricao' => 'Outra secção.'],
            ],
        ];
        $persistencia = app(ServicoPersistenciaMetalThursday::class);
        $publicacao = $persistencia->criar($dados, $autor);
        $seccao = $publicacao->seccoes()->where('ordem', 1)->sole();
        DB::transaction(function () use ($autor, $seccao, $publicacao, $mencoes): void {
            foreach ([$seccao, $publicacao] as $alvo) {
                $comentario = $alvo->comentarios()->create(['utilizador_id' => $autor->id, 'conteudo' => '@Álvaro']);
                app(ServicoMencoesUtilizadores::class)->sincronizar($comentario, $autor, $mencoes);
            }
        });
        $dados['seccoes'][1]['id'] = $publicacao->seccoes()->where('ordem', 2)->sole()->id;
        $dados['seccoes'] = [$dados['seccoes'][1]];
        $persistencia->atualizar($publicacao, $dados, $autor);
        $this->assertSoftDeleted('seccoes_metal_thursday', ['id' => $seccao->id]);
        self::assertSame(1, DB::table('mencoes_comentarios')->whereNotNull('removida_em')->count());
        self::assertSame(1, DB::table('mencoes_comentarios')->whereNull('removida_em')->count());
        self::assertSame(1, DB::table('mencoes_seccoes')->whereNotNull('removida_em')->count());
    }

    /** @return array{Utilizador, ReservaMetalThursday, array<string, mixed>} */
    private function preparar(): array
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

        return [$autor, $reserva, $dados];
    }
}
