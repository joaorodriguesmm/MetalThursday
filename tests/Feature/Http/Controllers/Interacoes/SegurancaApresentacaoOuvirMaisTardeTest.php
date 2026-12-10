<?php

declare(strict_types=1);

namespace Tests\Feature\Http\Controllers\Interacoes;

use App\Models\Autenticacao\Utilizador;
use App\Models\Interacoes\ConteudoOuvirMaisTarde;
use App\Models\MetalThursday\Edicao;
use App\Models\MetalThursday\MetalThursday;
use App\Models\MetalThursday\SeccaoMetalThursday;
use App\Models\MetalThursday\TipoSeccao;
use App\Models\Musica\Artista;
use App\Models\Musica\Musica;
use Carbon\CarbonImmutable;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Valida a apresentação segura dos conteúdos guardados.
 *
 * @since 2.0.0
 */
final class SegurancaApresentacaoOuvirMaisTardeTest extends TestCase
{
    use RefreshDatabase;

    protected function beforeRefreshingDatabase(): void
    {
        self::assertTrue(app()->environment('testing'));

        self::assertSame(
            'metalthursday_testes',
            DB::selectOne('SELECT DATABASE() AS nome')->nome,
        );
    }

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
    }

    /**
     * @return array{
     *     Utilizador,
     *     MetalThursday,
     *     SeccaoMetalThursday,
     *     Musica,
     *     Artista,
     *     ConteudoOuvirMaisTarde
     * }
     */
    private function criarGuardado(): array
    {
        $utilizador = Utilizador::factory()->create();

        $edicao = Edicao::factory()
            ->comPeriodo(
                CarbonImmutable::parse('2026-01-01'),
                CarbonImmutable::parse('2026-02-28'),
            )
            ->create();

        $publicacao = MetalThursday::factory()
            ->comEdicao($edicao)
            ->comData(CarbonImmutable::parse('2026-01-08'))
            ->create();

        $artista = Artista::factory()->create();

        $musica = Musica::factory()->create();

        $musica->artistas()->sync([$artista->id]);

        $tipo = TipoSeccao::factory()
            ->comDetalhes()
            ->create(['identificador' => 'musica']);

        $seccao = SeccaoMetalThursday::factory()
            ->comDetalhes()
            ->doTipo($tipo)
            ->paraMetalThursday($publicacao)
            ->create([
                'musica_id' => $musica->id,
                'artista_id' => $artista->id,
            ]);

        $guardado = new ConteudoOuvirMaisTarde;

        $guardado->forceFill([
            'utilizador_id' => $utilizador->id,
            'musica_id' => $musica->id,
        ])->saveOrFail();

        $this->travelTo(
            CarbonImmutable::parse('2026-01-20'),
        );

        return [
            $utilizador,
            $publicacao,
            $seccao,
            $musica,
            $artista,
            $guardado,
        ];
    }

    public function test_escapa_metadados_e_rejeita_ligacoes_inseguras(): void
    {
        [
            $utilizador,
            $publicacao,
            $seccao,
            $musica,
            $artista,
            $guardado,
        ] = $this->criarGuardado();

        $titulo = '<img src=x onerror=alert(91731)>';
        $nome = '<script>alert(91732)</script>';
        $etiqueta = '<svg onload=alert(91733)>';
        $urlValido = 'https://example.test/guardado?x=1&y=2';
        $urlInvalido = 'javascript:alert(91734)';

        // Simula dados anteriores à validação atual do domínio.
        DB::table('musicas')
            ->where('id', $musica->id)
            ->update(['titulo' => $titulo]);

        DB::table('artistas')
            ->where('id', $artista->id)
            ->update(['nome' => $nome]);

        $seccao->ligacoes()->create([
            'url' => $urlValido,
            'etiqueta' => $etiqueta,
            'ordem' => 1,
            'incorporar' => false,
        ]);

        $ligacaoInvalida = $seccao->ligacoes()->create([
            'url' => 'https://example.test/invalidar',
            'etiqueta' => 'Ligação inválida reservada',
            'ordem' => 2,
            'incorporar' => false,
        ]);

        DB::table('ligacoes_seccao_metal_thursday')
            ->where('id', $ligacaoInvalida->id)
            ->update(['url' => $urlInvalido]);

        $this->actingAs($utilizador, 'sessao')
            ->get(route('ouvir-mais-tarde.indice'))
            ->assertOk()
            ->assertSee($titulo)
            ->assertSee($nome)
            ->assertSee($etiqueta)
            ->assertSee('href="'.e($urlValido).'"', false)
            ->assertSee('rel="noopener noreferrer"', false)
            ->assertDontSee($titulo, false)
            ->assertDontSee($nome, false)
            ->assertDontSee($etiqueta, false)
            ->assertDontSee($urlInvalido, false)
            ->assertDontSeeText('Ligação inválida reservada');

        $this->get(route('ouvir-mais-tarde.lista.ocorrencias', [
            'identificadorRegisto' => $guardado->id,
        ]))
            ->assertOk()
            ->assertSee($titulo)
            ->assertSee($nome)
            ->assertDontSee($titulo, false)
            ->assertDontSee($nome, false);

        $pesquisa = '"><img src=x onerror=alert(91735)>';

        $this->get(route('ouvir-mais-tarde.indice', [
            'pesquisa' => $pesquisa,
        ]))
            ->assertOk()
            ->assertViewHas('pesquisaAtual', $pesquisa)
            ->assertSee('value="'.e($pesquisa).'"', false)
            ->assertDontSee($pesquisa, false);
    }

    public function test_pesquisa_nao_expoe_metadados_de_guardados_indisponiveis(): void
    {
        [
            $utilizador,
            $publicacao,
            $seccao,
            $musica,
            $artista,
            $guardado,
        ] = $this->criarGuardado();

        $titulo = 'Titulo exclusivo reservado 91736';
        $nome = 'Artista exclusivo reservado 91737';

        DB::table('musicas')
            ->where('id', $musica->id)
            ->update(['titulo' => $titulo]);

        DB::table('artistas')
            ->where('id', $artista->id)
            ->update(['nome' => $nome]);

        $this->actingAs($utilizador, 'sessao');

        foreach ([$titulo, $nome] as $pesquisa) {
            $this->get(route('ouvir-mais-tarde.indice', [
                'pesquisa' => $pesquisa,
            ]))
                ->assertOk()
                ->assertViewHas(
                    'paginador',
                    static fn ($paginador): bool => $paginador->total() === 1,
                );
        }

        // A publicação deixa de estar temporalmente disponível.
        $this->travelTo(
            CarbonImmutable::parse('2026-01-01'),
        );

        $this->get(route('ouvir-mais-tarde.indice'))
            ->assertOk()
            ->assertSeeText('Conteúdo indisponível')
            ->assertDontSeeText($titulo)
            ->assertDontSeeText($nome)
            ->assertDontSee('#seccao-'.$seccao->id);

        foreach ([$titulo, $nome] as $pesquisa) {
            foreach (['recentes', 'alfabetica_asc', 'alfabetica_desc'] as $ordenacao) {
                $this->get(route('ouvir-mais-tarde.indice', [
                    'pesquisa' => $pesquisa,
                    'ordenacao' => $ordenacao,
                ]))
                    ->assertOk()
                    ->assertViewHas(
                        'paginador',
                        static fn ($paginador): bool => $paginador->total() === 0,
                    )
                    ->assertSeeText(
                        'Não foram encontrados conteúdos para esta pesquisa.',
                    );
            }
        }

        $this->get(route('ouvir-mais-tarde.lista.ocorrencias', [
            'identificadorRegisto' => $guardado->id,
        ]))
            ->assertOk()
            ->assertDontSeeText($titulo)
            ->assertDontSeeText($nome)
            ->assertDontSee('#seccao-'.$seccao->id)
            ->assertSeeText('Não existem ocorrências disponíveis.');

        $this->assertDatabaseHas('conteudos_ouvir_mais_tarde', [
            'id' => $guardado->id,
            'utilizador_id' => $utilizador->id,
        ]);
    }

    public function test_revalida_ocorrencias_alteradas_durante_consulta(): void
    {
        [
            $utilizador,
            $publicacao,
            $seccao,
            $musica,
            $artista,
            $guardado,
        ] = $this->criarGuardado();

        $outraPublicacao = MetalThursday::factory()
            ->comEdicao($publicacao->edicao)
            ->comData(CarbonImmutable::parse('2026-01-15'))
            ->create();

        $outraSeccao = SeccaoMetalThursday::factory()
            ->comDetalhes()
            ->doTipo(
                TipoSeccao::query()->findOrFail($seccao->tipo_seccao_id),
            )
            ->paraMetalThursday($outraPublicacao)
            ->create([
                'musica_id' => $musica->id,
                'artista_id' => $artista->id,
            ]);

        $endereco = route('ouvir-mais-tarde.lista.ocorrencias', [
            'identificadorRegisto' => $guardado->id,
        ]);

        $this->actingAs($utilizador, 'sessao')
            ->get($endereco)
            ->assertOk()
            ->assertSee('#seccao-'.$seccao->id)
            ->assertSee('#seccao-'.$outraSeccao->id);

        $outraMusica = Musica::factory()->create();

        $identidadeAlterada = false;

        $this->intercalarAlteracaoNaConsulta(
            static function () use ($seccao, $outraMusica): void {
                self::assertSame(
                    1,
                    DB::table('seccoes_metal_thursday')
                        ->where('id', $seccao->id)
                        ->update([
                            'musica_id' => $outraMusica->id,
                            'titulo' => $outraMusica->titulo,
                        ]),
                );
            },
            $identidadeAlterada,
        );

        $this->get($endereco)
            ->assertOk()
            ->assertDontSee('#seccao-'.$seccao->id)
            ->assertSee('#seccao-'.$outraSeccao->id)
            ->assertDontSeeText('08/01/2026')
            ->assertSeeText('15/01/2026');

        self::assertTrue($identidadeAlterada);

        $publicacaoEliminada = false;

        $this->intercalarAlteracaoNaConsulta(
            static function () use ($outraPublicacao): void {
                self::assertSame(
                    1,
                    DB::table('metal_thursdays')
                        ->where('id', $outraPublicacao->id)
                        ->update(['deleted_at' => now()]),
                );
            },
            $publicacaoEliminada,
        );

        $this->get($endereco)
            ->assertOk()
            ->assertDontSee('#seccao-'.$seccao->id)
            ->assertDontSee('#seccao-'.$outraSeccao->id)
            ->assertSeeText('Não existem ocorrências disponíveis.')
            ->assertDontSeeText('Marcar esta ocorrência como ouvida');

        self::assertTrue($publicacaoEliminada);

        $this->assertDatabaseHas('conteudos_ouvir_mais_tarde', [
            'id' => $guardado->id,
            'utilizador_id' => $utilizador->id,
            'musica_id' => $musica->id,
        ]);

        $this->assertDatabaseCount('audicoes', 0);
    }

    /**
     * @param  callable(): void  $alteracao
     */
    private function intercalarAlteracaoNaConsulta(
        callable $alteracao,
        bool &$executada,
    ): void {
        DB::listen(
            static function (
                QueryExecuted $consulta,
            ) use ($alteracao, &$executada): void {
                $sql = mb_strtolower($consulta->sql);

                if (
                    $executada
                    || ! str_starts_with(ltrim($sql), 'select')
                    || ! str_contains($sql, 'from `conteudos_ouvir_mais_tarde`')
                    || ! str_contains($sql, ' in (')
                ) {
                    return;
                }

                $executada = true;

                $alteracao();
            },
        );
    }
}
