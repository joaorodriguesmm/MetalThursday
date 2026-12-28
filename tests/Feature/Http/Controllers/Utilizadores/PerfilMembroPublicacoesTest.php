<?php

declare(strict_types=1);

namespace Tests\Feature\Http\Controllers\Utilizadores;

use App\Models\Autenticacao\Utilizador;
use App\Models\MetalThursday\Edicao;
use App\Models\MetalThursday\MetalThursday;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

final class PerfilMembroPublicacoesTest extends TestCase
{
    use RefreshDatabase;

    protected function beforeRefreshingDatabase(): void
    {
        self::assertTrue(app()->environment('testing'));
        self::assertSame(
            'metalthursday_testes',
            DB::connection()->getDatabaseName(),
        );
        self::assertSame(
            'metalthursday_testes',
            DB::selectOne('SELECT DATABASE() AS nome')->nome,
        );
    }

    #[Test]
    public function apresenta_apenas_publicacoes_do_membro(): void
    {
        $this->withoutVite();

        $hoje = CarbonImmutable::parse(
            '2026-12-24 12:00:00',
            config('app.timezone'),
        );

        $this->travelTo($hoje);

        $membro = Utilizador::factory()->create();
        $visitante = Utilizador::factory()->create();

        $edicao = Edicao::factory()
            ->comPeriodo($hoje->subYear(), $hoje->addYear())
            ->create();

        $factory = MetalThursday::factory()
            ->comEdicao($edicao)
            ->comAutor($membro)
            ->comProximoNomeado($visitante);

        $antiga = $factory
            ->comData($hoje->subWeeks(2))
            ->comNome('Publicação antiga do membro')
            ->create();

        $recente = $factory
            ->comData($hoje)
            ->comNome('Publicação recente do membro')
            ->create();

        $futura = $factory
            ->comData($hoje->addWeek())
            ->comNome('Publicação futura do membro')
            ->create();

        $eliminada = $factory
            ->comData($hoje->subWeeks(3))
            ->comNome('Publicação eliminada do membro')
            ->create();

        $eliminada->delete();

        $alheia = MetalThursday::factory()
            ->comEdicao($edicao)
            ->comAutor($visitante)
            ->comProximoNomeado($membro)
            ->comData($hoje->subWeek())
            ->comNome('Publicação de outro membro')
            ->create();

        foreach ([$visitante, $membro] as $utilizador) {
            $this->actingAs($utilizador, 'sessao')
                ->get(route('utilizadores.perfil', $membro->id))
                ->assertOk()
                ->assertViewHas(
                    'publicacoes',
                    static fn (LengthAwarePaginator $publicacoes): bool => $publicacoes->total() === 2
                        && $publicacoes->pluck('id')->all() === [
                            $recente->id,
                            $antiga->id,
                        ],
                )
                ->assertSeeInOrder([
                    $recente->nome,
                    $antiga->nome,
                ])
                ->assertDontSee($futura->nome)
                ->assertDontSee($eliminada->nome)
                ->assertDontSee($alheia->nome);
        }
    }

    #[Test]
    public function pagina_publicacoes_por_ordem_cronologica(): void
    {
        $this->withoutVite();

        $hoje = CarbonImmutable::parse(
            '2026-12-24 12:00:00',
            config('app.timezone'),
        );

        $this->travelTo($hoje);

        $membro = Utilizador::factory()->create();
        $visitante = Utilizador::factory()->create();

        $edicao = Edicao::factory()
            ->comPeriodo($hoje->subYear(), $hoje)
            ->create();

        $identificadores = [];

        for ($indice = 0; $indice < 10; $indice++) {
            $publicacao = MetalThursday::factory()
                ->comEdicao($edicao)
                ->comAutor($membro)
                ->comProximoNomeado($visitante)
                ->comData($hoje->subWeeks($indice))
                ->create();

            $identificadores[] = $publicacao->id;
        }

        $this->actingAs($visitante, 'sessao');

        $this->get(route('utilizadores.perfil', $membro->id))
            ->assertOk()
            ->assertViewHas(
                'publicacoes',
                static fn (LengthAwarePaginator $publicacoes): bool => $publicacoes->total() === 10
                    && $publicacoes->perPage() === 8
                    && $publicacoes->currentPage() === 1
                    && $publicacoes->lastPage() === 2
                    && $publicacoes->pluck('id')->all()
                        === array_slice($identificadores, 0, 8),
            );

        $this->get(route('utilizadores.perfil', [
            'utilizador' => $membro->id,
            'pagina_publicacoes' => 2,
        ]))
            ->assertOk()
            ->assertViewHas(
                'publicacoes',
                static fn (LengthAwarePaginator $publicacoes): bool => $publicacoes->total() === 10
                    && $publicacoes->currentPage() === 2
                    && $publicacoes->pluck('id')->all()
                        === array_slice($identificadores, 8),
            );
    }

    #[Test]
    public function apresenta_historico_vazio_sem_publicacoes(): void
    {
        $this->withoutVite();

        $membro = Utilizador::factory()->create();
        $visitante = Utilizador::factory()->create();

        foreach ([$membro, $visitante] as $utilizador) {
            $this->actingAs($utilizador, 'sessao')
                ->get(route('utilizadores.perfil', $membro->id))
                ->assertOk()
                ->assertViewHas(
                    'publicacoes',
                    static fn (LengthAwarePaginator $publicacoes): bool => $publicacoes->total() === 0
                        && $publicacoes->isEmpty(),
                );
        }
    }
}
