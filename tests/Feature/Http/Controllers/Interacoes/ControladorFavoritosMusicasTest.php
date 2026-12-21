<?php

declare(strict_types=1);

namespace Tests\Feature\Http\Controllers\Interacoes;

use App\Enumeracoes\PapelUtilizador;
use App\Models\Autenticacao\Utilizador;
use App\Models\Interacoes\MusicaFavoritaUtilizador;
use App\Models\MetalThursday\MetalThursday;
use App\Models\MetalThursday\SeccaoMetalThursday;
use App\Models\MetalThursday\TipoSeccao;
use App\Models\Musica\FaixaLancamento;
use App\Models\Musica\Lancamento;
use App\Models\Musica\Musica;
use Illuminate\Contracts\Encryption\Encrypter;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Router;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Route;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Valida o contrato HTTP e a segurança dos favoritos de músicas.
 *
 * @since 2.0.0
 */
final class ControladorFavoritosMusicasTest extends TestCase
{
    use RefreshDatabase;

    private const TABELA = 'musicas_favoritas_utilizadores';

    protected function beforeRefreshingDatabase(): void
    {
        self::assertTrue(app()->environment('testing'));

        self::assertSame(
            'metalthursday_testes',
            DB::selectOne('SELECT DATABASE() AS nome')->nome,
        );
    }

    /** @return array<string, array{string}> */
    public static function origens(): array
    {
        return [
            'Música individual' => ['musica'],
            'Faixa de lançamento' => ['lancamento'],
        ];
    }

    #[Test]
    #[DataProvider('origens')]
    public function define_estado_de_forma_idempotente(string $tipo): void
    {
        Notification::fake();

        [$seccao, $musica] = $this->criarOrigem($tipo);
        $utilizador = Utilizador::factory()->create();

        $this->actingAs($utilizador, 'sessao');

        $resposta = $this->postJson($this->endereco($seccao), $this->dados($musica))
            ->assertOk()
            ->assertExactJson([
                'musica_id' => $musica->id,
                'favorita' => true,
                'mensagem' => 'Música adicionada aos favoritos.',
            ]);

        self::assertTrue($resposta->headers->hasCacheControlDirective('private'));
        self::assertTrue($resposta->headers->hasCacheControlDirective('no-store'));

        $this->postJson($this->endereco($seccao), $this->dados($musica))
            ->assertOk()
            ->assertJsonPath('favorita', true);

        $this->assertDatabaseCount(self::TABELA, 1);
        $this->assertDatabaseHas(self::TABELA, [
            'utilizador_id' => $utilizador->id,
            'musica_id' => $musica->id,
        ]);

        foreach ([1, 2] as $tentativa) {
            $this->postJson($this->endereco($seccao), $this->dados($musica, false))
                ->assertOk()
                ->assertJsonPath('favorita', false);
        }

        $this->assertDatabaseCount(self::TABELA, 0);
        $this->assertDatabaseCount('audicoes', 0);
        $this->assertDatabaseCount('avaliacoes', 0);
        $this->assertDatabaseCount('conteudos_ouvir_mais_tarde', 0);
        $this->assertDatabaseCount('musicas_favoritas_edicao', 0);
        Notification::assertNothingSent();
    }

    #[Test]
    public function sincroniza_a_mesma_musica_entre_origens_distintas(): void
    {
        [$individual, $musica] = $this->criarOrigem('musica');
        [$lancamento] = $this->criarOrigem(
            'lancamento',
            $musica,
            $individual->metalThursday,
            2,
        );

        $this->actingAs(Utilizador::factory()->create(), 'sessao');

        $this->postJson($this->endereco($individual), $this->dados($musica))
            ->assertOk();

        $this->postJson($this->endereco($lancamento), $this->dados($musica))
            ->assertOk();

        $this->assertDatabaseCount(self::TABELA, 1);

        $this->postJson($this->endereco($lancamento), $this->dados($musica, false))
            ->assertOk()
            ->assertJsonPath('favorita', false);

        $this->assertDatabaseCount(self::TABELA, 0);

        $this->postJson($this->endereco($lancamento), $this->dados($musica))
            ->assertOk();

        $this->postJson($this->endereco($individual), $this->dados($musica, false))
            ->assertOk()
            ->assertJsonPath('favorita', false);

        $this->assertDatabaseCount(self::TABELA, 0);
    }

