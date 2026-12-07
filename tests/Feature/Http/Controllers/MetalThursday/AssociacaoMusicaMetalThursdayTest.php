<?php

declare(strict_types=1);

namespace Tests\Feature\Http\Controllers\MetalThursday;

use App\Models\Autenticacao\Utilizador;
use App\Models\MetalThursday\Edicao;
use App\Models\MetalThursday\MetalThursday;
use App\Models\MetalThursday\RascunhoMetalThursday;
use App\Models\MetalThursday\ReservaMetalThursday;
use App\Models\MetalThursday\TipoSeccao;
use App\Models\Musica\Artista;
use App\Models\Musica\Musica;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

final class AssociacaoMusicaMetalThursdayTest extends TestCase
{
    use RefreshDatabase;

    protected function beforeRefreshingDatabase(): void
    {
        self::assertTrue(app()->environment('testing'));
        self::assertSame('metalthursday_testes', DB::connection()->getDatabaseName());
        self::assertSame('metalthursday_testes', DB::selectOne('SELECT DATABASE() AS nome')->nome);
    }

    #[Test]
    public function permite_criar_musica_nova_sem_alterar_titulo_ou_artista(): void
    {
        [$metalThursday, $dados, $musica] = $this->contextoEdicao();
        $dados['versao_edicao'] = $metalThursday->versao_edicao;

        $url = route('metal-thursday.atualizar', $metalThursday);

        $dados['seccoes'][0]['musica_id'] = $musica->id;

        $this->patchJson($url, $dados)->assertOk();

        $seccao = $metalThursday->seccoes()->firstOrFail();

        $dados['versao_edicao'] = 1;
        $dados['seccoes'][0]['id'] = $seccao->id;
        $dados['seccoes'][0]['musica_id'] = null;
        $dados['seccoes'][0]['criar_musica_nova'] = '0';

        $this->patchJson($url, $dados)->assertOk();

        self::assertSame($musica->id, $seccao->refresh()->musica_id);
        $this->assertDatabaseCount('musicas', 1);

        $dados['versao_edicao'] = 2;
        $dados['seccoes'][0]['criar_musica_nova'] = '1';

        $this->patchJson($url, $dados)->assertOk();

        $seccao->refresh();

        self::assertNotNull($seccao->musica_id);
        self::assertNotSame($musica->id, $seccao->musica_id);
        self::assertSame('Orion', $seccao->musica?->titulo);
        self::assertSame('Orion', $musica->refresh()->titulo);

        $this->assertDatabaseCount('musicas', 2);
    }

    #[Test]
    public function permite_regularizacao_explicita_de_seccao_historica(): void
    {
        [$metalThursday, $dados, $musica] = $this->contextoEdicao();
        $dados['versao_edicao'] = $metalThursday->versao_edicao;

        $url = route('metal-thursday.atualizar', $metalThursday);

        $dados['seccoes'][0]['musica_id'] = $musica->id;

        $this->patchJson($url, $dados)->assertOk();

        $seccao = $metalThursday->seccoes()->firstOrFail();
        $seccao->musica()->dissociate();
        $seccao->saveOrFail();

        $dados['versao_edicao'] = 1;
        $dados['seccoes'][0]['id'] = $seccao->id;
        $dados['seccoes'][0]['musica_id'] = null;
        $dados['seccoes'][0]['criar_musica_nova'] = true;

        $this->patchJson($url, $dados)->assertOk();

        self::assertNotNull($seccao->refresh()->musica_id);
        self::assertNotSame($musica->id, $seccao->musica_id);

        $this->assertDatabaseCount('musicas', 2);
    }

