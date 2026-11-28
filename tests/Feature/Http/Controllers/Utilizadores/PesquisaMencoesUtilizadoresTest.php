<?php

declare(strict_types=1);

namespace Tests\Feature\Http\Controllers\Utilizadores;

use App\Enumeracoes\PapelUtilizador;
use App\Models\Autenticacao\Utilizador;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Valida o acesso, os resultados e a limitação da pesquisa de menções.
 *
 * @since 2.0.0
 */
final class PesquisaMencoesUtilizadoresTest extends TestCase
{
    use RefreshDatabase;

    /** Protege a base de desenvolvimento antes de qualquer migração de teste. */
    protected function beforeRefreshingDatabase(): void
    {
        self::assertTrue(app()->environment('testing'));
        self::assertSame('metalthursday_testes', DB::connection()->getDatabaseName());
        self::assertSame('metalthursday_testes', DB::selectOne('SELECT DATABASE() AS nome')->nome);
    }

    #[Test]
    public function pesquisa_apenas_utilizadores_elegiveis_e_preserva_nomes_iguais(): void
    {
        $autor = Utilizador::factory()->create(['nome' => 'Pessoa Teste']);
        $primeiro = Utilizador::factory()->create(['nome' => 'Pessoa Teste']);
        $segundo = Utilizador::factory()->create(['nome' => 'Pessoa Teste']);
        $administrador = Utilizador::factory()->comPapel(PapelUtilizador::SuperAdministrador)->create(['nome' => 'Responsável']);
        Utilizador::factory()->suspensoPor($administrador)->create(['nome' => 'Pessoa Teste']);
        Utilizador::factory()->naoVerificado()->create(['nome' => 'Pessoa Teste']);
        Utilizador::factory()->create(['nome' => 'Outro Nome']);

        $this->actingAs($autor, 'sessao')
            ->getJson(route('utilizadores.mencoes', ['pesquisa' => 'pessoa']))
            ->assertOk()
            ->assertExactJson([
                'utilizadores' => [
                    ['id' => $primeiro->id, 'nome' => 'Pessoa Teste'],
                    ['id' => $segundo->id, 'nome' => 'Pessoa Teste'],
                ],
            ]);
    }

    #[Test]
    public function limita_as_sugestoes_e_ordena_de_forma_deterministica(): void
    {
        $autor = Utilizador::factory()->create();
        $utilizadores = Utilizador::factory()->count(12)->create(['nome' => 'Pessoa Teste']);

        $this->actingAs($autor, 'sessao')
            ->getJson(route('utilizadores.mencoes', ['pesquisa' => 'Pessoa']))
            ->assertOk()
            ->assertJsonCount(10, 'utilizadores')
            ->assertJsonPath('utilizadores.0.id', $utilizadores[0]->id)
            ->assertJsonPath('utilizadores.9.id', $utilizadores[9]->id);
    }

    #[Test]
    public function disponibiliza_sugestoes_sem_termo_e_trata_os_caracteres_like_como_texto(): void
    {
        $autor = Utilizador::factory()->create(['nome' => 'Autor']);
        $outro = Utilizador::factory()->create(['nome' => 'Pessoa Teste']);

        $this->actingAs($autor, 'sessao')
            ->getJson(route('utilizadores.mencoes'))
            ->assertOk()
            ->assertExactJson(['utilizadores' => [['id' => $outro->id, 'nome' => 'Pessoa Teste']]]);

        foreach (['%', '_', '!'] as $termo) {
            $this->getJson(route('utilizadores.mencoes', ['pesquisa' => $termo]))
                ->assertOk()
                ->assertExactJson(['utilizadores' => []]);
        }
    }

    #[Test]
    public function rejeita_pesquisas_invalidas(): void
    {
        $autor = Utilizador::factory()->create();

        $this->actingAs($autor, 'sessao')
            ->getJson(route('utilizadores.mencoes', ['pesquisa' => str_repeat('a', 101)]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors('pesquisa');

        $this->getJson(route('utilizadores.mencoes', ['pesquisa' => ['a']]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors('pesquisa');
    }

    #[Test]
    public function impede_pesquisa_sem_autenticacao(): void
    {
        $this->getJson(route('utilizadores.mencoes'))->assertUnauthorized();
    }

    #[Test]
    public function impede_pesquisa_por_utilizador_nao_verificado(): void
    {
        $utilizador = Utilizador::factory()->naoVerificado()->create();

        $this->actingAs($utilizador, 'sessao')
            ->getJson(route('utilizadores.mencoes'))
            ->assertForbidden();
    }

    #[Test]
    public function impede_pesquisa_por_utilizador_suspenso(): void
    {
        $responsavel = Utilizador::factory()->comPapel(PapelUtilizador::SuperAdministrador)->create();
        $utilizador = Utilizador::factory()->suspensoPor($responsavel)->create();

        $this->actingAs($utilizador, 'sessao')
            ->getJson(route('utilizadores.mencoes'))
            ->assertForbidden();
    }

    #[Test]
    public function limita_pedidos_independentemente_das_escritas(): void
    {
        config(['interacoes.limites_pedidos_http.pesquisas_mencoes_por_minuto' => 2]);
        $autor = Utilizador::factory()->create();
        $outro = Utilizador::factory()->create();

        $this->actingAs($autor, 'sessao');
        $this->getJson(route('utilizadores.mencoes'))->assertOk();
        $this->getJson(route('utilizadores.mencoes'))->assertOk();
        $this->getJson(route('utilizadores.mencoes'))->assertTooManyRequests();

        $this->actingAs($outro, 'sessao')
            ->getJson(route('utilizadores.mencoes'))
            ->assertOk();
    }
}