    #[Test]
    public function isola_favoritos_incluindo_perante_superadministrador(): void
    {
        [$seccao, $musica] = $this->criarOrigem('musica');

        $primeiro = Utilizador::factory()->create();
        $segundo = Utilizador::factory()
            ->comPapel(PapelUtilizador::SuperAdministrador)
            ->create();

        $this->actingAs($primeiro, 'sessao')
            ->postJson($this->endereco($seccao), $this->dados($musica))
            ->assertOk();

        $registo = $primeiro->musicasFavoritasPessoais()->sole();
        $enderecoRemocao = route('musicas-favoritas.remover', $registo->id);

        $this->actingAs($segundo, 'sessao');

        $this->postJson($this->endereco($seccao), [
            ...$this->dados($musica, false),
            'utilizador_id' => $primeiro->id,
        ])->assertUnprocessable()
            ->assertJsonValidationErrors('utilizador_id');

        $this->postJson($this->endereco($seccao), $this->dados($musica, false))
            ->assertOk();

        $this->deleteJson($enderecoRemocao, ['utilizador_id' => $primeiro->id])
            ->assertUnprocessable();

        $this->deleteJson($enderecoRemocao)->assertNoContent();

        $this->assertDatabaseHas(self::TABELA, ['id' => $registo->id]);

        $this->postJson($this->endereco($seccao), $this->dados($musica))
            ->assertOk();

        $this->assertDatabaseCount(self::TABELA, 2);

        $this->actingAs($primeiro, 'sessao')
            ->deleteJson($enderecoRemocao)
            ->assertNoContent();

        $this->assertDatabaseCount(self::TABELA, 1);
        $this->assertDatabaseHas(self::TABELA, [
            'utilizador_id' => $segundo->id,
            'musica_id' => $musica->id,
        ]);
    }

    #[Test]
    public function remove_favorito_indisponivel_pelo_identificador_pessoal(): void
    {
        [$seccao, $musica] = $this->criarOrigem('musica');
        $utilizador = Utilizador::factory()->create();

        $this->actingAs($utilizador, 'sessao')
            ->postJson($this->endereco($seccao), $this->dados($musica))
            ->assertOk();

        $registo = $utilizador->musicasFavoritasPessoais()->sole();

        $musica->deleteOrFail();

        $this->postJson($this->endereco($seccao), $this->dados($musica, false))
            ->assertNotFound();

        $resposta = $this->deleteJson(route('musicas-favoritas.remover', $registo->id))
            ->assertNoContent();

        self::assertTrue($resposta->headers->hasCacheControlDirective('private'));
        self::assertTrue($resposta->headers->hasCacheControlDirective('no-store'));

        $this->deleteJson(route('musicas-favoritas.remover', $registo->id))
            ->assertNoContent();

        $this->assertDatabaseCount(self::TABELA, 0);
    }

    #[Test]
    #[DataProvider('origens')]
    public function rejeita_musica_que_nao_pertence_a_origem(string $tipo): void
    {
        [$seccao, $musica] = $this->criarOrigem($tipo);
        $outra = Musica::factory()->create();

        $this->actingAs(Utilizador::factory()->create(), 'sessao');

        $this->postJson($this->endereco($seccao), $this->dados($outra))
            ->assertStatus(409);

        $this->assertDatabaseCount(self::TABELA, 0);

        $this->postJson($this->endereco($seccao), $this->dados($musica))
            ->assertOk();
    }

    #[Test]
    public function rejeita_faixa_retirada_do_lancamento(): void
    {
        [$seccao, $musica] = $this->criarOrigem('lancamento');

        $this->actingAs(Utilizador::factory()->create(), 'sessao')
            ->postJson($this->endereco($seccao), $this->dados($musica))
            ->assertOk();

        FaixaLancamento::query()
            ->where('lancamento_id', $seccao->lancamento_id)
            ->where('musica_id', $musica->id)
            ->delete();

        $this->postJson($this->endereco($seccao), $this->dados($musica, false))
            ->assertStatus(409);

        $this->assertDatabaseCount(self::TABELA, 1);
    }