    #[Test]
    public function rejeita_selecao_e_criacao_simultaneas(): void
    {
        [$metalThursday, $dados, $musica] = $this->contextoEdicao();
        $dados['versao_edicao'] = $metalThursday->versao_edicao;

        $dados['seccoes'][0]['musica_id'] = $musica->id;
        $dados['seccoes'][0]['criar_musica_nova'] = true;

        $this->patchJson(
            route('metal-thursday.atualizar', $metalThursday),
            $dados,
        )->assertUnprocessable()
            ->assertJsonValidationErrors('seccoes.0.criar_musica_nova');

        $this->assertDatabaseCount('musicas', 1);
        $this->assertDatabaseCount('seccoes_metal_thursday', 0);
    }

    #[Test]
    public function rejeita_criacao_explicita_em_tipo_incompativel(): void
    {
        [$metalThursday, $dados] = $this->contextoEdicao();
        $dados['versao_edicao'] = $metalThursday->versao_edicao;

        $tipo = TipoSeccao::factory()->semDetalhes()->create();

        $dados['seccoes'][0] = [
            'tipo_seccao_id' => $tipo->id,
            'descricao' => 'Secção sem detalhes.',
            'criar_musica_nova' => true,
        ];

        $this->patchJson(
            route('metal-thursday.atualizar', $metalThursday),
            $dados,
        )->assertUnprocessable()
            ->assertJsonValidationErrors('seccoes.0.criar_musica_nova');

        $this->assertDatabaseCount('seccoes_metal_thursday', 0);
    }

    #[Test]
    public function rejeita_intencao_de_criacao_malformada(): void
    {
        [$metalThursday, $dados] = $this->contextoEdicao();
        $dados['versao_edicao'] = $metalThursday->versao_edicao;

        $url = route('metal-thursday.atualizar', $metalThursday);

        foreach ([2, 'invalido', [], null] as $valor) {
            $dados['seccoes'][0]['criar_musica_nova'] = $valor;

            $this->patchJson($url, $dados)
                ->assertUnprocessable()
                ->assertJsonValidationErrors('seccoes.0.criar_musica_nova');
        }

        $this->assertDatabaseCount('musicas', 1);
        $this->assertDatabaseCount('seccoes_metal_thursday', 0);
    }

    #[Test]
    public function preserva_intencao_de_criacao_no_rascunho(): void
    {
        $responsavel = Utilizador::factory()->create();

        $reserva = ReservaMetalThursday::factory()
            ->comResponsavel($responsavel)
            ->create();

        $url = route('metal-thursday.reservas.rascunho.guardar', $reserva);

        $this->actingAs($responsavel, 'sessao')->post($url, [
            'seccoes' => [[
                'titulo' => 'Orion',
                'criar_musica_nova' => '1',
            ]],
        ])->assertSessionHas('sucesso');

        $rascunho = RascunhoMetalThursday::query()->firstOrFail();

        self::assertTrue(
            $rascunho->dados['seccoes'][0]['criar_musica_nova'],
        );

        $this->get(route('metal-thursday.reservas.preparar', $reserva))
            ->assertOk()
            ->assertViewHas(
                'seccoesFormulario',
                static fn (array $seccoes): bool => $seccoes[0]['criar_musica_nova'] === true,
            );

        $this->assertDatabaseCount('musicas', 0);
        $this->assertDatabaseCount('metal_thursdays', 0);
    }

