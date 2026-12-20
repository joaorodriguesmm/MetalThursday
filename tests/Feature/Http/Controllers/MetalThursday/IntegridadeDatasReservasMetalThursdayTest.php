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
use Illuminate\Support\Facades\Notification;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

final class IntegridadeDatasReservasMetalThursdayTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    #[DataProvider('cenarios')]
    public function protege_datas_associadas_a_reservas(
        bool $reservaOrigem,
        bool $reservaDestino,
        string $novaData,
        bool $permitida,
    ): void {
        Notification::fake();

        $superadministrador = Utilizador::factory()
            ->comPapel(PapelUtilizador::SuperAdministrador)
            ->create();

        $autor = Utilizador::factory()->create();
        $nomeado = Utilizador::factory()->create();

        $edicao = Edicao::factory()->comPeriodo(
            CarbonImmutable::parse('2026-01-01'),
            CarbonImmutable::parse('2026-01-31'),
        )->create();

        $publicacao = MetalThursday::factory()
            ->comEdicao($edicao)
            ->comData(CarbonImmutable::parse('2026-01-08'))
            ->comAutor($autor)
            ->comProximoNomeado($nomeado)
            ->create();

        $tipo = TipoSeccao::factory()->semDetalhes()->create();

        if ($reservaOrigem) {
            ReservaMetalThursday::factory()
                ->comMetalThursday($publicacao)
                ->comResponsavel($autor)
                ->create();
        }

        if ($reservaDestino) {
            ReservaMetalThursday::factory()
                ->comData(CarbonImmutable::parse('2026-01-15'))
                ->comResponsavel($nomeado)
                ->create();
        }

        $this->actingAs($superadministrador, 'sessao');

        $this->get(route('metal-thursday.editar', $publicacao))
            ->assertOk()
            ->assertViewHas('podeAlterarData', ! $reservaOrigem);

        $resposta = $this->patchJson(
            route('metal-thursday.atualizar', $publicacao),
            [
                'versao_edicao' => $publicacao->versao_edicao,
                'edicao_id' => $edicao->id,
                'data' => $novaData,
                'nome' => 'Nome atualizado',
                'autor_id' => $autor->id,
                'proximo_nomeado_id' => $nomeado->id,
                'seccoes' => [
                    [
                        'id' => null,
                        'tipo_seccao_id' => $tipo->id,
                        'descricao' => 'Descrição atualizada.',
                    ],
                ],
            ],
        );

        if ($permitida) {
            $resposta->assertOk();

            self::assertSame(
                $novaData,
                $publicacao->refresh()->data->toDateString(),
            );
        } else {
            $resposta->assertUnprocessable()
                ->assertJsonValidationErrors(['data']);

            self::assertSame(
                '2026-01-08',
                $publicacao->refresh()->data->toDateString(),
            );
        }

        if ($reservaOrigem) {
            $this->assertDatabaseHas('reservas_metal_thursday', [
                'data' => '2026-01-08',
                'metal_thursday_id' => $publicacao->id,
                'responsavel_id' => $autor->id,
            ]);
        }

        if ($reservaDestino) {
            $this->assertDatabaseHas('reservas_metal_thursday', [
                'data' => '2026-01-15',
                'metal_thursday_id' => null,
                'responsavel_id' => $nomeado->id,
            ]);
        }
    }

    public static function cenarios(): array
    {
        return [
            'reserva cumprida impede mudança de data' => [
                true, false, '2026-01-15', false,
            ],
            'reserva de destino impede sobreposição' => [
                false, true, '2026-01-15', false,
            ],
            'reserva cumprida permite editar conteúdo' => [
                true, false, '2026-01-08', true,
            ],
            'publicação sem reservas permite corrigir data' => [
                false, false, '2026-01-15', true,
            ],
        ];
    }
}
