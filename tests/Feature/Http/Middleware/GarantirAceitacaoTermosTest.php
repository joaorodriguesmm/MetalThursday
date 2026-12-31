<?php

declare(strict_types=1);

namespace Tests\Feature\Http\Middleware;

use App\Enumeracoes\PapelUtilizador;
use App\Http\Middleware\GarantirAceitacaoTermos;
use App\Models\Autenticacao\Utilizador;
use App\Servicos\Legal\ServicoAceitacaoTermos;
use Database\Factories\Autenticacao\UtilizadorFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

final class GarantirAceitacaoTermosTest extends TestCase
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
    public function exige_aceitacao_apos_o_inicio_de_sessao(): void
    {
        $utilizador = Utilizador::factory()->create();

        $this->post(route('autenticacao.iniciar'), [
            'email' => $utilizador->email,
            'palavra_passe' => UtilizadorFactory::PALAVRA_PASSE_PREDEFINIDA,
        ])->assertRedirect(route('inicio'));

        $this->assertAuthenticatedAs($utilizador, 'sessao');

        $this->get(route('inicio'))
            ->assertRedirect(route('legal.aceitacao.apresentar'));

        $this->get(route('legal.aceitacao.apresentar'))->assertOk();

        $this->assertDatabaseCount('aceitacoes_termos', 0);
    }

    #[Test]
    public function bloqueia_pedidos_de_leitura_e_escrita_sem_aceitacao(): void
    {
        $utilizador = Utilizador::factory()->create();
        $outro = Utilizador::factory()->create();
        $totalConversas = DB::table('conversas')->count();

        $this->actingAs($utilizador, 'sessao');

        $this->get(route('chat.indice'))
            ->assertRedirect(route('legal.aceitacao.apresentar'));

        $this->getJson(route('chat.indicadores'))
            ->assertForbidden()
            ->assertJsonPath('codigo', 'aceitacao_termos_necessaria')
            ->assertJsonPath('url_aceitacao', route('legal.aceitacao.apresentar'));

        $this->postJson(route('chat.conversas.privada'), [
            'utilizador_id' => $outro->id,
        ])->assertForbidden()
            ->assertJsonPath('codigo', 'aceitacao_termos_necessaria');

        $this->post(route('chat.conversas.privada'), [])
            ->assertStatus(303)
            ->assertRedirect(route('legal.aceitacao.apresentar'));

        $this->assertDatabaseCount('conversas', $totalConversas);
        $this->assertDatabaseCount('aceitacoes_termos', 0);
    }

    #[Test]
    public function permite_consultar_documentos_e_terminar_sessao(): void
    {
        $utilizador = Utilizador::factory()->create();

        $this->actingAs($utilizador, 'sessao');

        foreach ([
            'legal.termos-e-condicoes',
            'legal.normas-da-comunidade',
            'legal.politica-de-privacidade',
            'legal.politica-de-cookies',
        ] as $rota) {
            $this->get(route($rota))->assertOk();
        }

        $this->post(route('logout'))->assertRedirect(route('login'));
        $this->assertGuest('sessao');

        $this->assertDatabaseCount('aceitacoes_termos', 0);
    }

    #[Test]
    public function permite_acesso_apos_aceitacao_e_exige_nova_confirmacao(): void
    {
        $utilizador = Utilizador::factory()->create();

        $this->actingAs($utilizador, 'sessao')
            ->post(route('legal.aceitacao.aceitar'), [
                'versao_termos' => '1.0',
                'versao_normas' => '1.0',
                'idade_minima' => 13,
                'aceitou_termos_e_normas' => '1',
                'confirmou_idade_minima' => '1',
            ])->assertRedirect(route('inicio'));

        $this->getJson(route('chat.indicadores'))->assertOk();

        $this->get(route('legal.aceitacao.apresentar'))
            ->assertRedirect(route('inicio'));

        config(['legal.versoes.normas_da_comunidade' => '2.0']);

        $this->get(route('inicio'))
            ->assertRedirect(route('legal.aceitacao.apresentar'));

        $this->getJson(route('chat.indicadores'))->assertForbidden();
        $this->assertDatabaseCount('aceitacoes_termos', 1);
    }

    #[Test]
    public function aplica_a_exigencia_a_todos_os_papeis(): void
    {
        foreach (PapelUtilizador::cases() as $papel) {
            $utilizador = Utilizador::factory()->comPapel($papel)->create();

            $this->actingAs($utilizador, 'sessao')
                ->get(route('inicio'))
                ->assertRedirect(route('legal.aceitacao.apresentar'));
        }

        $this->assertDatabaseCount('aceitacoes_termos', 0);
    }

    #[Test]
    public function permite_verificar_email_antes_da_aceitacao(): void
    {
        $utilizador = Utilizador::factory()->naoVerificado()->create();

        $this->actingAs($utilizador, 'sessao')
            ->get(route('inicio'))
            ->assertRedirect(route('verification.notice'));

        $this->get(route('verification.notice'))->assertOk();

        $this->get(route('legal.aceitacao.apresentar'))
            ->assertRedirect(route('verification.notice'));

        $this->post(route('logout'))->assertRedirect(route('login'));
    }

    #[Test]
    public function suspensao_prevalece_sobre_aceitacao(): void
    {
        $responsavel = Utilizador::factory()
            ->comPapel(PapelUtilizador::SuperAdministrador)
            ->create();

        $utilizador = Utilizador::factory()->suspensoPor($responsavel)->create();

        $servico = app(ServicoAceitacaoTermos::class);
        $servico->aceitar($utilizador, '1.0', '1.0', 13, true, true);

        $this->actingAs($utilizador, 'sessao')
            ->get(route('legal.aceitacao.apresentar'))
            ->assertRedirect(route('login'));

        $this->assertGuest('sessao');
    }
}