    #[Test]
    public function finaliza_rascunho_com_reutilizacao_e_criacao_explicita(): void
    {
        $this->travelTo(
            CarbonImmutable::parse(
                '2026-08-27 12:00:00',
                'Europe/Lisbon',
            ),
        );

        Notification::fake();

        $responsavel = Utilizador::factory()->create();
        $proximoNomeado = Utilizador::factory()->create();

        $data = CarbonImmutable::parse('2026-09-10');

        Edicao::factory()->comPeriodo(
            $data->startOfMonth(),
            $data->endOfMonth(),
        )->create();

        $reserva = ReservaMetalThursday::factory()
            ->comData($data)
            ->comResponsavel($responsavel)
            ->create();

        $artista = Artista::factory()->create();

        $tipo = TipoSeccao::factory()->comDetalhes()->create([
            'identificador' => 'musica',
        ]);

        $musica = Musica::factory()->create([
            'titulo' => 'Orion',
        ]);

        $musica->artistas()->attach($artista->id);

        $seccao = [
            'tipo_seccao_id' => $tipo->id,
            'artista_id' => $artista->id,
            'titulo' => 'Orion',
            'descricao' => 'Descrição da música.',
            'ano' => 1986,
            'ligacoes' => [],
        ];

        $dados = [
            'proximo_nomeado_id' => $proximoNomeado->id,
            'seccoes' => [
                [
                    ...$seccao,
                    'musica_id' => (string) $musica->id,
                    'criar_musica_nova' => '0',
                ],
                [
                    ...$seccao,
                    'musica_id' => null,
                    'criar_musica_nova' => '1',
                ],
            ],
        ];

        $this->actingAs($responsavel, 'sessao')
            ->post(
                route('metal-thursday.reservas.rascunho.guardar', $reserva),
                $dados,
            )
            ->assertSessionHas('sucesso');

        $this->assertDatabaseCount('musicas', 1);
        $this->assertDatabaseCount('metal_thursdays', 0);

        $resposta = $this->get(
            route('metal-thursday.reservas.preparar', $reserva),
        )->assertOk();

        self::assertMatchesRegularExpression(
            '/name="seccoes\[0\]\[musica_id\]"\s+value="'.$musica->id.'"/',
            (string) $resposta->getContent(),
        );

        self::assertMatchesRegularExpression(
            '/name="seccoes\[1\]\[criar_musica_nova\]"\s+value="1"/',
            (string) $resposta->getContent(),
        );

        $this->post(
            route('metal-thursday.reservas.guardar', $reserva),
            $dados,
        )->assertRedirect(route('inicio'))
            ->assertSessionHas('sucesso');

        $reserva->refresh();

        self::assertTrue($reserva->estaCumprida());
        self::assertNotNull($reserva->metal_thursday_id);

        $metalThursday = MetalThursday::query()
            ->findOrFail($reserva->metal_thursday_id);

        $seccoes = $metalThursday->seccoes()
            ->orderBy('ordem')
            ->get();

        self::assertCount(2, $seccoes);
        self::assertSame($musica->id, $seccoes[0]->musica_id);
        self::assertNotNull($seccoes[1]->musica_id);
        self::assertNotSame($musica->id, $seccoes[1]->musica_id);

        $this->assertDatabaseCount('musicas', 2);
        $this->assertDatabaseCount('metal_thursdays', 1);
        $this->assertDatabaseCount('rascunhos_metal_thursday', 0);
    }

