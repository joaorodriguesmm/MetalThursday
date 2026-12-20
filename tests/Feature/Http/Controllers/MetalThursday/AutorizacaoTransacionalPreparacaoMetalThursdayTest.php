<?php

declare(strict_types=1);

namespace Tests\Feature\Http\Controllers\MetalThursday;

use App\Enumeracoes\PapelUtilizador;
use App\Models\Autenticacao\Utilizador;
use App\Models\MetalThursday\Edicao;
use App\Models\MetalThursday\RascunhoMetalThursday;
use App\Models\MetalThursday\ReservaMetalThursday;
use App\Models\MetalThursday\TipoSeccao;
use Carbon\CarbonImmutable;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

final class AutorizacaoTransacionalPreparacaoMetalThursdayTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    #[TestWith([false, false])]
    #[TestWith([false, true])]
    #[TestWith([true, false])]
    #[TestWith([true, true])]
    public function alteracao_de_acesso_preserva_rascunho_e_reserva(
        bool $finalizar,
        bool $promover,
    ): void {
        Notification::fake();

        $this->travelTo(CarbonImmutable::parse('2026-08-27 12:00:00'));

        $responsavel = Utilizador::factory()->create();
        $nomeado = Utilizador::factory()->create();

        $superadministrador = Utilizador::factory()
            ->comPapel(PapelUtilizador::SuperAdministrador)
            ->create();

        $data = CarbonImmutable::parse('2026-09-10');

        Edicao::factory()
            ->comPeriodo($data->startOfMonth(), $data->endOfMonth())
            ->create();

        $tipo = TipoSeccao::factory()->semDetalhes()->create();

        $reserva = ReservaMetalThursday::factory()
            ->comData($data)
            ->comResponsavel($responsavel)
            ->create();

        $rascunho = RascunhoMetalThursday::factory()
            ->comReserva($reserva)
            ->comDados([
                'nome' => 'Rascunho original',
                'proximo_nomeado_id' => null,
                'seccoes' => [],
            ])
            ->create();

        $dadosOriginais = $rascunho->dados;
        $acessoAlterado = false;

        $this->actingAs($responsavel, 'sessao');

        DB::listen(static function (QueryExecuted $consulta) use (
            $responsavel,
            $superadministrador,
            $promover,
            &$acessoAlterado,
        ): void {
            $sql = mb_strtolower($consulta->sql);

            if ($acessoAlterado
                || $consulta->connection->transactionLevel() < 2
                || ! str_contains($sql, 'reservas_metal_thursday')
                || ! str_contains($sql, 'for update')
            ) {
                return;
            }

            $acessoAlterado = DB::table('utilizadores')
                ->where('id', $responsavel->id)
                ->update($promover ? [
                    'papel' => PapelUtilizador::SuperAdministrador->value,
                ] : [
                    'suspenso_em' => now(),
                    'motivo_suspensao' => 'Suspensão durante a preparação.',
                    'suspenso_por_id' => $superadministrador->id,
                ]) === 1;
        });

        $rota = $finalizar
            ? 'metal-thursday.reservas.guardar'
            : 'metal-thursday.reservas.rascunho.guardar';

        $this->postJson(route($rota, $reserva), [
            'nome' => 'Alteração indevida',
            'proximo_nomeado_id' => $nomeado->id,
            'seccoes' => [
                [
                    'id' => null,
                    'tipo_seccao_id' => $tipo->id,
                    'descricao' => 'Secção de teste.',
                ],
            ],
        ])->assertForbidden();

        self::assertTrue($acessoAlterado);
        self::assertTrue($reserva->refresh()->estaPendente());

        self::assertSame(
            $dadosOriginais,
            $rascunho->refresh()->dados,
        );

        $this->assertDatabaseCount('metal_thursdays', 0);
        $this->assertDatabaseCount('reservas_metal_thursday', 1);
        $this->assertDatabaseCount('rascunhos_metal_thursday', 1);
    }
}
