<?php

declare(strict_types=1);

namespace Tests\Feature\Http\Controllers\Interacoes;

use App\Enumeracoes\Interacoes\TipoReacao;
use App\Models\Autenticacao\Utilizador;
use App\Models\MetalThursday\MetalThursday;
use App\Models\MetalThursday\SeccaoMetalThursday;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

final class ControladorReacoesConteudosTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function define_altera_e_remove_reacoes_independentes(): void
    {
        self::assertSame(
            'metalthursday_testes',
            DB::connection()->getDatabaseName(),
        );

        Notification::fake();

        $utilizador = Utilizador::factory()->create();
        $outroUtilizador = Utilizador::factory()->create();
        $metalThursday = MetalThursday::factory()->create();

        $seccao = SeccaoMetalThursday::factory()
            ->paraMetalThursday($metalThursday)
            ->comDetalhes()
            ->create();

        $metalThursday->reacoes()->create([
            'utilizador_id' => $outroUtilizador->id,
            'tipo_reacao' => TipoReacao::Gosto,
        ]);

        $enderecoPublicacao = "/reacoes-conteudos/metal-thursday/{$metalThursday->id}";
        $enderecoSeccao = "/reacoes-conteudos/seccao-metal-thursday/{$seccao->id}";

        $this->actingAs($utilizador, 'sessao');

        $this->postJson($enderecoPublicacao, [
            'reacao_desejada' => 'metal',
        ])
            ->assertOk()
            ->assertJsonPath('adicionado', true)
            ->assertJsonPath('tipo_reacao', 'metal')
            ->assertJsonPath('numero_reacoes', 2)
            ->assertJsonPath('numero_reacoes_positivas', 2)
            ->assertJsonPath('contagens_reacoes', [
                'gosto' => 1,
                'adoro' => 0,
                'metal' => 1,
                'excelente' => 0,
                'divertido' => 0,
                'surpresa' => 0,
                'nao_gosto' => 0,
            ]);

        $identificador = $metalThursday->reacoes()
            ->where('utilizador_id', $utilizador->id)
            ->firstOrFail()
            ->id;

        $this->postJson($enderecoPublicacao, [
            'reacao_desejada' => 'metal',
        ])
            ->assertOk()
            ->assertJsonPath('numero_reacoes', 2);

        $this->postJson($enderecoSeccao, [
            'reacao_desejada' => 'adoro',
        ])
            ->assertOk()
            ->assertJsonPath('tipo_reacao', 'adoro')
            ->assertJsonPath('numero_reacoes', 1);

        $this->postJson($enderecoPublicacao, [
            'reacao_desejada' => 'nao_gosto',
        ])
            ->assertOk()
            ->assertJsonPath('tipo_reacao', 'nao_gosto')
            ->assertJsonPath('numero_reacoes', 2)
            ->assertJsonPath('numero_reacoes_positivas', 1)
            ->assertJsonPath('contagens_reacoes.metal', 0)
            ->assertJsonPath('contagens_reacoes.nao_gosto', 1);

        $this->assertDatabaseHas('reacoes_conteudos', [
            'id' => $identificador,
            'tipo_reacao' => 'nao_gosto',
        ]);

        for ($indice = 0; $indice < 2; $indice++) {
            $this->postJson($enderecoPublicacao, [
                'reacao_desejada' => 'nenhuma',
            ])
                ->assertOk()
                ->assertJsonPath('adicionado', false)
                ->assertJsonPath('tipo_reacao', null)
                ->assertJsonPath('numero_reacoes', 1)
                ->assertJsonPath('numero_reacoes_positivas', 1);
        }

        $this->assertDatabaseMissing('reacoes_conteudos', [
            'id' => $identificador,
        ]);

        $this->assertDatabaseHas('reacoes_conteudos', [
            'utilizador_id' => $utilizador->id,
            'seccao_metal_thursday_id' => $seccao->id,
            'tipo_reacao' => 'adoro',
        ]);

        $this->assertDatabaseHas('reacoes_conteudos', [
            'utilizador_id' => $outroUtilizador->id,
            'metal_thursday_id' => $metalThursday->id,
            'tipo_reacao' => 'gosto',
        ]);

        $this->assertDatabaseCount('reacoes_conteudos', 2);
        $this->assertDatabaseCount('avaliacoes', 0);
        $this->assertDatabaseCount('audicoes', 0);
    }

    #[Test]
    public function rejeita_reacoes_invalidas_sem_alterar_dados(): void
    {
        Notification::fake();

        $utilizador = Utilizador::factory()->create();
        $metalThursday = MetalThursday::factory()->create();

        $metalThursday->reacoes()->create([
            'utilizador_id' => $utilizador->id,
            'tipo_reacao' => TipoReacao::Metal,
        ]);

        $endereco = "/reacoes-conteudos/metal-thursday/{$metalThursday->id}";

        $this->actingAs($utilizador, 'sessao');

        foreach ([
            [],
            ['reacao_desejada' => null],
            ['reacao_desejada' => 'invalida'],
            ['reacao_desejada' => 'METAL'],
            ['reacao_desejada' => 1],
            ['reacao_desejada' => ['metal']],
        ] as $dados) {
            $this->postJson($endereco, $dados)
                ->assertUnprocessable()
                ->assertJsonValidationErrors('reacao_desejada');
        }

        $this->assertDatabaseCount('reacoes_conteudos', 1);

        $this->assertDatabaseHas('reacoes_conteudos', [
            'utilizador_id' => $utilizador->id,
            'metal_thursday_id' => $metalThursday->id,
            'tipo_reacao' => 'metal',
        ]);

        Notification::assertNothingSent();
    }
}
