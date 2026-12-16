<?php

declare(strict_types=1);

namespace Tests\Feature\Http\Controllers\MetalThursday;

use App\Enumeracoes\PapelUtilizador;
use App\Models\Autenticacao\Utilizador;
use App\Models\MetalThursday\Edicao;
use App\Models\MetalThursday\MetalThursday;
use App\Models\MetalThursday\ReservaMetalThursday;
use App\Models\MetalThursday\SeccaoMetalThursday;
use App\Models\MetalThursday\TipoSeccao;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

/**
 * Testa as autorizações do administrador sobre preparações próprias e alheias.
 *
 * @since 2.0.0
 */
final class PreparacaoAdministradorMetalThursdayTest extends TestCase
{
    use RefreshDatabase;

    private Utilizador $administrador;

    private MetalThursday $metalThursday;

    private SeccaoMetalThursday $seccao;

    private ReservaMetalThursday $reserva;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();

        Notification::fake();

        $this->travelTo(
            CarbonImmutable::parse(
                '2026-09-03 12:00:00',
                'Europe/Lisbon',
            ),
        );

        $this->administrador = Utilizador::factory()
            ->comPapel(PapelUtilizador::Administrador)
            ->create();

        $data = CarbonImmutable::parse('2026-09-10');

        $edicao = Edicao::factory()
            ->comPeriodo(
                $data->startOfMonth(),
                $data->endOfMonth(),
            )
            ->create();

        $nomeado = Utilizador::factory()->create();

        $this->metalThursday = MetalThursday::factory()
            ->comData($data)
            ->comEdicao($edicao)
            ->comAutor($this->administrador)
            ->comProximoNomeado($nomeado)
            ->create([
                'criado_por_id' => $this->administrador->getKey(),
            ]);

        $this->reserva = ReservaMetalThursday::factory()
            ->comData($data)
            ->comResponsavel($this->administrador)
            ->comMetalThursday($this->metalThursday)
            ->create();

        ReservaMetalThursday::factory()
            ->comData($data->addWeek())
            ->comResponsavel($nomeado)
            ->create();

        $tipo = TipoSeccao::factory()
            ->semDetalhes()
            ->create();

        $this->seccao = SeccaoMetalThursday::factory()
            ->paraMetalThursday($this->metalThursday)
            ->doTipo($tipo)
            ->comConteudo('Conteúdo da preparação.')
            ->create();
    }

    #[Test]
    public function administrador_pre_visualiza_preparacao_propria(): void
    {
        $this->actingAs($this->administrador, 'sessao')
            ->get(route(
                'metal-thursday.detalhes',
                $this->metalThursday,
            ))
            ->assertOk();
    }

    #[Test]
    public function administrador_abre_edicao_com_autor_e_data_fixos(): void
    {
        $this->actingAs($this->administrador, 'sessao')
            ->get(route(
                'metal-thursday.editar',
                $this->metalThursday,
            ))
            ->assertOk()
            ->assertViewHas('podeSelecionarAutor', false)
            ->assertViewHas('podeAlterarData', false);
    }

    #[Test]
    public function administrador_atualiza_conteudo_da_preparacao_propria(): void
    {
        $this->actingAs($this->administrador, 'sessao')
            ->patchJson(
                route(
                    'metal-thursday.atualizar',
                    $this->metalThursday,
                ),
                $this->obterDadosEdicao(),
            )
            ->assertOk();

        $this->assertDatabaseHas('seccoes_metal_thursday', [
            'id' => $this->seccao->getKey(),
            'descricao' => 'Conteúdo atualizado.',
        ]);

        $this->confirmarIdentidadePreservada();
    }

    #[Test]
    #[TestWith(['autor_id'])]
    #[TestWith(['data'])]
    public function administrador_nao_adultera_identidade_da_preparacao(
        string $campo,
    ): void {
        $dados = $this->obterDadosEdicao();

        $dados[$campo] = $campo === 'autor_id'
            ? Utilizador::factory()->create()->getKey()
            : '2026-09-24';

        $this->actingAs($this->administrador, 'sessao')
            ->patchJson(
                route(
                    'metal-thursday.atualizar',
                    $this->metalThursday,
                ),
                $dados,
            )
            ->assertUnprocessable()
            ->assertJsonValidationErrors([$campo]);

        $this->confirmarIdentidadePreservada();

        $this->assertDatabaseHas('seccoes_metal_thursday', [
            'id' => $this->seccao->getKey(),
            'descricao' => 'Conteúdo da preparação.',
        ]);
    }

    #[Test]
    public function administrador_nao_acede_a_preparacao_alheia(): void
    {
        $outroAdministrador = Utilizador::factory()
            ->comPapel(PapelUtilizador::Administrador)
            ->create();

        $this->actingAs($outroAdministrador, 'sessao');

        $this->get(route(
            'metal-thursday.detalhes',
            $this->metalThursday,
        ))->assertNotFound();

        $this->get(route(
            'metal-thursday.editar',
            $this->metalThursday,
        ))->assertForbidden();

        $this->patchJson(
            route(
                'metal-thursday.atualizar',
                $this->metalThursday,
            ),
            $this->obterDadosEdicao(),
        )->assertForbidden();

        $this->confirmarIdentidadePreservada();
    }

    #[Test]
    public function administrador_com_reserva_nao_acede_a_criacao_generica(): void
    {
        ReservaMetalThursday::factory()
            ->comData(CarbonImmutable::parse('2026-09-24'))
            ->comResponsavel($this->administrador)
            ->create();

        $this->actingAs($this->administrador, 'sessao');

        $this->get(route(
            'metal-thursday.criar',
        ))->assertForbidden();

        $this->postJson(
            route('metal-thursday.guardar'),
            [],
        )->assertForbidden();
    }

    /**
     * @return array<string, mixed>
     */
    private function obterDadosEdicao(): array
    {
        return [
            'versao_edicao' => $this->metalThursday->versao_edicao,
            'edicao_id' => $this->metalThursday->edicao_id,
            'data' => '2026-09-10',
            'nome' => null,
            'autor_id' => $this->administrador->getKey(),
            'proximo_nomeado_id' => $this->metalThursday->proximo_nomeado_id,
            'seccoes' => [
                [
                    'id' => $this->seccao->getKey(),
                    'tipo_seccao_id' => $this->seccao->tipo_seccao_id,
                    'descricao' => 'Conteúdo atualizado.',
                ],
            ],
        ];
    }

    private function confirmarIdentidadePreservada(): void
    {
        $this->assertDatabaseHas('metal_thursdays', [
            'id' => $this->metalThursday->getKey(),
            'autor_id' => $this->administrador->getKey(),
            'data' => '2026-09-10',
        ]);

        $this->assertDatabaseHas('reservas_metal_thursday', [
            'id' => $this->reserva->getKey(),
            'responsavel_id' => $this->administrador->getKey(),
            'metal_thursday_id' => $this->metalThursday->getKey(),
            'data' => '2026-09-10',
        ]);
    }
}
