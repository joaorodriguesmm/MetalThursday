<?php

declare(strict_types=1);

namespace Tests\Feature\Http\Controllers\Legal;

use App\Http\Middleware\GarantirAceitacaoTermos;
use App\Models\Autenticacao\Utilizador;
use App\Servicos\Legal\ServicoAceitacaoTermos;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

final class ControladorAceitacaoTermosTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withMiddleware(GarantirAceitacaoTermos::class);

        config([
            'legal.versoes.termos_e_condicoes' => '1.0',
            'legal.versoes.normas_da_comunidade' => '1.0',
            'legal.idade_minima' => 13,
        ]);
    }

    #[Test]
    public function visitantes_nao_podem_confirmar_condicoes(): void
    {
        $this->get(route('legal.aceitacao.apresentar'))
            ->assertRedirect(route('login'));

        $this->postJson(route('legal.aceitacao.aceitar'), $this->dadosValidos())
            ->assertUnauthorized();

        $this->assertDatabaseCount('aceitacoes_termos', 0);
    }

    #[Test]
    public function apresenta_condicoes_ao_membro_sem_aceitacao_atual(): void
    {
        $utilizador = Utilizador::factory()->create();

        $this->actingAs($utilizador, 'sessao')
            ->get(route('legal.aceitacao.apresentar'))
            ->assertOk()
            ->assertSee(route('legal.termos-e-condicoes'), false)
            ->assertSee(route('legal.normas-da-comunidade'), false)
            ->assertSee(route('legal.politica-de-privacidade'), false)
            ->assertSee(route('logout'), false)
            ->assertSee('name="aceitou_termos_e_normas"', false)
            ->assertSee('name="confirmou_idade_minima"', false);

        $this->assertDatabaseCount('aceitacoes_termos', 0);
    }

    #[Test]
    public function membro_nao_verificado_nao_pode_confirmar_condicoes(): void
    {
        $utilizador = Utilizador::factory()->naoVerificado()->create();

        $this->actingAs($utilizador, 'sessao')
            ->get(route('legal.aceitacao.apresentar'))
            ->assertRedirect(route('verification.notice'));

        $this->postJson(route('legal.aceitacao.aceitar'), $this->dadosValidos())
            ->assertForbidden();

        $this->assertDatabaseCount('aceitacoes_termos', 0);
    }

    #[Test]
    public function rejeita_confirmacoes_ausentes_e_versoes_desatualizadas(): void
    {
        $utilizador = Utilizador::factory()->create();

        $this->actingAs($utilizador, 'sessao');

        foreach ([
            'aceitou_termos_e_normas' => null,
            'confirmou_idade_minima' => '0',
            'versao_termos' => '0.9',
            'versao_normas' => '0.9',
            'idade_minima' => 12,
        ] as $campo => $valor) {
            $this->postJson(route('legal.aceitacao.aceitar'), [
                ...$this->dadosValidos(),
                $campo => $valor,
            ])
                ->assertUnprocessable()
                ->assertJsonValidationErrors($campo);
        }

        $this->assertDatabaseCount('aceitacoes_termos', 0);
    }

    #[Test]
    public function confirma_apenas_em_nome_do_membro_autenticado(): void
    {
        $utilizador = Utilizador::factory()->create();
        $outroUtilizador = Utilizador::factory()->create();

        $this->actingAs($utilizador, 'sessao')
            ->post(route('legal.aceitacao.aceitar'), [
                ...$this->dadosValidos(),
                'utilizador_id' => $outroUtilizador->id,
            ])
            ->assertRedirect(route('inicio'))
            ->assertSessionHasNoErrors();

        $this->assertDatabaseHas('aceitacoes_termos', [
            'utilizador_id' => $utilizador->id,
            'versao_termos' => '1.0',
            'versao_normas' => '1.0',
            'idade_minima_confirmada' => 13,
        ]);

        $this->assertDatabaseMissing('aceitacoes_termos', [
            'utilizador_id' => $outroUtilizador->id,
        ]);

        $this->get(route('legal.aceitacao.apresentar'))
            ->assertRedirect(route('inicio'));

        $this->post(route('legal.aceitacao.aceitar'), $this->dadosValidos())
            ->assertRedirect(route('inicio'));

        $this->assertDatabaseCount('aceitacoes_termos', 1);
    }

    #[Test]
    public function apresenta_nova_versao_e_preserva_aceitacao_anterior(): void
    {
        $utilizador = Utilizador::factory()->create();
        $servico = app(ServicoAceitacaoTermos::class);
        $servico->aceitar($utilizador, '1.0', '1.0', 13, true, true);

        $anterior = DB::table('aceitacoes_termos')
            ->where('utilizador_id', $utilizador->id)
            ->first();

        self::assertNotNull($anterior);

        config(['legal.versoes.termos_e_condicoes' => '2.0']);

        $this->actingAs($utilizador, 'sessao')
            ->get(route('legal.aceitacao.apresentar'))
            ->assertOk()
            ->assertSee('name="versao_termos" value="2.0"', false);

        $this->postJson(route('legal.aceitacao.aceitar'), $this->dadosValidos())
            ->assertUnprocessable()
            ->assertJsonValidationErrors('versao_termos');

        $this->post(route('legal.aceitacao.aceitar'), [
            ...$this->dadosValidos(),
            'versao_termos' => '2.0',
        ])->assertRedirect(route('inicio'));

        $this->assertDatabaseHas('aceitacoes_termos', [
            'id' => $anterior->id,
            'versao_termos' => '1.0',
            'aceite_em' => $anterior->aceite_em,
        ]);

        $this->assertDatabaseCount('aceitacoes_termos', 2);
        self::assertTrue($servico->temAceitacaoAtual($utilizador));
    }

    /** @return array<string, int|string> */
    private function dadosValidos(): array
    {
        return [
            'versao_termos' => '1.0',
            'versao_normas' => '1.0',
            'idade_minima' => 13,
            'aceitou_termos_e_normas' => '1',
            'confirmou_idade_minima' => '1',
        ];
    }
}