    #[Test]
    #[DataProvider('origens')]
    public function rejeita_musica_eliminada_logicamente(string $tipo): void
    {
        [$seccao, $musica] = $this->criarOrigem($tipo);
        $musica->deleteOrFail();

        $this->actingAs(Utilizador::factory()->create(), 'sessao')
            ->postJson($this->endereco($seccao), $this->dados($musica))
            ->assertNotFound();

        $this->assertDatabaseCount(self::TABELA, 0);
    }

    #[Test]
    #[DataProvider('origens')]
    public function rejeita_publicacao_futura(string $tipo): void
    {
        [$seccao, $musica] = $this->criarOrigem($tipo);

        $this->travelTo($seccao->metalThursday->data->subDay());

        $this->actingAs(Utilizador::factory()->create(), 'sessao')
            ->postJson($this->endereco($seccao), $this->dados($musica))
            ->assertNotFound();

        $this->assertDatabaseCount(self::TABELA, 0);
    }

    #[Test]
    public function rejeita_seccao_textual(): void
    {
        $seccao = SeccaoMetalThursday::factory()->create();
        $musica = Musica::factory()->create();

        $this->travelTo($seccao->metalThursday->data->addDay());

        $this->actingAs(Utilizador::factory()->create(), 'sessao')
            ->postJson($this->endereco($seccao), $this->dados($musica))
            ->assertNotFound();

        $this->assertDatabaseCount(self::TABELA, 0);
    }

    #[Test]
    public function rejeita_lancamento_eliminado_logicamente(): void
    {
        [$seccao, $musica] = $this->criarOrigem('lancamento');
        Lancamento::query()->findOrFail($seccao->lancamento_id)->deleteOrFail();

        $this->actingAs(Utilizador::factory()->create(), 'sessao')
            ->postJson($this->endereco($seccao), $this->dados($musica))
            ->assertNotFound();

        $this->assertDatabaseCount(self::TABELA, 0);
    }

    #[Test]
    public function rejeita_seccao_eliminada_logicamente(): void
    {
        [$seccao, $musica] = $this->criarOrigem('musica');
        $seccao->deleteOrFail();

        $this->actingAs(Utilizador::factory()->create(), 'sessao')
            ->postJson($this->endereco($seccao), $this->dados($musica))
            ->assertNotFound();

        $this->assertDatabaseCount(self::TABELA, 0);
    }

    /** @return array<string, array{string, int}> */
    public static function acessosInvalidos(): array
    {
        return [
            'Visitante' => ['visitante', 401],
            'Não verificado' => ['nao_verificado', 403],
            'Suspenso' => ['suspenso', 403],
        ];
    }

    #[Test]
    #[DataProvider('acessosInvalidos')]
    public function rejeita_utilizador_sem_acesso(string $tipo, int $estado): void
    {
        [$seccao, $musica] = $this->criarOrigem('musica');

        if ($tipo === 'nao_verificado') {
            $this->actingAs(Utilizador::factory()->naoVerificado()->create(), 'sessao');
        } elseif ($tipo === 'suspenso') {
            $responsavel = Utilizador::factory()
                ->comPapel(PapelUtilizador::SuperAdministrador)
                ->create();

            $this->actingAs(Utilizador::factory()->suspensoPor($responsavel)->create(), 'sessao');
        }

        $registo = MusicaFavoritaUtilizador::factory()->create();

        $this->postJson($this->endereco($seccao), $this->dados($musica))
            ->assertStatus($estado);

        $this->deleteJson(route('musicas-favoritas.remover', $registo->id))
            ->assertStatus($tipo === 'suspenso' ? 401 : $estado);

        $this->assertDatabaseCount(self::TABELA, 1);
        $this->assertDatabaseHas(self::TABELA, ['id' => $registo->id]);
    }

    /** @return array<string, array{string, mixed, bool}> */
    public static function dadosInvalidos(): array
    {
        return [
            'Estado ausente' => ['estado_desejado', null, true],
            'Estado inválido' => ['estado_desejado', 'alternar', false],
            'Música ausente' => ['musica_id', null, true],
            'Música zero' => ['musica_id', 0, false],
            'Música inválida' => ['musica_id', 'abc', false],
            'Música acima do limite' => ['musica_id', (string) PHP_INT_MAX.'0', false],
        ];
    }

