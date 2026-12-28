<?php

declare(strict_types=1);

namespace Tests\Feature\Http\Controllers\MetalThursday;

use App\Enumeracoes\PapelUtilizador;
use App\Models\Autenticacao\Utilizador;
use App\Models\Geografia\OrigemGeografica;
use App\Models\MetalThursday\Edicao;
use App\Models\MetalThursday\MetalThursday;
use App\Models\MetalThursday\ReservaMetalThursday;
use App\Models\MetalThursday\SeccaoMetalThursday;
use App\Models\MetalThursday\TipoSeccao;
use App\Models\Musica\Artista;
use App\Models\Musica\Genero;
use App\Models\Musica\Lancamento;
use App\Servicos\MetalThursday\ServicoPersistenciaMetalThursday;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Notification;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

/**
 * Testa os pedidos HTTP associados às MetalThursdays.
 *
 * @since 2.0.0
 */
final class ControladorMetalThursdayTest extends TestCase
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
     * Confirma que a edição deixou de ser selecionável pelo utilizador.
     *
     * @since 2.0.0
     */
    #[Test]
    public function formulario_criacao_nao_apresenta_seletor_manual_de_edicao(): void
    {
        $administrador = Utilizador::factory()
            ->comPapel(
                PapelUtilizador::Administrador,
            )
            ->create();

        $this->actingAs(
            Utilizador::factory()->comPapel(PapelUtilizador::SuperAdministrador)->create(),
            'sessao',
        );

        $edicao = $this->criarEdicao();

        $this->get(
            route(
                'metal-thursday.criar',
            ),
        )
            ->assertOk()
            ->assertSeeHtml(
                'id="edicao-metal-thursday"',
            )
            ->assertDontSeeHtml(
                'name="edicao_id"',
            )
            ->assertSee(
                'A edição é determinada automaticamente pela data da MetalThursday.',
            )
            ->assertSeeHtml(
                'id="dados-edicoes-metal-thursday"',
            )
            ->assertSeeHtml(
                'data-edicao-identificador="'.$edicao->getKey().'"',
            )
            ->assertSeeHtml(
                'data-edicao-inicio="2026-01-01"',
            )
            ->assertSeeHtml(
                'data-edicao-fim="2026-01-31"',
            )
            ->assertSeeHtml(
                'name="seccoes[__INDICE_SECCAO__][tipo_seccao_id]"',
            )
            ->assertDontSeeHtml(
                'name="seccoes[__INDICE_SECCAO__][tipo_secao_id]"',
            )
            ->assertSeeHtml(
                'data-estado-seccoes',
            )
            ->assertSeeHtml(
                'data-estado-faixas-lancamento',
            );
    }

    /**
     * Confirma que o formulário de criação apresenta os tipos de secção
     * segundo a ordem funcional configurada.
     *
     * @since 2.0.0
     */
    #[Test]
    public function formulario_criacao_apresenta_tipos_seccao_pela_ordem_configurada(): void
    {
        $administrador = Utilizador::factory()
            ->comPapel(
                PapelUtilizador::Administrador,
            )
            ->create();

        $this->actingAs(
            Utilizador::factory()->comPapel(PapelUtilizador::SuperAdministrador)->create(),
            'sessao',
        );

        TipoSeccao::factory()
            ->comDados(
                'tipo_primeiro',
                'Zulu',
                'Primeiro tipo.',
            )
            ->naOrdem(
                1,
            )
            ->create();

        TipoSeccao::factory()
            ->comDados(
                'tipo_segundo',
                'Alfa',
                'Segundo tipo.',
            )
            ->naOrdem(
                2,
            )
            ->create();

        TipoSeccao::factory()
            ->comDados(
                'tipo_terceiro',
                'Mike',
                'Terceiro tipo.',
            )
            ->naOrdem(
                3,
            )
            ->create();

        $this->get(
            route(
                'metal-thursday.criar',
            ),
        )
            ->assertOk()
            ->assertSeeInOrder([
                'Zulu',
                'Alfa',
                'Mike',
            ]);
    }

    /**
     * Confirma que um utilizador comum recebe o próprio autor fixo.
     *
     * @since 2.0.0
     */
    #[Test]
    public function formulario_criacao_utilizador_comum_fixa_autor_autenticado(): void
    {
        $utilizador = $this->criarUtilizador();

        $reserva = $this->criarReservaPendente(
            $utilizador,
        );

        $this->actingAs(
            $utilizador,
            'sessao',
        );

        $resposta = $this->get(
            route(
                'metal-thursday.reservas.preparar',
                $reserva,
            ),
        )
            ->assertOk()
            ->assertSee(
                $utilizador->nome,
            )
            ->assertSeeHtml(
                'readonly',
            );

        $html = (string) $resposta->getContent();

        $this->assertMatchesRegularExpression(
            '~<input\b[^>]*\bid="autor-metal-thursday"[^>]*\breadonly\b[^>]*>~',
            $html,
        );

        $this->assertDoesNotMatchRegularExpression(
            '~<select\b[^>]*\bid="autor-metal-thursday"[^>]*>~',
            $html,
        );
    }

    /**
     * Confirma que um administrador pode selecionar o autor.
     *
     * @since 2.0.0
     */
    #[Test]
    public function formulario_criacao_superadministrador_permite_selecionar_autor(): void
    {
        $administrador = Utilizador::factory()
            ->comPapel(
                PapelUtilizador::Administrador,
            )
            ->create();

        $autor = $this->criarUtilizador();

        $this->actingAs(
            Utilizador::factory()->comPapel(PapelUtilizador::SuperAdministrador)->create(),
            'sessao',
        );

        $resposta = $this->get(
            route(
                'metal-thursday.criar',
            ),
        )
            ->assertOk()
            ->assertSee(
                $autor->nome,
            );

        $html = (string) $resposta->getContent();

        $this->assertMatchesRegularExpression(
            '~<select\b[^>]*\bid="autor-metal-thursday"[^>]*\bname="autor_id"[^>]*\brequired\b[^>]*>~',
            $html,
        );

        $this->assertDoesNotMatchRegularExpression(
            '~<input\b[^>]*\bid="autor-metal-thursday"[^>]*\breadonly\b[^>]*>~',
            $html,
        );
    }

    /**
     * Confirma que um utilizador comum recebe a data da reserva pendente.
     *
     * @since 2.0.0
     */
    #[Test]
    public function formulario_criacao_utilizador_comum_fixa_data_da_reserva(): void
    {
        $utilizador = $this->criarUtilizador();

        $reserva = ReservaMetalThursday::factory()
            ->comData(
                CarbonImmutable::parse(
                    '2026-01-15',
                ),
            )
            ->comResponsavel(
                $utilizador,
            )
            ->create();

        $this->actingAs(
            $utilizador,
            'sessao',
        );

        $this->get(
            route(
                'metal-thursday.reservas.preparar',
                $reserva,
            ),
        )
            ->assertOk()
            ->assertSeeHtml(
                'value="2026-01-15"',
            )
            ->assertSeeHtml(
                'aria-readonly="true"',
            )
            ->assertSee(
                'A data corresponde à tua reserva pendente e não pode ser alterada.',
            );
    }

    /**
     * Confirma que um administrador pode escolher a data na criação.
     *
     * @since 2.0.0
     */
    #[Test]
    public function formulario_criacao_superadministrador_permite_alterar_data(): void
    {
        $administrador = Utilizador::factory()
            ->comPapel(
                PapelUtilizador::Administrador,
            )
            ->create();

        $this->actingAs(
            Utilizador::factory()->comPapel(PapelUtilizador::SuperAdministrador)->create(),
            'sessao',
        );

        $this->get(
            route(
                'metal-thursday.criar',
            ),
        )
            ->assertOk()
            ->assertDontSeeHtml(
                'aria-readonly="true"',
            )
            ->assertDontSee(
                'A data é definida automaticamente como a data atual.',
            );
    }

    /**
     * Confirma que um utilizador comum não pode falsificar a data reservada.
     *
     * @since 2.0.0
     */
    #[Test]
    public function preparacao_reserva_ignora_data_adulterada(): void
    {
        Notification::fake();

        $utilizador = $this->criarUtilizador();
        $proximoNomeado = $this->criarUtilizador();

        $reserva = ReservaMetalThursday::factory()
            ->comData(
                CarbonImmutable::parse(
                    '2026-01-15',
                ),
            )
            ->comResponsavel(
                $utilizador,
            )
            ->create();

        $this->actingAs(
            $utilizador,
            'sessao',
        );

        $this->criarEdicao();

        $tipoSeccao = TipoSeccao::factory()
            ->semDetalhes()
            ->create();

        $this->postJson(
            route(
                'metal-thursday.reservas.guardar',
                $reserva,
            ),
            [
                'data' => '2026-01-16',

                'nome' => null,

                'autor_id' => $utilizador->getKey(),

                'proximo_nomeado_id' => $proximoNomeado->getKey(),

                'seccoes' => [
                    [
                        'id' => null,

                        'tipo_seccao_id' => $tipoSeccao->getKey(),

                        'descricao' => 'Secção de teste.',
                    ],
                ],
            ],
        )
            ->assertCreated()
            ->assertJsonPath(
                'metal_thursday.data',
                '2026-01-15',
            );

        $this->assertDatabaseHas(
            'metal_thursdays',
            [
                'data' => '2026-01-15',

                'autor_id' => $utilizador->getKey(),
            ],
        );

        $this->assertDatabaseMissing(
            'metal_thursdays',
            [
                'data' => '2026-01-16',
            ],
        );
    }

    /**
     * Confirma que utilizadores suspensos não são apresentados nas opções
     * disponíveis ao administrador.
     *
     * @since 2.0.0
     */
    #[Test]
    public function formulario_criacao_nao_apresenta_utilizador_suspenso(): void
    {
        $administrador = Utilizador::factory()
            ->comPapel(
                PapelUtilizador::Administrador,
            )
            ->create();

        $superAdministrador = Utilizador::factory()
            ->comPapel(
                PapelUtilizador::SuperAdministrador,
            )
            ->create();

        $utilizadorAtivo = Utilizador::factory()
            ->create([
                'nome' => 'Utilizador Ativo',
            ]);

        $utilizadorSuspenso = Utilizador::factory()
            ->suspensoPor(
                $superAdministrador,
            )
            ->create([
                'nome' => 'Utilizador Suspenso',
            ]);

        $this->actingAs(
            $superAdministrador,
            'sessao',
        );

        $this->get(
            route(
                'metal-thursday.criar',
            ),
        )
            ->assertOk()
            ->assertSee(
                $utilizadorAtivo->nome,
            )
            ->assertDontSee(
                $utilizadorSuspenso->nome,
            );
    }

    /**
     * Confirma que um administrador não pode definir o superadministrador
     * como autor através de um pedido manipulado.
     *
     * @since 2.0.0
     */
    #[Test]
    public function administrador_nao_pode_criar_por_pedido_direto(): void
    {
        Notification::fake();

        $administrador = Utilizador::factory()
            ->comPapel(
                PapelUtilizador::Administrador,
            )
            ->create();

        $superAdministrador = Utilizador::factory()
            ->comPapel(
                PapelUtilizador::SuperAdministrador,
            )
            ->create();

        $proximoNomeado = $this->criarUtilizador();

        $this->actingAs(
            $administrador,
            'sessao',
        );

        $this->criarEdicao();

        $tipoSeccao = TipoSeccao::factory()
            ->semDetalhes()
            ->create();

        $this->postJson(
            route(
                'metal-thursday.guardar',
            ),
            [
                'data' => '2026-01-19',

                'nome' => null,

                'autor_id' => $superAdministrador->getKey(),

                'proximo_nomeado_id' => $proximoNomeado->getKey(),

                'seccoes' => [
                    [
                        'id' => null,

                        'tipo_seccao_id' => $tipoSeccao->getKey(),

                        'descricao' => 'Secção de teste.',
                    ],
                ],
            ],
        )
            ->assertForbidden();

        $this->assertDatabaseMissing(
            'metal_thursdays',
            [
                'data' => '2026-01-19',
            ],
        );
    }

    /**
     * Confirma que o superadministrador não pode ser definido como próximo
     * nomeado através de um pedido manipulado.
     *
     * @since 2.0.0
     */
    #[Test]
    public function nao_pode_definir_superadministrador_como_proximo_nomeado(): void
    {
        Notification::fake();

        $utilizador = $this->criarUtilizador();

        $reserva = $this->criarReservaPendente(
            $utilizador,
        );

        $superAdministrador = Utilizador::factory()
            ->comPapel(
                PapelUtilizador::SuperAdministrador,
            )
            ->create();

        $this->actingAs(
            $utilizador,
            'sessao',
        );

        $this->criarEdicao();

        $tipoSeccao = TipoSeccao::factory()
            ->semDetalhes()
            ->create();

        $this->postJson(
            route(
                'metal-thursday.reservas.guardar',
                $reserva,
            ),
            [
                'data' => '2026-01-15',

                'nome' => null,

                'autor_id' => $utilizador->getKey(),

                'proximo_nomeado_id' => $superAdministrador->getKey(),

                'seccoes' => [
                    [
                        'id' => null,

                        'tipo_seccao_id' => $tipoSeccao->getKey(),

                        'descricao' => 'Secção de teste.',
                    ],
                ],
            ],
        )
            ->assertUnprocessable()
            ->assertJsonValidationErrors([
                'proximo_nomeado_id',
            ])
            ->assertJsonPath(
                'errors.proximo_nomeado_id.0',
                'O próximo nomeado selecionado não existe ou não está disponível.',
            );

        $this->assertDatabaseMissing(
            'metal_thursdays',
            [
                'data' => '2026-01-15',
            ],
        );
    }

    /**
     * Confirma que um administrador não pode definir um utilizador suspenso
     * como autor através de um pedido manipulado.
     *
     * @since 2.0.0
     */
    #[Test]
    public function superadministrador_nao_pode_definir_utilizador_suspenso_como_autor(): void
    {
        Notification::fake();

        $administrador = Utilizador::factory()
            ->comPapel(
                PapelUtilizador::Administrador,
            )
            ->create();

        $superAdministrador = Utilizador::factory()
            ->comPapel(
                PapelUtilizador::SuperAdministrador,
            )
            ->create();

        $autorSuspenso = Utilizador::factory()
            ->suspensoPor(
                $superAdministrador,
            )
            ->create();

        $proximoNomeado = $this->criarUtilizador();

        $this->actingAs(
            $superAdministrador,
            'sessao',
        );

        $this->criarEdicao();

        $tipoSeccao = TipoSeccao::factory()
            ->semDetalhes()
            ->create();

        $this->postJson(
            route(
                'metal-thursday.guardar',
            ),
            [
                'data' => '2026-01-22',

                'nome' => null,

                'autor_id' => $autorSuspenso->getKey(),

                'proximo_nomeado_id' => $proximoNomeado->getKey(),

                'seccoes' => [
                    [
                        'id' => null,

                        'tipo_seccao_id' => $tipoSeccao->getKey(),

                        'descricao' => 'Secção de teste.',
                    ],
                ],
            ],
        )
            ->assertUnprocessable()
            ->assertJsonValidationErrors([
                'autor_id',
            ])
            ->assertJsonPath(
                'errors.autor_id.0',
                'O autor selecionado não existe ou não está disponível.',
            );

        $this->assertDatabaseMissing(
            'metal_thursdays',
            [
                'data' => '2026-01-22',
            ],
        );
    }

    /**
     * Confirma que um utilizador suspenso não pode ser definido como próximo
     * nomeado através de um pedido manipulado.
     *
     * @since 2.0.0
     */
    #[Test]
    public function nao_pode_definir_utilizador_suspenso_como_proximo_nomeado(): void
    {
        Notification::fake();

        $utilizador = $this->criarUtilizador();

        $reserva = $this->criarReservaPendente(
            $utilizador,
        );

        $superAdministrador = Utilizador::factory()
            ->comPapel(
                PapelUtilizador::SuperAdministrador,
            )
            ->create();

        $proximoNomeadoSuspenso = Utilizador::factory()
            ->suspensoPor(
                $superAdministrador,
            )
            ->create();

        $this->actingAs(
            $utilizador,
            'sessao',
        );

        $this->criarEdicao();

        $tipoSeccao = TipoSeccao::factory()
            ->semDetalhes()
            ->create();

        $this->postJson(
            route(
                'metal-thursday.reservas.guardar',
                $reserva,
            ),
            [
                'data' => '2026-01-15',

                'nome' => null,

                'autor_id' => $utilizador->getKey(),

                'proximo_nomeado_id' => $proximoNomeadoSuspenso->getKey(),

                'seccoes' => [
                    [
                        'id' => null,

                        'tipo_seccao_id' => $tipoSeccao->getKey(),

                        'descricao' => 'Secção de teste.',
                    ],
                ],
            ],
        )
            ->assertUnprocessable()
            ->assertJsonValidationErrors([
                'proximo_nomeado_id',
            ])
            ->assertJsonPath(
                'errors.proximo_nomeado_id.0',
                'O próximo nomeado selecionado não existe ou não está disponível.',
            );

        $this->assertDatabaseMissing(
            'metal_thursdays',
            [
                'data' => '2026-01-15',
            ],
        );
    }

    /**
     * Confirma que um utilizador comum não pode falsificar o autor.
     *
     * @since 2.0.0
     */
    #[Test]
    public function preparacao_reserva_ignora_autor_adulterado(): void
    {
        Notification::fake();

        $utilizador = $this->criarUtilizador();

        $reserva = $this->criarReservaPendente(
            $utilizador,
        );

        $autorFalsificado = $this->criarUtilizador();
        $proximoNomeado = $this->criarUtilizador();

        $this->actingAs(
            $utilizador,
            'sessao',
        );

        $edicao = $this->criarEdicao();

        $tipoSeccao = TipoSeccao::factory()
            ->semDetalhes()
            ->create();

        $this->postJson(
            route(
                'metal-thursday.reservas.guardar',
                $reserva,
            ),
            [
                'edicao_id' => $edicao->getKey(),

                'data' => '2026-01-15',

                'nome' => null,

                'autor_id' => $autorFalsificado->getKey(),

                'proximo_nomeado_id' => $proximoNomeado->getKey(),

                'seccoes' => [
                    [
                        'id' => null,

                        'tipo_seccao_id' => $tipoSeccao->getKey(),

                        'descricao' => 'Secção de teste.',
                    ],
                ],
            ],
        )
            ->assertCreated();

        $this->assertDatabaseHas(
            'metal_thursdays',
            [
                'data' => '2026-01-15',

                'autor_id' => $utilizador->getKey(),
            ],
        );

        $this->assertDatabaseMissing(
            'metal_thursdays',
            [
                'data' => '2026-01-15',

                'autor_id' => $autorFalsificado->getKey(),
            ],
        );
    }

    /**
     * Confirma que um utilizador comum não pode alterar a data durante a edição.
     *
     * @since 2.0.0
     */
    #[Test]
    public function utilizador_comum_nao_pode_alterar_data_na_edicao(): void
    {
        Notification::fake();

        $utilizador = $this->criarUtilizador();
        $proximoNomeado = $this->criarUtilizador();

        $this->actingAs(
            $utilizador,
            'sessao',
        );

        $edicao = $this->criarEdicao();

        $metalThursday = MetalThursday::factory()
            ->comData(
                CarbonImmutable::parse(
                    '2026-01-18',
                ),
            )
            ->comEdicao(
                $edicao,
            )
            ->comAutor(
                $utilizador,
            )
            ->comProximoNomeado(
                $proximoNomeado,
            )
            ->create();

        $tipoSeccao = TipoSeccao::factory()
            ->semDetalhes()
            ->create();

        $this->patchJson(
            route(
                'metal-thursday.atualizar',
                $metalThursday,
            ),
            [
                'versao_edicao' => $metalThursday->versao_edicao,
                'data' => '2026-01-19',

                'nome' => null,

                'autor_id' => $utilizador->getKey(),

                'proximo_nomeado_id' => $proximoNomeado->getKey(),

                'seccoes' => [
                    [
                        'id' => null,

                        'tipo_seccao_id' => $tipoSeccao->getKey(),

                        'descricao' => 'Secção de teste.',
                    ],
                ],
            ],
        )
            ->assertUnprocessable()
            ->assertJsonValidationErrors([
                'data',
            ])
            ->assertJsonPath(
                'errors.data.0',
                'Não tens permissão para alterar a data da MetalThursday.',
            );

        $this->assertDatabaseHas(
            'metal_thursdays',
            [
                'id' => $metalThursday->getKey(),

                'data' => '2026-01-18',
            ],
        );

        $this->assertDatabaseMissing(
            'metal_thursdays',
            [
                'id' => $metalThursday->getKey(),

                'data' => '2026-01-19',
            ],
        );
    }

    /**
     * Uma transferência de autoria durante o pedido retira ao antigo autor a
     * autorização para continuar a atualizar a MetalThursday.
     *
     * @since 2.0.0
     */
    #[Test]
    public function antigo_autor_nao_atualiza_apos_transferencia_durante_pedido(): void
    {
        Notification::fake();

        $criador = Utilizador::factory()
            ->comPapel(PapelUtilizador::Administrador)
            ->create();
        $autorAnterior = $this->criarUtilizador();
        $novoAutor = $this->criarUtilizador();
        $proximoNomeado = $this->criarUtilizador();
        $edicao = $this->criarEdicao();
        $tipoSeccao = TipoSeccao::factory()
            ->semDetalhes()
            ->create();

        $metalThursday = MetalThursday::factory()
            ->comData(CarbonImmutable::parse('2026-01-18'))
            ->comEdicao($edicao)
            ->comAutor($autorAnterior)
            ->comProximoNomeado($proximoNomeado)
            ->create();

        $identificador = (int) $metalThursday->getKey();
        $novoAutorId = (int) $novoAutor->getKey();

        DB::table('metal_thursdays')
            ->where('id', $identificador)
            ->update(['criado_por_id' => $criador->getKey()]);

        $this->actingAs($autorAnterior, 'sessao');

        $autoriaAlterada = false;

        Gate::after(
            static function (
                Utilizador $utilizador,
                string $capacidade,
                ?bool $autorizado,
                array $argumentos,
            ) use (
                &$autoriaAlterada,
                $identificador,
                $novoAutorId,
            ): void {
                $recurso = $argumentos[0] ?? null;

                if (
                    $autoriaAlterada
                    || $capacidade !== 'update'
                    || $autorizado !== true
                    || ! $recurso instanceof MetalThursday
                    || (int) $recurso->getKey() !== $identificador
                ) {
                    return;
                }

                $autoriaAlterada = true;

                DB::table('metal_thursdays')
                    ->where('id', $identificador)
                    ->update(['autor_id' => $novoAutorId]);
            },
        );

        $this->patchJson(
            route('metal-thursday.atualizar', $metalThursday),
            [
                'versao_edicao' => $metalThursday->versao_edicao,
                'edicao_id' => $edicao->getKey(),
                'data' => '2026-01-18',
                'nome' => 'Alteração indevida',
                'autor_id' => $autorAnterior->getKey(),
                'proximo_nomeado_id' => $proximoNomeado->getKey(),
                'seccoes' => [
                    [
                        'id' => null,
                        'tipo_seccao_id' => $tipoSeccao->getKey(),
                        'descricao' => 'Secção de teste.',
                    ],
                ],
            ],
        )->assertForbidden();

        self::assertTrue($autoriaAlterada);
        $this->assertDatabaseHas('metal_thursdays', [
            'id' => $identificador,
            'autor_id' => $novoAutorId,
        ]);
        $this->assertDatabaseMissing('metal_thursdays', [
            'id' => $identificador,
            'nome' => 'Alteração indevida',
        ]);
    }

    /**
     * A revogação de privilégios durante o pedido impede que um antigo
     * administrador altere a data de uma MetalThursday de que é autor.
     *
     * @since 2.0.0
     */
    #[Test]
    public function administrador_revogado_nao_altera_data_durante_pedido(): void
    {
        Notification::fake();

        $administrador = Utilizador::factory()
            ->comPapel(PapelUtilizador::Administrador)
            ->create();
        $proximoNomeado = $this->criarUtilizador();
        $edicao = $this->criarEdicao();
        $tipoSeccao = TipoSeccao::factory()
            ->semDetalhes()
            ->create();

        $metalThursday = MetalThursday::factory()
            ->comData(CarbonImmutable::parse('2026-01-18'))
            ->comEdicao($edicao)
            ->comAutor($administrador)
            ->comProximoNomeado($proximoNomeado)
            ->create();

        $identificador = (int) $metalThursday->getKey();
        $identificadorAdministrador = (int) $administrador->getKey();
        $tabelaUtilizadores = $administrador->getTable();
        $privilegiosRevogados = false;

        $this->actingAs($administrador, 'sessao');

        Gate::after(
            static function (
                Utilizador $utilizador,
                string $capacidade,
                ?bool $autorizado,
                array $argumentos,
            ) use (
                &$privilegiosRevogados,
                $identificador,
                $identificadorAdministrador,
                $tabelaUtilizadores,
            ): void {
                $recurso = $argumentos[0] ?? null;

                if (
                    $privilegiosRevogados
                    || $capacidade !== 'update'
                    || $autorizado !== true
                    || (int) $utilizador->getKey() !== $identificadorAdministrador
                    || ! $recurso instanceof MetalThursday
                    || (int) $recurso->getKey() !== $identificador
                ) {
                    return;
                }

                DB::table($tabelaUtilizadores)
                    ->where('id', $identificadorAdministrador)
                    ->update([
                        'papel' => PapelUtilizador::Utilizador->value,
                    ]);

                $privilegiosRevogados = true;
            },
        );

        $resposta = $this->patchJson(
            route('metal-thursday.atualizar', $metalThursday),
            [
                'versao_edicao' => $metalThursday->versao_edicao,
                'data' => '2026-01-19',
                'nome' => null,
                'autor_id' => $administrador->getKey(),
                'proximo_nomeado_id' => $proximoNomeado->getKey(),
                'seccoes' => [
                    [
                        'id' => null,
                        'tipo_seccao_id' => $tipoSeccao->getKey(),
                        'descricao' => 'Secção de teste.',
                    ],
                ],
            ],
        );

        self::assertTrue(
            $privilegiosRevogados,
            'Os privilégios devem ser revogados após a autorização inicial.',
        );

        $resposta
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['data'])
            ->assertJsonPath(
                'errors.data.0',
                'Não tens permissão para alterar a data da MetalThursday.',
            );

        $this->assertDatabaseHas($tabelaUtilizadores, [
            'id' => $identificadorAdministrador,
            'papel' => PapelUtilizador::Utilizador->value,
        ]);

        $this->assertDatabaseHas('metal_thursdays', [
            'id' => $identificador,
            'data' => '2026-01-18',
        ]);

        $this->assertDatabaseMissing('metal_thursdays', [
            'id' => $identificador,
            'data' => '2026-01-19',
        ]);
    }

    /**
     * Um criador comum continua autorizado a editar, mas não pode repor uma
     * autoria que foi alterada depois da validação inicial do pedido.
     *
     * @since 2.0.0
     */
    #[Test]
    public function criador_comum_nao_restaura_autoria_desatualizada(): void
    {
        Notification::fake();

        $criador = $this->criarUtilizador();
        $autorAnterior = $this->criarUtilizador();
        $novoAutor = $this->criarUtilizador();
        $proximoNomeado = $this->criarUtilizador();
        $edicao = $this->criarEdicao();
        $tipoSeccao = TipoSeccao::factory()
            ->semDetalhes()
            ->create();

        $metalThursday = MetalThursday::factory()
            ->comData(CarbonImmutable::parse('2026-01-18'))
            ->comEdicao($edicao)
            ->comAutor($autorAnterior)
            ->comProximoNomeado($proximoNomeado)
            ->create();

        $identificador = (int) $metalThursday->getKey();
        $novoAutorId = (int) $novoAutor->getKey();

        DB::table('metal_thursdays')
            ->where('id', $identificador)
            ->update(['criado_por_id' => $criador->getKey()]);

        $metalThursday->refresh();
        $this->actingAs($criador, 'sessao');

        $autoriaAlterada = false;

        Gate::after(
            static function (
                Utilizador $utilizador,
                string $capacidade,
                ?bool $autorizado,
                array $argumentos,
            ) use (
                &$autoriaAlterada,
                $identificador,
                $novoAutorId,
            ): void {
                $recurso = $argumentos[0] ?? null;

                if (
                    $autoriaAlterada
                    || $capacidade !== 'update'
                    || $autorizado !== true
                    || ! $recurso instanceof MetalThursday
                    || (int) $recurso->getKey() !== $identificador
                ) {
                    return;
                }

                $autoriaAlterada = true;

                DB::table('metal_thursdays')
                    ->where('id', $identificador)
                    ->update(['autor_id' => $novoAutorId]);
            },
        );

        $this->patchJson(
            route('metal-thursday.atualizar', $metalThursday),
            [
                'versao_edicao' => $metalThursday->versao_edicao,
                'edicao_id' => $edicao->getKey(),
                'data' => '2026-01-18',
                'nome' => 'Autoria antiga',
                'autor_id' => $autorAnterior->getKey(),
                'proximo_nomeado_id' => $proximoNomeado->getKey(),
                'seccoes' => [
                    [
                        'id' => null,
                        'tipo_seccao_id' => $tipoSeccao->getKey(),
                        'descricao' => 'Secção de teste.',
                    ],
                ],
            ],
        )
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['autor_id']);

        self::assertTrue($autoriaAlterada);
        $this->assertDatabaseHas('metal_thursdays', [
            'id' => $identificador,
            'autor_id' => $novoAutorId,
        ]);
        $this->assertDatabaseMissing('metal_thursdays', [
            'id' => $identificador,
            'nome' => 'Autoria antiga',
        ]);
    }

    /**
     * Impede que uma submissão comum reponha a data antiga após outra operação
     * ter mudado a data da MetalThursday antes do bloqueio.
     *
     * @since 2.0.0
     */
    #[Test]
    public function criador_comum_nao_restaura_data_desatualizada(): void
    {
        Notification::fake();

        $criador = $this->criarUtilizador();
        $autor = $this->criarUtilizador();
        $proximoNomeado = $this->criarUtilizador();
        $edicao = $this->criarEdicao();
        $tipoSeccao = TipoSeccao::factory()
            ->semDetalhes()
            ->create();

        $metalThursday = MetalThursday::factory()
            ->comData(CarbonImmutable::parse('2026-01-18'))
            ->comEdicao($edicao)
            ->comAutor($autor)
            ->comProximoNomeado($proximoNomeado)
            ->create();

        $identificador = (int) $metalThursday->getKey();

        DB::table('metal_thursdays')
            ->where('id', $identificador)
            ->update(['criado_por_id' => $criador->getKey()]);

        $metalThursday->refresh();
        $this->actingAs($criador, 'sessao');

        $dataAlterada = false;

        Gate::after(
            static function (
                Utilizador $utilizador,
                string $capacidade,
                ?bool $autorizado,
                array $argumentos,
            ) use (
                &$dataAlterada,
                $identificador,
            ): void {
                $recurso = $argumentos[0] ?? null;

                if (
                    $dataAlterada
                    || $capacidade !== 'update'
                    || $autorizado !== true
                    || ! $recurso instanceof MetalThursday
                    || (int) $recurso->getKey() !== $identificador
                ) {
                    return;
                }

                $dataAlterada = true;

                DB::table('metal_thursdays')
                    ->where('id', $identificador)
                    ->update(['data' => '2026-01-19']);
            },
        );

        $this->patchJson(
            route('metal-thursday.atualizar', $metalThursday),
            [
                'versao_edicao' => $metalThursday->versao_edicao,
                'edicao_id' => $edicao->getKey(),
                'data' => '2026-01-18',
                'nome' => 'Data antiga',
                'autor_id' => $autor->getKey(),
                'proximo_nomeado_id' => $proximoNomeado->getKey(),
                'seccoes' => [
                    [
                        'id' => null,
                        'tipo_seccao_id' => $tipoSeccao->getKey(),
                        'descricao' => 'Secção de teste.',
                    ],
                ],
            ],
        )
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['data']);

        self::assertTrue($dataAlterada);
        $this->assertDatabaseHas('metal_thursdays', [
            'id' => $identificador,
            'data' => '2026-01-19',
        ]);
        $this->assertDatabaseMissing('metal_thursdays', [
            'id' => $identificador,
            'nome' => 'Data antiga',
        ]);
    }

    /**
     * Confirma que um utilizador comum não pode alterar o autor durante a edição.
     *
     * @since 2.0.0
     */
    #[Test]
    public function utilizador_comum_nao_pode_alterar_autor_na_edicao(): void
    {
        Notification::fake();

        $utilizador = $this->criarUtilizador();
        $autorFalsificado = $this->criarUtilizador();
        $proximoNomeado = $this->criarUtilizador();

        $this->actingAs(
            $utilizador,
            'sessao',
        );

        $edicao = $this->criarEdicao();

        $metalThursday = MetalThursday::factory()
            ->comData(
                CarbonImmutable::parse(
                    '2026-01-18',
                ),
            )
            ->comEdicao(
                $edicao,
            )
            ->comAutor(
                $utilizador,
            )
            ->comProximoNomeado(
                $proximoNomeado,
            )
            ->create();

        $tipoSeccao = TipoSeccao::factory()
            ->semDetalhes()
            ->create();

        $this->patchJson(
            route(
                'metal-thursday.atualizar',
                $metalThursday,
            ),
            [
                'versao_edicao' => $metalThursday->versao_edicao,
                'edicao_id' => $edicao->getKey(),

                'data' => '2026-01-18',

                'nome' => null,

                'autor_id' => $autorFalsificado->getKey(),

                'proximo_nomeado_id' => $proximoNomeado->getKey(),

                'seccoes' => [
                    [
                        'id' => null,

                        'tipo_seccao_id' => $tipoSeccao->getKey(),

                        'descricao' => 'Secção de teste.',
                    ],
                ],
            ],
        )
            ->assertUnprocessable()
            ->assertJsonValidationErrors([
                'autor_id',
            ])
            ->assertJsonPath(
                'errors.autor_id.0',
                'Não tens permissão para definir este autor.',
            );

        $this->assertDatabaseHas(
            'metal_thursdays',
            [
                'id' => $metalThursday->getKey(),

                'autor_id' => $utilizador->getKey(),
            ],
        );

        $this->assertDatabaseMissing(
            'metal_thursdays',
            [
                'id' => $metalThursday->getKey(),

                'autor_id' => $autorFalsificado->getKey(),
            ],
        );
    }

    /**
     * Confirma que é possível criar uma MetalThursday com uma secção simples.
     *
     * Este teste garante a coerência da chave `tipo_seccao_id` entre o
     * formulário, a validação HTTP e o serviço de persistência.
     *
     * @since 2.0.0
     */
    #[Test]
    public function cria_metal_thursday_com_seccao_simples(): void
    {
        Notification::fake();

        $utilizador = $this->criarUtilizador();

        $proximoNomeado = $this->criarUtilizador();

        $this->actingAs(
            $utilizador,
            'sessao',
        );

        $dataReserva = CarbonImmutable::parse(
            '2026-01-15',
        );

        $reserva = ReservaMetalThursday::factory()
            ->comData(
                $dataReserva,
            )
            ->comResponsavel(
                $utilizador,
            )
            ->create();

        $edicao = $this->criarEdicao();

        $tipoSeccao = TipoSeccao::factory()
            ->semDetalhes()
            ->create();

        $this->post(
            route(
                'metal-thursday.reservas.guardar',
                $reserva,
            ),
            [
                'data' => $dataReserva->format(
                    'Y-m-d',
                ),

                'nome' => null,

                'autor_id' => $utilizador->getKey(),

                'proximo_nomeado_id' => $proximoNomeado->getKey(),

                'seccoes' => [
                    [
                        'id' => null,

                        'tipo_seccao_id' => $tipoSeccao->getKey(),

                        'descricao' => 'Secção de teste.',
                    ],
                ],
            ],
        )
            ->assertRedirectToRoute(
                'inicio',
            )
            ->assertSessionHas(
                'sucesso',
                'MetalThursday publicada com sucesso.',
            );

        $this->assertDatabaseHas(
            'metal_thursdays',
            [
                'edicao_id' => $edicao->getKey(),

                'data' => $dataReserva->format(
                    'Y-m-d',
                ),
            ],
        );

        $this->assertDatabaseHas(
            'seccoes_metal_thursday',
            [
                'tipo_seccao_id' => $tipoSeccao->getKey(),

                'descricao' => 'Secção de teste.',

                'deleted_at' => null,
            ],
        );

        $metalThursday = MetalThursday::query()
            ->where(
                'data',
                $dataReserva->format(
                    'Y-m-d',
                ),
            )
            ->firstOrFail();

        self::assertSame(
            $metalThursday->getKey(),
            $reserva
                ->refresh()
                ->metal_thursday_id,
        );
    }

    /**
     * Confirma que um identificador de edição manipulado pelo cliente é
     * ignorado e substituído pela edição correspondente à data.
     *
     * @since 2.0.0
     */
    #[Test]
    public function criacao_ignora_edicao_enviada_e_determina_edicao_pela_data(): void
    {
        Notification::fake();

        $utilizador = Utilizador::factory()
            ->comPapel(
                PapelUtilizador::Administrador,
            )
            ->create();
        $proximoNomeado = $this->criarUtilizador();

        $this->actingAs(
            Utilizador::factory()->comPapel(PapelUtilizador::SuperAdministrador)->create(),
            'sessao',
        );

        $edicaoJaneiro = $this->criarEdicao();

        $edicaoFevereiro = Edicao::factory()
            ->comNome(
                'Edição de fevereiro',
            )
            ->comPeriodo(
                CarbonImmutable::parse(
                    '2026-02-01',
                ),
                CarbonImmutable::parse(
                    '2026-02-28',
                ),
            )
            ->create();

        $tipoSeccao = TipoSeccao::factory()
            ->semDetalhes()
            ->create();

        $this->postJson(
            route(
                'metal-thursday.guardar',
            ),
            [
                'edicao_id' => $edicaoFevereiro->getKey(),

                'data' => '2026-01-20',

                'nome' => null,

                'autor_id' => $utilizador->getKey(),

                'proximo_nomeado_id' => $proximoNomeado->getKey(),

                'seccoes' => [
                    [
                        'id' => null,

                        'tipo_seccao_id' => $tipoSeccao->getKey(),

                        'descricao' => 'Secção de teste.',
                    ],
                ],
            ],
        )
            ->assertCreated();

        $this->assertDatabaseHas(
            'metal_thursdays',
            [
                'data' => '2026-01-20',

                'edicao_id' => $edicaoJaneiro->getKey(),
            ],
        );

        $this->assertDatabaseMissing(
            'metal_thursdays',
            [
                'data' => '2026-01-20',

                'edicao_id' => $edicaoFevereiro->getKey(),
            ],
        );
    }

    /**
     * Confirma que uma data sem edição correspondente impede a criação.
     *
     * @since 2.0.0
     */
    #[Test]
    public function rejeita_criacao_quando_data_nao_pertence_a_nenhuma_edicao(): void
    {
        Notification::fake();

        $utilizador = Utilizador::factory()
            ->comPapel(
                PapelUtilizador::Administrador,
            )
            ->create();
        $proximoNomeado = $this->criarUtilizador();

        $this->actingAs(
            Utilizador::factory()->comPapel(PapelUtilizador::SuperAdministrador)->create(),
            'sessao',
        );

        $tipoSeccao = TipoSeccao::factory()
            ->semDetalhes()
            ->create();

        $this->postJson(
            route(
                'metal-thursday.guardar',
            ),
            [
                'edicao_id' => 999999,

                'data' => '2026-05-15',

                'nome' => null,

                'autor_id' => $utilizador->getKey(),

                'proximo_nomeado_id' => $proximoNomeado->getKey(),

                'seccoes' => [
                    [
                        'id' => null,

                        'tipo_seccao_id' => $tipoSeccao->getKey(),

                        'descricao' => 'Secção de teste.',
                    ],
                ],
            ],
        )
            ->assertUnprocessable()
            ->assertJsonValidationErrors([
                'data',
            ])
            ->assertJsonPath(
                'errors.data.0',
                'Não existe nenhuma edição que inclua a data selecionada.',
            );

        $this->assertDatabaseMissing(
            'metal_thursdays',
            [
                'data' => '2026-05-15',
            ],
        );
    }

    /**
     * Confirma que alterar a data durante a edição também altera
     * automaticamente a edição associada.
     *
     * @since 2.0.0
     */
    #[Test]
    public function atualizacao_determina_nova_edicao_pela_data(): void
    {
        Notification::fake();

        $utilizador = Utilizador::factory()
            ->comPapel(
                PapelUtilizador::Administrador,
            )
            ->create();
        $proximoNomeado = $this->criarUtilizador();

        $this->actingAs(
            $utilizador,
            'sessao',
        );

        $edicaoJaneiro = $this->criarEdicao();

        $edicaoFevereiro = Edicao::factory()
            ->comNome(
                'Edição de fevereiro',
            )
            ->comPeriodo(
                CarbonImmutable::parse(
                    '2026-02-01',
                ),
                CarbonImmutable::parse(
                    '2026-02-28',
                ),
            )
            ->create();

        $metalThursday = MetalThursday::factory()
            ->comData(
                CarbonImmutable::parse(
                    '2026-01-10',
                ),
            )
            ->comEdicao(
                $edicaoJaneiro,
            )
            ->comAutor(
                $utilizador,
            )
            ->comProximoNomeado(
                $proximoNomeado,
            )
            ->create();

        $tipoSeccao = TipoSeccao::factory()
            ->semDetalhes()
            ->create();

        $this->patchJson(
            route(
                'metal-thursday.atualizar',
                $metalThursday,
            ),
            [
                'versao_edicao' => $metalThursday->versao_edicao,
                'edicao_id' => $edicaoJaneiro->getKey(),

                'data' => '2026-02-12',

                'nome' => null,

                'autor_id' => $utilizador->getKey(),

                'proximo_nomeado_id' => $proximoNomeado->getKey(),

                'seccoes' => [
                    [
                        'id' => null,

                        'tipo_seccao_id' => $tipoSeccao->getKey(),

                        'descricao' => 'Secção de teste.',
                    ],
                ],
            ],
        )
            ->assertOk();

        $this->assertDatabaseHas(
            'metal_thursdays',
            [
                'id' => $metalThursday->getKey(),

                'data' => '2026-02-12',

                'edicao_id' => $edicaoFevereiro->getKey(),
            ],
        );
    }

    /**
     * Confirma que o próximo nomeado não pode coincidir com o autor.
     *
     * @since 2.0.0
     */
    #[Test]
    public function rejeita_proximo_nomeado_igual_ao_autor_na_criacao(): void
    {
        Notification::fake();

        $utilizador = Utilizador::factory()
            ->comPapel(
                PapelUtilizador::Administrador,
            )
            ->create();

        $this->actingAs(
            Utilizador::factory()->comPapel(PapelUtilizador::SuperAdministrador)->create(),
            'sessao',
        );

        $edicao = $this->criarEdicao();

        $tipoSeccao = TipoSeccao::factory()
            ->semDetalhes()
            ->create();

        $this->postJson(
            route(
                'metal-thursday.guardar',
            ),
            [
                'edicao_id' => $edicao->getKey(),

                'data' => '2026-01-16',

                'nome' => null,

                'autor_id' => $utilizador->getKey(),

                'proximo_nomeado_id' => $utilizador->getKey(),

                'seccoes' => [
                    [
                        'id' => null,

                        'tipo_seccao_id' => $tipoSeccao->getKey(),

                        'descricao' => 'Secção de teste.',
                    ],
                ],
            ],
        )
            ->assertUnprocessable()
            ->assertJsonValidationErrors([
                'proximo_nomeado_id',
            ])
            ->assertJsonPath(
                'errors.proximo_nomeado_id.0',
                'O próximo nomeado deve ser diferente do autor.',
            );

        $this->assertDatabaseMissing(
            'metal_thursdays',
            [
                'data' => '2026-01-16',
            ],
        );
    }

    /**
     * Confirma que a vista completa apresenta a posição de cada registo na
     * edição sem depender de um accessor com consultas implícitas.
     *
     * @since 2.0.0
     */
    #[Test]
    public function listagem_completa_apresenta_numero_semana_na_edicao(): void
    {
        $utilizador = $this->criarUtilizador();

        $this->actingAs(
            $utilizador,
            'sessao',
        );

        $edicao = $this->criarEdicao();

        $this->criarMetalThursday(
            $edicao,
            $utilizador,
            '2026-01-01',
        );

        $this->criarMetalThursday(
            $edicao,
            $utilizador,
            '2026-01-08',
        );

        DB::flushQueryLog();
        DB::enableQueryLog();

        try {
            $resposta = $this->get(
                route(
                    'inicio',
                ),
            );

            $consultas = DB::getQueryLog();
        } finally {
            DB::disableQueryLog();
        }

        $resposta
            ->assertOk()
            ->assertSee(
                'Semana 1',
            )
            ->assertSee(
                'Semana 2',
            );

        $consultasJanela =
            array_values(
                array_filter(
                    $consultas,
                    static fn (
                        array $consulta,
                    ): bool => str_contains(
                        mb_strtolower(
                            $consulta['query'],
                        ),
                        'count(*) over()',
                    ),
                ),
            );

        $consultasNumeroSemana =
            array_values(
                array_filter(
                    $consultas,
                    static fn (
                        array $consulta,
                    ): bool => str_contains(
                        mb_strtolower(
                            $consulta['query'],
                        ),
                        'metal_thursdays_anteriores',
                    ),
                ),
            );

        self::assertCount(
            1,
            $consultasJanela,
        );

        self::assertStringNotContainsString(
            'metal_thursdays_anteriores',
            mb_strtolower(
                $consultasJanela[0]['query'],
            ),
        );

        self::assertCount(
            1,
            $consultasNumeroSemana,
        );

        self::assertStringNotContainsString(
            'count(*) over()',
            mb_strtolower(
                $consultasNumeroSemana[0]['query'],
            ),
        );
    }

    /**
     * Confirma que a listagem completa adia a apresentação dos comentários,
     * mantendo a renderização imediata na página de detalhes.
     *
     * @since 2.0.0
     */
    #[Test]
    public function listagem_completa_carrega_comentarios_apenas_sob_pedido(): void
    {
        $utilizador =
            $this->criarUtilizador();

        $this->actingAs(
            $utilizador,
            'sessao',
        );

        $edicao =
            $this->criarEdicao();

        $metalThursday =
            $this->criarMetalThursday(
                $edicao,
                $utilizador,
                '2026-01-01',
            );

        $metalThursday
            ->comentarios()
            ->create([
                'utilizador_id' => $utilizador->getKey(),

                'conteudo' => 'Comentário carregado apenas sob pedido.',

                'comentario_pai_id' => null,
            ]);

        $respostaListagem =
            $this->get(
                route(
                    'inicio',
                ),
            );

        $respostaListagem
            ->assertOk()
            ->assertDontSee(
                'Comentário carregado apenas sob pedido.',
            )
            ->assertSeeHtml(
                'data-acao-comentarios="alternar-seccao"',
            )
            ->assertSeeHtml(
                'data-comentarios-carregados="false"',
            );

        $respostaListagem->assertViewHas(
            'registosMetalThursday',
            static function (
                mixed $paginador,
            ): bool {
                if (
                    ! is_object($paginador)
                    || ! method_exists(
                        $paginador,
                        'getCollection',
                    )
                ) {
                    return false;
                }

                $metalThursdayApresentada =
                    $paginador
                        ->getCollection()
                        ->first();

                if (
                    ! $metalThursdayApresentada
                        instanceof MetalThursday
                    || $metalThursdayApresentada->relationLoaded(
                        'comentarios',
                    )
                ) {
                    return false;
                }

                foreach (
                    $metalThursdayApresentada->seccoes as $seccao
                ) {
                    if (
                        $seccao->relationLoaded(
                            'comentarios',
                        )
                    ) {
                        return false;
                    }
                }

                return true;
            },
        );

        $respostaDetalhes =
            $this->get(
                route(
                    'metal-thursday.detalhes',
                    $metalThursday,
                ),
            );

        $respostaDetalhes
            ->assertOk()
            ->assertSee(
                'Comentário carregado apenas sob pedido.',
            )
            ->assertSeeHtml(
                'data-acao-comentarios="alternar-seccao"',
            )
            ->assertSeeHtml(
                'data-comentarios-carregados="true"',
            )
            ->assertDontSeeHtml(
                'data-comentarios-carregados="false"',
            );
    }

    /**
     * Confirma que a página de detalhes carrega explicitamente a posição na
     * edição e reutiliza o valor durante toda a renderização.
     *
     * @since 2.0.0
     */
    #[Test]
    public function numeracao_com_atraso_no_arquivo_e_detalhes(): void
    {
        $this->travelTo(
            CarbonImmutable::parse(
                '2026-01-16 12:00:00',
                'Europe/Lisbon',
            ),
        );

        $utilizador = $this->criarUtilizador();

        $this->actingAs($utilizador, 'sessao');

        $edicao = $this->criarEdicao();

        $this->criarMetalThursday(
            $edicao,
            $utilizador,
            '2026-01-01',
        );

        ReservaMetalThursday::factory()
            ->comData(CarbonImmutable::parse('2026-01-08'))
            ->comResponsavel($utilizador)
            ->create();

        $posterior = $this->criarMetalThursday(
            $edicao,
            $utilizador,
            '2026-01-15',
        );

        $this->get(route('inicio'))
            ->assertOk()
            ->assertSeeHtml('data-total-resultados="3"')
            ->assertSee('Semana 1')
            ->assertSee('Semana 3')
            ->assertSee('Em atraso');

        $this->get(
            route('metal-thursday.detalhes', $posterior),
        )
            ->assertOk()
            ->assertSee('Semana 3');
    }

    #[Test]
    public function detalhes_apresentam_numero_semana_na_edicao(): void
    {
        $utilizador = $this->criarUtilizador();

        $this->actingAs(
            $utilizador,
            'sessao',
        );

        $edicao = $this->criarEdicao();

        $this->criarMetalThursday(
            $edicao,
            $utilizador,
            '2026-01-01',
        );

        $segunda = $this->criarMetalThursday(
            $edicao,
            $utilizador,
            '2026-01-08',
        );

        $this->get(
            route(
                'metal-thursday.detalhes',
                $segunda,
            ),
        )
            ->assertOk()
            ->assertSee(
                'Semana 2',
            );
    }

    /**
     * Confirma que a apresentação dos detalhes carrega explicitamente as
     * ligações das secções, evitando lazy loading durante a renderização.
     *
     * @since 2.0.0
     */
    #[Test]
    public function detalhes_carregam_ligacoes_das_seccoes(): void
    {
        $utilizador = $this->criarUtilizador();

        $this->actingAs(
            $utilizador,
            'sessao',
        );

        $edicao = $this->criarEdicao();

        $metalThursday = $this->criarMetalThursday(
            $edicao,
            $utilizador,
            '2026-01-01',
        );

        SeccaoMetalThursday::factory()
            ->paraMetalThursday(
                $metalThursday,
            )
            ->create();

        $this
            ->get(
                route(
                    'metal-thursday.detalhes',
                    $metalThursday,
                ),
            )
            ->assertOk()
            ->assertViewHas(
                'metalThursday',
                static function (
                    MetalThursday $metalThursdayApresentada,
                ): bool {
                    $seccao =
                        $metalThursdayApresentada
                            ->seccoes
                            ->first();

                    return $seccao instanceof SeccaoMetalThursday
                        && $seccao->relationLoaded(
                            'ligacoes',
                        );
                },
            );
    }

    /**
     * O índice de navegação apresenta ligações para as secções de uma
     * MetalThursday com pelo menos três secções.
     *
     * @since 2.0.0
     */
    #[Test]
    public function detalhes_apresentam_indice_para_tres_seccoes(): void
    {
        $utilizador = $this->criarUtilizador();

        $this->actingAs($utilizador, 'sessao');

        $metalThursday = $this->criarMetalThursday(
            $this->criarEdicao(),
            $utilizador,
            '2026-01-01',
        );

        $primeira = SeccaoMetalThursday::factory()
            ->paraMetalThursday($metalThursday)
            ->naOrdem(1)
            ->create(['descricao' => 'Introdução ao evento.']);

        $segunda = SeccaoMetalThursday::factory()
            ->paraMetalThursday($metalThursday)
            ->naOrdem(2)
            ->create(['descricao' => 'Novidades musicais.']);

        $terceira = SeccaoMetalThursday::factory()
            ->paraMetalThursday($metalThursday)
            ->naOrdem(3)
            ->create(['descricao' => 'Considerações finais.']);

        $this->get(route('metal-thursday.detalhes', $metalThursday))
            ->assertOk()
            ->assertSeeHtml(
                'id="indice-seccoes-metal-thursday-'.$metalThursday->getKey().'"',
            )
            ->assertSee('Índice de secções')
            ->assertSeeHtml('href="#seccao-'.$primeira->getKey().'"')
            ->assertSeeHtml('href="#seccao-'.$segunda->getKey().'"')
            ->assertSeeHtml('href="#seccao-'.$terceira->getKey().'"')
            ->assertSeeHtml('id="seccao-'.$terceira->getKey().'"')
            ->assertSee('Voltar ao índice de secções');
    }

    /**
     * Uma MetalThursday curta não deve apresentar um índice desnecessário.
     *
     * @since 2.0.0
     */
    #[Test]
    public function detalhes_omitem_indice_com_duas_seccoes(): void
    {
        $utilizador = $this->criarUtilizador();

        $this->actingAs($utilizador, 'sessao');

        $metalThursday = $this->criarMetalThursday(
            $this->criarEdicao(),
            $utilizador,
            '2026-01-01',
        );

        SeccaoMetalThursday::factory()
            ->paraMetalThursday($metalThursday)
            ->naOrdem(1)
            ->create();

        SeccaoMetalThursday::factory()
            ->paraMetalThursday($metalThursday)
            ->naOrdem(2)
            ->create();

        $this->get(route('metal-thursday.detalhes', $metalThursday))
            ->assertOk()
            ->assertDontSee('Índice de secções')
            ->assertDontSee('Voltar ao índice de secções');
    }

    /**
     * Confirma que o utilizador nunca nomeado com precedência alfabética é
     * apresentado antes dos utilizadores já nomeados.
     *
     * @since 2.0.0
     */
    #[Test]
    public function obtem_utilizador_ha_mais_tempo_sem_nomeacao(): void
    {
        $utilizadorAutenticado = Utilizador::factory()
            ->create([
                'nome' => 'Zelda',
            ]);

        $this->criarReservaPendente(
            $utilizadorAutenticado,
        );

        $primeiroNuncaNomeado = Utilizador::factory()
            ->create([
                'nome' => 'Ana',
            ]);

        Utilizador::factory()
            ->create([
                'nome' => 'Beatriz',
            ]);

        $utilizadorJaNomeado = Utilizador::factory()
            ->create([
                'nome' => 'Carlos',
            ]);

        $this->actingAs(
            $utilizadorAutenticado,
            'sessao',
        );

        $this->criarMetalThursday(
            $this->criarEdicao(),
            $utilizadorJaNomeado,
            '2026-01-01',
        );

        $this
            ->getJson(
                route(
                    'utilizadores.ha-mais-tempo-sem-nomeacao',
                ),
            )
            ->assertOk()
            ->assertJsonPath(
                'identificador',
                $primeiroNuncaNomeado->getKey(),
            );
    }

    /**
     * Confirma que o autor é excluído da sugestão do nomeado mais antigo.
     *
     * @since 2.0.0
     */
    #[Test]
    public function obtem_utilizador_ha_mais_tempo_sem_nomeacao_exclui_autor(): void
    {
        $utilizadorAutenticado = Utilizador::factory()
            ->create([
                'nome' => 'Zelda',
            ]);

        $this->criarReservaPendente(
            $utilizadorAutenticado,
        );

        $autor = Utilizador::factory()
            ->create([
                'nome' => 'Ana',
            ]);

        $proximoDisponivel = Utilizador::factory()
            ->create([
                'nome' => 'Beatriz',
            ]);

        $this->actingAs(
            $utilizadorAutenticado,
            'sessao',
        );

        $this
            ->getJson(
                route(
                    'utilizadores.ha-mais-tempo-sem-nomeacao',
                    [
                        'excluir_utilizador_id' => $autor->getKey(),
                    ],
                ),
            )
            ->assertOk()
            ->assertJsonPath(
                'identificador',
                $proximoDisponivel->getKey(),
            );
    }

    /**
     * Confirma que um utilizador suspenso é ignorado na sugestão do nomeado
     * há mais tempo sem nomeação.
     *
     * @since 2.0.0
     */
    #[Test]
    public function obtem_utilizador_ha_mais_tempo_sem_nomeacao_ignora_suspenso(): void
    {
        $utilizadorAutenticado = Utilizador::factory()
            ->create([
                'nome' => 'Zelda',
            ]);

        $this->criarReservaPendente(
            $utilizadorAutenticado,
        );

        $superAdministrador = Utilizador::factory()
            ->comPapel(
                PapelUtilizador::SuperAdministrador,
            )
            ->create();

        Utilizador::factory()
            ->suspensoPor(
                $superAdministrador,
            )
            ->create([
                'nome' => 'Ana',
            ]);

        $proximoDisponivel = Utilizador::factory()
            ->create([
                'nome' => 'Beatriz',
            ]);

        $this->actingAs(
            $utilizadorAutenticado,
            'sessao',
        );

        $this
            ->getJson(
                route(
                    'utilizadores.ha-mais-tempo-sem-nomeacao',
                ),
            )
            ->assertOk()
            ->assertJsonPath(
                'identificador',
                $proximoDisponivel->getKey(),
            );
    }

    /**
     * Confirma que um utilizador sem autorização não elimina a
     * MetalThursday.
     *
     * @since 2.0.0
     */
    #[Test]
    public function utilizador_sem_autorizacao_nao_elimina_metal_thursday(): void
    {
        $criador = $this->criarUtilizador();
        $outroUtilizador = $this->criarUtilizador();

        $this->actingAs(
            $criador,
            'sessao',
        );

        $metalThursday = $this->criarMetalThursday(
            $this->criarEdicao(),
            $criador,
            '2026-01-01',
        );

        $this
            ->actingAs(
                $outroUtilizador,
                'sessao',
            )
            ->deleteJson(
                route(
                    'metal-thursday.eliminar',
                    $metalThursday,
                ),
            )
            ->assertForbidden();

        $this->assertNotSoftDeleted(
            'metal_thursdays',
            [
                'id' => $metalThursday->getKey(),
            ],
        );
    }

    /**
     * Confirma que a autorização é reavaliada após alterações à conta.
     *
     * @since 2.0.0
     */
    #[Test]
    #[TestWith([false])]
    #[TestWith([true])]
    public function alteracao_de_acesso_durante_pedido_impede_eliminacao(bool $suspender): void
    {
        $ator = Utilizador::factory()
            ->comPapel(PapelUtilizador::SuperAdministrador)
            ->create();
        $criador = $suspender ? $ator : $this->criarUtilizador();
        $responsavel = Utilizador::factory()
            ->comPapel(PapelUtilizador::SuperAdministrador)
            ->create();

        $this->actingAs($criador, 'sessao');
        $metalThursday = $this->criarMetalThursday($this->criarEdicao(), $criador, '2026-01-01');
        $this->actingAs($ator, 'sessao');

        $acessoAlterado = false;

        Gate::after(static function (
            Utilizador $utilizador,
            string $capacidade,
            ?bool $autorizado,
            array $argumentos,
        ) use ($ator, $responsavel, $metalThursday, $suspender, &$acessoAlterado): void {
            $recurso = $argumentos[0] ?? null;

            if ($acessoAlterado
                || $capacidade !== 'delete'
                || $autorizado !== true
                || $utilizador->id !== $ator->id
                || ! $recurso instanceof MetalThursday
                || $recurso->id !== $metalThursday->id
            ) {
                return;
            }

            $acessoAlterado = DB::table('utilizadores')
                ->where('id', $ator->id)
                ->update($suspender ? [
                    'suspenso_em' => now(),
                    'motivo_suspensao' => 'Suspensão durante o pedido.',
                    'suspenso_por_id' => $responsavel->id,
                ] : [
                    'papel' => PapelUtilizador::Utilizador->value,
                ]) === 1;
        });

        $this->deleteJson(route('metal-thursday.eliminar', $metalThursday))
            ->assertForbidden();

        self::assertTrue($acessoAlterado);
        $this->assertNotSoftDeleted('metal_thursdays', ['id' => $metalThursday->id]);
    }

    /**
     * Confirma que o superadministrador pode eliminar logicamente a MetalThursday.
     *
     * @since 2.0.0
     */
    #[Test]
    public function superadministrador_elimina_metal_thursday(): void
    {
        $criador = Utilizador::factory()->comPapel(PapelUtilizador::SuperAdministrador)->create();

        $this->actingAs(
            $criador,
            'sessao',
        );

        $metalThursday = $this->criarMetalThursday(
            $this->criarEdicao(),
            $criador,
            '2026-01-01',
        );

        $this
            ->deleteJson(
                route(
                    'metal-thursday.eliminar',
                    $metalThursday,
                ),
            )
            ->assertNoContent()
            ->assertSessionHas(
                'sucesso',
                'MetalThursday eliminada com sucesso.',
            );

        $this->assertSoftDeleted(
            'metal_thursdays',
            [
                'id' => $metalThursday->getKey(),
            ],
        );
    }

    /**
     * Confirma que o modal de criação rápida de artistas possui a estrutura
     * necessária para apresentar e confirmar possíveis homónimos.
     *
     * O sinal de confirmação deve começar desativado para não ser enviado na
     * primeira submissão. Apenas a interação posterior do utilizador poderá
     * ativá-lo.
     *
     * @since 2.0.0
     */
    #[Test]
    public function formulario_criacao_inclui_estrutura_para_confirmar_artista_homonimo_no_modal(): void
    {
        $administrador = Utilizador::factory()
            ->comPapel(
                PapelUtilizador::Administrador,
            )
            ->create();

        $resposta = $this
            ->actingAs(
                Utilizador::factory()->comPapel(PapelUtilizador::SuperAdministrador)->create(),
                'sessao',
            )
            ->get(
                route(
                    'metal-thursday.criar',
                ),
            );

        $resposta
            ->assertOk()
            ->assertSeeHtml(
                'id="modal-criar-artista"',
            )
            ->assertSeeHtml(
                'data-confirmacao-nome-repetido',
            )
            ->assertSeeHtml(
                'data-mensagem-confirmacao-nome-repetido',
            )
            ->assertSeeHtml(
                'data-lista-artistas-homonimos',
            );

        $conteudo =
            $resposta->getContent();

        self::assertMatchesRegularExpression(
            '/<input\s+[^>]*type="hidden"[^>]*name="confirmar_nome_repetido"[^>]*value="1"[^>]*disabled[^>]*>/s',
            $conteudo,
        );
    }

    /**
     * Confirma que artistas com o mesmo nome são distinguíveis nas opções do
     * formulário através da origem geográfica e dos géneros musicais.
     *
     * @since 2.0.0
     */
    #[Test]
    public function formulario_criacao_distingue_artistas_homonimos_nas_opcoes(): void
    {
        $administrador = Utilizador::factory()
            ->comPapel(
                PapelUtilizador::Administrador,
            )
            ->create();

        $suecia = OrigemGeografica::factory()
            ->comDados(
                'Suécia',
                'SE',
            )
            ->create();

        $estadosUnidos = OrigemGeografica::factory()
            ->comDados(
                'Estados Unidos',
                'US',
            )
            ->create();

        $heavyMetal = Genero::factory()
            ->comNome(
                'Heavy Metal',
            )
            ->create();

        $doomMetal = Genero::factory()
            ->comNome(
                'Doom Metal',
            )
            ->create();

        $ghostSuecia = Artista::factory()
            ->comNome(
                'Ghost',
            )
            ->deOrigemGeografica(
                $suecia,
            )
            ->create();

        $ghostSuecia
            ->generos()
            ->sync([
                $heavyMetal->getKey(),
            ]);

        $ghostEstadosUnidos = Artista::factory()
            ->comNome(
                'Ghost',
            )
            ->deOrigemGeografica(
                $estadosUnidos,
            )
            ->create();

        $ghostEstadosUnidos
            ->generos()
            ->sync([
                $doomMetal->getKey(),
            ]);

        $resposta = $this
            ->actingAs(
                Utilizador::factory()->comPapel(PapelUtilizador::SuperAdministrador)->create(),
                'sessao',
            )
            ->get(
                route(
                    'metal-thursday.criar',
                ),
            );

        $resposta
            ->assertOk()
            ->assertSee(
                'Ghost — Suécia · Heavy Metal',
            )
            ->assertSee(
                'Ghost — Estados Unidos · Doom Metal',
            );
    }

    /**
     * Confirma que a criação rápida de artistas não exige origem geográfica
     * nem apresenta indicações redundantes na etiqueta.
     *
     * @since 2.0.0
     */
    #[Test]
    public function modal_criacao_artista_nao_exige_origem_geografica(): void
    {
        $administrador = Utilizador::factory()
            ->comPapel(
                PapelUtilizador::Administrador,
            )
            ->create();

        $this->actingAs(
            Utilizador::factory()->comPapel(PapelUtilizador::SuperAdministrador)->create(),
            'sessao',
        );

        $resposta = $this->get(
            route(
                'metal-thursday.criar',
            ),
        );

        $resposta
            ->assertOk()
            ->assertSee(
                'Origem geográfica',
            )
            ->assertDontSee(
                '(opcional)',
            );

        self::assertDoesNotMatchRegularExpression(
            '/<select\b(?=[^>]*\bid="origem-geografica-novo-artista")[^>]*\brequired\b[^>]*>/s',
            $resposta->getContent(),
        );
    }

    /**
     * Cria um utilizador autenticável e verificado.
     *
     * @return Utilizador Utilizador criado.
     *
     * @since 2.0.0
     */
    private function criarUtilizador(): Utilizador
    {
        return Utilizador::factory()
            ->create();
    }

    /**
     * Cria uma reserva pendente para um utilizador comum.
     *
     * @param  Utilizador  $utilizador  Utilizador responsável pela reserva.
     * @param  string  $data  Data da reserva no formato AAAA-MM-DD.
     * @return ReservaMetalThursday Reserva criada.
     *
     * @since 2.0.0
     */
    private function criarReservaPendente(
        Utilizador $utilizador,
        string $data = '2026-01-15',
    ): ReservaMetalThursday {
        return ReservaMetalThursday::factory()
            ->comData(
                CarbonImmutable::parse(
                    $data,
                ),
            )
            ->comResponsavel(
                $utilizador,
            )
            ->create();
    }

    /**
     * Cria a edição utilizada nos testes.
     *
     * @return Edicao Edição criada.
     *
     * @since 2.0.0
     */
    private function criarEdicao(): Edicao
    {
        return Edicao::factory()
            ->comNome(
                'Edição de Teste',
            )
            ->comPeriodo(
                CarbonImmutable::parse(
                    '2026-01-01',
                ),
                CarbonImmutable::parse(
                    '2026-01-31',
                ),
            )
            ->create();
    }

    /**
     * Cria uma MetalThursday associada à edição e ao utilizador indicados.
     *
     * @param  Edicao  $edicao  Edição relacionada.
     * @param  Utilizador  $utilizador  Autor e próximo nomeado.
     * @param  string  $data  Data no formato AAAA-MM-DD.
     * @return MetalThursday MetalThursday criada.
     *
     * @since 2.0.0
     */
    private function criarMetalThursday(
        Edicao $edicao,
        Utilizador $utilizador,
        string $data,
    ): MetalThursday {
        return MetalThursday::factory()
            ->comData(
                CarbonImmutable::parse(
                    $data,
                ),
            )
            ->comEdicao(
                $edicao,
            )
            ->comAutor(
                $utilizador,
            )
            ->comProximoNomeado(
                $utilizador,
            )
            ->create();
    }

    /**
     * Confirma que o formulário disponibiliza os endereços necessários à
     * pesquisa e importação de lançamentos do Discogs.
     *
     * @since 2.0.0
     */
    #[Test]
    public function formulario_criacao_disponibiliza_enderecos_importacao_lancamentos(): void
    {
        $administrador =
            Utilizador::factory()
                ->comPapel(
                    PapelUtilizador::Administrador,
                )
                ->create();

        $this
            ->actingAs(
                Utilizador::factory()->comPapel(PapelUtilizador::SuperAdministrador)->create(),
                'sessao',
            )
            ->get(
                route(
                    'metal-thursday.criar',
                ),
            )
            ->assertOk()
            ->assertViewHas(
                'configuracaoFormularioMetalThursday',
                static function (
                    array $configuracao,
                ): bool {
                    return data_get(
                        $configuracao,
                        'enderecos.pesquisarLancamentos',
                    ) === route(
                        'lancamentos.importacao.pesquisar',
                    )
                        && data_get(
                            $configuracao,
                            'enderecos.importarLancamento',
                        ) === route(
                            'lancamentos.importacao.importar',
                            [
                                'identificadorDiscogs' => '__IDENTIFICADOR_DISCOGS__',
                            ],
                        );
                },
            );
    }

    /**
     * Confirma que uma secção pode guardar o lançamento selecionado.
     *
     * @since 2.0.0
     */
    #[Test]
    public function criacao_guarda_lancamento_associado_a_seccao(): void
    {
        Notification::fake();

        $administrador =
            Utilizador::factory()
                ->comPapel(
                    PapelUtilizador::Administrador,
                )
                ->create();

        $proximoNomeado =
            $this->criarUtilizador();

        $artista =
            Artista::factory()
                ->create();

        $lancamento =
            Lancamento::factory()
                ->create();

        $tipoSeccao =
            TipoSeccao::factory()
                ->comDetalhes()
                ->create();

        $this->actingAs(
            Utilizador::factory()->comPapel(PapelUtilizador::SuperAdministrador)->create(),
            'sessao',
        );

        $this->criarEdicao();

        $this
            ->postJson(
                route(
                    'metal-thursday.guardar',
                ),
                [
                    'data' => '2026-01-15',

                    'nome' => null,

                    'autor_id' => $administrador->getKey(),

                    'proximo_nomeado_id' => $proximoNomeado->getKey(),

                    'seccoes' => [
                        [
                            'id' => null,

                            'tipo_seccao_id' => $tipoSeccao->getKey(),

                            'titulo' => 'Master of Puppets',

                            'descricao' => 'Lançamento selecionado no Discogs.',

                            'artista_id' => $artista->getKey(),

                            'lancamento_id' => $lancamento->getKey(),

                            'ligacoes' => [
                                [
                                    'url' => 'https://example.com/master-of-puppets',
                                    'etiqueta' => 'Ouvir',
                                    'incorporar' => false,
                                ],
                            ],

                            'ano' => 1986,
                        ],
                    ],
                ],
            )
            ->assertCreated();

        $this->assertDatabaseHas(
            'seccoes_metal_thursday',
            [
                'artista_id' => $artista->getKey(),

                'lancamento_id' => $lancamento->getKey(),

                'titulo' => 'Master of Puppets',

                'deleted_at' => null,
            ],
        );
    }

    /**
     * Confirma que a atualização HTTP preserva o lançamento eliminado
     * logicamente quando já pertence à mesma secção.
     *
     * @since 2.0.0
     */
    #[Test]
    public function atualizacao_http_preserva_lancamento_eliminado_logicamente_na_mesma_seccao(): void
    {
        $administrador =
            Utilizador::factory()
                ->comPapel(
                    PapelUtilizador::Administrador,
                )
                ->create();

        $this->actingAs(
            $administrador,
            'sessao',
        );

        $edicao =
            $this->criarEdicao();

        $tipoSeccao =
            TipoSeccao::factory()
                ->comDetalhes()
                ->create();

        $artista =
            Artista::factory()
                ->create();

        $lancamento =
            Lancamento::factory()
                ->create();

        $servico =
            app(
                ServicoPersistenciaMetalThursday::class,
            );

        $metalThursday = $servico->criar([
            'edicao_id' => (int) $edicao->getKey(),

            'data' => '2026-01-15',

            'nome' => null,

            'autor_id' => (int) $administrador->getKey(),

            'proximo_nomeado_id' => null,

            'seccoes' => [
                [
                    'id' => null,

                    'tipo_seccao_id' => (int) $tipoSeccao->getKey(),

                    'titulo' => 'Lançamento histórico',

                    'descricao' => 'Descrição histórica.',

                    'artista_id' => (int) $artista->getKey(),

                    'lancamento_id' => (int) $lancamento->getKey(),

                    'ligacoes' => [
                        [
                            'url' => 'https://example.com/historico',
                            'etiqueta' => 'Ouvir',
                            'incorporar' => false,
                        ],
                    ],

                    'ano' => 2026,
                ],
            ],
        ]);

        $seccao =
            $metalThursday->seccoes->first();

        self::assertNotNull(
            $seccao,
        );

        $identificadorLancamento =
            (int) $lancamento->getKey();

        $lancamento->deleteOrFail();

        $this
            ->patchJson(
                route(
                    'metal-thursday.atualizar',
                    $metalThursday,
                ),
                [
                    'versao_edicao' => $metalThursday->versao_edicao,
                    'data' => '2026-01-15',

                    'nome' => null,

                    'autor_id' => $administrador->getKey(),

                    'proximo_nomeado_id' => null,

                    'seccoes' => [
                        [
                            'id' => $seccao->getKey(),

                            'tipo_seccao_id' => $tipoSeccao->getKey(),

                            'titulo' => 'Lançamento histórico atualizado',

                            'descricao' => 'Descrição histórica atualizada.',

                            'artista_id' => $artista->getKey(),

                            'lancamento_id' => $identificadorLancamento,

                            'ligacoes' => [
                                [
                                    'url' => 'https://example.com/historico',
                                    'etiqueta' => 'Ouvir',
                                    'incorporar' => false,
                                ],
                            ],

                            'ano' => 2026,
                        ],
                    ],
                ],
            )
            ->assertOk();

        $this->assertDatabaseHas(
            'seccoes_metal_thursday',
            [
                'id' => $seccao->getKey(),

                'lancamento_id' => $identificadorLancamento,

                'titulo' => 'Lançamento histórico atualizado',

                'deleted_at' => null,
            ],
        );
    }

    /**
     * Confirma que a atualização HTTP rejeita a transferência de um lançamento
     * eliminado logicamente para outra secção.
     *
     * @since 2.0.0
     */
    #[Test]
    public function atualizacao_http_rejeita_transferencia_de_lancamento_eliminado_para_outra_seccao(): void
    {
        $administrador =
            Utilizador::factory()
                ->comPapel(
                    PapelUtilizador::Administrador,
                )
                ->create();

        $this->actingAs(
            $administrador,
            'sessao',
        );

        $edicao =
            $this->criarEdicao();

        $tipoSeccao =
            TipoSeccao::factory()
                ->comDetalhes()
                ->create();

        $artista =
            Artista::factory()
                ->create();

        $lancamento =
            Lancamento::factory()
                ->create();

        $servico =
            app(
                ServicoPersistenciaMetalThursday::class,
            );

        $metalThursday = $servico->criar([
            'edicao_id' => (int) $edicao->getKey(),

            'data' => '2026-01-15',

            'nome' => null,

            'autor_id' => (int) $administrador->getKey(),

            'proximo_nomeado_id' => null,

            'seccoes' => [
                [
                    'id' => null,

                    'tipo_seccao_id' => (int) $tipoSeccao->getKey(),

                    'titulo' => 'Secção histórica',

                    'descricao' => 'Descrição histórica.',

                    'artista_id' => (int) $artista->getKey(),

                    'lancamento_id' => (int) $lancamento->getKey(),

                    'ligacoes' => [
                        [
                            'url' => 'https://example.com/historica',
                            'etiqueta' => 'Ouvir',
                            'incorporar' => false,
                        ],
                    ],

                    'ano' => 2026,
                ],
                [
                    'id' => null,

                    'tipo_seccao_id' => (int) $tipoSeccao->getKey(),

                    'titulo' => 'Outra secção',

                    'descricao' => 'Outra descrição.',

                    'artista_id' => (int) $artista->getKey(),

                    'lancamento_id' => null,

                    'ligacoes' => [
                        [
                            'url' => 'https://example.com/outra',
                            'etiqueta' => 'Ouvir',
                            'incorporar' => false,
                        ],
                    ],

                    'ano' => 2026,
                ],
            ],
        ]);

        $seccoes =
            $metalThursday
                ->seccoes
                ->values();

        $seccaoHistorica =
            $seccoes->get(0);

        $outraSeccao =
            $seccoes->get(1);

        self::assertNotNull(
            $seccaoHistorica,
        );

        self::assertNotNull(
            $outraSeccao,
        );

        $identificadorLancamento =
            (int) $lancamento->getKey();

        $lancamento->deleteOrFail();

        $this
            ->patchJson(
                route(
                    'metal-thursday.atualizar',
                    $metalThursday,
                ),
                [
                    'versao_edicao' => $metalThursday->versao_edicao,
                    'data' => '2026-01-15',

                    'nome' => null,

                    'autor_id' => $administrador->getKey(),

                    'proximo_nomeado_id' => null,

                    'seccoes' => [
                        [
                            'id' => $seccaoHistorica->getKey(),

                            'tipo_seccao_id' => $tipoSeccao->getKey(),

                            'titulo' => 'Secção histórica',

                            'descricao' => 'Descrição histórica.',

                            'artista_id' => $artista->getKey(),

                            'lancamento_id' => $identificadorLancamento,

                            'ligacoes' => [
                                [
                                    'url' => 'https://example.com/historica',
                                    'etiqueta' => 'Ouvir',
                                    'incorporar' => false,
                                ],
                            ],

                            'ano' => 2026,
                        ],
                        [
                            'id' => $outraSeccao->getKey(),

                            'tipo_seccao_id' => $tipoSeccao->getKey(),

                            'titulo' => 'Outra secção',

                            'descricao' => 'Outra descrição.',

                            'artista_id' => $artista->getKey(),

                            'lancamento_id' => $identificadorLancamento,

                            'ligacoes' => [
                                [
                                    'url' => 'https://example.com/outra',
                                    'etiqueta' => 'Ouvir',
                                    'incorporar' => false,
                                ],
                            ],

                            'ano' => 2026,
                        ],
                    ],
                ],
            )
            ->assertUnprocessable()
            ->assertJsonValidationErrors([
                'seccoes.1.lancamento_id' => 'O lançamento selecionado não existe ou não está disponível.',
            ]);

        $this->assertDatabaseHas(
            'seccoes_metal_thursday',
            [
                'id' => $seccaoHistorica->getKey(),

                'lancamento_id' => $identificadorLancamento,

                'titulo' => 'Secção histórica',

                'deleted_at' => null,
            ],
        );

        $this->assertDatabaseHas(
            'seccoes_metal_thursday',
            [
                'id' => $outraSeccao->getKey(),

                'lancamento_id' => null,

                'titulo' => 'Outra secção',

                'deleted_at' => null,
            ],
        );
    }

    /**
     * Confirma que a criação rejeita um identificador de lançamento não positivo.
     *
     * @since 2.0.0
     */
    #[Test]
    public function criacao_rejeita_identificador_lancamento_nao_positivo(): void
    {
        Notification::fake();

        $administrador =
            Utilizador::factory()
                ->comPapel(
                    PapelUtilizador::Administrador,
                )
                ->create();

        $proximoNomeado =
            $this->criarUtilizador();

        $artista =
            Artista::factory()
                ->create();

        $tipoSeccao =
            TipoSeccao::factory()
                ->comDetalhes()
                ->create();

        $this->actingAs(
            Utilizador::factory()->comPapel(PapelUtilizador::SuperAdministrador)->create(),
            'sessao',
        );

        $this->criarEdicao();

        $this
            ->postJson(
                route(
                    'metal-thursday.guardar',
                ),
                [
                    'data' => '2026-01-15',

                    'nome' => null,

                    'autor_id' => $administrador->getKey(),

                    'proximo_nomeado_id' => $proximoNomeado->getKey(),

                    'seccoes' => [
                        [
                            'id' => null,

                            'tipo_seccao_id' => $tipoSeccao->getKey(),

                            'titulo' => 'Lançamento inválido',

                            'descricao' => 'Descrição válida.',

                            'artista_id' => $artista->getKey(),

                            'lancamento_id' => 0,

                            'ligacoes' => [
                                [
                                    'url' => 'https://example.com/lancamento',
                                    'etiqueta' => 'Ouvir',
                                    'incorporar' => false,
                                ],
                            ],

                            'ano' => 2026,
                        ],
                    ],
                ],
            )
            ->assertUnprocessable()
            ->assertJsonValidationErrors([
                'seccoes.0.lancamento_id',
            ]);
    }

    /**
     * Confirma que o formulário de edição preserva o lançamento associado à
     * secção.
     *
     * @since 2.0.0
     */
    #[Test]
    public function formulario_edicao_preserva_lancamento_associado_a_seccao(): void
    {
        $administrador =
            Utilizador::factory()
                ->comPapel(
                    PapelUtilizador::Administrador,
                )
                ->create();

        $this->actingAs(
            $administrador,
            'sessao',
        );

        $edicao =
            $this->criarEdicao();

        $tipoSeccao =
            TipoSeccao::factory()
                ->comDetalhes()
                ->create();

        $artista =
            Artista::factory()
                ->create();

        $lancamento =
            Lancamento::factory()
                ->create();

        $metalThursday =
            app(
                ServicoPersistenciaMetalThursday::class,
            )->criar([
                'edicao_id' => (int) $edicao->getKey(),

                'data' => '2026-01-15',

                'nome' => null,

                'autor_id' => (int) $administrador->getKey(),

                'proximo_nomeado_id' => null,

                'seccoes' => [
                    [
                        'id' => null,

                        'tipo_seccao_id' => (int) $tipoSeccao->getKey(),

                        'titulo' => 'Lançamento associado',

                        'descricao' => 'Descrição da secção.',

                        'artista_id' => (int) $artista->getKey(),

                        'lancamento_id' => (int) $lancamento->getKey(),

                        'ligacoes' => [
                            [
                                'url' => 'https://example.com/lancamento',
                                'etiqueta' => 'Ouvir',
                                'incorporar' => false,
                            ],
                        ],

                        'ano' => 2026,
                    ],
                ],
            ]);

        $this
            ->get(
                route(
                    'metal-thursday.editar',
                    $metalThursday,
                ),
            )
            ->assertOk()
            ->assertViewHas(
                'seccoesFormulario',
                static function (array $seccoes): bool {
                    $seccao = $seccoes[0]
                        ?? null;

                    return $seccao instanceof SeccaoMetalThursday
                        && $seccao->relationLoaded('ligacoes')
                        && $seccao->ligacoes->count() === 1
                        && $seccao->ligacoes->first()?->url
                        === 'https://example.com/lancamento';
                },
            )
            ->assertSeeHtml(
                'name="seccoes[0][lancamento_id]"',
            )
            ->assertSeeHtml(
                'value="'.$lancamento->getKey().'"',
            );
    }

    /**
     * Confirma que o modelo de secção do formulário transporta o identificador
     * do lançamento dentro dos detalhes condicionais.
     *
     * @since 2.0.0
     */
    #[Test]
    public function formulario_criacao_inclui_campo_lancamento_nas_seccoes(): void
    {
        $administrador =
            Utilizador::factory()
                ->comPapel(
                    PapelUtilizador::Administrador,
                )
                ->create();

        $this->actingAs(
            Utilizador::factory()->comPapel(PapelUtilizador::SuperAdministrador)->create(),
            'sessao',
        );

        $this->criarEdicao();

        $this
            ->get(
                route(
                    'metal-thursday.criar',
                ),
            )
            ->assertOk()
            ->assertSeeHtml(
                'name="seccoes[__INDICE_SECCAO__][lancamento_id]"',
            )
            ->assertSeeInOrder(
                [
                    'class="row linha-detalhes-seccao linha-detalhes-seccao-principal"',
                    'name="seccoes[__INDICE_SECCAO__][lancamento_id]"',
                ],
                false,
            );
    }

    /**
     * Confirma que as opções dos tipos de secção expõem o respetivo identificador
     * técnico ao formulário.
     *
     * @since 2.0.0
     */
    #[Test]
    public function formulario_criacao_expoe_identificador_tecnico_dos_tipos_seccao(): void
    {
        $administrador =
            Utilizador::factory()
                ->comPapel(
                    PapelUtilizador::Administrador,
                )
                ->create();

        $this->actingAs(
            Utilizador::factory()->comPapel(PapelUtilizador::SuperAdministrador)->create(),
            'sessao',
        );

        $this->criarEdicao();

        TipoSeccao::factory()
            ->comDados(
                'album',
                'LP',
                'Secção destinada a um álbum.',
            )
            ->comDetalhes()
            ->create();

        $this
            ->get(
                route(
                    'metal-thursday.criar',
                ),
            )
            ->assertOk()
            ->assertSeeHtml(
                'data-identificador-tipo-seccao="album"',
            );
    }

    /**
     * Confirma que o formulário permite indicar diretamente a ligação de uma
     * edição concreta do Discogs em cada secção de lançamento.
     *
     * @since 2.0.0
     */
    #[Test]
    public function formulario_criacao_inclui_importacao_lancamento_por_ligacao_discogs(): void
    {
        $administrador =
            Utilizador::factory()
                ->comPapel(
                    PapelUtilizador::Administrador,
                )
                ->create();

        $this->actingAs(
            Utilizador::factory()->comPapel(PapelUtilizador::SuperAdministrador)->create(),
            'sessao',
        );

        $this->criarEdicao();

        $this
            ->get(
                route(
                    'metal-thursday.criar',
                ),
            )
            ->assertOk()
            ->assertSeeHtml(
                'data-importacao-lancamento',
            )
            ->assertSeeHtml(
                'data-ligacao-lancamento-discogs',
            )
            ->assertSeeHtml(
                'data-acao-importar-lancamento',
            )
            ->assertSeeHtml(
                'data-estado-importacao-lancamento',
            )
            ->assertSeeHtml(
                'data-lancamento-associado',
            )
            ->assertSeeHtml(
                'aria-label="Ligação da edição no Discogs"',
            );
    }
}
