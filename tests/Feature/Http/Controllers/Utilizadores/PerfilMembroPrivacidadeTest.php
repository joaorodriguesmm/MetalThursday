<?php

declare(strict_types=1);

namespace Tests\Feature\Http\Controllers\Utilizadores;

use App\Enumeracoes\PapelUtilizador;
use App\Models\Autenticacao\Utilizador;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

final class PerfilMembroPrivacidadeTest extends TestCase
{
    use RefreshDatabase;

    protected function beforeRefreshingDatabase(): void
    {
        self::assertTrue(app()->environment('testing'));

        self::assertSame(
            'metalthursday_testes',
            DB::connection()->getDatabaseName(),
        );
    }

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
    }

    public function test_apresenta_informacoes_comunitarias(): void
    {
        $visitante = Utilizador::factory()->create();
        $membro = Utilizador::factory()->create();

        $membro->forceFill([
            'biografia' => 'Apreciador de música pesada.',
            'localidade' => 'Mirandela',
            'membro_desde' => '2015-04-02',
            'generos_preferidos' => ['Heavy Metal', 'Thrash Metal'],
            'bandas_preferidas' => ['Iron Maiden', 'Testament'],
        ])->saveOrFail();

        $this->actingAs($visitante, 'sessao')
            ->get(route('utilizadores.perfil', $membro))
            ->assertOk()
            ->assertViewHas('perfilProprio', false)
            ->assertViewHas(
                'membro',
                static fn (Utilizador $valor): bool => $valor->biografia === 'Apreciador de música pesada.'
                    && $valor->localidade === 'Mirandela'
                    && $valor->membro_desde?->format('Y-m-d') === '2015-04-02'
                    && $valor->generos_preferidos === ['Heavy Metal', 'Thrash Metal']
                    && $valor->bandas_preferidas === ['Iron Maiden', 'Testament'],
            );
    }

    public function test_omite_data_de_nascimento_privada(): void
    {
        $visitante = Utilizador::factory()->create();
        $membro = Utilizador::factory()->create();

        $membro->forceFill([
            'data_nascimento' => '1991-07-09',
            'partilhar_data_nascimento' => false,
        ])->saveOrFail();

        $this->actingAs($visitante, 'sessao')
            ->get(route('utilizadores.perfil', $membro))
            ->assertOk()
            ->assertViewHas(
                'membro',
                static fn (Utilizador $valor): bool => $valor->data_nascimento === null
                    && $valor->getRawOriginal('data_nascimento') === null,
            );
    }

    public function test_apresenta_data_de_nascimento_partilhada(): void
    {
        $visitante = Utilizador::factory()->create();
        $membro = Utilizador::factory()->create();

        $membro->forceFill([
            'data_nascimento' => '1991-07-09',
            'partilhar_data_nascimento' => true,
        ])->saveOrFail();

        $this->actingAs($visitante, 'sessao')
            ->get(route('utilizadores.perfil', $membro))
            ->assertOk()
            ->assertViewHas(
                'membro',
                static fn (Utilizador $valor): bool => $valor->data_nascimento?->format('Y-m-d') === '1991-07-09',
            );
    }

    public function test_membro_consulta_a_propria_data_privada(): void
    {
        $membro = Utilizador::factory()->create();

        $membro->forceFill([
            'data_nascimento' => '1991-07-09',
            'partilhar_data_nascimento' => false,
        ])->saveOrFail();

        $this->actingAs($membro, 'sessao')
            ->get(route('utilizadores.perfil', $membro))
            ->assertOk()
            ->assertViewHas('perfilProprio', true)
            ->assertViewHas(
                'membro',
                static fn (Utilizador $valor): bool => $valor->data_nascimento?->format('Y-m-d') === '1991-07-09',
            );
    }

    public function test_superadministrador_respeita_privacidade_comunitaria(): void
    {
        $visitante = Utilizador::factory()
            ->comPapel(PapelUtilizador::SuperAdministrador)
            ->create();

        $membro = Utilizador::factory()->create();

        $membro->forceFill([
            'data_nascimento' => '1991-07-09',
            'partilhar_data_nascimento' => false,
        ])->saveOrFail();

        $this->actingAs($visitante, 'sessao')
            ->get(route('utilizadores.perfil', $membro))
            ->assertOk()
            ->assertViewHas(
                'membro',
                static fn (Utilizador $valor): bool => $valor->data_nascimento === null,
            );
    }

    public function test_apresenta_apenas_ligacoes_validas_do_membro_por_ordem(): void
    {
        $visitante = Utilizador::factory()->create();
        $membro = Utilizador::factory()->create();

        $membro->ligacoes()->create([
            'titulo' => 'Segunda ligação',
            'url' => 'https://example.com/segunda',
            'ordem' => 2,
        ]);

        $membro->ligacoes()->create([
            'titulo' => 'Primeira ligação',
            'url' => 'https://example.com/primeira',
            'ordem' => 1,
        ]);

        $visitante->ligacoes()->create([
            'titulo' => 'Outra ligação',
            'url' => 'https://example.com/outra',
            'ordem' => 1,
        ]);

        $invalida = $membro->ligacoes()->create([
            'titulo' => 'Ligação inválida',
            'url' => 'https://example.com/invalida',
            'ordem' => 3,
        ]);

        DB::table('ligacoes')
            ->where('id', $invalida->id)
            ->update(['url' => 'javascript:void(0)']);

        $this->actingAs($visitante, 'sessao')
            ->get(route('utilizadores.perfil', $membro))
            ->assertOk()
            ->assertViewHas('ligacoes', [
                [
                    'titulo' => 'Primeira ligação',
                    'url' => 'https://example.com/primeira',
                ],
                [
                    'titulo' => 'Segunda ligação',
                    'url' => 'https://example.com/segunda',
                ],
            ]);
    }

    public function test_perfil_nao_pode_ser_armazenado_em_cache(): void
    {
        $membro = Utilizador::factory()->create();

        $resposta = $this->actingAs($membro, 'sessao')
            ->get(route('utilizadores.perfil', $membro))
            ->assertOk();

        self::assertTrue(
            $resposta->baseResponse->headers
                ->hasCacheControlDirective('private'),
        );

        self::assertTrue(
            $resposta->baseResponse->headers
                ->hasCacheControlDirective('no-store'),
        );
    }
}