    #[Test]
    public function versionamento_preserva_versao_submetida_apos_conflito(): void
    {
        [$metalThursday, $dados, $musica] = $this->contextoEdicao();

        $urlEdicao = route('metal-thursday.editar', $metalThursday);
        $urlAtualizacao = route('metal-thursday.atualizar', $metalThursday);

        $dados['versao_edicao'] = '0';
        $dados['seccoes'][0]['musica_id'] = $musica->id;

        $resposta = $this->get($urlEdicao)->assertOk();

        self::assertMatchesRegularExpression(
            '/name="versao_edicao"\s+value="0"/',
            (string) $resposta->getContent(),
        );

        $dados['nome'] = 'Primeira edição válida';

        $this->patchJson($urlAtualizacao, $dados)->assertOk();

        self::assertSame(
            1,
            $metalThursday->refresh()->versao_edicao,
        );

        $seccao = $metalThursday->seccoes()->sole();

        $dados['seccoes'][0]['id'] = $seccao->id;
        $dados['nome'] = 'Edição desatualizada';

        $respostaConflito = $this->from($urlEdicao)
            ->patch($urlAtualizacao, $dados)
            ->assertRedirect($urlEdicao)
            ->assertSessionHasErrors('versao_edicao')
            ->assertSessionHas('_old_input.versao_edicao', '0');

        // Reproduz a continuidade da sessão de um navegador real.
        $cookieSessao = $respostaConflito->getCookie(
            (string) config('session.cookie'),
        );

        self::assertNotNull($cookieSessao);

        $this->withCookie(
            $cookieSessao->getName(),
            (string) $cookieSessao->getValue(),
        );

        $resposta = $this->get($urlEdicao)->assertOk();

        self::assertTrue(
            str_contains(
                (string) $resposta->getContent(),
                'Esta MetalThursday já foi alterada.',
            ),
            'A mensagem de conflito deve ser apresentada no formulário.',
        );

        self::assertMatchesRegularExpression(
            '/id="erro-versao-edicao-metal-thursday"\s+class="invalid-feedback\s+alert\s+alert-danger\s+mb-3\s+d-block\s*"\s+role="alert"\s*>/',
            (string) $resposta->getContent(),
        );

        self::assertMatchesRegularExpression(
            '/name="versao_edicao"\s+value="0"/',
            (string) $resposta->getContent(),
        );

        self::assertSame(
            'Primeira edição válida',
            $metalThursday->refresh()->nome,
        );

        self::assertSame(1, $metalThursday->versao_edicao);

        // Uma abertura posterior, sem dados antigos, recebe a versão atual.
        $resposta = $this->get($urlEdicao)->assertOk();

        self::assertMatchesRegularExpression(
            '/name="versao_edicao"\s+value="1"/',
            (string) $resposta->getContent(),
        );

        $this->assertDatabaseCount('musicas', 1);
        $this->assertDatabaseCount('seccoes_metal_thursday', 1);
    }

    #[Test]
    public function versionamento_rejeita_edicao_sem_versao(): void
    {
        [$metalThursday, $dados] = $this->contextoEdicao();
        $dados['versao_edicao'] = $metalThursday->versao_edicao;

        unset($dados['versao_edicao']);

        $this->patchJson(
            route('metal-thursday.atualizar', $metalThursday),
            $dados,
        )->assertUnprocessable()
            ->assertJsonValidationErrors('versao_edicao');

        self::assertSame(
            0,
            $metalThursday->refresh()->versao_edicao,
        );

        $this->assertDatabaseCount('musicas', 1);
        $this->assertDatabaseCount('seccoes_metal_thursday', 0);
    }

    #[Test]
    public function versionamento_impede_repeticao_de_criacao_explicita(): void
    {
        [$metalThursday, $dados, $musica] = $this->contextoEdicao();
        $dados['versao_edicao'] = $metalThursday->versao_edicao;

        $url = route('metal-thursday.atualizar', $metalThursday);

        $dados['versao_edicao'] = '0';
        $dados['seccoes'][0]['musica_id'] = null;
        $dados['seccoes'][0]['criar_musica_nova'] = true;

        $this->patchJson($url, $dados)->assertOk();

        self::assertSame(
            1,
            $metalThursday->refresh()->versao_edicao,
        );

        $seccao = $metalThursday->seccoes()->firstOrFail();
        $identificadorCriado = $seccao->musica_id;

        self::assertNotNull($identificadorCriado);
        self::assertNotSame($musica->id, $identificadorCriado);

        $this->assertDatabaseCount('musicas', 2);

        // Repete exatamente o pedido original.
        $this->patchJson($url, $dados)
            ->assertUnprocessable()
            ->assertJsonValidationErrors('versao_edicao');

        self::assertSame(
            1,
            $metalThursday->refresh()->versao_edicao,
        );

        self::assertSame(
            $identificadorCriado,
            $seccao->refresh()->musica_id,
        );

        $this->assertDatabaseCount('musicas', 2);
        $this->assertDatabaseCount('seccoes_metal_thursday', 1);

        // Uma nova edição, com a versão atual, pode criar outra homónima.
        $dados['versao_edicao'] = 1;
        $dados['seccoes'][0]['id'] = $seccao->id;

        $this->patchJson($url, $dados)->assertOk();

        self::assertSame(
            2,
            $metalThursday->refresh()->versao_edicao,
        );

        self::assertNotSame(
            $identificadorCriado,
            $seccao->refresh()->musica_id,
        );

        $this->assertDatabaseCount('musicas', 3);
        $this->assertDatabaseCount('seccoes_metal_thursday', 1);
    }

