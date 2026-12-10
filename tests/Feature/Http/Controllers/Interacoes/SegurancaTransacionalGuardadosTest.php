<?php

declare(strict_types=1);

namespace Tests\Feature\Http\Controllers\Interacoes;

use App\Models\Autenticacao\Utilizador;
use App\Models\MetalThursday\MetalThursday;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Valida a segurança transacional das audições e dos guardados.
 *
 * @since 2.0.0
 */
final class SegurancaTransacionalGuardadosTest extends TestCase
{
    use RefreshDatabase;

    private const TABELA = 'conteudos_ouvir_mais_tarde';

    protected function beforeRefreshingDatabase(): void
    {
        self::assertTrue(app()->environment('testing'));

        self::assertSame(
            'metalthursday_testes',
            DB::selectOne('SELECT DATABASE() AS nome')->nome,
        );
    }

    public static function operacoes(): array
    {
        return [
            'guardar' => ['guardar'],
            'remover por ajax' => ['remover_ajax'],
            'remover pela lista' => ['remover_lista'],
            'ouvir pela lista' => ['ouvir_lista'],
            'adicionar audicao' => ['adicionar_audicao'],
            'remover audicao' => ['remover_audicao'],
        ];
    }

    #[Test]
    #[DataProvider('operacoes')]
    public function perda_de_verificacao_durante_pedido_impede_escrita(
        string $operacao,
    ): void {
        Notification::fake();

        $utilizador = Utilizador::factory()->create();
        $publicacao = MetalThursday::factory()->create();

        $this->travelTo($publicacao->data->addDay());

        self::assertTrue($utilizador->hasVerifiedEmail());

        $guardado = in_array($operacao, [
            'remover_ajax',
            'remover_lista',
            'ouvir_lista',
        ], true);

        $ouvido = $operacao === 'remover_audicao';

        $identificador = $guardado
            ? DB::table(self::TABELA)->insertGetId([
                'utilizador_id' => $utilizador->id,
                'metal_thursday_id' => $publicacao->id,
            ])
            : null;

        if ($ouvido) {
            $publicacao->audicoes()->create([
                'utilizador_id' => $utilizador->id,
            ]);
        }

        $this->actingAs($utilizador, 'sessao');

        $verificacaoRetirada = false;
        $identificadorUtilizador = $utilizador->id;

        DB::connection()->beforeExecuting(
            static function (string $sql) use (
                &$verificacaoRetirada,
                $identificadorUtilizador,
            ): void {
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

                self::assertSame(
                    1,
                    DB::table('utilizadores')
                        ->where('id', $identificadorUtilizador)
                        ->update(['email_verified_at' => null]),
                );
            },
        );

        $parametrosAudicao = [
            'tipoAudivel' => 'metal-thursday',
            'identificadorAudivel' => $publicacao->id,
        ];

        $resposta = match ($operacao) {
            'guardar' => $this->postJson(
                route('ouvir-mais-tarde.definir-estado', [
                    'tipoOrigem' => 'metal-thursday',
                    'identificadorOrigem' => $publicacao->id,
                ]),
                [
                    'estado_desejado' => true,
                    'tipo_conteudo' => 'metal_thursday',
                    'identificador_conteudo' => $publicacao->id,
                ],
            ),

            'remover_ajax' => $this->deleteJson(
                route('ouvir-mais-tarde.remover', $identificador),
            ),

            'remover_lista' => $this->delete(
                route('ouvir-mais-tarde.lista.remover', $identificador),
            ),

            'ouvir_lista' => $this->post(
                route('ouvir-mais-tarde.lista.ouvir', [
                    ...$parametrosAudicao,
                    'identificadorRegisto' => $identificador,
                ]),
            ),

            default => $this->postJson(
                route('audicoes.alternar', $parametrosAudicao),
                ['estado_desejado' => ! $ouvido],
            ),
        };

        self::assertTrue($verificacaoRetirada);

        $resposta->assertForbidden();

        $this->assertDatabaseCount(
            self::TABELA,
            $guardado ? 1 : 0,
        );

        $this->assertDatabaseCount(
            'audicoes',
            $ouvido ? 1 : 0,
        );

        if ($guardado) {
            $this->assertDatabaseHas(self::TABELA, [
                'id' => $identificador,
                'utilizador_id' => $utilizador->id,
                'metal_thursday_id' => $publicacao->id,
            ]);
        }

        Notification::assertNothingSent();
    }

    public static function identificadoresInvalidos(): array
    {
        return [
            'zero' => ['0'],
            'acima do limite inteiro' => [(string) PHP_INT_MAX.'0'],
            'numero excessivo' => [str_repeat('9', 80)],
        ];
    }

    #[Test]
    #[DataProvider('identificadoresInvalidos')]
    public function identificador_audivel_invalido_devolve_404(
        string $identificadorInvalido,
    ): void {
        $utilizador = Utilizador::factory()->create();
        $publicacao = MetalThursday::factory()->create();

        $this->travelTo($publicacao->data->addDay());

        $guardado = DB::table(self::TABELA)->insertGetId([
            'utilizador_id' => $utilizador->id,
            'metal_thursday_id' => $publicacao->id,
        ]);

        $this->actingAs($utilizador, 'sessao');

        $parametros = [
            'tipoAudivel' => 'metal-thursday',
            'identificadorAudivel' => $identificadorInvalido,
        ];

        $this->postJson(
            route('audicoes.alternar', $parametros),
            ['estado_desejado' => true],
        )->assertNotFound();

        $this->post(
            route('ouvir-mais-tarde.lista.ouvir', [
                ...$parametros,
                'identificadorRegisto' => $guardado,
            ]),
        )->assertNotFound();

        $this->assertDatabaseCount('audicoes', 0);

        $this->assertDatabaseHas(self::TABELA, [
            'id' => $guardado,
            'utilizador_id' => $utilizador->id,
            'metal_thursday_id' => $publicacao->id,
        ]);
    }
}
