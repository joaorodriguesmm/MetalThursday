<?php

declare(strict_types=1);

namespace Tests\Feature\Http\Controllers\Interacoes;

use App\Models\Autenticacao\Utilizador;
use App\Models\Interacoes\ConteudoOuvirMaisTarde;
use App\Models\MetalThursday\Edicao;
use App\Models\MetalThursday\MetalThursday;
use App\Models\MetalThursday\SeccaoMetalThursday;
use App\Models\MetalThursday\TipoSeccao;
use App\Models\Musica\Musica;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

final class ControladorListagemOuvirMaisTardeTest extends TestCase
{
    use RefreshDatabase;

    protected function beforeRefreshingDatabase(): void
    {
        self::assertTrue(app()->environment('testing'));

        self::assertSame(
            'metalthursday_testes',
            DB::selectOne('SELECT DATABASE() AS nome')->nome,
        );
    }

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
    }

    public function test_visitante_nao_consulta_lista_pessoal(): void
    {
        $this->get(route('ouvir-mais-tarde.indice'))
            ->assertRedirect();
    }

    public function test_utilizador_nao_verificado_nao_consulta_lista(): void
    {
        $utilizador = Utilizador::factory()->create([
            'email_verified_at' => null,
        ]);

        $this->actingAs($utilizador, 'sessao')
            ->get(route('ouvir-mais-tarde.indice'))
            ->assertRedirect(route('verification.notice'));

        $this->get(route('verification.notice'))
            ->assertOk()
            ->assertViewIs('autenticacao.aviso-verificacao-email')
            ->assertSee('Reenviar verificação');

        $this->assertAuthenticatedAs($utilizador, 'sessao');

        $this->head(route('verification.notice'))
            ->assertOk();

        $this->assertAuthenticatedAs($utilizador, 'sessao');

        $this->post(route('autenticacao.verificacao-email.recuperar'))
            ->assertRedirect(
                route('autenticacao.reenviar-verificacao-email'),
            );

        $this->assertGuest('sessao');
    }

    public function test_recuperacao_nao_termina_sessao_verificada(): void
    {
        $utilizador = Utilizador::factory()->create();

        $this->actingAs($utilizador, 'sessao')
            ->post(route('autenticacao.verificacao-email.recuperar'))
            ->assertRedirect(route('inicio'));

        $this->assertAuthenticatedAs($utilizador, 'sessao');
    }

    public function test_utilizador_verificado_mantem_sessao_ao_consultar_aviso(): void
    {
        $utilizador = Utilizador::factory()->create();

        $this->actingAs($utilizador, 'sessao')
            ->get(route('verification.notice'))
            ->assertRedirect(route('inicio'));

        $this->assertAuthenticatedAs($utilizador, 'sessao');
    }

    public function test_pedido_json_nao_verificado_permanece_proibido(): void
    {
        $utilizador = Utilizador::factory()->create([
            'email_verified_at' => null,
        ]);

        $this->actingAs($utilizador, 'sessao')
            ->getJson(route('ouvir-mais-tarde.indice'))
            ->assertForbidden();
    }

    public function test_apresenta_lista_vazia_com_cache_privada(): void
    {
        $utilizador = Utilizador::factory()->create();

        $resposta = $this->actingAs($utilizador, 'sessao')
            ->get(route('ouvir-mais-tarde.indice'))
            ->assertOk()
            ->assertViewIs('ouvir-mais-tarde.indice')
            ->assertSeeText('Ainda não tens conteúdos guardados');

        $cache = $resposta->headers->get('Cache-Control', '');

        self::assertStringContainsString('private', $cache);
        self::assertStringContainsString('no-store', $cache);
    }

    public function test_lista_pessoal_nao_expoe_guardados_de_terceiros(): void
    {
        $utilizador = Utilizador::factory()->create();
        $outro = Utilizador::factory()->create();

        $edicao = Edicao::factory()
            ->comPeriodo(
                CarbonImmutable::parse('2026-01-01'),
                CarbonImmutable::parse('2026-02-28'),
            )
            ->create();

        $publicacao = MetalThursday::factory()
            ->comEdicao($edicao)
            ->comData(CarbonImmutable::parse('2026-01-08'))
            ->create(['nome' => 'Guardado pessoal exclusivo']);

        $publicacaoOutro = MetalThursday::factory()
            ->comEdicao($edicao)
            ->comData(CarbonImmutable::parse('2026-01-15'))
            ->create(['nome' => 'Guardado privado de terceiro']);

        foreach ([
            [$utilizador->id, $publicacao->id],
            [$outro->id, $publicacaoOutro->id],
        ] as [$proprietario, $identificador]) {
            $guardado = new ConteudoOuvirMaisTarde;

            $guardado->forceFill([
                'utilizador_id' => $proprietario,
                'metal_thursday_id' => $identificador,
            ])->saveOrFail();
        }

        $musica = Musica::factory()->create([
            'titulo' => 'Título indisponível reservado',
        ]);

        $guardado = new ConteudoOuvirMaisTarde;

        $guardado->forceFill([
            'utilizador_id' => $utilizador->id,
            'musica_id' => $musica->id,
        ])->saveOrFail();

        $this->actingAs($utilizador, 'sessao')
            ->get(route('ouvir-mais-tarde.indice', [
                'utilizador_id' => $outro->id,
            ]))
            ->assertOk()
            ->assertSeeText('Guardado pessoal exclusivo')
            ->assertSeeText('Conteúdo indisponível')
            ->assertDontSeeText('Guardado privado de terceiro')
            ->assertDontSeeText('Título indisponível reservado')
            ->assertViewHas('totais', [
                'todos' => 2,
                'metal_thursday' => 1,
                'lancamento' => 0,
                'musica' => 1,
            ]);

        $this->get(route('ouvir-mais-tarde.indice', [
            'tipo' => 'musica',
        ]))
            ->assertOk()
            ->assertSeeText('Conteúdo indisponível')
            ->assertDontSeeText('Guardado pessoal exclusivo');

        $this->get(route('ouvir-mais-tarde.indice', [
            'pesquisa' => 'Guardado pessoal',
            'ordenacao' => 'alfabetica_asc',
        ]))
            ->assertOk()
            ->assertSeeText('Guardado pessoal exclusivo')
            ->assertDontSeeText('Conteúdo indisponível')
            ->assertDontSeeText('Guardado privado de terceiro');
    }

    public function test_remove_guardados_indisponiveis_sem_alterar_lista_de_terceiros(): void
    {
        $utilizador = Utilizador::factory()->create();
        $outro = Utilizador::factory()->create();
        $musica = Musica::factory()->create();

        $guardado = new ConteudoOuvirMaisTarde;

        $guardado->forceFill([
            'utilizador_id' => $utilizador->id,
            'musica_id' => $musica->id,
        ])->saveOrFail();

        $guardadoOutro = new ConteudoOuvirMaisTarde;

        $guardadoOutro->forceFill([
            'utilizador_id' => $outro->id,
            'musica_id' => $musica->id,
        ])->saveOrFail();

        $this->actingAs($utilizador, 'sessao')
            ->get(route('ouvir-mais-tarde.indice'))
            ->assertOk()
            ->assertSeeText('Remover dos guardados')
            ->assertSee(route('ouvir-mais-tarde.indice'));

        $this->delete(route('ouvir-mais-tarde.lista.remover', [
            'identificadorRegisto' => $guardadoOutro->id,
        ]))
            ->assertRedirect(route('ouvir-mais-tarde.indice'))
            ->assertSessionHas('sucesso');

        $this->assertDatabaseHas('conteudos_ouvir_mais_tarde', [
            'id' => $guardadoOutro->id,
            'utilizador_id' => $outro->id,
        ]);

        $parametros = [
            'tipo' => 'musica',
            'ordenacao' => 'antigos',
            'page' => '2',
        ];

        $this->delete(route(
            'ouvir-mais-tarde.lista.remover',
            array_replace($parametros, [
                'identificadorRegisto' => $guardado->id,
                'redirect' => 'https://example.com',
            ]),
        ))
            ->assertRedirect(route('ouvir-mais-tarde.indice', $parametros))
            ->assertSessionHas('sucesso');

        $this->assertDatabaseMissing('conteudos_ouvir_mais_tarde', [
            'id' => $guardado->id,
        ]);

        $this->assertDatabaseHas('conteudos_ouvir_mais_tarde', [
            'id' => $guardadoOutro->id,
        ]);

        $this->get(route('ouvir-mais-tarde.indice', $parametros))
            ->assertOk()
            ->assertSeeText('Ainda não tens conteúdos guardados');
    }

    public function test_visitante_nao_remove_guardados_pela_lista(): void
    {
        $this->delete(route('ouvir-mais-tarde.lista.remover', [
            'identificadorRegisto' => 1,
        ]))->assertRedirect(route('login'));
    }

    public function test_marca_guardado_como_ouvido_respeitando_identidade_e_preferencia(): void
    {
        $utilizador = Utilizador::factory()->create([
            'remover_guardados_ao_ouvir' => false,
        ]);

        $outro = Utilizador::factory()->create();

        $edicao = Edicao::factory()
            ->comPeriodo(
                CarbonImmutable::parse('2026-01-01'),
                CarbonImmutable::parse('2026-02-28'),
            )
            ->create();

        $publicacao = MetalThursday::factory()
            ->comEdicao($edicao)
            ->comData(CarbonImmutable::parse('2026-01-08'))
            ->create();

        $publicacaoOutra = MetalThursday::factory()
            ->comEdicao($edicao)
            ->comData(CarbonImmutable::parse('2026-01-15'))
            ->create();

        $musica = Musica::factory()->create();

        $tipo = TipoSeccao::factory()
            ->comDetalhes()
            ->create(['identificador' => 'musica']);

        $seccao = SeccaoMetalThursday::factory()
            ->comDetalhes()
            ->doTipo($tipo)
            ->paraMetalThursday($publicacao)
            ->create(['musica_id' => $musica->id]);

        $seccaoOutra = SeccaoMetalThursday::factory()
            ->comDetalhes()
            ->doTipo($tipo)
            ->paraMetalThursday($publicacaoOutra)
            ->create(['musica_id' => $musica->id]);

        $guardado = new ConteudoOuvirMaisTarde;

        $guardado->forceFill([
            'utilizador_id' => $utilizador->id,
            'musica_id' => $musica->id,
        ])->saveOrFail();

        $guardadoOutro = new ConteudoOuvirMaisTarde;

        $guardadoOutro->forceFill([
            'utilizador_id' => $outro->id,
            'musica_id' => $musica->id,
        ])->saveOrFail();

        $this->actingAs($utilizador, 'sessao')
            ->get(route('ouvir-mais-tarde.indice'))
            ->assertOk()
            ->assertSeeText('Marcar esta ocorrência como ouvida')
            ->assertSee('#seccao-'.$seccao->id);

        $parametros = [
            'identificadorRegisto' => $guardado->id,
            'tipoAudivel' => 'seccao-metal-thursday',
            'identificadorAudivel' => $seccao->id,
        ];

        $this->post(route(
            'ouvir-mais-tarde.lista.ouvir',
            array_replace($parametros, [
                'identificadorRegisto' => $guardadoOutro->id,
            ]),
        ))->assertNotFound();

        $this->post(route(
            'ouvir-mais-tarde.lista.ouvir',
            array_replace($parametros, [
                'tipoAudivel' => 'metal-thursday',
                'identificadorAudivel' => $publicacao->id,
            ]),
        ))->assertNotFound();

        self::assertFalse(
            $seccao->audicoes()
                ->where('utilizador_id', $utilizador->id)
                ->exists(),
        );

        foreach (range(1, 2) as $tentativa) {
            $this->post(route(
                'ouvir-mais-tarde.lista.ouvir',
                $parametros,
            ))->assertRedirect(route('ouvir-mais-tarde.indice'));
        }

        self::assertSame(
            1,
            $seccao->audicoes()
                ->where('utilizador_id', $utilizador->id)
                ->count(),
        );

        self::assertFalse(
            $seccaoOutra->audicoes()
                ->where('utilizador_id', $utilizador->id)
                ->exists(),
        );

        $this->assertDatabaseHas('conteudos_ouvir_mais_tarde', [
            'id' => $guardado->id,
        ]);

        $utilizador->forceFill([
            'remover_guardados_ao_ouvir' => true,
        ])->saveOrFail();

        $this->post(route(
            'ouvir-mais-tarde.lista.ouvir',
            array_replace($parametros, [
                'identificadorAudivel' => $seccaoOutra->id,
            ]),
        ))->assertRedirect(route('ouvir-mais-tarde.indice'));

        self::assertTrue(
            $seccaoOutra->audicoes()
                ->where('utilizador_id', $utilizador->id)
                ->exists(),
        );

        $this->assertDatabaseMissing('conteudos_ouvir_mais_tarde', [
            'id' => $guardado->id,
        ]);

        $this->assertDatabaseHas('conteudos_ouvir_mais_tarde', [
            'id' => $guardadoOutro->id,
        ]);
    }

    public function test_permite_consultar_ocorrencias_disponiveis_de_guardados_pessoais(): void
    {
        $utilizador = Utilizador::factory()->create();
        $outro = Utilizador::factory()->create();

        $edicao = Edicao::factory()
            ->comPeriodo(
                CarbonImmutable::parse('2026-01-01'),
                CarbonImmutable::parse('2026-02-28'),
            )
            ->create();

        $musica = Musica::factory()->create([
            'titulo' => 'Música com várias ocorrências',
        ]);

        $tipo = TipoSeccao::factory()
            ->comDetalhes()
            ->create(['identificador' => 'musica']);

        $seccoes = [];

        foreach (['2026-01-08', '2026-01-15', '2026-01-22'] as $data) {
            $publicacao = MetalThursday::factory()
                ->comEdicao($edicao)
                ->comData(CarbonImmutable::parse($data))
                ->create();

            $seccoes[] = SeccaoMetalThursday::factory()
                ->comDetalhes()
                ->doTipo($tipo)
                ->paraMetalThursday($publicacao)
                ->create(['musica_id' => $musica->id]);
        }

        $this->travelTo(CarbonImmutable::parse('2026-01-20'));

        $guardado = new ConteudoOuvirMaisTarde;

        $guardado->forceFill([
            'utilizador_id' => $utilizador->id,
            'musica_id' => $musica->id,
        ])->saveOrFail();

        $seccoes[0]->audicoes()->create([
            'utilizador_id' => $utilizador->id,
        ]);

        $seccoes[1]->audicoes()->create([
            'utilizador_id' => $outro->id,
        ]);

        $endereco = route('ouvir-mais-tarde.lista.ocorrencias', [
            'identificadorRegisto' => $guardado->id,
        ]);

        $this->actingAs($outro, 'sessao')
            ->get($endereco)
            ->assertNotFound();

        $this->actingAs($utilizador, 'sessao')
            ->get(route('ouvir-mais-tarde.indice'))
            ->assertOk()
            ->assertSeeText('Ver todas as ocorrências');

        $this->get($endereco)
            ->assertOk()
            ->assertSeeText('Música com várias ocorrências')
            ->assertSeeText('08/01/2026')
            ->assertSeeText('15/01/2026')
            ->assertSeeText('Já ouvida')
            ->assertSeeText('Marcar esta ocorrência como ouvida')
            ->assertDontSeeText('22/01/2026')
            ->assertDontSee(
                '#seccao-'.$seccoes[2]->id,
            );

        $this->get(route('ouvir-mais-tarde.lista.ocorrencias', [
            'identificadorRegisto' => $guardado->id,
            'page' => 999,
        ]))->assertOk()
            ->assertSeeText('08/01/2026');
    }

    public function test_audicao_global_pela_lista_remove_guardados_sem_reverter_estado_em_pedidos_repetidos(): void
    {
        $utilizador = Utilizador::factory()->create([
            'remover_guardados_ao_ouvir' => true,
        ]);

        $outro = Utilizador::factory()->create();

        $edicao = Edicao::factory()
            ->comPeriodo(
                CarbonImmutable::parse('2026-01-01'),
                CarbonImmutable::parse('2026-02-28'),
            )
            ->create();

        $publicacao = MetalThursday::factory()
            ->comEdicao($edicao)
            ->comData(CarbonImmutable::parse('2026-01-08'))
            ->create();

        $musica = Musica::factory()->create();

        $tipo = TipoSeccao::factory()
            ->comDetalhes()
            ->create(['identificador' => 'musica']);

        $seccao = SeccaoMetalThursday::factory()
            ->comDetalhes()
            ->doTipo($tipo)
            ->paraMetalThursday($publicacao)
            ->create(['musica_id' => $musica->id]);

        $guardadoGlobal = new ConteudoOuvirMaisTarde;

        $guardadoGlobal->forceFill([
            'utilizador_id' => $utilizador->id,
            'metal_thursday_id' => $publicacao->id,
        ])->saveOrFail();

        $guardadoMusica = new ConteudoOuvirMaisTarde;

        $guardadoMusica->forceFill([
            'utilizador_id' => $utilizador->id,
            'musica_id' => $musica->id,
        ])->saveOrFail();

        $guardadoOutro = new ConteudoOuvirMaisTarde;

        $guardadoOutro->forceFill([
            'utilizador_id' => $outro->id,
            'metal_thursday_id' => $publicacao->id,
        ])->saveOrFail();

        $endereco = route('ouvir-mais-tarde.lista.ouvir', [
            'identificadorRegisto' => $guardadoGlobal->id,
            'tipoAudivel' => 'metal-thursday',
            'identificadorAudivel' => $publicacao->id,
        ]);

        $this->actingAs($utilizador, 'sessao')
            ->get(route('ouvir-mais-tarde.indice'))
            ->assertOk()
            ->assertSeeText('Marcar como ouvida');

        $this->post($endereco)
            ->assertRedirect(route('ouvir-mais-tarde.indice'))
            ->assertSessionHas('sucesso');

        $this->assertDatabaseMissing('conteudos_ouvir_mais_tarde', [
            'id' => $guardadoGlobal->id,
        ]);

        $this->assertDatabaseMissing('conteudos_ouvir_mais_tarde', [
            'id' => $guardadoMusica->id,
        ]);

        $this->assertDatabaseHas('conteudos_ouvir_mais_tarde', [
            'id' => $guardadoOutro->id,
        ]);

        $this->post($endereco)->assertNotFound();

        self::assertSame(
            1,
            $publicacao->audicoes()
                ->where('utilizador_id', $utilizador->id)
                ->count(),
        );

        self::assertSame(
            1,
            $seccao->audicoes()
                ->where('utilizador_id', $utilizador->id)
                ->count(),
        );

        self::assertFalse(
            $publicacao->audicoes()
                ->where('utilizador_id', $outro->id)
                ->exists(),
        );

        $this->get(route('ouvir-mais-tarde.indice'))
            ->assertOk()
            ->assertSeeText('Ainda não tens conteúdos guardados');
    }

    public function test_audicao_pela_lista_dispensa_consultas_dos_indicadores_ajax(): void
    {
        $utilizador = Utilizador::factory()->create([
            'nome' => 'Utilizador 1',
            'remover_guardados_ao_ouvir' => false,
        ]);

        $outro = Utilizador::factory()->create([
            'nome' => 'Utilizador 2',
        ]);

        $edicao = Edicao::factory()
            ->comPeriodo(
                CarbonImmutable::parse('2026-01-01'),
                CarbonImmutable::parse('2026-02-28'),
            )
            ->create();

        $publicacao = MetalThursday::factory()
            ->comEdicao($edicao)
            ->comData(CarbonImmutable::parse('2026-01-08'))
            ->create();

        $musica = Musica::factory()->create();

        $tipo = TipoSeccao::factory()
            ->comDetalhes()
            ->create(['identificador' => 'musica']);

        $seccao = SeccaoMetalThursday::factory()
            ->comDetalhes()
            ->doTipo($tipo)
            ->paraMetalThursday($publicacao)
            ->create(['musica_id' => $musica->id]);

        $guardado = new ConteudoOuvirMaisTarde;

        $guardado->forceFill([
            'utilizador_id' => $utilizador->id,
            'metal_thursday_id' => $publicacao->id,
        ])->saveOrFail();

        $parametros = [
            'tipoAudivel' => 'metal-thursday',
            'identificadorAudivel' => $publicacao->id,
        ];

        $obterConsultasIndicadores = static function (): array {
            $consultas = array_column(DB::getQueryLog(), 'query');

            return array_values(array_filter(
                $consultas,
                static function (string $consulta): bool {
                    $sql = strtolower(str_replace(['`', '"'], '', $consulta));
                    $sql = preg_replace('/\s+/', ' ', trim($sql));

                    return str_starts_with($sql, 'select nome, id from utilizadores ')
                        || str_starts_with($sql, 'select audivel_id, utilizador_id from audicoes ');
                },
            ));
        };

        $this->actingAs($utilizador, 'sessao');

        DB::enableQueryLog();
        DB::flushQueryLog();

        try {
            $this->post(route(
                'ouvir-mais-tarde.lista.ouvir',
                array_replace($parametros, [
                    'identificadorRegisto' => $guardado->id,
                ]),
            ))->assertRedirect(route('ouvir-mais-tarde.indice'));

            $consultasLista = $obterConsultasIndicadores();
        } finally {
            DB::disableQueryLog();
            DB::flushQueryLog();
        }

        self::assertSame([], $consultasLista);

        self::assertTrue(
            $publicacao->audicoes()
                ->where('utilizador_id', $utilizador->id)
                ->exists(),
        );

        self::assertTrue(
            $seccao->audicoes()
                ->where('utilizador_id', $utilizador->id)
                ->exists(),
        );

        $this->assertDatabaseHas('conteudos_ouvir_mais_tarde', [
            'id' => $guardado->id,
        ]);

        $this->actingAs($outro, 'sessao');

        DB::enableQueryLog();
        DB::flushQueryLog();

        try {
            $resposta = $this->postJson(
                route('audicoes.alternar', $parametros),
                ['estado_desejado' => true],
            );

            $consultasAjax = $obterConsultasIndicadores();
        } finally {
            DB::disableQueryLog();
            DB::flushQueryLog();
        }

        $resposta->assertOk()
            ->assertJsonPath('marcado_como_ouvido', true)
            ->assertJsonPath('numero_audicoes', 2)
            ->assertJsonCount(2, 'audicoes_sincronizadas');

        self::assertStringContainsString(
            'Utilizador 1',
            $resposta->json('conteudo_indicador_html'),
        );

        self::assertStringContainsString(
            'Utilizador 2',
            $resposta->json('conteudo_indicador_html'),
        );

        self::assertCount(3, $consultasAjax);

        $this->assertDatabaseCount('audicoes', 4);
    }

    public function test_controlos_de_paginacao_e_ordenacao_uniformes(): void
    {
        $utilizador = Utilizador::factory()->create();

        $this->actingAs($utilizador, 'sessao')
            ->get(route('ouvir-mais-tarde.indice'))
            ->assertOk()
            ->assertSeeText('Pesquisar, filtrar e ordenar')
            ->assertSeeText('Resultados por página')
            ->assertSeeText('Limpar tudo')
            ->assertViewHas('porPagina', 10)
            ->assertViewHas('opcoesPorPagina', [5, 10, 20, 50])
            ->assertViewHas('ordenacaoAtual', 'recentes');

        foreach ([
            ['data', 'asc', 'antigos'],
            ['data', 'desc', 'recentes'],
            ['titulo', 'asc', 'alfabetica_asc'],
            ['titulo', 'desc', 'alfabetica_desc'],
        ] as [$campo, $ordem, $esperada]) {
            $this->get(route('ouvir-mais-tarde.indice', [
                'ordenar_por' => $campo,
                'ordem' => $ordem,
                'por_pagina' => 5,
            ]))
                ->assertOk()
                ->assertViewHas('ordenacaoAtual', $esperada)
                ->assertViewHas('porPagina', 5)
                ->assertViewHas(
                    'paginador',
                    static fn ($paginador): bool => $paginador->perPage() === 5,
                );
        }

        $this->get(route('ouvir-mais-tarde.indice', [
            'por_pagina' => 999,
        ]))
            ->assertOk()
            ->assertViewHas('porPagina', 10);
    }

    public function test_normaliza_parametros_invalidos(): void
    {
        $utilizador = Utilizador::factory()->create();

        $this->actingAs($utilizador, 'sessao')
            ->get(route('ouvir-mais-tarde.indice', [
                'tipo' => ['musica'],
                'ordenacao' => 'invalida',
                'pesquisa' => str_repeat('a', 101),
                'page' => '-1',
            ]))
            ->assertOk()
            ->assertViewHas('tipoAtual', 'todos')
            ->assertViewHas('ordenacaoAtual', 'recentes')
            ->assertViewHas(
                'pesquisaAtual',
                static fn ($valor): bool => $valor === null,
            );
    }
}
