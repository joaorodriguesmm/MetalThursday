<?php

declare(strict_types=1);

namespace Tests\Feature\Http\Controllers\MetalThursday;

use App\Enumeracoes\PapelUtilizador;
use App\Models\Autenticacao\Utilizador;
use App\Models\MetalThursday\Edicao;
use App\Models\MetalThursday\MetalThursday;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

final class AutorizacaoEliminacaoMetalThursdayTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    #[TestWith([PapelUtilizador::Utilizador, false])]
    #[TestWith([PapelUtilizador::Utilizador, true])]
    #[TestWith([PapelUtilizador::Administrador, false])]
    #[TestWith([PapelUtilizador::Administrador, true])]
    #[TestWith([PapelUtilizador::SuperAdministrador, false])]
    #[TestWith([PapelUtilizador::SuperAdministrador, true])]
    public function eliminacao_reservada_ao_superadministrador(
        PapelUtilizador $papel,
        bool $preparada,
    ): void {
        $this->travelTo(CarbonImmutable::parse('2026-01-15 12:00:00'));

        $utilizador = Utilizador::factory()->comPapel($papel)->create();
        $autorizado = $papel === PapelUtilizador::SuperAdministrador;

        $criador = $autorizado
            ? Utilizador::factory()->create()
            : $utilizador;

        $this->actingAs($criador, 'sessao');

        $data = CarbonImmutable::parse(
            $preparada ? '2026-01-22' : '2026-01-08',
        );

        $edicao = Edicao::factory()
            ->comPeriodo($data->startOfMonth(), $data->endOfMonth())
            ->create();

        $metalThursday = MetalThursday::factory()
            ->comData($data)
            ->comEdicao($edicao)
            ->comAutor($criador)
            ->create();

        $this->actingAs($utilizador, 'sessao');

        $pagina = $this->get(route('metal-thursday.detalhes', $metalThursday))
            ->assertOk();

        if ($autorizado && ! $preparada) {
            $pagina->assertSeeHtml('aria-label="Eliminar esta MetalThursday"');
        } else {
            $pagina->assertDontSeeHtml('aria-label="Eliminar esta MetalThursday"');
        }

        $resposta = $this->deleteJson(
            route('metal-thursday.eliminar', $metalThursday),
        );

        if ($autorizado) {
            $resposta->assertNoContent();

            $this->assertSoftDeleted('metal_thursdays', [
                'id' => $metalThursday->id,
            ]);
        } else {
            $resposta->assertForbidden();

            $this->assertNotSoftDeleted('metal_thursdays', [
                'id' => $metalThursday->id,
            ]);
        }
    }
}
