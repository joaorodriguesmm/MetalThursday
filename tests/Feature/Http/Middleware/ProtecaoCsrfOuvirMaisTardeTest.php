<?php

declare(strict_types=1);

namespace Tests\Feature\Http\Middleware;

use App\Models\Autenticacao\Utilizador;
use App\Models\MetalThursday\MetalThursday;
use Illuminate\Contracts\Encryption\Encrypter;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Router;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Valida a proteção CSRF efetiva das operações de audição futura.
 *
 * @since 2.0.0
 */
final class ProtecaoCsrfOuvirMaisTardeTest extends TestCase
{
    use RefreshDatabase;

    private const TABELA = 'conteudos_ouvir_mais_tarde';

    private const TOKEN = 'token-csrf-valido-para-testes';

    protected function beforeRefreshingDatabase(): void
    {
        self::assertTrue(app()->environment('testing'));

        self::assertSame(
            'metalthursday_testes',
            DB::selectOne('SELECT DATABASE() AS nome')->nome,
        );
    }

    /**
     * @return array<string, array{string, array<string, string>, bool}>
     */
    public static function pedidosCsrf(): array
    {
        $cenarios = [
            'sem token' => [
                [],
                false,
            ],
            'token incorreto' => [
                ['X-CSRF-TOKEN' => 'token-incorreto'],
                false,
            ],
            'token correto' => [
                ['X-CSRF-TOKEN' => self::TOKEN],
                true,
            ],
            'mesma origem' => [
                ['Sec-Fetch-Site' => 'same-origin'],
                true,
            ],
            'mesmo site sem token' => [
                ['Sec-Fetch-Site' => 'same-site'],
                false,
            ],
            'origem externa sem token' => [
                ['Sec-Fetch-Site' => 'cross-site'],
                false,
            ],
        ];

        $pedidos = [];

        foreach (['POST', 'DELETE'] as $metodo) {
            foreach ($cenarios as $nome => [$cabecalhos, $permitido]) {
                $pedidos[$metodo.' - '.$nome] = [
                    $metodo,
                    $cabecalhos,
                    $permitido,
                ];
            }
        }

        return $pedidos;
    }

    #[Test]
    #[DataProvider('pedidosCsrf')]
    public function protege_operacoes_mutaveis(
        string $metodo,
        array $cabecalhos,
        bool $permitido,
    ): void {
        $utilizador = Utilizador::factory()->create();
        $publicacao = MetalThursday::factory()->create();

        $this->travelTo($publicacao->data->addDay());

        $nomeRota = $metodo === 'POST'
            ? 'ouvir-mais-tarde.definir-estado'
            : 'ouvir-mais-tarde.remover';

        app(Kernel::class);

        $rota = Route::getRoutes()->getByName($nomeRota);

        self::assertNotNull($rota);

        $middlewares = app(Router::class)
            ->gatherRouteMiddleware($rota);

        $classesCsrf = array_values(array_filter(
            $middlewares,
            static fn (string $middleware): bool => is_a($middleware, PreventRequestForgery::class, true),
        ));

        self::assertCount(
            1,
            $classesCsrf,
            'Middlewares efetivos: '.implode(', ', $middlewares),
        );

        $this->ativarValidacaoCsrf($classesCsrf[0]);

        $this->actingAs($utilizador, 'sessao')
            ->withSession(['_token' => self::TOKEN]);

        if ($metodo === 'POST') {
            $endereco = route($nomeRota, [
                'tipoOrigem' => 'metal-thursday',
                'identificadorOrigem' => $publicacao->id,
            ]);

            $resposta = $this->postJson(
                $endereco,
                [
                    'estado_desejado' => true,
                    'tipo_conteudo' => 'metal_thursday',
                    'identificador_conteudo' => $publicacao->id,
                ],
                $cabecalhos,
            );

            $resposta->assertStatus($permitido ? 200 : 419);

            $this->assertDatabaseCount(
                self::TABELA,
                $permitido ? 1 : 0,
            );

            if ($permitido) {
                $this->assertDatabaseHas(self::TABELA, [
                    'utilizador_id' => $utilizador->id,
                    'metal_thursday_id' => $publicacao->id,
                ]);
            }

            return;
        }

        $identificador = DB::table(self::TABELA)->insertGetId([
            'utilizador_id' => $utilizador->id,
            'metal_thursday_id' => $publicacao->id,
        ]);

        $endereco = route($nomeRota, [
            'identificadorRegisto' => $identificador,
        ]);

        $this->deleteJson($endereco, [], $cabecalhos)
            ->assertStatus($permitido ? 204 : 419);

        $this->assertDatabaseCount(
            self::TABELA,
            $permitido ? 0 : 1,
        );

        if (! $permitido) {
            $this->assertDatabaseHas(self::TABELA, [
                'id' => $identificador,
                'utilizador_id' => $utilizador->id,
                'metal_thursday_id' => $publicacao->id,
            ]);
        }
    }

