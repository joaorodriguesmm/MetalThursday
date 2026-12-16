<?php

declare(strict_types=1);

namespace Tests\Feature\Http\Controllers\MetalThursday;

use App\Enumeracoes\PapelUtilizador;
use App\Models\Autenticacao\Utilizador;
use App\Models\MetalThursday\Edicao;
use App\Models\MetalThursday\MetalThursday;
use App\Models\MetalThursday\RascunhoMetalThursday;
use App\Models\MetalThursday\ReservaMetalThursday;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

/**
 * Testa a apresentação das reservas pendentes na listagem principal.
 *
 * @since 2.0.0
 */
final class ListagemReservasMetalThursdayTest extends TestCase
{
    use RefreshDatabase;

    /**
     * Prepara cada teste sem depender dos ficheiros produzidos pelo Vite.
     *
     * @since 2.0.0
     */
    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
    }

    /**
     * Confirma que as reservas futuras permanecem na área operacional
     * e que os atrasos integram a listagem principal.
     *
     * @since 2.0.0
     */
    #[Test]
    public function superadministrador_ve_reservas_futuras_e_atrasos_em_areas_distintas(): void
    {
        $responsavelPrimeira = Utilizador::factory()
            ->create([
                'nome' => 'Responsável Primeiro',
            ]);

        $responsavelSegunda = Utilizador::factory()
            ->create([
                'nome' => 'Responsável Segundo',
            ]);

        ReservaMetalThursday::factory()
            ->comData(
                CarbonImmutable::parse(
                    '2026-08-27',
                ),
            )
            ->comResponsavel(
                $responsavelSegunda,
            )
            ->create();

        ReservaMetalThursday::factory()
            ->comData(
                CarbonImmutable::parse(
                    '2026-08-20',
                ),
            )
            ->comResponsavel(
                $responsavelPrimeira,
            )
            ->create();

        $this->travelTo(
            CarbonImmutable::parse(
                '2026-08-21 12:00:00',
                'Europe/Lisbon',
            ),
        );

        $superAdministrador = Utilizador::factory()
            ->comPapel(PapelUtilizador::SuperAdministrador)
            ->create();

        $resposta = $this
            ->actingAs(
                $superAdministrador,
                'sessao',
            )
            ->get(
                route(
                    'inicio',
                ),
            );

        $resposta
            ->assertOk()
            ->assertSee(
                'MetalThursdays por publicar',
            )
            ->assertSeeHtml('data-total-resultados="1"')
            ->assertSeeInOrder([
                'MetalThursdays por publicar',
                'MetalThursday de',
                '27/08/2026',
                'Por preparar',
                'Responsável Segundo',
                'Pesquisar, filtrar e ordenar',
                'MetalThursday de',
                '20/08/2026',
                'Em atraso',
                'Por preparar',
                'Responsável Primeiro',
                '1 dia de atraso',
            ]);

        foreach (['20/08/2026', '27/08/2026'] as $data) {
            self::assertSame(
                1,
                substr_count($resposta->getContent(), $data),
            );
        }

        self::assertSame(
            0,
            substr_count(
                $resposta->getContent(),
                'Preparar MetalThursday',
            ),
        );
    }

    /**
     * Confirma que uma reserva alheia apenas se torna visível quando
     * entra em atraso, sem disponibilizar ações de preparação.
     *
     * @since 2.0.0
     */
    #[Test]
    public function utilizador_ve_atraso_alheio_sem_poder_preparar(): void
    {
        $utilizadorAutenticado = Utilizador::factory()->create();

        $responsavel = Utilizador::factory()->create([
            'nome' => 'Responsável da Reserva',
        ]);

        $reserva = ReservaMetalThursday::factory()
            ->comData(CarbonImmutable::parse('2026-08-27'))
            ->comResponsavel($responsavel)
            ->create();

        $marcador = 'id="reserva-metal-thursday-'.$reserva->getKey().'"';

        $ligacaoPreparacao = 'href="'.route(
            'metal-thursday.reservas.preparar',
            $reserva,
        ).'"';

        $this->actingAs($utilizadorAutenticado, 'sessao');

        foreach (['2026-08-26', '2026-08-27'] as $data) {
            $this->travelTo(
                CarbonImmutable::parse(
                    $data.' 12:00:00',
                    'Europe/Lisbon',
                ),
            );

            $this->get(route('inicio'))
                ->assertOk()
                ->assertSeeHtml('data-total-resultados="0"')
                ->assertDontSeeHtml($marcador)
                ->assertDontSeeHtml($ligacaoPreparacao);
        }

        $this->travelTo(
            CarbonImmutable::parse(
                '2026-08-28 12:00:00',
                'Europe/Lisbon',
            ),
        );

        $resposta = $this->get(route('inicio'));

        $resposta
            ->assertOk()
            ->assertSeeHtml('data-total-resultados="1"')
            ->assertSeeHtml($marcador)
            ->assertSee('Responsável da Reserva')
            ->assertSee('Em atraso')
            ->assertSee('1 dia de atraso')
            ->assertDontSee('MetalThursdays por publicar')
            ->assertDontSee('Por preparar')
            ->assertDontSee('Rascunho')
            ->assertDontSee('Preparar MetalThursday')
            ->assertDontSeeHtml($ligacaoPreparacao);

        self::assertSame(
            1,
            substr_count($resposta->getContent(), $marcador),
        );

        $this->get(route(
            'metal-thursday.reservas.preparar',
            $reserva,
        ))->assertForbidden();
    }

    /**
     * Confirma que uma reserva sem responsável continua visível para que o
     * estado de atribuição não fique oculto.
     *
     * @since 2.0.0
     */
    #[Test]
    public function superadministrador_ve_reserva_sem_responsavel(): void
    {
        $superAdministrador = Utilizador::factory()
            ->comPapel(PapelUtilizador::SuperAdministrador)
            ->create();

        ReservaMetalThursday::factory()
            ->comData(
                CarbonImmutable::parse(
                    '2026-08-27',
                ),
            )
            ->semResponsavel()
            ->create();

        $this
            ->actingAs(
                $superAdministrador,
                'sessao',
            )
            ->get(
                route(
                    'inicio',
                ),
            )
            ->assertOk()
            ->assertSee(
                '27/08/2026',
            )
            ->assertSee(
                'Por atribuir',
            )
            ->assertDontSee(
                'Preparar MetalThursday',
            );
    }

    /**
     * Confirma que reservas já cumpridas não regressam à área das
     * MetalThursdays por publicar.
     *
     * @since 2.0.0
     */
    #[Test]
    public function listagem_nao_apresenta_reserva_ja_cumprida(): void
    {
        $utilizador = Utilizador::factory()
            ->create();

        $dataCumprida = CarbonImmutable::parse(
            '2026-08-13',
        );

        $edicao = Edicao::factory()
            ->comPeriodo(
                $dataCumprida->startOfMonth(),
                $dataCumprida->endOfMonth(),
            )
            ->create();

        $metalThursday = MetalThursday::factory()
            ->comData(
                $dataCumprida,
            )
            ->comEdicao(
                $edicao,
            )
            ->comAutor(
                $utilizador,
            )
            ->create();

        $reservaCumprida = ReservaMetalThursday::factory()
            ->comMetalThursday(
                $metalThursday,
            )
            ->comResponsavel(
                $utilizador,
            )
            ->create();

        $reservaPendente = ReservaMetalThursday::factory()
            ->comData(
                CarbonImmutable::parse(
                    '2026-08-20',
                ),
            )
            ->comResponsavel(
                $utilizador,
            )
            ->create();

        $this
            ->actingAs(
                $utilizador,
                'sessao',
            )
            ->get(
                route(
                    'inicio',
                ),
            )
            ->assertOk()
            ->assertDontSeeHtml(
                'id="reserva-metal-thursday-'.$reservaCumprida->getKey().'"',
            )
            ->assertSeeHtml(
                'id="reserva-metal-thursday-'.$reservaPendente->getKey().'"',
            );
    }

    /**
     * Confirma que uma reserva com rascunho apresenta o estado e a ação de
     * continuação da preparação.
     *
     * @since 2.0.0
     */
    #[Test]
    public function listagem_identifica_reserva_como_rascunho(): void
    {
        $responsavel =
            Utilizador::factory()
                ->create([
                    'nome' => 'Responsável do Rascunho',
                ]);

        $reserva =
            ReservaMetalThursday::factory()
                ->comData(
                    CarbonImmutable::parse(
                        '2026-08-27',
                    ),
                )
                ->comResponsavel(
                    $responsavel,
                )
                ->create();

        RascunhoMetalThursday::factory()
            ->comReserva(
                $reserva,
            )
            ->create();

        $this->travelTo(
            CarbonImmutable::parse(
                '2026-08-21 12:00:00',
                'Europe/Lisbon',
            ),
        );

        $this
            ->actingAs(
                $responsavel,
                'sessao',
            )
            ->get(
                route(
                    'inicio',
                ),
            )
            ->assertOk()
            ->assertSeeHtml(
                'id="reserva-metal-thursday-'.$reserva->getKey().'"',
            )
            ->assertSee(
                'Rascunho',
            )
            ->assertSee(
                'Continuar preparação',
            )
            ->assertSeeHtml(
                'href="'.
                    route(
                        'metal-thursday.reservas.preparar',
                        $reserva,
                    ).
                    '"',
            );
    }

    /**
     * Confirma que uma MetalThursday futura finalizada continua na área
     * operacional para o respetivo autor.
     *
     * @since 2.0.0
     */
    #[Test]
    #[TestWith([PapelUtilizador::Utilizador])]
    #[TestWith([PapelUtilizador::Administrador])]
    public function autor_ve_metal_thursday_preparada_com_acao_de_edicao(PapelUtilizador $papel): void
    {
        $autor =
            Utilizador::factory()
                ->comPapel($papel)
                ->create([
                    'nome' => 'Autor da Preparada',
                ]);

        $data =
            CarbonImmutable::parse(
                '2026-08-27',
            );

        $edicao =
            Edicao::factory()
                ->comPeriodo(
                    $data->startOfMonth(),
                    $data->endOfMonth(),
                )
                ->create();

        $metalThursday =
            MetalThursday::factory()
                ->comData(
                    $data,
                )
                ->comEdicao(
                    $edicao,
                )
                ->comAutor(
                    $autor,
                )
                ->create();

        $reserva =
            ReservaMetalThursday::factory()
                ->comData(
                    $data,
                )
                ->comResponsavel(
                    $autor,
                )
                ->comMetalThursday(
                    $metalThursday,
                )
                ->create();

        $this->travelTo(
            CarbonImmutable::parse(
                '2026-08-21 12:00:00',
                'Europe/Lisbon',
            ),
        );

        $this
            ->actingAs(
                $autor,
                'sessao',
            )
            ->get(
                route(
                    'inicio',
                ),
            )
            ->assertOk()
            ->assertDontSeeHtml(
                'id="reserva-metal-thursday-'.$reserva->getKey().'"',
            )
            ->assertSeeHtml(
                'id="metal-thursday-preparada-'.$metalThursday->getKey().'"',
            )
            ->assertSee(
                'Preparada',
            )
            ->assertSee(
                'Autor da Preparada',
            )
            ->assertSee(
                'Editar preparação',
            )
            ->assertSee(
                'Pré-visualizar',
            )
            ->assertSeeHtml(
                'href="'.
                    route(
                        'metal-thursday.detalhes',
                        $metalThursday,
                    ).
                    '"',
            )
            ->assertSeeHtml(
                'href="'.
                    route(
                        'metal-thursday.editar',
                        $metalThursday,
                    ).
                    '"',
            );
    }

    /**
     * Confirma que uma MetalThursday preparada não é exposta por esta área
     * operacional a um utilizador sem autorização para a alterar.
     *
     * @since 2.0.0
     */
    #[Test]
    #[TestWith([PapelUtilizador::Utilizador])]
    #[TestWith([PapelUtilizador::Administrador])]
    public function utilizador_sem_permissao_nao_ve_metal_thursday_preparada(PapelUtilizador $papel): void
    {
        $autor =
            Utilizador::factory()
                ->create();

        $outroUtilizador =
            Utilizador::factory()
                ->comPapel($papel)
                ->create();

        $data =
            CarbonImmutable::parse(
                '2026-08-27',
            );

        $edicao =
            Edicao::factory()
                ->comPeriodo(
                    $data->startOfMonth(),
                    $data->endOfMonth(),
                )
                ->create();

        $metalThursday =
            MetalThursday::factory()
                ->comData(
                    $data,
                )
                ->comEdicao(
                    $edicao,
                )
                ->comAutor(
                    $autor,
                )
                ->create();

        ReservaMetalThursday::factory()
            ->comData(
                $data,
            )
            ->comResponsavel(
                $autor,
            )
            ->comMetalThursday(
                $metalThursday,
            )
            ->create();

        $this->travelTo(
            CarbonImmutable::parse(
                '2026-08-21 12:00:00',
                'Europe/Lisbon',
            ),
        );

        $this
            ->actingAs(
                $outroUtilizador,
                'sessao',
            )
            ->get(
                route(
                    'inicio',
                ),
            )
            ->assertOk()
            ->assertDontSeeHtml(
                'id="metal-thursday-preparada-'.$metalThursday->getKey().'"',
            )
            ->assertDontSee(
                'Editar preparação',
            );
    }
}
