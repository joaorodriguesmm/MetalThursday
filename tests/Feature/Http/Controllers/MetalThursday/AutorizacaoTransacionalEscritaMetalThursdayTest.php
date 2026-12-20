<?php

declare(strict_types=1);

namespace Tests\Feature\Http\Controllers\MetalThursday;

use App\Enumeracoes\PapelUtilizador;
use App\Models\Autenticacao\Utilizador;
use App\Models\MetalThursday\Edicao;
use App\Models\MetalThursday\MetalThursday;
use App\Models\MetalThursday\ReservaMetalThursday;
use App\Models\MetalThursday\TipoSeccao;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Notification;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

final class AutorizacaoTransacionalEscritaMetalThursdayTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    #[TestWith([true, false])]
    #[TestWith([true, true])]
    #[TestWith([false, true])]
    public function alteracao_de_acesso_impede_persistencia(
        bool $criar,
        bool $suspender,
    ): void {
        Notification::fake();

        $this->travelTo(CarbonImmutable::parse('2026-01-20 12:00:00'));

        $ator = Utilizador::factory()
            ->comPapel(PapelUtilizador::SuperAdministrador)
            ->create();

        $responsavel = Utilizador::factory()
            ->comPapel(PapelUtilizador::SuperAdministrador)
            ->create();

        $autor = Utilizador::factory()->create();
        $nomeado = Utilizador::factory()->create();

        $data = CarbonImmutable::parse('2026-01-08');

        $edicao = Edicao::factory()
            ->comPeriodo($data->startOfMonth(), $data->endOfMonth())
            ->create();

        $tipo = TipoSeccao::factory()->semDetalhes()->create();

        $metalThursday = null;

        if ($criar) {
            ReservaMetalThursday::factory()
                ->comData(CarbonImmutable::parse('2026-01-29'))
                ->comResponsavel($ator)
                ->create();
        } else {
            $metalThursday = MetalThursday::factory()
                ->comData($data)
                ->comEdicao($edicao)
                ->comAutor($autor)
                ->comProximoNomeado($nomeado)
                ->create();
        }

        $dados = [
            'data' => $data->toDateString(),
            'nome' => 'Alteração indevida',
            'autor_id' => $autor->id,
            'proximo_nomeado_id' => $nomeado->id,
            'seccoes' => [
                [
                    'id' => null,
                    'tipo_seccao_id' => $tipo->id,
                    'descricao' => 'Secção de teste.',
                ],
            ],
        ];

        if ($metalThursday instanceof MetalThursday) {
            $dados['versao_edicao'] = $metalThursday->versao_edicao;
        }

        $this->actingAs($ator, 'sessao');

        $acessoAlterado = false;

        Gate::after(static function (
            Utilizador $utilizador,
            string $capacidade,
            ?bool $autorizado,
        ) use ($ator, $responsavel, $criar, $suspender, &$acessoAlterado): void {
            if ($acessoAlterado
                || $utilizador->id !== $ator->id
                || $autorizado !== true
                || $capacidade !== ($criar ? 'create' : 'update')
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

        if ($criar) {
            $this->postJson(
                route('metal-thursday.guardar'),
                $dados,
            )->assertForbidden();
        } else {
            $this->patchJson(
                route('metal-thursday.atualizar', $metalThursday),
                $dados,
            )->assertForbidden();
        }

        self::assertTrue($acessoAlterado);

        $this->assertDatabaseCount(
            'metal_thursdays',
            $criar ? 0 : 1,
        );

        $this->assertDatabaseMissing('metal_thursdays', [
            'nome' => 'Alteração indevida',
        ]);

        $this->assertDatabaseCount(
            'reservas_metal_thursday',
            $criar ? 1 : 0,
        );
    }
}