    #[Test]
    public function versionamento_reverte_incremento_quando_persistencia_falha(): void
    {
        [$metalThursday, $dados] = $this->contextoEdicao();
        $dados['versao_edicao'] = $metalThursday->versao_edicao;

        $dados['versao_edicao'] = 0;
        $dados['seccoes'][0]['musica_id'] = null;
        $dados['seccoes'][0]['criar_musica_nova'] = true;

        $dados['seccoes'][] = [
            ...$dados['seccoes'][0],
            'musica_id' => PHP_INT_MAX,
            'criar_musica_nova' => false,
        ];

        $this->patchJson(
            route('metal-thursday.atualizar', $metalThursday),
            $dados,
        )->assertUnprocessable()
            ->assertJsonValidationErrors('seccoes.1.musica_id');

        self::assertSame(
            0,
            $metalThursday->refresh()->versao_edicao,
        );

        $this->assertDatabaseCount('musicas', 1);
        $this->assertDatabaseCount('seccoes_metal_thursday', 0);
    }

    #[Test]
    public function aceita_identificador_musical_enviado_pelo_formulario(): void
    {
        [$metalThursday, $dados, $musica] = $this->contextoEdicao();
        $dados['versao_edicao'] = $metalThursday->versao_edicao;

        $dados['seccoes'][0]['musica_id'] = (string) $musica->id;

        $this->patchJson(
            route('metal-thursday.atualizar', $metalThursday),
            $dados,
        )->assertOk();

        $this->assertDatabaseHas('seccoes_metal_thursday', [
            'metal_thursday_id' => $metalThursday->id,
            'musica_id' => $musica->id,
        ]);

        $this->assertDatabaseCount('musicas', 1);
    }

    #[Test]
    public function rejeita_musica_incompativel_com_erro_de_validacao(): void
    {
        [$metalThursday, $dados] = $this->contextoEdicao();
        $dados['versao_edicao'] = $metalThursday->versao_edicao;

        $outroArtista = Artista::factory()->create();
        $outraMusica = Musica::factory()->create(['titulo' => 'Orion']);
        $outraMusica->artistas()->attach($outroArtista->id);

        $dados['seccoes'][0]['musica_id'] = $outraMusica->id;

        $this->patchJson(
            route('metal-thursday.atualizar', $metalThursday),
            $dados,
        )->assertUnprocessable()
            ->assertJsonValidationErrors('seccoes.0.musica_id');

        $this->assertDatabaseCount('seccoes_metal_thursday', 0);
        $this->assertDatabaseCount('musicas', 2);
    }

    #[Test]
    public function rejeita_identificadores_invalidos_e_inexistentes(): void
    {
        [$metalThursday, $dados] = $this->contextoEdicao();
        $dados['versao_edicao'] = $metalThursday->versao_edicao;

        foreach ([-1, 0, 'invalido', PHP_INT_MAX] as $identificador) {
            $dados['seccoes'][0]['musica_id'] = $identificador;

            $this->patchJson(
                route('metal-thursday.atualizar', $metalThursday),
                $dados,
            )->assertUnprocessable()
                ->assertJsonValidationErrors('seccoes.0.musica_id');
        }

        $this->assertDatabaseCount('seccoes_metal_thursday', 0);
        $this->assertDatabaseCount('musicas', 1);
    }