    #[Test]
    #[DataProvider('dadosInvalidos')]
    public function rejeita_dados_invalidos(string $campo, mixed $valor, bool $omitir): void
    {
        [$seccao, $musica] = $this->criarOrigem('musica');

        $dados = $this->dados($musica);

        if ($omitir) {
            unset($dados[$campo]);
        } else {
            $dados[$campo] = $valor;
        }

        $this->actingAs(Utilizador::factory()->create(), 'sessao')
            ->postJson($this->endereco($seccao), $dados)
            ->assertUnprocessable()
            ->assertJsonValidationErrors($campo);

        $this->assertDatabaseCount(self::TABELA, 0);
    }

    #[Test]
    public function rejeita_identificadores_de_rota_fora_do_intervalo(): void
    {
        [, $musica] = $this->criarOrigem('musica');
        $this->actingAs(Utilizador::factory()->create(), 'sessao');

        foreach (['0', (string) PHP_INT_MAX.'0'] as $identificador) {
            $this->postJson(
                route('musicas-favoritas.definir-estado', $identificador),
                $this->dados($musica),
            )->assertNotFound();

            $this->deleteJson(route('musicas-favoritas.remover', $identificador))
                ->assertNotFound();
        }

        $this->assertDatabaseCount(self::TABELA, 0);
    }

    #[Test]
    public function partilha_limite_de_escrita_entre_rotas(): void
    {
        config(['interacoes.limites_pedidos_http.escritas_por_minuto' => 1]);

        [$seccao, $musica] = $this->criarOrigem('musica');
        $utilizador = Utilizador::factory()->create();

        $this->actingAs($utilizador, 'sessao')
            ->postJson($this->endereco($seccao), $this->dados($musica))
            ->assertOk();

        $registo = $utilizador->musicasFavoritasPessoais()->sole();
        $endereco = route('musicas-favoritas.remover', $registo->id);

        $this->deleteJson($endereco)->assertStatus(429)->assertHeader('Retry-After');

        $this->assertDatabaseCount(self::TABELA, 1);

        $this->travel(61)->seconds();

        $this->deleteJson($endereco)->assertNoContent();

        $this->assertDatabaseCount(self::TABELA, 0);
    }

    /** @return array<string, array{string}> */
    public static function operacoes(): array
    {
        return [
            'Adicionar' => ['adicionar'],
            'Remover na origem' => ['remover_origem'],
            'Remover registo' => ['remover_registo'],
        ];
    }

    #[Test]
    #[DataProvider('operacoes')]
    public function perda_de_verificacao_durante_pedido_impede_escrita(string $operacao): void
    {
        [$seccao, $musica] = $this->criarOrigem('musica');
        $utilizador = Utilizador::factory()->create();
        $registo = $operacao === 'adicionar'
            ? null
            : MusicaFavoritaUtilizador::factory()
                ->for($utilizador, 'utilizador')
                ->for($musica, 'musica')
                ->create();

        $this->actingAs($utilizador, 'sessao');

        $verificacaoRetirada = false;

        DB::connection()->beforeExecuting(
            static function (string $sql) use (&$verificacaoRetirada, $utilizador): void {
                $sql = mb_strtolower($sql);

                if (
                    $verificacaoRetirada
                    || DB::transactionLevel() < 2
                    || ! str_starts_with(ltrim($sql), 'select')
                    || ! str_contains($sql, 'utilizadores')
                    || ! str_contains($sql, 'for update')
                ) {
                    return;
                }

                $verificacaoRetirada = true;

                DB::table('utilizadores')
                    ->where('id', $utilizador->id)
                    ->update(['email_verified_at' => null]);
            },
        );

        $resposta = $operacao === 'remover_registo'
            ? $this->deleteJson(route('musicas-favoritas.remover', $registo->id))
            : $this->postJson(
                $this->endereco($seccao),
                $this->dados($musica, $operacao === 'adicionar'),
            );

        self::assertTrue($verificacaoRetirada);
        $resposta->assertForbidden();

        $this->assertDatabaseCount(self::TABELA, $registo === null ? 0 : 1);

        if ($registo !== null) {
            $this->assertDatabaseHas(self::TABELA, ['id' => $registo->id]);
        }
    }