    #[Test]
    #[DataProvider('pedidosCsrf')]
    public function protege_acoes_da_lista_pessoal(
        string $metodo,
        array $cabecalhos,
        bool $permitido,
    ): void {
        $utilizador = Utilizador::factory()->create();
        $publicacao = MetalThursday::factory()->create();

        $this->travelTo($publicacao->data->addDay());

        $identificador = DB::table(self::TABELA)->insertGetId([
            'utilizador_id' => $utilizador->id,
            'metal_thursday_id' => $publicacao->id,
        ]);

        $nomeRota = $metodo === 'POST'
            ? 'ouvir-mais-tarde.lista.ouvir'
            : 'ouvir-mais-tarde.lista.remover';

        app(Kernel::class);

        $rota = Route::getRoutes()->getByName($nomeRota);

        self::assertNotNull($rota);

        $middlewares = app(Router::class)
            ->gatherRouteMiddleware($rota);

        $classesCsrf = array_values(array_filter(
            $middlewares,
            static fn (string $middleware): bool => is_a($middleware, PreventRequestForgery::class, true),
        ));

        self::assertCount(1, $classesCsrf);

        $this->ativarValidacaoCsrf($classesCsrf[0]);

        $this->actingAs($utilizador, 'sessao')
            ->withSession(['_token' => self::TOKEN]);

        $parametros = [
            'identificadorRegisto' => $identificador,
        ];

        if ($metodo === 'POST') {
            $parametros['tipoAudivel'] = 'metal-thursday';
            $parametros['identificadorAudivel'] = $publicacao->id;
        }

        $endereco = route($nomeRota, $parametros);

        $resposta = $this->post(
            $endereco,
            $metodo === 'DELETE' ? ['_method' => 'DELETE'] : [],
            $cabecalhos,
        );

        $resposta->assertStatus($permitido ? 302 : 419);

        if ($permitido) {
            $resposta->assertRedirect(
                route('ouvir-mais-tarde.indice'),
            );
        }

        $this->assertDatabaseCount(
            self::TABELA,
            $permitido ? 0 : 1,
        );

        $this->assertDatabaseCount(
            'audicoes',
            $metodo === 'POST' && $permitido ? 1 : 0,
        );

        if ($metodo === 'POST' && $permitido) {
            $this->assertDatabaseHas('audicoes', [
                'utilizador_id' => $utilizador->id,
                'tipo_audivel' => $publicacao->getMorphClass(),
                'audivel_id' => $publicacao->id,
            ]);
        }

        if (! $permitido) {
            $this->assertDatabaseHas(self::TABELA, [
                'id' => $identificador,
                'utilizador_id' => $utilizador->id,
                'metal_thursday_id' => $publicacao->id,
            ]);
        }
    }

    #[Test]
    public function recuperacao_da_verificacao_exige_protecao_csrf(): void
    {
        $utilizador = Utilizador::factory()->create([
            'email_verified_at' => null,
        ]);

        app(Kernel::class);

        $rota = Route::getRoutes()->getByName(
            'autenticacao.verificacao-email.recuperar',
        );

        self::assertNotNull($rota);

        $middlewares = app(Router::class)
            ->gatherRouteMiddleware($rota);

        $classesCsrf = array_values(array_filter(
            $middlewares,
            static fn (string $middleware): bool => is_a($middleware, PreventRequestForgery::class, true),
        ));

        self::assertCount(1, $classesCsrf);

        $this->ativarValidacaoCsrf($classesCsrf[0]);

        $this->actingAs($utilizador, 'sessao')
            ->withSession(['_token' => self::TOKEN])
            ->post(
                route('autenticacao.verificacao-email.recuperar'),
                [],
                ['Sec-Fetch-Site' => 'cross-site'],
            )
            ->assertStatus(419);

        $this->assertAuthenticatedAs($utilizador, 'sessao');
    }

    /**
     * Mantém a implementação real do Laravel, desativando apenas
     * a dispensa automática da validação durante os testes.
     */
    private function ativarValidacaoCsrf(string $classe): void
    {
        $middleware = \Mockery::mock(
            $classe,
            [app(), app(Encrypter::class)],
        )->makePartial()
            ->shouldAllowMockingProtectedMethods();

        $middleware->shouldReceive('runningUnitTests')
            ->once()
            ->andReturn(false);

        app()->instance($classe, $middleware);
    }
}
