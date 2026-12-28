<?php

declare(strict_types=1);

namespace Tests\Feature\Http\Controllers\Utilizadores;

use App\Enumeracoes\PapelUtilizador;
use App\Models\Autenticacao\Utilizador;
use App\Models\MetalThursday\Edicao;
use App\Models\MetalThursday\MetalThursday;
use App\Models\MetalThursday\SeccaoMetalThursday;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

final class PerfilMembroEstatisticasTest extends TestCase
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
    public function apresenta_estatisticas_vazias_ao_proprio_membro(): void
    {
        $this->withoutVite();

        $membro = Utilizador::factory()->create();

        $this->actingAs($membro, 'sessao')
            ->get(route('utilizadores.perfil', $membro->id))
            ->assertOk()
            ->assertViewHas('estatisticas', [
                'publicacoes' => 0,
                'metal_thursdays_ouvidas' => 0,
                'seccoes_ouvidas' => 0,
                'avaliacoes' => 0,
                'comentarios' => 0,
            ])
            ->assertSee('Estatísticas pessoais')
            ->assertSee('Só tu podes ver estas estatísticas.');
    }

    #[Test]
    public function respeita_privacidade_das_estatisticas(): void
    {
        $this->withoutVite();

        $membro = Utilizador::factory()->create();
        $visitante = Utilizador::factory()->create();

        $superadministrador = Utilizador::factory()
            ->comPapel(PapelUtilizador::SuperAdministrador)
            ->create();

        $endereco = route('utilizadores.perfil', $membro->id);

        foreach ([$visitante, $superadministrador] as $utilizador) {
            $resposta = $this->actingAs($utilizador, 'sessao')
                ->get($endereco)
                ->assertOk()
                ->assertDontSee('Estatísticas pessoais');

            self::assertNull($resposta->viewData('estatisticas'));
        }

        $membro->forceFill([
            'partilhar_estatisticas_pessoais' => true,
        ])->saveOrFail();

        foreach ([$visitante, $superadministrador] as $utilizador) {
            $this->actingAs($utilizador, 'sessao')
                ->get($endereco)
                ->assertOk()
                ->assertSee('Estatísticas pessoais')
                ->assertViewHas('estatisticas', [
                    'publicacoes' => 0,
                    'metal_thursdays_ouvidas' => 0,
                    'seccoes_ouvidas' => 0,
                    'avaliacoes' => 0,
                    'comentarios' => 0,
                ])
                ->assertDontSee('Só tu podes ver estas estatísticas.');
        }

        $membro->forceFill([
            'partilhar_estatisticas_pessoais' => false,
        ])->saveOrFail();

        $resposta = $this->actingAs($visitante, 'sessao')
            ->get($endereco)
            ->assertOk()
            ->assertDontSee('Estatísticas pessoais');

        self::assertNull($resposta->viewData('estatisticas'));
    }

    #[Test]
    public function contabiliza_apenas_interacoes_com_conteudos_disponiveis(): void
    {
        $this->withoutVite();

        $hoje = CarbonImmutable::parse(
            '2026-12-24 12:00:00',
            config('app.timezone'),
        );

        $this->travelTo($hoje);

        $membro = Utilizador::factory()->create();
        $outro = Utilizador::factory()->create();

        $edicao = Edicao::factory()
            ->comPeriodo($hoje->subYear(), $hoje->addYear())
            ->create();

        $propria = MetalThursday::factory()
            ->comEdicao($edicao)
            ->comAutor($membro)
            ->comProximoNomeado($outro)
            ->comData($hoje->subWeek())
            ->create();

        $alheia = MetalThursday::factory()
            ->comEdicao($edicao)
            ->comAutor($outro)
            ->comProximoNomeado($membro)
            ->comData($hoje)
            ->create();

        $futura = MetalThursday::factory()
            ->comEdicao($edicao)
            ->comAutor($membro)
            ->comProximoNomeado($outro)
            ->comData($hoje->addWeek())
            ->create();

        $eliminada = MetalThursday::factory()
            ->comEdicao($edicao)
            ->comAutor($membro)
            ->comProximoNomeado($outro)
            ->comData($hoje->subWeeks(2))
            ->create();

        foreach ([$propria, $alheia, $futura, $eliminada] as $publicacao) {
            $seccao = SeccaoMetalThursday::factory()
                ->paraMetalThursday($publicacao)
                ->create();

            $this->registarInteracoes(
                $membro,
                'metal_thursday',
                $publicacao->id,
            );

            $this->registarInteracoes(
                $membro,
                'seccao_metal_thursday',
                $seccao->id,
            );
        }

        $eliminada->delete();

        $seccaoEliminada = SeccaoMetalThursday::factory()
            ->paraMetalThursday($propria)
            ->naOrdem(2)
            ->create();

        $this->registarInteracoes(
            $membro,
            'seccao_metal_thursday',
            $seccaoEliminada->id,
        );

        $seccaoEliminada->delete();

        $this->registarInteracoes(
            $outro,
            'metal_thursday',
            $propria->id,
        );

        DB::table('comentarios')->insert([
            [
                'utilizador_id' => $membro->id,
                'tipo_comentavel' => 'metal_thursday',
                'comentavel_id' => $propria->id,
                'conteudo' => 'Comentário eliminado logicamente.',
                'conteudo_eliminado_em' => null,
                'deleted_at' => $hoje,
                'created_at' => $hoje,
                'updated_at' => $hoje,
            ],
            [
                'utilizador_id' => $membro->id,
                'tipo_comentavel' => 'metal_thursday',
                'comentavel_id' => $propria->id,
                'conteudo' => 'Comentário com conteúdo eliminado.',
                'conteudo_eliminado_em' => $hoje,
                'deleted_at' => null,
                'created_at' => $hoje,
                'updated_at' => $hoje,
            ],
        ]);

        $esperadas = [
            'publicacoes' => 1,
            'metal_thursdays_ouvidas' => 2,
            'seccoes_ouvidas' => 2,
            'avaliacoes' => 4,
            'comentarios' => 4,
        ];

        $endereco = route('utilizadores.perfil', $membro->id);

        $this->actingAs($membro, 'sessao')
            ->get($endereco)
            ->assertOk()
            ->assertViewHas('estatisticas', $esperadas);

        $membro->forceFill([
            'partilhar_estatisticas_pessoais' => true,
        ])->saveOrFail();

        $this->actingAs($outro, 'sessao')
            ->get($endereco)
            ->assertOk()
            ->assertViewHas('estatisticas', $esperadas);
    }

    private function registarInteracoes(
        Utilizador $utilizador,
        string $tipo,
        int $identificador,
    ): void {
        $momento = now();

        DB::table('audicoes')->insert([
            'utilizador_id' => $utilizador->id,
            'tipo_audivel' => $tipo,
            'audivel_id' => $identificador,
            'created_at' => $momento,
            'updated_at' => $momento,
        ]);

        DB::table('avaliacoes')->insert([
            'utilizador_id' => $utilizador->id,
            'tipo_avaliavel' => $tipo,
            'avaliavel_id' => $identificador,
            'pontuacao' => 8.5,
            'created_at' => $momento,
            'updated_at' => $momento,
        ]);

        DB::table('comentarios')->insert([
            'utilizador_id' => $utilizador->id,
            'tipo_comentavel' => $tipo,
            'comentavel_id' => $identificador,
            'conteudo' => 'Comentário de teste.',
            'created_at' => $momento,
            'updated_at' => $momento,
        ]);
    }
}
