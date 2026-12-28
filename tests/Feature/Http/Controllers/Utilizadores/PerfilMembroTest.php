<?php

declare(strict_types=1);

namespace Tests\Feature\Http\Controllers\Utilizadores;

use App\Models\Autenticacao\Utilizador;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

final class PerfilMembroTest extends TestCase
{
    use RefreshDatabase;

    protected function beforeRefreshingDatabase(): void
    {
        self::assertTrue(app()->environment('testing'));
        self::assertSame('metalthursday_testes', DB::connection()->getDatabaseName());
        self::assertSame('metalthursday_testes', DB::selectOne('SELECT DATABASE() AS nome')->nome);
    }

    #[Test]
    public function membro_consulta_perfil_sem_dados_administrativos(): void
    {
        $this->withoutVite();
        $visitante = Utilizador::factory()->create();
        $membro = Utilizador::factory()->create(['nome' => 'Álvaro']);
        $homonimo = Utilizador::factory()->create(['nome' => 'Álvaro']);

        $this->actingAs($visitante, 'sessao');

        foreach ([$membro, $homonimo] as $perfil) {
            $this->get(route('utilizadores.perfil', $perfil))
                ->assertOk()
                ->assertViewIs('utilizadores.perfil-membro')
                ->assertViewHas('membro', static fn (Utilizador $valor): bool => $valor->id === $perfil->id
                    && array_keys($valor->getAttributes()) === [
                        'id',
                        'nome',
                        'fotografia',
                        'biografia',
                        'localidade',
                        'membro_desde',
                        'generos_preferidos',
                        'bandas_preferidas',
                        'partilhar_data_nascimento',
                        'data_nascimento',
                    ])
                ->assertSee('Álvaro')
                ->assertDontSee('Membro #')
                ->assertDontSee($perfil->email)
                ->assertDontSee('Endereço de e-mail');
        }

        $this->getJson(route('utilizadores.detalhes', $membro))->assertForbidden();
        $this->getJson(route('utilizadores.indice'))->assertForbidden();
        $this->get(route('utilizadores.perfil', $visitante))->assertOk();
    }

    #[Test]
    public function visitante_nao_consulta_perfil(): void
    {
        $membro = Utilizador::factory()->create();

        $this->getJson(route('utilizadores.perfil', $membro))->assertUnauthorized();
    }

    #[Test]
    public function utilizador_nao_verificado_nao_consulta_perfil(): void
    {
        $visitante = Utilizador::factory()->naoVerificado()->create();
        $membro = Utilizador::factory()->create();

        $this->actingAs($visitante, 'sessao')
            ->getJson(route('utilizadores.perfil', $membro))->assertForbidden();
    }

    #[Test]
    public function utilizador_suspenso_nao_consulta_perfil(): void
    {
        $membro = Utilizador::factory()->create();
        $visitante = Utilizador::factory()->suspensoPor($membro)->create();

        $this->actingAs($visitante, 'sessao')
            ->getJson(route('utilizadores.perfil', $membro))->assertForbidden();
    }

    #[Test]
    public function perfis_indisponiveis_e_identificadores_invalidos_devolvem_404(): void
    {
        $visitante = Utilizador::factory()->create();
        $suspenso = Utilizador::factory()->suspensoPor($visitante)->create();
        $naoVerificado = Utilizador::factory()->naoVerificado()->create();

        $this->actingAs($visitante, 'sessao');

        foreach ([$suspenso->id, $naoVerificado->id, 0, '99999999999999999999999999', 'invalido'] as $identificador) {
            $this->getJson(route('utilizadores.perfil', $identificador))->assertNotFound();
        }

        $this->getJson(route('utilizadores.perfil', 999999))->assertNotFound();
    }
}
