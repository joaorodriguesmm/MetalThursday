<?php

declare(strict_types=1);

namespace Tests\Feature\Http\Controllers\MetalThursday;

use App\Enumeracoes\PapelUtilizador;
use App\Models\Autenticacao\Utilizador;
use App\Models\MetalThursday\MetalThursday;
use App\Models\MetalThursday\ReservaMetalThursday;
use App\Models\MetalThursday\SeccaoMetalThursday;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

final class DadosEdicaoMencoesSeccoesTest extends TestCase
{
    use RefreshDatabase;

    protected function beforeRefreshingDatabase(): void
    {
        self::assertTrue(app()->environment('testing'));
        self::assertSame('metalthursday_testes', DB::connection()->getDatabaseName());
        self::assertSame('metalthursday_testes', DB::selectOne('SELECT DATABASE() AS nome')->nome);
    }

    #[Test]
    public function formulario_recupera_mencoes_ativas_da_seccao(): void
    {
        $this->withoutVite();
        $administrador = Utilizador::factory()->comPapel(PapelUtilizador::SuperAdministrador)->create();
        $primeiro = Utilizador::factory()->create(['nome' => 'Álvaro']);
        $segundo = Utilizador::factory()->create(['nome' => 'Álvaro']);
        $publicacao = MetalThursday::factory()->create();
        $seccao = SeccaoMetalThursday::factory()->paraMetalThursday($publicacao)->create([
            'descricao' => '🤘 @Álvaro e @Álvaro',
        ]);
        foreach ([[$primeiro->id, 12, now()], [$segundo->id, 2, null]] as [$id, $inicio, $removida]) {
            DB::table('mencoes_seccoes')->insert([
                'seccao_metal_thursday_id' => $seccao->id,
                'utilizador_id' => $id,
                'ocorrencias' => json_encode([['inicio' => $inicio, 'comprimento' => 7, 'texto' => '@Álvaro']], JSON_THROW_ON_ERROR),
                'removida_em' => $removida,
            ]);
        }

        $mencoes = [['utilizador_id' => $segundo->id, 'inicio' => 2, 'comprimento' => 7]];
        $this->actingAs($administrador, 'sessao')
            ->get(route('metal-thursday.editar', $publicacao))
            ->assertOk()
            ->assertSeeHtml($this->atributo($mencoes));
        self::assertSame($mencoes, $seccao->fresh()->obterMencoesAtivas());
    }

    #[Test]
    public function formulario_recupera_mencoes_do_rascunho_e_dos_dados_anteriores(): void
    {
        $this->withoutVite();
        $responsavel = Utilizador::factory()->create();
        $destinatario = Utilizador::factory()->create(['nome' => 'Álvaro']);
        $reserva = ReservaMetalThursday::factory()->comResponsavel($responsavel)->create();
        $mencoes = [['utilizador_id' => $destinatario->id, 'inicio' => 0, 'comprimento' => 7]];
        $this->actingAs($responsavel, 'sessao')->post(route('metal-thursday.reservas.rascunho.guardar', $reserva), [
            'seccoes' => [['descricao' => '@Álvaro', 'mencoes' => $mencoes]],
        ])->assertSessionHas('sucesso');

        $endereco = route('metal-thursday.reservas.preparar', $reserva);
        $this->get($endereco)->assertOk()->assertSeeHtml($this->atributo($mencoes));

        $mencoes[0]['inicio'] = 2;
        $this->withSession(['_old_input' => ['seccoes' => [[
            'descricao' => '🤘 @Álvaro',
            'mencoes' => json_encode($mencoes, JSON_THROW_ON_ERROR),
        ]]]])->get($endereco)->assertOk()->assertSeeHtml($this->atributo($mencoes));

        $this->withSession(['_old_input' => ['seccoes' => [['descricao' => 'Texto alterado']]]])
            ->get($endereco)->assertOk()->assertSeeHtml($this->atributo(null));
    }

    /** @param list<array{utilizador_id: int, inicio: int, comprimento: int}>|null $mencoes */
    private function atributo(?array $mencoes): string
    {
        return 'data-mencoes-originais="'.e(json_encode($mencoes, JSON_THROW_ON_ERROR)).'"';
    }
}