    /** @return array<string, array{string, bool}> */
    public static function pedidosCsrf(): array
    {
        return [
            'POST sem token' => ['POST', false],
            'POST com token' => ['POST', true],
            'DELETE sem token' => ['DELETE', false],
            'DELETE com token' => ['DELETE', true],
        ];
    }

    #[Test]
    #[DataProvider('pedidosCsrf')]
    public function protege_escritas_com_csrf(string $metodo, bool $permitido): void
    {
        [$seccao, $musica] = $this->criarOrigem('musica');
        $utilizador = Utilizador::factory()->create();

        $nome = $metodo === 'POST'
            ? 'musicas-favoritas.definir-estado'
            : 'musicas-favoritas.remover';

        app(Kernel::class);
        $rota = Route::getRoutes()->getByName($nome);
        self::assertNotNull($rota);

        $classes = array_values(array_filter(
            app(Router::class)->gatherRouteMiddleware($rota),
            static fn (string $middleware): bool => is_a($middleware, PreventRequestForgery::class, true),
        ));
        self::assertCount(1, $classes);

        $middleware = \Mockery::mock(
            $classes[0],
            [app(), app(Encrypter::class)],
        )->makePartial()->shouldAllowMockingProtectedMethods();

        $middleware->shouldReceive('runningUnitTests')->once()->andReturn(false);
        app()->instance($classes[0], $middleware);

        $token = 'token-csrf-favoritos';
        $cabecalhos = $permitido ? ['X-CSRF-TOKEN' => $token] : [];

        $this->actingAs($utilizador, 'sessao')->withSession(['_token' => $token]);

        if ($metodo === 'POST') {
            $this->postJson($this->endereco($seccao), $this->dados($musica), $cabecalhos)
                ->assertStatus($permitido ? 200 : 419);

            $this->assertDatabaseCount(self::TABELA, $permitido ? 1 : 0);

            return;
        }

        $registo = MusicaFavoritaUtilizador::factory()
            ->for($utilizador, 'utilizador')
            ->for($musica, 'musica')
            ->create();

        $this->deleteJson(route($nome, $registo->id), [], $cabecalhos)
            ->assertStatus($permitido ? 204 : 419);

        $this->assertDatabaseCount(self::TABELA, $permitido ? 0 : 1);
    }

    /** @return array{SeccaoMetalThursday, Musica} */
    private function criarOrigem(
        string $tipo,
        ?Musica $musica = null,
        ?MetalThursday $publicacao = null,
        int $ordem = 1,
    ): array {
        $musica ??= Musica::factory()->create();
        $publicacao ??= MetalThursday::factory()->create();

        $tipoSeccao = TipoSeccao::factory()
            ->comDetalhes()
            ->create(['identificador' => $tipo]);

        $conteudo = $musica;

        if ($tipo === 'lancamento') {
            $conteudo = Lancamento::factory()->create();

            FaixaLancamento::factory()
                ->for($conteudo, 'lancamento')
                ->for($musica, 'musica')
                ->create(['ordem' => 1, 'posicao' => '1']);
        }

        $seccao = SeccaoMetalThursday::factory()
            ->comDetalhes()
            ->doTipo($tipoSeccao)
            ->paraMetalThursday($publicacao)
            ->naOrdem($ordem)
            ->create([
                $tipo.'_id' => $conteudo->id,
                'titulo' => $conteudo->titulo,
            ]);

        $this->travelTo($publicacao->data->addDay());

        return [$seccao, $musica];
    }

    private function endereco(SeccaoMetalThursday $seccao): string
    {
        return route('musicas-favoritas.definir-estado', $seccao->id);
    }

    /** @return array{musica_id: int, estado_desejado: bool} */
    private function dados(Musica $musica, bool $guardar = true): array
    {
        return [
            'musica_id' => $musica->id,
            'estado_desejado' => $guardar,
        ];
    }
}
