<?php

declare(strict_types=1);

namespace Tests\Feature\Http\Controllers\Utilizadores;

use App\Enumeracoes\PapelUtilizador;
use App\Models\Autenticacao\Utilizador;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Pagination\LengthAwarePaginator;
use Tests\TestCase;

final class DiretorioMembrosTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
    }

    public function test_apresenta_apenas_membros_ativos_e_verificados(): void
    {
        $visitante = Utilizador::factory()->create(['nome' => 'Visitante']);

        $membro = Utilizador::factory()->create(['nome' => 'Membro ativo']);

        $suspenso = Utilizador::factory()
            ->suspensoPor($visitante)
            ->create(['nome' => 'Membro suspenso']);

        $naoVerificado = Utilizador::factory()
            ->naoVerificado()
            ->create(['nome' => 'Membro não verificado']);

        $this->actingAs($visitante, 'sessao')
            ->get(route('membros.indice'))
            ->assertOk()
            ->assertViewIs('utilizadores.membros')
            ->assertViewHas(
                'membros',
                static fn (LengthAwarePaginator $lista): bool => $lista->total() === 2
                    && $lista->getCollection()->pluck('id')->all() === [
                        $membro->id,
                        $visitante->id,
                    ],
            )
            ->assertSee($membro->nome)
            ->assertSeeHtml('href="'.route('utilizadores.perfil', $membro).'"')
            ->assertDontSee($suspenso->nome)
            ->assertDontSee($naoVerificado->nome);
    }

    public function test_exclui_superadministradores_e_preserva_administradores(): void
    {
        $visitante = Utilizador::factory()->create(['nome' => 'Visitante']);

        $administrador = Utilizador::factory()
            ->comPapel(PapelUtilizador::Administrador)
            ->create(['nome' => 'Administrador comum']);

        $superadministrador = Utilizador::factory()
            ->comPapel(PapelUtilizador::SuperAdministrador)
            ->create(['nome' => 'Superadministrador técnico']);

        foreach ([$visitante, $superadministrador] as $consultante) {
            $this->actingAs($consultante, 'sessao')
                ->get(route('membros.indice'))
                ->assertOk()
                ->assertViewHas(
                    'membros',
                    static fn (LengthAwarePaginator $lista): bool => $lista->total() === 2
                        && $lista->getCollection()->pluck('id')->all() === [
                            $administrador->id,
                            $visitante->id,
                        ],
                );
        }

        $this->actingAs($visitante, 'sessao')
            ->get(route('membros.indice', [
                'pesquisa' => 'Superadministrador técnico',
            ]))
            ->assertOk()
            ->assertViewHas(
                'membros',
                static fn (LengthAwarePaginator $lista): bool => $lista->total() === 0,
            );
    }

    public function test_nao_carrega_dados_privados_ou_administrativos(): void
    {
        $visitante = Utilizador::factory()->create();
        $membro = Utilizador::factory()->create();

        $membro->forceFill([
            'localidade' => 'Mirandela',
            'data_nascimento' => '1991-07-09',
            'partilhar_data_nascimento' => true,
            'biografia' => 'Biografia exclusiva da página de perfil.',
        ])->saveOrFail();

        $this->actingAs($visitante, 'sessao')
            ->get(route('membros.indice'))
            ->assertOk()
            ->assertViewHas(
                'membros',
                static fn (LengthAwarePaginator $lista): bool => $lista->getCollection()->every(
                    static fn (Utilizador $valor): bool => array_keys($valor->getAttributes()) === [
                        'id',
                        'nome',
                        'fotografia',
                        'localidade',
                        'membro_desde',
                    ],
                ),
            )
            ->assertSee('Mirandela')
            ->assertDontSee($membro->email)
            ->assertDontSee('09/07/1991')
            ->assertDontSee('Biografia exclusiva da página de perfil.');
    }

    public function test_pesquisa_por_nome_e_localidade(): void
    {
        $visitante = Utilizador::factory()->create(['nome' => 'Visitante']);
        $primeiro = Utilizador::factory()->create(['nome' => 'André Metal']);
        $segundo = Utilizador::factory()->create(['nome' => 'Bruno Silva']);

        $primeiro->forceFill(['localidade' => 'Mirandela'])->saveOrFail();
        $segundo->forceFill(['localidade' => 'Lisboa'])->saveOrFail();

        $this->actingAs($visitante, 'sessao');

        foreach ([
            'André' => $primeiro,
            'Mirandela' => $primeiro,
            'Bruno' => $segundo,
            'Lisboa' => $segundo,
        ] as $pesquisa => $esperado) {
            $this->get(route('membros.indice', [
                'pesquisa' => $pesquisa,
            ]))
                ->assertOk()
                ->assertViewHas(
                    'membros',
                    static fn (LengthAwarePaginator $lista): bool => $lista->total() === 1
                        && $lista->getCollection()->pluck('id')->all() === [
                            $esperado->id,
                        ],
                );
        }
    }

    public function test_pesquisa_nao_interpreta_carateres_como_wildcards(): void
    {
        $visitante = Utilizador::factory()->create();
        $membro = Utilizador::factory()->create();

        $membro->forceFill([
            'localidade' => 'Local 100%_teste',
        ])->saveOrFail();

        $this->actingAs($visitante, 'sessao');

        foreach (['%', '_'] as $pesquisa) {
            $this->get(route('membros.indice', [
                'pesquisa' => $pesquisa,
            ]))
                ->assertOk()
                ->assertViewHas(
                    'membros',
                    static fn (LengthAwarePaginator $lista): bool => $lista->total() === 1
                        && $lista->getCollection()->pluck('id')->all() === [
                            $membro->id,
                        ],
                );
        }
    }

    public function test_preserva_pesquisa_na_paginacao(): void
    {
        $visitante = Utilizador::factory()->create(['nome' => 'Visitante']);

        for ($indice = 1; $indice <= 25; $indice++) {
            Utilizador::factory()->create([
                'nome' => sprintf('Membro de Teste %02d', $indice),
            ]);
        }

        $this->actingAs($visitante, 'sessao');

        $this->get(route('membros.indice', [
            'pesquisa' => 'Membro de Teste',
        ]))
            ->assertOk()
            ->assertViewHas(
                'membros',
                static fn (LengthAwarePaginator $lista): bool => $lista->total() === 25
                    && $lista->count() === 24
                    && $lista->hasMorePages()
                    && str_contains(
                        (string) $lista->nextPageUrl(),
                        'pesquisa=',
                    ),
            );

        $this->get(route('membros.indice', [
            'pesquisa' => 'Membro de Teste',
            'page' => 2,
        ]))
            ->assertOk()
            ->assertViewHas(
                'membros',
                static fn (LengthAwarePaginator $lista): bool => $lista->total() === 25
                    && $lista->count() === 1
                    && $lista->currentPage() === 2,
            );
    }

    public function test_apresenta_estado_sem_resultados(): void
    {
        $visitante = Utilizador::factory()->create();

        $this->actingAs($visitante, 'sessao')
            ->get(route('membros.indice', [
                'pesquisa' => 'Pesquisa sem resultados',
            ]))
            ->assertOk()
            ->assertSee('Não foram encontrados membros.');
    }

    public function test_rejeita_pesquisas_invalidas(): void
    {
        $visitante = Utilizador::factory()->create();

        $this->actingAs($visitante, 'sessao');

        foreach ([['invalido'], str_repeat('a', 101)] as $pesquisa) {
            $this->getJson(route('membros.indice', [
                'pesquisa' => $pesquisa,
            ]))->assertUnprocessable();
        }
    }

    public function test_rejeita_visitante(): void
    {
        $this->getJson(route('membros.indice'))
            ->assertUnauthorized();
    }

    public function test_rejeita_membro_nao_verificado(): void
    {
        $membro = Utilizador::factory()
            ->naoVerificado()
            ->create();

        $this->actingAs($membro, 'sessao')
            ->getJson(route('membros.indice'))
            ->assertForbidden();
    }

    public function test_rejeita_membro_suspenso(): void
    {
        $responsavel = Utilizador::factory()->create();

        $membro = Utilizador::factory()
            ->suspensoPor($responsavel)
            ->create();

        $this->actingAs($membro, 'sessao')
            ->getJson(route('membros.indice'))
            ->assertForbidden();
    }

    public function test_apresenta_ligacao_na_navegacao(): void
    {
        $membro = Utilizador::factory()->create();

        $this->actingAs($membro, 'sessao')
            ->get(route('perfil.editar'))
            ->assertOk()
            ->assertSeeHtml('href="'.route('membros.indice').'"');
    }
}