    #[Test]
    public function rejeita_musica_num_tipo_sem_detalhes(): void
    {
        [$metalThursday, $dados, $musica] = $this->contextoEdicao();
        $dados['versao_edicao'] = $metalThursday->versao_edicao;

        $tipo = TipoSeccao::factory()->semDetalhes()->create();

        $dados['seccoes'][0] = [
            'tipo_seccao_id' => $tipo->id,
            'descricao' => 'Secção sem detalhes.',
            'musica_id' => $musica->id,
        ];

        $this->patchJson(
            route('metal-thursday.atualizar', $metalThursday),
            $dados,
        )->assertUnprocessable()
            ->assertJsonValidationErrors('seccoes.0.musica_id');

        $this->assertDatabaseCount('seccoes_metal_thursday', 0);
    }

    #[Test]
    public function guarda_e_recupera_musica_no_rascunho_sem_publicar(): void
    {
        $responsavel = Utilizador::factory()->create();
        $reserva = ReservaMetalThursday::factory()
            ->comResponsavel($responsavel)
            ->create();

        $musica = Musica::factory()->create(['titulo' => 'Orion']);

        $url = route('metal-thursday.reservas.rascunho.guardar', $reserva);

        $this->actingAs($responsavel, 'sessao')->post($url, [
            'seccoes' => [[
                'titulo' => 'Orion',
                'descricao' => 'Preparação da secção.',
                'musica_id' => (string) $musica->id,
            ]],
        ])->assertSessionHas('sucesso');

        $rascunho = RascunhoMetalThursday::query()->firstOrFail();

        self::assertSame(
            $musica->id,
            $rascunho->dados['seccoes'][0]['musica_id'],
        );

        $this->get(route('metal-thursday.reservas.preparar', $reserva))
            ->assertOk()
            ->assertViewHas(
                'seccoesFormulario',
                static fn (array $seccoes): bool => $seccoes[0]['musica_id'] === $musica->id,
            );

        $this->postJson($url, [
            'seccoes' => [['musica_id' => -1]],
        ])->assertUnprocessable()
            ->assertJsonValidationErrors('seccoes.0.musica_id');

        self::assertSame(
            $musica->id,
            $rascunho->refresh()->dados['seccoes'][0]['musica_id'],
        );

        $this->assertDatabaseCount('metal_thursdays', 0);
        $this->assertDatabaseCount('seccoes_metal_thursday', 0);
        $this->assertDatabaseCount('musicas', 1);
        $this->assertDatabaseCount('artista_musica', 0);
    }

    /** @return array{MetalThursday, array<string, mixed>, Musica} */
    private function contextoEdicao(): array
    {
        $autor = Utilizador::factory()->create();

        $this->actingAs($autor, 'sessao');

        $edicao = Edicao::factory()->comPeriodo(
            CarbonImmutable::parse('2026-01-01'),
            CarbonImmutable::parse('2026-01-31'),
        )->create();

        $metalThursday = MetalThursday::factory()
            ->comAutor($autor)
            ->comEdicao($edicao)
            ->comData(CarbonImmutable::parse('2026-01-08'))
            ->create(['proximo_nomeado_id' => null]);

        $tipo = TipoSeccao::factory()->comDetalhes()->create([
            'identificador' => 'musica',
        ]);

        $artista = Artista::factory()->create();

        $musica = Musica::factory()->create(['titulo' => 'Orion']);
        $musica->artistas()->attach($artista->id);

        return [
            $metalThursday,
            [
                'data' => '2026-01-08',
                'nome' => null,
                'autor_id' => $autor->id,
                'proximo_nomeado_id' => null,
                'seccoes' => [[
                    'tipo_seccao_id' => $tipo->id,
                    'artista_id' => $artista->id,
                    'titulo' => 'Orion',
                    'descricao' => 'Descrição da música.',
                    'ano' => 1986,
                    'ligacoes' => [],
                ]],
            ],
            $musica,
        ];
    }
}
